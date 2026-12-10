<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/portal.php';

/**
 * Central portal, Release 2: per-group access (off / leaders / all), password and
 * SMS-code rules, and the portal site's wiring (portal/, sso.php, sync, SQL).
 */
final class PortalSiteTest extends TestCase
{
    private static string $root;

    public static function setUpBeforeClass(): void
    {
        self::$root = dirname(__DIR__, 2);
    }

    private function src(string $f): string
    {
        return (string) file_get_contents(self::$root . '/' . $f);
    }

    public function testAccessModeDefaultsToOff(): void
    {
        $this->assertSame('off', vk_portal_access_mode(null));
        $this->assertSame('off', vk_portal_access_mode(['portal' => 'everyone']));
        $this->assertSame('leaders', vk_portal_access_mode(['portal' => 'leaders']));
        $this->assertSame('all', vk_portal_access_mode(['portal' => 'all']));
    }

    public function testLeadersOnlyLetsLeadersInAndAllLetsEveryoneIn(): void
    {
        $this->assertTrue(vk_portal_role_allowed('leaders', 'Chairperson'));
        $this->assertTrue(vk_portal_role_allowed('leaders', 'Treasurer'));
        $this->assertTrue(vk_portal_role_allowed('leaders', null, 'Admin'), 'no role row: falls back to user_role');
        $this->assertFalse(vk_portal_role_allowed('leaders', 'Member'));
        $this->assertFalse(vk_portal_role_allowed('leaders', ' member '));
        $this->assertFalse(vk_portal_role_allowed('leaders', '', ''));
        $this->assertTrue(vk_portal_role_allowed('all', 'Member'));
        $this->assertFalse(vk_portal_role_allowed('off', 'Chairperson'));
    }

    public function testFilterUsersFollowsTheMode(): void
    {
        $users = [['user_id' => 1, 'role' => 'Chairperson'], ['user_id' => 2, 'role' => 'Member']];
        $this->assertSame([1], array_column(vk_portal_filter_users($users, 'leaders'), 'user_id'));
        $this->assertSame([1, 2], array_column(vk_portal_filter_users($users, 'all'), 'user_id'));
        $this->assertSame([], vk_portal_filter_users($users, 'off'));
    }

    public function testPasswordRules(): void
    {
        $this->assertSame('short', vk_portal_password_problem('abc12'));
        $this->assertSame('weak', vk_portal_password_problem('123456'));
        $this->assertSame('weak', vk_portal_password_problem('aaaaaaa'));
        $this->assertSame('phone', vk_portal_password_problem('0712345678', '255712345678'));
        $this->assertSame('phone', vk_portal_password_problem('712345678', '255712345678'));
        $this->assertNull(vk_portal_password_problem('Kikundi2026', '255712345678'));
        $this->assertSame('long', vk_portal_password_problem(str_repeat('x', 73)));
        $this->assertStringContainsString('6', vk_portal_password_message('short'));
    }

    public function testCodeLimits(): void
    {
        $this->assertNull(vk_portal_code_limits(0, 0, 0, null));
        $this->assertSame('wait', vk_portal_code_limits(1, 1, 1, 30));
        $this->assertSame('phone_hour', vk_portal_code_limits(3, 3, 3, 600));
        $this->assertSame('phone_day', vk_portal_code_limits(1, 6, 1, 600));
        $this->assertSame('ip_hour', vk_portal_code_limits(0, 0, 15, null));
        $this->assertMatchesRegularExpression('/^\d{6}$/', vk_portal_new_code());
        $this->assertStringContainsString('123456', vk_portal_code_sms('123456', 'setup'));
        $this->assertStringContainsString('kubadilisha nenosiri', vk_portal_code_sms('123456', 'reset'));
    }

    public function testLockoutAfterFiveWrongPasswords(): void
    {
        $this->assertSame([1, null], vk_portal_after_failed_login(0, 1000));
        $this->assertSame([4, null], vk_portal_after_failed_login(3, 1000));
        $this->assertSame([0, 1900], vk_portal_after_failed_login(4, 1000));
        $this->assertSame('0712 *** 678', vk_portal_mask_phone('255712345678'));
    }

    public function testSsoReChecksTheGroupsSetting(): void
    {
        $sso = $this->src('sso.php');
        $this->assertStringContainsString('vk_portal_role_allowed(vk_portal_access_mode($tenant)', $sso);
        $this->assertStringContainsString("\$fail('not allowed'", $sso);
    }

    public function testSyncAppliesTheModeAfterJudgingSharedPhones(): void
    {
        $sync = $this->src('bin/portal_sync.php');
        $this->assertStringContainsString('vk_portal_access_mode($row)', $sync);
        $this->assertLessThan(strpos($sync, 'vk_portal_filter_users('), strpos($sync, 'vk_portal_directory_rows($users)'));
        $this->assertStringContainsString("\$mode === 'off' ? []", $sync);
        $prov = $this->src('bin/provision_tenant.php');
        $this->assertStringContainsString("isset(\$args['portal'])", $prov);
        $this->assertStringContainsString("server_audit(\$reg, 'portal access'", $prov);
    }

    public function testRegistrySqlGivesThePortalLoginOnlyWhatItNeeds(): void
    {
        $sql = $this->src('database/control/add_portal_site.sql');
        $this->assertStringContainsString("ENUM('off','leaders','all') NOT NULL DEFAULT 'off'", $sql);
        foreach (['portal_accounts', 'portal_codes', 'portal_audit'] as $t) {
            $this->assertStringContainsString("CREATE TABLE IF NOT EXISTS $t", $sql);
        }
        $this->assertStringContainsString("GRANT SELECT (id, subdomain, name, status, portal) ON vikundi_control.tenants TO 'vikundi_portal'", $sql);
        $this->assertStringNotContainsString('GRANT ALL', $sql);
        $this->assertStringNotContainsString('DELETE ON', $sql);
        $this->assertStringNotContainsString('provision_requests', $sql);
    }

    public function testPortalSiteSecurityBasics(): void
    {
        $boot = $this->src('portal/src/bootstrap.php');
        $this->assertStringContainsString("'httponly' => true", $boot);
        $this->assertStringContainsString("ini_set('session.use_strict_mode', '1')", $boot);
        $this->assertStringContainsString('session_regenerate_id(true)', $boot);
        $this->assertStringContainsString("frame-ancestors 'none'", $boot);
        $this->assertStringContainsString('hash_equals($_SESSION[\'csrf\']', $boot);
        $idx = $this->src('portal/public/index.php');
        $this->assertStringContainsString("if (\$method === 'POST') {\n    csrf_check();", $idx);

        $data = $this->src('portal/src/data.php');
        $this->assertStringContainsString('password_hash($code', $data, 'codes are stored hashed');
        $this->assertStringContainsString("attempts'] >= 5", $data);
        $this->assertStringContainsString("NOW() + INTERVAL 10 MINUTE", $data);
        $this->assertStringContainsString("t.portal <> 'off'", $data);
        $this->assertStringNotContainsString('echo $code', $data);

        $pages = $this->src('portal/src/pages.php');
        // /open only for a group that is in this person's own list.
        $this->assertStringContainsString("foreach (my_groups(\$me['phone']) as \$g)", $pages);
        $this->assertStringContainsString("'code_ok_at'] ?? 0) > 900", $pages, 'the code proves the phone for 15 minutes only');
    }

    public function testPortalIsNeverServedFromAGroupAddress(): void
    {
        $this->assertStringContainsString('RewriteRule ^portal(/|$) - [R=404,L]', $this->src('.htaccess'));
        $this->assertStringContainsString('Require all denied', $this->src('portal/.htaccess'));
        $conf = $this->src('deploy/apache/vikundi-portal.conf');
        $this->assertStringContainsString('DocumentRoot /srv/vikundi/app/portal/public', $conf);
        $this->assertStringContainsString('php_admin_value auto_prepend_file none', $conf);
        $this->assertContains('portal', vk_tenant_reserved_subdomains_for_test());
    }
}

function vk_tenant_reserved_subdomains_for_test(): array
{
    require_once dirname(__DIR__, 2) . '/includes/tenant.php';
    return vk_tenant_reserved_subdomains();
}
