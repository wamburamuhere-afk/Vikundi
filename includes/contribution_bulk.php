<?php
/**
 * includes/contribution_bulk.php — review or approve many contributions at once
 * (api/bulk_contribution_workflow.php, the Pending Approvals table).
 *
 * Why: after a full M-Koba statement upload a group has thousands of pending
 * payments, and the leaders reviewed and approved them one by one (UKUU, 2026-12).
 * The two steps stay (pending → reviewed → approved, core/workflow.php); only the
 * clicking is batched. Each payment still gets its own reviewer/approver, time and
 * signature record.
 *
 * Nothing here touches the database: these decide, the endpoint applies.
 */

if (!function_exists('cb_max_batch')) {
    /** The most payments one request handles; the page sends bigger selections in chunks. */
    function cb_max_batch(): int
    {
        return 200;
    }
}

if (!function_exists('cb_actions')) {
    /**
     * The batch actions: action => [status it needs, status it sets, column prefix].
     * The same steps as api/review_contribution.php and api/approve_contribution.php.
     */
    function cb_actions(): array
    {
        return [
            'review'  => ['from' => 'pending',  'to' => 'reviewed', 'by' => 'reviewed'],
            'approve' => ['from' => 'reviewed', 'to' => 'approved', 'by' => 'approved'],
        ];
    }
}

if (!function_exists('cb_parse_ids')) {
    /**
     * The contribution ids sent, cleaned: positive whole numbers, each once, in order.
     * Null when there are none or more than one request may carry.
     *
     * @param mixed $raw ids[] from the form, or a comma-separated string
     */
    function cb_parse_ids($raw, ?int $max = null): ?array
    {
        $max ??= cb_max_batch();
        $list = is_array($raw) ? $raw : explode(',', (string) $raw);
        $ids = [];
        foreach ($list as $v) {
            $v = trim((string) $v);
            if (!preg_match('/^[1-9]\d{0,9}$/', $v)) {
                continue;
            }
            $ids[(int) $v] = true;
        }
        $ids = array_keys($ids);
        return ($ids && count($ids) <= $max) ? $ids : null;
    }
}

if (!function_exists('cb_partition')) {
    /**
     * Which of the locked rows the action may move, and why the others are left.
     *
     * @param array  $rows each ['contribution_id', 'status', 'amount'] (as locked)
     * @param int[]  $ids  the ids asked for (some may not exist)
     * @return array{move: int[], amount: float, skipped: array<string,int>}
     */
    function cb_partition(string $action, array $rows, array $ids): array
    {
        $from = cb_actions()[$action]['from'] ?? null;
        $move = [];
        $amount = 0.0;
        $skipped = [];
        $seen = [];
        foreach ($rows as $r) {
            $id = (int) $r['contribution_id'];
            $seen[$id] = true;
            $status = (string) ($r['status'] ?? '');
            if ($from !== null && $status === $from) {
                $move[] = $id;
                $amount += (float) $r['amount'];
            } else {
                $skipped[$status === '' ? 'unknown' : $status] = ($skipped[$status === '' ? 'unknown' : $status] ?? 0) + 1;
            }
        }
        $missing = count(array_diff($ids, array_keys($seen)));
        if ($missing) {
            $skipped['not found'] = $missing;
        }
        return ['move' => $move, 'amount' => $amount, 'skipped' => $skipped];
    }
}
