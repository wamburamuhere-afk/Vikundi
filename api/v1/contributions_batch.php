<?php
/**
 * POST /api/v1/contributions/batch — review or approve many contributions at once.
 *
 *   { "action": "review" | "approve", "ids": [101, 102, …] }   (1–200 ids)
 *
 * Mirrors api/bulk_contribution_workflow.php (the web's Pending Approvals
 * table). The two steps stay: review moves pending → reviewed, approve moves
 * reviewed → approved. Ids at another step are skipped and counted, never
 * forced. Each contribution gets its own reviewer/approver, time and signature
 * record; the batch gets one audit line. All or nothing per request. Send
 * bigger selections in chunks of 200.
 *
 * Same permission as one at a time: view + review (or approve) on
 * `manage_contributions`.
 *
 * Answers: { done, amount, skipped: {status: count}, sig_warning? }
 */

require_once __DIR__ . '/../../includes/api_bootstrap.php';
require_once __DIR__ . '/../../includes/api_contributions.php';
require_once __DIR__ . '/../../includes/contribution_bulk.php';

vk_api_cors();
vk_api_require_method(['POST']);

$auth = vk_api_require_auth();
$body = vk_api_body();

$action = (string) ($body['action'] ?? '');
$step = cb_actions()[$action] ?? null;
if ($step === null) {
    vk_api_error(422, 'invalid_action', 'action must be review or approve.');
}

vk_api_require_permission($auth, 'view', 'manage_contributions');
vk_api_require_permission($auth, $action, 'manage_contributions');

$ids = cb_parse_ids($body['ids'] ?? []);
if ($ids === null) {
    vk_api_error(422, 'invalid_ids', 'Send between 1 and ' . cb_max_batch() . ' contribution ids.');
}

// workflowActorSnapshot() and logActivity() read the session; the API has none.
$_SESSION['user_id'] = (int) $auth['user_id'];

$pdo->beginTransaction();
try {
    $in = implode(',', array_fill(0, count($ids), '?'));
    $lock = $pdo->prepare("SELECT contribution_id, status, amount FROM contributions WHERE contribution_id IN ($in) FOR UPDATE");
    $lock->execute($ids);
    $plan = cb_partition($action, $lock->fetchAll(PDO::FETCH_ASSOC), $ids);

    $actor = workflowActorSnapshot();
    $by = $step['by'];
    // Guarded by the old status too, so a row moved meanwhile is never moved twice.
    $set = $pdo->prepare("UPDATE contributions SET status = ?, {$by}_by = ?, {$by}_at = NOW(), updated_at = CURRENT_TIMESTAMP
                           WHERE contribution_id = ? AND status = ?");
    $unsigned = false;
    foreach ($plan['move'] as $id) {
        $set->execute([$step['to'], (int) $auth['user_id'], $id, $step['from']]);
        $sig = workflowCaptureSignature($pdo, 'contribution', $id, $step['to'],
            (int) $auth['user_id'], $actor['name'], $actor['role']);
        $unsigned = $unsigned || !$sig['has_signature'];
    }

    $n = count($plan['move']);
    if ($n > 0) {
        logActivity('Updated', 'Contributions',
            $actor['name'] . ($action === 'review' ? ' marked ' : ' approved ') . $n
                . ' contributions' . ($action === 'review' ? ' as reviewed' : '')
                . ' (TSh ' . number_format($plan['amount'], 0) . ') in one batch (app)',
            'CONTRIB#BATCH');
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}

$out = [
    'done'    => $n,
    'amount'  => (float) $plan['amount'],
    'skipped' => (object) $plan['skipped'],
    'message' => $n . ' contribution(s) ' . ($action === 'review' ? 'marked as reviewed.' : 'approved.'),
];
if ($unsigned && $action === 'approve') {
    $out['sig_warning'] = 'No e-signature on file — approvals recorded without a signature image.';
}
vk_api_ok($out);
