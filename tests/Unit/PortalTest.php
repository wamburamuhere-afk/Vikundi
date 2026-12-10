<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/portal.php';

/**
 * Central portal, Release 1: phone directory rules, signed single-use tickets and
 * the group-side /sso wiring (includes/portal.php, sso.php, bin/portal_sync.php).
 */
final class PortalTest extends TestCase
{
    private static array $kp;

    public static function setUpBeforeClass(): void
    {
        self::$kp = vk_portal_keypair();
    }

    public function testPhonesAreNormalisedToTanzanianMobiles(): void
    {
        $this->assertSame('255712345678', vk_portal_phone('0712 345 678'));
        $this->assertSame('255712345678', vk_portal_phone('+255-712-345-678'));
        $this->assertSame('255612345678', vk_portal_phone('612345678'));
        $this->assertSame('', vk_portal_phone('0222123456'), 'a landline is not a mobile');
        $this->assertSame('', vk_portal_phone('12345'));
        $this->assertSame('', vk_portal_phone(null));
    }

    public function testDirectoryLeavesOutPhonesSharedInsideOneGroup(): void
    {
        [$rows, $shared] = vk_portal_directory_rows([
            ['user_id' => 1, 'phone' => '0711000001', 'name' => 'Asha  Ali', 'role' => 'Member'],
            ['user_id' => 2, 'phone' => '0711000002', 'name' => 'Baraka', 'role' => 'Member'],
            ['user_id' => 3, 'phone' => '255711000002', 'name' => 'Baraka Mke', 'role' => 'Member'],
            ['user_id' => 4, 'phone' => '', 'name' => 'No Phone', 'role' => 'Member'],
            ['user_id' => 1, 'phone' => '0711000001', 'name' => 'Asha Ali', 'role' => 'Member'], // same login twice is not "shared"
        ]);
        $this->assertSame(['255711000001'], array_column($rows, 'phone'));
        $this->assertSame('Asha Ali', $rows[0]['name']);
        $this->assertSame(1, $rows[0]['user_id']);
        $this->assertSame(['255711000002'], $shared);
    }

    public function testATicketRoundTrips(): void
    {
        $t = vk_portal_ticket_make('ukuu', 42, '255711000001', self::$kp['private'], 1000);
        [$c, $why] = vk_portal_ticket_read($t, self::$kp['public'], 'ukuu', 1030);
        $this->assertNull($why);
        $this->assertSame(42, $c['uid']);
        $this->assertSame('255711000001', $c['ph']);
        $this->assertSame(1060, $c['exp']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $c['jti']);
    }

    public function testATicketForAnotherGroupIsRefused(): void
    {
        $t = vk_portal_ticket_make('ukuu', 42, '255711000001', self::$kp['private'], 1000);
        $this->assertSame('group', vk_portal_ticket_read($t, self::$kp['public'], 'marafikidaima', 1010)[1]);
    }

    public function testExpiredFutureAndOverlongTicketsAreRefused(): void
    {
        $t = vk_portal_ticket_make('ukuu', 42, '255711000001', self::$kp['private'], 1000);
        $this->assertSame('expired', vk_portal_ticket_read($t, self::$kp['public'], 'ukuu', 1061)[1]);
        $this->assertSame('future', vk_portal_ticket_read($t, self::$kp['public'], 'ukuu', 900)[1]);
        $this->assertNull(vk_portal_ticket_read(vk_portal_ticket_make('ukuu', 1, '255711000001', self::$kp['private'], 1000, 9999), self::$kp['public'], 'ukuu', 1100)[1],
            'a long ttl is capped at the maximum, not trusted');
    }

    public function testATamperedOrForeignSignedTicketIsRefused(): void
    {
        $t = vk_portal_ticket_make('ukuu', 42, '255711000001', self::$kp['private'], 1000);
        [$body, $sig] = explode('.', $t);
        $claims = json_decode(vk_portal_b64url_decode($body), true);
        $claims['uid'] = 1; // try to become user 1
        $forged = vk_portal_b64url(json_encode($claims)) . '.' . $sig;
        $this->assertSame('signature', vk_portal_ticket_read($forged, self::$kp['public'], 'ukuu', 1010)[1]);

        $other = vk_portal_keypair(); // e.g. a group trying to sign its own tickets
        $t2 = vk_portal_ticket_make('ukuu', 42, '255711000001', $other['private'], 1000);
        $this->assertSame('signature', vk_portal_ticket_read($t2, self::$kp['public'], 'ukuu', 1010)[1]);
    }

    public function testGarbageIsAFormatError(): void
    {
        foreach (['', 'abc', 'a.b.c', 'x.y', str_repeat('a', 2000) . '.b'] as $bad) {
            $this->assertSame('format', vk_portal_ticket_read($bad, self::$kp['public'], 'ukuu', 1000)[1], $bad);
        }
        $t = vk_portal_ticket_make('ukuu', 42, '255711000001', self::$kp['private'], 1000);
        $this->assertSame('format', vk_portal_ticket_read($t, 'not-a-key', 'ukuu', 1010)[1]);
    }

    public function testPublicKeyComesFromTheServerFileOrNothing(): void
    {
        $f = tempnam(sys_get_temp_dir(), 'vkp');
        file_put_contents($f, "<?php return ['public_key' => '" . self::$kp['public'] . "'];");
        putenv("VIKUNDI_PORTAL_CONFIG=$f");
        $this->assertSame(self::$kp['public'], vk_portal_public_key());
        file_put_contents($f, "<?php return ['public_key' => 'short'];");
        $this->assertSame('', vk_portal_public_key());
        putenv('VIKUNDI_PORTAL_CONFIG=/nonexistent/portal.php');
        $this->assertSame('', vk_portal_public_key());
        putenv('VIKUNDI_PORTAL_CONFIG');
        unlink($f);
    }

    public function testRefusalMessagesNeverShowTheTechnicalReason(): void
    {
        foreach (['signature', 'group', 'format', 'too_long'] as $r) {
            $this->assertStringContainsString('jina la mtumiaji', vk_portal_sso_message($r, true));
        }
        $this->assertStringContainsString('kimeshatumika', vk_portal_sso_message('used', true));
        $this->assertStringContainsString('not active', vk_portal_sso_message('account', false));
    }

    public function testSsoPageWiring(): void
    {
        $root = __DIR__ . '/../..';
        $sso = file_get_contents("$root/sso.php");
        $this->assertStringContainsString('vk_tenant_current()', $sso, 'only on the shared server');
        $this->assertStringContainsString("(string) \$tenant['subdomain']", $sso, 'audience = this group');
        $claim = strpos($sso, 'vk_portal_claim_jti(');
        $userQ = strpos($sso, 'SELECT * FROM users');
        $this->assertNotFalse($claim);
        $this->assertLessThan($userQ, $claim, 'the ticket is used up before anything else is checked');
        $this->assertStringContainsString("status = 'active'", $sso);
        $this->assertStringContainsString("vk_portal_phone(\$user['phone'] ?? '') !== \$claims['ph']", $sso);
        $this->assertStringContainsString("vk_login_establish(\$pdo, \$user, 'portal')", $sso);
        $this->assertStringContainsString("'sso' => ROOT_DIR . '/sso.php'", file_get_contents("$root/roots.php"));
        $this->assertStringContainsString('add_portal_sso.php', file_get_contents("$root/database/migrate.php"));
    }

    public function testRegistryAndWorkerWiring(): void
    {
        $root = __DIR__ . '/../..';
        $sql = file_get_contents("$root/database/control/add_portal.sql");
        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS portal_directory', $sql);
        $this->assertStringContainsString("TO 'vikundi_prov'@'localhost'", $sql);
        $this->assertStringNotContainsString('vikundi_admin', $sql, 'the panel gets nothing new');

        $sync = file_get_contents("$root/bin/portal_sync.php");
        $this->assertStringContainsString("\$prov['user']", $sync, 'writes the registry as the provisioner');
        $this->assertStringContainsString("WHERE u.status = 'active'", $sync);
        $this->assertStringContainsString('vk_portal_directory_rows(', $sync);
        $this->assertStringContainsString("PHP_SAPI !== 'cli'", $sync);

        $keys = file_get_contents("$root/bin/portal_keys.php");
        $this->assertStringContainsString('already exists', $keys, 'never overwrites the keys');
        $this->assertStringContainsString('0600', $keys);
        $this->assertFileExists("$root/deploy/systemd/vikundi-portal-sync.timer");
    }
}
