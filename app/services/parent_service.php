<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';

const RELATIONSHIP_TYPES = ['father', 'mother', 'guardian', 'sponsor', 'relative'];

function parent_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'user_id' => isset($row['user_id']) && $row['user_id'] !== null ? (int) $row['user_id'] : null,
        'full_name' => (string) $row['full_name'],
        'phone' => $row['phone'],
        'email' => $row['email'],
        'national_id' => $row['national_id'],
        'address' => $row['address'],
        'occupation' => $row['occupation'],
        'student_count' => isset($row['student_count']) ? (int) $row['student_count'] : null,
        'created_at' => (string) $row['created_at'],
    ];
}

function get_parents(mysqli $conn, array $filters, int $page = 1, int $perPage = 20): array
{
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = ['p.is_deleted = 0'];
    $params = [];
    $types = '';

    $search = trim((string) ($filters['search'] ?? ''));
    if ($search !== '') {
        $where[] = '(p.full_name LIKE ? OR p.phone LIKE ? OR p.email LIKE ?)';
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $types .= 'sss';
    }

    $whereSql = implode(' AND ', $where);

    $countSql = "SELECT COUNT(*) AS cnt FROM parents p WHERE $whereSql";
    $countStmt = mysqli_prepare($conn, $countSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $listSql = "SELECT p.*,
                    (SELECT COUNT(*) FROM student_parent_relationships r WHERE r.parent_id = p.id AND r.is_deleted = 0) AS student_count
                FROM parents p
                WHERE $whereSql
                ORDER BY p.full_name ASC
                LIMIT $perPage OFFSET $offset";
    $listStmt = mysqli_prepare($conn, $listSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($listStmt, $types, ...$params);
    }
    mysqli_stmt_execute($listStmt);
    $result = mysqli_stmt_get_result($listStmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = parent_row_to_array($row);
        }
    }
    mysqli_stmt_close($listStmt);

    return [
        'items' => $items,
        'total' => $total,
        'page' => $page,
        'per_page' => $perPage,
        'total_pages' => (int) ceil($total / $perPage),
    ];
}

function get_parent(mysqli $conn, int $id): ?array
{
    $sql = "SELECT p.*,
                (SELECT COUNT(*) FROM student_parent_relationships r WHERE r.parent_id = p.id AND r.is_deleted = 0) AS student_count
            FROM parents p WHERE p.id = ? AND p.is_deleted = 0 LIMIT 1";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? parent_row_to_array($row) : null;
}

function create_parent(mysqli $conn, int $actorUserId, array $input): array
{
    $fullName = normalize_string((string) ($input['full_name'] ?? ''), 190);
    $email = normalize_string((string) ($input['email'] ?? ''), 190);

    $errors = [];
    if ($fullName === '') {
        $errors['full_name'] = 'Full name is required.';
    }
    if ($email !== '' && !is_valid_email($email)) {
        $errors['email'] = 'Invalid email format.';
    }
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $phone = normalize_string((string) ($input['phone'] ?? ''), 20) ?: null;
    $nationalId = normalize_string((string) ($input['national_id'] ?? ''), 50) ?: null;
    $address = normalize_string((string) ($input['address'] ?? ''), 255) ?: null;
    $occupation = normalize_string((string) ($input['occupation'] ?? ''), 100) ?: null;

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO parents (full_name, phone, email, national_id, address, occupation, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    $emailValue = $email ?: null;
    mysqli_stmt_bind_param($stmt, 'ssssssi', $fullName, $phone, $emailValue, $nationalId, $address, $occupation, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create parent failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create parent.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'PARENT_CREATE', 'parents', $newId, null, ['full_name' => $fullName]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create parent.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Parent created.', 'data' => ['id' => $newId]];
}

function update_parent(mysqli $conn, int $actorUserId, int $id, array $input): array
{
    $before = get_parent($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Parent not found.'];
    }

    $fullName = normalize_string((string) ($input['full_name'] ?? ''), 190);
    $email = normalize_string((string) ($input['email'] ?? ''), 190);

    $errors = [];
    if ($fullName === '') {
        $errors['full_name'] = 'Full name is required.';
    }
    if ($email !== '' && !is_valid_email($email)) {
        $errors['email'] = 'Invalid email format.';
    }
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $phone = normalize_string((string) ($input['phone'] ?? ''), 20) ?: null;
    $nationalId = normalize_string((string) ($input['national_id'] ?? ''), 50) ?: null;
    $address = normalize_string((string) ($input['address'] ?? ''), 255) ?: null;
    $occupation = normalize_string((string) ($input['occupation'] ?? ''), 100) ?: null;
    $emailValue = $email ?: null;

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE parents SET full_name = ?, phone = ?, email = ?, national_id = ?, address = ?, occupation = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ssssssi', $fullName, $phone, $emailValue, $nationalId, $address, $occupation, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update parent.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'PARENT_UPDATE', 'parents', $id, $before, ['full_name' => $fullName]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update parent.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Parent updated.'];
}

function delete_parent(mysqli $conn, int $actorUserId, int $id): array
{
    $parent = get_parent($conn, $id);
    if ($parent === null) {
        return ['success' => false, 'message' => 'Parent not found.'];
    }
    if (($parent['student_count'] ?? 0) > 0) {
        return ['success' => false, 'message' => 'Unlink the ' . $parent['student_count'] . ' student(s) linked to this parent before deleting it.'];
    }

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE parents SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete parent.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'PARENT_DELETE', 'parents', $id, $parent, null);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete parent.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Parent deleted.'];
}

function relationship_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'student_id' => (int) $row['student_id'],
        'parent_id' => (int) $row['parent_id'],
        'relationship_type' => (string) $row['relationship_type'],
        'is_primary_contact' => ((int) $row['is_primary_contact']) === 1,
        'is_emergency_contact' => ((int) $row['is_emergency_contact']) === 1,
        'receive_notifications' => ((int) $row['receive_notifications']) === 1,
        'parent_name' => $row['parent_name'] ?? null,
        'parent_phone' => $row['parent_phone'] ?? null,
        'parent_email' => $row['parent_email'] ?? null,
        'student_name' => $row['student_name'] ?? null,
        'student_code' => $row['student_code'] ?? null,
    ];
}

function get_student_parents(mysqli $conn, int $studentId): array
{
    $sql = "SELECT r.*, p.full_name AS parent_name, p.phone AS parent_phone, p.email AS parent_email
            FROM student_parent_relationships r
            JOIN parents p ON p.id = r.parent_id AND p.is_deleted = 0
            WHERE r.student_id = ? AND r.is_deleted = 0
            ORDER BY r.is_primary_contact DESC, p.full_name ASC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $studentId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = relationship_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_parent_students(mysqli $conn, int $parentId): array
{
    $sql = "SELECT r.*, CONCAT_WS(' ', s.first_name, s.middle_name, s.last_name) AS student_name, s.student_code AS student_code
            FROM student_parent_relationships r
            JOIN students s ON s.id = r.student_id AND s.is_deleted = 0
            WHERE r.parent_id = ? AND r.is_deleted = 0
            ORDER BY student_name ASC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $parentId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = relationship_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function link_parent_to_student(mysqli $conn, int $actorUserId, int $studentId, int $parentId, string $relationshipType, bool $isPrimary, bool $isEmergency, bool $receiveNotifications): array
{
    if (!in_array($relationshipType, RELATIONSHIP_TYPES, true)) {
        return ['success' => false, 'message' => 'Select a valid relationship type.', 'errors' => ['relationship_type' => 'Invalid.']];
    }

    $checkStmt = mysqli_prepare($conn, 'SELECT id FROM student_parent_relationships WHERE student_id = ? AND parent_id = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($checkStmt, 'ii', $studentId, $parentId);
    mysqli_stmt_execute($checkStmt);
    $existing = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
    mysqli_stmt_close($checkStmt);
    if ($existing) {
        return ['success' => false, 'message' => 'This parent is already linked to this student.'];
    }

    mysqli_begin_transaction($conn);

    if ($isPrimary) {
        $clearStmt = mysqli_prepare($conn, 'UPDATE student_parent_relationships SET is_primary_contact = 0 WHERE student_id = ? AND is_primary_contact = 1');
        mysqli_stmt_bind_param($clearStmt, 'i', $studentId);
        mysqli_stmt_execute($clearStmt);
        mysqli_stmt_close($clearStmt);
    }

    $sql = 'INSERT INTO student_parent_relationships (student_id, parent_id, relationship_type, is_primary_contact, is_emergency_contact, receive_notifications) VALUES (?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    $primaryInt = $isPrimary ? 1 : 0;
    $emergencyInt = $isEmergency ? 1 : 0;
    $notifyInt = $receiveNotifications ? 1 : 0;
    mysqli_stmt_bind_param($stmt, 'iisiii', $studentId, $parentId, $relationshipType, $primaryInt, $emergencyInt, $notifyInt);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Link parent failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to link parent to student.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'STUDENT_PARENT_LINK', 'student_parent_relationships', $newId, null, [
        'student_id' => $studentId, 'parent_id' => $parentId, 'relationship_type' => $relationshipType,
    ]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to link parent to student.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Parent linked to student.', 'data' => ['id' => $newId]];
}

function unlink_parent_from_student(mysqli $conn, int $actorUserId, int $studentId, int $parentId): array
{
    $stmt = mysqli_prepare($conn, 'SELECT id FROM student_parent_relationships WHERE student_id = ? AND parent_id = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'ii', $studentId, $parentId);
    mysqli_stmt_execute($stmt);
    $rel = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if ($rel === null) {
        return ['success' => false, 'message' => 'This relationship was not found.'];
    }

    $updateStmt = mysqli_prepare($conn, 'UPDATE student_parent_relationships SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($updateStmt, 'i', $rel['id']);
    $ok = mysqli_stmt_execute($updateStmt);
    mysqli_stmt_close($updateStmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to unlink parent.'];
    }

    insert_audit_log($conn, $actorUserId, 'STUDENT_PARENT_UNLINK', 'student_parent_relationships', (int) $rel['id'], ['student_id' => $studentId, 'parent_id' => $parentId], null);

    return ['success' => true, 'message' => 'Parent unlinked from student.'];
}

function set_primary_guardian(mysqli $conn, int $actorUserId, int $studentId, int $parentId): array
{
    $stmt = mysqli_prepare($conn, 'SELECT id FROM student_parent_relationships WHERE student_id = ? AND parent_id = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'ii', $studentId, $parentId);
    mysqli_stmt_execute($stmt);
    $rel = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if ($rel === null) {
        return ['success' => false, 'message' => 'This relationship was not found.'];
    }

    mysqli_begin_transaction($conn);

    $clearStmt = mysqli_prepare($conn, 'UPDATE student_parent_relationships SET is_primary_contact = 0 WHERE student_id = ? AND is_primary_contact = 1');
    mysqli_stmt_bind_param($clearStmt, 'i', $studentId);
    mysqli_stmt_execute($clearStmt);
    mysqli_stmt_close($clearStmt);

    $setStmt = mysqli_prepare($conn, 'UPDATE student_parent_relationships SET is_primary_contact = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($setStmt, 'i', $rel['id']);
    $ok = mysqli_stmt_execute($setStmt);
    mysqli_stmt_close($setStmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to set primary guardian.'];
    }

    insert_audit_log($conn, $actorUserId, 'STUDENT_PRIMARY_GUARDIAN_SET', 'student_parent_relationships', (int) $rel['id'], null, ['student_id' => $studentId, 'parent_id' => $parentId]);

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Primary guardian updated.'];
}
