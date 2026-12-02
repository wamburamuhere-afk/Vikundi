<?php

namespace Tests\Unit;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/**
 * The contribution SMS reminder (includes/sms_reminders.php): when it is due, the
 * text (always one SMS), who gets it when the monthly limit runs short, and how it
 * is switched on.
 */
final class SmsRemindersTest extends TestCase
{
    private static string $root;

    public static function setUpBeforeClass(): void
    {
        self::$root = dirname(__DIR__, 2);
        require_once self::$root . '/includes/sms_reminders.php';
    }

    private static function src(string $rel): string
    {
        return (string) file_get_contents(self::$root . '/' . $rel);
    }

    private static function day(string $d): DateTimeImmutable
    {
        return new DateTimeImmutable($d);
    }

    public function testDueThreeDaysBeforeThePayByDayForLastMonth(): void
    {
        // Pay by the 9th: November's reminder goes out 6-8 December.
        $this->assertNull(vk_rem_due(self::day('2026-12-05'), 9));
        $this->assertSame(['ym' => '2026-11', 'deadline' => '2026-12-09'], vk_rem_due(self::day('2026-12-06'), 9));
        $this->assertSame('2026-11', vk_rem_due(self::day('2026-12-08'), 9)['ym']);
        $this->assertNull(vk_rem_due(self::day('2026-12-09'), 9), 'not on the pay-by day itself');
        $this->assertNull(vk_rem_due(self::day('2026-12-20'), 9));
    }

    public function testDueAcrossTheYearAndAnEarlyPayByDay(): void
    {
        $this->assertSame(['ym' => '2026-12', 'deadline' => '2027-01-09'], vk_rem_due(self::day('2027-01-06'), 9));
        // Pay by the 2nd: the reminder starts in the month itself.
        $this->assertSame(['ym' => '2026-11', 'deadline' => '2026-12-02'], vk_rem_due(self::day('2026-11-29'), 2));
    }

    public function testNextReminderDate(): void
    {
        $this->assertSame('2026-12-06', vk_rem_next_date(self::day('2026-12-02'), 9));
        $this->assertSame('2026-12-06', vk_rem_next_date(self::day('2026-12-06'), 9));
        $this->assertSame('2027-01-06', vk_rem_next_date(self::day('2026-12-07'), 9));
    }

    public function testSwahiliMessage(): void
    {
        $m = vk_rem_message('Juma', 20000, '2026-12-09', true, true);
        $this->assertSame('Habari Juma, kumbukumbu ya mchango: unadaiwa TSh 20,000. Mwisho wa kulipa ni 9 Des. Lipa mapema kuepuka faini.', $m);
        $this->assertSame(1, vk_sms_parts($m));
    }

    public function testEnglishMessageWithoutFines(): void
    {
        $m = vk_rem_message('Asha', 45500.4, '2027-01-09', false, false);
        $this->assertSame('Hello Asha, contribution reminder: you owe TSh 45,500. Please pay by 9 Jan.', $m);
    }

    public function testAlwaysOneSmsWhateverTheName(): void
    {
        // An accented letter would make it a 70-character SMS; a huge amount and name must still fit.
        $m = vk_rem_message('Zoë', 1500000, '2026-12-09', true, true);
        $this->assertTrue(vk_sms_is_gsm($m));
        $this->assertStringContainsString('Habari Zoe,', $m);
        foreach ([true, false] as $sw) {
            $long = vk_rem_message(str_repeat('Mwanaisha', 5), 123456789, '2026-12-09', $sw, true);
            $this->assertSame(1, vk_sms_parts($long), $long);
        }
    }

    public function testOverTheLimitTheLargestDebtsGoFirst(): void
    {
        $members = [['id' => 1, 'owed' => 10000], ['id' => 2, 'owed' => 90000], ['id' => 3, 'owed' => 40000]];
        [$send, $skip] = vk_rem_pick($members, 2);
        $this->assertSame([2, 3], array_column($send, 'id'));
        $this->assertSame([1], array_column($skip, 'id'));

        [$send, $skip] = vk_rem_pick($members, null);
        $this->assertCount(3, $send);
        $this->assertSame([], $skip);

        [$send, $skip] = vk_rem_pick($members, 0);
        $this->assertSame([], $send);
        $this->assertCount(3, $skip);
    }

    public function testOffByDefault(): void
    {
        $this->assertFalse(vk_rem_enabled([]));
        $this->assertFalse(vk_rem_enabled(['sms_reminders_enabled' => '0']));
        $this->assertTrue(vk_rem_enabled(['sms_reminders_enabled' => '1']));
    }

    public function testTheSwitchIsSavedWithTheLateRules(): void
    {
        $save = self::src('actions/save_group_settings.php');
        $this->assertStringContainsString("'sms_reminders_enabled',", $save);
        $this->assertStringContainsString("\$_POST['sms_reminders_enabled'] = (\$_POST['sms_reminders_enabled'] ?? '') === '1' ? '1' : '0';", $save);
        $this->assertStringContainsString('name="sms_reminders_enabled"', self::src('app/bms/customer/group_settings.php'));
    }

    public function testOnePerMemberPerMonthAndTheMigration(): void
    {
        $this->assertStringContainsString('UNIQUE KEY uq_reminder_member_month (customer_id, for_ym)', self::src('includes/sms_reminders.php'));
        $this->assertStringContainsString("'add_sms_reminders.php',", self::src('database/migrate.php'));
    }

    public function testTheOldWebReachableScriptIsGone(): void
    {
        $this->assertFileDoesNotExist(self::$root . '/actions/contribution_reminders.php');
        $this->assertStringContainsString('OnCalendar=*-*-* 09:00:00 Africa/Dar_es_Salaam', self::src('deploy/systemd/vikundi-sms-reminders.timer'));
    }
}
