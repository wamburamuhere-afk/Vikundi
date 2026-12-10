<?php
/**
 * includes/expense_categories.php — categories for Other Expenses, and expenses
 * charged to members ("Makato").
 *
 * Why (UKUU, 2026-12): an AGM or a uniform is paid by the group but comes out of
 * each member's own account. Leaders pick a category (AGM, Uniform → T-Shirt /
 * Shirt, or their own), and for a category marked "charged to members" they pick
 * many members at once with one amount each. One expense record covers them all
 * and goes Pending → Reviewed → Approved once; when it is approved (or paid),
 * each member's balance goes down by their amount: the Financial Ledger's
 * "Makato" column.
 *
 * Tables (created by database/add_general_expense_categories.php):
 *   general_expense_categories  id, name, parent_id (NULL = top level), charge_member,
 *                               status active|inactive, sort_order
 *   general_expense_members     one row per member charged: expense_id, member_id, amount
 *   general_expenses            + category_id, subcategory_id
 *
 * Pure helpers (no DB) are unit tested; the DB helpers are thin.
 */

if (!function_exists('vk_gec_max_members')) {
    /** The most members one expense may charge (a whole large group fits). */
    function vk_gec_max_members(): int
    {
        return 2000;
    }
}

if (!function_exists('vk_gec_counted_statuses')) {
    /** An expense cuts members' balances only once it is approved (or paid out). */
    function vk_gec_counted_statuses(): array
    {
        return ['approved', 'paid'];
    }
}

if (!function_exists('vk_gec_member_ids')) {
    /**
     * The member ids sent (member_ids[] or "1,2,3"), cleaned: positive whole
     * numbers, each once, in order. Null when there are none or too many.
     */
    function vk_gec_member_ids($raw, ?int $max = null): ?array
    {
        $max ??= vk_gec_max_members();
        $list = is_array($raw) ? $raw : explode(',', (string) $raw);
        $ids = [];
        foreach ($list as $v) {
            $v = trim((string) $v);
            if (preg_match('/^[1-9]\d{0,9}$/', $v)) {
                $ids[(int) $v] = true;
            }
        }
        $ids = array_keys($ids);
        return ($ids && count($ids) <= $max) ? $ids : null;
    }
}

if (!function_exists('vk_gec_amount')) {
    /** "20,000" → 20000.0; null when not a positive amount. */
    function vk_gec_amount($raw): ?float
    {
        $s = str_replace([',', ' '], '', trim((string) $raw));
        if (!is_numeric($s) || (float) $s <= 0 || (float) $s > 1e12) {
            return null;
        }
        return round((float) $s, 2);
    }
}

if (!function_exists('vk_gec_pick')) {
    /**
     * Which category / sub-category a new expense is filed under, checked against
     * the active categories.
     *
     * @param array $cats  rows: id, parent_id, charge_member, status
     * @return array{0: ?array, 1: ?string} [['category_id','subcategory_id','charge_member'], null] or [null, reason]
     *         reason: 'category' (unknown/inactive), 'subcategory' (not under that category), 'subcategory_required'
     */
    function vk_gec_pick(array $cats, $categoryId, $subcategoryId): array
    {
        $cid = (int) $categoryId;
        $sid = (int) $subcategoryId;
        if ($cid <= 0) {
            return [['category_id' => null, 'subcategory_id' => null, 'charge_member' => false], null];
        }
        $byId = [];
        foreach ($cats as $c) {
            $byId[(int) $c['id']] = $c;
        }
        $cat = $byId[$cid] ?? null;
        if (!$cat || !empty($cat['parent_id']) || ($cat['status'] ?? 'active') !== 'active') {
            return [null, 'category'];
        }
        $children = array_filter($cats, static fn($c) => (int) ($c['parent_id'] ?? 0) === $cid && ($c['status'] ?? 'active') === 'active');
        if ($sid > 0) {
            $sub = $byId[$sid] ?? null;
            if (!$sub || (int) ($sub['parent_id'] ?? 0) !== $cid || ($sub['status'] ?? 'active') !== 'active') {
                return [null, 'subcategory'];
            }
        } elseif ($children) {
            return [null, 'subcategory_required'];
        }
        return [['category_id' => $cid, 'subcategory_id' => $sid > 0 ? $sid : null, 'charge_member' => (bool) (int) $cat['charge_member']], null];
    }
}

if (!function_exists('vk_gec_message')) {
    /** The message for a reason code (vk_gec_pick and the endpoints). */
    function vk_gec_message(string $reason, bool $is_sw = true): string
    {
        $m = [
            'category'             => ['Aina ya matumizi haijapatikana au imezimwa.', 'That category was not found or is switched off.'],
            'subcategory'          => ['Kipengele hicho si cha aina hii.', 'That sub-category does not belong to this category.'],
            'subcategory_required' => ['Chagua kipengele (mf. T-Shirt au Shirt).', 'Pick a sub-category (e.g. T-Shirt or Shirt).'],
            'members'              => ['Chagua angalau mwanachama mmoja (hadi ' . vk_gec_max_members() . ').', 'Pick at least one member (up to ' . vk_gec_max_members() . ').'],
            'amount'               => ['Kiasi lazima kiwe zaidi ya sifuri.', 'The amount must be more than zero.'],
            'name'                 => ['Jina linahitajika (herufi 2–80).', 'A name is required (2–80 characters).'],
            'duplicate'            => ['Jina hilo tayari lipo.', 'That name already exists.'],
        ];
        $pair = $m[$reason] ?? $m['category'];
        return $is_sw ? $pair[0] : $pair[1];
    }
}

if (!function_exists('vk_gec_label')) {
    /** "Uniform › T-Shirt" (or just the category, or '' for none). */
    function vk_gec_label(?string $category, ?string $sub): string
    {
        $category = trim((string) $category);
        $sub = trim((string) $sub);
        if ($category === '') {
            return '';
        }
        return $sub !== '' ? "$category › $sub" : $category;
    }
}

if (!function_exists('vk_gec_seed')) {
    /** What a group starts with: AGM, and Uniform with T-Shirt and Shirt. Both charged to members. */
    function vk_gec_seed(): array
    {
        return [
            ['name' => 'AGM', 'charge_member' => 1, 'children' => []],
            ['name' => 'Uniform', 'charge_member' => 1, 'children' => ['T-Shirt', 'Shirt']],
        ];
    }
}

// ── database ────────────────────────────────────────────────────────────────

if (!function_exists('vk_gec_ensure_tables')) {
    /**
     * Create the tables and columns if missing; seed AGM and Uniform the first
     * time only (when the categories table is created), so a category a leader
     * renamed or switched off is never put back. Returns what it did.
     */
    function vk_gec_ensure_tables(PDO $pdo): array
    {
        $done = [];
        $exists = static function (string $table) use ($pdo): bool {
            $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
            $st->execute([$table]);
            return (int) $st->fetchColumn() > 0;
        };
        $hasCol = static function (string $table, string $col) use ($pdo): bool {
            $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
            $st->execute([$table, $col]);
            return (int) $st->fetchColumn() > 0;
        };

        if (!$exists('general_expense_categories')) {
            $pdo->exec("CREATE TABLE general_expense_categories (
                id            INT AUTO_INCREMENT PRIMARY KEY,
                name          VARCHAR(80)  NOT NULL,
                parent_id     INT          NULL,
                charge_member TINYINT(1)   NOT NULL DEFAULT 0,
                status        ENUM('active','inactive') NOT NULL DEFAULT 'active',
                sort_order    INT          NOT NULL DEFAULT 0,
                created_by    INT          NULL,
                created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_parent (parent_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $done[] = 'created general_expense_categories';
            $ins = $pdo->prepare('INSERT INTO general_expense_categories (name, parent_id, charge_member, sort_order) VALUES (?, ?, ?, ?)');
            foreach (vk_gec_seed() as $i => $c) {
                $ins->execute([$c['name'], null, $c['charge_member'], $i + 1]);
                $pid = (int) $pdo->lastInsertId();
                foreach ($c['children'] as $j => $child) {
                    $ins->execute([$child, $pid, $c['charge_member'], $j + 1]);
                }
            }
            $done[] = 'seeded AGM, Uniform (T-Shirt, Shirt)';
        }

        if (!$exists('general_expense_members')) {
            $pdo->exec("CREATE TABLE general_expense_members (
                id          INT AUTO_INCREMENT PRIMARY KEY,
                expense_id  INT           NOT NULL,
                member_id   INT           NOT NULL,
                amount      DECIMAL(15,2) NOT NULL,
                created_at  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_expense_member (expense_id, member_id),
                KEY idx_member (member_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $done[] = 'created general_expense_members';
        }

        if ($exists('general_expenses')) {
            foreach (['category_id', 'subcategory_id'] as $col) {
                if (!$hasCol('general_expenses', $col)) {
                    $pdo->exec("ALTER TABLE general_expenses ADD COLUMN $col INT NULL");
                    $done[] = "added general_expenses.$col";
                }
            }
        }
        return $done;
    }
}

if (!function_exists('vk_gec_all')) {
    /** Every category (active and inactive), parents first, in their order. */
    function vk_gec_all(PDO $pdo): array
    {
        try {
            return $pdo->query('SELECT id, name, parent_id, charge_member, status, sort_order
                                  FROM general_expense_categories
                              ORDER BY COALESCE(parent_id, id), parent_id IS NOT NULL, sort_order, name')->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return []; // not migrated yet
        }
    }
}

if (!function_exists('vk_gec_tree')) {
    /** Categories as a tree for the forms: [ {id, name, charge_member, status, children: [...] } ]. */
    function vk_gec_tree(array $cats, bool $activeOnly = true): array
    {
        $tree = [];
        foreach ($cats as $c) {
            if (empty($c['parent_id']) && (!$activeOnly || $c['status'] === 'active')) {
                $tree[(int) $c['id']] = ['id' => (int) $c['id'], 'name' => $c['name'], 'charge_member' => (int) $c['charge_member'],
                                         'status' => $c['status'], 'children' => []];
            }
        }
        foreach ($cats as $c) {
            $pid = (int) ($c['parent_id'] ?? 0);
            if ($pid && isset($tree[$pid]) && (!$activeOnly || $c['status'] === 'active')) {
                $tree[$pid]['children'][] = ['id' => (int) $c['id'], 'name' => $c['name'], 'status' => $c['status']];
            }
        }
        return array_values($tree);
    }
}

if (!function_exists('vk_member_deductions')) {
    /**
     * Each member's Makato: what approved/paid "charged to members" expenses took
     * from their account, optionally within a date range (by expense date).
     *
     * @return array<int,float> member_id => amount
     */
    function vk_member_deductions(PDO $pdo, ?string $from = null, ?string $to = null): array
    {
        $statuses = "'" . implode("','", vk_gec_counted_statuses()) . "'";
        $sql = "SELECT gm.member_id, SUM(gm.amount)
                  FROM general_expense_members gm
                  JOIN general_expenses ge ON ge.id = gm.expense_id
                 WHERE ge.status IN ($statuses)";
        $params = [];
        if ($from !== null && $to !== null) {
            $sql .= ' AND ge.expense_date BETWEEN ? AND ?';
            $params = [$from, $to];
        }
        $sql .= ' GROUP BY gm.member_id';
        try {
            $st = $pdo->prepare($sql);
            $st->execute($params);
            return array_map('floatval', $st->fetchAll(PDO::FETCH_KEY_PAIR));
        } catch (Throwable $e) {
            return []; // not migrated yet
        }
    }
}

if (!function_exists('vk_member_deduction_lines')) {
    /** One member's Makato, line by line (approved/paid only), newest first, for their statement. */
    function vk_member_deduction_lines(PDO $pdo, int $memberId): array
    {
        $statuses = "'" . implode("','", vk_gec_counted_statuses()) . "'";
        try {
            $st = $pdo->prepare("SELECT ge.id, ge.expense_date, ge.description, gm.amount, c.name AS category, s.name AS subcategory
                                   FROM general_expense_members gm
                                   JOIN general_expenses ge ON ge.id = gm.expense_id
                              LEFT JOIN general_expense_categories c ON c.id = ge.category_id
                              LEFT JOIN general_expense_categories s ON s.id = ge.subcategory_id
                                  WHERE gm.member_id = ? AND ge.status IN ($statuses)
                               ORDER BY ge.expense_date DESC, ge.id DESC");
            $st->execute([$memberId]);
            return $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('vk_gec_clean_name')) {
    /** A category name, trimmed and single-spaced; null when not 2–80 characters. */
    function vk_gec_clean_name($raw): ?string
    {
        $n = trim(preg_replace('/\s+/u', ' ', (string) $raw));
        $len = mb_strlen($n);
        return ($len >= 2 && $len <= 80) ? $n : null;
    }
}

if (!function_exists('vk_gec_name_taken')) {
    /** Is the name already used at that level (same parent), case-insensitive, other than $exceptId? */
    function vk_gec_name_taken(array $cats, string $name, ?int $parentId, int $exceptId = 0): bool
    {
        foreach ($cats as $c) {
            if ((int) $c['id'] !== $exceptId
                && (int) ($c['parent_id'] ?? 0) === (int) ($parentId ?? 0)
                && mb_strtolower($c['name']) === mb_strtolower($name)) {
                return true;
            }
        }
        return false;
    }
}
