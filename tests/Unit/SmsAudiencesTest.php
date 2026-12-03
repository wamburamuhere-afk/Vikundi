<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Who an SMS from the SMS Center goes to (includes/sms_audiences.php): members picked
 * by hand, all active members, those who owe, or the leaders. UKUU's boss asked for
 * this (2026-12-03): picking 400 members one by one was the only way before.
 */
final class SmsAudiencesTest extends TestCase
{
    private static string $root;

    public static function setUpBeforeClass(): void
    {
        self::$root = dirname(__DIR__, 2);
        require_once self::$root . '/includes/sms_audiences.php';
    }

    private static function src(string $rel): string
    {
        return (string) file_get_contents(self::$root . '/' . $rel);
    }

    public function testTheAudiences(): void
    {
        $this->assertSame(['pick', 'all', 'owing', 'leaders'], array_keys(vk_aud_names()));
        foreach (vk_aud_names() as [$en, $sw]) {
            $this->assertNotSame('', $en);
            $this->assertNotSame('', $sw);
        }
    }

    public function testOnePhoneGetsOneSms(): void
    {
        $rows = vk_aud_unique_phones([
            ['name' => 'Asha', 'phone' => '0712 345 678'],
            ['name' => 'Juma', 'phone' => '+255712345678'],   // spouses on one phone
            ['name' => 'Neema', 'phone' => '0754111222'],
            ['name' => 'No phone', 'phone' => ''],
            ['name' => 'Too short', 'phone' => '12345'],
        ]);
        $this->assertSame([['name' => 'Asha', 'phone' => '255712345678'], ['name' => 'Neema', 'phone' => '255754111222']], $rows);
    }

    public function testPickedNumbersComeFromTheFormNotTheDatabase(): void
    {
        $pdo = $this->createMock(\PDO::class);
        $pdo->expects($this->never())->method('query');
        $this->assertSame([], vk_aud_members($pdo, 'pick'));
        $this->assertSame([], vk_aud_members($pdo, 'everyone; DROP'));
    }

    public function testAPlaceholderIsNeverSentAsIs(): void
    {
        // The compose box used to promise {{member_name}}; nothing filled it in.
        $this->assertTrue(vk_aud_has_placeholder('Habari {{member_name}}, kikao ni kesho.'));
        $this->assertTrue(vk_aud_has_placeholder('Dear {{ group_name }}'));
        $this->assertFalse(vk_aud_has_placeholder('Kikao ni kesho saa 10 jioni. {Ukumbi A}'));
        $this->assertStringNotContainsString('{{member_name}}', self::src('app/constant/communication/sms_center.php'));
    }

    public function testAnAudienceIsActiveMembersAndOwingMatchesTheStatement(): void
    {
        $src = self::src('includes/sms_audiences.php');
        $this->assertStringContainsString("WHERE c.status = 'active' AND u.status = 'active' AND COALESCE(c.is_deceased, 0) = 0", $src);
        $this->assertStringContainsString("COALESCE(NULLIF(c.phone, ''), NULLIF(c.mobile, '')) AS phone", $src, 'the second phone when there is no main one');
        $this->assertStringContainsString('cs_arrears_from_grid(cs_calendar_grid($s[\'schedule\'], $asOf))[\'amount\'] >= 1', $src);
        $this->assertStringContainsString('vk_role_is_leadership(', $src);
    }

    public function testTheApiSendsToAnAudienceWithItsTokenAndSaysWhatItCosts(): void
    {
        $api = self::src('api/sms_center.php');
        $this->assertStringContainsString("require_once __DIR__ . '/../includes/require_csrf.php';", $api);
        $this->assertStringContainsString("case 'audience':", $api);
        $this->assertStringContainsString("\$recipients = array_column(vk_aud_members(\$pdo, \$aud), 'phone');", $api);
        $this->assertStringContainsString('if (vk_aud_has_placeholder($message)) {', $api);
        // Every recipient in one balance check (sms_send_bulk), never a loop of single sends.
        $this->assertStringContainsString('$r = sms_send_bulk($recipients, $message,', $api);
        $this->assertLessThan(strpos($api, '$r = sms_send_bulk('), strpos($api, 'if (vk_aud_has_placeholder($message)) {'));

        $page = self::src('app/constant/communication/sms_center.php');
        $this->assertStringContainsString("xhr.setRequestHeader('X-CSRF-Token', CSRF);", $page);
        $this->assertStringContainsString('name="audience"', $page);
        $this->assertStringContainsString("\$.getJSON(API, { action: 'audience'", $page);
        $this->assertStringContainsString("send({ audience: aud, message });", $page, 'sent after the confirmation');
    }
}
