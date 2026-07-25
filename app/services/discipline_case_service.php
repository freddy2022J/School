<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/../helpers/upload_helper.php';
require_once __DIR__ . '/parent_notification_service.php';
require_once __DIR__ . '/student_service.php';
require_once __DIR__ . '/academic_service.php';

const DISCIPLINE_SEVERITIES = ['low', 'medium', 'high', 'critical'];
const DISCIPLINE_CASE_STATUSES = ['open', 'under_review', 'action_taken', 'closed', 'archived'];
const DISCIPLINE_ACTION_TYPES = ['counselling', 'community_service', 'parent_meeting', 'detention', 'referral_to_director', 'other'];

function generate_unique_case_number(mysqli $conn): string
{
    do {
        $candidate = 'DC-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(4)));
        $stmt = mysqli_prepare($conn, 'SELECT id FROM discipline_cases WHERE case_number = ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 's', $candidate);
        mysqli_stmt_execute($stmt);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
    } while ($exists);

    return $candidate;
}

// Every class a teacher is connected to: class teacher appointment, primary
// subject teacher on a class_subjects row, or a teacher_allocations row --
// the same three sources homework's teacher-scoping already draws from.
function get_teacher_class_ids(mysqli $conn, int $teacherUserId): array
{
    $sql = "SELECT DISTINCT class_id FROM (
                SELECT class_id FROM class_teachers WHERE user_id = ? AND is_current = 1 AND is_deleted = 0
                UNION
                SELECT cs.class_id FROM class_subjects cs WHERE cs.teacher_user_id = ? AND cs.is_deleted = 0
                UNION
                SELECT cs.class_id FROM class_subjects cs
                    JOIN teacher_allocations ta ON ta.class_subject_id = cs.id
                    WHERE ta.teacher_user_id = ? AND ta.is_current = 1 AND ta.is_deleted = 0
            ) t";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'iii', $teacherUserId, $teacherUserId, $teacherUserId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $ids = $result ? array_map(fn ($r) => (int) $r['class_id'], mysqli_fetch_all($result, MYSQLI_ASSOC)) : [];
    mysqli_stmt_close($stmt);

    return $ids;
}

// The "sees every case, not ownership-scoped" signal -- reuses existing
// oversight permissions rather than inventing a new code, same reasoning as
// homework_user_sees_all()/user_sees_all_attendance().
function discipline_user_sees_all(mysqli $conn, int $userId): bool
{
    return user_has_permission($conn, $userId, 'discipline.edit')
        || user_has_permission($conn, $userId, 'discipline.report.view');
}

const DISCIPLINE_CASE_SELECT = "SELECT dc.*, dcat.name AS category_name,
        s.student_code, s.admission_number, s.first_name, s.middle_name, s.last_name,
        c.name AS class_name, u.full_name AS reported_by_name
    FROM discipline_cases dc
    JOIN discipline_categories dcat ON dcat.id = dc.category_id
    JOIN students s ON s.id = dc.student_id
    LEFT JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
    LEFT JOIN classes c ON c.id = e.class_id
    LEFT JOIN users u ON u.id = dc.reported_by_user_id";

function discipline_case_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'case_number' => (string) $row['case_number'],
        'student_id' => (int) $row['student_id'],
        'student_full_name' => trim($row['first_name'] . ' ' . ($row['middle_name'] ?? '') . ' ' . $row['last_name']),
        'admission_number' => $row['admission_number'],
        'class_name' => $row['class_name'],
        'academic_year_id' => (int) $row['academic_year_id'],
        'term_id' => (int) $row['term_id'],
        'category_id' => (int) $row['category_id'],
        'category_name' => (string) $row['category_name'],
        'severity' => (string) $row['severity'],
        'incident_date' => (string) $row['incident_date'],
        'incident_time' => $row['incident_time'],
        'incident_location' => $row['incident_location'],
        'reported_by_user_id' => isset($row['reported_by_user_id']) ? (int) $row['reported_by_user_id'] : null,
        'reported_by_name' => $row['reported_by_name'],
        'witnesses' => $row['witnesses'],
        'description' => $row['description'],
        'status' => (string) $row['status'],
        'created_at' => (string) $row['created_at'],
        'updated_at' => (string) $row['updated_at'],
    ];
}

function get_discipline_case(mysqli $conn, int $id): ?array
{
    $sql = DISCIPLINE_CASE_SELECT . ' WHERE dc.id = ? AND dc.is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Get discipline case prepare failed: ' . mysqli_error($conn));
        return null;
    }

    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? discipline_case_row_to_array($row) : null;
}

function get_discipline_cases(mysqli $conn, array $filters = [], int $page = 1, int $perPage = 20): array
{
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = ['dc.is_deleted = 0'];
    $params = [];
    $types = '';

    $search = trim((string) ($filters['search'] ?? ''));
    if ($search !== '') {
        $where[] = '(dc.case_number LIKE ? OR s.admission_number LIKE ? OR CONCAT(s.first_name, " ", s.last_name) LIKE ?)';
        $like = '%' . $search . '%';
        $params = array_merge($params, [$like, $like, $like]);
        $types .= 'sss';
    }

    $studentId = (int) ($filters['student_id'] ?? 0);
    if ($studentId > 0) {
        $where[] = 'dc.student_id = ?';
        $params[] = $studentId;
        $types .= 'i';
    }

    $classId = (int) ($filters['class_id'] ?? 0);
    if ($classId > 0) {
        $where[] = 'e.class_id = ?';
        $params[] = $classId;
        $types .= 'i';
    }

    $categoryId = (int) ($filters['category_id'] ?? 0);
    if ($categoryId > 0) {
        $where[] = 'dc.category_id = ?';
        $params[] = $categoryId;
        $types .= 'i';
    }

    $severity = (string) ($filters['severity'] ?? '');
    if (in_array($severity, DISCIPLINE_SEVERITIES, true)) {
        $where[] = 'dc.severity = ?';
        $params[] = $severity;
        $types .= 's';
    }

    $status = (string) ($filters['status'] ?? '');
    if (in_array($status, DISCIPLINE_CASE_STATUSES, true)) {
        $where[] = 'dc.status = ?';
        $params[] = $status;
        $types .= 's';
    }

    $termId = (int) ($filters['term_id'] ?? 0);
    if ($termId > 0) {
        $where[] = 'dc.term_id = ?';
        $params[] = $termId;
        $types .= 'i';
    }

    $dateFrom = (string) ($filters['date_from'] ?? '');
    if ($dateFrom !== '' && is_valid_date($dateFrom)) {
        $where[] = 'dc.incident_date >= ?';
        $params[] = $dateFrom;
        $types .= 's';
    }

    $dateTo = (string) ($filters['date_to'] ?? '');
    if ($dateTo !== '' && is_valid_date($dateTo)) {
        $where[] = 'dc.incident_date <= ?';
        $params[] = $dateTo;
        $types .= 's';
    }

    $reportedByUserId = (int) ($filters['reported_by_user_id'] ?? 0);
    if ($reportedByUserId > 0) {
        $where[] = 'dc.reported_by_user_id = ?';
        $params[] = $reportedByUserId;
        $types .= 'i';
    }

    // Teacher scoping: cases they reported themselves, or cases belonging to
    // students in a class they teach.
    $classIds = $filters['scoped_class_ids'] ?? null;
    if (is_array($classIds)) {
        if (empty($classIds)) {
            $where[] = 'dc.reported_by_user_id = ?';
            $params[] = (int) ($filters['scoped_user_id'] ?? 0);
            $types .= 'i';
        } else {
            $placeholders = implode(',', array_fill(0, count($classIds), '?'));
            $where[] = '(dc.reported_by_user_id = ? OR e.class_id IN (' . $placeholders . '))';
            $params[] = (int) ($filters['scoped_user_id'] ?? 0);
            $types .= 'i';
            foreach ($classIds as $cid) {
                $params[] = (int) $cid;
                $types .= 'i';
            }
        }
    }

    $whereSql = implode(' AND ', $where);
    $joinBase = 'FROM discipline_cases dc
        JOIN discipline_categories dcat ON dcat.id = dc.category_id
        JOIN students s ON s.id = dc.student_id
        LEFT JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
        LEFT JOIN classes c ON c.id = e.class_id
        LEFT JOIN users u ON u.id = dc.reported_by_user_id';

    $countStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS cnt $joinBase WHERE $whereSql");
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $listSql = "SELECT dc.*, dcat.name AS category_name, s.student_code, s.admission_number, s.first_name, s.middle_name, s.last_name,
                c.name AS class_name, u.full_name AS reported_by_name
                $joinBase WHERE $whereSql ORDER BY dc.incident_date DESC, dc.id DESC LIMIT $perPage OFFSET $offset";
    $listStmt = mysqli_prepare($conn, $listSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($listStmt, $types, ...$params);
    }
    mysqli_stmt_execute($listStmt);
    $result = mysqli_stmt_get_result($listStmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = discipline_case_row_to_array($row);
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

function get_cases_for_student(mysqli $conn, int $studentId, int $limit = 50): array
{
    return get_discipline_cases($conn, ['student_id' => $studentId], 1, $limit)['items'];
}

function validate_discipline_case_input(mysqli $conn, array $input): array
{
    $errors = [];

    $studentId = (int) ($input['student_id'] ?? 0);
    $categoryId = (int) ($input['category_id'] ?? 0);
    $severity = (string) ($input['severity'] ?? '');
    $incidentDate = (string) ($input['incident_date'] ?? '');
    $termId = (int) ($input['term_id'] ?? 0);

    if ($studentId <= 0 || get_student($conn, $studentId) === null) {
        $errors['student_id'] = 'Select a valid student.';
    }
    if ($categoryId <= 0) {
        $errors['category_id'] = 'Select a discipline category.';
    }
    if (!in_array($severity, DISCIPLINE_SEVERITIES, true)) {
        $errors['severity'] = 'Select a valid severity level.';
    }
    if ($incidentDate === '' || !is_valid_date($incidentDate)) {
        $errors['incident_date'] = 'Enter a valid incident date.';
    } elseif ($incidentDate > date('Y-m-d')) {
        $errors['incident_date'] = 'Incident date cannot be in the future.';
    }
    if ($termId <= 0) {
        $errors['term_id'] = 'Select a term.';
    }

    return $errors;
}

function create_discipline_case(mysqli $conn, int $actorUserId, array $input): array
{
    $errors = validate_discipline_case_input($conn, $input);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $studentId = (int) $input['student_id'];
    $academicYearId = (int) ($input['academic_year_id'] ?? 0);
    $termId = (int) $input['term_id'];
    if ($academicYearId <= 0) {
        $termRow = get_term($conn, $termId);
        $academicYearId = $termRow['academic_year_id'] ?? 0;
    }
    $categoryId = (int) $input['category_id'];
    $severity = (string) $input['severity'];
    $incidentDate = (string) $input['incident_date'];
    $incidentTime = (string) ($input['incident_time'] ?? '') ?: null;
    $incidentLocation = normalize_string((string) ($input['incident_location'] ?? ''), 190) ?: null;
    $reportedByUserId = (int) ($input['reported_by_user_id'] ?? $actorUserId) ?: $actorUserId;
    $witnesses = normalize_string((string) ($input['witnesses'] ?? ''), 500) ?: null;
    $description = normalize_string((string) ($input['description'] ?? ''), 2000) ?: null;
    $caseNumber = generate_unique_case_number($conn);

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO discipline_cases
        (case_number, student_id, academic_year_id, term_id, category_id, severity, incident_date, incident_time, incident_location, reported_by_user_id, witnesses, description, created_by)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        mysqli_rollback($conn);
        log_app_error('Create discipline case prepare failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create discipline case.'];
    }

    mysqli_stmt_bind_param(
        $stmt,
        'siiiissssissi',
        $caseNumber, $studentId, $academicYearId, $termId, $categoryId, $severity, $incidentDate, $incidentTime,
        $incidentLocation, $reportedByUserId, $witnesses, $description, $actorUserId
    );
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create discipline case failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create discipline case.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'DISCIPLINE_CASE_CREATE', 'discipline_cases', $newId, null, [
        'case_number' => $caseNumber, 'student_id' => $studentId, 'category_id' => $categoryId, 'severity' => $severity,
    ]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create discipline case.'];
    }

    mysqli_commit($conn);

    create_parent_notification(
        $conn,
        $studentId,
        'discipline_case',
        'New discipline case: ' . $caseNumber,
        'A discipline case (' . $severity . ' severity) has been recorded for your child.',
        'discipline_cases',
        $newId,
        $academicYearId,
        $termId
    );

    return ['success' => true, 'message' => 'Discipline case ' . $caseNumber . ' created.', 'data' => ['id' => $newId]];
}

function update_discipline_case(mysqli $conn, int $actorUserId, int $id, array $input): array
{
    $before = get_discipline_case($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Discipline case not found.'];
    }

    $errors = validate_discipline_case_input($conn, $input);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $categoryId = (int) $input['category_id'];
    $severity = (string) $input['severity'];
    $incidentDate = (string) $input['incident_date'];
    $incidentTime = (string) ($input['incident_time'] ?? '') ?: null;
    $incidentLocation = normalize_string((string) ($input['incident_location'] ?? ''), 190) ?: null;
    $witnesses = normalize_string((string) ($input['witnesses'] ?? ''), 500) ?: null;
    $description = normalize_string((string) ($input['description'] ?? ''), 2000) ?: null;

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE discipline_cases SET category_id = ?, severity = ?, incident_date = ?, incident_time = ?, incident_location = ?, witnesses = ?, description = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'issssssi', $categoryId, $severity, $incidentDate, $incidentTime, $incidentLocation, $witnesses, $description, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Update discipline case failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update discipline case.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'DISCIPLINE_CASE_UPDATE', 'discipline_cases', $id, $before, ['category_id' => $categoryId, 'severity' => $severity]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update discipline case.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Discipline case updated.'];
}

function set_discipline_case_status(mysqli $conn, int $actorUserId, int $id, string $status): array
{
    if (!in_array($status, DISCIPLINE_CASE_STATUSES, true)) {
        return ['success' => false, 'message' => 'Invalid status.'];
    }

    $before = get_discipline_case($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Discipline case not found.'];
    }

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE discipline_cases SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'si', $status, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update status.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'DISCIPLINE_CASE_STATUS_CHANGE', 'discipline_cases', $id, ['status' => $before['status']], ['status' => $status]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update status.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Status updated to ' . $status . '.'];
}

// Soft-delete only -- discipline records are never hard-deleted, matching the
// "never erase, always keep audit trail" rule already used for Finance.
function delete_discipline_case(mysqli $conn, int $actorUserId, int $id): array
{
    $before = get_discipline_case($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Discipline case not found.'];
    }

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE discipline_cases SET is_deleted = 1, status = "archived", updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to archive discipline case.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'DISCIPLINE_CASE_DELETE', 'discipline_cases', $id, $before, null);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to archive discipline case.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Discipline case archived.'];
}

function get_discipline_case_actions(mysqli $conn, int $caseId): array
{
    $sql = 'SELECT da.*, u.full_name AS recorded_by_name FROM discipline_actions da
            LEFT JOIN users u ON u.id = da.recorded_by
            WHERE da.case_id = ? ORDER BY da.action_date DESC, da.id DESC';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $caseId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = [
                'id' => (int) $row['id'],
                'action_type' => (string) $row['action_type'],
                'notes' => $row['notes'],
                'action_date' => (string) $row['action_date'],
                'recorded_by_name' => $row['recorded_by_name'],
                'created_at' => (string) $row['created_at'],
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return $items;
}

function add_discipline_action(mysqli $conn, int $actorUserId, int $caseId, array $input): array
{
    $case = get_discipline_case($conn, $caseId);
    if ($case === null) {
        return ['success' => false, 'message' => 'Discipline case not found.'];
    }

    $actionType = (string) ($input['action_type'] ?? '');
    if (!in_array($actionType, DISCIPLINE_ACTION_TYPES, true)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => ['action_type' => 'Select a valid action type.']];
    }

    $notes = normalize_string((string) ($input['notes'] ?? ''), 500) ?: null;
    $actionDate = (string) ($input['action_date'] ?? '') ?: date('Y-m-d');

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'INSERT INTO discipline_actions (case_id, action_type, notes, action_date, recorded_by) VALUES (?, ?, ?, ?, ?)');
    mysqli_stmt_bind_param($stmt, 'isssi', $caseId, $actionType, $notes, $actionDate, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Add discipline action failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to record action.'];
    }

    $statusStmt = mysqli_prepare($conn, 'UPDATE discipline_cases SET status = "action_taken", updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status = "open"');
    mysqli_stmt_bind_param($statusStmt, 'i', $caseId);
    mysqli_stmt_execute($statusStmt);
    mysqli_stmt_close($statusStmt);

    $auditOk = insert_audit_log($conn, $actorUserId, 'DISCIPLINE_ACTION_CREATE', 'discipline_actions', $newId, null, ['case_id' => $caseId, 'action_type' => $actionType]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to record action.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Action recorded.', 'data' => ['id' => $newId]];
}

function get_discipline_documents(mysqli $conn, int $caseId): array
{
    $sql = 'SELECT * FROM discipline_documents WHERE case_id = ? AND is_deleted = 0 ORDER BY created_at DESC';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $caseId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = [
                'id' => (int) $row['id'],
                'file_path' => (string) $row['file_path'],
                'original_name' => $row['original_name'],
                'mime_type' => $row['mime_type'],
                'created_at' => (string) $row['created_at'],
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return $items;
}

function get_discipline_document(mysqli $conn, int $id): ?array
{
    $sql = 'SELECT * FROM discipline_documents WHERE id = ? AND is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ?: null;
}

function upload_discipline_document(mysqli $conn, int $actorUserId, int $caseId, array $file): array
{
    $case = get_discipline_case($conn, $caseId);
    if ($case === null) {
        return ['success' => false, 'message' => 'Discipline case not found.'];
    }

    $result = secure_upload_file($file, ['image/jpeg', 'image/png', 'application/pdf'], DISCIPLINE_DOCUMENT_STORAGE_PATH);
    if (empty($result['success'])) {
        return $result;
    }

    $sql = 'INSERT INTO discipline_documents (case_id, file_path, original_name, mime_type, file_size, uploaded_by) VALUES (?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    $originalName = normalize_string((string) ($file['name'] ?? ''), 255) ?: null;
    mysqli_stmt_bind_param($stmt, 'issssi', $caseId, $result['data']['stored_name'], $originalName, $result['data']['mime_type'], $result['data']['size'], $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        log_app_error('Save discipline document failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to save document.'];
    }

    insert_audit_log($conn, $actorUserId, 'DISCIPLINE_DOCUMENT_UPLOAD', 'discipline_cases', $caseId, null, ['file' => $originalName]);

    return ['success' => true, 'message' => 'Document uploaded.'];
}
