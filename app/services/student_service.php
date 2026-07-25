<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/../helpers/upload_helper.php';
require_once __DIR__ . '/class_service.php';

const STUDENT_GENDERS = ['male', 'female', 'other'];
const STUDENT_STATUSES = ['active', 'transferred', 'graduated', 'withdrawn', 'archived'];
const BOARDING_STATUSES = ['day', 'boarding'];
const SCHOLARSHIP_STATUSES = ['none', 'partial', 'full'];
const STUDENT_DOCUMENT_TYPES = ['birth_certificate', 'report_card', 'passport_photo', 'medical_certificate', 'national_id', 'transfer_letter', 'certificate', 'other'];

function student_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'admission_id' => isset($row['admission_id']) ? (int) $row['admission_id'] : null,
        'user_id' => isset($row['user_id']) && $row['user_id'] !== null ? (int) $row['user_id'] : null,
        'student_code' => (string) $row['student_code'],
        'admission_number' => $row['admission_number'],
        'first_name' => (string) $row['first_name'],
        'middle_name' => $row['middle_name'],
        'last_name' => (string) $row['last_name'],
        'full_name' => implode(' ', array_filter([$row['first_name'], $row['middle_name'] ?? '', $row['last_name']], fn ($part) => trim((string) $part) !== '')),
        'gender' => (string) $row['gender'],
        'date_of_birth' => (string) $row['date_of_birth'],
        'birth_certificate_number' => $row['birth_certificate_number'],
        'national_id' => $row['national_id'],
        'nationality' => $row['nationality'],
        'religion' => $row['religion'],
        'photo_path' => $row['photo_path'],
        'country' => $row['country'],
        'province' => $row['province'],
        'district' => $row['district'],
        'sector' => $row['sector'],
        'cell' => $row['cell'],
        'village' => $row['village'],
        'street' => $row['street'],
        'emergency_contact_name' => $row['emergency_contact_name'],
        'emergency_contact_relationship' => $row['emergency_contact_relationship'],
        'emergency_contact_phone' => $row['emergency_contact_phone'],
        'emergency_contact_email' => $row['emergency_contact_email'],
        'boarding_status' => (string) $row['boarding_status'],
        'scholarship_status' => (string) $row['scholarship_status'],
        'fee_category' => $row['fee_category'],
        'status' => (string) $row['status'],
        'class_name' => $row['class_name'] ?? null,
        'stream_name' => $row['stream_name'] ?? null,
        'academic_year_name' => $row['academic_year_name'] ?? null,
        'created_at' => (string) $row['created_at'],
    ];
}

function get_students(mysqli $conn, array $filters, int $page = 1, int $perPage = 20): array
{
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = ['s.is_deleted = 0'];
    $params = [];
    $types = '';

    $search = trim((string) ($filters['search'] ?? ''));
    if ($search !== '') {
        $where[] = '(s.first_name LIKE ? OR s.last_name LIKE ? OR s.student_code LIKE ? OR s.admission_number LIKE ?)';
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $types .= 'ssss';
    }

    $gender = (string) ($filters['gender'] ?? '');
    if (in_array($gender, STUDENT_GENDERS, true)) {
        $where[] = 's.gender = ?';
        $params[] = $gender;
        $types .= 's';
    }

    $status = (string) ($filters['status'] ?? '');
    if (in_array($status, STUDENT_STATUSES, true)) {
        $where[] = 's.status = ?';
        $params[] = $status;
        $types .= 's';
    }

    $classId = (int) ($filters['class_id'] ?? 0);
    if ($classId > 0) {
        $where[] = 'e.class_id = ?';
        $params[] = $classId;
        $types .= 'i';
    }

    $streamId = (int) ($filters['stream_id'] ?? 0);
    if ($streamId > 0) {
        $where[] = 'e.stream_id = ?';
        $params[] = $streamId;
        $types .= 'i';
    }

    $academicYearId = (int) ($filters['academic_year_id'] ?? 0);
    if ($academicYearId > 0) {
        $where[] = 'e.academic_year_id = ?';
        $params[] = $academicYearId;
        $types .= 'i';
    }

    $whereSql = implode(' AND ', $where);
    $joinSql = 'LEFT JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0';

    $countSql = "SELECT COUNT(*) AS cnt FROM students s $joinSql WHERE $whereSql";
    $countStmt = mysqli_prepare($conn, $countSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $listSql = "SELECT s.*, c.name AS class_name, st.name AS stream_name, y.name AS academic_year_name
                FROM students s
                $joinSql
                LEFT JOIN classes c ON c.id = e.class_id
                LEFT JOIN class_streams st ON st.id = e.stream_id
                LEFT JOIN academic_years y ON y.id = e.academic_year_id
                WHERE $whereSql
                ORDER BY s.created_at DESC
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
            $items[] = student_row_to_array($row);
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

function get_student(mysqli $conn, int $id): ?array
{
    $sql = "SELECT s.*, c.name AS class_name, st.name AS stream_name, y.name AS academic_year_name
            FROM students s
            LEFT JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
            LEFT JOIN classes c ON c.id = e.class_id
            LEFT JOIN class_streams st ON st.id = e.stream_id
            LEFT JOIN academic_years y ON y.id = e.academic_year_id
            WHERE s.id = ? AND s.is_deleted = 0 LIMIT 1";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? student_row_to_array($row) : null;
}

function update_student(mysqli $conn, int $actorUserId, int $id, array $input): array
{
    $before = get_student($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Student not found.'];
    }

    $errors = [];
    $firstName = normalize_string((string) ($input['first_name'] ?? ''), 100);
    $lastName = normalize_string((string) ($input['last_name'] ?? ''), 100);
    $gender = (string) ($input['gender'] ?? '');
    $dob = normalize_string((string) ($input['date_of_birth'] ?? ''), 20);
    $emergencyEmail = normalize_string((string) ($input['emergency_contact_email'] ?? ''), 190);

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
    if ($emergencyEmail !== '' && !is_valid_email($emergencyEmail)) {
        $errors['emergency_contact_email'] = 'Invalid email format.';
    }
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $boardingStatus = (string) ($input['boarding_status'] ?? 'day');
    if (!in_array($boardingStatus, BOARDING_STATUSES, true)) {
        $boardingStatus = 'day';
    }
    $scholarshipStatus = (string) ($input['scholarship_status'] ?? 'none');
    if (!in_array($scholarshipStatus, SCHOLARSHIP_STATUSES, true)) {
        $scholarshipStatus = 'none';
    }

    $fields = [
        'middle_name' => normalize_string((string) ($input['middle_name'] ?? ''), 100) ?: null,
        'birth_certificate_number' => normalize_string((string) ($input['birth_certificate_number'] ?? ''), 50) ?: null,
        'national_id' => normalize_string((string) ($input['national_id'] ?? ''), 50) ?: null,
        'nationality' => normalize_string((string) ($input['nationality'] ?? 'Rwandan'), 100) ?: 'Rwandan',
        'religion' => normalize_string((string) ($input['religion'] ?? ''), 100) ?: null,
        'country' => normalize_string((string) ($input['country'] ?? 'Rwanda'), 100) ?: 'Rwanda',
        'province' => normalize_string((string) ($input['province'] ?? ''), 100) ?: null,
        'district' => normalize_string((string) ($input['district'] ?? ''), 100) ?: null,
        'sector' => normalize_string((string) ($input['sector'] ?? ''), 100) ?: null,
        'cell' => normalize_string((string) ($input['cell'] ?? ''), 100) ?: null,
        'village' => normalize_string((string) ($input['village'] ?? ''), 100) ?: null,
        'street' => normalize_string((string) ($input['street'] ?? ''), 190) ?: null,
        'emergency_contact_name' => normalize_string((string) ($input['emergency_contact_name'] ?? ''), 190) ?: null,
        'emergency_contact_relationship' => normalize_string((string) ($input['emergency_contact_relationship'] ?? ''), 50) ?: null,
        'emergency_contact_phone' => normalize_string((string) ($input['emergency_contact_phone'] ?? ''), 20) ?: null,
        'emergency_contact_email' => $emergencyEmail ?: null,
        'fee_category' => normalize_string((string) ($input['fee_category'] ?? ''), 50) ?: null,
    ];

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE students SET
                first_name = ?, middle_name = ?, last_name = ?, gender = ?, date_of_birth = ?,
                birth_certificate_number = ?, national_id = ?, nationality = ?, religion = ?,
                country = ?, province = ?, district = ?, sector = ?, cell = ?, village = ?, street = ?,
                emergency_contact_name = ?, emergency_contact_relationship = ?, emergency_contact_phone = ?, emergency_contact_email = ?,
                boarding_status = ?, scholarship_status = ?, fee_category = ?,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param(
        $stmt,
        'sssssssssssssssssssssssi',
        $firstName, $fields['middle_name'], $lastName, $gender, $dob,
        $fields['birth_certificate_number'], $fields['national_id'], $fields['nationality'], $fields['religion'],
        $fields['country'], $fields['province'], $fields['district'], $fields['sector'], $fields['cell'], $fields['village'], $fields['street'],
        $fields['emergency_contact_name'], $fields['emergency_contact_relationship'], $fields['emergency_contact_phone'], $fields['emergency_contact_email'],
        $boardingStatus, $scholarshipStatus, $fields['fee_category'],
        $id
    );
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Update student failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update student.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'STUDENT_UPDATE', 'students', $id, $before, ['name' => "$firstName $lastName"]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update student.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Student updated.'];
}

function set_student_status(mysqli $conn, int $actorUserId, int $id, string $newStatus): array
{
    if (!in_array($newStatus, STUDENT_STATUSES, true)) {
        return ['success' => false, 'message' => 'Invalid status.'];
    }

    $before = get_student($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Student not found.'];
    }

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE students SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'si', $newStatus, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update student status.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'STUDENT_STATUS_CHANGE', 'students', $id, ['status' => $before['status']], ['status' => $newStatus]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update student status.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Student status updated to ' . str_replace('_', ' ', $newStatus) . '.'];
}

function get_enrollment_history(mysqli $conn, int $studentId): array
{
    $sql = "SELECT e.*, c.name AS class_name, st.name AS stream_name, y.name AS academic_year_name
            FROM student_enrollments e
            LEFT JOIN classes c ON c.id = e.class_id
            LEFT JOIN class_streams st ON st.id = e.stream_id
            LEFT JOIN academic_years y ON y.id = e.academic_year_id
            WHERE e.student_id = ? AND e.is_deleted = 0
            ORDER BY e.is_current DESC, e.enrollment_date DESC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $studentId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = [
                'id' => (int) $row['id'],
                'academic_year_name' => $row['academic_year_name'],
                'class_name' => $row['class_name'],
                'stream_name' => $row['stream_name'],
                'enrollment_date' => $row['enrollment_date'],
                'status' => (string) $row['status'],
                'is_current' => ((int) $row['is_current']) === 1,
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function change_student_enrollment(mysqli $conn, int $actorUserId, int $studentId, int $academicYearId, int $classId, ?int $streamId, string $status): array
{
    if (get_student($conn, $studentId) === null) {
        return ['success' => false, 'message' => 'Student not found.'];
    }
    if ($academicYearId <= 0 || $classId <= 0) {
        return ['success' => false, 'message' => 'Academic year and class are required.'];
    }

    mysqli_begin_transaction($conn);

    $clearStmt = mysqli_prepare($conn, 'UPDATE student_enrollments SET is_current = 0 WHERE student_id = ? AND is_current = 1');
    mysqli_stmt_bind_param($clearStmt, 'i', $studentId);
    mysqli_stmt_execute($clearStmt);
    mysqli_stmt_close($clearStmt);

    $sql = 'INSERT INTO student_enrollments (student_id, academic_year_id, class_id, stream_id, enrollment_date, status, is_current, created_by)
            VALUES (?, ?, ?, ?, CURDATE(), ?, 1, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'iiiisi', $studentId, $academicYearId, $classId, $streamId, $status, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Change enrollment failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to change class.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'STUDENT_ENROLLMENT_CHANGE', 'student_enrollments', $newId, null, ['student_id' => $studentId, 'class_id' => $classId, 'stream_id' => $streamId]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to change class.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Class updated.'];
}

function document_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'student_id' => (int) $row['student_id'],
        'document_type' => (string) $row['document_type'],
        'file_path' => (string) $row['file_path'],
        'original_name' => $row['original_name'],
        'notes' => $row['notes'],
        'uploaded_by' => isset($row['uploaded_by']) ? (int) $row['uploaded_by'] : null,
        'uploader_name' => $row['uploader_name'] ?? null,
        'created_at' => (string) $row['created_at'],
    ];
}

function get_student_documents(mysqli $conn, int $studentId): array
{
    $sql = "SELECT d.*, u.full_name AS uploader_name
            FROM student_documents d
            LEFT JOIN users u ON u.id = d.uploaded_by
            WHERE d.student_id = ? AND d.is_deleted = 0
            ORDER BY d.created_at DESC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $studentId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = document_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_student_document(mysqli $conn, int $id): ?array
{
    $sql = 'SELECT * FROM student_documents WHERE id = ? AND is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? document_row_to_array($row) : null;
}

function upload_student_document(mysqli $conn, int $actorUserId, int $studentId, string $documentType, array $file, ?string $notes): array
{
    if (get_student($conn, $studentId) === null) {
        return ['success' => false, 'message' => 'Student not found.'];
    }
    if (!in_array($documentType, STUDENT_DOCUMENT_TYPES, true)) {
        return ['success' => false, 'message' => 'Select a valid document type.', 'errors' => ['document_type' => 'Invalid.']];
    }

    $result = secure_upload_file($file, ['image/jpeg', 'image/png', 'application/pdf'], STUDENT_DOCUMENT_STORAGE_PATH);
    if (empty($result['success'])) {
        return $result;
    }

    $originalName = normalize_string((string) ($file['name'] ?? ''), 255) ?: null;
    $notes = normalize_string((string) $notes, 255) ?: null;
    $storedName = $result['data']['stored_name'];

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO student_documents (student_id, document_type, file_path, original_name, notes, uploaded_by) VALUES (?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'issssi', $studentId, $documentType, $storedName, $originalName, $notes, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Upload student document failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to save document.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'STUDENT_DOCUMENT_UPLOAD', 'student_documents', $newId, null, ['student_id' => $studentId, 'document_type' => $documentType]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to save document.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Document uploaded.', 'data' => ['id' => $newId]];
}

function archive_student_document(mysqli $conn, int $actorUserId, int $id): array
{
    $document = get_student_document($conn, $id);
    if ($document === null) {
        return ['success' => false, 'message' => 'Document not found.'];
    }

    $sql = 'UPDATE student_documents SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to archive document.'];
    }

    insert_audit_log($conn, $actorUserId, 'STUDENT_DOCUMENT_ARCHIVE', 'student_documents', $id, $document, null);

    return ['success' => true, 'message' => 'Document archived.'];
}

function upload_student_photo(mysqli $conn, int $actorUserId, int $studentId, array $file): array
{
    $sql = 'SELECT photo_path FROM students WHERE id = ? AND is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $studentId);
    mysqli_stmt_execute($stmt);
    $target = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if ($target === null) {
        return ['success' => false, 'message' => 'Student not found.'];
    }

    $result = secure_upload_file($file, ['image/jpeg', 'image/png'], STUDENT_PHOTO_STORAGE_PATH);
    if (empty($result['success'])) {
        return $result;
    }
    $storedName = $result['data']['stored_name'];

    $updateStmt = mysqli_prepare($conn, 'UPDATE students SET photo_path = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($updateStmt, 'si', $storedName, $studentId);
    $ok = mysqli_stmt_execute($updateStmt);
    mysqli_stmt_close($updateStmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to save photo.'];
    }

    insert_audit_log($conn, $actorUserId, 'STUDENT_PHOTO_UPDATE', 'students', $studentId, ['photo_path' => $target['photo_path']], ['photo_path' => $storedName]);

    if (!empty($target['photo_path'])) {
        $oldFile = STUDENT_PHOTO_STORAGE_PATH . '/' . basename((string) $target['photo_path']);
        if (is_file($oldFile)) {
            @unlink($oldFile);
        }
    }

    return ['success' => true, 'message' => 'Photo uploaded.', 'data' => ['photo_path' => $storedName]];
}

function delete_student_photo(mysqli $conn, int $actorUserId, int $studentId): array
{
    $sql = 'SELECT photo_path FROM students WHERE id = ? LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $studentId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$row || empty($row['photo_path'])) {
        return ['success' => false, 'message' => 'This student has no photo to remove.'];
    }

    $updateStmt = mysqli_prepare($conn, 'UPDATE students SET photo_path = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($updateStmt, 'i', $studentId);
    $ok = mysqli_stmt_execute($updateStmt);
    mysqli_stmt_close($updateStmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to remove photo.'];
    }

    insert_audit_log($conn, $actorUserId, 'STUDENT_PHOTO_DELETE', 'students', $studentId, ['photo_path' => $row['photo_path']], null);

    $oldFile = STUDENT_PHOTO_STORAGE_PATH . '/' . basename((string) $row['photo_path']);
    if (is_file($oldFile)) {
        @unlink($oldFile);
    }

    return ['success' => true, 'message' => 'Photo removed.'];
}

function get_student_timeline(mysqli $conn, int $studentId, int $limit = 40): array
{
    $limit = max(1, min(200, $limit));

    $admissionStmt = mysqli_prepare($conn, 'SELECT admission_id FROM students WHERE id = ? LIMIT 1');
    mysqli_stmt_bind_param($admissionStmt, 'i', $studentId);
    mysqli_stmt_execute($admissionStmt);
    $admissionRow = mysqli_fetch_assoc(mysqli_stmt_get_result($admissionStmt));
    mysqli_stmt_close($admissionStmt);
    $admissionId = $admissionRow ? (int) ($admissionRow['admission_id'] ?? 0) : 0;

    $branches = [
        "(SELECT al.action, al.created_at, u.full_name AS actor FROM audit_logs al LEFT JOIN users u ON u.id = al.user_id WHERE al.table_affected = 'students' AND al.record_id = ?)",
        "(SELECT al.action, al.created_at, u.full_name AS actor FROM audit_logs al LEFT JOIN users u ON u.id = al.user_id WHERE al.table_affected = 'student_enrollments' AND al.record_id IN (SELECT id FROM student_enrollments WHERE student_id = ?))",
        "(SELECT al.action, al.created_at, u.full_name AS actor FROM audit_logs al LEFT JOIN users u ON u.id = al.user_id WHERE al.table_affected = 'student_documents' AND al.record_id IN (SELECT id FROM student_documents WHERE student_id = ?))",
        "(SELECT al.action, al.created_at, u.full_name AS actor FROM audit_logs al LEFT JOIN users u ON u.id = al.user_id WHERE al.table_affected = 'student_parent_relationships' AND al.record_id IN (SELECT id FROM student_parent_relationships WHERE student_id = ?))",
    ];
    $types = 'iiii';
    $params = [$studentId, $studentId, $studentId, $studentId];

    if ($admissionId > 0) {
        $branches[] = "(SELECT al.action, al.created_at, u.full_name AS actor FROM audit_logs al LEFT JOIN users u ON u.id = al.user_id WHERE al.table_affected = 'student_admissions' AND al.record_id = ?)";
        $types .= 'i';
        $params[] = $admissionId;
    }

    $sql = implode(' UNION ALL ', $branches) . " ORDER BY created_at DESC LIMIT $limit";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = [
                'action' => (string) $row['action'],
                'actor' => $row['actor'],
                'created_at' => (string) $row['created_at'],
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}
