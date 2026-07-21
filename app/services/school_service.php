<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/../helpers/upload_helper.php';

const SCHOOL_LEVELS = ['primary', 'secondary', 'tvet', 'combined'];
const SCHOOL_OWNERSHIPS = ['private', 'public'];
const SCHOOL_STATUSES = ['pending', 'active', 'suspended', 'expired'];

function school_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'code' => (string) $row['code'],
        'registration_number' => $row['registration_number'],
        'school_level' => (string) $row['school_level'],
        'ownership' => (string) $row['ownership'],
        'province' => (string) $row['province'],
        'district' => (string) $row['district'],
        'sector' => $row['sector'],
        'cell' => $row['cell'],
        'village' => $row['village'],
        'phone' => $row['phone'],
        'email' => $row['email'],
        'website' => $row['website'],
        'director_name' => $row['director_name'],
        'dos_name' => $row['dos_name'],
        'accountant_name' => $row['accountant_name'],
        'logo_path' => $row['logo_path'],
        'status' => (string) $row['status'],
        'created_at' => (string) $row['created_at'],
        'updated_at' => (string) $row['updated_at'],
    ];
}

function validate_school_input(mysqli $conn, array $input, ?int $excludeId = null): array
{
    $errors = [];

    $name = normalize_string($input['name'] ?? '', 190);
    $code = strtoupper(normalize_string($input['code'] ?? '', 30));
    $regNumber = normalize_string((string) ($input['registration_number'] ?? ''), 100);
    $level = (string) ($input['school_level'] ?? '');
    $ownership = (string) ($input['ownership'] ?? '');
    $province = normalize_string($input['province'] ?? '', 100);
    $district = normalize_string($input['district'] ?? '', 100);
    $email = normalize_string((string) ($input['email'] ?? ''), 190);

    if ($name === '') {
        $errors['name'] = 'School name is required.';
    }
    if ($code === '' || !preg_match('/^[A-Z0-9._-]{2,30}$/', $code)) {
        $errors['code'] = 'Code must be 2-30 chars: letters, numbers, dot, dash, underscore.';
    }
    if (!in_array($level, SCHOOL_LEVELS, true)) {
        $errors['school_level'] = 'Select a valid school level.';
    }
    if (!in_array($ownership, SCHOOL_OWNERSHIPS, true)) {
        $errors['ownership'] = 'Select a valid ownership type.';
    }
    if ($province === '') {
        $errors['province'] = 'Province is required.';
    }
    if ($district === '') {
        $errors['district'] = 'District is required.';
    }
    if ($email !== '' && !is_valid_email($email)) {
        $errors['email'] = 'Invalid email format.';
    }

    if (!empty($errors)) {
        return $errors;
    }

    $checkSql = 'SELECT id FROM schools WHERE code = ? AND is_deleted = 0' . ($excludeId !== null ? ' AND id != ?' : '') . ' LIMIT 1';
    $checkStmt = mysqli_prepare($conn, $checkSql);
    if ($excludeId !== null) {
        mysqli_stmt_bind_param($checkStmt, 'si', $code, $excludeId);
    } else {
        mysqli_stmt_bind_param($checkStmt, 's', $code);
    }
    mysqli_stmt_execute($checkStmt);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
    mysqli_stmt_close($checkStmt);

    if ($exists) {
        $errors['code'] = 'That school code is already in use.';
    }

    if ($regNumber !== '') {
        $regCheckSql = 'SELECT id FROM schools WHERE registration_number = ? AND is_deleted = 0' . ($excludeId !== null ? ' AND id != ?' : '') . ' LIMIT 1';
        $regCheckStmt = mysqli_prepare($conn, $regCheckSql);
        if ($excludeId !== null) {
            mysqli_stmt_bind_param($regCheckStmt, 'si', $regNumber, $excludeId);
        } else {
            mysqli_stmt_bind_param($regCheckStmt, 's', $regNumber);
        }
        mysqli_stmt_execute($regCheckStmt);
        $regExists = mysqli_fetch_assoc(mysqli_stmt_get_result($regCheckStmt));
        mysqli_stmt_close($regCheckStmt);

        if ($regExists) {
            $errors['registration_number'] = 'That registration number is already in use.';
        }
    }

    return $errors;
}

function create_school(mysqli $conn, int $actorUserId, array $input): array
{
    $errors = validate_school_input($conn, $input);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $name = normalize_string($input['name'], 190);
    $code = strtoupper(normalize_string($input['code'], 30));
    $regNumber = normalize_string((string) ($input['registration_number'] ?? ''), 100);
    $regNumberValue = $regNumber === '' ? null : $regNumber;
    $level = (string) $input['school_level'];
    $ownership = (string) $input['ownership'];
    $province = normalize_string($input['province'], 100);
    $district = normalize_string($input['district'], 100);
    $sector = normalize_string((string) ($input['sector'] ?? ''), 100);
    $cell = normalize_string((string) ($input['cell'] ?? ''), 100);
    $village = normalize_string((string) ($input['village'] ?? ''), 100);
    $phone = normalize_string((string) ($input['phone'] ?? ''), 20);
    $email = normalize_string((string) ($input['email'] ?? ''), 190);
    $website = normalize_string((string) ($input['website'] ?? ''), 190);
    $director = normalize_string((string) ($input['director_name'] ?? ''), 190);
    $dos = normalize_string((string) ($input['dos_name'] ?? ''), 190);
    $accountant = normalize_string((string) ($input['accountant_name'] ?? ''), 190);

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO schools
        (name, code, registration_number, school_level, ownership, province, district, sector, cell, village,
         phone, email, website, director_name, dos_name, accountant_name)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        mysqli_rollback($conn);
        log_app_error('Create school prepare failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create school.'];
    }

    mysqli_stmt_bind_param(
        $stmt,
        'ssssssssssssssss',
        $name, $code, $regNumberValue, $level, $ownership, $province, $district, $sector, $cell, $village,
        $phone, $email, $website, $director, $dos, $accountant
    );

    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create school failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create school.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'SCHOOL_CREATE', 'schools', $newId, null, ['name' => $name, 'code' => $code]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create school.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'School created.', 'data' => ['id' => $newId]];
}

function update_school(mysqli $conn, int $actorUserId, int $schoolId, array $input): array
{
    $before = get_school($conn, $schoolId);
    if ($before === null) {
        return ['success' => false, 'message' => 'School not found.'];
    }

    $errors = validate_school_input($conn, $input, $schoolId);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $name = normalize_string($input['name'], 190);
    $code = strtoupper(normalize_string($input['code'], 30));
    $regNumber = normalize_string((string) ($input['registration_number'] ?? ''), 100);
    $regNumberValue = $regNumber === '' ? null : $regNumber;
    $level = (string) $input['school_level'];
    $ownership = (string) $input['ownership'];
    $province = normalize_string($input['province'], 100);
    $district = normalize_string($input['district'], 100);
    $sector = normalize_string((string) ($input['sector'] ?? ''), 100);
    $cell = normalize_string((string) ($input['cell'] ?? ''), 100);
    $village = normalize_string((string) ($input['village'] ?? ''), 100);
    $phone = normalize_string((string) ($input['phone'] ?? ''), 20);
    $email = normalize_string((string) ($input['email'] ?? ''), 190);
    $website = normalize_string((string) ($input['website'] ?? ''), 190);
    $director = normalize_string((string) ($input['director_name'] ?? ''), 190);
    $dos = normalize_string((string) ($input['dos_name'] ?? ''), 190);
    $accountant = normalize_string((string) ($input['accountant_name'] ?? ''), 190);

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE schools SET
        name = ?, code = ?, registration_number = ?, school_level = ?, ownership = ?,
        province = ?, district = ?, sector = ?, cell = ?, village = ?,
        phone = ?, email = ?, website = ?, director_name = ?, dos_name = ?, accountant_name = ?,
        updated_at = CURRENT_TIMESTAMP
        WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        mysqli_rollback($conn);
        log_app_error('Update school prepare failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update school.'];
    }

    mysqli_stmt_bind_param(
        $stmt,
        'ssssssssssssssssi',
        $name, $code, $regNumberValue, $level, $ownership, $province, $district, $sector, $cell, $village,
        $phone, $email, $website, $director, $dos, $accountant, $schoolId
    );

    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Update school failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update school.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'SCHOOL_UPDATE', 'schools', $schoolId, $before, ['name' => $name, 'code' => $code]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update school.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'School updated.'];
}

function get_school(mysqli $conn, int $schoolId): ?array
{
    $sql = 'SELECT * FROM schools WHERE id = ? AND is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Get school prepare failed: ' . mysqli_error($conn));
        return null;
    }

    mysqli_stmt_bind_param($stmt, 'i', $schoolId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? school_row_to_array($row) : null;
}

function get_schools(mysqli $conn, array $filters, int $page = 1, int $perPage = 20): array
{
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = [!empty($filters['deleted']) ? 'is_deleted = 1' : 'is_deleted = 0'];
    $params = [];
    $types = '';

    $search = trim((string) ($filters['search'] ?? ''));
    if ($search !== '') {
        $where[] = '(name LIKE ? OR code LIKE ?)';
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $types .= 'ss';
    }

    $status = (string) ($filters['status'] ?? '');
    if (in_array($status, SCHOOL_STATUSES, true)) {
        $where[] = 'status = ?';
        $params[] = $status;
        $types .= 's';
    }

    $level = (string) ($filters['school_level'] ?? '');
    if (in_array($level, SCHOOL_LEVELS, true)) {
        $where[] = 'school_level = ?';
        $params[] = $level;
        $types .= 's';
    }

    $ownership = (string) ($filters['ownership'] ?? '');
    if (in_array($ownership, SCHOOL_OWNERSHIPS, true)) {
        $where[] = 'ownership = ?';
        $params[] = $ownership;
        $types .= 's';
    }

    $whereSql = implode(' AND ', $where);

    $countSql = "SELECT COUNT(*) AS cnt FROM schools WHERE $whereSql";
    $countStmt = mysqli_prepare($conn, $countSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $listSql = "SELECT * FROM schools WHERE $whereSql ORDER BY created_at DESC LIMIT $perPage OFFSET $offset";
    $listStmt = mysqli_prepare($conn, $listSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($listStmt, $types, ...$params);
    }
    mysqli_stmt_execute($listStmt);
    $result = mysqli_stmt_get_result($listStmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = school_row_to_array($row);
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

function set_school_status(mysqli $conn, int $actorUserId, int $schoolId, string $newStatus): array
{
    if (!in_array($newStatus, SCHOOL_STATUSES, true)) {
        return ['success' => false, 'message' => 'Invalid status.'];
    }

    $before = get_school($conn, $schoolId);
    if ($before === null) {
        return ['success' => false, 'message' => 'School not found.'];
    }

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE schools SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'si', $newStatus, $schoolId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Set school status failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update school status.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'SCHOOL_STATUS_CHANGE', 'schools', $schoolId, ['status' => $before['status']], ['status' => $newStatus]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update school status.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'School status set to ' . $newStatus . '.'];
}

function delete_school(mysqli $conn, int $actorUserId, int $schoolId): array
{
    $before = get_school($conn, $schoolId);
    if ($before === null) {
        return ['success' => false, 'message' => 'School not found.'];
    }

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE schools SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $schoolId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete school.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'SCHOOL_DELETE', 'schools', $schoolId, $before, null);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete school.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'School deleted.'];
}

function restore_school(mysqli $conn, int $actorUserId, int $schoolId): array
{
    $sql = 'SELECT * FROM schools WHERE id = ? AND is_deleted = 1 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $schoolId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$row) {
        return ['success' => false, 'message' => 'Deleted school not found.'];
    }

    mysqli_begin_transaction($conn);

    $updateSql = 'UPDATE schools SET is_deleted = 0, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $updateStmt = mysqli_prepare($conn, $updateSql);
    mysqli_stmt_bind_param($updateStmt, 'i', $schoolId);
    $ok = mysqli_stmt_execute($updateStmt);
    mysqli_stmt_close($updateStmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to restore school.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'SCHOOL_RESTORE', 'schools', $schoolId, null, ['restored' => true]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to restore school.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'School restored.'];
}

function upload_school_logo(mysqli $conn, int $actorUserId, int $schoolId, array $file): array
{
    $school = get_school($conn, $schoolId);
    if ($school === null) {
        return ['success' => false, 'message' => 'School not found.'];
    }

    $result = secure_upload_file($file, ['image/jpeg', 'image/png'], SCHOOL_LOGO_STORAGE_PATH);
    if (empty($result['success'])) {
        return $result;
    }

    $publicPath = SCHOOL_LOGO_PUBLIC_PATH . '/' . $result['data']['stored_name'];

    $sql = 'UPDATE schools SET logo_path = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'si', $publicPath, $schoolId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to save logo.'];
    }

    insert_audit_log($conn, $actorUserId, 'SCHOOL_LOGO_UPDATE', 'schools', $schoolId, ['logo_path' => $school['logo_path']], ['logo_path' => $publicPath]);

    return ['success' => true, 'message' => 'Logo uploaded.', 'data' => ['logo_path' => $publicPath]];
}
