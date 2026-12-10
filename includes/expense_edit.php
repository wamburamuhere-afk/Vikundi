<?php
/**
 * includes/expense_edit.php — editing an expense before anyone has checked it.
 *
 * Why: a leader who typed a wrong amount, date or description could only delete
 * the expense and record it again (UKUU, 2026-12). Now a general expense or a
 * condolence (rambirambi) can be edited while it is still Pending. Once it is
 * Reviewed the checker has seen it, so it is no longer edited (delete or reject
 * it instead). Used by api/update_general_expense.php and
 * api/update_death_expense.php. Nothing here touches the database.
 */

require_once __DIR__ . '/condolence_date.php';

if (!function_exists('vk_expense_editable')) {
    /** Only a Pending expense may be edited. */
    function vk_expense_editable(?string $status): bool
    {
        return ($status ?? 'pending') === 'pending';
    }
}

if (!function_exists('vk_expense_edit_check')) {
    /**
     * The posted fields, checked.
     *
     * @param string      $kind  'general' or 'death'
     * @param array       $post  expense_date, amount, description
     * @param string|null $today Y-m-d, for tests
     * @return array{0: ?array, 1: ?string} [['expense_date','amount','description'], null] or [null, message]
     */
    function vk_expense_edit_check(string $kind, array $post, bool $is_sw = true, ?string $today = null): array
    {
        $today ??= vk_condolence_today();
        $rawDate = trim((string) ($post['expense_date'] ?? ''));
        if ($kind === 'death') {
            [$date, $why] = vk_condolence_date_check($rawDate, $today);
            if ($why !== null || $rawDate === '') {
                return [null, $rawDate === '' ? ($is_sw ? 'Tarehe inahitajika.' : 'The date is required.') : vk_condolence_date_message($why, $is_sw)];
            }
        } else {
            $d = DateTime::createFromFormat('!Y-m-d', $rawDate);
            if (!$d || $d->format('Y-m-d') !== $rawDate) {
                return [null, $is_sw ? 'Tarehe si sahihi.' : 'The date is not valid.'];
            }
            if ($rawDate > $today) {
                return [null, $is_sw ? 'Tarehe haiwezi kuwa ya siku zijazo.' : 'The date cannot be in the future.'];
            }
            $date = $rawDate;
        }

        $rawAmount = str_replace(',', '', trim((string) ($post['amount'] ?? '')));
        if (!is_numeric($rawAmount) || (float) $rawAmount <= 0 || (float) $rawAmount > 1e12) {
            return [null, $is_sw ? 'Kiasi lazima kiwe zaidi ya sifuri.' : 'The amount must be more than zero.'];
        }

        $description = trim((string) ($post['description'] ?? ''));
        if ($kind === 'general' && $description === '') {
            return [null, $is_sw ? 'Maelezo yanahitajika.' : 'A description is required.'];
        }
        if (mb_strlen($description) > 2000) {
            return [null, $is_sw ? 'Maelezo ni marefu mno (herufi 2000 tu).' : 'The description is too long (2000 characters at most).'];
        }

        return [['expense_date' => $date, 'amount' => round((float) $rawAmount, 2), 'description' => $description], null];
    }
}
