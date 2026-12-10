<?php
/**
 * portal/src/bootstrap.php — config, database, session, CSRF, words and layout for
 * the central portal (https://vikundi.bjptechnologies.co.tz). See docs/PORTAL.md.
 *
 * Its own Apache site (document root portal/public); never loads the groups'
 * tenant_config.php and never opens a group's database. Reads
 * /etc/vikundi/portal_site.php (or $VIKUNDI_PORTAL_SITE_CONFIG):
 *   dsn, user, password   the vikundi_portal MySQL login (narrow rights on vikundi_control)
 *   base_domain           vikundi.bjptechnologies.co.tz
 *   sms_sender            the approved NextSMS Sender ID the codes come from
 *   private_key_file      default /etc/vikundi/portal_private.php
 *   sms_test              true: NextSMS test endpoint (nothing sent or charged)
 *   insecure_cookie, group_url, dev_log_codes   local testing only
 */

require_once __DIR__ . '/../../includes/portal.php';

date_default_timezone_set('Africa/Dar_es_Salaam');

function portal_config(): array
{
    static $conf = null;
    if ($conf === null) {
        $file = getenv('VIKUNDI_PORTAL_SITE_CONFIG') ?: '/etc/vikundi/portal_site.php';
        $conf = is_file($file) ? require $file : null;
        if (!is_array($conf)) {
            error_log("Vikundi portal: $file is missing or invalid.");
            http_response_code(503);
            exit('Huduma haipatikani kwa sasa. / The service is not available right now.');
        }
    }
    return $conf;
}

function portal_db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = portal_config();
        try {
            $pdo = new PDO($c['dsn'], $c['user'], $c['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        } catch (PDOException $e) {
            error_log('Vikundi portal: database connection failed: ' . $e->getMessage());
            http_response_code(503);
            exit('Huduma haipatikani kwa sasa. / The service is not available right now.');
        }
    }
    return $pdo;
}

function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit;
}

function client_ip(): ?string
{
    return isset($_SERVER['REMOTE_ADDR']) ? substr((string) $_SERVER['REMOTE_ADDR'], 0, 45) : null;
}

// Forms may post here, and /open may forward to a group's own address (its /sso).
$vpGroupOrigin = 'https://*.' . (string) (portal_config()['base_domain'] ?? 'vikundi.bjptechnologies.co.tz');
if (!empty(portal_config()['group_url'])) {
    $vpGroupOrigin .= ' ' . preg_replace('#^(https?://[^/]+).*$#', '$1', str_replace('%s', 'x', (string) portal_config()['group_url']));
}
foreach ([
    'Content-Security-Policy' => "default-src 'none'; style-src 'self' https://cdn.jsdelivr.net; font-src https://cdn.jsdelivr.net; img-src 'self' data:; form-action 'self' $vpGroupOrigin; frame-ancestors 'none'; base-uri 'none'",
    'X-Frame-Options' => 'DENY',
    'X-Content-Type-Options' => 'nosniff',
    'Referrer-Policy' => 'no-referrer',
    'Cache-Control' => 'no-store',
    'Strict-Transport-Security' => 'max-age=31536000',
] as $k => $v) {
    header("$k: $v");
}

// ── session ─────────────────────────────────────────────────────────────────
session_name('vkportal');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => empty(portal_config()['insecure_cookie']),
    'httponly' => true,
    'samesite' => 'Lax',
]);
ini_set('session.use_strict_mode', '1');
session_start();

function sw(): bool
{
    return ($_SESSION['lang'] ?? 'sw') !== 'en';
}

/** One string in the visitor's language. */
function t(string $sw, string $en): string
{
    return sw() ? $sw : $en;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $sent = $_POST['csrf'] ?? null;
    if (!is_string($sent) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $sent)) {
        http_response_code(400);
        exit(t('Fomu hii imeisha muda. Rudi nyuma, pakia ukurasa upya ujaribu tena.', 'This form has expired. Go back, reload the page and try again.'));
    }
}

function flash(?string $set = null): ?string
{
    if ($set !== null) {
        $_SESSION['flash'] = $set;
        return null;
    }
    $m = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $m;
}

/** The signed-in portal account (re-read every request), or null. 30 minutes idle, 12 hours at most. */
function portal_account(): ?array
{
    static $me = false;
    if ($me !== false) {
        return $me;
    }
    $me = null;
    $id = (int) ($_SESSION['account_id'] ?? 0);
    if ($id <= 0) {
        return null;
    }
    $now = time();
    if ($now - (int) ($_SESSION['last_seen'] ?? 0) > 1800 || $now - (int) ($_SESSION['login_at'] ?? 0) > 43200) {
        $lang = $_SESSION['lang'] ?? 'sw';
        $_SESSION = ['lang' => $lang];
        session_regenerate_id(true);
        flash(t('Umetolewa baada ya muda bila kutumia. Ingia tena.', 'You were signed out after a while without activity. Please sign in again.'));
        return null;
    }
    $st = portal_db()->prepare('SELECT id, phone FROM portal_accounts WHERE id = ?');
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row) {
        $_SESSION = [];
        session_regenerate_id(true);
        return null;
    }
    $_SESSION['last_seen'] = $now;
    return $me = $row;
}

/** Sign in: new session id, keep only the language. */
function portal_sign_in(int $accountId): void
{
    $lang = $_SESSION['lang'] ?? 'sw';
    session_regenerate_id(true);
    $_SESSION = ['lang' => $lang, 'account_id' => $accountId, 'login_at' => time(), 'last_seen' => time()];
}

// ── layout ──────────────────────────────────────────────────────────────────
function layout(string $title, callable $body, bool $wide = false): void
{
    $me = portal_account();
    $other = sw() ? ['en', 'English'] : ['sw', 'Kiswahili'];
    ?><!doctype html>
<html lang="<?= sw() ? 'sw' : 'en' ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?> · Vikundi</title>
<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
<link rel="stylesheet" href="/assets/portal.css">
</head>
<body>
<div class="vp-wrap<?= $wide ? ' wide' : '' ?>">
  <header class="vp-top">
    <a class="vp-logo" href="/"><span class="mark">V</span><span>Vikundi<small><?= e(t('Vikundi Vyangu', 'My Groups')) ?></small></span></a>
    <div class="vp-top-right">
      <a class="vp-lang" href="/lang/<?= $other[0] ?>?to=<?= e(rawurlencode('/' . trim((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH), '/'))) ?>"><?= $other[1] ?></a>
      <?php if ($me): ?>
      <form method="post" action="/logout" class="d-inline"><?= csrf_field() ?><button class="vp-link"><?= e(t('Toka', 'Sign out')) ?></button></form>
      <?php endif; ?>
    </div>
  </header>
  <main class="vp-card">
    <?php if ($m = flash()): ?><div class="alert alert-info py-2 small"><?= e($m) ?></div><?php endif; ?>
    <?php $body(); ?>
  </main>
  <footer class="vp-foot">&copy; <?= date('Y') ?> BJP Technologies · Vikundi</footer>
</div>
</body>
</html>
<?php
}

/** A red message box. */
function error_box(?string $msg): string
{
    return $msg ? '<div class="alert alert-danger py-2 small"><i class="bi bi-exclamation-circle me-1"></i>' . e($msg) . '</div>' : '';
}
