<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/../helpers/upload_helper.php';
require_once __DIR__ . '/class_service.php';
require_once __DIR__ . '/parent_service.php';
require_once __DIR__ . '/student_service.php';

const ADMISSION_STATUSES = ['pending', 'approved', 'rejected', 'waiting_list'];

function admission_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'admission_number' => (string) $row['admission_number'],
        'first_name' => (string) $row['first_name'],
        'middle_name' => $row['middle_name'],
        'last_name' => (string) $row['last_name'],
        'full_name' => implode(' ', array_filter([$row['first_name'], $row['middle_name'] ?? '', $row['last_name']], fn ($part) => trim((string) $part) !== '')),
        'gender' => (string) $row['gender'],
        'date_of_birth' => (string) $row['date_of_birth'],
        'birth_certificate_number' => $row['birth_certificate_number'],
        'nationality' => $row['nationality'],
        'religion' => $row['religion'],
        'photo_path' => $row['photo_path'],
        'national_id' => $row['national_id'],
        'previous_school_name' => $row['previous_school_name'],
        'previous_last_class' => $row['previous_last_class'],
        'previous_year_completed' => isset($row['previous_year_completed']) ? (int) $row['previous_year_completed'] : null,
        'previous_academic_performance' => $row['previous_academic_performance'],
        'previous_reason_for_leaving' => $row['previous_reason_for_leaving'],
        'father_name' => $row['father_name'],
        'mother_name' => $row['mother_name'],
        'guardian_name' => $row['guardian_name'],
        'guardian_relationship' => $row['guardian_relationship'],
        'parent_phone' => $row['parent_phone'],
        'parent_email' => $row['parent_email'],
        'parent_address' => $row['parent_address'],
        'parent_occupation' => $row['parent_occupation'],
        'admission_date' => (string) $row['admission_date'],
        'academic_year_id' => isset($row['academic_year_id']) ? (int) $row['academic_year_id'] : null,
        'academic_year_name' => $row['academic_year_name'] ?? null,
        'class_applying_id' => isset($row['class_applying_id']) ? (int) $row['class_applying_id'] : null,
        'class_applying_name' => $row['class_applying_name'] ?? null,
        'education_level' => $row['education_level'],
        'previous_results' => $row['previous_results'],
        'admission_status' => (string) $row['admission_status'],
        'reviewed_by' => isset($row['reviewed_by']) ? (int) $row['reviewed_by'] : null,
        'reviewer_name' => $row['reviewer_name'] ?? null,
        'reviewed_at' => $row['reviewed_at'],
        'review_notes' => $row['review_notes'],
        'converted_student_id' => isset($row['converted_student_id']) ? (int) $row['converted_student_id'] : null,
        'created_at' => (string) $row['created_at'],
    ];
}

function get_admissions(mysqli $conn, array $filters, int $page = 1, int $perPage = 20): array
{
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = ['a.is_deleted = 0'];
    $params = [];
    $types = '';

    $search = trim((string) ($filters['search'] ?? ''));
    if ($search !== '') {
        $where[] = '(a.first_name LIKE ? OR a.last_name LIKE ? OR a.admission_number LIKE ?)';
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $types .= 'sss';
    }

    $status = (string) ($filters['status'] ?? '');
    if (in_array($status, ADMISSION_STATUSES, true)) {
        $where[] = 'a.admission_status = ?';
        $params[] = $status;
        $types .= 's';
    }

    $classId = (int) ($filters['class_id'] ?? 0);
    if ($classId > 0) {
        $where[] = 'a.class_applying_id = ?';
        $params[] = $classId;
        $types .= 'i';
    }

    $whereSql = implode(' AND ', $where);

    $countSql = "SELECT COUNT(*) AS cnt FROM student_admissions a WHERE $whereSql";
    $countStmt = mysqli_prepare($conn, $countSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $listSql = "SELECT a.*, y.name AS academic_year_name, c.name AS class_applying_name
                FROM student_admissions a
                LEFT JOIN academic_years y ON y.id = a.academic_year_id
                LEFT JOIN classes c ON c.id = a.class_applying_id
                WHERE $whereSql
                ORDER BY a.created_at DESC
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
            $items[] = admission_row_to_array($row);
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

function get_admission(mysqli $conn, int $id): ?array
{
    $sql = "SELECT a.*, y.name AS academic_year_name, c.name AS class_applying_name, u.full_name AS reviewer_name
            FROM student_admissions a
            LEFT JOIN academic_years y ON y.id = a.academic_year_id
            LEFT JOIN classes c ON c.id = a.class_applying_id
            LEFT JOIN users u ON u.id = a.reviewed_by
            WHERE a.id = ? AND a.is_deleted = 0 LIMIT 1";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? admission_row_to_array($row) : null;
}

function generate_unique_admission_number(mysqli $conn): string
{
    $year = date('Y');
    $stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS cnt FROM student_admissions WHERE admission_number LIKE ?");
    $prefix = 'ADM-' . $year . '-';
    $like = $prefix . '%';
    mysqli_stmt_bind_param($stmt, 's', $like);
    mysqli_stmt_execute($stmt);
    $count = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['cnt'] ?? 0);
    mysqli_stmt_close($stmt);

    $sequence = $count + 1;
    while (true) {
        $candidate = $prefix . str_pad((string) $sequence, 5, '0', STR_PAD_LEFT);
        $checkStmt = mysqli_prepare($conn, 'SELECT id FROM student_admissions WHERE admission_number = ? LIMIT 1');
        mysqli_stmt_bind_param($checkStmt, 's', $candidate);
        mysqli_stmt_execute($checkStmt);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
        mysqli_stmt_close($checkStmt);
        if (!$exists) {
            return $candidate;
        }
        $sequence++;
    }
}

function find_duplicate_admission(mysqli $conn, string $firstName, string $lastName, string $dob): ?array
{
    $sql = "SELECT id, admission_number FROM student_admissions
            WHERE LOWER(first_name) = LOWER(?) AND LOWER(last_name) = LOWER(?) AND date_of_birth = ? AND is_deleted = 0
            LIMIT 1";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'sss', $firstName, $lastName, $dob);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if ($row) {
        return ['source' => 'admission', 'id' => (int) $row['id'], 'reference' => $row['admission_number']];
    }

    $sql2 = "SELECT id, student_code FROM students
             WHERE LOWER(first_name) = LOWER(?) AND LOWER(last_name) = LOWER(?) AND date_of_birth = ? AND is_deleted = 0
             LIMIT 1";
    $stmt2 = mysqli_prepare($conn, $sql2);
    mysqli_stmt_bind_param($stmt2, 'sss', $firstName, $lastName, $dob);
    mysqli_stmt_execute($stmt2);
    $row2 = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt2));
    mysqli_stmt_close($stmt2);
    if ($row2) {
        return ['source' => 'student', 'id' => (int) $row2['id'], 'reference' => $row2['student_code']];
    }

    return null;
}

function validate_admission_input(array $input): array
{
    $errors = [];

    $firstName = normalize_string((string) ($input['first_name'] ?? ''), 100);
    $lastName = normalize_string((string) ($input['last_name'] ?? ''), 100);
    $gender = (string) ($input['gender'] ?? '');
    $dob = normalize_string((string) ($input['date_of_birth'] ?? ''), 20);
    $admissionDate = normalize_string((string) ($input['admission_date'] ?? ''), 20);
    $parentEmail = normalize_string((string) ($input['parent_email'] ?? ''), 190);

    if ($firstName === '') {
        $errors['first_name'] = 'First name is required.';
    }
    if ($lastName === '') {
        $errors['last_name'] = 'Last name is required.';
    }
    if (!in_array($gender, STUDENT_GENDERS, true)) {
        $errors['gender'] = 'Select a valid gender.';
    }
    if ($dob === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob)) {
        $errors['date_of_birth'] = 'A valid date of birth is required.';
    }
    if ($admissionDate === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $admissionDate)) {
        $errors['admission_date'] = 'A valid admission date is required.';
    }
    if ($parentEmail !== '' && !is_valid_email($parentEmail)) {
        $errors['parent_email'] = 'Invalid email format.';
    }

    return $errors;
}

function create_admission(mysqli $conn, int $actorUserId, array $input, ?array $photoFile = null): array
{
    $errors = validate_admission_input($input);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $firstName = normalize_string((string) ($input['first_name'] ?? ''), 100);
    $lastName = normalize_string((string) ($input['last_name'] ?? ''), 100);
    $dob = normalize_string((string) ($input['date_of_birth'] ?? ''), 20);

    $duplicate = find_duplicate_admission($conn, $firstName, $lastName, $dob);
    if ($duplicate !== null) {
        return [
            'success' => false,
            'message' => "A matching record already exists ({$duplicate['source']} {$duplicate['reference']}). Verify this isn't a duplicate before creating a new admission.",
            'errors' => ['duplicate' => $duplicate],
        ];
    }

    $photoPath = null;
    if ($photoFile !== null && ($photoFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $uploadResult = secure_upload_file($photoFile, ['image/jpeg', 'image/png'], STUDENT_PHOTO_STORAGE_PATH);
        if (empty($uploadResult['success'])) {
            return ['success' => false, 'message' => (string) $uploadResult['message'], 'errors' => ['photo' => $uploadResult['message']]];
        }
        $photoPath = $uploadResult['data']['stored_name'];
    }

    $admissionNumber = generate_unique_admission_number($conn);

    $educationLevel = (string) ($input['education_level'] ?? '');
    if (!in_array($educationLevel, EDUCATION_LEVELS, true)) {
        $educationLevel = null;
    }

    $fields = [
        'middle_name' => normalize_string((string) ($input['middle_name'] ?? ''), 100) ?: null,
        'birth_certificate_number' => normalize_string((string) ($input['birth_certificate_number'] ?? ''), 50) ?: null,
        'nationality' => normalize_string((string) ($input['nationality'] ?? 'Rwandan'), 100) ?: 'Rwandan',
        'religion' => normalize_string((string) ($input['religion'] ?? ''), 100) ?: null,
        'national_id' => normalize_string((string) ($input['national_id'] ?? ''), 50) ?: null,
        'previous_school_name' => normalize_string((string) ($input['previous_school_name'] ?? ''), 190) ?: null,
        'previous_last_class' => normalize_string((string) ($input['previous_last_class'] ?? ''), 50) ?: null,
        'previous_academic_performance' => normalize_string((string) ($input['previous_academic_performance'] ?? ''), 100) ?: null,
        'previous_reason_for_leaving' => normalize_string((string) ($input['previous_reason_for_leaving'] ?? ''), 255) ?: null,
        'father_name' => normalize_string((string) ($input['father_name'] ?? ''), 190) ?: null,
        'mother_name' => normalize_string((string) ($input['mother_name'] ?? ''), 190) ?: null,
        'guardian_name' => normalize_string((string) ($input['guardian_name'] ?? ''), 190) ?: null,
        'guardian_relationship' => normalize_string((string) ($input['guardian_relationship'] ?? ''), 50) ?: null,
        'parent_phone' => normalize_string((string) ($input['parent_phone'] ?? ''), 20) ?: null,
        'parent_email' => normalize_string((string) ($input['parent_email'] ?? ''), 190) ?: null,
        'parent_address' => normalize_string((string) ($input['parent_address'] ?? ''), 255) ?: null,
        'parent_occupation' => normalize_string((string) ($input['parent_occupation'] ?? ''), 100) ?: null,
        'previous_results' => normalize_string((string) ($input['previous_results'] ?? ''), 255) ?: null,
    ];

    $previousYear = (int) ($input['previous_year_completed'] ?? 0) ?: null;
    $academicYearId = (int) ($input['academic_year_id'] ?? 0) ?: null;
    $classApplyingId = (int) ($input['class_applying_id'] ?? 0) ?: null;
    $gender = (string) ($input['gender'] ?? '');
    $admissionDate = normalize_string((string) ($input['admission_date'] ?? ''), 20);

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO student_admissions (
                admission_number, first_name, middle_name, last_name, gender, date_of_birth,
                birth_certificate_number, nationality, religion, photo_path, national_id,
                previous_school_name, previous_last_class, previous_year_completed, previous_academic_performance, previous_reason_for_leaving,
                father_name, mother_name, guardian_name, guardian_relationship, parent_phone, parent_email, parent_address, parent_occupation,
                admission_date, academic_year_id, class_applying_id, education_level, previous_results, created_by
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param(
        $stmt,
        'sssssssssssssisssssssssssiissi',
        $admissionNumber, $firstName, $fields['middle_name'], $lastName, $gender, $dob,
        $fields['birth_certificate_number'], $fields['nationality'], $fields['religion'], $photoPath, $fields['national_id'],
        $fields['previous_school_name'], $fields['previous_last_class'], $previousYear, $fields['previous_academic_performance'], $fields['previous_reason_for_leaving'],
        $fields['father_name'], $fields['mother_name'], $fields['guardian_name'], $fields['guardian_relationship'], $fields['parent_phone'], $fields['parent_email'], $fields['parent_address'], $fields['parent_occupation'],
        $admissionDate, $academicYearId, $classApplyingId, $educationLevel, $fields['previous_results'], $actorUserId
    );
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create admission failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create admission.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'ADMISSION_CREATE', 'student_admissions', $newId, null, ['admission_number' => $admissionNumber, 'name' => "$firstName $lastName"]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create admission.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Admission created.', 'data' => ['id' => $newId, 'admission_number' => $admissionNumber]];
}

function update_admission(mysqli $conn, int $actorUserId, int $id, array $input): array
{
    $before = get_admission($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Admission not found.'];
    }
    if ($before['converted_student_id'] !== null) {
        return ['success' => false, 'message' => 'This admission has already been registered and can no longer be edited.'];
    }

    $errors = validate_admission_input($input);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $firstName = normalize_string((string) ($input['first_name'] ?? ''), 100);
    $lastName = normalize_string((string) ($input['last_name'] ?? ''), 100);
    $gender = (string) ($input['gender'] ?? '');
    $dob = normalize_string((string) ($input['date_of_birth'] ?? ''), 20);
    $admissionDate = normalize_string((string) ($input['admission_date'] ?? ''), 20);

    $educationLevel = (string) ($input['education_level'] ?? '');
    if (!in_array($educationLevel, EDUCATION_LEVELS, true)) {
        $educationLevel = null;
    }
    $previousYear = (int) ($input['previous_year_completed'] ?? 0) ?: null;
    $academicYearId = (int) ($input['academic_year_id'] ?? 0) ?: null;
    $classApplyingId = (int) ($input['class_applying_id'] ?? 0) ?: null;

    $fields = [
        'middle_name' => normalize_string((string) ($input['middle_name'] ?? ''), 100) ?: null,
        'birth_certificate_number' => normalize_string((string) ($input['birth_certificate_number'] ?? ''), 50) ?: null,
        'nationality' => normalize_string((string) ($input['nationality'] ?? 'Rwandan'), 100) ?: 'Rwandan',
        'religion' => normalize_string((string) ($input['religion'] ?? ''), 100) ?: null,
        'national_id' => normalize_string((string) ($input['national_id'] ?? ''), 50) ?: null,
        'previous_school_name' => normalize_string((string) ($input['previous_school_name'] ?? ''), 190) ?: null,
        'previous_last_class' => normalize_string((string) ($input['previous_last_class'] ?? ''), 50) ?: null,
        'previous_academic_performance' => normalize_string((string) ($input['previous_academic_performance'] ?? ''), 100) ?: null,
        'previous_reason_for_leaving' => normalize_string((string) ($input['previous_reason_for_leaving'] ?? ''), 255) ?: null,
        'father_name' => normalize_string((string) ($input['father_name'] ?? ''), 190) ?: null,
        'mother_name' => normalize_string((string) ($input['mother_name'] ?? ''), 190) ?: null,
        'guardian_name' => normalize_string((string) ($input['guardian_name'] ?? ''), 190) ?: null,
        'guardian_relationship' => normalize_string((string) ($input['guardian_relationship'] ?? ''), 50) ?: null,
        'parent_phone' => normalize_string((string) ($input['parent_phone'] ?? ''), 20) ?: null,
        'parent_email' => normalize_string((string) ($input['parent_email'] ?? ''), 190) ?: null,
        'parent_address' => normalize_string((string) ($input['parent_address'] ?? ''), 255) ?: null,
        'parent_occupation' => normalize_string((string) ($input['parent_occupation'] ?? ''), 100) ?: null,
        'previous_results' => normalize_string((string) ($input['previous_results'] ?? ''), 255) ?: null,
    ];

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE student_admissions SET
                first_name = ?, middle_name = ?, last_name = ?, gender = ?, date_of_birth = ?,
                birth_certificate_number = ?, nationality = ?, religion = ?, national_id = ?,
                previous_school_name = ?, previous_last_class = ?, previous_year_completed = ?, previous_academic_performance = ?, previous_reason_for_leaving = ?,
                father_name = ?, mother_name = ?, guardian_name = ?, guardian_relationship = ?, parent_phone = ?, parent_email = ?, parent_address = ?, parent_occupation = ?,
                admission_date = ?, academic_year_id = ?, class_applying_id = ?, education_level = ?, previous_results = ?,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param(
        $stmt,
        'sssssssssssisssssssssssiissi',
        $firstName, $fields['middle_name'], $lastName, $gender, $dob,
        $fields['birth_certificate_number'], $fields['nationality'], $fields['religion'], $fields['national_id'],
        $fields['previous_school_name'], $fields['previous_last_class'], $previousYear, $fields['previous_academic_performance'], $fields['previous_reason_for_leaving'],
        $fields['father_name'], $fields['mother_name'], $fields['guardian_name'], $fields['guardian_relationship'], $fields['parent_phone'], $fields['parent_email'], $fields['parent_address'], $fields['parent_occupation'],
        $admissionDate, $academicYearId, $classApplyingId, $educationLevel, $fields['previous_results'],
        $id
    );
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Update admission failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update admission.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'ADMISSION_UPDATE', 'student_admissions', $id, $before, ['name' => "$firstName $lastName"]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update admission.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Admission updated.'];
}

function delete_admission(mysqli $conn, int $actorUserId, int $id): array
{
    $admission = get_admission($conn, $id);
    if ($admission === null) {
        return ['success' => false, 'message' => 'Admission not found.'];
    }
    if ($admission['converted_student_id'] !== null) {
        return ['success' => false, 'message' => 'This admission has already been registered and cannot be deleted.'];
    }

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE student_admissions SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete admission.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'ADMISSION_DELETE', 'student_admissions', $id, $admission, null);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete admission.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Admission deleted.'];
}

function review_admission(mysqli $conn, int $actorUserId, int $id, string $newStatus, ?string $notes): array
{
    if (!in_array($newStatus, ['approved', 'rejected', 'waiting_list'], true)) {
        return ['success' => false, 'message' => 'Invalid review decision.'];
    }

    $admission = get_admission($conn, $id);
    if ($admission === null) {
        return ['success' => false, 'message' => 'Admission not found.'];
    }
    if ($admission['converted_student_id'] !== null) {
        return ['success' => false, 'message' => 'This admission has already been registered.'];
    }

    $notes = normalize_string((string) $notes, 500) ?: null;

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE student_admissions SET admission_status = ?, reviewed_by = ?, reviewed_at = CURRENT_TIMESTAMP, review_notes = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'sisi', $newStatus, $actorUserId, $notes, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update admission status.'];
    }

    $action = 'ADMISSION_' . strtoupper($newStatus === 'waiting_list' ? 'WAITLISTED' : $newStatus);
    $auditOk = insert_audit_log($conn, $actorUserId, $action, 'student_admissions', $id, ['admission_status' => $admission['admission_status']], ['admission_status' => $newStatus, 'notes' => $notes]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update admission status.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Admission ' . str_replace('_', ' ', $newStatus) . '.'];
}

function generate_unique_student_code(mysqli $conn): string
{
    $year = date('Y');
    $prefix = 'STU-' . $year . '-';
    $stmt = mysqli_prepare($conn, 'SELECT COUNT(*) AS cnt FROM students WHERE student_code LIKE ?');
    $like = $prefix . '%';
    mysqli_stmt_bind_param($stmt, 's', $like);
    mysqli_stmt_execute($stmt);
    $count = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['cnt'] ?? 0);
    mysqli_stmt_close($stmt);

    $sequence = $count + 1;
    while (true) {
        $candidate = $prefix . str_pad((string) $sequence, 5, '0', STR_PAD_LEFT);
        $checkStmt = mysqli_prepare($conn, 'SELECT id FROM students WHERE student_code = ? LIMIT 1');
        mysqli_stmt_bind_param($checkStmt, 's', $candidate);
        mysqli_stmt_execute($checkStmt);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
        mysqli_stmt_close($checkStmt);
        if (!$exists) {
            return $candidate;
        }
        $sequence++;
    }
}

function register_student_from_admission(mysqli $conn, int $actorUserId, int $admissionId, array $input): array
{
    $admission = get_admission($conn, $admissionId);
    if ($admission === null) {
        return ['success' => false, 'message' => 'Admission not found.'];
    }
    if ($admission['admission_status'] !== 'approved') {
        return ['success' => false, 'message' => 'Only an approved admission can be registered.'];
    }
    if ($admission['converted_student_id'] !== null) {
        return ['success' => false, 'message' => 'This admission has already been registered.'];
    }

    $academicYearId = (int) ($input['academic_year_id'] ?? 0);
    $classId = (int) ($input['class_id'] ?? 0);
    $streamId = (int) ($input['stream_id'] ?? 0) ?: null;
    $errors = [];
    if ($academicYearId <= 0) {
        $errors['academic_year_id'] = 'Academic year is required.';
    }
    if ($classId <= 0) {
        $errors['class_id'] = 'Class is required.';
    }
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $boardingStatus = (string) ($input['boarding_status'] ?? 'day');
    if (!in_array($boardingStatus, ['day', 'boarding'], true)) {
        $boardingStatus = 'day';
    }
    $scholarshipStatus = (string) ($input['scholarship_status'] ?? 'none');
    if (!in_array($scholarshipStatus, ['none', 'partial', 'full'], true)) {
        $scholarshipStatus = 'none';
    }
    $feeCategory = normalize_string((string) ($input['fee_category'] ?? ''), 50) ?: null;
    $enrollmentDate = normalize_string((string) ($input['enrollment_date'] ?? ''), 20) ?: date('Y-m-d');

    $studentCode = generate_unique_student_code($conn);
    $admissionNumber = $admission['admission_number'];

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO students (
                admission_id, student_code, admission_number, first_name, middle_name, last_name, gender, date_of_birth,
                birth_certificate_number, national_id, nationality, religion, photo_path,
                boarding_status, scholarship_status, fee_category, status, created_by
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'active\', ?)';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param(
        $stmt,
        'isssssssssssssssi',
        $admissionId, $studentCode, $admissionNumber, $admission['first_name'], $admission['middle_name'], $admission['last_name'], $admission['gender'], $admission['date_of_birth'],
        $admission['birth_certificate_number'], $admission['national_id'], $admission['nationality'], $admission['religion'], $admission['photo_path'],
        $boardingStatus, $scholarshipStatus, $feeCategory, $actorUserId
    );
    $ok = mysqli_stmt_execute($stmt);
    $studentId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Register student failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to register student.'];
    }

    $enrollSql = 'INSERT INTO student_enrollments (student_id, academic_year_id, class_id, stream_id, enrollment_date, status, is_current, created_by)
                  VALUES (?, ?, ?, ?, ?, \'active\', 1, ?)';
    $enrollStmt = mysqli_prepare($conn, $enrollSql);
    mysqli_stmt_bind_param($enrollStmt, 'iiiisi', $studentId, $academicYearId, $classId, $streamId, $enrollmentDate, $actorUserId);
    $enrollOk = mysqli_stmt_execute($enrollStmt);
    mysqli_stmt_close($enrollStmt);

    if (!$enrollOk) {
        mysqli_rollback($conn);
        log_app_error('Create initial enrollment failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to enroll student in a class.'];
    }

    $markStmt = mysqli_prepare($conn, 'UPDATE student_admissions SET converted_student_id = ? WHERE id = ?');
    mysqli_stmt_bind_param($markStmt, 'ii', $studentId, $admissionId);
    $markOk = mysqli_stmt_execute($markStmt);
    mysqli_stmt_close($markStmt);

    if (!$markOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to finalize registration.'];
    }

    // Auto-create parent/guardian records from whatever was captured at
    // admission time, so the student isn't left with zero linked guardians.
    // Additional guardians can be linked later from the Parents module.
    $guardianCandidates = [
        ['name' => $admission['father_name'], 'relationship' => 'father', 'primary' => false],
        ['name' => $admission['mother_name'], 'relationship' => 'mother', 'primary' => false],
        ['name' => $admission['guardian_name'], 'relationship' => 'guardian', 'primary' => true],
    ];
    $anyPrimarySet = false;
    foreach ($guardianCandidates as $candidate) {
        $name = trim((string) ($candidate['name'] ?? ''));
        if ($name === '') {
            continue;
        }

        $parentStmt = mysqli_prepare($conn, 'INSERT INTO parents (full_name, phone, email, address, occupation, created_by) VALUES (?, ?, ?, ?, ?, ?)');
        mysqli_stmt_bind_param(
            $parentStmt,
            'sssssi',
            $name, $admission['parent_phone'], $admission['parent_email'], $admission['parent_address'], $admission['parent_occupation'], $actorUserId
        );
        $parentOk = mysqli_stmt_execute($parentStmt);
        $parentId = (int) mysqli_insert_id($conn);
        mysqli_stmt_close($parentStmt);

        if (!$parentOk) {
            mysqli_rollback($conn);
            log_app_error('Auto-create guardian failed: ' . mysqli_error($conn));
            return ['success' => false, 'message' => 'Unable to link guardian records.'];
        }

        $isPrimary = $candidate['primary'] && !$anyPrimarySet;
        $relSql = 'INSERT INTO student_parent_relationships (student_id, parent_id, relationship_type, is_primary_contact, is_emergency_contact, receive_notifications) VALUES (?, ?, ?, ?, 1, 1)';
        $relStmt = mysqli_prepare($conn, $relSql);
        $primaryInt = $isPrimary ? 1 : 0;
        mysqli_stmt_bind_param($relStmt, 'iisi', $studentId, $parentId, $candidate['relationship'], $primaryInt);
        $relOk = mysqli_stmt_execute($relStmt);
        mysqli_stmt_close($relStmt);

        if (!$relOk) {
            mysqli_rollback($conn);
            log_app_error('Auto-link guardian failed: ' . mysqli_error($conn));
            return ['success' => false, 'message' => 'Unable to link guardian records.'];
        }

        if ($isPrimary) {
            $anyPrimarySet = true;
        }
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'STUDENT_REGISTER', 'students', $studentId, ['admission_id' => $admissionId], ['student_code' => $studentCode]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to finalize registration.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Student registered.', 'data' => ['student_id' => $studentId, 'student_code' => $studentCode]];
}
