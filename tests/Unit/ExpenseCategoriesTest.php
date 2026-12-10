<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/expense_categories.php';
require_once __DIR__ . '/../../includes/contribution_standing.php';

/**
 * Other Expenses categories and expenses charged to many members (Makato):
 * includes/expense_categories.php, cs_standing()'s deductions, and the wiring in
 * the add endpoint, ledger and statement.
 */
final class ExpenseCategoriesTest extends TestCase
{
    private function cats(): array
    {
        return [
            ['id' => 1, 'name' => 'AGM', 'parent_id' => null, 'charge_member' => 1, 'status' => 'active'],
            ['id' => 2, 'name' => 'Uniform', 'parent_id' => null, 'charge_member' => 1, 'status' => 'active'],
            ['id' => 3, 'name' => 'T-Shirt', 'parent_id' => 2, 'charge_member' => 1, 'status' => 'active'],
            ['id' => 4, 'name' => 'Shirt', 'parent_id' => 2, 'charge_member' => 1, 'status' => 'active'],
            ['id' => 5, 'name' => 'Stationery', 'parent_id' => null, 'charge_member' => 0, 'status' => 'active'],
            ['id' => 6, 'name' => 'Old', 'parent_id' => null, 'charge_member' => 0, 'status' => 'inactive'],
        ];
    }

    public function testSeedIsAgmAndUniformWithTShirtAndShirtChargedToMembers(): void
    {
        $seed = vk_gec_seed();
        $this->assertSame(['AGM', 'Uniform'], array_column($seed, 'name'));
        $this->assertSame(['T-Shirt', 'Shirt'], $seed[1]['children']);
        $this->assertSame([1, 1], array_column($seed, 'charge_member'));
    }

    public function testMemberIdsAreCleanedDeduplicatedAndCapped(): void
    {
        $this->assertSame([3, 7, 9], vk_gec_member_ids('3, 7,7, x, -1, 0, 9'));
        $this->assertSame([4, 5], vk_gec_member_ids(['4', '5', '4']));
        $this->assertNull(vk_gec_member_ids(''));
        $this->assertNull(vk_gec_member_ids('1,2,3', 2), 'more than the cap is refused');
    }

    public function testAmountAcceptsCommasAndRejectsZeroOrJunk(): void
    {
        $this->assertSame(20000.0, vk_gec_amount('20,000'));
        $this->assertNull(vk_gec_amount('0'));
        $this->assertNull(vk_gec_amount('abc'));
        $this->assertNull(vk_gec_amount('-5'));
    }

    public function testNoCategoryIsAPlainGeneralExpense(): void
    {
        [$pick, $why] = vk_gec_pick($this->cats(), '', '');
        $this->assertNull($why);
        $this->assertNull($pick['category_id']);
        $this->assertFalse($pick['charge_member']);
    }

    public function testAgmIsChargedToMembers(): void
    {
        [$pick, $why] = vk_gec_pick($this->cats(), 1, 0);
        $this->assertNull($why);
        $this->assertSame(1, $pick['category_id']);
        $this->assertTrue($pick['charge_member']);
    }

    public function testUniformNeedsASubCategoryOfItsOwn(): void
    {
        $this->assertSame('subcategory_required', vk_gec_pick($this->cats(), 2, 0)[1]);
        $this->assertSame('subcategory', vk_gec_pick($this->cats(), 1, 3)[1], 'T-Shirt is not under AGM');
        [$pick, $why] = vk_gec_pick($this->cats(), 2, 3);
        $this->assertNull($why);
        $this->assertSame(3, $pick['subcategory_id']);
    }

    public function testSwitchedOffOrUnknownCategoryIsRefused(): void
    {
        $this->assertSame('category', vk_gec_pick($this->cats(), 6, 0)[1]);
        $this->assertSame('category', vk_gec_pick($this->cats(), 99, 0)[1]);
        $this->assertSame('category', vk_gec_pick($this->cats(), 3, 0)[1], 'a sub-category is not a category');
    }

    public function testTreeGroupsChildrenAndHidesSwitchedOff(): void
    {
        $tree = vk_gec_tree($this->cats());
        $this->assertSame(['AGM', 'Uniform', 'Stationery'], array_column($tree, 'name'));
        $this->assertSame(['T-Shirt', 'Shirt'], array_column($tree[1]['children'], 'name'));
        $this->assertCount(4, vk_gec_tree($this->cats(), false));
    }

    public function testLabelAndNames(): void
    {
        $this->assertSame('Uniform › T-Shirt', vk_gec_label('Uniform', 'T-Shirt'));
        $this->assertSame('AGM', vk_gec_label('AGM', null));
        $this->assertSame('', vk_gec_label(null, 'x'));
        $this->assertSame('Sherehe Kubwa', vk_gec_clean_name('  Sherehe   Kubwa '));
        $this->assertNull(vk_gec_clean_name('x'));
        $this->assertTrue(vk_gec_name_taken($this->cats(), 'agm', null));
        $this->assertFalse(vk_gec_name_taken($this->cats(), 'AGM', null, 1), 'renaming to itself is fine');
        $this->assertTrue(vk_gec_name_taken($this->cats(), 'shirt', 2));
        $this->assertFalse(vk_gec_name_taken($this->cats(), 'Shirt', null), 'other level');
    }

    public function testOnlyApprovedOrPaidExpensesCutBalances(): void
    {
        $this->assertSame(['approved', 'paid'], vk_gec_counted_statuses());
    }

    public function testMakatoLowersBalanceButNotStanding(): void
    {
        $st = cs_standing(10000.0, 20000.0, 30000.0, 5000.0, 7000.0);
        $this->assertSame(30000.0, $st['total']);
        $this->assertSame(18000.0, $st['balance']);
        $this->assertSame(0.0, $st['surplus_deficit']);
        $this->assertSame('ahead', $st['status']);
        $this->assertSame(25000.0, cs_standing(10000.0, 20000.0, 30000.0, 5000.0)['balance'], 'default: no Makato');
    }

    public function testWiring(): void
    {
        $root = __DIR__ . '/../..';
        $add = file_get_contents("$root/api/add_general_expense.php");
        $this->assertStringContainsString('vk_gec_pick(', $add);
        $this->assertStringContainsString('INSERT INTO general_expense_members', $add);
        $this->assertStringContainsString("requirePermissionJson('create', 'expenses')", $add);

        $mgr = file_get_contents("$root/api/manage_expense_categories.php");
        $this->assertStringContainsString("requirePermissionJson('edit', 'expenses')", $mgr);
        $this->assertStringContainsString('require_csrf.php', $mgr);

        $ledger = file_get_contents("$root/app/bms/customer/financial_ledger.php");
        $this->assertStringContainsString('vk_member_deductions(', $ledger);
        $this->assertStringNotContainsString('$agm_paid', $ledger);

        $this->assertStringContainsString('vk_member_deductions(', file_get_contents("$root/includes/api_financial_ledger.php"));
        $this->assertStringContainsString('vk_member_deduction_lines(', file_get_contents("$root/app/constant/reports/member_statement.php"));
        $this->assertStringContainsString('general_expense_members', file_get_contents("$root/api/delete_general_expense.php"));
        $this->assertStringContainsString('add_general_expense_categories.php', file_get_contents("$root/database/migrate.php"));
        $this->assertStringContainsString("'api/manage_expense_categories'", file_get_contents("$root/roots.php"));
    }
}
