<?php
/**
 * POST /api/v1/auth/portal
 *
 * The app's sign-in through the central portal: exchanges a one-time portal
 * ticket (from the portal's POST /api/v1/groups/{id}/open) for this group's
 * normal access + refresh tokens. Everything after this is the usual group API.
 *
 * The same checks as the web's one-click login (sso.php), in the same order:
 * signed by the portal, made for THIS group, at most two minutes old, never used
 * before; the person is still an active login here with the same phone; and the
 * group's portal setting (off / leaders / all) still lets them in. Only on the
 * shared multi-group server; a single site has no portal.
 *
 * Body: {"ticket": "..."}
 */

require_once __DIR__ . '/../../../includes/api_bootstrap.php';
require_once __DIR__ . '/../../../includes/activity_logger.php';
require_once __DIR__ . '/../../../includes/portal.php';

vk_api_cors();
vk_api_require_method(['POST']);

$tenant = function_exists('vk_tenant_current') ? vk_tenant_current() : null;
if ($tenant === null) {
    vk_api_error(404, 'not_found', 'This server has no central portal.');
}
if (vk_api_secret() === null) {
    vk_api_error(500, 'server_misconfigured', 'The API is not configured for authentication.');
}

$sw = vk_portal_api_lang(null, $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? null) === 'sw';
$refuse = static function (int $http, string $code, string $reason, int $uid = 0) use ($sw): never {
    logFailedLogin('portal app', 'portal ticket: ' . $reason, $uid);
    vk_api_error($http, $code, vk_portal_sso_message($reason, $sw));
    exit;
};

$ticket = trim((string) (vk_api_body()['ticket'] ?? ''));
$publicKey = vk_portal_public_key();
if ($publicKey === '') {
    $refuse(503, 'portal_not_set_up', 'not set up');
}
if ($ticket === '') {
    vk_api_error(422, 'ticket_required', 'A portal ticket is required.');
}

[$claims, $why] = vk_portal_ticket_read($ticket, $publicKey, (string) $tenant['subdomain']);
if ($claims === null) {
    $refuse(401, $why === 'expired' ? 'ticket_expired' : 'ticket_invalid', $why);
}
// Single use, recorded before anything else (shared with the web /sso: one ticket, one sign-in).
if (!vk_portal_claim_jti($pdo, $claims['jti'], $claims['uid'], $_SERVER['REMOTE_ADDR'] ?? null)) {
    $refuse(401, 'ticket_used', 'used', $claims['uid']);
}

$st = $pdo->prepare("SELECT u.*, r.role_name AS portal_role FROM users u LEFT JOIN roles r ON r.role_id = u.role_id WHERE u.user_id = ? AND u.status = 'active'");
$st->execute([$claims['uid']]);
$user = $st->fetch(PDO::FETCH_ASSOC);
if (!$user || vk_portal_phone($user['phone'] ?? '') !== $claims['ph']) {
    $refuse(403, 'account_unavailable', 'account', $claims['uid']);
}
if (!vk_portal_role_allowed(vk_portal_access_mode($tenant), $user['portal_role'] ?? null, $user['user_role'] ?? null)) {
    $refuse(403, 'not_allowed', 'not allowed', $claims['uid']);
}

$userId = (int) $user['user_id'];
$roleId = (int) ($user['role_id'] ?? 0);

$access  = vk_api_issue_access_token($userId, $roleId);
$refresh = vk_api_issue_refresh_token($pdo, $userId, $_SERVER['HTTP_USER_AGENT'] ?? null);

$pdo->prepare('UPDATE users SET last_login = NOW() WHERE user_id = ?')->execute([$userId]);

$fullname = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?: $user['username'];
logLogin($userId, $fullname . ' (Vikundi portal app)');

// The same answer as POST /api/v1/auth/login, so the app stores it the same way.
vk_api_ok([
    'access_token'  => $access,
    'refresh_token' => $refresh,
    'token_type'    => 'Bearer',
    'expires_in'    => VK_API_ACCESS_TTL,
    'user'          => [
        'user_id'   => $userId,
        'username'  => (string) $user['username'],
        'full_name' => $fullname,
        'role_id'   => $roleId,
        'role'      => (string) ($user['user_role'] ?? ''),
        'language'  => (string) ($user['preferred_language'] ?? 'en'),
        'member_id' => vk_api_member_id($userId),
    ],
]);
