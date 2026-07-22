<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/role_service.php';

const DEPARTMENT_TYPES = ['academic', 'administrative', 'technical', 'support'];

function department_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'short_name' => $row['short_name'] ?? null,
        'code' => (string) $row['code'],
        'color' => (string) ($row['color'] ?? 'slate'),
        'icon' => $row['icon'] ?? null,
        'department_type' => (string) ($row['department_type'] ?? 'academic'),
        'head_user_id' => isset($row['head_user_id']) ? (int) $row['head_user_id'] : null,
        'head_name' => $row['head_name'] ?? null,
        'description' => $row['description'],
        'staff_count' => isset($row['staff_count']) ? (int) $row['staff_count'] : null,
        'subject_count' => isset($row['subject_count']) ? (int) $row['subject_count'] : null,
        'created_at' => (string) $row['created_at'],
    ];
}

function get_departments(mysqli $conn): array
{
    $sql = "SELECT d.*, u.full_name AS head_name,
                (SELECT COUNT(*) FROM staff_profiles sp WHERE sp.department_id = d.id) AS staff_count,
                (SELECT COUNT(*) FROM subjects s WHERE s.department_id = d.id AND s.is_deleted = 0) AS subject_count
            FROM departments d
            LEFT JOIN users u ON u.id = d.head_user_id
            WHERE d.is_deleted = 0
            ORDER BY d.name ASC";
    $result = mysqli_query($conn, $sql);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = department_row_to_array($row);
        }
    }

    return $rows;
}

function get_department(mysqli $conn, int $id): ?array
{
    $sql = "SELECT d.*, u.full_name AS head_name,
                (SELECT COUNT(*) FROM staff_profiles sp WHERE sp.department_id = d.id) AS staff_count,
                (SELECT COUNT(*) FROM subjects s WHERE s.department_id = d.id AND s.is_deleted = 0) AS subject_count
            FROM departments d
            LEFT JOIN users u ON u.id = d.head_user_id
            WHERE d.id = ? AND d.is_deleted = 0 LIMIT 1";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? department_row_to_array($row) : null;
}

function generate_unique_department_code(mysqli $conn, string $name): string
{
    $base = strtolower(trim($name));
    $base = preg_replace('/[^a-z0-9]+/', '_', $base);
    $base = trim((string) $base, '_') ?: 'dept';
    $base = substr($base, 0, 25);

    $code = $base;
    $suffix = 1;
    while (true) {
        $stmt = mysqli_prepare($conn, 'SELECT id FROM departments WHERE code = ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 's', $code);
        mysqli_stmt_execute($stmt);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (!$exists) {
            return $code;
        }
        $suffix++;
        $code = $base . '_' . $suffix;
    }
}

function create_department(mysqli $conn, int $actorUserId, array $input): array
{
    $name = normalize_string((string) ($input['name'] ?? ''), 100);
    $description = normalize_string((string) ($input['description'] ?? ''), 255);
    $shortName = normalize_string((string) ($input['short_name'] ?? ''), 20) ?: null;
    $color = (string) ($input['color'] ?? 'slate');
    $icon = normalize_string((string) ($input['icon'] ?? ''), 50) ?: null;
    $departmentType = (string) ($input['department_type'] ?? 'academic');

    if ($name === '') {
        return ['success' => false, 'message' => 'Department name is required.', 'errors' => ['name' => 'Required.']];
    }
    if (!in_array($color, ROLE_COLORS, true)) {
        $color = 'slate';
    }
    if (!in_array($departmentType, DEPARTMENT_TYPES, true)) {
        $departmentType = 'academic';
    }

    $checkStmt = mysqli_prepare($conn, 'SELECT id FROM departments WHERE name = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($checkStmt, 's', $name);
    mysqli_stmt_execute($checkStmt);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
    mysqli_stmt_close($checkStmt);

    if ($exists) {
        return ['success' => false, 'message' => 'A department with that name already exists.', 'errors' => ['name' => 'Already exists.']];
    }

    $code = generate_unique_department_code($conn, $name);
    $descValue = $description === '' ? null : $description;

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO departments (name, short_name, code, description, color, icon, department_type) VALUES (?, ?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'sssssss', $name, $shortName, $code, $descValue, $color, $icon, $departmentType);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create department failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create department.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'DEPARTMENT_CREATE', 'departments', $newId, null, ['name' => $name, 'code' => $code]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create department.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Department created.', 'data' => ['id' => $newId]];
}

function update_department(mysqli $conn, int $actorUserId, int $id, array $input): array
{
    $before = get_department($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Department not found.'];
    }

    $name = normalize_string((string) ($input['name'] ?? ''), 100);
    $description = normalize_string((string) ($input['description'] ?? ''), 255);
    $shortName = normalize_string((string) ($input['short_name'] ?? ''), 20) ?: null;
    $color = (string) ($input['color'] ?? 'slate');
    $icon = normalize_string((string) ($input['icon'] ?? ''), 50) ?: null;
    $departmentType = (string) ($input['department_type'] ?? 'academic');

    if ($name === '') {
        return ['success' => false, 'message' => 'Department name is required.', 'errors' => ['name' => 'Required.']];
    }
    if (!in_array($color, ROLE_COLORS, true)) {
        $color = 'slate';
    }
    if (!in_array($departmentType, DEPARTMENT_TYPES, true)) {
        $departmentType = 'academic';
    }

    $checkStmt = mysqli_prepare($conn, 'SELECT id FROM departments WHERE name = ? AND id != ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($checkStmt, 'si', $name, $id);
    mysqli_stmt_execute($checkStmt);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
    mysqli_stmt_close($checkStmt);

    if ($exists) {
        return ['success' => false, 'message' => 'A department with that name already exists.', 'errors' => ['name' => 'Already exists.']];
    }

    $descValue = $description === '' ? null : $description;

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE departments SET name = ?, short_name = ?, description = ?, color = ?, icon = ?, department_type = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ssssssi', $name, $shortName, $descValue, $color, $icon, $departmentType, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update department.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'DEPARTMENT_UPDATE', 'departments', $id, $before, ['name' => $name]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update department.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Department updated.'];
}

function delete_department(mysqli $conn, int $actorUserId, int $id): array
{
    $department = get_department($conn, $id);
    if ($department === null) {
        return ['success' => false, 'message' => 'Department not found.'];
    }

    if (($department['staff_count'] ?? 0) > 0) {
        return ['success' => false, 'message' => 'Reassign the ' . $department['staff_count'] . ' staff member(s) in this department before deleting it.'];
    }

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE departments SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete department.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'DEPARTMENT_DELETE', 'departments', $id, $department, null);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete department.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Department deleted.'];
}

function department_head_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'department_id' => (int) $row['department_id'],
        'user_id' => (int) $row['user_id'],
        'user_name' => $row['user_name'] ?? null,
        'qualification' => $row['qualification'],
        'experience_years' => isset($row['experience_years']) ? (int) $row['experience_years'] : null,
        'appointment_date' => $row['appointment_date'],
        'end_date' => $row['end_date'],
        'is_current' => ((int) $row['is_current']) === 1,
        'status' => (string) $row['status'],
    ];
}

function get_department_head_history(mysqli $conn, int $departmentId): array
{
    $sql = "SELECT h.*, u.full_name AS user_name
            FROM department_heads h
            JOIN users u ON u.id = h.user_id
            WHERE h.department_id = ? AND h.is_deleted = 0
            ORDER BY h.is_current DESC, h.appointment_date DESC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $departmentId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = department_head_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function assign_department_head(mysqli $conn, int $actorUserId, int $departmentId, int $userId, ?string $qualification, ?int $experienceYears, ?string $appointmentDate): array
{
    if (get_department($conn, $departmentId) === null) {
        return ['success' => false, 'message' => 'Department not found.'];
    }

    $qualification = normalize_string((string) $qualification, 190) ?: null;
    $appointmentDate = normalize_string((string) $appointmentDate, 20) ?: date('Y-m-d');

    mysqli_begin_transaction($conn);

    $endStmt = mysqli_prepare($conn, "UPDATE department_heads SET is_current = 0, status = 'ended', end_date = CURDATE(), updated_at = CURRENT_TIMESTAMP WHERE department_id = ? AND is_current = 1");
    mysqli_stmt_bind_param($endStmt, 'i', $departmentId);
    mysqli_stmt_execute($endStmt);
    mysqli_stmt_close($endStmt);

    $sql = 'INSERT INTO department_heads (department_id, user_id, qualification, experience_years, appointment_date, is_current, status, created_by)
            VALUES (?, ?, ?, ?, ?, 1, \'active\', ?)';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'iisisi', $departmentId, $userId, $qualification, $experienceYears, $appointmentDate, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Assign HOD failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to assign head of department.'];
    }

    $updateStmt = mysqli_prepare($conn, 'UPDATE departments SET head_user_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($updateStmt, 'ii', $userId, $departmentId);
    $updateOk = mysqli_stmt_execute($updateStmt);
    mysqli_stmt_close($updateStmt);

    if (!$updateOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to assign head of department.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'DEPARTMENT_HOD_ASSIGN', 'department_heads', $newId, null, ['department_id' => $departmentId, 'user_id' => $userId]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to assign head of department.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Head of department assigned.', 'data' => ['id' => $newId]];
}

function end_department_head(mysqli $conn, int $actorUserId, int $departmentId): array
{
    $department = get_department($conn, $departmentId);
    if ($department === null) {
        return ['success' => false, 'message' => 'Department not found.'];
    }
    if ($department['head_user_id'] === null) {
        return ['success' => false, 'message' => 'This department has no active head of department.'];
    }

    mysqli_begin_transaction($conn);

    $endStmt = mysqli_prepare($conn, "UPDATE department_heads SET is_current = 0, status = 'ended', end_date = CURDATE(), updated_at = CURRENT_TIMESTAMP WHERE department_id = ? AND is_current = 1");
    mysqli_stmt_bind_param($endStmt, 'i', $departmentId);
    $endOk = mysqli_stmt_execute($endStmt);
    mysqli_stmt_close($endStmt);

    if (!$endOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to end head of department.'];
    }

    $updateStmt = mysqli_prepare($conn, 'UPDATE departments SET head_user_id = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($updateStmt, 'i', $departmentId);
    $updateOk = mysqli_stmt_execute($updateStmt);
    mysqli_stmt_close($updateStmt);

    if (!$updateOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to end head of department.'];
    }

    insert_audit_log($conn, $actorUserId, 'DEPARTMENT_HOD_END', 'departments', $departmentId, ['head_user_id' => $department['head_user_id']], ['head_user_id' => null]);

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Head of department role ended.'];
}
