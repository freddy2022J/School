<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/discipline_case_service.php';
require_once __DIR__ . '/discipline_warning_service.php';
require_once __DIR__ . '/discipline_suspension_service.php';
require_once __DIR__ . '/behavior_record_service.php';
require_once __DIR__ . '/discipline_followup_service.php';
require_once __DIR__ . '/parent_notification_service.php';

function get_discipline_dashboard_stats(mysqli $conn): array
{
    $stats = [
        'total_cases' => 0,
        'open_cases' => 0,
        'closed_cases' => 0,
        'warnings_issued' => 0,
        'active_suspensions' => 0,
        'students_under_followup' => 0,
        'positive_behavior_records' => 0,
        'todays_incidents' => 0,
        'pending_parent_meetings' => 0,
    ];

    $result = mysqli_query($conn, "SELECT
            COUNT(*) AS total,
            SUM(status IN ('open','under_review','action_taken')) AS open_cnt,
            SUM(status IN ('closed','archived')) AS closed_cnt,
            SUM(incident_date = CURDATE()) AS today_cnt
        FROM discipline_cases WHERE is_deleted = 0");
    if ($row = mysqli_fetch_assoc($result)) {
        $stats['total_cases'] = (int) $row['total'];
        $stats['open_cases'] = (int) $row['open_cnt'];
        $stats['closed_cases'] = (int) $row['closed_cnt'];
        $stats['todays_incidents'] = (int) $row['today_cnt'];
    }

    $result = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM discipline_warnings WHERE is_deleted = 0");
    $stats['warnings_issued'] = (int) (mysqli_fetch_assoc($result)['cnt'] ?? 0);

    $result = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM discipline_suspensions
        WHERE is_deleted = 0 AND status IN ('approved','active') AND CURDATE() BETWEEN start_date AND end_date");
    $stats['active_suspensions'] = (int) (mysqli_fetch_assoc($result)['cnt'] ?? 0);

    $result = mysqli_query($conn, "SELECT COUNT(DISTINCT student_id) AS cnt FROM discipline_followups WHERE is_deleted = 0 AND status IN ('open','reopened')");
    $stats['students_under_followup'] = (int) (mysqli_fetch_assoc($result)['cnt'] ?? 0);

    $result = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM behavior_records WHERE is_deleted = 0 AND status = 'active'");
    $stats['positive_behavior_records'] = (int) (mysqli_fetch_assoc($result)['cnt'] ?? 0);

    $result = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM discipline_suspensions WHERE is_deleted = 0 AND status = 'pending' AND parent_meeting_required = 1");
    $stats['pending_parent_meetings'] = (int) (mysqli_fetch_assoc($result)['cnt'] ?? 0);

    return $stats;
}

function get_discipline_recent_activity(mysqli $conn, int $limit = 10): array
{
    $limit = max(1, min(50, $limit));
    $sql = "SELECT al.action, al.created_at, u.full_name
            FROM audit_logs al
            LEFT JOIN users u ON u.id = al.user_id
            WHERE al.action LIKE 'DISCIPLINE%' OR al.action LIKE 'BEHAVIOR%'
            ORDER BY al.id DESC LIMIT $limit";
    $result = mysqli_query($conn, $sql);
    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = [
                'actor' => $row['full_name'] ?? 'System',
                'action' => (string) $row['action'],
                'created_at' => (string) $row['created_at'],
            ];
        }
    }

    return $rows;
}

function get_case_report(mysqli $conn, array $filters): array
{
    return get_discipline_cases($conn, $filters, 1, 5000)['items'];
}

function get_warning_report(mysqli $conn, array $filters): array
{
    return get_discipline_warnings($conn, $filters, 1, 5000)['items'];
}

function get_suspension_report(mysqli $conn, array $filters): array
{
    return get_discipline_suspensions($conn, $filters, 1, 5000)['items'];
}

function get_behavior_report(mysqli $conn, array $filters): array
{
    return get_behavior_records($conn, $filters, 1, 5000)['items'];
}

function get_followup_report(mysqli $conn, array $filters): array
{
    return get_discipline_followups($conn, $filters, 1, 5000)['items'];
}

function get_parent_notification_report(mysqli $conn, array $filters): array
{
    return get_parent_notifications($conn, $filters, 1, 5000)['items'];
}

// Per-student case/warning/suspension/behavior counts, optionally scoped to a class.
function get_student_discipline_report(mysqli $conn, array $filters): array
{
    $classId = (int) ($filters['class_id'] ?? 0);

    $sql = "SELECT s.id, s.admission_number, s.first_name, s.middle_name, s.last_name, c.name AS class_name,
                (SELECT COUNT(*) FROM discipline_cases dc WHERE dc.student_id = s.id AND dc.is_deleted = 0) AS case_count,
                (SELECT COUNT(*) FROM discipline_warnings dw WHERE dw.student_id = s.id AND dw.is_deleted = 0) AS warning_count,
                (SELECT COUNT(*) FROM discipline_suspensions ds WHERE ds.student_id = s.id AND ds.is_deleted = 0) AS suspension_count,
                (SELECT COUNT(*) FROM behavior_records br WHERE br.student_id = s.id AND br.is_deleted = 0 AND br.status = 'active') AS behavior_count
            FROM students s
            JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
            LEFT JOIN classes c ON c.id = e.class_id
            WHERE s.is_deleted = 0" . ($classId > 0 ? ' AND e.class_id = ?' : '') . '
            HAVING case_count > 0 OR warning_count > 0 OR suspension_count > 0 OR behavior_count > 0
            ORDER BY case_count DESC, warning_count DESC';

    $stmt = mysqli_prepare($conn, $sql);
    if ($classId > 0) {
        mysqli_stmt_bind_param($stmt, 'i', $classId);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = [
                'student_id' => (int) $row['id'],
                'admission_number' => $row['admission_number'],
                'full_name' => trim($row['first_name'] . ' ' . ($row['middle_name'] ?? '') . ' ' . $row['last_name']),
                'class_name' => $row['class_name'],
                'case_count' => (int) $row['case_count'],
                'warning_count' => (int) $row['warning_count'],
                'suspension_count' => (int) $row['suspension_count'],
                'behavior_count' => (int) $row['behavior_count'],
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_class_discipline_report(mysqli $conn, array $filters): array
{
    $sql = "SELECT c.name AS class_name, COUNT(dc.id) AS case_count
            FROM discipline_cases dc
            JOIN students s ON s.id = dc.student_id
            LEFT JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
            LEFT JOIN classes c ON c.id = e.class_id
            WHERE dc.is_deleted = 0
            GROUP BY c.id, c.name
            ORDER BY case_count DESC";
    $result = mysqli_query($conn, $sql);
    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[($row['class_name'] ?? 'Unassigned')] = (int) $row['case_count'];
        }
    }

    return $rows;
}

function get_department_discipline_report(mysqli $conn): array
{
    $sql = "SELECT COALESCE(d.name, 'Unassigned') AS department_name, COUNT(dc.id) AS case_count
            FROM discipline_cases dc
            JOIN students s ON s.id = dc.student_id
            LEFT JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
            LEFT JOIN classes c ON c.id = e.class_id
            LEFT JOIN departments d ON d.id = c.department_id
            WHERE dc.is_deleted = 0
            GROUP BY d.id, d.name
            ORDER BY case_count DESC";
    $result = mysqli_query($conn, $sql);
    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[$row['department_name']] = (int) $row['case_count'];
        }
    }

    return $rows;
}

function get_cases_by_category(mysqli $conn): array
{
    $sql = "SELECT dcat.name, COUNT(*) AS cnt FROM discipline_cases dc
            JOIN discipline_categories dcat ON dcat.id = dc.category_id
            WHERE dc.is_deleted = 0 GROUP BY dcat.id, dcat.name ORDER BY cnt DESC";
    $result = mysqli_query($conn, $sql);
    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[$row['name']] = (int) $row['cnt'];
        }
    }

    return $rows;
}

function get_cases_by_severity(mysqli $conn): array
{
    $sql = "SELECT severity, COUNT(*) AS cnt FROM discipline_cases WHERE is_deleted = 0 GROUP BY severity";
    $result = mysqli_query($conn, $sql);
    $rows = ['low' => 0, 'medium' => 0, 'high' => 0, 'critical' => 0];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[$row['severity']] = (int) $row['cnt'];
        }
    }

    return $rows;
}

function get_monthly_case_trend(mysqli $conn): array
{
    $sql = "SELECT DATE_FORMAT(incident_date, '%Y-%m') AS month, COUNT(*) AS cnt
            FROM discipline_cases WHERE is_deleted = 0 AND incident_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
            GROUP BY month ORDER BY month ASC";
    $result = mysqli_query($conn, $sql);
    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[$row['month']] = (int) $row['cnt'];
        }
    }

    return $rows;
}

// Students with 3+ discipline cases -- the spec's "Repeat Offenders" analytic.
function get_repeat_offenders(mysqli $conn, int $minCases = 3): array
{
    $sql = "SELECT s.id, s.admission_number, s.first_name, s.middle_name, s.last_name, c.name AS class_name, COUNT(dc.id) AS case_count
            FROM discipline_cases dc
            JOIN students s ON s.id = dc.student_id
            LEFT JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
            LEFT JOIN classes c ON c.id = e.class_id
            WHERE dc.is_deleted = 0
            GROUP BY s.id
            HAVING case_count >= ?
            ORDER BY case_count DESC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $minCases);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = [
                'student_id' => (int) $row['id'],
                'admission_number' => $row['admission_number'],
                'full_name' => trim($row['first_name'] . ' ' . ($row['middle_name'] ?? '') . ' ' . $row['last_name']),
                'class_name' => $row['class_name'],
                'case_count' => (int) $row['case_count'],
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_behavior_statistics(mysqli $conn): array
{
    $sql = "SELECT bc.name, COUNT(*) AS cnt FROM behavior_records br
            JOIN behavior_categories bc ON bc.id = br.category_id
            WHERE br.is_deleted = 0 AND br.status = 'active'
            GROUP BY bc.id, bc.name ORDER BY cnt DESC";
    $result = mysqli_query($conn, $sql);
    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[$row['name']] = (int) $row['cnt'];
        }
    }

    return $rows;
}

function get_school_discipline_summary(mysqli $conn): array
{
    return [
        'by_category' => get_cases_by_category($conn),
        'by_severity' => get_cases_by_severity($conn),
        'by_class' => get_class_discipline_report($conn),
        'by_department' => get_department_discipline_report($conn),
        'monthly_trend' => get_monthly_case_trend($conn),
        'repeat_offenders' => get_repeat_offenders($conn),
        'behavior_statistics' => get_behavior_statistics($conn),
    ];
}
