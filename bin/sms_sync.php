<?php
/**
 * bin/sms_sync.php — the background half of SMS on the shared server
 * (includes/sms_platform.php). Run every 5 minutes as `ubuntu` (systemd timer
 * deploy/systemd/vikundi-sms-sync.*):
 *
 *   php /srv/vikundi/app/bin/sms_sync.php
 *
 * For every active or suspended group it:
 *   1. carries a new Sender ID request (the group's own settings) to the registry,
 *      where the super-admin panel shows it;
 *   2. copies this month's and last month's SMS use into vikundi_control.sms_usage;
 *   3. prepaid SMS: writes what it has sent since its count started into
 *      vikundi_control.sms_balance (the panel's "SMS left"), and copies its purchases
 *      from vikundi_control.sms_purchases into its own sms_purchases (its SMS page).
 * Then, for BJP's NextSMS account:
 *   4. collects new delivery reports and writes each into its group's sms_logs
 *      (the reference on every send names the group);
 *   5. checks the balance, and emails the alert address once a day while it is low.
 *
 * Groups get no rights on the registry: this worker reads their databases with their
 * own logins and writes the registry as the provisioner.
 *
 * Checks without sending (NextSMS's free test endpoint, nothing sent or charged):
 *   php bin/sms_sync.php --test=ukuu --to=255712345678
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/provisioning.php';   // vk_prov_parse_args
require_once __DIR__ . '/../includes/sms_platform.php';
require_once __DIR__ . '/../includes/admin_mail.php';     // vk_admin_send_alert

function out(string $s): void { fwrite(STDOUT, '[' . date('Y-m-d H:i:s') . "] $s\n"); }
function fail(string $s): never { fwrite(STDERR, "Error: $s\n"); exit(1); }

$args = vk_prov_parse_args($argv);
$controlFile = getenv('VIKUNDI_CONTROL_CONFIG') ?: '/etc/vikundi/control.php';
$provFile    = getenv('VIKUNDI_PROVISIONER_CONFIG') ?: '/etc/vikundi/provisioner.php';
$adminFile   = getenv('VIKUNDI_ADMIN_CONFIG') ?: '/etc/vikundi/admin.php';
$control = is_file($controlFile) ? require $controlFile : null;
$prov    = is_file($provFile) ? require $provFile : null;
if (!is_array($control) || !is_array($prov)) {
    fail("$controlFile or $provFile is missing or invalid.");
}
$adminConf = is_readable($adminFile) ? require $adminFile : null;
$adminConf = is_array($adminConf) ? $adminConf : null;
$account = vk_sms_account();
$token = (string) ($account['token'] ?? '');

try {
    $reg = new PDO($control['dsn'], $prov['user'], $prov['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    fail('cannot reach the registry: ' . $e->getMessage());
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

// ── a test send, nothing sent or charged ────────────────────────────────────
if (isset($args['test'])) {
    $row = $reg->prepare('SELECT * FROM tenants WHERE subdomain = ?');
    $row->execute([(string) $args['test']]);
    $row = $row->fetch() ?: fail('no such group: ' . $args['test']);
    $sms = vk_sms_parse($row['sms'] ?? null);
    $to = preg_replace('/\D/', '', (string) ($args['to'] ?? ''));
    if ($token === '') {
        fail('no token: /etc/vikundi/sms.php is missing or has no token.');
    }
    if ($sms['sender_id'] === '' || strlen($to) < 12) {
        fail('the group needs an approved Sender ID, and --to a number like 255712345678.');
    }
    [$res, $err] = vk_nextsms_send($token, $sms['sender_id'], [$to], 'Vikundi test from ' . $row['name'], vk_sms_reference($row['subdomain'], 0), true);
    if ($err !== null) {
        fail($err);
    }
    foreach ($res as $n => $r) {
        out("$n: " . ($r['ok'] ? 'accepted' : 'refused') . " ({$r['status']})" . ($r['error'] ? " — {$r['error']}" : '') . ' [test: nothing sent or charged]');
    }
    exit(0);
}

if ((int) $reg->query("SELECT GET_LOCK('vikundi_sms_sync', 0)")->fetchColumn() !== 1) {
    exit(0); // the previous run is still busy
}

// ── 1 and 2: each group's request and use ──────────────────────────────────
$months = [date('Y-m'), date('Y-m', strtotime('first day of last month'))];
$usageUp = $reg->prepare('INSERT INTO sms_usage (tenant_id, ym, messages, parts, cost, failed) VALUES (?, ?, ?, ?, ?, ?)
                          ON DUPLICATE KEY UPDATE messages = VALUES(messages), parts = VALUES(parts), cost = VALUES(cost), failed = VALUES(failed)');
$setSms = $reg->prepare('UPDATE tenants SET sms = ? WHERE id = ?');
$balUp = $buys = null; // until database/control/add_sms_purchases.sql is run
if ((int) $reg->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('sms_purchases', 'sms_balance')")->fetchColumn() === 2) {
    $balUp = $reg->prepare('INSERT INTO sms_balance (tenant_id, sent) VALUES (?, ?) ON DUPLICATE KEY UPDATE sent = VALUES(sent)');
    $buys  = $reg->prepare('SELECT id, sms, amount, price, reference, note, bought_on, reverses_id, created_at FROM sms_purchases WHERE tenant_id = ? AND id > ? ORDER BY id');
}
$dbs = [];
foreach ($reg->query("SELECT * FROM tenants WHERE status IN ('active', 'suspended')")->fetchAll() as $row) {
    try {
        $db = $groupDb($row);
        if ($db === null) {
            out("{$row['subdomain']}: secrets not readable, skipped");
            continue;
        }
        $dbs[$row['subdomain']] = $db;

        $req = $db->query("SELECT setting_value FROM group_settings WHERE setting_key = 'sms_sender_request'")->fetchColumn();
        if ($req !== false && ($new = vk_sms_take_request(vk_sms_parse($row['sms'] ?? null), $req)) !== null) {
            $setSms->execute([vk_sms_encode($new), $row['id']]);
            out("{$row['subdomain']}: Sender ID request '{$new['requested_name']}' is now in the panel");
        }

        $has = (int) $db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sms_logs'")->fetchColumn();
        foreach ($months as $ym) {
            $u = ['messages' => 0, 'parts' => 0, 'cost' => 0, 'failed' => 0];
            if ($has) {
                $from = "$ym-01 00:00:00";
                $to = date('Y-m-d H:i:s', strtotime("$from +1 month"));
                $st = $db->prepare("SELECT SUM(status = 'sent') AS messages, COALESCE(SUM(CASE WHEN status = 'sent' THEN segments END), 0) AS parts,
                                           COALESCE(SUM(CASE WHEN status = 'sent' THEN charge END), 0) AS cost, SUM(status = 'failed') AS failed
                                      FROM sms_logs WHERE created_at >= ? AND created_at < ?");
                $st->execute([$from, $to]);
                $u = array_map(static fn($v) => $v ?? 0, $st->fetch());
            }
            $usageUp->execute([$row['id'], $ym, (int) $u['messages'], (int) $u['parts'], (float) $u['cost'], (int) $u['failed']]);
        }

        // 3: prepaid SMS — sent since the count started, and the purchases it hasn't got yet.
        if ($balUp !== null) {
            $sms = vk_sms_parse($row['sms'] ?? null);
            $balUp->execute([$row['id'], $sms['count_from'] === null ? 0 : vk_sms_sent_since($db, $sms['count_from'])]);
            vk_sms_ensure_purchases_table($db);
            $buys->execute([$row['id'], (int) $db->query('SELECT COALESCE(MAX(id), 0) FROM sms_purchases')->fetchColumn()]);
            $copy = $db->prepare('INSERT IGNORE INTO sms_purchases (id, sms, amount, price, reference, note, bought_on, reverses_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $n = 0;
            foreach ($buys->fetchAll() as $p) {
                $copy->execute([$p['id'], $p['sms'], $p['amount'], $p['price'], $p['reference'], $p['note'], $p['bought_on'], $p['reverses_id'], $p['created_at']]);
                $n++;
            }
            if ($n) {
                out("{$row['subdomain']}: $n SMS purchase" . ($n === 1 ? '' : 's') . ' copied');
            }
        }
    } catch (Throwable $e) {
        out("{$row['subdomain']}: " . $e->getMessage());
    }
}

if ($token === '') {
    out('no NextSMS token yet (/etc/vikundi/sms.php): reports and balance skipped');
    exit(0);
}

// ── 4: delivery reports (NextSMS hands each one out once) ──────────────────
$done = 0;
for ($i = 0; $i < 10; $i++) {
    [$results, $err] = vk_nextsms_reports($token, 200);
    if ($err !== null) {
        out("reports: $err");
        break;
    }
    if (!$results) {
        break;
    }
    foreach ($results as $r) {
        $ref = vk_sms_parse_reference($r['reference'] ?? null);
        $db = $ref ? ($dbs[$ref[0]] ?? null) : null;
        if ($db === null || empty($r['messageId'])) {
            continue; // not from a group on this server
        }
        $db->prepare('UPDATE sms_logs SET delivery = ?, delivered_at = ? WHERE provider_message_id = ?')
           ->execute([substr((string) ($r['delivery'] ?? $r['status']['groupName'] ?? ''), 0, 40), $r['doneAt'] ?? null, (string) $r['messageId']]);
        $done++;
    }
    if (count($results) < 200) {
        break;
    }
}
if ($done) {
    out("delivery reports: $done");
}

// ── 5: balance, and the low-balance email ───────────────────────────────────
[$balance, $display, $err] = vk_nextsms_balance($token);
$reg->prepare('INSERT INTO sms_account (id, balance, display, checked_at, error) VALUES (1, ?, ?, NOW(), ?)
               ON DUPLICATE KEY UPDATE balance = COALESCE(VALUES(balance), balance), display = COALESCE(VALUES(display), display),
                                       checked_at = NOW(), error = VALUES(error)')
    ->execute([$balance, $display !== '' ? $display : null, $err]);
$low = (float) ($account['low_balance'] ?? 20000);
if ($balance !== null && $balance < $low) {
    $last = $reg->query('SELECT low_alert_at FROM sms_account WHERE id = 1')->fetchColumn();
    if (!$last || strtotime((string) $last) < time() - 86400) {
        $why = vk_admin_send_alert($adminConf, 'Vikundi: NextSMS balance is low (' . ($display ?: number_format($balance)) . ')',
            "BJP's NextSMS balance is " . ($display ?: number_format($balance) . ' TZS') . ', below ' . number_format($low) . " TZS.\n\n"
            . "Groups stop receiving SMS when it runs out. Top up at https://nextsms.co.tz.\n");
        if ($why === null) {
            $reg->exec('UPDATE sms_account SET low_alert_at = NOW() WHERE id = 1');
        }
        out('low balance: ' . ($why === null ? 'email sent' : "email not sent ($why)"));
    }
}
exit(0);
