<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The app API catching up with the web (2026-12): group features, expense
 * categories and Makato, pending-only edits, batch contribution approval,
 * meeting attendees and documents, SMS audiences and balance.
 *
 * Pure helpers are called; endpoints are checked structurally (gates, rules)
 * because they need a database.
 */
class AppApiCatchupTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../';

    public static function setUpBeforeClass(): void
    {
        require_once self::ROOT . 'includes/api_expenses.php';
        require_once self::ROOT . 'includes/api_death_expenses.php';
        require_once self::ROOT . 'includes/api_meetings.php';
        require_once self::ROOT . 'includes/features.php';
    }

    private static function code(string $rel): string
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

    private static function leader(): array
    {
        $all = ['view' => true, 'create' => true, 'edit' => true, 'delete' => true, 'review' => true, 'approve' => true];
        return ['user_id' => 7, 'role_id' => 3, 'user' => ['user_role' => 'Secretary'],
                'permissions' => ['expenses' => $all, 'death_expenses' => $all]];
    }

    // ── 1. features ──────────────────────────────────────────────────────────

    public function testFeaturesEndpointAndMeReturnTheGroupFeatures(): void
    {
        $this->assertStringContainsString("'features' => vk_features_current()", self::code('api/v1/features.php'));
        $this->assertStringContainsString("'features'    => vk_features_current()", self::code('api/v1/auth/me.php'));
        $this->assertStringContainsString('vk_api_require_auth()', self::code('api/v1/features.php'));
    }

    public function testAGroupWithNothingStoredHasEveryFeatureOn(): void
    {
        $this->assertSame(['shares' => true, 'dividends' => true, 'loans' => true], vk_features_parse(null));
        $off = vk_features_parse('{"loans": false, "shares": false, "dividends": false}');
        $this->assertSame(['shares' => false, 'dividends' => false, 'loans' => false], $off);
    }

    // ── 2. expenses ──────────────────────────────────────────────────────────

    public function testAnExpenseRowCarriesItsCategoryAndMakato(): void
    {
        $row = vk_api_expenses_row([
            'id' => 5, 'expense_date' => '2026-12-01', 'description' => 'AGM 2026', 'amount' => '60000',
            'status' => 'pending', 'member_id' => null, 'category_id' => 2, 'category_name' => 'Uniform',
            'subcategory_id' => 3, 'subcategory_name' => 'T-Shirt', 'charged_count' => 3, 'amount_each' => '20000',
        ]);
        $this->assertSame(['id' => 2, 'name' => 'Uniform'], $row['category']);
        $this->assertSame(['id' => 3, 'name' => 'T-Shirt'], $row['subcategory']);
        $this->assertSame('Uniform › T-Shirt', $row['category_label']);
        $this->assertTrue($row['charged_to_members']);
        $this->assertSame(3, $row['charged_count']);
        $this->assertSame(20000.0, $row['amount_each']);
        $this->assertSame(60000.0, $row['amount']);
    }

    public function testAPlainExpenseHasNoCategoryOrMakato(): void
    {
        $row = vk_api_expenses_row([
            'id' => 6, 'expense_date' => '2026-12-01', 'description' => 'Stationery', 'amount' => '5000',
            'status' => 'pending', 'member_id' => null,
        ]);
        $this->assertNull($row['category']);
        $this->assertNull($row['subcategory']);
        $this->assertSame('', $row['category_label']);
        $this->assertFalse($row['charged_to_members']);
        $this->assertNull($row['amount_each']);
    }

    public function testCategoryFilterMatchesCategoryOrSubcategory(): void
    {
        [$where, $params] = vk_api_expenses_filters(['category_id' => '4'], 'ge');
        $this->assertSame(['(ge.category_id = ? OR ge.subcategory_id = ?)'], $where);
        $this->assertSame([4, 4], $params);
    }

    public function testMemberFilterFindsMakatoLinesToo(): void
    {
        [$where, $params] = vk_api_expenses_filters(['member_id' => '9'], 'ge');
        $this->assertStringContainsString('general_expense_members', $where[0]);
        $this->assertSame([9, 9], $params);
    }

    public function testCreateFollowsTheWebCategoryAndMakatoRules(): void
    {
        $code = self::code('api/v1/expenses_create.php');
        $this->assertStringContainsString('vk_gec_pick(vk_gec_all($pdo)', $code);
        $this->assertStringContainsString("vk_gec_member_ids(\$body['member_ids'] ?? [])", $code);
        $this->assertStringContainsString('$amount = round($amountEach * count($chargeIds), 2);', $code);
        $this->assertStringContainsString('INSERT INTO general_expense_members', $code);
    }

    public function testCategoriesEndpointIsGatedAndActiveOnly(): void
    {
        $code = self::code('api/v1/expenses_categories.php');
        $this->assertStringContainsString("vk_api_require_permission(\$auth, 'view', 'expenses')", $code);
        $this->assertStringContainsString('vk_gec_tree(vk_gec_all($pdo), true)', $code);
    }

    public function testCondolenceEditIsPendingOnlyWithTheRambirambiDateRule(): void
    {
        $a = vk_api_death_actions(self::leader(), 'pending');
        $this->assertTrue($a['edit']);
        $this->assertFalse(vk_api_death_actions(self::leader(), 'reviewed')['edit']);
        $code = self::code('api/v1/condolences_detail.php');
        $this->assertStringContainsString("vk_api_require_permission(\$auth, 'edit', 'death_expenses')", $code);
        $this->assertStringContainsString("vk_expense_edit_check('death'", $code);
        $this->assertStringContainsString("WHERE id = ? AND status = 'pending'", $code);
    }

    public function testMakatoEditTakesTheAmountPerMember(): void
    {
        $code = self::code('api/v1/expenses_detail.php');
        $this->assertStringContainsString('$total = $lines > 0 ? round($values[\'amount\'] * $lines, 2) : $values[\'amount\'];', $code);
        $this->assertStringContainsString('UPDATE general_expense_members SET amount = ? WHERE expense_id = ?', $code);
    }

    public function testMemberStatementListsMakato(): void
    {
        $code = self::code('api/v1/member-statement_detail.php');
        $this->assertStringContainsString('vk_member_deduction_lines($pdo, $memberId)', $code);
        $this->assertStringContainsString("'deductions' => [", $code);
    }

    // ── 3. contributions in batches ──────────────────────────────────────────

    public function testBatchUsesTheSamePermissionsAndRulesAsTheWeb(): void
    {
        $code = self::code('api/v1/contributions_batch.php');
        $this->assertStringContainsString("vk_api_require_permission(\$auth, 'view', 'manage_contributions')", $code);
        $this->assertStringContainsString("vk_api_require_permission(\$auth, \$action, 'manage_contributions')", $code);
        $this->assertStringContainsString('cb_partition($action', $code);
        $this->assertStringContainsString('FOR UPDATE', $code);
        $this->assertStringContainsString('WHERE contribution_id = ? AND status = ?', $code);
        $this->assertStringContainsString('workflowCaptureSignature(', $code);
        // The action is checked against the known list before it becomes a permission name.
        $this->assertLessThan(
            strpos($code, "vk_api_require_permission(\$auth, \$action"),
            strpos($code, 'cb_actions()[$action]')
        );
    }

    // ── 4. meetings ──────────────────────────────────────────────────────────

    public function testAttendeesArePresentOnlyAlphabeticalAndNumbered(): void
    {
        $roster = [
            ['customer_id' => 1, 'name' => 'Zuberi Ali', 'att_status' => 'present'],
            ['customer_id' => 2, 'name' => 'Asha Musa', 'att_status' => 'absent'],
            ['customer_id' => 3, 'name' => 'Baraka Juma', 'att_status' => 'present'],
            ['customer_id' => 4, 'name' => '', 'att_status' => 'present'],
        ];
        $this->assertSame([
            ['no' => 1, 'member_id' => 4, 'name' => 'Member #4'],
            ['no' => 2, 'member_id' => 3, 'name' => 'Baraka Juma'],
            ['no' => 3, 'member_id' => 1, 'name' => 'Zuberi Ali'],
        ], vk_api_meetings_attendees($roster));
    }

    public function testAttendanceAcceptsTheWebsTickedOnlyWay(): void
    {
        $code = self::code('api/v1/meetings_attendance.php');
        $this->assertStringContainsString("array_key_exists('present_ids', \$body)", $code);
        $this->assertStringContainsString('vk_attendance_plan(', self::code('includes/api_meetings.php'));
    }

    public function testMeetingDocumentRowsNeverExposeTheFilePath(): void
    {
        $row = vk_api_meetings_document_row([
            'id' => 12, 'document_name' => 'Minutes', 'original_filename' => 'minutes.pdf',
            'file_type' => 'pdf', 'file_size' => 2048, 'uploaded_at' => '2026-12-01 10:00:00',
            'file_path' => 'uploads/document_library/mtg_x.pdf',
        ]);
        $this->assertArrayNotHasKey('file_path', $row);
        $this->assertSame('/api/v1/documents/12/download', $row['download_path']);
    }

    public function testMeetingDocumentUploadIsGatedAndChecked(): void
    {
        $code = self::code('api/v1/meetings_documents.php');
        $this->assertStringContainsString("vk_api_require_permission(\$auth, 'edit', 'meetings')", $code);
        $this->assertStringContainsString("\$allowed = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'gif'];", $code);
        $this->assertStringContainsString('10 * 1024 * 1024', $code);
        $this->assertStringContainsString('move_uploaded_file(', $code);
        $this->assertStringContainsString("'meeting', ?)", $code);
        $this->assertStringContainsString('vk_user_can_access_document(', self::code('includes/api_meetings.php'));
    }

    // ── 5. SMS ───────────────────────────────────────────────────────────────

    public function testSmsAudienceEndpointsAreLeadershipOnly(): void
    {
        foreach (['api/v1/sms_audience.php', 'api/v1/sms_balance.php', 'api/v1/sms.php'] as $f) {
            $this->assertStringContainsString('vk_api_comm_require_leader($auth', self::code($f), $f);
        }
    }

    public function testSmsSendTakesAnAudienceAndRefusesPlaceholders(): void
    {
        $code = self::code('api/v1/sms.php');
        $this->assertStringContainsString("vk_aud_members(\$pdo, \$audience)", $code);
        $this->assertStringContainsString('vk_aud_has_placeholder($message)', $code);
        $this->assertStringContainsString("'reason'       => \$r['reason'] ?? null", $code);
    }

    public function testAudiencePreviewOnlyAcceptsTheThreeGroups(): void
    {
        $code = self::code('api/v1/sms_audience.php');
        $this->assertStringContainsString("in_array(\$audience, ['all', 'owing', 'leaders'], true)", $code);
    }
}
