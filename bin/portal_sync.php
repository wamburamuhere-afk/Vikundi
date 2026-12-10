<?php
/**
 * bin/portal_sync.php — refresh the central portal's phone directory
 * (vikundi_control.portal_directory, includes/portal.php). Run every 15 minutes as
 * `ubuntu` (systemd timer deploy/systemd/vikundi-portal-sync.*):
 *
 *   php /srv/vikundi/app/bin/portal_sync.php            refresh every active group
 *   php /srv/vikundi/app/bin/portal_sync.php --dry-run  print what it would write, write nothing
 *
 * For each active group, as its portal setting allows (tenants.portal: off = nobody,
 * leaders = leaders only, all = everyone; see bin/provision_tenant.php --portal):
 * its ACTIVE logins with a usable mobile number. A phone used
 * by several logins in the same group is left out for that group (they keep the
 * group's own login). Only phone, user_id, name and role cross into the registry.
 *
 * Like bin/sms_sync.php: reads each group with its own login, writes the registry as
 * the provisioner. Groups get no rights on the registry.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/provisioning.php'; // vk_prov_parse_args
require_once __DIR__ . '/../includes/portal.php';

function out(string $s): void { fwrite(STDOUT, '[' . date('Y-m-d H:i:s') . "] $s\n"); }
function fail(string $s): never { fwrite(STDERR, "Error: $s\n"); exit(1); }

$args = vk_prov_parse_args($argv);
$dry = isset($args['dry-run']);
$controlFile = getenv('VIKUNDI_CONTROL_CONFIG') ?: '/etc/vikundi/control.php';
$provFile    = getenv('VIKUNDI_PROVISIONER_CONFIG') ?: '/etc/vikundi/provisioner.php';
$control = is_file($controlFile) ? require $controlFile : null;
$prov    = is_file($provFile) ? require $provFile : null;
if (!is_array($control) || !is_array($prov)) {
    fail("$controlFile or $provFile is missing or invalid.");
}

try {
    $reg = new PDO($control['dsn'], $prov['user'], $prov['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    fail('cannot reach the registry: ' . $e->getMessage());
}
if ((int) $reg->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'portal_directory'")->fetchColumn() === 0) {
    fail('vikundi_control.portal_directory is missing: run database/control/add_portal.sql as MySQL root first.');
}
if ((int) $reg->query("SELECT GET_LOCK('vikundi_portal_sync', 0)")->fetchColumn() !== 1) {
    exit(0); // the previous run is still busy
}

/** A group's own database, with its own login (from its secrets file). */
$groupDb = static function (array $row) use ($control): ?PDO {
    $file = rtrim((string) $control['secrets_dir'], '/') . '/' . $row['subdomain'] . '.php';
    $secrets = is_readable($file) ? require $file : null;
    if (!is_array($secrets) || empty($secrets['db_password'])) {
        return null;
    }
    return new PDO('mysql:host=' . ($control['db_host'] ?? 'localhost') . ';dbname=' . $row['db_name'] . ';charset=utf8mb4',
        $row['db_user'], $secrets['db_password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
};

$del = $reg->prepare('DELETE FROM portal_directory WHERE tenant_id = ?');
$ins = $reg->prepare('INSERT INTO portal_directory (phone, tenant_id, user_id, name, role) VALUES (?, ?, ?, ?, ?)');
$failed = 0;
$active = $reg->query("SELECT * FROM tenants WHERE status = 'active' ORDER BY subdomain")->fetchAll();
foreach ($active as $row) {
    try {
        $db = $groupDb($row);
        if ($db === null) {
            out("{$row['subdomain']}: secrets not readable, skipped");
            $failed++;
            continue;
        }
        $mode = vk_portal_access_mode($row);
        $users = $mode === 'off' ? [] : $db->query("
            SELECT u.user_id, u.phone, u.user_role,
                   TRIM(CONCAT_WS(' ', u.first_name, u.last_name)) AS name,
                   COALESCE(r.role_name, u.user_role, '') AS role
              FROM users u
         LEFT JOIN roles r ON r.role_id = u.role_id
             WHERE u.status = 'active'
        ")->fetchAll();
        // Shared phones are judged on ALL active logins, then the mode filters who shows.
        [$rows, $shared] = vk_portal_directory_rows($users);
        $allowed = array_column(vk_portal_filter_users($users, $mode), 'user_id');
        $rows = array_values(array_filter($rows, static fn($r) => in_array($r['user_id'], $allowed, false)));
        if (!$dry) {
            // Replace this group's rows in one go: someone who left or changed phone drops out.
            $reg->beginTransaction();
            $del->execute([$row['id']]);
            foreach ($rows as $r) {
                $ins->execute([$r['phone'], $row['id'], $r['user_id'], $r['name'], $r['role']]);
            }
            $reg->commit();
        }
        out(sprintf('%s [%s]: %d in the directory, %d shared phone(s) left out%s',
            $row['subdomain'], $mode, count($rows), count($shared), $dry ? ' [dry run, nothing written]' : ''));
    } catch (Throwable $e) {
        if ($reg->inTransaction()) {
            $reg->rollBack();
        }
        out("{$row['subdomain']}: FAILED — " . $e->getMessage());
        $failed++;
    }
}
// Groups no longer active drop out of the portal.
if (!$dry) {
    $gone = $reg->exec("DELETE d FROM portal_directory d JOIN tenants t ON t.id = d.tenant_id WHERE t.status <> 'active'");
    if ($gone) {
        out("removed $gone row(s) of groups that are not active");
    }
}
$people = (int) $reg->query('SELECT COUNT(DISTINCT phone) FROM portal_directory')->fetchColumn();
$multi = (int) $reg->query('SELECT COUNT(*) FROM (SELECT phone FROM portal_directory GROUP BY phone HAVING COUNT(*) > 1) x')->fetchColumn();
out(sprintf('%d group(s), %d failed; %d people in the directory, %d of them in more than one group', count($active), $failed, $people, $multi));
exit($failed ? 1 : 0);
