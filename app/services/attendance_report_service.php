<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';

// Per-student attendance history/summary already exists in
// attendance_service.php (get_daily_register, get_student_attendance_history,
// get_student_attendance_summary, get_todays_attendance_percent). This file
// adds the class/department/school-wide aggregate views that don't exist
// yet, reusing the same counts_towards_percentage-weighted average.

function get_attendance_percent_for_range(mysqli $conn, string $dateFrom, string $dateTo, ?int $classId = null): array
{
    $where = ["ses.session_date BETWEEN ? AND ?", "ses.is_deleted = 0", "ses.status IN ('submitted','locked')"];
    $params = [$dateFrom, $dateTo];
    $types = 'ss';
    if ($classId !== null) {
        $where[] = 'ses.class_id = ?';
        $params[] = $classId;
        $types .= 'i';
    }

    $sql = 'SELECT COUNT(DISTINCT ses.id) AS sessions_marked,
                ROUND(AVG(CASE WHEN st.counts_towards_percentage IS NOT NULL THEN st.counts_towards_percentage END), 2) AS attendance_percent
            FROM attendance_sessions ses
            JOIN student_attendance sa ON sa.session_id = ses.id AND sa.is_deleted = 0
            JOIN attendance_statuses st ON st.id = sa.status_id
            WHERE ' . implode(' AND ', $where);
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return [
        'percent' => isset($row['attendance_percent']) && $row['attendance_percent'] !== null ? (float) $row['attendance_percent'] : null,
        'sessions_marked' => (int) ($row['sessions_marked'] ?? 0),
    ];
}

function get_class_attendance_report(mysqli $conn, string $dateFrom, string $dateTo): array
{
    $sql = "SELECT c.id, c.name, ROUND(AVG(CASE WHEN st.counts_towards_percentage IS NOT NULL THEN st.counts_towards_percentage END), 2) AS attendance_percent
            FROM attendance_sessions ses
            JOIN classes c ON c.id = ses.class_id
            JOIN student_attendance sa ON sa.session_id = ses.id AND sa.is_deleted = 0
            JOIN attendance_statuses st ON st.id = sa.status_id
            WHERE ses.session_date BETWEEN ? AND ? AND ses.is_deleted = 0 AND ses.status IN ('submitted','locked')
            GROUP BY c.id, c.name ORDER BY attendance_percent DESC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ss', $dateFrom, $dateTo);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = ['class_name' => $row['name'], 'attendance_percent' => $row['attendance_percent'] !== null ? (float) $row['attendance_percent'] : null];
    }

    return $rows;
}

function get_department_attendance_report(mysqli $conn, string $dateFrom, string $dateTo): array
{
    $sql = "SELECT d.name, ROUND(AVG(CASE WHEN st.counts_towards_percentage IS NOT NULL THEN st.counts_towards_percentage END), 2) AS attendance_percent
            FROM attendance_sessions ses
            JOIN classes c ON c.id = ses.class_id
            JOIN departments d ON d.id = c.department_id
            JOIN student_attendance sa ON sa.session_id = ses.id AND sa.is_deleted = 0
            JOIN attendance_statuses st ON st.id = sa.status_id
            WHERE ses.session_date BETWEEN ? AND ? AND ses.is_deleted = 0 AND ses.status IN ('submitted','locked')
            GROUP BY d.id, d.name ORDER BY attendance_percent DESC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ss', $dateFrom, $dateTo);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = ['department_name' => $row['name'], 'attendance_percent' => $row['attendance_percent'] !== null ? (float) $row['attendance_percent'] : null];
    }

    return $rows;
}

function get_best_worst_attendance_class(mysqli $conn, string $dateFrom, string $dateTo): array
{
    $classes = get_class_attendance_report($conn, $dateFrom, $dateTo);
    $classes = array_filter($classes, fn ($c) => $c['attendance_percent'] !== null);
    if (empty($classes)) {
        return ['best' => null, 'worst' => null];
    }
    $classes = array_values($classes);
    usort($classes, fn ($a, $b) => $b['attendance_percent'] <=> $a['attendance_percent']);

    return ['best' => $classes[0], 'worst' => $classes[count($classes) - 1]];
}

function get_attendance_trend(mysqli $conn, string $dateFrom, string $dateTo): array
{
    $sql = "SELECT DATE_FORMAT(ses.session_date, '%Y-%m') AS month_label,
                ROUND(AVG(CASE WHEN st.counts_towards_percentage IS NOT NULL THEN st.counts_towards_percentage END), 2) AS attendance_percent
            FROM attendance_sessions ses
            JOIN student_attendance sa ON sa.session_id = ses.id AND sa.is_deleted = 0
            JOIN attendance_statuses st ON st.id = sa.status_id
            WHERE ses.session_date BETWEEN ? AND ? AND ses.is_deleted = 0 AND ses.status IN ('submitted','locked')
            GROUP BY month_label ORDER BY month_label";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ss', $dateFrom, $dateTo);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[$row['month_label']] = $row['attendance_percent'] !== null ? (float) $row['attendance_percent'] : null;
    }

    return $rows;
}

function get_late_arrival_report(mysqli $conn, string $dateFrom, string $dateTo): array
{
    return get_status_report($conn, $dateFrom, $dateTo, 'L');
}

function get_absence_report(mysqli $conn, string $dateFrom, string $dateTo): array
{
    return get_status_report($conn, $dateFrom, $dateTo, 'A');
}

function get_status_report(mysqli $conn, string $dateFrom, string $dateTo, string $shortCode): array
{
    $sql = "SELECT s.admission_number, s.first_name, s.last_name, c.name AS class_name, ses.session_date
            FROM student_attendance sa
            JOIN attendance_statuses st ON st.id = sa.status_id AND st.short_code = ?
            JOIN attendance_sessions ses ON ses.id = sa.session_id
            JOIN students s ON s.id = sa.student_id
            JOIN classes c ON c.id = ses.class_id
            WHERE ses.session_date BETWEEN ? AND ? AND sa.is_deleted = 0 AND ses.is_deleted = 0
            ORDER BY ses.session_date DESC LIMIT 5000";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'sss', $shortCode, $dateFrom, $dateTo);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = [
            'admission_number' => $row['admission_number'],
            'full_name' => trim($row['first_name'] . ' ' . $row['last_name']),
            'class_name' => $row['class_name'],
            'session_date' => $row['session_date'],
        ];
    }
    mysqli_stmt_close($stmt);

    return $rows;
}
