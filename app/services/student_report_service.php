<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';

// Student List itself reuses student_service.php's existing get_students()
// (search/gender/status/class filters already built) -- this file only
// adds the lifecycle/demographic reports that don't exist anywhere yet.

function get_student_report_dashboard_stats(mysqli $conn): array
{
    $stats = [
        'total_students' => 0, 'male_students' => 0, 'female_students' => 0,
        'active_students' => 0, 'graduated_students' => 0, 'transferred_students' => 0,
        'withdrawn_students' => 0, 'archived_students' => 0,
        'by_class' => [], 'by_stream' => [], 'by_department' => [],
    ];

    $result = mysqli_query($conn, "SELECT
            COUNT(*) AS total, SUM(gender = 'male') AS male, SUM(gender = 'female') AS female,
            SUM(status = 'active') AS active, SUM(status = 'graduated') AS graduated,
            SUM(status = 'transferred') AS transferred, SUM(status = 'withdrawn') AS withdrawn,
            SUM(status = 'archived') AS archived
        FROM students WHERE is_deleted = 0");
    if ($row = mysqli_fetch_assoc($result)) {
        $stats['total_students'] = (int) $row['total'];
        $stats['male_students'] = (int) $row['male'];
        $stats['female_students'] = (int) $row['female'];
        $stats['active_students'] = (int) $row['active'];
        $stats['graduated_students'] = (int) $row['graduated'];
        $stats['transferred_students'] = (int) $row['transferred'];
        $stats['withdrawn_students'] = (int) $row['withdrawn'];
        $stats['archived_students'] = (int) $row['archived'];
    }

    $result = mysqli_query($conn, "SELECT c.name, COUNT(*) AS cnt FROM student_enrollments e
        JOIN classes c ON c.id = e.class_id
        WHERE e.is_current = 1 AND e.is_deleted = 0
        GROUP BY c.id, c.name ORDER BY c.display_order");
    while ($row = mysqli_fetch_assoc($result)) {
        $stats['by_class'][$row['name']] = (int) $row['cnt'];
    }

    $result = mysqli_query($conn, "SELECT cs.name, COUNT(*) AS cnt FROM student_enrollments e
        JOIN class_streams cs ON cs.id = e.stream_id
        WHERE e.is_current = 1 AND e.is_deleted = 0
        GROUP BY cs.id, cs.name ORDER BY cs.name");
    while ($row = mysqli_fetch_assoc($result)) {
        $stats['by_stream'][$row['name']] = (int) $row['cnt'];
    }

    $result = mysqli_query($conn, "SELECT d.name, COUNT(DISTINCT e.student_id) AS cnt FROM student_enrollments e
        JOIN classes c ON c.id = e.class_id
        JOIN departments d ON d.id = c.department_id
        WHERE e.is_current = 1 AND e.is_deleted = 0
        GROUP BY d.id, d.name ORDER BY d.name");
    while ($row = mysqli_fetch_assoc($result)) {
        $stats['by_department'][$row['name']] = (int) $row['cnt'];
    }

    return $stats;
}

function get_admission_report(mysqli $conn, array $filters = []): array
{
    $where = ['1=1'];
    $params = [];
    $types = '';

    $status = (string) ($filters['status'] ?? '');
    if (in_array($status, ['pending', 'approved', 'rejected', 'waiting_list'], true)) {
        $where[] = 'admission_status = ?';
        $params[] = $status;
        $types .= 's';
    }
    $yearId = (int) ($filters['academic_year_id'] ?? 0);
    if ($yearId > 0) {
        $where[] = 'academic_year_id = ?';
        $params[] = $yearId;
        $types .= 'i';
    }

    $sql = 'SELECT admission_number, first_name, middle_name, last_name, gender, admission_date, admission_status
        FROM student_admissions WHERE ' . implode(' AND ', $where) . ' ORDER BY admission_date DESC LIMIT 5000';
    $stmt = mysqli_prepare($conn, $sql);
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = [
            'admission_number' => $row['admission_number'],
            'full_name' => trim($row['first_name'] . ' ' . ($row['middle_name'] ?? '') . ' ' . $row['last_name']),
            'gender' => ucfirst((string) $row['gender']),
            'admission_date' => $row['admission_date'],
            'admission_status' => ucfirst(str_replace('_', ' ', (string) $row['admission_status'])),
        ];
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_promotion_transfer_report(mysqli $conn, string $status): array
{
    $sql = "SELECT s.admission_number, s.first_name, s.last_name, c.name AS class_name, e.status, e.updated_at
        FROM student_enrollments e
        JOIN students s ON s.id = e.student_id
        JOIN classes c ON c.id = e.class_id
        WHERE e.status = ? AND e.is_deleted = 0
        ORDER BY e.updated_at DESC LIMIT 5000";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 's', $status);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = [
            'admission_number' => $row['admission_number'],
            'full_name' => trim($row['first_name'] . ' ' . $row['last_name']),
            'class_name' => $row['class_name'],
            'status' => ucfirst((string) $row['status']),
            'updated_at' => $row['updated_at'],
        ];
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_graduation_report(mysqli $conn): array
{
    $sql = "SELECT admission_number, first_name, last_name, updated_at FROM students
        WHERE status = 'graduated' AND is_deleted = 0 ORDER BY updated_at DESC LIMIT 5000";
    $result = mysqli_query($conn, $sql);
    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = ['admission_number' => $row['admission_number'], 'full_name' => trim($row['first_name'] . ' ' . $row['last_name']), 'updated_at' => $row['updated_at']];
    }

    return $rows;
}

function get_parent_linking_report(mysqli $conn): array
{
    $sql = "SELECT s.admission_number, s.first_name, s.last_name, COUNT(spr.id) AS parent_count
        FROM students s
        LEFT JOIN student_parent_relationships spr ON spr.student_id = s.id AND spr.is_deleted = 0
        WHERE s.is_deleted = 0 AND s.status = 'active'
        GROUP BY s.id, s.admission_number, s.first_name, s.last_name
        ORDER BY parent_count ASC, s.last_name ASC LIMIT 5000";
    $result = mysqli_query($conn, $sql);
    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = ['admission_number' => $row['admission_number'], 'full_name' => trim($row['first_name'] . ' ' . $row['last_name']), 'parent_count' => (int) $row['parent_count']];
    }

    return $rows;
}

function get_student_age_distribution(mysqli $conn): array
{
    $sql = "SELECT TIMESTAMPDIFF(YEAR, date_of_birth, CURDATE()) AS age, COUNT(*) AS cnt
        FROM students WHERE is_deleted = 0 AND status = 'active'
        GROUP BY age ORDER BY age";
    $result = mysqli_query($conn, $sql);
    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[(string) $row['age']] = (int) $row['cnt'];
    }

    return $rows;
}

function get_student_gender_distribution(mysqli $conn): array
{
    $result = mysqli_query($conn, "SELECT gender, COUNT(*) AS cnt FROM students WHERE is_deleted = 0 AND status = 'active' GROUP BY gender");
    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[ucfirst((string) $row['gender'])] = (int) $row['cnt'];
    }

    return $rows;
}

function get_student_enrollment_trend(mysqli $conn): array
{
    $sql = "SELECT ay.name AS year_name, COUNT(DISTINCT e.student_id) AS cnt
        FROM student_enrollments e
        JOIN academic_years ay ON ay.id = e.academic_year_id
        WHERE e.is_deleted = 0
        GROUP BY ay.id, ay.name ORDER BY ay.name";
    $result = mysqli_query($conn, $sql);
    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[$row['year_name']] = (int) $row['cnt'];
    }

    return $rows;
}

function get_student_history_report(mysqli $conn, int $studentId): array
{
    $stmt = mysqli_prepare($conn, "SELECT al.action, al.created_at, u.full_name FROM audit_logs al
        LEFT JOIN users u ON u.id = al.user_id
        WHERE al.table_affected = 'students' AND al.record_id = ?
        ORDER BY al.id DESC LIMIT 100");
    mysqli_stmt_bind_param($stmt, 'i', $studentId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = ['actor' => $row['full_name'] ?? 'System', 'action' => (string) $row['action'], 'created_at' => (string) $row['created_at']];
    }
    mysqli_stmt_close($stmt);

    return $rows;
}
