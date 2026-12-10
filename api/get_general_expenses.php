<?php
require_once __DIR__ . '/../includes/config.php';
// Audit SEC-003/004/005: this endpoint was reachable with no session at all.
require_once __DIR__ . '/../includes/require_auth.php';
require_once __DIR__ . '/../core/permissions.php';
requirePermissionJson('view', 'expenses');
global $pdo;

header('Content-Type: application/json');

$draw = $_GET['draw'] ?? 1;
$start = max(0, (int) ($_GET['start'] ?? 0));
$length = (int) ($_GET['length'] ?? 10);
if ($length <= 0) { $length = 10; }
$status = $_GET['status'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
// Scope: 'general' = whole-org only, 'member' = member-charged only, else all.
$scope = $_GET['scope'] ?? '';
// Optional: restrict to one particular member.
$member_id = ctype_digit((string)($_GET['member_id'] ?? '')) ? (int) $_GET['member_id'] : 0;

try {
    // Shared filter (everything except status) — applied to the list AND the
    // stat cards, so a member view shows that member's totals.
    $scopeWhere = "";
    $params = [];
    // An expense concerns a member either by the old single-member label (member_id)
    // or as one of the members it is charged to (general_expense_members, Makato).
    $hasLines = "EXISTS (SELECT 1 FROM general_expense_members gm WHERE gm.expense_id = ge.id)";
    $amountExpr = 'ge.amount';
    if ($member_id > 0) {
        $scopeWhere .= " AND (ge.member_id = :mid OR EXISTS (SELECT 1 FROM general_expense_members gm WHERE gm.expense_id = ge.id AND gm.member_id = :mid2))";
        $params['mid'] = $member_id;
        $params['mid2'] = $member_id;
        // A member's view counts only their own share of a shared expense.
        $amountExpr = "CASE WHEN ge.member_id = :mid3 THEN ge.amount
                            ELSE COALESCE((SELECT gm.amount FROM general_expense_members gm WHERE gm.expense_id = ge.id AND gm.member_id = :mid4), 0) END";
    } elseif ($scope === 'general') {
        $scopeWhere .= " AND ge.member_id IS NULL AND NOT $hasLines";
    } elseif ($scope === 'member') {
        $scopeWhere .= " AND (ge.member_id IS NOT NULL OR $hasLines)";
    }
    if ($date_from) {
        $scopeWhere .= " AND ge.expense_date >= :df";
        $params['df'] = $date_from;
    }
    if ($date_to) {
        $scopeWhere .= " AND ge.expense_date <= :dt";
        $params['dt'] = $date_to;
    }

    // Full WHERE for the list = shared filter + status.
    $listWhere = "WHERE 1=1" . $scopeWhere;
    $listParams = $params;
    if ($status) {
        $listWhere .= " AND ge.status = :status";
        $listParams['status'] = $status;
    }

    $recordsTotal = (int) $pdo->query("SELECT COUNT(*) FROM general_expenses")->fetchColumn();

    // Filtered count (respects every active filter) — needed for correct paging.
    $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM general_expenses ge $listWhere");
    $cntStmt->execute($listParams);
    $recordsFiltered = (int) $cntStmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT ge.*,
               TRIM(CONCAT_WS(' ', c.first_name, c.middle_name, c.last_name)) AS member_name,
               cat.name AS category_name, sub.name AS subcategory_name,
               (SELECT COUNT(*) FROM general_expense_members gm WHERE gm.expense_id = ge.id) AS member_count,
               (SELECT MAX(gm.amount) FROM general_expense_members gm WHERE gm.expense_id = ge.id) AS amount_each
          FROM general_expenses ge
          LEFT JOIN customers c ON ge.member_id = c.customer_id
          LEFT JOIN general_expense_categories cat ON cat.id = ge.category_id
          LEFT JOIN general_expense_categories sub ON sub.id = ge.subcategory_id
          $listWhere
         ORDER BY ge.created_at DESC
         LIMIT $start, $length
    ");
    $stmt->execute($listParams);
    $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Stats = total authorised expenses (approved OR paid; 'paid' is a substate
    // of approved). The user-driven list filter above still narrows by exact status.
    $statSql = function (string $extra) use ($scopeWhere, $amountExpr) {
        return "SELECT COALESCE(SUM($amountExpr),0) FROM general_expenses ge WHERE ge.status IN ('approved','paid')$scopeWhere$extra";
    };
    $statParams = $params + ($member_id > 0 ? ['mid3' => $member_id, 'mid4' => $member_id] : []);
    $stats = $pdo->prepare($statSql(""));
    $stats->execute($statParams);
    $totalExpenses = (float) $stats->fetchColumn();

    $monthStmt = $pdo->prepare($statSql(" AND MONTH(ge.expense_date) = MONTH(CURRENT_DATE) AND YEAR(ge.expense_date) = YEAR(CURRENT_DATE)"));
    $monthStmt->execute($statParams);
    $month = (float) $monthStmt->fetchColumn();

    $yearStmt = $pdo->prepare($statSql(" AND YEAR(ge.expense_date) = YEAR(CURRENT_DATE)"));
    $yearStmt->execute($statParams);
    $year = (float) $yearStmt->fetchColumn();

    echo json_encode([
        'draw' => intval($draw),
        'recordsTotal' => $recordsTotal,
        'recordsFiltered' => $recordsFiltered,
        'data' => $data,
        'totalExpenses' => $totalExpenses,
        'monthTotal' => $month,
        'yearTotal' => $year
    ]);
} catch (Exception $e) {
    error_log('get_general_expenses.php: ' . $e->getMessage()); // SEC-018
    echo json_encode(['error' => 'An unexpected error occurred. Please try again.']);
}
?>
