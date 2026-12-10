<?php
/**
 * bin/portal_keys.php — the portal's signing keys, and a test login link
 * (includes/portal.php).
 *
 *   Make the keys once (as root; refuses to overwrite):
 *     sudo php bin/portal_keys.php --generate [--dir=/etc/vikundi]
 *       writes <dir>/portal.php          public key, read by every group (0644)
 *              <dir>/portal_private.php  private key, the portal only (0600, root)
 *
 *   A one-time login link for a person already in the directory (proves /sso works
 *   before the portal site exists; valid 60 seconds, works once):
 *     sudo php bin/portal_keys.php --ticket --tenant=ukuu --phone=0712xxxxxx
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/provisioning.php'; // vk_prov_parse_args
require_once __DIR__ . '/../includes/portal.php';

function out(string $s): void { fwrite(STDOUT, $s . "\n"); }
function fail(string $s): never { fwrite(STDERR, "Error: $s\n"); exit(1); }

$args = vk_prov_parse_args($argv);
$dir = rtrim((string) ($args['dir'] ?? '/etc/vikundi'), '/');
$pubFile = "$dir/portal.php";
$privFile = "$dir/portal_private.php";

if (isset($args['generate'])) {
    if (file_exists($pubFile) || file_exists($privFile)) {
        fail("$pubFile or $privFile already exists. Keys are made once; delete both by hand to start over (every open ticket stops working).");
    }
    $kp = vk_portal_keypair();
    $old = umask(0077);
    $ok = file_put_contents($privFile, "<?php\n// Vikundi portal signing key. Server only, never in git. Made " . date('Y-m-d') . " by bin/portal_keys.php.\nreturn ['private_key' => '{$kp['private']}'];\n") !== false;
    umask($old);
    $ok = $ok && chmod($privFile, 0600);
    $ok = $ok && file_put_contents($pubFile, "<?php\n// Vikundi portal public key: groups check portal tickets with it (sso.php). Made " . date('Y-m-d') . ".\nreturn ['public_key' => '{$kp['public']}'];\n") !== false;
    $ok = $ok && chmod($pubFile, 0644);
    if (!$ok) {
        fail("could not write the key files in $dir (run with sudo).");
    }
    out("Wrote $pubFile (0644) and $privFile (0600).");
    out('Public key fingerprint: ' . substr(hash('sha256', $kp['public']), 0, 16));
    exit(0);
}

if (isset($args['ticket'])) {
    $tenant = (string) ($args['tenant'] ?? '');
    $phone = vk_portal_phone($args['phone'] ?? '');
    if ($tenant === '' || $phone === '') {
        fail('give --tenant=<group> and --phone=<their mobile number>.');
    }
    $priv = is_readable($privFile) ? require $privFile : null;
    $key = is_array($priv) ? (string) ($priv['private_key'] ?? '') : '';
    if ($key === '') {
        fail("$privFile is missing or unreadable (run with sudo, after --generate).");
    }
    $controlFile = getenv('VIKUNDI_CONTROL_CONFIG') ?: '/etc/vikundi/control.php';
    $provFile    = getenv('VIKUNDI_PROVISIONER_CONFIG') ?: '/etc/vikundi/provisioner.php';
    $control = is_file($controlFile) ? require $controlFile : null;
    $prov    = is_file($provFile) ? require $provFile : null;
    if (!is_array($control) || !is_array($prov)) {
        fail("$controlFile or $provFile is missing or invalid.");
    }
    $reg = new PDO($control['dsn'], $prov['user'], $prov['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $st = $reg->prepare("SELECT d.user_id, d.name, t.subdomain FROM portal_directory d JOIN tenants t ON t.id = d.tenant_id
                          WHERE d.phone = ? AND t.subdomain = ? AND t.status = 'active'");
    $st->execute([$phone, $tenant]);
    $row = $st->fetch();
    if (!$row) {
        fail("that phone is not in $tenant's directory (not an active login there, shared with another login, or bin/portal_sync.php has not run yet).");
    }
    $t = vk_portal_ticket_make($row['subdomain'], (int) $row['user_id'], $phone, $key);
    out("One-time link for {$row['name']} into {$row['subdomain']} (60 seconds, works once):");
    out('https://' . $row['subdomain'] . '.' . $control['base_domain'] . '/sso?t=' . $t);
    exit(0);
}

fail('use --generate or --ticket (see the top of this file).');
