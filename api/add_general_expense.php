<?php
require_once __DIR__ . '/../includes/tenant.php'; // vk_storage_path(): this group's file storage
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/require_auth.php';  // must be logged in
require_once __DIR__ . '/../includes/require_csrf.php';  // valid CSRF token
require_once __DIR__ . '/../core/permissions.php';
require_once __DIR__ . '/../includes/expense_helpers.php';
require_once __DIR__ . '/../includes/upload_guard.php';
require_once __DIR__ . '/../includes/expense_categories.php'; // categories + expenses charged to members (Makato)
global $pdo;

header('Content-Type: application/json');
// Only leadership may create group expenses — ordinary members are view-only.
requirePermissionJson('create', 'expenses');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit();
}

// A too-large attachment makes PHP drop $_POST/$_FILES — report it clearly
// instead of a misleading "fill description and amount".
if (vk_post_exceeded_limit()) {
    $is_sw = ($_SESSION['preferred_language'] ?? 'en') === 'sw';
    echo json_encode(['success' => false, 'message' => vk_upload_limit_message($is_sw)]);
    exit();
}

$is_sw = ($_SESSION['preferred_language'] ?? 'en') === 'sw';
$expense_date = $_POST['expense_date'] ?? date('Y-m-d');
$description = trim((string) ($_POST['description'] ?? ''));
$amount = $_POST['amount'] ?? 0;
$user_id = $_SESSION['user_id'] ?? 0;
// Optional: charge this expense to one particular member (old single-member label). Empty = whole-org.
$member_id = vk_expense_member_id($_POST['member_id'] ?? null);

try {
    // Category (optional). A category "charged to members" takes many members and one
    // amount EACH; the expense's amount is then the total, and each member's balance
    // goes down by their amount once the expense is approved (Makato).
    [$pick, $why] = vk_gec_pick(vk_gec_all($pdo), $_POST['category_id'] ?? 0, $_POST['subcategory_id'] ?? 0);
    if ($why !== null) {
        throw new Exception(vk_gec_message($why, $is_sw));
    }
    $chargeIds = [];
    $amountEach = null;
    if ($pick['charge_member']) {
        $chargeIds = vk_gec_member_ids($_POST['member_ids'] ?? []);
        if ($chargeIds === null) {
            throw new Exception(vk_gec_message('members', $is_sw));
        }
        // Only real, current members; anything else is refused rather than dropped silently.
        $in = implode(',', array_fill(0, count($chargeIds), '?'));
        $chk = $pdo->prepare("SELECT customer_id FROM customers WHERE customer_id IN ($in) AND (status IS NULL OR status <> 'deleted')");
        $chk->execute($chargeIds);
        $found = array_map('intval', $chk->fetchAll(PDO::FETCH_COLUMN));
        if (count($found) !== count($chargeIds)) {
            throw new Exception($is_sw ? 'Baadhi ya wanachama waliochaguliwa hawapo. Pakia ukurasa upya.' : 'Some selected members no longer exist. Reload the page.');
        }
        $amountEach = vk_gec_amount($amount);
        if ($amountEach === null) {
            throw new Exception(vk_gec_message('amount', $is_sw));
        }
        $amount = round($amountEach * count($chargeIds), 2);
        $member_id = null; // the members are in general_expense_members
    }
    if ($description === '' || empty($amount)) {
        throw new Exception("Tafadhali jaza maelezo na kiasi.");
    }

    // If a member was chosen, make sure they actually exist; otherwise treat as
    // a whole-organization expense rather than storing a dangling id.
    if ($member_id !== null) {
        $chk = $pdo->prepare("SELECT COUNT(*) FROM customers WHERE customer_id = ?");
        $chk->execute([$member_id]);
        if ((int) $chk->fetchColumn() === 0) {
            $member_id = null;
        }
    }

    $pdo->beginTransaction();
    $stmt = $pdo->prepare("INSERT INTO general_expenses (expense_date, description, amount, status, created_by, member_id, category_id, subcategory_id) VALUES (?, ?, ?, 'pending', ?, ?, ?, ?)");
    $stmt->execute([$expense_date, $description, $amount, $user_id, $member_id, $pick['category_id'], $pick['subcategory_id']]);
    $new_id = $pdo->lastInsertId();
    if ($chargeIds) {
        $line = $pdo->prepare('INSERT INTO general_expense_members (expense_id, member_id, amount) VALUES (?, ?, ?)');
        foreach ($chargeIds as $mid) {
            $line->execute([$new_id, $mid, $amountEach]);
        }
    }
    $pdo->commit();
    $saved = true; // expense + member lines are in; a later attachment problem must not remove them

    // ── ATTACHMENTS HANDLING ──
    if (!empty($_FILES['attachments']['name'][0])) {
        $upload_dir = vk_storage_path('uploads/document_library') . '/';
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }

        $allowed_types = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'gif'];
        $attachment_names = $_POST['attachment_names'] ?? [];

        foreach ($_FILES['attachments']['name'] as $i => $filename) {
            if ($_FILES['attachments']['error'][$i] === UPLOAD_ERR_OK) {
                $tmp_name = $_FILES['attachments']['tmp_name'][$i];
                $file_size = $_FILES['attachments']['size'][$i];
                $file_ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

                if (in_array($file_ext, $allowed_types) && $file_size <= 10 * 1024 * 1024) {
                    $custom_name = !empty($attachment_names[$i]) ? $attachment_names[$i] : "General Expense Doc - " . $description;
                    $new_filename = uniqid('exp_') . '.' . $file_ext;
                    $target_file = $upload_dir . $new_filename;
                    $db_path = 'uploads/document_library/' . $new_filename;

                    if (move_uploaded_file($tmp_name, $target_file)) {
                        // 1. Find or create the "General Expense" category
                        $cat_name = "General Expense";
                        $cat_name_sw = "Matumizi ya Kawaida";
                        $stmt_cat = $pdo->prepare("SELECT id FROM document_categories WHERE category_name = ?");
                        $stmt_cat->execute([$cat_name]);
                        $category_id = $stmt_cat->fetchColumn();

                        if (!$category_id) {
                            $stmt_new_cat = $pdo->prepare("INSERT INTO document_categories (category_name, category_name_sw, color) VALUES (?, ?, ?)");
                            $stmt_new_cat->execute([$cat_name, $cat_name_sw, '#0d6efd']);
                            $category_id = $pdo->lastInsertId();
                        }

                        // 2. Insert into documents table for Library
                        $stmt_doc = $pdo->prepare("INSERT INTO documents (
                            document_name, description, file_path, original_filename,
                            file_size, file_type, category_id, access_level, uploaded_by, tags,
                            related_type, related_id
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, 'private', ?, ?, 'general_expense', ?)");

                        $stmt_doc->execute([
                            $custom_name,
                            "Receipt for expense: $description (Expense ID: $new_id)",
                            $db_path,
                            $filename,
                            $file_size,
                            $file_ext,
                            $category_id,
                            $user_id,
                            "General, Expense, Receipt",
                            $new_id
                        ]);
                    }
                }
            }
        }
    }

    // ── Activity Log ──────────────────────────────────────────────────────────
    require_once __DIR__ . '/../includes/activity_logger.php';
    $log_desc = $is_sw
        ? "Matumizi ya kawaida yamewasilishwa: $description (TZS " . number_format($amount, 2) . ")"
        : "General expense submitted: $description (TZS " . number_format($amount, 2) . ")";
    logCreate('General Expenses', $description . ($chargeIds ? ' (' . count($chargeIds) . ' members × TSh ' . number_format($amountEach, 0) . ')' : ''), "EXPENSE#$new_id");
    // ─────────────────────────────────────────────────────────────────────────

    $msg = $is_sw ? 'Matumizi yamehifadhiwa na yanasubiri idhini.' : 'General expense recorded and awaiting approval.';
    echo json_encode(['success' => true, 'message' => $msg]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    // general_expenses may be MyISAM (no rollback): never leave a half-saved expense.
    if (!empty($new_id) && empty($saved)) {
        $pdo->prepare('DELETE FROM general_expense_members WHERE expense_id = ?')->execute([(int) $new_id]);
        $pdo->prepare("DELETE FROM general_expenses WHERE id = ? AND status = 'pending'")->execute([(int) $new_id]);
    }
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>
