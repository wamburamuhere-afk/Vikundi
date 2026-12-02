<?php
/**
 * bin/sms_reminders.php — the contribution SMS reminder (includes/sms_reminders.php).
 * Run daily at 09:00 as `ubuntu` (deploy/systemd/vikundi-sms-reminders.*):
 *
 *   php bin/sms_reminders.php                          every active group (sends only where
 *                                                      the reminder is on and due today)
 *   php bin/sms_reminders.php --tenant=ukuu            one group
 *   php bin/sms_reminders.php --tenant=ukuu --dry-run  who would get what; nothing sent,
 *                                                      even when the reminder is off
 *   --date=2026-12-06                                  pretend today is that day (with --dry-run)
 *
 * Each group runs in its own process with its own database login, like bin/migrate_all.php.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

date_default_timezone_set('Africa/Dar_es_Salaam');

$opts = [];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--([a-z-]+)(?:=(.*))?$/', $a, $m)) {
        $opts[$m[1]] = $m[2] ?? true;
    }
}
$dry = isset($opts['dry-run']);
if (isset($opts['date']) && !$dry) {
    fwrite(STDERR, "Error: --date only goes with --dry-run.\n");
    exit(1);
}

// ── one group ────────────────────────────────────────────────────────────────
if (isset($opts['tenant']) || getenv('VIKUNDI_TENANT')) {
    require_once __DIR__ . '/../includes/config.php';
    require_once __DIR__ . '/../includes/sms_helper.php';
    require_once __DIR__ . '/../includes/sms_reminders.php';

    $today = new DateTimeImmutable(is_string($opts['date'] ?? null) ? $opts['date'] : 'today');
    $r = vk_rem_run($pdo, $today, ['dry_run' => $dry]);
    switch ($r['status']) {
        case 'off':
            echo "reminders off\n";
            break;
        case 'not_today':
            echo "nothing due today (next: {$r['next']})\n";
            break;
        case 'blocked':
            echo "not sent: {$r['reason']} ({$r['behind']} members behind)\n";
            break;
        case 'dry_run':
            printf("DRY RUN for %s, pay by %s: %d behind, %d would get an SMS, %d over the limit\n",
                $r['ym'], $r['deadline'], $r['behind'], count($r['list']), $r['skipped']);
            foreach ($r['list'] as $m) {
                printf("  %-13s %12s  %s\n", $m['phone'], number_format($m['owed']), $m['text']);
            }
            break;
        default:
            printf("%s: %d behind, %d sent, %d failed, %d over the limit%s\n", $r['ym'], $r['behind'], $r['sent'],
                $r['failed'], $r['skipped'], $r['reason'] ? " ({$r['reason']})" : '');
    }
    exit(0);
}

// ── every group ──────────────────────────────────────────────────────────────
require_once __DIR__ . '/../includes/provisioning.php';
$file = getenv('VIKUNDI_CONTROL_CONFIG') ?: '/etc/vikundi/control.php';
$control = is_file($file) ? require $file : null;
if (!is_array($control)) {
    fwrite(STDERR, "Error: $file is missing or invalid.\n");
    exit(1);
}
try {
    $reg = new PDO($control['dsn'], $control['user'], $control['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (PDOException $e) {
    fwrite(STDERR, 'Error: cannot reach the registry: ' . $e->getMessage() . "\n");
    exit(1);
}

$failed = 0;
foreach ($reg->query("SELECT subdomain FROM tenants WHERE status = 'active' ORDER BY subdomain")->fetchAll(PDO::FETCH_COLUMN) as $sub) {
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' --tenant=' . escapeshellarg($sub)
         . ($dry ? ' --dry-run' : '') . (is_string($opts['date'] ?? null) ? ' --date=' . escapeshellarg($opts['date']) : '') . ' 2>&1';
    $output = [];
    exec($cmd, $output, $code);
    if ($code !== 0) {
        $failed++;
    }
    printf("[%s] %-16s %s\n", date('Y-m-d H:i'), $sub, $code === 0 ? implode("\n" . str_repeat(' ', 36), $output) : 'FAILED: ' . trim((string) end($output)));
}
exit($failed ? 1 : 0);
