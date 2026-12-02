<?php
/**
 * api/sms/request_sender.php — a group's leader asks BJP for a Sender ID (shared server).
 *
 * The request is kept in this group's own settings (group_settings.sms_sender_request);
 * bin/sms_sync.php carries it to the super-admin panel, where it is approved with the
 * name exactly as NextSMS registered it, or rejected. The group sees the outcome on its
 * SMS Settings page (the registry's tenants.sms).
 */
header('Content-Type: application/json');
require_once __DIR__ . '/../../roots.php';
require_once ROOT_DIR . '/includes/config.php';
require_once ROOT_DIR . '/includes/require_csrf.php';
require_once ROOT_DIR . '/core/permissions.php';
require_once ROOT_DIR . '/includes/activity_logger.php';
require_once ROOT_DIR . '/includes/sms_platform.php';

$is_sw = ($_SESSION['preferred_language'] ?? 'en') === 'sw';
$fail = static function (int $code, string $en, string $sw) use ($is_sw): never {
    http_response_code($code);
    echo json_encode(['success' => false, 'message' => $is_sw ? $sw : $en]);
    exit;
};

if (!isset($_SESSION['user_id'])) {
    $fail(401, 'Not authenticated.', 'Hujaingia kwenye mfumo.');
}
if (!isAdmin() && !canEdit('system_settings')) {
    $fail(403, 'Only the group leaders can request a Sender ID.', 'Ni viongozi wa kikundi pekee wanaoweza kuomba Sender ID.');
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $fail(405, 'Method not allowed.', 'Njia si sahihi.');
}
$plat = vk_sms_platform();
if ($plat === null) {
    $fail(400, 'This site uses its own SMS gateway: set it under SMS Settings.', 'Mfumo huu unatumia lango lake la SMS: liweke kwenye Mipangilio ya SMS.');
}
if ($plat['status'] === 'requested') {
    $fail(409, 'A request is already waiting for BJP Technologies.', 'Ombi tayari linasubiri BJP Technologies.');
}

$name = strtoupper(trim((string) ($_POST['sender_name'] ?? '')));
$reason = trim((string) ($_POST['reason'] ?? ''));
if (($why = vk_sms_sender_problem($name)) !== null) {
    $fail(422, $why, 'Sender ID ni herufi au namba 3 hadi 11 (nafasi, nukta au kistari vinaruhusiwa katikati).');
}
if (mb_strlen($reason) > 300) {
    $reason = mb_substr($reason, 0, 300);
}

$request = ['name' => $name, 'reason' => $reason, 'at' => date('Y-m-d H:i:s'), 'by' => (int) $_SESSION['user_id']];
$pdo->prepare("REPLACE INTO group_settings (setting_key, setting_value, updated_at) VALUES ('sms_sender_request', ?, NOW())")
    ->execute([json_encode($request, JSON_UNESCAPED_UNICODE)]);
logCreate('SMS', 'Sender ID request: ' . $name, 'SMS-SENDER');

echo json_encode(['success' => true, 'message' => $is_sw
    ? "Ombi la Sender ID \"$name\" limetumwa kwa BJP Technologies. Litaonekana hapa likishashughulikiwa."
    : "The request for Sender ID \"$name\" was sent to BJP Technologies. You will see the answer here."]);
