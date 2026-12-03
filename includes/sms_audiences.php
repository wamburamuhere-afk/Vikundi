<?php
/**
 * includes/sms_audiences.php — who an SMS from the SMS Center goes to.
 *
 * Leaders used to pick members one by one. Now they choose an audience:
 *
 *   pick     the members or numbers chosen by hand (as before)
 *   all      every active member
 *   owing    active members behind on contributions today (the same figure as their
 *            statement: includes/contribution_standing.php)
 *   leaders  the Chairperson, Secretary and Treasurer (includes/roles.php)
 *
 * An active member has an active member record and an active login, and isn't marked
 * deceased. Each member's main phone is used (the second phone when there is no main
 * one). Two members on one phone get one SMS.
 */

require_once __DIR__ . '/sms_helper.php';   // sms_normalize_phone()
require_once __DIR__ . '/roles.php';        // vk_role_is_leadership()

if (!function_exists('vk_aud_names')) {
    /** The audiences and their labels: key => [English, Swahili]. */
    function vk_aud_names(): array
    {
        return [
            'pick'    => ['Members I choose', 'Wanachama ninaowachagua'],
            'all'     => ['All active members', 'Wanachama wote hai'],
            'owing'   => ['Members who owe contributions', 'Wanachama wanaodaiwa michango'],
            'leaders' => ['Leaders', 'Viongozi'],
        ];
    }
}

if (!function_exists('vk_aud_unique_phones')) {
    /**
     * Members => one row per phone (normalised to 255…), in the order given; rows
     * without a usable phone are dropped. Each row keeps its name.
     *
     * @param array $rows each ['name' => …, 'phone' => …]
     * @return array<int,array{name:string,phone:string}>
     */
    function vk_aud_unique_phones(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $n = sms_normalize_phone((string) ($r['phone'] ?? ''));
            if ($n === '' || strlen($n) < 12 || isset($out[$n])) {
                continue;
            }
            $out[$n] = ['name' => trim((string) ($r['name'] ?? '')), 'phone' => $n];
        }
        return array_values($out);
    }
}

if (!function_exists('vk_aud_members')) {
    /**
     * The members an audience reaches: one row per phone, each ['name', 'phone'].
     * 'pick' (and anything unknown) returns [] — those numbers come from the form.
     */
    function vk_aud_members(PDO $pdo, string $audience, ?DateTimeInterface $today = null): array
    {
        if (!in_array($audience, ['all', 'owing', 'leaders'], true)) {
            return [];
        }
        $rows = $pdo->query("
            SELECT c.customer_id, TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))) AS name,
                   COALESCE(NULLIF(c.phone, ''), NULLIF(c.mobile, '')) AS phone, u.role_id, u.user_role
              FROM customers c
              JOIN users u ON u.user_id = c.user_id
             WHERE c.status = 'active' AND u.status = 'active' AND COALESCE(c.is_deceased, 0) = 0
               AND COALESCE(NULLIF(c.phone, ''), NULLIF(c.mobile, '')) IS NOT NULL
             ORDER BY c.first_name, c.last_name
        ")->fetchAll(PDO::FETCH_ASSOC);

        if ($audience === 'leaders') {
            $rows = array_filter($rows, static fn($r) => vk_role_is_leadership($r['role_id'] === null ? null : (int) $r['role_id'], (string) $r['user_role']));
        } elseif ($audience === 'owing') {
            require_once __DIR__ . '/contribution_standing.php';
            $asOf = new DateTime(($today ?? new DateTimeImmutable('today'))->format('Y-m-d'));
            $schedules = cs_group_schedules($pdo, $asOf);
            $rows = array_filter($rows, static function ($r) use ($schedules, $asOf) {
                $s = $schedules[(int) $r['customer_id']] ?? null;
                return $s !== null && cs_arrears_from_grid(cs_calendar_grid($s['schedule'], $asOf))['amount'] >= 1;
            });
        }
        return vk_aud_unique_phones(array_values($rows));
    }
}

if (!function_exists('vk_aud_has_placeholder')) {
    /**
     * Does the message carry a {{…}} placeholder? One text goes to every number, so a
     * name can't be filled in per member: the message is refused rather than sent with
     * "{{member_name}}" in it.
     */
    function vk_aud_has_placeholder(string $message): bool
    {
        return (bool) preg_match('/\{\{\s*[a-z_]+\s*\}\}/i', $message);
    }
}
