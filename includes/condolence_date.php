<?php
/**
 * includes/condolence_date.php — the date a condolence (rambirambi) payment was made.
 *
 * Why: the Rambirambi forms locked the date to today, so payments made earlier
 * could not be recorded on their real date (UKUU, 2026-12). The leader now picks
 * the date: from the group's start (1 Jan 2025) up to today, never in the future.
 *
 * Used by the two web forms (min/max of the date box), actions/process_death_expense.php
 * and api/v1/condolences_create.php. Nothing here touches the database.
 */

if (!function_exists('vk_condolence_min_date')) {
    /** The earliest date a condolence can be recorded on. */
    function vk_condolence_min_date(): string
    {
        return '2025-01-01';
    }
}

if (!function_exists('vk_condolence_today')) {
    /** Today in Tanzania, whatever the server's own time zone is (it may run on UTC). */
    function vk_condolence_today(): string
    {
        return (new DateTime('now', new DateTimeZone('Africa/Dar_es_Salaam')))->format('Y-m-d');
    }
}

if (!function_exists('vk_condolence_date_check')) {
    /**
     * The date sent, checked: a real YYYY-MM-DD between vk_condolence_min_date()
     * and today. An empty value means today.
     *
     * @param mixed       $raw   the posted value
     * @param string|null $today Y-m-d, for tests; default vk_condolence_today()
     * @return array{0: ?string, 1: ?string} [date, null] or [null, reason code]:
     *         'invalid', 'too_early' or 'future'
     */
    function vk_condolence_date_check($raw, ?string $today = null): array
    {
        $today ??= vk_condolence_today();
        $date = trim((string) ($raw ?? ''));
        if ($date === '') {
            return [$today, null];
        }
        $d = DateTime::createFromFormat('!Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date) {
            return [null, 'invalid'];
        }
        if ($date < vk_condolence_min_date()) {
            return [null, 'too_early'];
        }
        if ($date > $today) {
            return [null, 'future'];
        }
        return [$date, null];
    }
}

if (!function_exists('vk_condolence_date_message')) {
    /** The message for a reason code from vk_condolence_date_check(). */
    function vk_condolence_date_message(string $reason, bool $is_sw = true): string
    {
        $from = date('d/m/Y', strtotime(vk_condolence_min_date()));
        $msgs = [
            'invalid'   => $is_sw ? 'Tarehe si sahihi. Tafadhali chagua tarehe kwenye kalenda.'
                                  : 'The date is not valid. Please pick a date from the calendar.',
            'too_early' => $is_sw ? "Tarehe haiwezi kuwa kabla ya $from."
                                  : "The date cannot be before $from.",
            'future'    => $is_sw ? 'Tarehe haiwezi kuwa ya siku zijazo.'
                                  : 'The date cannot be in the future.',
        ];
        return $msgs[$reason] ?? $msgs['invalid'];
    }
}
