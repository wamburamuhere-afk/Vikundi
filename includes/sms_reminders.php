<?php
/**
 * includes/sms_reminders.php — the contribution SMS reminder.
 *
 * Once a month, 3 days before the pay-by day, every active member who is behind
 * gets one SMS with the amount they owe:
 *
 *   Habari Juma, kumbukumbu ya mchango: unadaiwa TSh 20,000. Mwisho wa kulipa ni 9 Des.
 *   Lipa mapema kuepuka faini.
 *
 *   - The pay-by day is the group's late-payment day (late_fine_day, Group Settings):
 *     month M is paid by that day of month M+1. The reminder is for month M.
 *   - "Behind" and the amount are the member statement's own figures
 *     (cs_group_schedules + cs_calendar_grid + cs_arrears_from_grid), counted up to
 *     the end of month M, with every payment made so far. The SMS never disagrees
 *     with the statement.
 *   - Off by default (sms_reminders_enabled). Each member gets at most one reminder
 *     per month (sms_reminder_log), so running twice sends nothing twice. If the
 *     server missed the day, the next run within the 3 days still sends.
 *   - The group's SMS balance: when the members behind outnumber the SMS left,
 *     the ones owing the most get it and the rest are counted as skipped.
 *   - Each SMS is one part (160 plain characters): the name is shortened or left out
 *     before that is exceeded. In the member's own language (Swahili by default).
 *
 * The result of the last run is kept in group_settings 'sms_reminder_last_run' and
 * shown on SMS Settings. Run by bin/sms_reminders.php, daily at 09:00.
 */

require_once __DIR__ . '/contribution_standing.php';
require_once __DIR__ . '/late_rules.php';      // late_settings(), late_add_months(), late_deadline()
require_once __DIR__ . '/sms_platform.php';    // vk_sms_parts()

if (!defined('VK_REMINDER_DAYS_BEFORE')) {
    define('VK_REMINDER_DAYS_BEFORE', 3);
}

if (!function_exists('vk_rem_enabled')) {
    function vk_rem_enabled(array $settings): bool
    {
        return (string) ($settings['sms_reminders_enabled'] ?? '0') === '1';
    }
}

if (!function_exists('vk_rem_due')) {
    /**
     * Is a reminder due today? Returns ['ym' => month being reminded, 'deadline' => Y-m-d]
     * when today is within the $daysBefore days before a pay-by day, else null.
     */
    function vk_rem_due(DateTimeInterface $today, int $fineDay, int $daysBefore = VK_REMINDER_DAYS_BEFORE): ?array
    {
        $t = $today->format('Y-m-d');
        $thisYm = $today->format('Y-m');
        foreach ([-2, -1, 0] as $n) {
            $ym = late_add_months($thisYm, $n);
            $deadline = late_deadline($ym, $fineDay);
            $first = date('Y-m-d', strtotime("$deadline -$daysBefore days"));
            if ($t >= $first && $t < $deadline) {
                return ['ym' => $ym, 'deadline' => $deadline];
            }
        }
        return null;
    }
}

if (!function_exists('vk_rem_next_date')) {
    /** The next day a reminder goes out, on or after $today (Y-m-d). */
    function vk_rem_next_date(DateTimeInterface $today, int $fineDay, int $daysBefore = VK_REMINDER_DAYS_BEFORE): string
    {
        $t = $today->format('Y-m-d');
        foreach ([-1, 0, 1] as $n) {
            $deadline = late_deadline(late_add_months($today->format('Y-m'), $n), $fineDay);
            $first = date('Y-m-d', strtotime("$deadline -$daysBefore days"));
            if ($first >= $t) {
                return $first;
            }
        }
        return $t;
    }
}

if (!function_exists('vk_rem_message')) {
    /**
     * The reminder text, always one SMS part. $deadline is Y-m-d; $fine says whether
     * the group fines late payers (the "to avoid a fine" line).
     */
    function vk_rem_message(string $firstName, float $owed, string $deadline, bool $sw, bool $fine): string
    {
        $ts = strtotime($deadline);
        $m = (int) date('n', $ts) - 1;
        $mon = $sw ? ['Jan', 'Feb', 'Mac', 'Apr', 'Mei', 'Jun', 'Jul', 'Ago', 'Sep', 'Okt', 'Nov', 'Des'][$m] : date('M', $ts);
        $day = date('j', $ts) . ' ' . $mon;
        $amt = 'TSh ' . number_format(round($owed), 0);

        // Plain letters only: one accented letter would make it a 70-character SMS.
        $name = trim((string) preg_replace('/[^A-Za-z\' -]/', '', (string) (@iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $firstName) ?: '')));
        $name = mb_substr($name, 0, 20);

        $build = static function (string $name) use ($sw, $fine, $amt, $day): string {
            $hi = $sw ? 'Habari' : 'Hello';
            $hi = $name !== '' ? "$hi $name" : $hi;
            return $sw
                ? "$hi, kumbukumbu ya mchango: unadaiwa $amt. Mwisho wa kulipa ni $day." . ($fine ? ' Lipa mapema kuepuka faini.' : ' Tafadhali lipa mapema.')
                : "$hi, contribution reminder: you owe $amt. Please pay by $day." . ($fine ? ' Pay early to avoid a fine.' : '');
        };
        $text = $build($name);
        return vk_sms_parts($text) > 1 ? $build('') : $text;
    }
}

if (!function_exists('vk_rem_pick')) {
    /**
     * Who gets it when only $remaining SMS are left: the members owing the most.
     * $members: list of ['owed' => float, ...]. Returns [send list, skipped list].
     */
    function vk_rem_pick(array $members, ?int $remaining): array
    {
        usort($members, static fn($a, $b) => $b['owed'] <=> $a['owed']);
        if ($remaining === null || $remaining >= count($members)) {
            return [$members, []];
        }
        $remaining = max(0, $remaining);
        return [array_slice($members, 0, $remaining), array_slice($members, $remaining)];
    }
}

if (!function_exists('vk_rem_ensure_table')) {
    function vk_rem_ensure_table(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS sms_reminder_log (
            id INT AUTO_INCREMENT PRIMARY KEY,
            customer_id INT NOT NULL,
            for_ym CHAR(7) NOT NULL,
            owed DECIMAL(14,2) NOT NULL DEFAULT 0,
            sms_id INT NULL,
            sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_reminder_member_month (customer_id, for_ym)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
}

if (!function_exists('vk_rem_candidates')) {
    /**
     * Active members with a phone who are behind at the end of month $ym and have not
     * had this month's reminder. Each: customer_id, first_name, phone, sw, owed.
     */
    function vk_rem_candidates(PDO $pdo, string $ym): array
    {
        $asOf = new DateTime(date('Y-m-t', strtotime("$ym-01")));
        $schedules = cs_group_schedules($pdo, $asOf);

        $rows = $pdo->prepare("
            SELECT c.customer_id, c.first_name, c.phone, u.preferred_language
              FROM customers c
              LEFT JOIN users u ON u.user_id = c.user_id
             WHERE c.status = 'active' AND c.phone IS NOT NULL AND c.phone <> ''
               AND NOT EXISTS (SELECT 1 FROM sms_reminder_log l WHERE l.customer_id = c.customer_id AND l.for_ym = ?)");
        $rows->execute([$ym]);

        $out = [];
        foreach ($rows->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $id = (int) $r['customer_id'];
            if (!isset($schedules[$id])) {
                continue;
            }
            $arrears = cs_arrears_from_grid(cs_calendar_grid($schedules[$id]['schedule'], $asOf));
            if ($arrears['amount'] < 1) {
                continue;
            }
            $out[] = [
                'customer_id' => $id,
                'first_name'  => (string) $r['first_name'],
                'phone'       => (string) $r['phone'],
                'sw'          => ($r['preferred_language'] ?? 'sw') !== 'en',
                'owed'        => (float) $arrears['amount'],
            ];
        }
        return $out;
    }
}

if (!function_exists('vk_rem_run')) {
    /**
     * Run today's reminder for this group.
     *
     * @param array $opt dry_run (bool)  — work out who and what, send and record nothing
     *                   send (callable) — fn(phone, text, name): ['success','message','sms_id'];
     *                                     default sms_send()
     *                   remaining (?int) — SMS left; default the group's SMS balance
     *                                     (null = no limit, a single site)
     * @return array status ('off' | 'not_today' | 'blocked' | 'done' | 'dry_run'), ym,
     *               deadline, behind, sent, failed, skipped, reason, list (dry run)
     */
    function vk_rem_run(PDO $pdo, DateTimeInterface $today, array $opt = []): array
    {
        $settings = $pdo->query("SELECT setting_key, setting_value FROM group_settings")->fetchAll(PDO::FETCH_KEY_PAIR);
        $out = ['status' => 'off', 'ym' => null, 'deadline' => null, 'behind' => 0, 'sent' => 0,
                'failed' => 0, 'skipped' => 0, 'reason' => null, 'list' => []];
        $dry = !empty($opt['dry_run']);
        if (!vk_rem_enabled($settings) && !$dry) {
            return $out;
        }
        $late = late_settings($settings);
        $due = vk_rem_due($today, (int) $late['fine_day']);
        if ($due === null) {
            $out['status'] = 'not_today';
            $out['next'] = vk_rem_next_date($today, (int) $late['fine_day']);
            return $out;
        }
        $out['ym'] = $due['ym'];
        $out['deadline'] = $due['deadline'];

        vk_rem_ensure_table($pdo);
        $members = vk_rem_candidates($pdo, $due['ym']);
        $out['behind'] = count($members);

        // What the group may still send: its SMS balance (one SMS a member).
        $remaining = $opt['remaining'] ?? null;
        if (!array_key_exists('remaining', $opt) && ($plat = vk_sms_platform()) !== null) {
            $check = vk_sms_check($plat, (string) (vk_sms_account()['token'] ?? '') !== '', vk_sms_balance($pdo, $plat)['left'], 0);
            if ($check['reason'] !== null && $check['remaining'] > 0) {
                $out['status'] = 'blocked';
                $out['reason'] = $check['reason'];
                if (!$dry && $out['behind'] > 0) {
                    vk_rem_save_last_run($pdo, $out);
                }
                return $out;
            }
            $remaining = $check['remaining'];
        }
        [$send, $skip] = vk_rem_pick($members, $remaining);
        $out['skipped'] = count($skip);

        $fine = $late['enabled'] && $late['fine'] > 0;
        if ($dry) {
            foreach ($send as $m) {
                $out['list'][] = $m + ['text' => vk_rem_message($m['first_name'], $m['owed'], $due['deadline'], $m['sw'], $fine)];
            }
            $out['status'] = 'dry_run';
            return $out;
        }

        $sender = $opt['send'] ?? static fn(string $phone, string $text, string $name): array
            => sms_send($phone, $text, ['recipient_name' => $name, 'created_by' => null]);
        $log = $pdo->prepare("INSERT IGNORE INTO sms_reminder_log (customer_id, for_ym, owed, sms_id) VALUES (?, ?, ?, ?)");
        foreach ($send as $m) {
            $r = $sender($m['phone'], vk_rem_message($m['first_name'], $m['owed'], $due['deadline'], $m['sw'], $fine), $m['first_name']);
            if (!empty($r['success'])) {
                $log->execute([$m['customer_id'], $due['ym'], $m['owed'], $r['sms_id'] ?? null]);
                $out['sent']++;
            } else {
                $out['failed']++;
                $out['reason'] = $out['reason'] ?? ($r['message'] ?? null);
            }
        }
        $out['status'] = 'done';

        // What SMS Settings shows. A run that found nobody to remind is not worth replacing the last one.
        if ($out['behind'] > 0) {
            vk_rem_save_last_run($pdo, $out);
        }
        return $out;
    }
}

if (!function_exists('vk_rem_save_last_run')) {
    /**
     * Keep a run's result for SMS Settings (group_settings 'sms_reminder_last_run').
     * A catch-up run for the same month adds to the first: SMS Settings shows the
     * month's total sent, and what is still failed or skipped now.
     */
    function vk_rem_save_last_run(PDO $pdo, array $r): void
    {
        $prev = json_decode((string) $pdo->query("SELECT setting_value FROM group_settings WHERE setting_key = 'sms_reminder_last_run'")->fetchColumn(), true);
        if (is_array($prev) && ($prev['ym'] ?? null) === $r['ym']) {
            $r['sent'] += (int) ($prev['sent'] ?? 0);
            $r['behind'] = max($r['behind'], (int) ($prev['behind'] ?? 0));
        }
        $pdo->prepare("REPLACE INTO group_settings (setting_key, setting_value, updated_at) VALUES ('sms_reminder_last_run', ?, NOW())")
            ->execute([json_encode(['at' => date('Y-m-d H:i'), 'status' => $r['status'], 'ym' => $r['ym'], 'deadline' => $r['deadline'],
                'behind' => $r['behind'], 'sent' => $r['sent'], 'failed' => $r['failed'], 'skipped' => $r['skipped'],
                'reason' => $r['reason']])]);
    }
}
