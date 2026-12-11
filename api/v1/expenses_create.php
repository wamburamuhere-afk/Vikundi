<?php
/**
 * POST /api/v1/expenses — record a general expense.
 *
 * Reached through expenses.php, which has already authenticated. Also usable
 * directly. Mirrors api/add_general_expense.php's core fields.
 *
 * Attachments are deliberately NOT accepted here, same call as Condolences:
 * the web action files a receipt into the shared document library
 * (document_categories / documents), a subsystem this module does not
 * otherwise touch. A receipt can still be attached from the web.
 *
 * Category (optional): category_id, subcategory_id (GET /expenses/categories).
 * A category with charge_member = true is a Makato expense: send member_ids
 * (1–2000) and `amount` PER MEMBER; the saved amount is the total.
 *
 * `create` on `expenses` — leadership only.
 */

require_once __DIR__ . '/../../includes/api_bootstrap.php';
require_once __DIR__ . '/../../includes/api_expenses.php';

vk_api_cors();
vk_api_require_method(['POST']);

if (!isset($auth)) {
    $auth = vk_api_require_auth();
}

vk_api_require_permission($auth, 'create', 'expenses');

$body = vk_api_body();

$description = trim((string) ($body['description'] ?? ''));
if ($description === '') {
    vk_api_error(422, 'description_required', 'description is required.');
}

$amount = vk_api_expenses_amount($body['amount'] ?? null);

$date = trim((string) ($body['expense_date'] ?? ''));
if ($date === '') {
    $date = date('Y-m-d');
} else {
    $d = DateTime::createFromFormat('Y-m-d', $date);
    if (!$d || $d->format('Y-m-d') !== $date) {
        vk_api_error(422, 'invalid_date', 'expense_date must be in YYYY-MM-DD format.');
    }
}

// Category (optional), same rules as the web form (api/add_general_expense.php).
// A category "charged to members" (Makato: AGM, Uniform…) takes member_ids and
// `amount` is then PER MEMBER; the expense total is amount × members, and each
// member's balance goes down by their amount once the expense is approved.
[$pick, $why] = vk_gec_pick(vk_gec_all($pdo), $body['category_id'] ?? 0, $body['subcategory_id'] ?? 0);
if ($why !== null) {
    $code = ['category' => 'invalid_category', 'subcategory' => 'invalid_subcategory'][$why] ?? $why; // or subcategory_required
    vk_api_error(422, $code, vk_gec_message($why, false));
}

$memberId   = null;
$chargeIds  = [];
$amountEach = null;
if ($pick['charge_member']) {
    $chargeIds = vk_gec_member_ids($body['member_ids'] ?? []);
    if ($chargeIds === null) {
        vk_api_error(422, 'members_required', vk_gec_message('members', false));
    }
    $in = implode(',', array_fill(0, count($chargeIds), '?'));
    $chk = $pdo->prepare("SELECT customer_id FROM customers WHERE customer_id IN ($in) AND (status IS NULL OR status <> 'deleted')");
    $chk->execute($chargeIds);
    if (count($chk->fetchAll(PDO::FETCH_COLUMN)) !== count($chargeIds)) {
        vk_api_error(422, 'unknown_members', 'Some of member_ids are not members of this group.');
    }
    $amountEach = $amount;
    $amount = round($amountEach * count($chargeIds), 2);
} else {
    // Optional: charge this expense to one particular member. An unknown id is
    // silently treated as a whole-organization expense rather than storing a
    // dangling reference — same rule as api/add_general_expense.php.
    $memberId = vk_expense_member_id($body['member_id'] ?? null);
    if ($memberId !== null) {
        $chk = $pdo->prepare('SELECT COUNT(*) FROM customers WHERE customer_id = ?');
        $chk->execute([$memberId]);
        if ((int) $chk->fetchColumn() === 0) {
            $memberId = null;
        }
    }
}

$pdo->beginTransaction();
try {
    $st = $pdo->prepare(
        "INSERT INTO general_expenses (expense_date, description, amount, status, created_by, member_id, category_id, subcategory_id)
         VALUES (?, ?, ?, 'pending', ?, ?, ?, ?)"
    );
    $st->execute([$date, $description, $amount, (int) $auth['user_id'], $memberId, $pick['category_id'], $pick['subcategory_id']]);
    $newId = (int) $pdo->lastInsertId();
    if ($chargeIds) {
        $line = $pdo->prepare('INSERT INTO general_expense_members (expense_id, member_id, amount) VALUES (?, ?, ?)');
        foreach ($chargeIds as $mid) {
            $line->execute([$newId, $mid, $amountEach]);
        }
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    // general_expenses may be MyISAM (no rollback): never leave a half-saved expense.
    if (!empty($newId)) {
        $pdo->prepare('DELETE FROM general_expense_members WHERE expense_id = ?')->execute([$newId]);
        $pdo->prepare("DELETE FROM general_expenses WHERE id = ? AND status = 'pending'")->execute([$newId]);
    }
    throw $e;
}

$_SESSION['user_id'] = (int) $auth['user_id']; // logCreate() reads the session
logCreate('General Expenses', $description . ' — TSh ' . number_format($amount, 0)
    . ($chargeIds ? ' (' . count($chargeIds) . ' members × TSh ' . number_format($amountEach, 0) . ')' : ''), 'EXPENSE#' . $newId, (int) $auth['user_id']);

$row = vk_api_expenses_row(vk_api_expenses_load($pdo, $newId));
$row['actions'] = vk_api_expenses_actions($auth, $row['status']);
$row['charged_members'] = $chargeIds ? vk_api_expenses_charged_members($pdo, $newId) : [];

vk_api_ok([
    'expense' => $row,
    'message' => 'Expense recorded and awaiting review.',
], 201);
