<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/portal.php';

/**
 * Central portal, Release 3: the "Badili kikundi" menu item that takes someone who
 * came in through the portal back to their group list, and HEAD on the portal site.
 */
final class PortalSwitchGroupTest extends TestCase
{
    private function src(string $f): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $f);
    }

    public function testSwitchUrlIsThePortalGroupListOnTheBaseDomain(): void
    {
        $this->assertSame(
            'https://vikundi.bjptechnologies.co.tz/groups',
            vk_portal_switch_url(['subdomain' => 'ukuu'], 'ukuu.vikundi.bjptechnologies.co.tz')
        );
        $this->assertSame(
            'https://vikundi.example.test/groups',
            vk_portal_switch_url(['subdomain' => 'Demo'], 'DEMO.vikundi.example.test:443')
        );
    }

    public function testSwitchUrlIsHiddenOutsideAGroupOrOnAnOddHost(): void
    {
        $this->assertNull(vk_portal_switch_url(null, 'ukuu.vikundi.bjptechnologies.co.tz'));
        $this->assertNull(vk_portal_switch_url(['subdomain' => ''], 'vikundi.bjptechnologies.co.tz'));
        $this->assertNull(vk_portal_switch_url(['subdomain' => 'ukuu'], 'pamoja.vikundi.bjptechnologies.co.tz'));
        $this->assertNull(vk_portal_switch_url(['subdomain' => 'ukuu'], 'ukuu.'));
        $this->assertNull(vk_portal_switch_url(['subdomain' => 'ukuu'], 'ukuu.localhost'));
        $this->assertNull(vk_portal_switch_url(['subdomain' => 'ukuu'], 'ukuu.evil.com/"><script>'));
    }

    public function testMenuItemOnlyForPortalLogins(): void
    {
        $h = $this->src('header.php');
        $this->assertStringContainsString("require_once __DIR__ . '/includes/portal.php'", $h);
        $this->assertStringContainsString("!empty(\$_SESSION['via_portal'])", $h);
        $this->assertStringContainsString('vk_portal_switch_url(', $h);
        $this->assertStringContainsString('htmlspecialchars($vkSwitchUrl)', $h);
        $this->assertStringContainsString("'Badili Kikundi' : 'Switch Group'", $h);
        // The flag is only set by a portal login.
        $this->assertStringContainsString("if (\$via === 'portal') {", $this->src('includes/login_session.php'));
    }

    public function testPortalAnswersHeadLikeGet(): void
    {
        $this->assertMatchesRegularExpression("/if \\(\\\$method === 'HEAD'\\) \\{\\s*\\\$method = 'GET';/", $this->src('portal/public/index.php'));
    }
}
