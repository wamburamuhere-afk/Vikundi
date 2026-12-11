<?php
/**
 * GET /api/v1/condolences/{id} — one condolence case, with its approval trail.
 * PUT /api/v1/condolences/{id} — edit expense_date / amount / description while
 *     it is still Pending (api/update_death_expense.php, includes/expense_edit.php).
 *
 * Mirrors app/constant/accounts/death_expense_view.php.
 *
 * SCOPING IS RE-CHECKED HERE. Guessing an id is trivial (they are sequential),
 * so a member reading /condolences/1..n would walk the whole group's cases if
 * this trusted the list endpoint to have filtered. The ownership test is
 * applied to the row that was actually loaded — the same discipline that
 * closed the leak this module was built alongside (see
 * includes/death_expense_access.php).
 */

require_once __DIR__ . '/../../includes/api_bootstrap.php';
require_once __DIR__ . '/../../includes/api_death_expenses.php';

vk_api_cors();
vk_api_require_method(['GET', 'PUT']);

$auth = vk_api_require_auth();

if ($_SERVER['REQUEST_METHOD'] === 'PUT') {
    vk_api_require_permission($auth, 'edit', 'death_expenses');
    $id  = (int) ($_GET['id'] ?? 0);
    $cur = vk_api_death_load($pdo, $id);
    if (!vk_expense_editable($cur['status'] ?? null)) {
        vk_api_error(409, 'not_editable', 'Only a pending condolence can be edited.');
    }
    $body = vk_api_body();
    if (!array_intersect(['description', 'amount', 'expense_date'], array_keys($body))) {
        vk_api_error(422, 'no_fields', 'Nothing to update — send at least one of description, amount, expense_date.');
    }
    // Unsent fields keep their value. The date follows the Rambirambi rule
    // (1 Jan 2025 to today), as on the web.
    [$values, $why] = vk_expense_edit_check('death', [
        'expense_date' => $body['expense_date'] ?? $cur['expense_date'],
        'amount'       => $body['amount'] ?? $cur['amount'],
        'description'  => $body['description'] ?? $cur['description'],
    ], false);
    if ($why !== null) {
        vk_api_error(422, 'invalid_fields', $why);
    }
    $pdo->prepare("UPDATE death_expenses SET expense_date = ?, amount = ?, description = ? WHERE id = ? AND status = 'pending'")
        ->execute([$values['expense_date'], $values['amount'], $values['description'], $id]);
    $_SESSION['user_id'] = (int) $auth['user_id'];
    logUpdate('Condolences', 'Condolence #' . $id . ': TSh ' . number_format((float) $cur['amount'], 0)
        . ' → TSh ' . number_format($values['amount'], 0), 'DEXP#' . $id, (int) $auth['user_id']);

    $own = vk_api_member_id((int) $auth['user_id']);
    $updated = vk_api_death_row(vk_api_death_load($pdo, $id), $own);
    $updated['actions'] = vk_api_death_actions($auth, $updated['status']);
    vk_api_ok(['condolence' => $updated, 'message' => 'Changes saved.']);
}

$row = vk_api_death_load($pdo, (int) ($_GET['id'] ?? 0));
$own = vk_api_member_id((int) $auth['user_id']);

// Deliberately 404, not 403: a member must not be able to map who in the
// group has lost a family member by reading which ids exist.
vk_api_death_require_own_or_leader($auth, (int) $row['member_id'], $own);

$condolence = vk_api_death_row($row, $own);
$condolence['actions'] = vk_api_death_actions($auth, $condolence['status']);

// Who did what, from the shared workflow store — the same one contributions
// uses. Signature IMAGES are not exposed: a stored signature is reusable as a
// signature, and the app needs the name and timestamp, not the image.
$signatures = getWorkflowSignatures($pdo, 'death_expense', (int) $row['id']);
$trail = [];
foreach (['created', 'reviewed', 'approved'] as $stage) {
    $s = $signatures[$stage] ?? null;
    $trail[$stage] = [
        'by'        => $s['user_name'] ?? '',
        'role'      => $s['user_role'] ?? '',
        'at'        => !empty($s['signed_at']) ? date(DATE_ATOM, strtotime((string) $s['signed_at'])) : null,
        'signed'    => !empty($s['sig_path']),
        'completed' => !empty($s['signed_at']),
    ];
}

// The created stage predates the signature table on older rows, so fall back
// to the case's own columns rather than showing an empty first step.
if (!$trail['created']['completed'] && !empty($row['created_at'])) {
    $creator = $pdo->prepare(
        'SELECT TRIM(CONCAT_WS(" ", first_name, middle_name, last_name)) AS full_name, username
           FROM users WHERE user_id = ?'
    );
    $creator->execute([(int) ($row['created_by'] ?? 0)]);
    $c = $creator->fetch(PDO::FETCH_ASSOC) ?: [];
    $trail['created'] = [
        'by'        => trim((string) ($c['full_name'] ?? '')) ?: (string) ($c['username'] ?? ''),
        'role'      => '',
        'at'        => date(DATE_ATOM, strtotime((string) $row['created_at'])),
        'signed'    => false,
        'completed' => true,
    ];
}

vk_api_ok([
    'condolence' => $condolence,
    'trail'      => $trail,
]);
