<?php
/**
 * portal/src/api.php — the central portal's JSON API for the mobile app.
 * Base: https://vikundi.bjptechnologies.co.tz/api/v1   (docs/PORTAL_APP_API.md)
 *
 * The same rules as the portal's web pages (portal/src/pages.php), through the same
 * functions (portal/src/data.php): codes, limits, lockout and audit are shared, so
 * the app and the website can never disagree about who may sign in.
 *
 * No cookies and no session. The app signs in with phone + password (or an SMS
 * code the first time) and gets an opaque token, sent as `Authorization: Bearer`.
 * Tokens live in portal_api_tokens, stored only as sha256; signing out or setting
 * a new password revokes them. To open a group the app asks for a one-time ticket
 * (60 seconds) and exchanges it at the group's own POST /api/v1/auth/portal for
 * that group's normal app tokens.
 */

require_once __DIR__ . '/core.php';
require_once __DIR__ . '/data.php';
require_once __DIR__ . '/../../includes/api_auth.php'; // vk_api_bearer_token()

const VP_API_SETUP_TTL = 900; // a verified SMS code lets the password be set for 15 minutes

function api_send(int $status, array $payload): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function api_ok(array $data, int $status = 200): never
{
    api_send($status, ['status' => 'success', 'data' => $data]);
}

/** One error shape for every failure, the same as the groups' API: status, code, message. */
function api_fail(int $status, string $code, int $n = 0, ?string $message = null): never
{
    api_send($status, ['status' => 'error', 'code' => $code, 'message' => $message ?? portal_message($code, $n)]);
}

function api_body(): array
{
    static $body = null;
    if ($body === null) {
        $type = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
        if (stripos($type, 'application/json') !== false) {
            $d = json_decode((string) file_get_contents('php://input'), true);
            $body = is_array($d) ? $d : [];
        } else {
            $body = $_POST;
        }
    }
    return $body;
}

function api_str(string $key): string
{
    $v = api_body()[$key] ?? '';
    return is_scalar($v) ? trim((string) $v) : '';
}

function api_iso(int $ts): string
{
    return date('c', $ts);
}

/** A phone from the body that is valid and in at least one group, or a refusal. */
function api_group_phone(): string
{
    if (ip_count('phone_lookup', 15) >= 30) {
        api_fail(429, 'too_many_tries');
    }
    $phone = vk_portal_phone(api_str('phone'));
    if ($phone === '') {
        api_fail(422, 'invalid_phone');
    }
    audit($phone, 'phone_lookup', 'app');
    if (!my_groups($phone)) {
        api_fail(404, 'not_in_any_group');
    }
    return $phone;
}

function api_groups(string $phone): array
{
    $c = portal_config();
    return array_map(
        static fn (array $g): array => vk_portal_api_group($g, (string) $c['base_domain'], (string) ($c['group_url'] ?? '')),
        my_groups($phone)
    );
}

function api_new_token(string $kind, string $phone, ?int $accountId, ?string $purpose, int $expiresAt): string
{
    $token = vk_portal_api_new_token();
    portal_db()->prepare('INSERT INTO portal_api_tokens (kind, token_hash, phone, account_id, purpose, expires_at, device, ip)
                          VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$kind, vk_portal_api_token_hash($token), $phone, $accountId, $purpose, date('Y-m-d H:i:s', $expiresAt),
                   mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 120) ?: null, client_ip()]);
    return $token;
}

/** A signed-in answer: a new app session plus the person's groups. */
function api_signed_in(int $accountId, string $phone, int $status = 200): never
{
    $now = time();
    $expires = vk_portal_api_session_expiry($now, $now);
    $token = api_new_token('session', $phone, $accountId, null, $expires);
    api_ok([
        'token'        => $token,
        'token_type'   => 'Bearer',
        'expires_at'   => api_iso($expires),
        'phone_masked' => vk_portal_mask_phone($phone),
        'groups'       => api_groups($phone),
    ], $status);
}

/** The signed-in account behind the Bearer token, or 401. Each use moves the 30-day expiry on. */
function api_account(): array
{
    $token = vk_api_bearer_token($_SERVER);
    if ($token === '' || !str_starts_with($token, 'vkp_')) {
        api_fail(401, 'unauthenticated', 0, t('Ingia tena.', 'Please sign in again.'));
    }
    $db = portal_db();
    $st = $db->prepare("SELECT t.id, t.created_at, a.id AS account_id, a.phone
                          FROM portal_api_tokens t JOIN portal_accounts a ON a.id = t.account_id AND a.phone = t.phone
                         WHERE t.token_hash = ? AND t.kind = 'session' AND t.revoked_at IS NULL AND t.expires_at > NOW()");
    $st->execute([vk_portal_api_token_hash($token)]);
    $row = $st->fetch();
    $now = time();
    $created = $row ? strtotime((string) $row['created_at']) : 0;
    if (!$row || $now >= $created + 90 * 86400) { // 90 days at most, however often it is used
        api_fail(401, 'unauthenticated', 0, t('Ingia tena.', 'Please sign in again.'));
    }
    $db->prepare('UPDATE portal_api_tokens SET last_used_at = NOW(), expires_at = ? WHERE id = ?')
       ->execute([date('Y-m-d H:i:s', vk_portal_api_session_expiry($created, $now)), $row['id']]);
    return ['token_id' => (int) $row['id'], 'account_id' => (int) $row['account_id'], 'phone' => (string) $row['phone']];
}

// ── endpoints ───────────────────────────────────────────────────────────────

/** POST /auth/start {phone} → next: "password" (has an account) or "code" (SMS sent, first time). */
function api_start(): never
{
    $phone = api_group_phone();
    if (account_by_phone($phone)) {
        api_ok(['next' => 'password', 'phone_masked' => vk_portal_mask_phone($phone)]);
    }
    $why = send_code($phone, 'setup');
    if ($why !== null) {
        api_fail($why === 'wait' || $why === 'too_many_codes' ? 429 : 503, $why);
    }
    api_ok(['next' => 'code', 'purpose' => 'setup', 'phone_masked' => vk_portal_mask_phone($phone), 'code_expires_in' => 600]);
}

/** POST /auth/code/send {phone, purpose: setup|reset} — resend, or "forgot password" (reset). */
function api_code_send(): never
{
    $phone = api_group_phone();
    // A reset needs an account to reset; without one it is the first setup.
    $purpose = api_str('purpose') === 'reset' && account_by_phone($phone) ? 'reset' : 'setup';
    $why = send_code($phone, $purpose);
    if ($why !== null) {
        api_fail($why === 'wait' || $why === 'too_many_codes' ? 429 : 503, $why);
    }
    api_ok(['purpose' => $purpose, 'phone_masked' => vk_portal_mask_phone($phone), 'code_expires_in' => 600]);
}

/** POST /auth/code/verify {phone, purpose, code} → setup_token (15 minutes, once) for /auth/password. */
function api_code_verify(): never
{
    if (ip_count('code_wrong', 15) >= 20) {
        api_fail(429, 'too_many_tries');
    }
    $phone = vk_portal_phone(api_str('phone'));
    if ($phone === '') {
        api_fail(422, 'invalid_phone');
    }
    $purpose = api_str('purpose') === 'reset' ? 'reset' : 'setup';
    $why = check_code($phone, $purpose, api_str('code'));
    if ($why !== null) {
        api_fail($why === 'code_wrong' ? 422 : 410, $why);
    }
    $acc = account_by_phone($phone);
    $token = api_new_token('setup', $phone, $acc ? (int) $acc['id'] : null, $purpose, time() + VP_API_SETUP_TTL);
    api_ok(['setup_token' => $token, 'expires_in' => VP_API_SETUP_TTL]);
}

/** POST /auth/password {setup_token, password} → sets the password, signs in (201). */
function api_password(): never
{
    $token = api_str('setup_token');
    $db = portal_db();
    $st = $db->prepare("SELECT id, phone FROM portal_api_tokens
                         WHERE token_hash = ? AND kind = 'setup' AND revoked_at IS NULL AND expires_at > NOW()");
    $st->execute([vk_portal_api_token_hash($token)]);
    $row = $token === '' ? false : $st->fetch();
    if (!$row) {
        api_fail(410, 'setup_expired');
    }
    $phone = (string) $row['phone'];
    $pw = is_string(api_body()['password'] ?? null) ? api_body()['password'] : '';
    $why = vk_portal_password_problem($pw, $phone);
    if ($why !== null) {
        api_send(422, ['status' => 'error', 'code' => 'password_' . $why, 'message' => vk_portal_password_message($why, sw())]);
    }
    // Used up before the password is saved: a token copied mid-way cannot set a second one.
    $use = $db->prepare('UPDATE portal_api_tokens SET revoked_at = NOW(), last_used_at = NOW() WHERE id = ? AND revoked_at IS NULL');
    $use->execute([$row['id']]);
    if ($use->rowCount() !== 1) {
        api_fail(410, 'setup_expired');
    }
    $id = save_password($phone, $pw); // also signs every other app session of this account out
    api_signed_in($id, $phone, 201);
}

/** POST /auth/login {phone, password} */
function api_login(): never
{
    if (ip_count('login_failed', 15) >= 20) {
        api_fail(429, 'too_many_tries');
    }
    $phone = vk_portal_phone(api_str('phone'));
    if ($phone === '') {
        api_fail(422, 'invalid_phone');
    }
    [$id, $why, $n] = check_password($phone, is_string(api_body()['password'] ?? null) ? api_body()['password'] : '');
    if ($id === null) {
        // Unknown phone and wrong password look the same to the app (no account discovery here;
        // /auth/start already tells a group member which step comes next).
        $code = $why === 'no_account' ? 'wrong_password' : $why;
        api_fail($why === 'locked' || $why === 'wrong_password_locked' ? 423 : 401, $code, $n);
    }
    api_signed_in($id, $phone);
}

/** POST /auth/logout — this app sign-in only. */
function api_logout(): never
{
    $me = api_account();
    portal_db()->prepare('UPDATE portal_api_tokens SET revoked_at = NOW() WHERE id = ?')->execute([$me['token_id']]);
    audit($me['phone'], 'logout', 'app');
    api_ok(['signed_out' => true]);
}

/** GET /me and GET /groups — who is signed in, and their groups now (settings may have changed). */
function api_me(): never
{
    $me = api_account();
    api_ok(['phone_masked' => vk_portal_mask_phone($me['phone']), 'groups' => api_groups($me['phone'])]);
}

/** POST /groups/{tenant_id}/open → a one-time ticket for that group's POST /auth/portal. */
function api_open(int $tenantId): never
{
    $me = api_account();
    $c = portal_config();
    foreach (my_groups($me['phone']) as $g) {
        if ((int) $g['tenant_id'] !== $tenantId) {
            continue;
        }
        $key = private_key();
        if ($key === '') {
            error_log('Vikundi portal: private key missing or unreadable.');
            api_fail(503, 'open_failed');
        }
        $group = vk_portal_api_group($g, (string) $c['base_domain'], (string) ($c['group_url'] ?? ''));
        audit($me['phone'], 'open_group', 'app: ' . $g['subdomain']);
        api_ok([
            'ticket'       => vk_portal_ticket_make($g['subdomain'], (int) $g['user_id'], $me['phone'], $key),
            'expires_in'   => 60,
            'exchange_url' => $group['base_url'] . '/auth/portal',
            'group'        => $group,
        ]);
    }
    audit($me['phone'], 'open_refused', 'app: ' . $tenantId);
    api_fail(404, 'group_not_available');
}

// ── router ──────────────────────────────────────────────────────────────────

function api_dispatch(string $path, string $method): never
{
    $GLOBALS['vp_lang'] = vk_portal_api_lang(is_scalar(api_body()['lang'] ?? null) ? (string) api_body()['lang'] : null,
                                             $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? null);
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Headers: Authorization, Content-Type, Accept-Language');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    if ($method === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
    $route = substr($path, strlen('/api/v1')) ?: '/';
    $post = [
        '/auth/start' => 'api_start',
        '/auth/code/send' => 'api_code_send',
        '/auth/code/verify' => 'api_code_verify',
        '/auth/password' => 'api_password',
        '/auth/login' => 'api_login',
        '/auth/logout' => 'api_logout',
    ];
    try {
        if ($route === '/health' && $method === 'GET') {
            api_ok(['service' => 'vikundi-portal', 'time' => api_iso(time())]);
        }
        if (($route === '/me' || $route === '/groups') && $method === 'GET') {
            api_me();
        }
        if (isset($post[$route])) {
            $method === 'POST' ? $post[$route]() : api_fail(405, 'method_not_allowed', 0, 'Use POST.');
        }
        if (preg_match('#^/groups/(\d+)/open$#', $route, $m)) {
            $method === 'POST' ? api_open((int) $m[1]) : api_fail(405, 'method_not_allowed', 0, 'Use POST.');
        }
        api_fail(404, 'not_found', 0, t('Huduma hii haipo.', 'No such endpoint.'));
    } catch (Throwable $e) {
        error_log('Vikundi portal API: ' . $e->getMessage());
        api_fail(503, 'service_unavailable', 0, t('Huduma haipatikani kwa sasa. Jaribu tena baadaye.', 'The service is not available right now. Please try again later.'));
    }
}
