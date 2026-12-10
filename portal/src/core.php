<?php
/**
 * portal/src/core.php — what the portal's web pages AND its app API share:
 * config, database, client IP and the two-language words. No session, no
 * headers: the web pages add those in bootstrap.php, the API in api.php.
 * Reads /etc/vikundi/portal_site.php (or $VIKUNDI_PORTAL_SITE_CONFIG): see
 * bootstrap.php for the keys.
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

/**
 * The visitor's language: the API sets $GLOBALS['vp_lang'] from Accept-Language,
 * the web pages keep it in the session. Swahili unless English was chosen.
 */
function sw(): bool
{
    return ($GLOBALS['vp_lang'] ?? $_SESSION['lang'] ?? 'sw') !== 'en';
}

/** One string in the visitor's language. */
function t(string $sw, string $en): string
{
    return sw() ? $sw : $en;
}
