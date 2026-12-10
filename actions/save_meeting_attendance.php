<?php
// actions/save_meeting_attendance.php — record present/absent per member.
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/require_auth.php';  // audit B3
require_once __DIR__ . '/../includes/require_csrf.php';  // audit H6
require_once __DIR__ . '/../core/permissions.php';
require_once __DIR__ . '/../includes/activity_logger.php';
require_once __DIR__ . '/../includes/meeting_helpers.php';

header('Content-Type: application/json');
requirePermissionJson('edit', 'meetings'); // audit H3

$is_sw = ($_SESSION['preferred_language'] ?? 'en') === 'sw';
$user_id = (int) ($_SESSION['user_id'] ?? 0);
$meeting_id = isset($_POST['meeting_id']) && ctype_digit((string) $_POST['meeting_id']) ? (int) $_POST['meeting_id'] : 0;

if ($meeting_id <= 0) {
    echo json_encode(['success' => false, 'message' => $is_sw ? 'Mkutano haujapatikana.' : 'Meeting not found.']);
    exit;
}

// Only the ticked members are posted (present[]); the list itself comes from the
// database. Posting every member's id too used to send ~2 fields per member,
// close to PHP's max_input_vars (1000) for a group of 400+: past it, PHP drops
// fields silently and ticks would be lost (2026-12).

try {
    $meeting = $pdo->prepare("SELECT id FROM meetings WHERE id = ?");
    $meeting->execute([$meeting_id]);
    if (!$meeting->fetchColumn()) {
        echo json_encode(['success' => false, 'message' => $is_sw ? 'Mkutano haujapatikana.' : 'Meeting not found.']);
        exit;
    }

    $upsert = $pdo->prepare("
        INSERT INTO meeting_attendance (meeting_id, member_id, status, marked_by)
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE status = VALUES(status), marked_by = VALUES(marked_by)
    ");

    $roster = $pdo->query('SELECT c.customer_id FROM customers c WHERE ' . vk_meeting_roster_where('c'))->fetchAll(PDO::FETCH_COLUMN);
    $plan = vk_attendance_plan($roster, $_POST['present'] ?? []);

    $pdo->beginTransaction();
    foreach ($plan as $mid => $status) {
        $upsert->execute([$meeting_id, $mid, $status, $user_id]);
    }
    $pdo->commit();
    $count = count($plan);
    $presentCount = count(array_filter($plan, static fn($s) => $s === 'present'));

    logUpdate('Meetings', "Attendance ($presentCount/$count present)", "MEETING#$meeting_id");

    echo json_encode([
        'success' => true,
        'message' => $is_sw ? 'Mahudhurio yamehifadhiwa.' : 'Attendance saved.',
        'present' => $presentCount, // ticked members on the list
        'total'   => $count,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
