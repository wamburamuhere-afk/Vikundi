<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/portal.php';

/**
 * Central portal for the mobile app: the portal's JSON API (portal/src/api.php)
 * and the groups' POST /api/v1/auth/portal ticket exchange.
 * The full flow was driven against local portal + group servers (sessions.md).
 */
final class PortalAppApiTest extends TestCase
{
    private function src(string $f): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $f);
    }

    public function testTokensAreRandomPrefixedAndStoredOnlyAsHashes(): void
    {
        $a = vk_portal_api_new_token();
        $b = vk_portal_api_new_token();
        $this->assertNotSame($a, $b);
        $this->assertMatchesRegularExpression('/^vkp_[A-Za-z0-9_-]{43}$/', $a);
        $this->assertSame(hash('sha256', $a), vk_portal_api_token_hash($a));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', vk_portal_api_token_hash($a));

        $api = $this->src('portal/src/api.php');
        $this->assertStringContainsString('vk_portal_api_token_hash($token), $phone', $api, 'insert stores the hash');
        $this->assertStringNotContainsString('error_log($token', $api);
        $this->assertStringNotContainsString("'token_hash' =>", $api, 'the hash is never sent back');
    }

    public function testSessionExpiryIsThirtyDaysIdleAndNinetyDaysAtMost(): void
    {
        $day = 86400;
        $created = 1_000_000;
        $this->assertSame($created + 30 * $day, vk_portal_api_session_expiry($created, $created));
        $this->assertSame($created + 50 * $day, vk_portal_api_session_expiry($created, $created + 20 * $day));
        $this->assertSame($created + 90 * $day, vk_portal_api_session_expiry($created, $created + 80 * $day));

        $api = $this->src('portal/src/api.php');
        $this->assertStringContainsString("t.revoked_at IS NULL AND t.expires_at > NOW()", $api);
        $this->assertStringContainsString('$now >= $created + 90 * 86400', $api);
        $this->assertStringContainsString("t.kind = 'session'", $api, 'a setup token is not a sign-in');
    }

    public function testLanguageIsEnglishUnlessSwahiliIsAsked(): void
    {
        $this->assertSame('en', vk_portal_api_lang(null, null));
        $this->assertSame('en', vk_portal_api_lang(null, 'en-GB,en;q=0.9'));
        $this->assertSame('sw', vk_portal_api_lang(null, 'sw-TZ,sw;q=0.9'));
        $this->assertSame('sw', vk_portal_api_lang('sw', 'en'));
        $this->assertSame('en', vk_portal_api_lang('en', 'sw'));
        $this->assertSame('en', vk_portal_api_lang('fr', 'swedish-ish'));
    }

    public function testGroupEntryCarriesTheGroupApiAddress(): void
    {
        $row = ['tenant_id' => '3', 'subdomain' => 'ukuu', 'group_name' => 'UKUU Msakuzi', 'name' => 'Test Leader', 'role' => 'Chairperson', 'user_id' => 9];
        $g = vk_portal_api_group($row, 'vikundi.bjptechnologies.co.tz');
        $this->assertSame([
            'tenant_id' => 3,
            'subdomain' => 'ukuu',
            'group_name' => 'UKUU Msakuzi',
            'member_name' => 'Test Leader',
            'role' => 'Chairperson',
            'base_url' => 'https://ukuu.vikundi.bjptechnologies.co.tz/api/v1',
        ], $g);
        $this->assertArrayNotHasKey('user_id', $g, 'the group user id stays inside the signed ticket');
        $this->assertSame('http://127.0.0.1:8767/api/v1', vk_portal_group_base_url('ukuu', 'x', 'http://127.0.0.1:8767/'));
    }

    public function testEveryErrorCodeHasWords(): void
    {
        $data = $this->src('portal/src/data.php');
        $api = $this->src('portal/src/api.php');
        preg_match_all("/return '([a-z_]+)';|return \\[null, '([a-z_]+)'|\\? '([a-z_]+)' : '([a-z_]+)'/", $data, $m);
        preg_match_all("/api_fail\\(\\d+, '([a-z_]+)'(?:\\)|, \\\$n\\))/", $api, $n);
        $codes = array_unique(array_filter(array_merge($m[1], $m[2], $m[3], $m[4], $n[1])));
        $this->assertGreaterThan(12, count($codes));
        preg_match('/function portal_message.*?\n}\n/s', $data, $fn);
        foreach ($codes as $code) {
            $this->assertStringContainsString("'$code' =>", $fn[0], "portal_message() has no words for '$code'");
        }
    }

    public function testApiKeepsTheWebsiteRules(): void
    {
        $api = $this->src('portal/src/api.php');
        // Same limits and checks as the web pages, through the same functions.
        $this->assertStringContainsString("ip_count('phone_lookup', 15) >= 30", $api);
        $this->assertStringContainsString("ip_count('login_failed', 15) >= 20", $api);
        $this->assertStringContainsString('send_code($phone', $api);
        $this->assertStringContainsString('check_code($phone', $api);
        $this->assertStringContainsString('check_password($phone', $api);
        $this->assertStringContainsString('vk_portal_password_problem($pw, $phone)', $api);
        // No SMS to a number that is not in a group.
        $this->assertMatchesRegularExpression('/function api_group_phone.*?if \(!my_groups\(\$phone\)\)/s', $api);
        // A setup token works once, and is used up before the password is saved.
        $this->assertMatchesRegularExpression('/SET revoked_at = NOW\(\), last_used_at = NOW\(\) WHERE id = \? AND revoked_at IS NULL.*?rowCount\(\) !== 1.*?save_password/s', $api);
        // Opening a group only from this person's own list.
        $this->assertMatchesRegularExpression('/function api_open.*?foreach \(my_groups\(\$me\[\'phone\'\]\) as \$g\)/s', $api);
        // A new password signs every app session out (also when set on the website).
        $this->assertMatchesRegularExpression('/function save_password.*?revoke_app_tokens\(/s', $this->src('portal/src/data.php'));
    }

    public function testApiRunsWithoutTheWebSession(): void
    {
        $idx = $this->src('portal/public/index.php');
        $api = strpos($idx, "require_once __DIR__ . '/../src/api.php'");
        $boot = strpos($idx, "require_once __DIR__ . '/../src/bootstrap.php'");
        $this->assertNotFalse($api);
        $this->assertNotFalse($boot);
        $this->assertLessThan($boot, $api, 'the API answers before any session or cookie is started');
        $this->assertStringNotContainsString('session_start', $this->src('portal/src/core.php'));
        $this->assertStringNotContainsString('session_start', $this->src('portal/src/api.php'));
    }

    public function testGroupExchangeChecksLikeTheWebLogin(): void
    {
        $ep = $this->src('api/v1/auth/portal.php');
        $this->assertStringContainsString("vk_api_require_method(['POST'])", $ep);
        $this->assertStringContainsString("vk_api_error(404, 'not_found'", $ep, 'no portal on a single site');
        $this->assertStringContainsString("vk_portal_ticket_read(\$ticket, \$publicKey, (string) \$tenant['subdomain'])", $ep);
        $claim = strpos($ep, 'vk_portal_claim_jti(');
        $user = strpos($ep, 'SELECT u.*, r.role_name AS portal_role');
        $this->assertLessThan($user, $claim, 'single use is recorded before anything else');
        $this->assertStringContainsString("u.status = 'active'", $ep);
        $this->assertStringContainsString("vk_portal_phone(\$user['phone'] ?? '') !== \$claims['ph']", $ep);
        $this->assertStringContainsString('vk_portal_role_allowed(vk_portal_access_mode($tenant)', $ep);
        $this->assertStringContainsString('vk_api_issue_refresh_token($pdo, $userId', $ep);
        $this->assertStringContainsString("logFailedLogin('portal app'", $ep);
    }

    public function testSqlGivesThePortalOnlyWhatItNeeds(): void
    {
        $sql = $this->src('database/control/add_portal_api.sql');
        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS portal_api_tokens', $sql);
        $this->assertStringContainsString('token_hash    CHAR(64)', $sql);
        $this->assertStringContainsString("GRANT SELECT, INSERT, UPDATE ON vikundi_control.portal_api_tokens TO 'vikundi_portal'@'localhost';", $sql);
        $this->assertStringNotContainsString('DELETE', $sql);
        $this->assertStringNotContainsString('GRANT ALL', $sql);
    }
}
