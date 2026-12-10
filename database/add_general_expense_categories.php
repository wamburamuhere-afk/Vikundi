<?php
/**
 * database/add_general_expense_categories.php
 * -------------------------------------------
 * Other Expenses categories (AGM, Uniform → T-Shirt / Shirt, plus leaders' own) and
 * expenses charged to many members at once ("Makato"): general_expense_categories,
 * general_expense_members, general_expenses.category_id / subcategory_id.
 * See includes/expense_categories.php.
 *
 * Idempotent; registered in database/migrate.php. Seeds AGM and Uniform only when the
 * categories table is first created.
 */

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/expense_categories.php';

$done = vk_gec_ensure_tables($pdo);
echo 'Expense categories: ' . ($done ? implode('; ', $done) : 'already in place') . ".\n";
