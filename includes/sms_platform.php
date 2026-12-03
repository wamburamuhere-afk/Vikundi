<?php
/**
 * includes/sms_platform.php — SMS for groups on the shared server, through BJP's one
 * NextSMS account.
 *
 *   - The API token is in a server-only file, /etc/vikundi/sms.php (never in a group's
 *     database, never in git). A group cannot see it.
 *   - Each group's SMS settings are in the registry, tenants.sms (JSON), set from the
 *     super-admin panel: the approved Sender ID, on/off, the price per SMS part, and the
 *     SMS it has bought. The group reads them with its registry row, like Features.
 *   - SMS are prepaid. A group buys a bundle from BJP (recorded in the panel, kept in the
 *     registry's sms_purchases, copied to the group's own sms_purchases by sms_sync);
 *     `bought` is the total. Its balance is bought minus the SMS parts it has sent since
 *     `count_from` (the first purchase), counted from its own sms_logs.
 *   - A group asks for a Sender ID on its SMS Settings page; bin/sms_sync.php carries the
 *     request to the panel, where the super-admin approves it with the exact registered
 *     name, or rejects it.
 *   - Before anything is sent the balance is checked: when it can't cover the message,
 *     nothing is sent.
 *
 * On a single site (no registry) none of this applies and the group's own gateway
 * settings are used, as before (includes/sms_helper.php).
 */

const VK_SMS_DEFAULT_PRICE = 15.0;  // TSh per SMS part
const VK_SMS_LOW_LEFT      = 100;   // warn when this few SMS are left (or 10% of what was bought)
const VK_NEXTSMS_BASE      = 'https://messaging-service.co.tz';

if (!function_exists('vk_sms_defaults')) {
    function vk_sms_defaults(): array
    {
        return [
            'enabled'        => true,
            'sender_id'      => '',      // the approved Sender ID, exactly as NextSMS registered it
            'status'         => 'none',  // none | requested | approved | rejected (the latest request)
            'price'          => VK_SMS_DEFAULT_PRICE,
            'bought'         => 0,       // SMS parts bought, all purchases less reversals
            'count_from'     => null,    // sends from this time count against what was bought
            'requested_name' => '',
            'request_reason' => '',
            'requested_at'   => null,
            'decided_at'     => null,
            'decision_note'  => '',
        ];
    }
}

if (!function_exists('vk_sms_parse')) {
    /** The registry's tenants.sms JSON, with defaults for anything missing. */
    function vk_sms_parse($json): array
    {
        $raw = is_array($json) ? $json : (is_string($json) && $json !== '' ? (json_decode($json, true) ?: []) : []);
        $s = array_merge(vk_sms_defaults(), array_intersect_key($raw, vk_sms_defaults()));
        $s['enabled']       = (bool) $s['enabled'];
        $s['sender_id']     = (string) $s['sender_id'];
        $s['status']        = in_array($s['status'], ['none', 'requested', 'approved', 'rejected'], true) ? $s['status'] : 'none';
        $s['price']         = max(0.0, (float) $s['price']);
        $s['bought']        = (int) $s['bought'];
        $s['count_from']    = is_string($s['count_from']) && $s['count_from'] !== '' ? $s['count_from'] : null;
        return $s;
    }
}

if (!function_exists('vk_sms_encode')) {
    function vk_sms_encode(array $s): string
    {
        return (string) json_encode(vk_sms_parse($s), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}

if (!function_exists('vk_sms_sender_problem')) {
    /** Why a Sender ID can't be used (3 to 11 letters or digits; a space, dot or dash allowed), or null. */
    function vk_sms_sender_problem(string $name): ?string
    {
        $name = trim($name);
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9 .\-]{1,9}[A-Za-z0-9]$/', $name)) {
            return 'A Sender ID is 3 to 11 letters or digits (a space, dot or dash may be inside it).';
        }
        return null;
    }
}

if (!function_exists('vk_sms_is_gsm')) {
    /** Does the text fit the GSM 7-bit alphabet? Anything else (emoji, many accents) is sent as Unicode. */
    function vk_sms_is_gsm(string $text): bool
    {
        static $gsm = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà^{}\\[~]|€";
        foreach (mb_str_split($text) as $ch) {
            if (mb_strpos($gsm, $ch) === false) {
                return false;
            }
        }
        return true;
    }
}

if (!function_exists('vk_sms_parts')) {
    /**
     * How many SMS parts NextSMS charges for a text: GSM 160 characters (153 a part when
     * longer; ^{}\[~]|€ count twice), Unicode 70 (67 a part).
     */
    function vk_sms_parts(string $text): int
    {
        if ($text === '') {
            return 0;
        }
        if (vk_sms_is_gsm($text)) {
            $len = mb_strlen($text) + preg_match_all('/[\^{}\\\\\[~\]|€]/u', $text);
            return $len <= 160 ? 1 : (int) ceil($len / 153);
        }
        $len = mb_strlen($text);
        return $len <= 70 ? 1 : (int) ceil($len / 67);
    }
}

if (!function_exists('vk_sms_low')) {
    /** Is the balance low: VK_SMS_LOW_LEFT or fewer SMS left, or 10% of what was bought? */
    function vk_sms_low(int $left, int $bought): bool
    {
        return $left <= max(VK_SMS_LOW_LEFT, (int) floor($bought * 0.1));
    }
}

if (!function_exists('vk_sms_check')) {
    /**
     * May this group send $newParts more SMS parts now? $left is its balance
     * (vk_sms_balance()). Returns ['ok' => bool, 'remaining' => int, 'reason' => ?string,
     * 'warn' => bool (the balance is low after this send)].
     */
    function vk_sms_check(array $s, bool $tokenSet, int $left, int $newParts, bool $sw = false): array
    {
        $remaining = max(0, $left);
        $out = ['ok' => false, 'remaining' => $remaining, 'reason' => null,
                'warn' => vk_sms_low($remaining - $newParts, (int) $s['bought'])];
        if (!$tokenSet) {
            $out['reason'] = $sw ? 'Huduma ya SMS bado haijawekwa kwenye seva. Wasiliana na BJP Technologies.'
                                 : 'SMS is not set up on the server yet. Please contact BJP Technologies.';
        } elseif ($s['sender_id'] === '') {
            $out['reason'] = $sw ? 'Kikundi bado hakina Sender ID iliyoidhinishwa. Omba moja kwenye Mipangilio ya SMS.'
                                 : 'This group has no approved Sender ID yet. Request one under SMS Settings.';
        } elseif (!$s['enabled']) {
            $out['reason'] = $sw ? 'SMS imezimwa kwa kikundi hiki. Wasiliana na BJP Technologies.'
                                 : 'SMS is turned off for this group. Please contact BJP Technologies.';
        } elseif ($newParts > $remaining) {
            $out['reason'] = $sw
                ? ($remaining === 0
                    ? 'SMS zimeisha. Nunua SMS zaidi kutoka BJP Technologies.'
                    : "SMS hazitoshi: zimebaki $remaining, ujumbe huu unahitaji $newParts. Nunua SMS zaidi kutoka BJP Technologies.")
                : ($remaining === 0
                    ? 'No SMS left. Buy more SMS from BJP Technologies.'
                    : "Not enough SMS: $remaining left, and this needs $newParts. Buy more SMS from BJP Technologies.");
        } else {
            $out['ok'] = true;
        }
        return $out;
    }
}

if (!function_exists('vk_sms_reference')) {
    /** The reference sent with each SMS ("ukuu-123"), so a delivery report finds its group and log row. */
    function vk_sms_reference(string $sub, int $smsId): string
    {
        return substr($sub . '-' . $smsId, 0, 50);
    }

    /** [subdomain, sms_id] from a reference, or null. */
    function vk_sms_parse_reference(?string $ref): ?array
    {
        return preg_match('/^([a-z0-9][a-z0-9-]{0,40})-(\d{1,10})$/', (string) $ref, $m) ? [$m[1], (int) $m[2]] : null;
    }
}

if (!function_exists('vk_sms_spec')) {
    /** The settings as a command-line value: "enabled:on,price:15". */
    function vk_sms_spec(bool $enabled, float $price): string
    {
        return 'enabled:' . ($enabled ? 'on' : 'off') . ',price:' . rtrim(rtrim(number_format($price, 2, '.', ''), '0'), '.');
    }

    /**
     * ['enabled' => bool, 'price' => float] from a spec, or the problem as a string.
     * A "limit:" from a request saved before bundles replaced the monthly limit is ignored.
     */
    function vk_sms_spec_parse(string $spec): array|string
    {
        $out = [];
        foreach (array_filter(array_map('trim', explode(',', $spec))) as $pair) {
            [$k, $v] = array_pad(explode(':', $pair, 2), 2, '');
            if ($k === 'enabled' && in_array($v, ['on', 'off'], true)) {
                $out['enabled'] = $v === 'on';
            } elseif ($k === 'price' && is_numeric($v) && (float) $v >= 0 && (float) $v <= 10000) {
                $out['price'] = round((float) $v, 2);
            } elseif ($k === 'limit' && ctype_digit($v)) {
                continue;
            } else {
                return "'$pair' is not understood";
            }
        }
        return count($out) === 2 ? $out : 'give enabled and price';
    }
}

if (!function_exists('vk_sms_purchase_problem')) {
    /**
     * Why a purchase can't be recorded, or null: SMS is a whole number from 1 to
     * 1,000,000; the date a real day, not in the future; reference up to 100 and note
     * up to 300 characters, without control characters.
     */
    function vk_sms_purchase_problem($sms, string $date, string $ref, string $note, ?string $today = null): ?string
    {
        if (!is_int($sms) || $sms < 1 || $sms > 1000000) {
            return 'SMS bought: a whole number from 1 to 1,000,000.';
        }
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date) {
            return 'Date: YYYY-MM-DD.';
        }
        if ($date > ($today ?? date('Y-m-d'))) {
            return 'Date: not in the future.';
        }
        if (mb_strlen($ref) > 100 || mb_strlen($note) > 300 || preg_match('/[\x00-\x1F\x7F]/', $ref . $note)) {
            return 'Reference up to 100 characters, note up to 300, on one line.';
        }
        return null;
    }
}

if (!function_exists('vk_sms_after_purchase')) {
    /**
     * The group's settings after a purchase (or a reversal, $sms < 0): `bought` moves by
     * $sms, and the first purchase starts the count, so what was sent before isn't charged.
     */
    function vk_sms_after_purchase(array $s, int $sms, string $now): array
    {
        $s['bought'] = (int) $s['bought'] + $sms;
        if ($s['count_from'] === null) {
            $s['count_from'] = $now;
        }
        return $s;
    }
}

if (!function_exists('vk_sms_take_request')) {
    /**
     * A group's Sender ID request (its group_settings.sms_sender_request: name, reason, at)
     * carried into its registry settings. Null when there is nothing new: no request, or
     * this one was already carried (its time is the registry's requested_at), so an
     * approved or rejected request is never raised again.
     */
    function vk_sms_take_request(array $sms, $requestJson): ?array
    {
        $req = is_array($requestJson) ? $requestJson : json_decode((string) $requestJson, true);
        if (!is_array($req) || empty($req['at']) || vk_sms_sender_problem((string) ($req['name'] ?? '')) !== null) {
            return null;
        }
        if ((string) $req['at'] === (string) ($sms['requested_at'] ?? '')) {
            return null;
        }
        return array_merge($sms, [
            'status'         => 'requested',
            'requested_name' => strtoupper(trim((string) $req['name'])),
            'request_reason' => mb_substr(trim((string) ($req['reason'] ?? '')), 0, 300),
            'requested_at'   => (string) $req['at'],
            'decision_note'  => '',
        ]);
    }
}

// ── the group's own view ───────────────────────────────────────────────────────

if (!function_exists('vk_sms_platform')) {
    /** This group's SMS settings from the registry, or null on a single site (no registry). */
    function vk_sms_platform(): ?array
    {
        if (!function_exists('vk_tenant_current')) {
            require_once __DIR__ . '/tenant.php';
        }
        $row = vk_tenant_current();
        if (!is_array($row)) {
            return null;
        }
        return vk_sms_parse($row['sms'] ?? null) + ['subdomain' => (string) $row['subdomain']];
    }
}

if (!function_exists('vk_sms_account')) {
    /** BJP's NextSMS account settings from /etc/vikundi/sms.php: token, low_balance. Empty when absent. */
    function vk_sms_account(): array
    {
        static $acc = null;
        if ($acc === null) {
            $file = getenv('VIKUNDI_SMS_CONFIG') ?: '/etc/vikundi/sms.php';
            $acc = is_file($file) && is_readable($file) ? (require $file) : [];
            $acc = is_array($acc) ? $acc : [];
        }
        return $acc;
    }
}

if (!function_exists('vk_sms_month_usage')) {
    /** What this group sent in a month (Y-m, default this month): messages, parts and its charge in TSh. */
    function vk_sms_month_usage(PDO $pdo, ?string $ym = null): array
    {
        $ym = $ym ?? date('Y-m');
        $from = $ym . '-01 00:00:00';
        $to = date('Y-m-d H:i:s', strtotime($from . ' +1 month'));
        try {
            $st = $pdo->prepare("SELECT COUNT(*) AS messages, COALESCE(SUM(segments), 0) AS parts, COALESCE(SUM(charge), 0) AS cost
                                   FROM sms_logs WHERE status = 'sent' AND created_at >= ? AND created_at < ?");
            $st->execute([$from, $to]);
            $r = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            $r = []; // no sms_logs table yet: nothing sent
        }
        return ['messages' => (int) ($r['messages'] ?? 0), 'parts' => (int) ($r['parts'] ?? 0), 'cost' => (float) ($r['cost'] ?? 0)];
    }
}

if (!function_exists('vk_sms_sent_since')) {
    /** SMS parts this group has sent since a time (all time when null). 0 without sms_logs. */
    function vk_sms_sent_since(PDO $pdo, ?string $from): int
    {
        try {
            $st = $pdo->prepare("SELECT COALESCE(SUM(segments), 0) FROM sms_logs WHERE status = 'sent' AND created_at >= ?");
            $st->execute([$from ?? '1970-01-01 00:00:00']);
            return (int) $st->fetchColumn();
        } catch (Throwable $e) {
            return 0;
        }
    }
}

if (!function_exists('vk_sms_balance')) {
    /** This group's SMS: ['bought', 'sent' (since the count started), 'left' (never below 0)]. */
    function vk_sms_balance(PDO $pdo, array $s): array
    {
        $bought = (int) $s['bought'];
        $sent = $s['count_from'] === null ? 0 : vk_sms_sent_since($pdo, $s['count_from']);
        return ['bought' => $bought, 'sent' => $sent, 'left' => max(0, $bought - $sent)];
    }
}

if (!function_exists('vk_sms_ensure_purchases_table')) {
    /**
     * The group's copy of its SMS purchases (the registry's sms_purchases rows for this
     * group, same ids), written by bin/sms_sync.php and read by the SMS page.
     */
    function vk_sms_ensure_purchases_table(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS sms_purchases (
            id          INT UNSIGNED  NOT NULL PRIMARY KEY,   -- the registry's id
            sms         INT           NOT NULL,               -- negative for a correction (reversal)
            amount      DECIMAL(12,2) NOT NULL,               -- TSh
            price       DECIMAL(8,2)  NOT NULL,               -- TSh per SMS at the time
            reference   VARCHAR(100)  NOT NULL DEFAULT '',
            note        VARCHAR(300)  NOT NULL DEFAULT '',
            bought_on   DATE          NOT NULL,
            reverses_id INT UNSIGNED  NULL,
            created_at  DATETIME      NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
}

if (!function_exists('vk_sms_purchases')) {
    /** This group's purchases, newest first, as sms_sync copied them. [] before the first copy. */
    function vk_sms_purchases(PDO $pdo, int $limit = 50): array
    {
        try {
            return $pdo->query('SELECT * FROM sms_purchases ORDER BY bought_on DESC, id DESC LIMIT ' . max(1, min(500, $limit)))
                       ->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('vk_sms_monthly_sent')) {
    /** SMS parts sent in each of the last $months months, oldest first: ['2026-01' => 120, …]. */
    function vk_sms_monthly_sent(PDO $pdo, int $months = 12, ?string $today = null): array
    {
        $end = new DateTimeImmutable(($today ?? date('Y-m-d')) . ' first day of this month');
        $out = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $out[$end->modify("-$i months")->format('Y-m')] = 0;
        }
        try {
            $st = $pdo->prepare("SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COALESCE(SUM(segments), 0) AS parts
                                   FROM sms_logs WHERE status = 'sent' AND created_at >= ? GROUP BY ym");
            $st->execute([array_key_first($out) . '-01 00:00:00']);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                if (isset($out[$r['ym']])) {
                    $out[$r['ym']] = (int) $r['parts'];
                }
            }
        } catch (Throwable $e) {
            // no sms_logs yet: every month 0
        }
        return $out;
    }
}

// ── NextSMS API v2 ─────────────────────────────────────────────────────────────

if (!function_exists('vk_nextsms_request')) {
    /**
     * One call to NextSMS. Returns [http code, decoded JSON (big message ids kept as
     * strings) or null, error text or null]. Never throws.
     */
    function vk_nextsms_request(string $token, string $method, string $path, ?array $body = null, int $timeout = 30): array
    {
        if (!function_exists('curl_init')) {
            return [0, null, 'cURL is not available on this server.'];
        }
        // VIKUNDI_NEXTSMS_BASE points the tests at a stand-in server: nothing real is sent.
        $ch = curl_init((getenv('VIKUNDI_NEXTSMS_BASE') ?: VK_NEXTSMS_BASE) . $path);
        $headers = ['Accept: application/json', 'Authorization: Bearer ' . $token];
        $opts = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 10,
                 CURLOPT_SSL_VERIFYPEER => true, CURLOPT_CUSTOMREQUEST => $method];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE);
        }
        $opts[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($ch, $opts);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($resp === false) {
            return [0, null, 'Network error: ' . ($err ?: 'no response')];
        }
        $json = json_decode((string) $resp, true, 512, JSON_BIGINT_AS_STRING);
        if ($code < 200 || $code >= 300) {
            $msg = is_array($json) ? (string) ($json['message'] ?? '') : '';
            return [$code, is_array($json) ? $json : null, 'NextSMS HTTP ' . $code . ($msg !== '' ? ': ' . $msg : '')];
        }
        return [$code, is_array($json) ? $json : null, is_array($json) ? null : 'NextSMS sent an unreadable answer.'];
    }
}

if (!function_exists('vk_nextsms_results')) {
    /**
     * The per-number results of a send: phone (255…) => ['ok', 'message_id', 'status', 'price', 'error'].
     * A number is accepted unless its status group is REJECTED or a FAILED_… state.
     */
    function vk_nextsms_results(?array $json): array
    {
        $out = [];
        foreach ((array) ($json['messages'] ?? []) as $m) {
            $to = preg_replace('/\D/', '', (string) ($m['to'] ?? ''));
            $group = strtoupper((string) ($m['status']['groupName'] ?? ''));
            $name = (string) ($m['status']['name'] ?? '');
            $bad = $group === '' || $group === 'REJECTED' || str_starts_with($group, 'FAILED') || str_starts_with(strtoupper($name), 'FAILED');
            $out[$to] = [
                'ok'         => !$bad,
                'message_id' => isset($m['messageId']) ? (string) $m['messageId'] : null,
                'status'     => $name !== '' ? $name : $group,
                'price'      => isset($m['price']) ? (float) $m['price'] : null,
                'error'      => $bad ? trim($group . ' ' . $name . ' ' . (string) ($m['status']['description'] ?? '')) : null,
            ];
        }
        return $out;
    }
}

if (!function_exists('vk_nextsms_send')) {
    /**
     * Send one text to up to 100 numbers (255…). $test = true uses NextSMS's test
     * endpoint: nothing is sent or charged. Returns [results by number, error or null].
     */
    function vk_nextsms_send(string $token, string $from, array $to, string $text, string $reference, bool $test = false): array
    {
        // Numbers go as text ("255712345678"), as NextSMS asks for SMS.
        $body = ['from' => $from, 'to' => array_values(array_map('strval', $to)), 'text' => $text];
        if ($reference !== '') {
            $body['reference'] = $reference;
        }
        [$code, $json, $err] = vk_nextsms_request($token, 'POST', '/api/sms/v2/' . ($test ? 'test/' : '') . 'text/single', $body);
        return [$err === null ? vk_nextsms_results($json) : [], $err];
    }
}

if (!function_exists('vk_nextsms_balance')) {
    /** [balance in TSh or null, the display text, error or null]. */
    function vk_nextsms_balance(string $token): array
    {
        [$code, $json, $err] = vk_nextsms_request($token, 'GET', '/api/v2/balance', null, 20);
        if ($err !== null) {
            return [null, '', $err];
        }
        return [isset($json['sms_balance']) ? (float) $json['sms_balance'] : null, (string) ($json['display'] ?? ''), null];
    }
}

if (!function_exists('vk_nextsms_reports')) {
    /** New delivery reports (NextSMS returns each one once). [results, error or null]. */
    function vk_nextsms_reports(string $token, int $size = 200): array
    {
        [$code, $json, $err] = vk_nextsms_request($token, 'GET', '/api/v2/reports?size=' . max(1, min(200, $size)), null, 30);
        return [$err === null ? (array) ($json['results'] ?? []) : [], $err];
    }
}
