<?php
/**
 * POST api/manage_expense_categories — leaders manage the Other Expenses categories
 * (includes/expense_categories.php).
 *
 *   action=list                                        every category (active and off)
 *   action=add     name, parent_id?, charge_member?    new category, or a sub-category under parent_id
 *   action=rename  id, name
 *   action=toggle  id                                  switch on/off (never deleted: old expenses keep their label)
 *   action=charge  id, charge_member                   top-level only: does it cut members' balances?
 *
 * Changing "charge_member" only affects NEW expenses: one already saved keeps its members.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/require_auth.php';  // must be logged in
require_once __DIR__ . '/../includes/require_csrf.php';  // valid CSRF token
require_once __DIR__ . '/../core/permissions.php';
require_once __DIR__ . '/../includes/activity_logger.php';
require_once __DIR__ . '/../includes/expense_categories.php';
global $pdo;

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit();
}

$is_sw  = ($_SESSION['preferred_language'] ?? 'en') === 'sw';
$action = (string) ($_POST['action'] ?? 'list');

if ($action === 'list') {
    requirePermissionJson('view', 'expenses');
    echo json_encode(['success' => true, 'data' => vk_gec_tree(vk_gec_all($pdo), false)]);
    exit();
}

// Changing the list is a leadership action, like editing an expense.
requirePermissionJson('edit', 'expenses');

try {
    $cats = vk_gec_all($pdo);
    $byId = [];
    foreach ($cats as $c) {
        $byId[(int) $c['id']] = $c;
    }
    $id  = (int) ($_POST['id'] ?? 0);
    $row = $byId[$id] ?? null;
    if ($action !== 'add' && !$row) {
        throw new Exception($is_sw ? 'Aina haijapatikana.' : 'Category not found.');
    }

    switch ($action) {
        case 'add':
            $name = vk_gec_clean_name($_POST['name'] ?? '');
            if ($name === null) {
                throw new Exception(vk_gec_message('name', $is_sw));
            }
            $parentId = (int) ($_POST['parent_id'] ?? 0) ?: null;
            if ($parentId !== null && (!isset($byId[$parentId]) || !empty($byId[$parentId]['parent_id']))) {
                throw new Exception(vk_gec_message('category', $is_sw)); // only one level of sub-categories
            }
            if (vk_gec_name_taken($cats, $name, $parentId)) {
                throw new Exception(vk_gec_message('duplicate', $is_sw));
            }
            // A sub-category follows its parent's switch.
            $charge = $parentId !== null ? (int) $byId[$parentId]['charge_member'] : (int) !empty($_POST['charge_member']);
            $pdo->prepare('INSERT INTO general_expense_categories (name, parent_id, charge_member, sort_order, created_by) VALUES (?, ?, ?, ?, ?)')
                ->execute([$name, $parentId, $charge, count($cats) + 1, $_SESSION['user_id'] ?? null]);
            logCreate('Expense Categories', $name . ($parentId ? ' (under ' . $byId[$parentId]['name'] . ')' : '') . ($charge ? ' [charged to members]' : ''), 'GEC#' . $pdo->lastInsertId());
            break;

        case 'rename':
            $name = vk_gec_clean_name($_POST['name'] ?? '');
            if ($name === null) {
                throw new Exception(vk_gec_message('name', $is_sw));
            }
            $parentId = (int) ($row['parent_id'] ?? 0) ?: null;
            if (vk_gec_name_taken($cats, $name, $parentId, $id)) {
                throw new Exception(vk_gec_message('duplicate', $is_sw));
            }
            $pdo->prepare('UPDATE general_expense_categories SET name = ? WHERE id = ?')->execute([$name, $id]);
            logUpdate('Expense Categories', $row['name'] . ' → ' . $name, 'GEC#' . $id);
            break;

        case 'toggle':
            $new = $row['status'] === 'active' ? 'inactive' : 'active';
            $pdo->prepare('UPDATE general_expense_categories SET status = ? WHERE id = ?')->execute([$new, $id]);
            logUpdate('Expense Categories', $row['name'] . ': ' . $row['status'] . ' → ' . $new, 'GEC#' . $id);
            break;

        case 'charge':
            if (!empty($row['parent_id'])) {
                throw new Exception($is_sw ? 'Badilisha hili kwenye aina kuu.' : 'Change this on the main category.');
            }
            $charge = (int) !empty($_POST['charge_member']);
            $pdo->prepare('UPDATE general_expense_categories SET charge_member = ? WHERE id = ? OR parent_id = ?')->execute([$charge, $id, $id]);
            logUpdate('Expense Categories', $row['name'] . ': charged to members ' . ((int) $row['charge_member'] ? 'on' : 'off') . ' → ' . ($charge ? 'on' : 'off'), 'GEC#' . $id);
            break;

        default:
            throw new Exception('Unknown action.');
    }

    echo json_encode(['success' => true, 'message' => $is_sw ? 'Imehifadhiwa.' : 'Saved.', 'data' => vk_gec_tree(vk_gec_all($pdo), false)]);
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
