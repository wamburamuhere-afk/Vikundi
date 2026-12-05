<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Second phone numbers and duplicate records (includes/member_phones.php,
 * bin/member_phones.php). UKUU's leaders asked (2026-12) to keep both numbers of
 * members who changed numbers, so M-Koba payments from either reach them.
 * All names and numbers here are made up.
 */
final class MemberPhonesTest extends TestCase
{
    private static string $root;

    public static function setUpBeforeClass(): void
    {
        self::$root = dirname(__DIR__, 2);
        require_once self::$root . '/includes/member_phones.php';
    }

    private static function members(): array
    {
        return [
            '10' => ['id' => 110, 'name' => 'Asha Juma', 'phone' => '255711000010', 'mobile' => '', 'user_id' => 210, 'contributions' => 0],
            '11' => ['id' => 111, 'name' => 'Asha Juma', 'phone' => '255711000011', 'mobile' => '', 'user_id' => 211, 'contributions' => 0],
            '12' => ['id' => 112, 'name' => 'Neema Ally', 'phone' => '', 'mobile' => '', 'user_id' => 212, 'contributions' => 0],
            '13' => ['id' => 113, 'name' => 'Neema Ally', 'phone' => '255711000013', 'mobile' => '255711000099', 'user_id' => 213, 'contributions' => 0],
            '14' => ['id' => 114, 'name' => 'Peter Mushi', 'phone' => '255711000014', 'mobile' => '', 'user_id' => 214, 'contributions' => 0],
            '15' => ['id' => 115, 'name' => 'Peter Mushi', 'phone' => '255711000014', 'mobile' => '', 'user_id' => 215, 'contributions' => 3],
        ];
    }

    private static function owners(): array
    {
        return [
            '255711000010' => [110], '255711000011' => [111], '255711000013' => [113],
            '255711000099' => [113], '255711000014' => [114, 115],
        ];
    }

    private static function row(string $ref, string $name, string $phone = '', string $merge = ''): array
    {
        return ['source_ref' => $ref, 'member' => $name, 'second_phone' => $phone, 'merge_ref' => $merge];
    }

    public function testPhoneNumbersAreReadInEveryUsualForm(): void
    {
        $this->assertSame('255711000010', mp_phone('0711 000 010'));
        $this->assertSame('255711000010', mp_phone('+255 711 000 010'));
        $this->assertSame('255711000010', mp_phone('711000010'));
        $this->assertSame('', mp_phone('12345'));
        $this->assertSame('', mp_phone('255211000010'), 'not a mobile number');
    }

    public function testASecondPhoneGoesIntoAnEmptyMobile(): void
    {
        $plan = mp_plan([self::row('12', 'NEEMA ALLY', '0711 000 050')], self::members(), self::owners());
        $this->assertSame([], $plan['problems']);
        $this->assertSame([['id' => 112, 'name' => 'Neema Ally', 'mobile' => '255711000050', 'retire' => null]], $plan['actions']);
    }

    public function testAnExistingSecondPhoneIsNeverOverwritten(): void
    {
        $plan = mp_plan([self::row('13', 'Neema Ally', '0711000051')], self::members(), self::owners());
        $this->assertSame([], $plan['actions']);
        $this->assertStringContainsString('already has a second phone', $plan['problems'][0]);
    }

    public function testTheMainNumberRepeatedInMobileIsNotASecondPhone(): void
    {
        $members = self::members();
        $members['12']['phone'] = '255711000012';
        $members['12']['mobile'] = '0711 000 012';
        $plan = mp_plan([self::row('12', 'Neema Ally', '0711000052')], $members, self::owners());
        $this->assertSame([], $plan['problems']);
        $this->assertSame('255711000052', $plan['actions'][0]['mobile']);
    }

    public function testAnotherMembersNumberIsRefused(): void
    {
        $plan = mp_plan([self::row('12', 'Neema Ally', '255711000013')], self::members(), self::owners());
        $this->assertSame([], $plan['actions']);
        $this->assertStringContainsString("another member's number", $plan['problems'][0]);
    }

    public function testAMemberEnteredTwiceKeepsOneRecordWithBothNumbers(): void
    {
        // The duplicate's number becomes the kept record's second phone; the duplicate
        // stops competing for it because it is set Dormant.
        $plan = mp_plan([self::row('10', 'Asha Juma', '255711000011', '11')], self::members(), self::owners());
        $this->assertSame([], $plan['problems']);
        $this->assertSame('255711000011', $plan['actions'][0]['mobile']);
        $this->assertSame(['id' => 111, 'name' => 'Asha Juma', 'user_id' => 211], $plan['actions'][0]['retire']);
    }

    public function testADuplicateWithContributionsIsNotRetired(): void
    {
        $plan = mp_plan([self::row('14', 'Peter Mushi', '', '15')], self::members(), self::owners());
        $this->assertSame([], $plan['actions']);
        $this->assertStringContainsString('already has 3 contribution(s)', $plan['problems'][0]);
    }

    public function testWrongRowsChangeNothing(): void
    {
        $plan = mp_plan([
            self::row('99', 'Nobody Here', '0711000060'),
            self::row('10', 'Someone Else', '0711000061'),
            self::row('10', 'Asha Juma', '', '12'),      // not the same person
            self::row('10', 'Asha Juma', '', '10'),      // itself
            self::row('12', 'Neema Ally', 'abc'),
            self::row('14', 'Peter Mushi', '0711000014'), // already its number: nothing to do
        ], self::members(), self::owners());
        $this->assertSame([], $plan['actions']);
        $this->assertCount(6, $plan['problems']);
    }

    public function testAMemberIsChangedOnlyOnce(): void
    {
        $plan = mp_plan([
            self::row('10', 'Asha Juma', '0711000070'),
            self::row('10', 'Asha Juma', '0711000071'),
            self::row('12', 'Neema Ally', '0711000072', ''),
        ], self::members(), self::owners());
        $this->assertCount(2, $plan['actions']);
        $this->assertStringContainsString('already on another row', $plan['problems'][0]);
    }

    public function testTheScriptIsSafeToRunOnTheServer(): void
    {
        $src = (string) file_get_contents(self::$root . '/bin/member_phones.php');
        $this->assertStringContainsString("if (PHP_SAPI !== 'cli')", $src);
        $this->assertStringContainsString("Nothing changed. Add --commit to apply.", $src, 'dry run by default');
        $this->assertStringContainsString("AND COALESCE(mobile, '') = ?", $src, 'only while mobile is what the plan saw');
        $this->assertIsInt(strpos($src, '$setMobile = $pdo->prepare('));
        $this->assertLessThan(strpos($src, '$setMobile = $pdo->prepare('), strpos($src, 'member_phones_undo_'), 'undo file before any change');
        $this->assertStringContainsString("SET status = 'dormant', late_rule_dormant = 0", $src, 'the late rules never wake a merged duplicate');
        $this->assertStringContainsString("WHERE u.status = 'active' AND COALESCE(c.is_deceased, 0) = 0", $src, 'same members as the M-Koba import');
    }
}
