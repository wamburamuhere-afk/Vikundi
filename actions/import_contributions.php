<?php
// actions/import_contributions.php
// Bulk transaction import — our own template OR an M-Koba statement. Each row is
// normalised by includes/transaction_import.php, matched to a member by phone,
// de-duplicated, and inserted into `contributions` as a PENDING transaction.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/require_csrf.php'; // audit H6: valid CSRF token required
require_once __DIR__ . '/../includes/transaction_import.php';
require_once __DIR__ . '/../roots.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401); // audit: refusal must not return HTTP 200
    die("Unauthorized access. Please login first.");
}

$response = ['success' => false, 'message' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['upload_file'])) {
    $upload_type = $_POST['upload_type'] ?? 'existing_report';
    $isMkoba = ($upload_type === 'mkoba_statement');
    $file = $_FILES['upload_file']['tmp_name'];

    if (!is_uploaded_file($file)) {
        $_SESSION['import_response'] = ['success' => false, 'message' => 'No file uploaded.'];
        header('Location: ' . getUrl('transactions'));
        exit;
    }

    // Read the whole file into rows. An .xlsx is read directly (dependency-free)
    // so long numeric TRANS_IDs keep their full value instead of Excel's
    // "3.83E+15"; everything else is read as CSV. Both yield positional rows.
    $origName = (string) ($_FILES['upload_file']['name'] ?? '');
    $isXlsx   = (bool) preg_match('/\.xlsx$/i', $origName);
    try {
        if ($isXlsx) {
            require_once __DIR__ . '/../includes/xlsx_reader.php';
            $allRows = xlsx_read_rows($file);
        } else {
            $allRows = [];
            $handle = fopen($file, 'r');
            if ($handle) {
                while (($r = fgetcsv($handle)) !== false) { $allRows[] = $r; }
                fclose($handle);
            }
        }
    } catch (Throwable $e) {
        $_SESSION['import_response'] = ['success' => false, 'message' => 'Could not read the file: ' . $e->getMessage()];
        header('Location: ' . getUrl('transactions'));
        exit;
    }
    if (!$allRows) {
        $_SESSION['import_response'] = ['success' => false, 'message' => 'The file is empty.'];
        header('Location: ' . getUrl('transactions'));
        exit;
    }

    // An M-Koba export may carry a title line above the column names (the Digital
    // Group Saving report does): start at the real header row.
    if ($isMkoba && ($h = mkoba_header_index($allRows)) !== null) {
        $allRows = array_slice($allRows, $h);
    }

    // Header row → lowercased, trimmed names (handles a UTF-8 BOM on col 1).
    $headers = array_map(function ($h) {
        return strtolower(trim(str_replace("\xEF\xBB\xBF", '', (string) $h)));
    }, array_shift($allRows));
    $dataRows = $allRows;

    $imported = 0; $skipped = 0; $duplicates = 0; $unmatched = []; $sciTransIds = 0;
    unset($_SESSION['import_unmatched']); // clear any rejects held from a prior import

    // Every active member's numbers (phone, second phone, M-Koba number), read once
    // (a lookup per row instead of a search). More than one member on a number = a
    // shared phone: never guess (txn_pick_member).
    $phoneIndex = txn_phone_index($pdo->query("
        SELECT c.customer_id, c.phone, c.mobile, c.mpesa_number FROM customers c
        JOIN users u ON c.user_id = u.user_id
        WHERE u.status = 'active' AND c.is_deceased = 0
    ")->fetchAll(PDO::FETCH_ASSOC));
    $dupByReceipt = $pdo->prepare("SELECT COUNT(*) FROM contributions WHERE mkoba_receipt = ? AND member_id = ?");
    $dupByRow     = $pdo->prepare("SELECT COUNT(*) FROM contributions WHERE member_id = ? AND amount = ? AND contribution_date = ?");
    $insert = $pdo->prepare("
        INSERT INTO contributions (
            member_id, amount, contribution_type, contribution_date, description, status,
            receipt_number, account,
            mkoba_receipt, mkoba_trans_type, mkoba_source, mkoba_destination,
            mkoba_member_id_str, mkoba_member_name, mkoba_trans_id, mkoba_sno,
            created_by, created_at
        ) VALUES (?, ?, ?, ?, ?, 'pending', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
    ");

    $mkobaRows = []; // raw statement rows kept for the reconciliation mirror

    try {
        $pdo->beginTransaction();

        foreach ($dataRows as $data) {
            // Skip wholly empty lines.
            if (count(array_filter($data, fn($v) => trim((string) $v) !== '')) === 0) continue;

            $assoc = [];
            foreach ($headers as $i => $key) {
                if ($key !== '') $assoc[$key] = $data[$i] ?? '';
            }
            if ($isMkoba) {
                $assoc = mkoba_normalize_assoc($assoc); // both M-Koba exports read the same from here
                $mkobaRows[] = $assoc;
                // Flag Excel-corrupted Trans IDs so we can warn (and nudge to .xlsx / raw CSV).
                if (preg_match('/^\d+(\.\d+)?[eE][+\-]?\d+$/', trim((string) ($assoc['trans_id'] ?? '')))) $sciTransIds++;
            }

            $p = $isMkoba ? mkoba_parse_row($assoc) : txn_template_parse_row($assoc);
            if ($p === null) { $skipped++; continue; } // non-contribution / missing phone or amount

            [$member_id, $whyUnmatched] = txn_pick_member($phoneIndex[$p['phone']] ?? []);
            if (!$member_id) {
                $unmatched[] = [
                    'name'       => $p['name'],
                    'phone'      => $p['phone'],
                    'amount'     => $p['amount'],
                    'date'       => $p['date'] ?? '',
                    'receipt'    => $p['receipt'],
                    'trans_type' => $p['trans_type'],
                    'reason'     => $whyUnmatched,
                ];
                continue;
            }

            // De-dupe: by receipt when present, else by member+amount+date.
            if ($p['receipt'] !== '') {
                $dupByReceipt->execute([$p['receipt'], $member_id]);
                $isDup = (int) $dupByReceipt->fetchColumn() > 0;
            } else {
                $dupByRow->execute([$member_id, $p['amount'], $p['date'] ?? date('Y-m-d')]);
                $isDup = (int) $dupByRow->fetchColumn() > 0;
            }
            if ($isDup) { $duplicates++; continue; }

            $insert->execute([
                $member_id, $p['amount'], $p['type'], $p['date'] ?? date('Y-m-d'), $p['description'],
                $p['receipt'] !== '' ? $p['receipt'] : null,
                $p['account'],
                $p['receipt'] !== '' ? $p['receipt'] : null,
                $p['trans_type'] !== '' ? $p['trans_type'] : null,
                $p['source'] !== '' ? $p['source'] : null,
                $p['destination'] !== '' ? $p['destination'] : null,
                $p['phone'],
                $p['name'] !== '' ? $p['name'] : null,
                $p['trans_id'] !== '' ? $p['trans_id'] : null,
                $p['sno'] !== '' ? $p['sno'] : null,
                $_SESSION['user_id'],
            ]);
            $imported++;
        }

        $pdo->commit();

        // Build the reconciliation mirror for this statement (after commit, so
        // rows link to the contributions just saved). Table absent on old DBs →
        // skip quietly rather than fail the import.
        if ($isMkoba && $mkobaRows) {
            try {
                require_once __DIR__ . '/../includes/mkoba_mirror.php';
                $batch = basename((string) ($_FILES['upload_file']['name'] ?? 'M-Koba statement'));
                mkoba_populate_mirror($pdo, $mkobaRows, $batch);
            } catch (Throwable $mirrorErr) {
                error_log('M-Koba mirror build skipped: ' . $mirrorErr->getMessage());
            }
        }

        $parts = ["Imported $imported transaction(s) (pending approval)."];
        if ($duplicates) $parts[] = "$duplicates already on record — skipped.";
        if ($skipped)    $parts[] = "$skipped non-contribution row(s) ignored.";
        if ($sciTransIds) $parts[] = "Note: $sciTransIds Trans ID(s) were corrupted by Excel (shown as e.g. 3.8E+15) — they fall back to the receipt. For exact Trans IDs, upload the original .xlsx or a raw CSV (don't open it in Excel first).";
        if ($unmatched) {
            $preview = array_map(
                fn($r) => ($r['name'] !== '' ? $r['name'] : 'Unknown') . ' (' . $r['phone'] . ')',
                array_slice($unmatched, 0, 8)
            );
            $shared = count(array_filter($unmatched, fn($r) => str_starts_with((string) $r['reason'], 'Phone shared')));
            $why = $shared ? ' (' . (count($unmatched) - $shared) . " no member, $shared on a phone shared by several members)" : ' (no member)';
            $parts[] = count($unmatched) . " unmatched$why: " . implode(', ', $preview) . (count($unmatched) > 8 ? '…' : '');
            // Hold the full reject list for a one-shot CSV download on the page.
            $_SESSION['import_unmatched'] = $unmatched;
            $response['unmatched_count'] = count($unmatched);
        }

        $response['success'] = true;
        $response['message'] = implode(' ', $parts);

        if ($imported > 0) {
            require_once __DIR__ . '/../includes/activity_logger.php';
            logCreate('Transactions', (string) $imported, $isMkoba ? 'M-Koba import' : 'Bulk import');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $response['message'] = 'Import error: ' . $e->getMessage();
    }

    // No fclose() here. The CSV handle is closed where the file is read, above,
    // and an .xlsx never opens one. Closing it a second time throws a TypeError
    // in PHP 8 — AFTER the rows are committed — so every import saved its data
    // and then showed the user an HTTP 500 instead of the result.
} else {
    $response['message'] = 'Invalid request.';
}

$_SESSION['import_response'] = $response;
header('Location: ' . getUrl('transactions'));
exit;
