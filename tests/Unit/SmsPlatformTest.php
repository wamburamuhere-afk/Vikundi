<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * SMS for groups on the shared server through BJP's NextSMS account
 * (includes/sms_platform.php): the settings, the part count NextSMS charges, prepaid
 * bundles (purchases, balance, the check before sending), the Sender ID request
 * hand-over, and how NextSMS answers are read.
 */
final class SmsPlatformTest extends TestCase
{
    private static string $root;

    public static function setUpBeforeClass(): void
    {
        self::$root = dirname(__DIR__, 2);
        require_once self::$root . '/includes/sms_platform.php';
        require_once self::$root . '/includes/admin_requests.php';
    }

    private static function src(string $rel): string
    {
        return (string) file_get_contents(self::$root . '/' . $rel);
    }

    private function approved(array $over = []): array
    {
        return array_merge(vk_sms_parse(null), ['sender_id' => 'UKUUMSAKUZI', 'status' => 'approved'], $over);
    }

    public function testANewGroupHasNoSmsAtFifteenShillingsEach(): void
    {
        $s = vk_sms_parse(null);
        $this->assertSame(0, $s['bought']);
        $this->assertNull($s['count_from']);
        $this->assertArrayNotHasKey('monthly_limit', $s, 'bundles replaced the monthly limit');
        $this->assertSame(15.0, $s['price']);
        $this->assertSame('', $s['sender_id']);
        $this->assertSame('none', $s['status']);
        $this->assertTrue($s['enabled']);
        // Unknown keys are dropped, bad values made safe.
        $p = vk_sms_parse('{"sender_id":"X1Y","monthly_limit":1000,"bought":"250","count_from":"","status":"hacked","token":"secret"}');
        $this->assertSame(250, $p['bought']);
        $this->assertNull($p['count_from']);
        $this->assertArrayNotHasKey('monthly_limit', $p, 'a registry saved before bundles loses its limit');
        $this->assertSame('none', $p['status']);
        $this->assertArrayNotHasKey('token', $p);
        $this->assertSame($p, vk_sms_parse(vk_sms_encode($p)));
    }

    public function testSenderIds(): void
    {
        $this->assertNull(vk_sms_sender_problem('UKUUMSAKUZI'));
        $this->assertNull(vk_sms_sender_problem('PAMOJA GRP'));
        $this->assertNotNull(vk_sms_sender_problem('UKUUMSAKUZI1'), 'twelve characters is too long');
        $this->assertNotNull(vk_sms_sender_problem('AB'));
        $this->assertNotNull(vk_sms_sender_problem('UKUU;DROP'));
        $this->assertNull(vk_sms_sender_problem(' UKUU '), 'spaces around it are trimmed');
        $this->assertNotNull(vk_sms_sender_problem('UKUU-'), 'no dash or dot at the end');
    }

    public function testPartsAreCountedAsNextSmsCharges(): void
    {
        $this->assertSame(0, vk_sms_parts(''));
        $this->assertSame(1, vk_sms_parts(str_repeat('a', 160)));
        $this->assertSame(2, vk_sms_parts(str_repeat('a', 161)));
        $this->assertSame(2, vk_sms_parts(str_repeat('a', 306)));
        $this->assertSame(3, vk_sms_parts(str_repeat('a', 307)));
        // ^{}\[~]|€ take two places.
        $this->assertSame(2, vk_sms_parts(str_repeat('a', 159) . '€'));
        // Outside GSM (an emoji, a curly quote): Unicode, 70 / 67.
        $this->assertSame(1, vk_sms_parts(str_repeat('a', 69) . '😀'));
        $this->assertSame(2, vk_sms_parts(str_repeat('a', 70) . '😀'));
        $this->assertSame(1, vk_sms_parts('Habari Asha, mchango wako wa TSh 10,000 umepokelewa. Asante!'));
    }

    public function testTheBalanceStopsSendingWhenItCannotCoverTheMessage(): void
    {
        $s = $this->approved(['bought' => 1000]);
        $this->assertTrue(vk_sms_check($s, true, 1000, 1)['ok']);
        $this->assertTrue(vk_sms_check($s, true, 1, 1)['ok'], 'the last SMS still goes');
        $none = vk_sms_check($s, true, 0, 1);
        $this->assertFalse($none['ok']);
        $this->assertStringContainsString('No SMS left. Buy more', $none['reason']);
        $this->assertStringContainsString('SMS zimeisha', vk_sms_check($s, true, 0, 1, true)['reason']);
        // A batch that does not fit is refused whole, and says what is left.
        $batch = vk_sms_check($s, true, 100, 150);
        $this->assertFalse($batch['ok']);
        $this->assertSame(100, $batch['remaining']);
        $this->assertStringContainsString('Not enough SMS: 100 left, and this needs 150', $batch['reason']);
        $this->assertStringContainsString('zimebaki 100', vk_sms_check($s, true, 100, 150, true)['reason']);
        $this->assertSame(0, vk_sms_check($s, true, -5, 0)['remaining'], 'never below 0');
    }

    public function testTheBalanceIsLowAtAHundredOrTenPercent(): void
    {
        $this->assertTrue(vk_sms_low(100, 1000));
        $this->assertFalse(vk_sms_low(101, 1000));
        $this->assertTrue(vk_sms_low(500, 5000), '10% of a big bundle');
        $this->assertFalse(vk_sms_low(501, 5000));
        $this->assertTrue(vk_sms_low(0, 0));
        $s = $this->approved(['bought' => 1000]);
        $this->assertTrue(vk_sms_check($s, true, 110, 20)['warn'], 'low after this send');
        $this->assertFalse(vk_sms_check($s, true, 500, 20)['warn']);
    }

    public function testAPurchaseIsCheckedAndMovesTheTotal(): void
    {
        $this->assertNull(vk_sms_purchase_problem(1000, '2026-12-03', 'MPESA123', '', '2026-12-03'));
        $this->assertNotNull(vk_sms_purchase_problem(0, '2026-12-03', '', '', '2026-12-03'));
        $this->assertNotNull(vk_sms_purchase_problem('1000', '2026-12-03', '', '', '2026-12-03'), 'a whole number, not text');
        $this->assertNotNull(vk_sms_purchase_problem(1000001, '2026-12-03', '', '', '2026-12-03'));
        $this->assertNotNull(vk_sms_purchase_problem(1000, '2026-12-04', '', '', '2026-12-03'), 'not in the future');
        $this->assertNotNull(vk_sms_purchase_problem(1000, '2026-02-30', '', '', '2026-12-03'));
        $this->assertNotNull(vk_sms_purchase_problem(1000, '2026-12-03', "ref\nrm", '', '2026-12-03'));
        $this->assertNotNull(vk_sms_purchase_problem(1000, '2026-12-03', str_repeat('x', 101), '', '2026-12-03'));

        // The first purchase starts the count; later ones and reversals only move the total.
        $s = vk_sms_after_purchase(vk_sms_parse(null), 1000, '2026-12-03 10:00:00');
        $this->assertSame(1000, $s['bought']);
        $this->assertSame('2026-12-03 10:00:00', $s['count_from']);
        $s = vk_sms_after_purchase($s, 2000, '2026-12-20 10:00:00');
        $s = vk_sms_after_purchase($s, -2000, '2026-12-21 10:00:00');
        $this->assertSame(1000, $s['bought']);
        $this->assertSame('2026-12-03 10:00:00', $s['count_from']);
        $this->assertSame($s, vk_sms_parse(vk_sms_encode($s)), 'survives the registry');
    }

    public function testNothingIsSentWithoutTokenSenderIdOrWhenOff(): void
    {
        $this->assertStringContainsString('server', vk_sms_check($this->approved(), false, 0, 1)['reason']);
        $this->assertStringContainsString('Sender ID', vk_sms_check(vk_sms_parse(null), true, 0, 1)['reason']);
        $this->assertStringContainsString('turned off', vk_sms_check($this->approved(['enabled' => false]), true, 0, 1)['reason']);
    }

    public function testAGroupsRequestReachesThePanelOnce(): void
    {
        $req = '{"name":"pamoja","reason":"Our group","at":"2026-12-02 10:00:00","by":3}';
        $new = vk_sms_take_request(vk_sms_parse(null), $req);
        $this->assertSame('requested', $new['status']);
        $this->assertSame('PAMOJA', $new['requested_name']);
        $this->assertSame('2026-12-02 10:00:00', $new['requested_at']);
        $this->assertNull(vk_sms_take_request($new, $req), 'already carried');
        // Approved: the same request is not raised again; a newer one is.
        $approved = array_merge($new, ['status' => 'approved', 'sender_id' => 'PAMOJA']);
        $this->assertNull(vk_sms_take_request($approved, $req));
        $again = vk_sms_take_request($approved, '{"name":"PAMOJA2","at":"2026-12-05 09:00:00"}');
        $this->assertSame('requested', $again['status']);
        $this->assertSame('PAMOJA', $again['sender_id'], 'the approved name keeps working meanwhile');
        $this->assertNull(vk_sms_take_request(vk_sms_parse(null), '{"name":"bad;name","at":"x"}'));
        $this->assertNull(vk_sms_take_request(vk_sms_parse(null), null));
    }

    public function testReferencesFindTheGroup(): void
    {
        $this->assertSame('ukuu-123', vk_sms_reference('ukuu', 123));
        $this->assertSame(['ukuu', 123], vk_sms_parse_reference('ukuu-123'));
        $this->assertSame(['wise-wallet', 7], vk_sms_parse_reference('wise-wallet-7'));
        $this->assertNull(vk_sms_parse_reference('order-abc'));
        $this->assertNull(vk_sms_parse_reference(null));
    }

    public function testNextSmsAnswersAreReadPerNumber(): void
    {
        $json = json_decode('{"messages":[
            {"to":"255712345678","status":{"groupId":18,"groupName":"PENDING","id":51,"name":"ENROUTE (SENT)"},"messageId":7391827364512378881,"smsCount":1,"price":20},
            {"to":"255754000111","status":{"groupId":5,"groupName":"REJECTED","id":6,"name":"REJECTED_DESTINATION","description":"Bad number"}},
            {"to":"255754000222","status":{"groupId":18,"groupName":"PENDING","name":"FAILED_NOT_ENOUGH_CREDITS"}}
        ]}', true, 512, JSON_BIGINT_AS_STRING);
        $r = vk_nextsms_results($json);
        $this->assertTrue($r['255712345678']['ok']);
        $this->assertSame('7391827364512378881', $r['255712345678']['message_id'], 'the 64-bit id is kept exactly');
        $this->assertFalse($r['255754000111']['ok']);
        $this->assertStringContainsString('REJECTED', $r['255754000111']['error']);
        $this->assertFalse($r['255754000222']['ok'], 'no credit is a failure');
        $this->assertSame([], vk_nextsms_results(null));
    }

    public function testThePanelSettingsTravelAsASafeCommand(): void
    {
        $this->assertSame('enabled:on,price:15', vk_sms_spec(true, 15.0));
        $this->assertSame(['enabled' => false, 'price' => 12.5], vk_sms_spec_parse('enabled:off,price:12.5'));
        $this->assertSame(['enabled' => true, 'price' => 15.0], vk_sms_spec_parse('enabled:on,limit:1000,price:15'), 'a limit from an old request is ignored');
        $this->assertIsString(vk_sms_spec_parse('enabled:on'));
        $this->assertIsString(vk_sms_spec_parse('enabled:on,price:-1'));

        $this->assertContains('sms', vk_req_actions());
        $this->assertSame([], vk_req_validate('sms', 'ukuu', ['op' => 'approve', 'name' => 'UKUUMSAKUZI']));
        $this->assertNotSame([], vk_req_validate('sms', 'ukuu', ['op' => 'approve', 'name' => 'x;rm -rf']));
        $this->assertSame([], vk_req_validate('sms', 'ukuu', ['op' => 'settings', 'enabled' => true, 'price' => 15]));
        $this->assertNotSame([], vk_req_validate('sms', 'ukuu', ['op' => 'settings', 'enabled' => true, 'price' => -1]));
        $this->assertNotSame([], vk_req_validate('sms', 'ukuu', ['op' => 'reject', 'note' => '']));
        $this->assertNotSame([], vk_req_validate('sms', 'ukuu', ['op' => 'other']));
        $this->assertSame(['--sms=ukuu', '--approve=UKUUMSAKUZI'], vk_req_command_args('sms', 'ukuu', ['op' => 'approve', 'name' => 'ukuumsakuzi']));
        $this->assertSame(['--sms=ukuu', '--set=enabled:on,price:15'],
            vk_req_command_args('sms', 'ukuu', ['op' => 'settings', 'enabled' => true, 'limit' => 1000, 'price' => 15]));
        $this->assertSame(['--sms=ukuu', '--reject=Name taken'], vk_req_command_args('sms', 'ukuu', ['op' => 'reject', 'note' => ' Name taken ']));
    }

    public function testAPurchaseOrCorrectionFromThePanelBecomesOneCommand(): void
    {
        $today = date('Y-m-d');
        $buy = ['op' => 'buy', 'sms' => 1000, 'date' => $today, 'ref' => 'MPESA123', 'note' => 'Opening credit', 'by' => 'jabir'];
        $this->assertSame([], vk_req_validate('sms', 'ukuu', $buy));
        $this->assertSame(['--sms=ukuu', '--buy=1000', '--date=' . $today, '--ref=MPESA123', '--note=Opening credit', '--by=jabir'],
            vk_req_command_args('sms', 'ukuu', $buy));
        $this->assertSame(['--sms=ukuu', '--buy=500', '--date=' . $today],
            vk_req_command_args('sms', 'ukuu', ['op' => 'buy', 'sms' => 500, 'date' => $today, 'ref' => '', 'note' => '', 'by' => '']));
        $this->assertNotSame([], vk_req_validate('sms', 'ukuu', ['sms' => -1] + $buy));
        $this->assertNotSame([], vk_req_validate('sms', 'ukuu', ['by' => 'x; rm'] + $buy));

        $rev = ['op' => 'reverse', 'id' => 12, 'note' => 'Recorded twice', 'by' => 'jabir'];
        $this->assertSame([], vk_req_validate('sms', 'ukuu', $rev));
        $this->assertSame(['--sms=ukuu', '--reverse=12', '--note=Recorded twice', '--by=jabir'], vk_req_command_args('sms', 'ukuu', $rev));
        $this->assertNotSame([], vk_req_validate('sms', 'ukuu', ['note' => ''] + $rev), 'a reason is required');
        $this->assertNotSame([], vk_req_validate('sms', 'ukuu', ['id' => 0] + $rev));
    }

    public function testThePurchaseIsOneTransactionAndAReversalHappensOnce(): void
    {
        $src = self::src('bin/provision_tenant.php');
        $this->assertStringContainsString("SELECT sms FROM tenants WHERE id = ? FOR UPDATE", $src);
        $this->assertStringContainsString('$amount = round($n * $sms[\'price\'], 2);', $src, 'the amount is SMS x price');
        $this->assertStringContainsString('purchase $id is already reversed', $src);
        $this->assertStringContainsString('$reg->rollBack();', $src);
        $sql = self::src('database/control/add_sms_purchases.sql');
        $this->assertStringContainsString('UNIQUE KEY uq_sms_purchases_reverses (reverses_id)', $sql);
        $this->assertStringContainsString("GRANT SELECT, INSERT ON vikundi_control.sms_purchases         TO 'vikundi_prov'@'localhost';", $sql);
        $this->assertStringNotContainsString('UPDATE, DELETE ON vikundi_control.sms_purchases', $sql, 'purchases are never changed or deleted');
        $this->assertStringContainsString("GRANT SELECT ON vikundi_control.sms_purchases TO 'vikundi_admin'@'localhost';", $sql);
        $this->assertStringContainsString("'add_sms_purchases.php',", self::src('database/migrate.php'));
    }

    public function testTheSyncCopiesPurchasesAndSentCounts(): void
    {
        $sync = self::src('bin/sms_sync.php');
        $this->assertStringContainsString('INSERT INTO sms_balance (tenant_id, sent)', $sync);
        $this->assertStringContainsString('vk_sms_sent_since($db, $sms[\'count_from\'])', $sync);
        $this->assertStringContainsString('INSERT IGNORE INTO sms_purchases', $sync);
        $this->assertStringContainsString("TABLE_NAME IN ('sms_purchases', 'sms_balance')", $sync, 'quiet until the SQL is run');
    }

    // ── wiring ────────────────────────────────────────────────────────────────

    public function testEverySenderGoesThroughTheBalance(): void
    {
        $helper = self::src('includes/sms_helper.php');
        $this->assertStringContainsString("if (isset(\$cfg['platform'])) {", $helper);
        $this->assertStringContainsString("\$check = vk_sms_check(\$plat, !empty(\$cfg['has_gateway']), vk_sms_balance(\$pdo, \$plat)['left'],", $helper);
        // One send at a time per group, from the check to the last log row.
        $lockAt = strpos($helper, "'SELECT GET_LOCK('");
        $this->assertIsInt($lockAt);
        $this->assertLessThan(strpos($helper, '$check = vk_sms_check($plat,'), $lockAt, 'locked before the check');
        $this->assertStringContainsString("RELEASE_LOCK(", $helper);
        $this->assertStringContainsString("vk_sms_balance(\$pdo, \$plat)['left'], 0);", self::src('includes/sms_reminders.php'));
        $this->assertLessThan(strpos($helper, 'vk_nextsms_send('), strpos($helper, 'if (!$check[\'ok\']) {'), 'checked before anything is sent');
        foreach (['api/sms_center.php', 'api/v1/sms.php', 'actions/send_meeting_reminder.php'] as $f) {
            $this->assertStringContainsString('sms_send_bulk(', self::src($f), $f);
        }
    }

    public function testTheTokenNeverReachesAGroupOrTheBrowser(): void
    {
        $this->assertStringContainsString("getenv('VIKUNDI_SMS_CONFIG') ?: '/etc/vikundi/sms.php'", self::src('includes/sms_platform.php'));
        $page = self::src('app/constant/settings/sms_settings_platform.php');
        $this->assertStringNotContainsString("vk_sms_account()['token']", str_replace("(string) (vk_sms_account()['token'] ?? '') !== ''", '', $page), 'only whether a token is set');
        $this->assertStringContainsString("if (vk_sms_platform() !== null) {", self::src('api/sms/save_settings.php'), 'no gateway settings on the shared server');
        $this->assertFileDoesNotExist(self::$root . '/deploy/sms.php');
    }

    public function testOnlyLeadersRequestASenderIdWithAToken(): void
    {
        $api = self::src('api/sms/request_sender.php');
        $this->assertStringContainsString("require_once ROOT_DIR . '/includes/require_csrf.php';", $api);
        $this->assertStringContainsString("if (!isAdmin() && !canEdit('system_settings')) {", $api);
        $this->assertStringContainsString("REPLACE INTO group_settings (setting_key, setting_value, updated_at) VALUES ('sms_sender_request', ?, NOW())", $api);
    }

    public function testTheReminderScriptOnlyRunsFromTheServer(): void
    {
        $this->assertMatchesRegularExpression("/if \\(PHP_SAPI !== 'cli'\\) \\{\\s*http_response_code\\(404\\);\\s*exit;/", self::src('bin/sms_reminders.php'));
        $this->assertMatchesRegularExpression("/if \\(PHP_SAPI !== 'cli'\\) \\{\\s*http_response_code\\(404\\);\\s*exit;/", self::src('bin/sms_sync.php'));
    }

    public function testTheRegistryChangeAndGrants(): void
    {
        $sql = self::src('database/control/add_sms.sql');
        $this->assertStringContainsString('ALTER TABLE tenants ADD COLUMN sms JSON NULL AFTER features', $sql);
        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS sms_usage', $sql);
        $this->assertStringContainsString("GRANT SELECT ON vikundi_control.sms_usage   TO 'vikundi_admin'@'localhost';", $sql);
        $this->assertStringNotContainsString('INSERT ON vikundi_control.sms_usage   TO \'vikundi_admin\'', $sql, 'the panel only reads');
        $this->assertStringContainsString("'add_sms_platform_columns.php',", self::src('database/migrate.php'));
    }
}
