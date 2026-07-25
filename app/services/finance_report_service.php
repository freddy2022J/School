<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/academic_service.php';
require_once __DIR__ . '/payment_service.php';
require_once __DIR__ . '/expense_service.php';
require_once __DIR__ . '/requisition_service.php';

function get_finance_dashboard_stats(mysqli $conn): array
{
    $stats = [
        'total_expected_fees' => 0.0,
        'total_paid' => 0.0,
        'total_balance' => 0.0,
        'todays_collection' => 0.0,
        'monthly_collection' => 0.0,
        'pending_fee_lines' => 0,
        'total_expenses_month' => 0.0,
        'pending_requisitions' => 0,
        'current_term' => get_current_term($conn),
    ];

    $currentTerm = $stats['current_term'];
    if ($currentTerm !== null) {
        $termId = (int) $currentTerm['id'];
        $sql = 'SELECT
                COALESCE(SUM(sf.amount), 0) AS required,
                COALESCE(SUM((SELECT COALESCE(SUM(p.amount), 0) FROM payments p WHERE p.student_fee_id = sf.id AND p.status = "completed")), 0) AS paid,
                SUM(CASE WHEN sf.status IN ("pending", "partial") THEN 1 ELSE 0 END) AS pending_lines
                FROM student_fees sf WHERE sf.term_id = ? AND sf.is_deleted = 0';
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, 'i', $termId);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        $required = (float) ($row['required'] ?? 0);
        $paid = (float) ($row['paid'] ?? 0);
        $stats['total_expected_fees'] = round($required, 2);
        $stats['total_paid'] = round($paid, 2);
        $stats['total_balance'] = round($required - $paid, 2);
        $stats['pending_fee_lines'] = (int) ($row['pending_lines'] ?? 0);
    }

    $result = mysqli_query($conn, 'SELECT COALESCE(SUM(amount), 0) AS total FROM payments WHERE payment_date = CURDATE() AND status = "completed"');
    $stats['todays_collection'] = round((float) (mysqli_fetch_assoc($result)['total'] ?? 0), 2);

    $result = mysqli_query($conn, 'SELECT COALESCE(SUM(amount), 0) AS total FROM payments WHERE YEAR(payment_date) = YEAR(CURDATE()) AND MONTH(payment_date) = MONTH(CURDATE()) AND status = "completed"');
    $stats['monthly_collection'] = round((float) (mysqli_fetch_assoc($result)['total'] ?? 0), 2);

    $result = mysqli_query($conn, 'SELECT COALESCE(SUM(amount), 0) AS total FROM expenses WHERE YEAR(expense_date) = YEAR(CURDATE()) AND MONTH(expense_date) = MONTH(CURDATE()) AND status = "active"');
    $stats['total_expenses_month'] = round((float) (mysqli_fetch_assoc($result)['total'] ?? 0), 2);

    $result = mysqli_query($conn, 'SELECT COUNT(*) AS cnt FROM requisitions WHERE status = "pending" AND is_deleted = 0');
    $stats['pending_requisitions'] = (int) (mysqli_fetch_assoc($result)['cnt'] ?? 0);

    return $stats;
}

// Per-student required/paid/balance for a term, optionally scoped to one class.
function get_student_fee_report(mysqli $conn, array $filters): array
{
    $termId = (int) ($filters['term_id'] ?? 0);
    if ($termId <= 0) {
        return [];
    }

    $classId = (int) ($filters['class_id'] ?? 0);
    $onlyOutstanding = !empty($filters['only_outstanding']);

    $sql = 'SELECT s.id, s.admission_number, s.first_name, s.middle_name, s.last_name, c.name AS class_name,
                COALESCE(SUM(sf.amount), 0) AS total_required,
                COALESCE(SUM((SELECT COALESCE(SUM(p.amount), 0) FROM payments p WHERE p.student_fee_id = sf.id AND p.status = "completed")), 0) AS total_paid
            FROM students s
            JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
            LEFT JOIN classes c ON c.id = e.class_id
            LEFT JOIN student_fees sf ON sf.student_id = s.id AND sf.term_id = ? AND sf.is_deleted = 0
            WHERE s.is_deleted = 0';
    $types = 'i';
    $params = [$termId];

    if ($classId > 0) {
        $sql .= ' AND e.class_id = ?';
        $types .= 'i';
        $params[] = $classId;
    }

    $sql .= ' GROUP BY s.id ORDER BY s.first_name ASC';

    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $required = (float) $row['total_required'];
            $paid = (float) $row['total_paid'];
            $balance = round($required - $paid, 2);

            if ($onlyOutstanding && $balance <= 0) {
                continue;
            }

            $rows[] = [
                'student_id' => (int) $row['id'],
                'admission_number' => $row['admission_number'],
                'full_name' => trim($row['first_name'] . ' ' . ($row['middle_name'] ?? '') . ' ' . $row['last_name']),
                'class_name' => $row['class_name'],
                'total_required' => round($required, 2),
                'total_paid' => round($paid, 2),
                'balance' => $balance,
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_outstanding_balance_report(mysqli $conn, array $filters): array
{
    $rows = get_student_fee_report($conn, array_merge($filters, ['only_outstanding' => true]));
    usort($rows, fn ($a, $b) => $b['balance'] <=> $a['balance']);

    return $rows;
}

function get_payment_report(mysqli $conn, array $filters): array
{
    $result = get_payments($conn, $filters, 1, 5000);
    return $result['items'];
}

function get_expense_report(mysqli $conn, array $filters): array
{
    $expenseFilters = $filters;
    $expenseFilters['status'] = $expenseFilters['status'] ?? 'active';
    $result = get_expenses($conn, $expenseFilters, 1, 5000);

    return $result['items'];
}

function get_expense_report_summary(mysqli $conn, array $filters): array
{
    $rows = get_expense_report($conn, $filters);
    $total = 0.0;
    $byCategory = [];
    $byMonth = [];

    foreach ($rows as $row) {
        $total += $row['amount'];
        $byCategory[$row['category_name']] = ($byCategory[$row['category_name']] ?? 0) + $row['amount'];
        $month = substr($row['expense_date'], 0, 7);
        $byMonth[$month] = ($byMonth[$month] ?? 0) + $row['amount'];
    }

    arsort($byCategory);
    ksort($byMonth);

    return [
        'total' => round($total, 2),
        'by_category' => $byCategory,
        'highest_category' => empty($byCategory) ? null : array_key_first($byCategory),
        'trend' => $byMonth,
    ];
}

function get_income_report(mysqli $conn, array $filters): array
{
    $incomeFilters = $filters;
    $incomeFilters['status'] = 'completed';
    $rows = get_payment_report($conn, $incomeFilters);

    $total = 0.0;
    $byCategory = [];
    $byMethod = [];

    foreach ($rows as $row) {
        $total += $row['amount'];
        $byCategory[$row['fee_category_name']] = ($byCategory[$row['fee_category_name']] ?? 0) + $row['amount'];
        $byMethod[$row['payment_method_name']] = ($byMethod[$row['payment_method_name']] ?? 0) + $row['amount'];
    }

    arsort($byCategory);

    return [
        'total' => round($total, 2),
        'by_category' => $byCategory,
        'by_method' => $byMethod,
        'payments' => $rows,
    ];
}

function get_requisition_report(mysqli $conn, array $filters): array
{
    $result = get_requisitions($conn, $filters, 1, 5000);
    $rows = $result['items'];

    $byStatus = [];
    $byDepartment = [];
    $totalEstimated = 0.0;

    foreach ($rows as $row) {
        $byStatus[$row['status']] = ($byStatus[$row['status']] ?? 0) + 1;
        $dept = $row['department_name'] ?? 'Unassigned';
        $byDepartment[$dept] = ($byDepartment[$dept] ?? 0) + 1;
        $totalEstimated += $row['total_estimated_cost'];
    }

    return [
        'requisitions' => $rows,
        'by_status' => $byStatus,
        'by_department' => $byDepartment,
        'total_estimated_cost' => round($totalEstimated, 2),
    ];
}

// Simple income - expense net summary, no double-entry accounting -- matches
// the module's "avoid unnecessary accounting complexity" mandate.
function get_financial_summary(mysqli $conn, array $filters): array
{
    $income = get_income_report($conn, $filters);
    $expenseSummary = get_expense_report_summary($conn, $filters);
    $outstanding = get_outstanding_balance_report($conn, $filters);

    $totalOutstanding = array_sum(array_column($outstanding, 'balance'));

    return [
        'total_income' => $income['total'],
        'total_expenses' => $expenseSummary['total'],
        'net' => round($income['total'] - $expenseSummary['total'], 2),
        'total_outstanding' => round($totalOutstanding, 2),
        'income_by_category' => $income['by_category'],
        'expense_by_category' => $expenseSummary['by_category'],
    ];
}
