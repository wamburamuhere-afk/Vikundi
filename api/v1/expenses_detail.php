<?php
/**
 * GET /api/v1/expenses/{id} — one expense, with its approval trail.
 * PUT /api/v1/expenses/{id} — edit amount / description / date.
 *
 * The trail has FOUR stages, not three — created, reviewed, approved, paid —
 * because this workflow (unlike Contributions/Condolences) has a real 'paid'
 * status. `paid` never gets an e-signature (actions/mark_expense_paid.php
 * never captures one), so it is always shown from the row's own
 * paid_by/paid_at columns rather than the workflow_signatures table.
 *
 * EDIT IS PENDING ONLY, the web's rule (includes/expense_edit.php). For a
 * Makato expense (charged to many members) `amount` is PER MEMBER and the
 * total becomes amount × members, as on the web.
 */

require_once __DIR__ . '/../../includes/api_bootstrap.php';
require_once __DIR__ . '/../../includes/api_expenses.php';

vk_api_cors();
vk_api_require_method(['GET', 'PUT']);

$auth = vk_api_require_auth();
$id   = (int) ($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'PUT') {
    vk_api_require_permission($auth, 'edit', 'expenses');

    $row = vk_api_expenses_load($pdo, $id);
    // Pending only, the same rule as the web (includes/expense_edit.php): once
    // reviewed, the checker has seen it, so it is rejected or deleted instead.
    if (!vk_expense_editable($row['status'])) {
        vk_api_error(409, 'not_editable', 'Only a pending expense can be edited.');
    }

    $body = vk_api_body();
    if (!array_intersect(['description', 'amount', 'expense_date'], array_keys($body))) {
        vk_api_error(422, 'no_fields', 'Nothing to update — send at least one of description, amount, expense_date.');
    }

    // Unsent fields keep their value; the whole result is checked like the web form.
    $lines = (int) ($row['charged_count'] ?? 0);
    [$values, $why] = vk_expense_edit_check('general', [
        'expense_date' => $body['expense_date'] ?? $row['expense_date'],
        // Makato: `amount` is per member, as when it was created.
        'amount'       => $body['amount'] ?? ($lines > 0 ? $row['amount_each'] : $row['amount']),
        'description'  => $body['description'] ?? $row['description'],
    ], false);
    if ($why !== null) {
        vk_api_error(422, 'invalid_fields', $why);
    }

    $total = $lines > 0 ? round($values['amount'] * $lines, 2) : $values['amount'];
    $pdo->beginTransaction();
    try {
        // Guarded by the status too, so an expense reviewed meanwhile is not changed.
        $up = $pdo->prepare("UPDATE general_expenses SET expense_date = ?, amount = ?, description = ? WHERE id = ? AND status = 'pending'");
        $up->execute([$values['expense_date'], $total, $values['description'], $id]);
        if ($lines > 0) {
            $pdo->prepare('UPDATE general_expense_members SET amount = ? WHERE expense_id = ?')->execute([$values['amount'], $id]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $_SESSION['user_id'] = (int) $auth['user_id'];
    logUpdate('General Expenses', 'Expense #' . $id . ' edited', 'EXPENSE#' . $id, (int) $auth['user_id']);

    $updated = vk_api_expenses_row(vk_api_expenses_load($pdo, $id));
    $updated['actions'] = vk_api_expenses_actions($auth, $updated['status']);
    $updated['charged_members'] = vk_api_expenses_charged_members($pdo, $id);

    vk_api_ok(['expense' => $updated, 'message' => 'Expense updated.']);
}

vk_api_require_permission($auth, 'view', 'expenses');

$loaded = vk_api_expenses_load($pdo, $id);
$expense = vk_api_expenses_row($loaded);
$expense['actions'] = vk_api_expenses_actions($auth, $expense['status']);
$expense['charged_members'] = vk_api_expenses_charged_members($pdo, $id);

$signatures = getWorkflowSignatures($pdo, 'general_expense', $id);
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

// The created stage predates the signature table on older rows.
if (!$trail['created']['completed'] && !empty($loaded['created_at'])) {
    $creator = $pdo->prepare(
        'SELECT TRIM(CONCAT_WS(" ", first_name, middle_name, last_name)) AS full_name, username
           FROM users WHERE user_id = ?'
    );
    $creator->execute([(int) ($loaded['created_by'] ?? 0)]);
    $c = $creator->fetch(PDO::FETCH_ASSOC) ?: [];
    $trail['created'] = [
        'by'        => trim((string) ($c['full_name'] ?? '')) ?: (string) ($c['username'] ?? ''),
        'role'      => '',
        'at'        => date(DATE_ATOM, strtotime((string) $loaded['created_at'])),
        'signed'    => false,
        'completed' => true,
    ];
}

// 'paid' never gets a signature — read it straight from the row.
$paidBy = null;
if (!empty($loaded['paid_by'])) {
    $p = $pdo->prepare(
        'SELECT TRIM(CONCAT_WS(" ", first_name, middle_name, last_name)) AS full_name, username
           FROM users WHERE user_id = ?'
    );
    $p->execute([(int) $loaded['paid_by']]);
    $pr = $p->fetch(PDO::FETCH_ASSOC) ?: [];
    $paidBy = trim((string) ($pr['full_name'] ?? '')) ?: (string) ($pr['username'] ?? '');
}
$trail['paid'] = [
    'by'        => $paidBy ?? '',
    'role'      => '',
    'at'        => !empty($loaded['paid_at']) ? date(DATE_ATOM, strtotime((string) $loaded['paid_at'])) : null,
    'signed'    => false,
    'completed' => !empty($loaded['paid_at']),
];

vk_api_ok([
    'expense' => $expense,
    'trail'   => $trail,
]);
