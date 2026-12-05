<?php
/**
 * bin/member_phones.php — add members' second phone numbers, and fold a member
 * entered twice into one record. Command line only. Rules: includes/member_phones.php.
 *
 *   Dry run (changes nothing, prints what it would do):
 *     php bin/member_phones.php apply --tenant=ukuu --file=phones.csv --source=ukuu-2026-08
 *   Apply:
 *     php bin/member_phones.php apply --tenant=ukuu --file=phones.csv --source=ukuu-2026-08 --commit
 *   Put it back as it was (the undo file the apply wrote):
 *     php bin/member_phones.php undo --tenant=ukuu --file=member_phones_undo_<time>.csv [--commit]
 *
 * The file: source_ref,member,second_phone,merge_ref (see includes/member_phones.php).
 * The second phone goes in the member's `mobile` when that is empty (or only repeats
 * the main number); a real second phone is never overwritten. A
 * duplicate (merge_ref) is set Dormant, member record and login, and only when it
 * has no contributions. Rows with a problem are listed and left out.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/member_phones.php';
require_once __DIR__ . '/../includes/provisioning.php'; // vk_prov_parse_args

$mode = $argv[1] ?? '';
$args = vk_prov_parse_args(array_merge([$argv[0]], array_slice($argv, 2)));

function out(string $s): void { fwrite(STDOUT, $s . "\n"); }
function fail(string $s): never { fwrite(STDERR, "Error: $s\n"); exit(1); }

/** A CSV file as rows keyed by its header. */
function read_rows(string $file, array $expect): array
{
    if (!is_file($file) || !is_readable($file)) {
        fail("cannot read $file");
    }
    $fh = fopen($file, 'r');
    $head = null;
    $rows = [];
    while (($cells = fgetcsv($fh, 0, ',', '"', '')) !== false) {
        $cells = array_map(static fn($c) => trim(str_replace("\xEF\xBB\xBF", '', (string) $c)), $cells);
        if ($head === null) {
            $head = $cells;
            if ($head !== $expect) {
                fail('the file must start with the header ' . implode(',', $expect));
            }
            continue;
        }
        if (count(array_filter($cells, static fn($x) => $x !== '')) === 0) {
            continue;
        }
        $rows[] = array_combine($expect, array_pad(array_slice($cells, 0, count($expect)), count($expect), ''));
    }
    fclose($fh);
    return $rows;
}

if (!in_array($mode, ['apply', 'undo'], true)) {
    fail('usage: member_phones.php apply|undo --tenant=<group> --file=<csv> [--source=<label>] [--commit]');
}

require_once __DIR__ . '/../includes/config.php'; // $pdo: --tenant=<group> on the shared server

$commit = isset($args['commit']);
$file = (string) ($args['file'] ?? '');
$undoCols = ['customer_id', 'mobile', 'customer_status', 'user_id', 'user_status'];

// ── undo ────────────────────────────────────────────────────────────────────
if ($mode === 'undo') {
    $rows = read_rows($file, $undoCols);
    out(($commit ? 'Restoring' : 'Dry run: would restore') . ' ' . count($rows) . ' member record(s) from ' . basename($file) . '.');
    if (!$commit) {
        out('Nothing changed. Add --commit to restore.');
        exit(0);
    }
    $pdo->beginTransaction();
    try {
        $setC = $pdo->prepare('UPDATE customers SET mobile = ?, status = ? WHERE customer_id = ?');
        $setU = $pdo->prepare('UPDATE users SET status = ? WHERE user_id = ?');
        foreach ($rows as $r) {
            $setC->execute([$r['mobile'] === '' ? null : $r['mobile'], $r['customer_status'], (int) $r['customer_id']]);
            if ((int) $r['user_id'] > 0 && $r['user_status'] !== '') {
                $setU->execute([$r['user_status'], (int) $r['user_id']]);
            }
        }
        $pdo->prepare("INSERT INTO activity_logs (user_id, action, module, created_at) VALUES (0, ?, 'Members', NOW())")
            ->execute(['Restored ' . count($rows) . ' member record(s) from ' . basename($file) . ' (bin/member_phones.php undo).']);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        fail('nothing changed: ' . $e->getMessage());
    }
    out('Done.');
    exit(0);
}

// ── apply ───────────────────────────────────────────────────────────────────
$source = (string) ($args['source'] ?? '');
if (!preg_match('/^[A-Za-z0-9._-]{3,60}$/', $source)) {
    fail('--source is required: the label the members were imported with, e.g. ukuu-2026-08.');
}
$rows = read_rows($file, mp_columns());

// The members the file names (rows and duplicates), keyed by source_ref.
$refs = array_values(array_unique(array_filter(array_merge(array_column($rows, 'source_ref'), array_column($rows, 'merge_ref')))));
$members = [];
if ($refs) {
    $in = implode(',', array_fill(0, count($refs), '?'));
    $st = $pdo->prepare("SELECT l.source_ref, c.customer_id, c.first_name, c.middle_name, c.last_name, c.phone, c.mobile,
                                c.status, c.user_id, u.status AS user_status,
                                (SELECT COUNT(*) FROM contributions k WHERE k.member_id = c.customer_id) AS contributions
                           FROM member_import_log l
                           JOIN customers c ON c.customer_id = l.customer_id
                      LEFT JOIN users u ON u.user_id = c.user_id
                          WHERE l.source = ? AND l.source_ref IN ($in)");
    $st->execute(array_merge([$source], $refs));
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $members[$r['source_ref']] = [
            'id' => (int) $r['customer_id'],
            'name' => trim(preg_replace('/\s+/', ' ', "{$r['first_name']} {$r['middle_name']} {$r['last_name']}")),
            'phone' => (string) $r['phone'], 'mobile' => (string) $r['mobile'],
            'status' => (string) $r['status'], 'user_id' => (int) $r['user_id'], 'user_status' => (string) $r['user_status'],
            'contributions' => (int) $r['contributions'],
        ];
    }
}

// Who uses each number today (active members only, as the M-Koba import matches).
$owners = [];
foreach ($pdo->query("SELECT c.customer_id, c.phone, c.mobile, c.mpesa_number FROM customers c
                        JOIN users u ON u.user_id = c.user_id
                       WHERE u.status = 'active' AND COALESCE(c.is_deceased, 0) = 0")->fetchAll(PDO::FETCH_ASSOC) as $r) {
    foreach ([$r['phone'], $r['mobile'], $r['mpesa_number']] as $n) {
        $p = mp_phone((string) $n);
        if ($p !== '' && !in_array((int) $r['customer_id'], $owners[$p] ?? [], true)) {
            $owners[$p][] = (int) $r['customer_id'];
        }
    }
}

['actions' => $actions, 'problems' => $problems] = mp_plan($rows, $members, $owners);

out(($commit ? 'Applying' : 'Dry run') . " for {$source}: " . count($actions) . ' member(s) to change.');
foreach ($actions as $a) {
    $what = [];
    if ($a['mobile'] !== null) {
        $what[] = "second phone {$a['mobile']}";
    }
    if ($a['retire'] !== null) {
        $what[] = "duplicate \"{$a['retire']['name']}\" set Dormant";
    }
    out("  {$a['name']}: " . implode('; ', $what));
}
if ($problems) {
    out(count($problems) . ' row(s) left out:');
    foreach ($problems as $p) {
        out("  - $p");
    }
}
if (!$commit) {
    out('Nothing changed. Add --commit to apply.');
    exit(0);
}
if (!$actions) {
    out('Nothing to apply.');
    exit(0);
}

// The old values first, so this can be undone.
$byId = [];
foreach ($members as $m) {
    $byId[$m['id']] = $m;
}
$undoRows = [];
foreach ($actions as $a) {
    foreach (array_filter([$a['id'], $a['retire']['id'] ?? null]) as $id) {
        $m = $byId[$id];
        $undoRows[] = [$id, $m['mobile'], $m['status'], $m['user_id'], $m['user_status']];
    }
}
$undo = dirname(realpath($file)) . '/member_phones_undo_' . date('Ymd_His') . '.csv';
$fh = fopen($undo, 'w') ?: fail("cannot write $undo");
fputcsv($fh, $undoCols, ',', '"', '');
foreach ($undoRows as $r) {
    fputcsv($fh, $r, ',', '"', '');
}
fclose($fh);
out("Old values saved to $undo");

$pdo->beginTransaction();
try {
    // Only while mobile still holds what the plan saw (empty, or the main number repeated).
    $setMobile = $pdo->prepare("UPDATE customers SET mobile = ? WHERE customer_id = ? AND COALESCE(mobile, '') = ?");
    $retireC = $pdo->prepare("UPDATE customers SET status = 'dormant', late_rule_dormant = 0 WHERE customer_id = ?");
    $retireU = $pdo->prepare("UPDATE users SET status = 'dormant' WHERE user_id = ?");
    $phones = 0;
    $merged = 0;
    foreach ($actions as $a) {
        if ($a['mobile'] !== null) {
            $setMobile->execute([$a['mobile'], $a['id'], $byId[$a['id']]['mobile']]);
            $phones += $setMobile->rowCount();
        }
        if ($a['retire'] !== null) {
            $retireC->execute([$a['retire']['id']]);
            if ($a['retire']['user_id'] > 0) {
                $retireU->execute([$a['retire']['user_id']]);
            }
            $merged++;
        }
    }
    $pdo->prepare("INSERT INTO activity_logs (user_id, action, module, created_at) VALUES (0, ?, 'Members', NOW())")
        ->execute(["Second phones added to $phones member(s); $merged duplicate record(s) set Dormant (bin/member_phones.php, $source)."]);
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    fail('nothing changed: ' . $e->getMessage());
}
out("Done: $phones second phone(s) added, $merged duplicate(s) set Dormant.");
