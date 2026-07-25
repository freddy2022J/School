<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/../helpers/upload_helper.php';

const SCHOOL_TYPES = ['public', 'government_aided', 'private', 'faith_based', 'tvet', 'international'];
const EDUCATION_LEVELS = ['nursery', 'primary', 'o_level', 'a_level', 'tvet', 'mixed'];
const SCHOOL_OWNERSHIPS = ['private', 'public', 'government', 'private_individual', 'church', 'ngo', 'organization'];
const SCHOOL_STATUSES = ['pending', 'active', 'suspended', 'expired', 'closed'];
const SCHOOL_LANGUAGES = ['english', 'kinyarwanda', 'french'];
const SCHOOL_TIME_FORMATS = ['12h', '24h'];
// Kept only so a still-legal education_level value always maps to *something*
// on the legacy school_level column (never surfaced in the UI anymore).
const EDUCATION_TO_LEGACY_LEVEL = [
    'nursery' => 'primary', 'primary' => 'primary', 'o_level' => 'secondary',
    'a_level' => 'secondary', 'tvet' => 'tvet', 'mixed' => 'combined',
];

function school_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'short_name' => $row['short_name'],
        'code' => (string) $row['code'],
        'school_type' => (string) ($row['school_type'] ?? 'private'),
        'registration_number' => $row['registration_number'],
        'ministry_registration_number' => $row['ministry_registration_number'],
        'tax_identification_number' => $row['tax_identification_number'],
        'motto' => $row['motto'],
        'vision' => $row['vision'],
        'mission' => $row['mission'],
        'description' => $row['description'],
        'education_level' => (string) ($row['education_level'] ?? 'primary'),
        'ownership' => (string) $row['ownership'],
        'language' => (string) ($row['language'] ?? 'english'),
        'currency' => (string) ($row['currency'] ?? 'RWF'),
        'timezone' => (string) ($row['timezone'] ?? 'Africa/Kigali'),
        'date_format' => (string) ($row['date_format'] ?? 'd/m/Y'),
        'time_format' => (string) ($row['time_format'] ?? '24h'),
        'province' => (string) $row['province'],
        'district' => (string) $row['district'],
        'sector' => $row['sector'],
        'cell' => $row['cell'],
        'village' => $row['village'],
        'country' => (string) ($row['country'] ?? 'Rwanda'),
        'postal_address' => $row['postal_address'],
        'street' => $row['street'],
        'building_name' => $row['building_name'],
        'campus_name' => $row['campus_name'],
        'latitude' => $row['latitude'],
        'longitude' => $row['longitude'],
        'google_maps_link' => $row['google_maps_link'],
        'phone' => $row['phone'],
        'phone2' => $row['phone2'],
        'whatsapp' => $row['whatsapp'],
        'email' => $row['email'],
        'admissions_email' => $row['admissions_email'],
        'finance_email' => $row['finance_email'],
        'support_email' => $row['support_email'],
        'emergency_contact' => $row['emergency_contact'],
        'website' => $row['website'],
        'facebook' => $row['facebook'],
        'instagram' => $row['instagram'],
        'linkedin' => $row['linkedin'],
        'twitter_x' => $row['twitter_x'],
        'youtube' => $row['youtube'],
        'director_name' => $row['director_name'],
        'dos_name' => $row['dos_name'],
        'accountant_name' => $row['accountant_name'],
        'logo_path' => $row['logo_path'],
        'stamp_path' => $row['stamp_path'] ?? null,
        'signature_path' => $row['signature_path'] ?? null,
        'letterhead_path' => $row['letterhead_path'] ?? null,
        'accent_color' => (string) ($row['accent_color'] ?? 'blue'),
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
    $schoolType = (string) ($input['school_type'] ?? '');
    $level = (string) ($input['education_level'] ?? '');
    $ownership = (string) ($input['ownership'] ?? '');
    $language = (string) ($input['language'] ?? 'english');
    $timeFormat = (string) ($input['time_format'] ?? '24h');
    $province = normalize_string($input['province'] ?? '', 100);
    $district = normalize_string($input['district'] ?? '', 100);
    $email = normalize_string((string) ($input['email'] ?? ''), 190);
    $admissionsEmail = normalize_string((string) ($input['admissions_email'] ?? ''), 190);
    $financeEmail = normalize_string((string) ($input['finance_email'] ?? ''), 190);
    $supportEmail = normalize_string((string) ($input['support_email'] ?? ''), 190);

    if ($name === '') {
        $errors['name'] = 'School name is required.';
    }
    if ($code === '' || !preg_match('/^[A-Z0-9._-]{2,30}$/', $code)) {
        $errors['code'] = 'Code must be 2-30 chars: letters, numbers, dot, dash, underscore.';
    }
    if (!in_array($schoolType, SCHOOL_TYPES, true)) {
        $errors['school_type'] = 'Select a valid school type.';
    }
    if (!in_array($level, EDUCATION_LEVELS, true)) {
        $errors['education_level'] = 'Select a valid education level.';
    }
    if (!in_array($ownership, SCHOOL_OWNERSHIPS, true)) {
        $errors['ownership'] = 'Select a valid ownership type.';
    }
    if (!in_array($language, SCHOOL_LANGUAGES, true)) {
        $errors['language'] = 'Select a valid language.';
    }
    if (!in_array($timeFormat, SCHOOL_TIME_FORMATS, true)) {
        $errors['time_format'] = 'Select a valid time format.';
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
    if ($admissionsEmail !== '' && !is_valid_email($admissionsEmail)) {
        $errors['admissions_email'] = 'Invalid email format.';
    }
    if ($financeEmail !== '' && !is_valid_email($financeEmail)) {
        $errors['finance_email'] = 'Invalid email format.';
    }
    if ($supportEmail !== '' && !is_valid_email($supportEmail)) {
        $errors['support_email'] = 'Invalid email format.';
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

function extract_school_fields(array $input): array
{
    $level = (string) ($input['education_level'] ?? 'primary');

    return [
        'name' => normalize_string($input['name'], 190),
        'short_name' => normalize_string((string) ($input['short_name'] ?? ''), 50) ?: null,
        'code' => strtoupper(normalize_string($input['code'], 30)),
        'school_type' => (string) $input['school_type'],
        'registration_number' => normalize_string((string) ($input['registration_number'] ?? ''), 100) ?: null,
        'ministry_registration_number' => normalize_string((string) ($input['ministry_registration_number'] ?? ''), 100) ?: null,
        'tax_identification_number' => normalize_string((string) ($input['tax_identification_number'] ?? ''), 50) ?: null,
        'motto' => normalize_string((string) ($input['motto'] ?? ''), 255) ?: null,
        'vision' => normalize_string((string) ($input['vision'] ?? ''), 2000) ?: null,
        'mission' => normalize_string((string) ($input['mission'] ?? ''), 2000) ?: null,
        'description' => normalize_string((string) ($input['description'] ?? ''), 4000) ?: null,
        'education_level' => $level,
        'school_level' => EDUCATION_TO_LEGACY_LEVEL[$level] ?? 'primary',
        'ownership' => (string) $input['ownership'],
        'language' => (string) ($input['language'] ?? 'english'),
        'currency' => normalize_string((string) ($input['currency'] ?? 'RWF'), 10) ?: 'RWF',
        'timezone' => normalize_string((string) ($input['timezone'] ?? 'Africa/Kigali'), 50) ?: 'Africa/Kigali',
        'date_format' => normalize_string((string) ($input['date_format'] ?? 'd/m/Y'), 20) ?: 'd/m/Y',
        'time_format' => (string) ($input['time_format'] ?? '24h'),
        'province' => normalize_string($input['province'], 100),
        'district' => normalize_string($input['district'], 100),
        'sector' => normalize_string((string) ($input['sector'] ?? ''), 100) ?: null,
        'cell' => normalize_string((string) ($input['cell'] ?? ''), 100) ?: null,
        'village' => normalize_string((string) ($input['village'] ?? ''), 100) ?: null,
        'country' => normalize_string((string) ($input['country'] ?? 'Rwanda'), 100) ?: 'Rwanda',
        'postal_address' => normalize_string((string) ($input['postal_address'] ?? ''), 100) ?: null,
        'street' => normalize_string((string) ($input['street'] ?? ''), 190) ?: null,
        'building_name' => normalize_string((string) ($input['building_name'] ?? ''), 100) ?: null,
        'campus_name' => normalize_string((string) ($input['campus_name'] ?? ''), 100) ?: null,
        'latitude' => isset($input['latitude']) && $input['latitude'] !== '' ? (float) $input['latitude'] : null,
        'longitude' => isset($input['longitude']) && $input['longitude'] !== '' ? (float) $input['longitude'] : null,
        'google_maps_link' => normalize_string((string) ($input['google_maps_link'] ?? ''), 255) ?: null,
        'phone' => normalize_string((string) ($input['phone'] ?? ''), 20) ?: null,
        'phone2' => normalize_string((string) ($input['phone2'] ?? ''), 20) ?: null,
        'whatsapp' => normalize_string((string) ($input['whatsapp'] ?? ''), 20) ?: null,
        'email' => normalize_string((string) ($input['email'] ?? ''), 190) ?: null,
        'admissions_email' => normalize_string((string) ($input['admissions_email'] ?? ''), 190) ?: null,
        'finance_email' => normalize_string((string) ($input['finance_email'] ?? ''), 190) ?: null,
        'support_email' => normalize_string((string) ($input['support_email'] ?? ''), 190) ?: null,
        'emergency_contact' => normalize_string((string) ($input['emergency_contact'] ?? ''), 190) ?: null,
        'website' => normalize_string((string) ($input['website'] ?? ''), 190) ?: null,
        'facebook' => normalize_string((string) ($input['facebook'] ?? ''), 190) ?: null,
        'instagram' => normalize_string((string) ($input['instagram'] ?? ''), 190) ?: null,
        'linkedin' => normalize_string((string) ($input['linkedin'] ?? ''), 190) ?: null,
        'twitter_x' => normalize_string((string) ($input['twitter_x'] ?? ''), 190) ?: null,
        'youtube' => normalize_string((string) ($input['youtube'] ?? ''), 190) ?: null,
        'director_name' => normalize_string((string) ($input['director_name'] ?? ''), 190) ?: null,
        'dos_name' => normalize_string((string) ($input['dos_name'] ?? ''), 190) ?: null,
        'accountant_name' => normalize_string((string) ($input['accountant_name'] ?? ''), 190) ?: null,
    ];
}

function create_school(mysqli $conn, int $actorUserId, array $input): array
{
    $errors = validate_school_input($conn, $input);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $f = extract_school_fields($input);

    $columns = array_keys($f);
    $placeholders = implode(', ', array_fill(0, count($columns), '?'));
    $columnList = implode(', ', $columns);
    $types = '';
    foreach ($columns as $col) {
        $types .= in_array($col, ['latitude', 'longitude'], true) ? 'd' : 's';
    }

    mysqli_begin_transaction($conn);

    $sql = "INSERT INTO schools ($columnList) VALUES ($placeholders)";
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        mysqli_rollback($conn);
        log_app_error('Create school prepare failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create school.'];
    }

    $values = array_values($f);
    mysqli_stmt_bind_param($stmt, $types, ...$values);

    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create school failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create school.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'SCHOOL_CREATE', 'schools', $newId, null, ['name' => $f['name'], 'code' => $f['code']]);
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

    $f = extract_school_fields($input);

    $setClause = implode(', ', array_map(fn ($col) => "$col = ?", array_keys($f)));
    $types = '';
    foreach (array_keys($f) as $col) {
        $types .= in_array($col, ['latitude', 'longitude'], true) ? 'd' : 's';
    }
    $types .= 'i';

    mysqli_begin_transaction($conn);

    $sql = "UPDATE schools SET $setClause, updated_at = CURRENT_TIMESTAMP WHERE id = ?";
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        mysqli_rollback($conn);
        log_app_error('Update school prepare failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update school.'];
    }

    $values = array_values($f);
    $values[] = $schoolId;
    mysqli_stmt_bind_param($stmt, $types, ...$values);

    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Update school failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update school.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'SCHOOL_UPDATE', 'schools', $schoolId, $before, ['name' => $f['name'], 'code' => $f['code']]);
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

// This deployment serves a single school, so the first non-deleted row is
// always "the" school — used for branding the header/sidebar/login screen.
function get_primary_school(mysqli $conn): ?array
{
    $result = mysqli_query($conn, 'SELECT * FROM schools WHERE is_deleted = 0 ORDER BY id LIMIT 1');
    $row = $result ? mysqli_fetch_assoc($result) : null;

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
        $where[] = '(name LIKE ? OR code LIKE ? OR short_name LIKE ?)';
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $types .= 'sss';
    }

    $status = (string) ($filters['status'] ?? '');
    if (in_array($status, SCHOOL_STATUSES, true)) {
        $where[] = 'status = ?';
        $params[] = $status;
        $types .= 's';
    }

    $level = (string) ($filters['education_level'] ?? '');
    if (in_array($level, EDUCATION_LEVELS, true)) {
        $where[] = 'education_level = ?';
        $params[] = $level;
        $types .= 's';
    }

    $ownership = (string) ($filters['ownership'] ?? '');
    if (in_array($ownership, SCHOOL_OWNERSHIPS, true)) {
        $where[] = 'ownership = ?';
        $params[] = $ownership;
        $types .= 's';
    }

    $schoolType = (string) ($filters['school_type'] ?? '');
    if (in_array($schoolType, SCHOOL_TYPES, true)) {
        $where[] = 'school_type = ?';
        $params[] = $schoolType;
        $types .= 's';
    }

    $district = trim((string) ($filters['district'] ?? ''));
    if ($district !== '') {
        $where[] = 'district = ?';
        $params[] = $district;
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
        return ['success' => false, 'message' => 'Unable to archive school.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'SCHOOL_ARCHIVE', 'schools', $schoolId, $before, null);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to archive school.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'School archived.'];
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
        return ['success' => false, 'message' => 'Archived school not found.'];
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

    // Clean up the previous logo file now that the new one is safely saved,
    // so replacing a logo doesn't leave orphaned files behind on every change.
    if (!empty($school['logo_path'])) {
        $oldFile = SCHOOL_LOGO_STORAGE_PATH . '/' . basename((string) $school['logo_path']);
        if (is_file($oldFile)) {
            @unlink($oldFile);
        }
    }

    return ['success' => true, 'message' => 'Logo uploaded.', 'data' => ['logo_path' => $publicPath]];
}

function delete_school_logo(mysqli $conn, int $actorUserId, int $schoolId): array
{
    $school = get_school($conn, $schoolId);
    if ($school === null) {
        return ['success' => false, 'message' => 'School not found.'];
    }

    if (empty($school['logo_path'])) {
        return ['success' => false, 'message' => 'This school has no logo to remove.'];
    }

    $sql = 'UPDATE schools SET logo_path = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $schoolId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to remove logo.'];
    }

    insert_audit_log($conn, $actorUserId, 'SCHOOL_LOGO_DELETE', 'schools', $schoolId, ['logo_path' => $school['logo_path']], null);

    $oldFile = SCHOOL_LOGO_STORAGE_PATH . '/' . basename((string) $school['logo_path']);
    if (is_file($oldFile)) {
        @unlink($oldFile);
    }

    return ['success' => true, 'message' => 'Logo removed.'];
}

function get_school_activity(mysqli $conn, int $schoolId, int $limit = 20): array
{
    $limit = max(1, min(100, $limit));

    $sql = "SELECT al.action, al.created_at, u.full_name
            FROM audit_logs al
            LEFT JOIN users u ON u.id = al.user_id
            WHERE al.table_affected = 'schools' AND al.record_id = ?
            ORDER BY al.id DESC
            LIMIT $limit";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $schoolId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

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
    mysqli_stmt_close($stmt);

    return $rows;
}
