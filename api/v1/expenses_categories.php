<?php
/**
 * GET /api/v1/expenses/categories — the group's expense categories, for the
 * "record an expense" form.
 *
 * Mirrors the category picker on app/constant/accounts/general_expenses.php
 * (includes/expense_categories.php). Active categories only, as a tree:
 *
 *   [{ id, name, charge_member, children: [{id, name}] }]
 *
 * charge_member = true means a Makato category (AGM, Uniform…): the expense is
 * charged to the members picked, one amount each. A category with children
 * needs a sub-category. Leaders manage the categories on the web.
 *
 * `view` on `expenses`, the same gate as the expense list.
 */

require_once __DIR__ . '/../../includes/api_bootstrap.php';
require_once __DIR__ . '/../../includes/api_expenses.php';

vk_api_cors();
vk_api_require_method(['GET']);

$auth = vk_api_require_auth();
vk_api_require_permission($auth, 'view', 'expenses');

$tree = array_map(static fn(array $c): array => [
    'id'            => (int) $c['id'],
    'name'          => (string) $c['name'],
    'charge_member' => (bool) $c['charge_member'],
    'children'      => array_map(static fn(array $k): array => [
        'id'   => (int) $k['id'],
        'name' => (string) $k['name'],
    ], $c['children']),
], vk_gec_tree(vk_gec_all($pdo), true));

vk_api_ok([
    'categories'  => $tree,
    'max_members' => vk_gec_max_members(),
]);
