<?php
/**
 * GET /api/v1/sms/audience?audience=all|owing|leaders&message=… — before
 * sending to a group of members: how many it reaches, how many SMS that is,
 * what it costs and how many are left.
 *
 *   audience  all      every active member
 *             owing    active members behind on contributions today
 *             leaders  Chairperson, Secretary, Treasurer
 *   message   optional; used to count SMS parts (a long message is 2+ SMS each)
 *
 *   { "audience": "owing", "count": 57, "sms": 57, "cost": 1425, "left": 3800 }
 *
 * Mirrors the `audience` action of api/sms_center.php
 * (includes/sms_audiences.php). One SMS per phone: two members on one number
 * get one. cost/left are null when the group has no prepaid SMS set up.
 *
 * Leadership only (`create` on `message_center`).
 */

require_once __DIR__ . '/../../includes/api_bootstrap.php';
require_once __DIR__ . '/../../includes/api_communication.php';
require_once __DIR__ . '/../../includes/sms_audiences.php';
require_once __DIR__ . '/../../includes/sms_platform.php';

vk_api_cors();
vk_api_require_method(['GET']);

$auth = vk_api_require_auth();
vk_api_comm_require_leader($auth, 'SMS is available to leadership only.');

$audience = (string) ($_GET['audience'] ?? '');
if (!in_array($audience, ['all', 'owing', 'leaders'], true)) {
    vk_api_error(422, 'invalid_audience', 'audience must be all, owing or leaders.');
}

$count = count(vk_aud_members($pdo, $audience));
$partsEach = max(1, vk_sms_parts(trim((string) ($_GET['message'] ?? ''))));
$plat = vk_sms_platform();

vk_api_ok([
    'audience' => $audience,
    'label'    => ['en' => vk_aud_names()[$audience][0], 'sw' => vk_aud_names()[$audience][1]],
    'count'    => $count,
    'sms'      => $count * $partsEach,
    'cost'     => $plat ? round($count * $partsEach * (float) $plat['price']) : null,
    'left'     => $plat ? vk_sms_balance($pdo, $plat)['left'] : null,
]);
