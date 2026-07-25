<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';

// Staff directory/profile/employment-history detail already exists in
// user_management_service.php (get_staff_profile, get_employment_history,
// get_user_activity) and role counts in dashboard_service.php's
// get_users_by_role() -- called as-is from the hub page. This file adds the
// list-shaped aggregate reports that don't exist yet. There is no
// qualifications table anywhere in this schema, so "Qualification Report"
// from the spec is not built -- there is nothing to report on.

function get_staff_directory(mysqli $conn, array $filters = []): array
{
    $where = ["u.is_deleted = 0", "r.code NOT IN ('student', 'parent')"];
    $params = [];
    $types = '';

    $departmentId = (int) ($filters['department_id'] ?? 0);
    if ($departmentId > 0) {
        $where[] = 'sp.department_id = ?';
        $params[] = $departmentId;
        $types .= 'i';
    }
    $search = trim((string) ($filters['search'] ?? ''));
    if ($search !== '') {
        $where[] = '(u.full_name LIKE ? OR sp.employee_id LIKE ?)';
        $params[] = '%' . $search . '%';
        $params[] = '%' . $search . '%';
        $types .= 'ss';
    }

    $sql = 'SELECT u.id, u.full_name, u.email, u.phone, u.is_active, r.name AS role_name,
                sp.employee_id, d.name AS department_name
            FROM users u
            JOIN roles r ON r.id = u.role_id
            LEFT JOIN staff_profiles sp ON sp.user_id = u.id
            LEFT JOIN departments d ON d.id = sp.department_id
            WHERE ' . implode(' AND ', $where) . ' ORDER BY u.full_name LIMIT 5000';
    $stmt = mysqli_prepare($conn, $sql);
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = [
            'employee_id' => $row['employee_id'] ?? '—',
            'full_name' => $row['full_name'],
            'role_name' => $row['role_name'],
            'department_name' => $row['department_name'] ?? '—',
            'email' => $row['email'],
            'phone' => $row['phone'] ?? '—',
            'is_active' => ((int) $row['is_active']) === 1 ? 'Active' : 'Inactive',
        ];
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_department_staff_report(mysqli $conn): array
{
    $sql = "SELECT d.name, u.full_name AS head_name, COUNT(sp.id) AS staff_count
            FROM departments d
            LEFT JOIN users u ON u.id = d.head_user_id
            LEFT JOIN staff_profiles sp ON sp.department_id = d.id
            WHERE d.is_deleted = 0
            GROUP BY d.id, d.name, u.full_name ORDER BY staff_count DESC";
    $result = mysqli_query($conn, $sql);
    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = ['department_name' => $row['name'], 'head_name' => $row['head_name'] ?? 'Unassigned', 'staff_count' => (int) $row['staff_count']];
    }

    return $rows;
}

function get_teacher_allocation_report(mysqli $conn): array
{
    $sql = "SELECT u.full_name,
                COUNT(DISTINCT cs.class_id) AS class_count,
                COUNT(DISTINCT cs.subject_id) AS subject_count,
                COUNT(DISTINCT cs.id) AS allocation_count
            FROM class_subjects cs
            JOIN users u ON u.id = cs.teacher_user_id
            WHERE cs.is_deleted = 0 AND cs.status = 'active'
            GROUP BY u.id, u.full_name ORDER BY allocation_count DESC";
    $result = mysqli_query($conn, $sql);
    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = ['teacher_name' => $row['full_name'], 'class_count' => (int) $row['class_count'], 'subject_count' => (int) $row['subject_count'], 'allocation_count' => (int) $row['allocation_count']];
    }

    return $rows;
}

function get_employment_report(mysqli $conn): array
{
    $sql = "SELECT u.full_name, se.employment_type, se.position, d.name AS department_name, se.joining_date
            FROM staff_employment se
            JOIN users u ON u.id = se.user_id
            LEFT JOIN departments d ON d.id = se.department_id
            WHERE se.is_current = 1
            ORDER BY u.full_name LIMIT 5000";
    $result = mysqli_query($conn, $sql);
    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = [
            'full_name' => $row['full_name'],
            'employment_type' => ucfirst(str_replace('_', ' ', (string) $row['employment_type'])),
            'position' => $row['position'] ?? '—',
            'department_name' => $row['department_name'] ?? '—',
            'joining_date' => $row['joining_date'],
        ];
    }

    return $rows;
}
