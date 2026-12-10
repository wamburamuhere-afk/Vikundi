<?php
/**
 * POST api/update_general_expense — edit a general expense while it is still Pending
 * (includes/expense_edit.php). Fields: expense_id, expense_date, amount, description.
 * Once Reviewed it is no longer edited: the checker has already seen it.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/require_auth.php';  // must be logged in
require_once __DIR__ . '/../includes/require_csrf.php';  // valid CSRF token
require_once __DIR__ . '/../core/permissions.php';
require_once __DIR__ . '/../includes/activity_logger.php';
require_once __DIR__ . '/../includes/expense_edit.php';
global $pdo;

header('Content-Type: application/json');
// Only leadership may edit.
requirePermissionJson('edit', 'expenses');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit();
}

$is_sw = ($_SESSION['preferred_language'] ?? 'en') === 'sw';
$id = (int) ($_POST['expense_id'] ?? 0);

try {
    if ($id <= 0) {
        throw new Exception($is_sw ? 'Rekodi haijapatikana.' : 'Record not found.');
    }
    [$values, $why] = vk_expense_edit_check('general', $_POST, $is_sw);
    if ($why !== null) {
        throw new Exception($why);
    }

    $pdo->beginTransaction();
    $cur = $pdo->prepare('SELECT status, amount FROM general_expenses WHERE id = ? FOR UPDATE');
    $cur->execute([$id]);
    $row = $cur->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        throw new Exception($is_sw ? 'Rekodi haijapatikana.' : 'Record not found.');
    }
    // Only while Pending: a reviewed, approved or paid record is never changed here.
    if (!vk_expense_editable($row['status'])) {
        throw new Exception($is_sw ? 'Inaweza kuhaririwa ikiwa bado inasubiri (Pending) tu.' : 'Only a Pending record can be edited.');
    }
    // An expense charged to members (Makato): the amount sent is per member; every
    // member's line takes it and the expense total is amount × members.
    $lines = 0;
    try {
        $c = $pdo->prepare('SELECT COUNT(*) FROM general_expense_members WHERE expense_id = ?');
        $c->execute([$id]);
        $lines = (int) $c->fetchColumn();
    } catch (Throwable $e) {
        $lines = 0; // table not migrated yet
    }
    $total = $lines > 0 ? round($values['amount'] * $lines, 2) : $values['amount'];
    // Guarded by the status too, so a record reviewed meanwhile is not changed.
    $pdo->prepare("UPDATE general_expenses SET expense_date = ?, amount = ?, description = ? WHERE id = ? AND status = 'pending'")
        ->execute([$values['expense_date'], $total, $values['description'], $id]);
    if ($lines > 0) {
        $pdo->prepare('UPDATE general_expense_members SET amount = ? WHERE expense_id = ?')->execute([$values['amount'], $id]);
        $values['amount'] = $total; // for the audit line
    }
    logUpdate('Expenses', 'General expense #' . $id . ': TSh ' . number_format((float) $row['amount'], 0) . ' → TSh ' . number_format($values['amount'], 0), 'GEXP#' . $id);
    $pdo->commit();

    echo json_encode(['success' => true, 'message' => $is_sw ? 'Mabadiliko yamehifadhiwa.' : 'Changes saved.']);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
