<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * A Treasurer opening a member's profile (View or Edit from the members list)
 * was sent back to the dashboard: profile.php checked a fixed role-name list
 * that left the Treasurer out.
 *
 * The rule now: leadership (Admin, Chairperson, Secretary, Treasurer) may VIEW
 * any member's full profile; EDITING stays with the "edit members" permission,
 * so a group can make its Treasurer view-only by unticking Edit on Members.
 */
class TreasurerViewMembersTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../';

    public static function setUpBeforeClass(): void
    {
        require_once self::ROOT . 'core/permissions.php';
    }

    protected function setUp(): void
    {
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    private function viewOnlyTreasurer(): void
    {
        $_SESSION['role_id'] = 9; // not the seeded id: the name must carry it
        $_SESSION['role'] = 'Treasurer';
        $_SESSION['permissions'] = [
            'customers' => ['view' => true, 'create' => false, 'edit' => false, 'delete' => false],
        ];
    }

    public function testTreasurerIsLeadershipByName(): void
    {
        $_SESSION['role'] = 'Treasurer';
        $this->assertTrue(isLeadership());
    }

    public function testTreasurerIsLeadershipBySeededId(): void
    {
        $_SESSION['role_id'] = 4;
        $this->assertTrue(isLeadership());
    }

    public function testSwahiliTreasurerNameIsLeadership(): void
    {
        $_SESSION['user_role'] = 'Mweka Hazina';
        $this->assertTrue(isLeadership());
    }

    public function testSecretaryAndChairpersonAreLeadership(): void
    {
        $_SESSION['role'] = 'Secretary';
        $this->assertTrue(isLeadership());
        $_SESSION = ['role_id' => 2];
        $this->assertTrue(isLeadership());
    }

    public function testMemberIsNotLeadership(): void
    {
        $_SESSION['role_id'] = 13;
        $_SESSION['role'] = 'Member';
        $this->assertFalse(isLeadership());
        $this->assertFalse(canViewOtherProfiles());
        $this->assertFalse(canSeeMemberSensitiveData(false));
    }

    public function testViewOnlyTreasurerCanViewButNotEdit(): void
    {
        $this->viewOnlyTreasurer();
        $this->assertTrue(canViewOtherProfiles());
        $this->assertTrue(canSeeMemberSensitiveData(false));
        $this->assertFalse(canEdit('customers'));
    }

    public function testAnyoneWithEditMembersMayOpenProfiles(): void
    {
        $_SESSION['role_id'] = 20;
        $_SESSION['role'] = 'Custom Role';
        $_SESSION['permissions'] = [
            'customers' => ['view' => true, 'create' => false, 'edit' => true, 'delete' => false],
        ];
        $this->assertTrue(canViewOtherProfiles());
    }

    private function codeOnly(string $rel): string
    {
        $src = (string) file_get_contents(self::ROOT . $rel);
        $out = '';
        foreach (token_get_all($src) as $t) {
            if (is_array($t) && in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $out .= is_array($t) ? $t[1] : $t;
        }
        return $out;
    }

    public function testProfilePageNoLongerUsesAFixedRoleList(): void
    {
        $code = $this->codeOnly('app/constant/profile/profile.php');
        $this->assertStringNotContainsString('$viongozi_roles', $code);
        $this->assertStringContainsString('!canViewOtherProfiles()', $code);
        // Editing is still tied to the edit-members permission.
        $this->assertStringContainsString("\$can_edit_profile = isAdmin() || canEdit('customers');", $code);
    }

    public function testMobileApiLetsLeadershipSeeFullMemberData(): void
    {
        foreach (['api/v1/members.php', 'api/v1/members_detail.php', 'api/v1/members_dormant.php'] as $f) {
            $this->assertStringContainsString('vk_role_is_leadership(', $this->codeOnly($f), $f);
        }
        // Editing through the API still needs the permission.
        $this->assertStringContainsString(
            "vk_api_require_permission(\$auth, 'edit', 'customers');",
            $this->codeOnly('api/v1/members_update.php')
        );
    }
}
