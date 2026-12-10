<?php
/**
 * sso.php — route `sso`: the central portal's one-click login into this group
 * (includes/portal.php). GET /sso?t=<ticket>
 *
 * The ticket must be signed by the portal, name THIS group, be at most two minutes
 * old and never used before; the person must still be an active login here with
 * the same phone, and the group's portal setting (tenants.portal: off / leaders /
 * all) must still let them in. Then they are logged in exactly like the login form does
 * (includes/login_session.php). Anything wrong → a plain message and the normal
 * login. Only on the shared multi-group server; a single site has no portal.
 */
require_once __DIR__ . '/roots.php';
require_once __DIR__ . '/includes/portal.php';
require_once __DIR__ . '/includes/activity_logger.php';

header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

$tenant = function_exists('vk_tenant_current') ? vk_tenant_current() : null;
if ($tenant === null) {
    http_response_code(404);
    exit('Not found');
}

$is_sw = ($_SESSION['preferred_language'] ?? 'sw') !== 'en';
$fail = static function (string $reason, int $uid = 0) use ($is_sw): never {
    logFailedLogin('portal', 'portal ticket: ' . $reason, $uid);
    http_response_code(400);
    $msg = htmlspecialchars(vk_portal_sso_message($reason, $is_sw));
    $btn = $is_sw ? 'Ingia hapa' : 'Log in here';
    echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">'
       . '<title>Vikundi</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"></head>'
       . '<body class="bg-light d-flex align-items-center" style="min-height:100vh"><div class="container" style="max-width:480px">'
       . '<div class="card shadow-sm border-0"><div class="card-body p-4 text-center">'
       . '<p class="mb-4">' . $msg . '</p><a class="btn btn-primary rounded-pill px-4" href="login">' . $btn . '</a>'
       . '</div></div></div></body></html>';
    exit;
};

$ticket = (string) ($_GET['t'] ?? '');
$publicKey = vk_portal_public_key();
if ($ticket === '' || $publicKey === '') {
    $fail($publicKey === '' ? 'not set up' : 'format');
}

[$claims, $why] = vk_portal_ticket_read($ticket, $publicKey, (string) $tenant['subdomain']);
if ($claims === null) {
    $fail($why);
}
// Single use: recorded before anything else, so a copied link fails even if the rest would pass.
if (!vk_portal_claim_jti($pdo, $claims['jti'], $claims['uid'], $_SERVER['REMOTE_ADDR'] ?? null)) {
    $fail('used', $claims['uid']);
}

$st = $pdo->prepare("SELECT u.*, r.role_name AS portal_role FROM users u LEFT JOIN roles r ON r.role_id = u.role_id WHERE u.user_id = ? AND u.status = 'active'");
$st->execute([$claims['uid']]);
$user = $st->fetch(PDO::FETCH_ASSOC);
// Still the same person: the phone the portal knew must still be theirs here.
if (!$user || vk_portal_phone($user['phone'] ?? '') !== $claims['ph']) {
    $fail('account', $claims['uid']);
}
// The group's setting decides now, not when the directory was last refreshed
// (e.g. UKUU: leaders only — a member is refused even with a valid ticket).
if (!vk_portal_role_allowed(vk_portal_access_mode($tenant), $user['portal_role'] ?? null, $user['user_role'] ?? null)) {
    $fail('not allowed', $claims['uid']);
}
unset($user['portal_role']);

require_once __DIR__ . '/includes/login_session.php';
$landing = vk_login_establish($pdo, $user, 'portal');
header('Location: ' . $landing);
exit;
