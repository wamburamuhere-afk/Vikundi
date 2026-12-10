<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * UKUU's requests (2026-12):
 *  - edit a general expense or a condolence while it is still Pending
 *    (includes/expense_edit.php, api/update_general_expense.php, api/update_death_expense.php);
 *  - search the meeting attendance list by name, and see how many attended on save;
 *  - attach several supporting documents to a meeting.
 */
final class ExpenseEditAndMeetingsTest extends TestCase
{
    private static string $root;

    public static function setUpBeforeClass(): void
    {
        self::$root = dirname(__DIR__, 2);
        require_once self::$root . '/includes/expense_edit.php';
    }

    private static function src(string $rel): string
    {
        return (string) file_get_contents(self::$root . '/' . $rel);
    }

    public function testOnlyAPendingExpenseIsEdited(): void
    {
        $this->assertTrue(vk_expense_editable('pending'));
        $this->assertTrue(vk_expense_editable(null), 'no status yet = pending');
        foreach (['reviewed', 'approved', 'paid', 'rejected', 'inactive'] as $s) {
            $this->assertFalse(vk_expense_editable($s), $s);
        }
    }

    public function testAGoodEditIsCleaned(): void
    {
        [$v, $why] = vk_expense_edit_check('general', ['expense_date' => '2026-11-30', 'amount' => '15,000', 'description' => ' Chai ya mkutano '], true, '2026-12-10');
        $this->assertNull($why);
        $this->assertSame(['expense_date' => '2026-11-30', 'amount' => 15000.0, 'description' => 'Chai ya mkutano'], $v);

        [$v, $why] = vk_expense_edit_check('death', ['expense_date' => '2025-07-01', 'amount' => '50000', 'description' => ''], true, '2026-12-10');
        $this->assertNull($why, 'a condolence may have no description');
        $this->assertSame('2025-07-01', $v['expense_date']);
    }

    public function testBadEditsAreRefusedWithAReason(): void
    {
        $today = '2026-12-10';
        $ok = ['expense_date' => '2026-12-01', 'amount' => '1000', 'description' => 'x'];
        $bad = [
            ['general', ['expense_date' => '2026-12-11'] + $ok, 'siku zijazo'],
            ['general', ['expense_date' => '01/12/2026'] + $ok, 'si sahihi'],
            ['general', ['amount' => '0'] + $ok, 'sifuri'],
            ['general', ['amount' => 'abc'] + $ok, 'sifuri'],
            ['general', ['description' => '  '] + $ok, 'Maelezo'],
            ['death', ['expense_date' => '2024-12-31'] + $ok, '01/01/2025'],
            ['death', ['expense_date' => ''] + $ok, 'inahitajika'],
        ];
        foreach ($bad as [$kind, $post, $expect]) {
            [$v, $why] = vk_expense_edit_check($kind, $post, true, $today);
            $this->assertNull($v);
            $this->assertStringContainsString($expect, (string) $why, json_encode($post));
        }
    }

    public function testBothEndpointsCheckPermissionCsrfAndStatusUnderALock(): void
    {
        foreach (['api/update_general_expense.php' => ['expenses', 'general_expenses', 'general'],
                  'api/update_death_expense.php' => ['death_expenses', 'death_expenses', 'death']] as $file => [$perm, $table, $kind]) {
            $src = self::src($file);
            $this->assertStringContainsString("requirePermissionJson('edit', '$perm');", $src, $file);
            $this->assertStringContainsString("require_csrf.php", $src, $file);
            $this->assertStringContainsString("vk_expense_edit_check('$kind', \$_POST, \$is_sw)", $src, $file);
            $this->assertStringContainsString("FROM $table WHERE id = ? FOR UPDATE", $src, $file);
            $this->assertStringContainsString("WHERE id = ? AND status = 'pending'", $src, $file);
            $this->assertStringContainsString('logUpdate(', $src, $file);
        }
        $this->assertStringContainsString("'api/update_death_expense' => API_DIR . '/update_death_expense.php'", self::src('roots.php'));
    }

    public function testTheThreeExpensePagesOfferEditOnlyWhilePending(): void
    {
        $general = self::src('app/constant/accounts/general_expenses.php');
        $this->assertStringContainsString("(r.status==='pending' && <?= \$can_edit_expense ? 'true' : 'false' ?>) ? `<li><a class=\"dropdown-item\" href=\"javascript:void(0)\" onclick=\"editGeneralExpense(\${r.id})\">", $general);
        $this->assertStringContainsString('getUrl("api/update_general_expense")', $general);

        $rambi = self::src('app/constant/accounts/expenses.php');
        $this->assertStringContainsString("(r.status==='pending' && <?= \$can_edit_death ? 'true' : 'false' ?>) ? `<li><a class=\"dropdown-item py-2\" href=\"javascript:void(0)\" onclick=\"editDeathExpense(\${r.id})\">", $rambi);

        $death = self::src('app/constant/accounts/death_expenses.php');
        $this->assertStringContainsString('onclick="editDeathExpense(${row.id})"', $death);
        foreach ([$general, $rambi, $death] as $page) {
            $this->assertStringContainsString("includes/expense_edit_dialog.php", $page);
        }
        $this->assertStringContainsString('function vkEditExpense(opts)', self::src('includes/expense_edit_dialog.php'));
    }

    public function testAttendanceCanBeSearchedAndSavingShowsHowManyAttended(): void
    {
        $view = self::src('app/constant/meetings/meeting_view.php');
        $this->assertStringContainsString('id="attSearch"', $view);
        $this->assertStringContainsString('class="form-check d-flex align-items-center justify-content-between border-bottom py-2 att-row" data-name=', $view);
        $this->assertStringContainsString("String(\$(this).data('name')).includes(q)", $view);
        $this->assertStringContainsString('Waliohudhuria: <b>${present}</b> kati ya <b>${total}</b>', $view);

        $save = self::src('actions/save_meeting_attendance.php');
        $this->assertStringContainsString("'present' => \$presentCount,", $save);
    }

    public function testAMeetingTakesSeveralDocuments(): void
    {
        $page = self::src('app/constant/meetings/meetings.php');
        $this->assertStringContainsString('id="attachAdd"', $page);
        $this->assertStringContainsString("\$('#attachRows').append(\$row);", $page);
        $this->assertSame(1, substr_count($page, 'name="attachments[]"'), 'rows are cloned from the first one');
        $this->assertStringContainsString('resetAttachRows();', $page);

        $save = self::src('actions/save_meeting.php');
        $this->assertStringContainsString("foreach (\$_FILES['attachments']['name'] as \$i => \$filename) {", $save);
        $this->assertStringContainsString("'docs_saved' => \$docsSaved,", $save);
        $this->assertStringContainsString("if (\$err === UPLOAD_ERR_NO_FILE) continue; // an empty row", $save);
    }

    public function testTheAttendeesAreListedAndOnlyTicksArePosted(): void
    {
        require_once self::$root . '/includes/meeting_helpers.php';
        // Ids not on the list are ignored; everyone on the list gets a status.
        $this->assertSame([5 => 'present', 7 => 'absent', 9 => 'present'],
            vk_attendance_plan([5, 7, 9], ['9', '5', '999', 'x', '-1']));
        $this->assertSame([5 => 'absent'], vk_attendance_plan([5], null));
        $this->assertSame("(c.status IS NULL OR c.status <> 'deleted') AND COALESCE(c.is_deceased, 0) = 0", vk_meeting_roster_where('c'));

        $save = self::src('actions/save_meeting_attendance.php');
        $this->assertStringNotContainsString("\$_POST['member_ids']", $save, 'the list comes from the database, not the form');
        $this->assertStringContainsString("vk_attendance_plan(\$roster, \$_POST['present'] ?? [])", $save);
        $this->assertStringContainsString("WHERE ' . vk_meeting_roster_where('c')", $save);

        $view = self::src('app/constant/meetings/meeting_view.php');
        $this->assertStringNotContainsString('name="member_ids[]"', $view, 'one field per ticked member only');
        $this->assertStringContainsString('id="attendeesList"', $view);
        $this->assertStringContainsString('rebuildAttendees();', $view);
        $this->assertStringContainsString('data-show="present"', $view);
        $this->assertStringContainsString("vk_meeting_roster_where('c')", $view, 'page and save use the same list');

        $print = self::src('app/constant/meetings/meeting_print.php');
        $this->assertStringContainsString("usort(\$roster, static fn(\$a, \$b) => [(\$a['att_status'] === 'present' ? 0 : 1)", $print);
    }
}
