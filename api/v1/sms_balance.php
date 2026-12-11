<?php
/**
 * GET /api/v1/sms/balance — this group's prepaid SMS: how many are left.
 *
 *   { "sms": { "available": true, "sender_id": "BJP TECH", "bought": 5000,
 *              "sent": 1200, "left": 3800, "low": false, "price": 25 } }
 *
 * Groups buy SMS bundles from BJP; each SMS part sent counts against what was
 * bought (includes/sms_platform.php). `low` is true at 100 left or 10% of what
 * was bought, the same warning as the web dashboard. `available` is false when
 * the group has no approved Sender ID yet (no SMS can be sent); the numbers
 * are then null.
 *
 * Leadership only (`create` on `message_center`), like the rest of SMS.
 */

require_once __DIR__ . '/../../includes/api_bootstrap.php';
require_once __DIR__ . '/../../includes/api_communication.php';
require_once __DIR__ . '/../../includes/sms_platform.php';

vk_api_cors();
vk_api_require_method(['GET']);

$auth = vk_api_require_auth();
vk_api_comm_require_leader($auth, 'SMS is available to leadership only.');

$plat = vk_sms_platform();
if ($plat === null || ($plat['sender_id'] ?? '') === '' || empty($plat['enabled'])) {
    vk_api_ok(['sms' => [
        'available' => false, 'sender_id' => $plat['sender_id'] ?? null,
        'bought' => null, 'sent' => null, 'left' => null, 'low' => null, 'price' => null,
    ]]);
}

$bal = vk_sms_balance($pdo, $plat);
vk_api_ok(['sms' => [
    'available' => true,
    'sender_id' => (string) $plat['sender_id'],
    'bought'    => $bal['bought'],
    'sent'      => $bal['sent'],
    'left'      => $bal['left'],
    'low'       => vk_sms_low($bal['left'], $bal['bought']),
    'price'     => (float) $plat['price'],
]]);
