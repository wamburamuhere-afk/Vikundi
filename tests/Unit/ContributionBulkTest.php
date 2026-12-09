<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Batch review / approve of contributions (includes/contribution_bulk.php,
 * api/bulk_contribution_workflow.php, the Pending Approvals table). UKUU's leaders
 * asked for it (2026-12) after a full M-Koba upload left thousands of payments to
 * review and approve one by one. The two steps stay; only the clicking is batched.
 */
final class ContributionBulkTest extends TestCase
{
    private static string $root;

    public static function setUpBeforeClass(): void
    {
        self::$root = dirname(__DIR__, 2);
        require_once self::$root . '/includes/contribution_bulk.php';
    }

    private static function src(string $rel): string
    {
        return (string) file_get_contents(self::$root . '/' . $rel);
    }

    public function testTheTwoStepsStayAsTheyAre(): void
    {
        $this->assertSame([
            'review'  => ['from' => 'pending',  'to' => 'reviewed', 'by' => 'reviewed'],
            'approve' => ['from' => 'reviewed', 'to' => 'approved', 'by' => 'approved'],
        ], cb_actions(), 'no step from pending straight to approved');
    }

    public function testIdsAreCleanedAndCapped(): void
    {
        $this->assertSame([5, 7, 9], cb_parse_ids(['5', ' 7', '5', 'x', '-3', '0', '9', '1.5']));
        $this->assertSame([3, 4], cb_parse_ids('3,4'));
        $this->assertNull(cb_parse_ids([]));
        $this->assertNull(cb_parse_ids(['abc']));
        $this->assertNull(cb_parse_ids(range(1, 4), 3), 'more than one request may carry');
        $this->assertCount(200, cb_parse_ids(range(1, 200)));
        $this->assertNull(cb_parse_ids(range(1, 201)));
    }

    public function testOnlyRowsAtTheRightStepMove(): void
    {
        $rows = [
            ['contribution_id' => 1, 'status' => 'pending',  'amount' => '5000'],
            ['contribution_id' => 2, 'status' => 'reviewed', 'amount' => '10000'],
            ['contribution_id' => 3, 'status' => 'approved', 'amount' => '5000'],
            ['contribution_id' => 4, 'status' => 'pending',  'amount' => '2500.50'],
        ];
        $review = cb_partition('review', $rows, [1, 2, 3, 4, 99]);
        $this->assertSame([1, 4], $review['move']);
        $this->assertSame(7500.5, $review['amount']);
        $this->assertSame(['reviewed' => 1, 'approved' => 1, 'not found' => 1], $review['skipped']);

        $approve = cb_partition('approve', $rows, [1, 2, 3, 4]);
        $this->assertSame([2], $approve['move']);
        $this->assertSame(['pending' => 2, 'approved' => 1], $approve['skipped']);

        $this->assertSame([], cb_partition('delete', $rows, [1])['move'], 'unknown action moves nothing');
    }

    public function testTheEndpointKeepsTheSameRulesAsOneAtATime(): void
    {
        $api = self::src('api/bulk_contribution_workflow.php');
        $this->assertStringContainsString("require_once __DIR__ . '/../includes/require_csrf.php';", $api);
        $this->assertStringContainsString("\$action === 'review' ? canReview('manage_contributions') : canApprove('manage_contributions')", $api);
        $this->assertStringContainsString('FOR UPDATE', $api, 'rows locked before deciding');
        $this->assertStringContainsString('WHERE contribution_id = ? AND status = ?', $api, 'never moves a row twice');
        $this->assertStringContainsString("workflowCaptureSignature(\$pdo, 'contribution', \$id, \$step['to']", $api, 'a signature record per payment');
        $this->assertStringContainsString("'CONTRIB#BATCH'", $api, 'one audit line per batch');
        $this->assertLessThan(strpos($api, '$pdo->commit();'), strpos($api, 'logActivity('));
        $this->assertStringContainsString("'api/bulk_contribution_workflow' => API_DIR . '/bulk_contribution_workflow.php'", self::src('roots.php'));
    }

    public function testThePageSelectsAcrossPagesAndSendsChunks(): void
    {
        $page = self::src('app/bms/customer/manage_contributions.php');
        $this->assertStringContainsString("table().rows({ search: 'applied' })", $page, 'select all = every row matching the search');
        $this->assertStringContainsString("const CHUNK = <?= (int) cb_max_batch() ?>;", $page);
        $this->assertStringContainsString("headers: { 'X-CSRF-Token': token }", $page);
        $this->assertStringContainsString("run('review', rowsAt('pending'))", $page);
        $this->assertStringContainsString("run('approve', rowsAt('reviewed'))", $page);
        $this->assertStringContainsString('Total: <b>TSh ', $page, 'the confirmation shows the amount');
        $this->assertStringContainsString('<?php if ($can_review || $can_approve): ?>', $page, 'members never see the batch bar');
    }

    public function testPendingApprovalsShowsMoreThanFiveRowsAndLetsTheLeaderPick(): void
    {
        // UKUU (2026-12): the table showed only 5 rows a page, too few after a full upload.
        $page = self::src('app/bms/customer/manage_contributions.php');
        $init = substr($page, strpos($page, "$('#pendingTable').DataTable({"), 2000);
        $this->assertStringContainsString('"pageLength": 25,', $init);
        $this->assertStringContainsString('"lengthMenu": [[10, 25, 50, 100, -1], [10, 25, 50, 100, isSw ? \'Zote\' : \'All\']]', $init);
        $this->assertStringContainsString('"dom": \'lrtip\'', $init, 'the rows picker and the "Showing x of y" line are shown');
        $this->assertStringContainsString("appendTo('#pending-length-container')", $init);
        $this->assertStringNotContainsString('"pageLength": 5,', $page);
    }
}
