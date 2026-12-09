<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The date of a condolence (rambirambi) payment (includes/condolence_date.php).
 * The Rambirambi forms locked it to today; UKUU's leaders (2026-12) needed to
 * record payments made earlier, back to the group's start in 2025.
 */
final class CondolenceDateTest extends TestCase
{
    private static string $root;

    public static function setUpBeforeClass(): void
    {
        self::$root = dirname(__DIR__, 2);
        require_once self::$root . '/includes/condolence_date.php';
    }

    private static function src(string $rel): string
    {
        return (string) file_get_contents(self::$root . '/' . $rel);
    }

    public function testAPastDateFromTheGroupsStartIsKept(): void
    {
        $this->assertSame(['2025-01-01', null], vk_condolence_date_check('2025-01-01', '2026-12-09'));
        $this->assertSame(['2025-08-15', null], vk_condolence_date_check(' 2025-08-15 ', '2026-12-09'));
        $this->assertSame(['2026-12-09', null], vk_condolence_date_check('2026-12-09', '2026-12-09'));
    }

    public function testEmptyMeansToday(): void
    {
        $this->assertSame(['2026-12-09', null], vk_condolence_date_check('', '2026-12-09'));
        $this->assertSame(['2026-12-09', null], vk_condolence_date_check(null, '2026-12-09'));
    }

    public function testOutOfRangeAndBadDatesAreRefused(): void
    {
        $this->assertSame([null, 'too_early'], vk_condolence_date_check('2024-12-31', '2026-12-09'));
        $this->assertSame([null, 'future'], vk_condolence_date_check('2026-12-10', '2026-12-09'));
        $this->assertSame([null, 'invalid'], vk_condolence_date_check('2025-02-30', '2026-12-09'));
        $this->assertSame([null, 'invalid'], vk_condolence_date_check('09/12/2026', '2026-12-09'));
        $this->assertSame([null, 'invalid'], vk_condolence_date_check('yesterday', '2026-12-09'));
    }

    public function testTheMessagesNameTheProblem(): void
    {
        $this->assertStringContainsString('01/01/2025', vk_condolence_date_message('too_early', true));
        $this->assertStringContainsString('siku zijazo', vk_condolence_date_message('future', true));
        $this->assertStringContainsString('future', vk_condolence_date_message('future', false));
    }

    public function testTodayIsTanzaniaTime(): void
    {
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', vk_condolence_today());
        $this->assertStringContainsString("new DateTimeZone('Africa/Dar_es_Salaam')", self::src('includes/condolence_date.php'));
    }

    public function testBothFormsLetTheLeaderPickTheDate(): void
    {
        foreach (['app/constant/accounts/expenses.php', 'app/constant/accounts/death_expenses.php'] as $page) {
            $src = self::src($page);
            $input = '<input type="date" class="form-control" name="expense_date" value="<?= vk_condolence_today() ?>" min="<?= vk_condolence_min_date() ?>" max="<?= vk_condolence_today() ?>" required>';
            $this->assertStringContainsString($input, $src, $page);
            $this->assertDoesNotMatchRegularExpression('/name="expense_date"[^>]*readonly/', $src, "$page: the date is no longer locked");
        }
    }

    public function testTheServerChecksTheDateToo(): void
    {
        $action = self::src('actions/process_death_expense.php');
        $this->assertStringContainsString("vk_condolence_date_check(\$_POST['expense_date'] ?? '')", $action);
        $this->assertStringContainsString('vk_condolence_date_message($date_error', $action);
        $this->assertLessThan(strpos($action, 'INSERT INTO death_expenses'), strpos($action, 'if ($date_error !== null)'));

        $api = self::src('api/v1/condolences_create.php');
        $this->assertStringContainsString("vk_condolence_date_check(\$body['expense_date'] ?? '')", $api);
    }
}
