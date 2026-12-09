<?php
/**
 * POST api/bulk_contribution_workflow — review or approve many contributions at once.
 *
 *   action  review | approve
 *   ids[]   contribution ids, at most cb_max_batch() per request (the page sends chunks)
 *
 * The same rules as one at a time (api/review_contribution.php,
 * api/approve_contribution.php): the same permission, and only rows at the right
 * step move (pending → reviewed, reviewed → approved). Others are skipped and
 * counted, never forced. Each row gets its own reviewer/approver, time and
 * signature record; the batch gets one audit line. All or nothing per request.
 */
require_once __DIR__ . '/../roots.php';
require_once __DIR__ . '/../includes/require_csrf.php';
require_once __DIR__ . '/../includes/contribution_bulk.php';

header('Content-Type: application/json');

if (!isAuthenticated()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$action = (string) ($_POST['action'] ?? '');
$step = cb_actions()[$action] ?? null;
if ($step === null) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Unknown action.']);
    exit;
}
$allowed = $action === 'review' ? canReview('manage_contributions') : canApprove('manage_contributions');
if (!$allowed) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => "You do not have permission to $action contributions."]);
    exit;
}
$ids = cb_parse_ids($_POST['ids'] ?? []);
if ($ids === null) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Send between 1 and ' . cb_max_batch() . ' contributions per request.']);
    exit;
}

try {
    global $pdo;
    $pdo->beginTransaction();

    $in = implode(',', array_fill(0, count($ids), '?'));
    $lock = $pdo->prepare("SELECT contribution_id, status, amount FROM contributions WHERE contribution_id IN ($in) FOR UPDATE");
    $lock->execute($ids);
    $plan = cb_partition($action, $lock->fetchAll(PDO::FETCH_ASSOC), $ids);

    $actor = workflowActorSnapshot();
    $by = $step['by'];
    // Guarded by the old status too, so a row moved meanwhile is never moved twice.
    $set = $pdo->prepare("UPDATE contributions SET status = ?, {$by}_by = ?, {$by}_at = NOW()
                           WHERE contribution_id = ? AND status = ?");
    $unsigned = false;
    foreach ($plan['move'] as $id) {
        $set->execute([$step['to'], $_SESSION['user_id'], $id, $step['from']]);
        $sig = workflowCaptureSignature($pdo, 'contribution', $id, $step['to'],
            (int) $_SESSION['user_id'], $actor['name'], $actor['role']);
        $unsigned = $unsigned || !$sig['has_signature'];
    }

    $n = count($plan['move']);
    if ($n > 0) {
        logActivity('Updated', 'Contributions',
            $actor['name'] . ($action === 'review' ? ' marked ' : ' approved ') . $n
                . ' contributions' . ($action === 'review' ? ' as reviewed' : '')
                . ' (TSh ' . number_format($plan['amount'], 0) . ') in one batch',
            'CONTRIB#BATCH');
    }
    $pdo->commit();

    $resp = ['success' => true, 'done' => $n, 'amount' => $plan['amount'], 'skipped' => $plan['skipped']];
    if ($unsigned && $action === 'approve') {
        $resp['sig_warning'] = 'No e-signature on file — approvals recorded without a signature image.';
    }
    echo json_encode($resp);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Nothing was changed: ' . $e->getMessage()]);
}
