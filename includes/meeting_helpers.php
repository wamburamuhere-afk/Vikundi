<?php
// includes/meeting_helpers.php
//
// Pure helpers for the Meetings module — no DB, so they can be unit tested.

require_once __DIR__ . '/upload_guard.php'; // vk_ini_bytes() + upload overflow guard

if (!function_exists('vk_meeting_types')) {
    function vk_meeting_types(): array { return ['regular', 'special', 'agm']; }
}
if (!function_exists('vk_meeting_statuses')) {
    function vk_meeting_statuses(): array { return ['scheduled', 'held', 'cancelled']; }
}

if (!function_exists('vk_normalize_meeting_type')) {
    /** Return a valid meeting type, defaulting to 'regular'. */
    function vk_normalize_meeting_type($t): string {
        $t = strtolower(trim((string) $t));
        return in_array($t, vk_meeting_types(), true) ? $t : 'regular';
    }
}
if (!function_exists('vk_normalize_meeting_status')) {
    /** Return a valid meeting status, defaulting to 'scheduled'. */
    function vk_normalize_meeting_status($s): string {
        $s = strtolower(trim((string) $s));
        return in_array($s, vk_meeting_statuses(), true) ? $s : 'scheduled';
    }
}

if (!function_exists('vk_meeting_input_errors')) {
    /**
     * Validate a meeting submission. Returns a list of error messages (empty when
     * valid). Title and a valid date are required; type/status are normalised by
     * the caller, so only obviously-bad values are flagged here.
     *
     * @param array $post request data (title, meeting_date, ...)
     */
    function vk_meeting_input_errors(array $post, bool $sw = false): array {
        $errors = [];
        $title = trim((string) ($post['title'] ?? ''));
        $date  = trim((string) ($post['meeting_date'] ?? ''));

        if ($title === '') {
            $errors[] = $sw ? 'Kichwa cha mkutano kinahitajika.' : 'Meeting title is required.';
        }
        if ($date === '') {
            $errors[] = $sw ? 'Tarehe ya mkutano inahitajika.' : 'Meeting date is required.';
        } elseif (!vk_is_valid_date($date)) {
            $errors[] = $sw ? 'Tarehe ya mkutano si sahihi.' : 'Meeting date is not a valid date.';
        }
        return $errors;
    }
}

if (!function_exists('vk_is_valid_date')) {
    /** True when $d is a real calendar date in Y-m-d form. */
    function vk_is_valid_date(string $d): bool {
        $dt = \DateTime::createFromFormat('Y-m-d', $d);
        return $dt !== false && $dt->format('Y-m-d') === $d;
    }
}

if (!function_exists('vk_meeting_reminder_message')) {
    /** Build the SMS reminder text for a meeting (pure). */
    function vk_meeting_reminder_message(array $m, bool $sw = false): string {
        $date = date('d M Y', strtotime($m['meeting_date'] ?? 'now'));
        $time = !empty($m['meeting_time']) ? date('h:i A', strtotime($m['meeting_time'])) : '';
        $loc  = trim((string) ($m['location'] ?? ''));
        $title = trim((string) ($m['title'] ?? ''));
        if ($sw) {
            $s = "Mkutano: {$title}, tarehe {$date}";
            if ($time) $s .= " saa {$time}";
            if ($loc)  $s .= ", mahali {$loc}";
            return $s . '. Karibu.';
        }
        $s = "Meeting: {$title} on {$date}";
        if ($time) $s .= " at {$time}";
        if ($loc)  $s .= ", venue {$loc}";
        return $s . '. Please attend.';
    }
}

if (!function_exists('vk_meeting_fine_reason')) {
    /** Build the fine reason for missing a meeting (pure). */
    function vk_meeting_fine_reason(array $m, bool $sw = false): string {
        $date  = date('d M Y', strtotime($m['meeting_date'] ?? 'now'));
        $title = trim((string) ($m['title'] ?? ''));
        return $sw
            ? "Faini ya kutohudhuria mkutano: {$title} ({$date})"
            : "Meeting absence fine: {$title} ({$date})";
    }
}

if (!function_exists('vk_attendance_summary')) {
    /**
     * Summarise attendance rows into present/absent/total counts.
     * Anything not explicitly 'present' counts as absent.
     *
     * @param array $rows each row has a 'status' key
     */
    function vk_attendance_summary(array $rows): array {
        $present = 0;
        foreach ($rows as $r) {
            if (strtolower((string) ($r['status'] ?? '')) === 'present') {
                $present++;
            }
        }
        $total = count($rows);
        return ['present' => $present, 'absent' => $total - $present, 'total' => $total];
    }
}

if (!function_exists('vk_meeting_roster_where')) {
    /**
     * Who is on a meeting's attendance list: every member record not deleted and not
     * deceased. One definition for the meeting page, its printout and the save action,
     * so the list a leader ticks is exactly the list that is saved.
     */
    function vk_meeting_roster_where(string $alias = 'c'): string {
        return "({$alias}.status IS NULL OR {$alias}.status <> 'deleted') AND COALESCE({$alias}.is_deceased, 0) = 0";
    }
}

if (!function_exists('vk_attendance_plan')) {
    /**
     * Each roster member's status from the ticked ids. Ids not on the roster are
     * ignored, so a stale or forged id never creates a row.
     *
     * @param int[] $roster  member ids on the list (from the database)
     * @param mixed $ticked  present[] as posted
     * @return array<int,string> member id => 'present'|'absent'
     */
    function vk_attendance_plan(array $roster, $ticked): array {
        $present = [];
        foreach ((array) $ticked as $v) {
            if (ctype_digit((string) $v)) {
                $present[(int) $v] = true;
            }
        }
        $plan = [];
        foreach ($roster as $mid) {
            $mid = (int) $mid;
            $plan[$mid] = isset($present[$mid]) ? 'present' : 'absent';
        }
        return $plan;
    }
}
