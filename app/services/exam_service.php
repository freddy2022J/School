<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/subject_service.php';

const EXAM_STATUSES = ['draft', 'published', 'archived'];

// ============================================================
// Row normalizers
// ============================================================

function exam_type_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'code' => (string) $row['code'],
        'description' => $row['description'],
        'display_order' => (int) $row['display_order'],
        'is_system' => ((int) $row['is_system']) === 1,
        'is_deleted' => ((int) $row['is_deleted']) === 1,
        'created_at' => (string) $row['created_at'],
        'updated_at' => (string) $row['updated_at'],
    ];
}

function exam_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'exam_type_id' => (int) $row['exam_type_id'],
        'exam_type_name' => $row['exam_type_name'] ?? null,
        'name' => (string) $row['name'],
        'exam_code' => (string) $row['exam_code'],
        'academic_year_id' => (int) $row['academic_year_id'],
        'academic_year_name' => $row['academic_year_name'] ?? null,
        'term_id' => (int) $row['term_id'],
        'term_name' => $row['term_name'] ?? null,
        'description' => $row['description'],
        'start_date' => (string) $row['start_date'],
        'end_date' => (string) $row['end_date'],
        'include_saturdays' => ((int) $row['include_saturdays']) === 1,
        'status' => (string) $row['status'],
        'created_by' => isset($row['created_by']) ? (int) $row['created_by'] : null,
        'created_by_name' => $row['created_by_name'] ?? null,
        'subject_count' => isset($row['subject_count']) ? (int) $row['subject_count'] : null,
        'created_at' => (string) $row['created_at'],
        'updated_at' => (string) $row['updated_at'],
    ];
}

function exam_subject_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'exam_id' => (int) $row['exam_id'],
        'class_subject_id' => (int) $row['class_subject_id'],
        'class_id' => isset($row['class_id']) ? (int) $row['class_id'] : null,
        'class_name' => $row['class_name'] ?? null,
        'subject_name' => $row['subject_name'] ?? null,
        'teacher_user_id' => isset($row['teacher_user_id']) ? (int) $row['teacher_user_id'] : null,
        'teacher_name' => $row['teacher_name'] ?? null,
        'duration_minutes' => (int) $row['duration_minutes'],
        'max_marks' => (float) $row['max_marks'],
        'passing_marks' => isset($row['passing_marks']) && $row['passing_marks'] !== null ? (float) $row['passing_marks'] : null,
        'instructions' => $row['instructions'],
        'created_at' => (string) $row['created_at'],
    ];
}

// ============================================================
// Ownership / scoping (kept local rather than requiring
// homework_service.php, to avoid a surprising Exams->Homework coupling --
// same query shape as teacher_teaches_class_subject() there)
// ============================================================

function teacher_teaches_class_subject_for_exam(mysqli $conn, int $teacherUserId, int $classSubjectId): bool
{
    $sql = 'SELECT 1 FROM class_subjects cs
            WHERE cs.id = ? AND cs.is_deleted = 0
              AND (cs.teacher_user_id = ? OR EXISTS (
                  SELECT 1 FROM teacher_allocations ta
                  WHERE ta.class_subject_id = cs.id AND ta.teacher_user_id = ? AND ta.is_current = 1 AND ta.is_deleted = 0
              ))
            LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'iii', $classSubjectId, $teacherUserId, $teacherUserId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row !== null;
}

function get_teacher_class_subject_ids(mysqli $conn, int $teacherUserId): array
{
    $sql = 'SELECT DISTINCT cs.id
            FROM class_subjects cs
            LEFT JOIN teacher_allocations ta ON ta.class_subject_id = cs.id AND ta.teacher_user_id = ? AND ta.is_current = 1 AND ta.is_deleted = 0
            WHERE cs.is_deleted = 0 AND cs.status = \'active\'
              AND (cs.teacher_user_id = ? OR ta.id IS NOT NULL)';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $teacherUserId, $teacherUserId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $ids = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $ids[] = (int) $row['id'];
        }
    }
    mysqli_stmt_close($stmt);

    return $ids;
}

// The "sees every exam, not ownership-scoped" signal -- mirrors
// homework_user_sees_all()'s exact reasoning. Director holds
// exam_reports.export without exam_settings.manage, which correctly still
// makes homework_user_sees_all-style logic true for director (matches the
// spec's "Director: View all").
function exam_user_sees_all(mysqli $conn, int $userId): bool
{
    return user_has_permission($conn, $userId, 'exam_reports.export') || user_has_permission($conn, $userId, 'exam_settings.manage');
}

// Class/subject picker data for the exam wizard. Same query shape as
// homework_service.php's get_class_subject_options()/
// get_teachable_class_subjects_for_teacher(), kept as a local copy rather
// than requiring homework_service.php -- same cross-module-coupling
// reasoning already documented above for teacher_teaches_class_subject_for_exam().
function get_exam_class_subject_options(mysqli $conn): array
{
    $sql = "SELECT cs.id, c.name AS class_name, sub.name AS subject_name, u.full_name AS teacher_name
            FROM class_subjects cs
            JOIN classes c ON c.id = cs.class_id
            JOIN subjects sub ON sub.id = cs.subject_id
            LEFT JOIN users u ON u.id = cs.teacher_user_id
            WHERE cs.is_deleted = 0 AND cs.status = 'active'
            ORDER BY c.display_order ASC, sub.name ASC";
    $result = mysqli_query($conn, $sql);

    return $result ? mysqli_fetch_all($result, MYSQLI_ASSOC) : [];
}

function get_teachable_class_subjects_for_exam(mysqli $conn, int $teacherUserId): array
{
    $sql = "SELECT DISTINCT cs.id, c.name AS class_name, sub.name AS subject_name
            FROM class_subjects cs
            JOIN classes c ON c.id = cs.class_id
            JOIN subjects sub ON sub.id = cs.subject_id
            LEFT JOIN teacher_allocations ta ON ta.class_subject_id = cs.id AND ta.teacher_user_id = ? AND ta.is_current = 1 AND ta.is_deleted = 0
            WHERE cs.is_deleted = 0 AND cs.status = 'active'
              AND (cs.teacher_user_id = ? OR ta.id IS NOT NULL)
            ORDER BY c.display_order ASC, sub.name ASC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $teacherUserId, $teacherUserId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    return $result ? mysqli_fetch_all($result, MYSQLI_ASSOC) : [];
}

// ============================================================
// Exam Types
// ============================================================

function get_exam_types(mysqli $conn, bool $includeDeleted = false): array
{
    $sql = 'SELECT * FROM exam_types' . ($includeDeleted ? '' : ' WHERE is_deleted = 0') . ' ORDER BY display_order ASC, name ASC';
    $result = mysqli_query($conn, $sql);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = exam_type_row_to_array($row);
        }
    }

    return $rows;
}

function get_exam_type(mysqli $conn, int $id): ?array
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM exam_types WHERE id = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? exam_type_row_to_array($row) : null;
}

function validate_exam_type_input(mysqli $conn, array $input, ?int $excludeId = null): array
{
    $errors = [];
    $name = normalize_string((string) ($input['name'] ?? ''), 100);
    $code = strtoupper(normalize_string((string) ($input['code'] ?? ''), 30));

    if ($name === '') {
        $errors['name'] = 'Name is required.';
    }
    if ($code === '' || !preg_match('/^[A-Z0-9_-]{2,30}$/', $code)) {
        $errors['code'] = 'Code must be 2-30 chars: letters, numbers, dash, underscore.';
    }

    if (empty($errors)) {
        $sql = 'SELECT id FROM exam_types WHERE code = ? AND is_deleted = 0' . ($excludeId !== null ? ' AND id != ?' : '') . ' LIMIT 1';
        $stmt = mysqli_prepare($conn, $sql);
        if ($excludeId !== null) {
            mysqli_stmt_bind_param($stmt, 'si', $code, $excludeId);
        } else {
            mysqli_stmt_bind_param($stmt, 's', $code);
        }
        mysqli_stmt_execute($stmt);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        if ($exists) {
            $errors['code'] = 'That code is already in use.';
        }
    }

    return $errors;
}

function create_exam_type(mysqli $conn, int $actorUserId, array $input): array
{
    $errors = validate_exam_type_input($conn, $input);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Please correct the errors below.', 'errors' => $errors];
    }

    $name = normalize_string((string) $input['name'], 100);
    $code = strtoupper(normalize_string((string) $input['code'], 30));
    $description = normalize_string((string) ($input['description'] ?? ''), 255) ?: null;
    $displayOrder = (int) ($input['display_order'] ?? 0);

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'INSERT INTO exam_types (name, code, description, display_order) VALUES (?, ?, ?, ?)');
    mysqli_stmt_bind_param($stmt, 'sssi', $name, $code, $description, $displayOrder);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create exam type failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create exam type.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'EXAM_TYPE_CREATE', 'exam_types', $newId, null, ['name' => $name, 'code' => $code]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create exam type.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Exam type created.', 'data' => ['id' => $newId]];
}

function update_exam_type(mysqli $conn, int $actorUserId, int $id, array $input): array
{
    $before = get_exam_type($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Exam type not found.'];
    }

    $errors = validate_exam_type_input($conn, $input, $id);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Please correct the errors below.', 'errors' => $errors];
    }

    $name = normalize_string((string) $input['name'], 100);
    $code = strtoupper(normalize_string((string) $input['code'], 30));
    $description = normalize_string((string) ($input['description'] ?? ''), 255) ?: null;
    $displayOrder = (int) ($input['display_order'] ?? 0);

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE exam_types SET name = ?, code = ?, description = ?, display_order = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'sssii', $name, $code, $description, $displayOrder, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update exam type.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'EXAM_TYPE_UPDATE', 'exam_types', $id, $before, ['name' => $name, 'code' => $code]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update exam type.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Exam type updated.'];
}

function archive_exam_type(mysqli $conn, int $actorUserId, int $id): array
{
    $before = get_exam_type($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Exam type not found.'];
    }

    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, 'UPDATE exam_types SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to archive exam type.'];
    }

    insert_audit_log($conn, $actorUserId, 'EXAM_TYPE_ARCHIVE', 'exam_types', $id, $before, null);
    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Exam type archived.'];
}

function restore_exam_type(mysqli $conn, int $actorUserId, int $id): array
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM exam_types WHERE id = ? AND is_deleted = 1 LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if (!$row) {
        return ['success' => false, 'message' => 'Archived exam type not found.'];
    }

    mysqli_begin_transaction($conn);
    $updateStmt = mysqli_prepare($conn, 'UPDATE exam_types SET is_deleted = 0, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($updateStmt, 'i', $id);
    $ok = mysqli_stmt_execute($updateStmt);
    mysqli_stmt_close($updateStmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to restore exam type.'];
    }

    insert_audit_log($conn, $actorUserId, 'EXAM_TYPE_RESTORE', 'exam_types', $id, null, ['restored' => true]);
    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Exam type restored.'];
}

// ============================================================
// Exams: list / fetch
// ============================================================

function exam_select_sql(): string
{
    return "SELECT e.*, et.name AS exam_type_name, ay.name AS academic_year_name, t.name AS term_name, cu.full_name AS created_by_name,
                (SELECT COUNT(*) FROM exam_subjects es WHERE es.exam_id = e.id AND es.is_deleted = 0) AS subject_count
            FROM exams e
            JOIN exam_types et ON et.id = e.exam_type_id
            JOIN academic_years ay ON ay.id = e.academic_year_id
            JOIN terms t ON t.id = e.term_id
            LEFT JOIN users cu ON cu.id = e.created_by";
}

function build_exam_where(array $filters): array
{
    $where = ['e.is_deleted = 0'];
    $params = [];
    $types = '';

    $search = trim((string) ($filters['search'] ?? ''));
    if ($search !== '') {
        $where[] = '(e.name LIKE ? OR e.exam_code LIKE ?)';
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $types .= 'ss';
    }

    $academicYearId = (int) ($filters['academic_year_id'] ?? 0);
    if ($academicYearId > 0) {
        $where[] = 'e.academic_year_id = ?';
        $params[] = $academicYearId;
        $types .= 'i';
    }

    $termId = (int) ($filters['term_id'] ?? 0);
    if ($termId > 0) {
        $where[] = 'e.term_id = ?';
        $params[] = $termId;
        $types .= 'i';
    }

    $examTypeId = (int) ($filters['exam_type_id'] ?? 0);
    if ($examTypeId > 0) {
        $where[] = 'e.exam_type_id = ?';
        $params[] = $examTypeId;
        $types .= 'i';
    }

    $status = (string) ($filters['status'] ?? '');
    if (in_array($status, EXAM_STATUSES, true)) {
        $where[] = 'e.status = ?';
        $params[] = $status;
        $types .= 's';
    }

    // Ownership scoping for teachers -- populated from
    // get_teacher_class_subject_ids(), not a raw user-supplied filter.
    if (!empty($filters['class_subject_ids']) && is_array($filters['class_subject_ids'])) {
        $ids = array_values(array_unique(array_map('intval', $filters['class_subject_ids'])));
        if (empty($ids)) {
            $where[] = '1 = 0';
        } else {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $where[] = "EXISTS (SELECT 1 FROM exam_subjects es2 WHERE es2.exam_id = e.id AND es2.is_deleted = 0 AND es2.class_subject_id IN ($placeholders))";
            foreach ($ids as $csId) {
                $params[] = $csId;
                $types .= 'i';
            }
        }
    }

    return [implode(' AND ', $where), $params, $types];
}

function get_exams(mysqli $conn, array $filters, int $page = 1, int $perPage = 20): array
{
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    [$whereSql, $params, $types] = build_exam_where($filters);

    $countSql = "SELECT COUNT(*) AS cnt FROM exams e WHERE $whereSql";
    $countStmt = mysqli_prepare($conn, $countSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $listSql = exam_select_sql() . " WHERE $whereSql ORDER BY e.start_date DESC LIMIT $perPage OFFSET $offset";
    $listStmt = mysqli_prepare($conn, $listSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($listStmt, $types, ...$params);
    }
    mysqli_stmt_execute($listStmt);
    $result = mysqli_stmt_get_result($listStmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = exam_row_to_array($row);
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

function export_exams_rows(mysqli $conn, array $filters): array
{
    [$whereSql, $params, $types] = build_exam_where($filters);

    $sql = exam_select_sql() . " WHERE $whereSql ORDER BY e.start_date DESC";
    $stmt = mysqli_prepare($conn, $sql);
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = exam_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_exam(mysqli $conn, int $id): ?array
{
    $sql = exam_select_sql() . ' WHERE e.id = ? AND e.is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? exam_row_to_array($row) : null;
}

function generate_unique_exam_code(mysqli $conn, string $name): string
{
    $base = strtoupper(trim($name));
    $base = preg_replace('/[^A-Z0-9]+/', '', $base);
    $base = $base ? substr($base, 0, 15) : 'EXM';

    $code = $base;
    $suffix = 1;
    while (true) {
        $stmt = mysqli_prepare($conn, 'SELECT id FROM exams WHERE exam_code = ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 's', $code);
        mysqli_stmt_execute($stmt);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (!$exists) {
            return $code;
        }
        $suffix++;
        $code = $base . '-' . $suffix;
    }
}

// ============================================================
// Exams: mutations
// ============================================================

function validate_exam_input(mysqli $conn, array $input, ?int $excludeId = null): array
{
    $errors = [];

    $name = normalize_string((string) ($input['name'] ?? ''), 190);
    if ($name === '') {
        $errors['name'] = 'Exam name is required.';
    }

    $examTypeId = (int) ($input['exam_type_id'] ?? 0);
    if ($examTypeId <= 0 || get_exam_type($conn, $examTypeId) === null) {
        $errors['exam_type_id'] = 'Select a valid exam type.';
    }

    $academicYearId = (int) ($input['academic_year_id'] ?? 0);
    $termId = (int) ($input['term_id'] ?? 0);
    if ($academicYearId <= 0) {
        $errors['academic_year_id'] = 'Select an academic year.';
    }
    if ($termId <= 0) {
        $errors['term_id'] = 'Select a term.';
    }
    if ($academicYearId > 0 && $termId > 0) {
        $checkStmt = mysqli_prepare($conn, 'SELECT academic_year_id FROM terms WHERE id = ? LIMIT 1');
        mysqli_stmt_bind_param($checkStmt, 'i', $termId);
        mysqli_stmt_execute($checkStmt);
        $termRow = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
        mysqli_stmt_close($checkStmt);
        if ($termRow === null || (int) $termRow['academic_year_id'] !== $academicYearId) {
            $errors['term_id'] = "This term does not belong to the selected academic year.";
        }
    }

    $startDate = (string) ($input['start_date'] ?? '');
    $endDate = (string) ($input['end_date'] ?? '');
    if (!is_valid_date($startDate)) {
        $errors['start_date'] = 'Enter a valid start date.';
    }
    if (!is_valid_date($endDate)) {
        $errors['end_date'] = 'Enter a valid end date.';
    }
    if (is_valid_date($startDate) && is_valid_date($endDate) && $endDate < $startDate) {
        $errors['end_date'] = 'End date must be on or after the start date.';
    }

    return $errors;
}

// Creates the exams row and its exam_subjects children in ONE transaction
// (unlike the generator's per-entry best-effort inserts) -- a half-created
// exam (some subjects saved, some not) is a worse failure mode here than
// "save what fit, report what did not" is during generation.
function create_exam(mysqli $conn, int $actorUserId, array $input, array $subjectRows): array
{
    $errors = validate_exam_input($conn, $input);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Please correct the errors below.', 'errors' => $errors];
    }
    if (empty($subjectRows)) {
        return ['success' => false, 'message' => 'Add at least one subject.', 'errors' => ['subjects' => 'Required.']];
    }

    $examCode = strtoupper(normalize_string((string) ($input['exam_code'] ?? ''), 30));
    if ($examCode === '') {
        $examCode = generate_unique_exam_code($conn, (string) ($input['name'] ?? ''));
    } else {
        $checkStmt = mysqli_prepare($conn, 'SELECT id FROM exams WHERE exam_code = ? LIMIT 1');
        mysqli_stmt_bind_param($checkStmt, 's', $examCode);
        mysqli_stmt_execute($checkStmt);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
        mysqli_stmt_close($checkStmt);
        if ($exists) {
            return ['success' => false, 'message' => 'That exam code is already in use.', 'errors' => ['exam_code' => 'Already exists.']];
        }
    }

    $examTypeId = (int) $input['exam_type_id'];
    $name = normalize_string((string) $input['name'], 190);
    $academicYearId = (int) $input['academic_year_id'];
    $termId = (int) $input['term_id'];
    $description = normalize_string((string) ($input['description'] ?? ''), 4000) ?: null;
    $startDate = (string) $input['start_date'];
    $endDate = (string) $input['end_date'];
    $includeSaturdays = !empty($input['include_saturdays']) ? 1 : 0;

    // Validate every subject row before writing anything.
    $cleanSubjects = [];
    foreach ($subjectRows as $row) {
        $classSubjectId = (int) ($row['class_subject_id'] ?? 0);
        if ($classSubjectId <= 0 || get_class_subject($conn, $classSubjectId) === null) {
            return ['success' => false, 'message' => 'One of the selected class/subjects is invalid.', 'errors' => ['subjects' => 'Invalid class/subject.']];
        }
        $duration = (int) ($row['duration_minutes'] ?? 60);
        if ($duration <= 0) {
            return ['success' => false, 'message' => 'Duration must be greater than zero for every subject.', 'errors' => ['subjects' => 'Invalid duration.']];
        }
        $maxMarks = (float) ($row['max_marks'] ?? 100);
        if ($maxMarks <= 0) {
            return ['success' => false, 'message' => 'Max marks must be greater than zero for every subject.', 'errors' => ['subjects' => 'Invalid max marks.']];
        }
        $passingRaw = $row['passing_marks'] ?? '';
        $passingMarks = ($passingRaw === '' || $passingRaw === null) ? null : (float) $passingRaw;
        if ($passingMarks !== null && $passingMarks > $maxMarks) {
            return ['success' => false, 'message' => 'Passing marks cannot exceed max marks.', 'errors' => ['subjects' => 'Invalid passing marks.']];
        }
        $cleanSubjects[] = [
            'class_subject_id' => $classSubjectId,
            'duration_minutes' => $duration,
            'max_marks' => $maxMarks,
            'passing_marks' => $passingMarks,
            'instructions' => normalize_string((string) ($row['instructions'] ?? ''), 2000) ?: null,
        ];
    }

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO exams (exam_type_id, name, exam_code, academic_year_id, term_id, description, start_date, end_date, include_saturdays, status, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, \'draft\', ?)';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param(
        $stmt,
        'issiissssi',
        $examTypeId, $name, $examCode, $academicYearId, $termId, $description, $startDate, $endDate, $includeSaturdays, $actorUserId
    );
    $ok = mysqli_stmt_execute($stmt);
    $newExamId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create exam failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create exam.'];
    }

    $subjectSql = 'INSERT INTO exam_subjects (exam_id, class_subject_id, duration_minutes, max_marks, passing_marks, instructions) VALUES (?, ?, ?, ?, ?, ?)';
    $subjectStmt = mysqli_prepare($conn, $subjectSql);
    foreach ($cleanSubjects as $s) {
        mysqli_stmt_bind_param($subjectStmt, 'iiidds', $newExamId, $s['class_subject_id'], $s['duration_minutes'], $s['max_marks'], $s['passing_marks'], $s['instructions']);
        if (!mysqli_stmt_execute($subjectStmt)) {
            mysqli_stmt_close($subjectStmt);
            mysqli_rollback($conn);
            log_app_error('Create exam subject failed: ' . mysqli_error($conn));
            return ['success' => false, 'message' => 'Unable to save one of the exam subjects.'];
        }
    }
    mysqli_stmt_close($subjectStmt);

    $auditOk = insert_audit_log($conn, $actorUserId, 'EXAM_CREATE', 'exams', $newExamId, null, ['name' => $name, 'exam_code' => $examCode, 'subject_count' => count($cleanSubjects)]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create exam.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Exam created.', 'data' => ['id' => $newExamId]];
}

function update_exam(mysqli $conn, int $actorUserId, int $id, array $input): array
{
    $before = get_exam($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Exam not found.'];
    }

    // exam_type_id/academic_year_id/term_id are not editable here -- not
    // re-parentable after creation, matching how timetable entries and
    // homework do not let you re-point their anchors either.
    $errors = validate_exam_input($conn, array_merge($input, [
        'exam_type_id' => $before['exam_type_id'],
        'academic_year_id' => $before['academic_year_id'],
        'term_id' => $before['term_id'],
    ]), $id);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Please correct the errors below.', 'errors' => $errors];
    }

    $examCode = strtoupper(normalize_string((string) ($input['exam_code'] ?? ''), 30));
    if ($examCode === '') {
        return ['success' => false, 'message' => 'Exam code is required.', 'errors' => ['exam_code' => 'Required.']];
    }
    if ($examCode !== $before['exam_code']) {
        $checkStmt = mysqli_prepare($conn, 'SELECT id FROM exams WHERE exam_code = ? AND id != ? LIMIT 1');
        mysqli_stmt_bind_param($checkStmt, 'si', $examCode, $id);
        mysqli_stmt_execute($checkStmt);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
        mysqli_stmt_close($checkStmt);
        if ($exists) {
            return ['success' => false, 'message' => 'That exam code is already in use.', 'errors' => ['exam_code' => 'Already exists.']];
        }
    }

    $name = normalize_string((string) $input['name'], 190);
    $description = normalize_string((string) ($input['description'] ?? ''), 4000) ?: null;
    $startDate = (string) $input['start_date'];
    $endDate = (string) $input['end_date'];
    $includeSaturdays = !empty($input['include_saturdays']) ? 1 : 0;

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE exams SET name = ?, exam_code = ?, description = ?, start_date = ?, end_date = ?, include_saturdays = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'sssssii', $name, $examCode, $description, $startDate, $endDate, $includeSaturdays, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Update exam failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update exam.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'EXAM_UPDATE', 'exams', $id, $before, ['name' => $name, 'exam_code' => $examCode]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update exam.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Exam updated.'];
}

function set_exam_status(mysqli $conn, int $actorUserId, int $id, string $newStatus): array
{
    if (!in_array($newStatus, EXAM_STATUSES, true)) {
        return ['success' => false, 'message' => 'Invalid status.'];
    }

    $before = get_exam($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Exam not found.'];
    }

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE exams SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'si', $newStatus, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update status.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'EXAM_STATUS_CHANGE', 'exams', $id, ['status' => $before['status']], ['status' => $newStatus]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update status.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Exam status updated.'];
}

function delete_exam(mysqli $conn, int $actorUserId, int $id): array
{
    $before = get_exam($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Exam not found.'];
    }

    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, 'UPDATE exams SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete exam.'];
    }

    insert_audit_log($conn, $actorUserId, 'EXAM_DELETE', 'exams', $id, $before, null);
    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Exam deleted.'];
}

// ============================================================
// Exam subjects
// ============================================================

function exam_subject_select_sql(): string
{
    return "SELECT es.*, c.name AS class_name, sub.name AS subject_name, cs.class_id, cs.teacher_user_id, u.full_name AS teacher_name
            FROM exam_subjects es
            JOIN class_subjects cs ON cs.id = es.class_subject_id
            JOIN classes c ON c.id = cs.class_id
            JOIN subjects sub ON sub.id = cs.subject_id
            LEFT JOIN users u ON u.id = cs.teacher_user_id";
}

function get_exam_subjects(mysqli $conn, int $examId): array
{
    $sql = exam_subject_select_sql() . ' WHERE es.exam_id = ? AND es.is_deleted = 0 ORDER BY c.display_order ASC, sub.name ASC';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $examId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = exam_subject_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_exam_subject(mysqli $conn, int $id): ?array
{
    $sql = exam_subject_select_sql() . ' WHERE es.id = ? AND es.is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? exam_subject_row_to_array($row) : null;
}

function add_exam_subject(mysqli $conn, int $actorUserId, int $examId, array $input): array
{
    if (get_exam($conn, $examId) === null) {
        return ['success' => false, 'message' => 'Exam not found.'];
    }

    $classSubjectId = (int) ($input['class_subject_id'] ?? 0);
    if ($classSubjectId <= 0 || get_class_subject($conn, $classSubjectId) === null) {
        return ['success' => false, 'message' => 'Select a valid class/subject.', 'errors' => ['class_subject_id' => 'Required.']];
    }

    // Check for ANY existing row (including soft-deleted), not just an
    // active one -- the UNIQUE(exam_id, class_subject_id) key does not
    // distinguish is_deleted, so a naive INSERT after a prior remove would
    // hit a duplicate-key failure. Restore-and-refresh the old row instead
    // of inserting a new one, same precedent as restore_exam_type().
    $existingStmt = mysqli_prepare($conn, 'SELECT id, is_deleted FROM exam_subjects WHERE exam_id = ? AND class_subject_id = ? LIMIT 1');
    mysqli_stmt_bind_param($existingStmt, 'ii', $examId, $classSubjectId);
    mysqli_stmt_execute($existingStmt);
    $existing = mysqli_fetch_assoc(mysqli_stmt_get_result($existingStmt));
    mysqli_stmt_close($existingStmt);
    if ($existing !== null && ((int) $existing['is_deleted']) === 0) {
        return ['success' => false, 'message' => 'That class/subject is already part of this exam.', 'errors' => ['class_subject_id' => 'Already added.']];
    }

    $duration = (int) ($input['duration_minutes'] ?? 60);
    if ($duration <= 0) {
        return ['success' => false, 'message' => 'Duration must be greater than zero.', 'errors' => ['duration_minutes' => 'Invalid.']];
    }
    $maxMarks = (float) ($input['max_marks'] ?? 100);
    if ($maxMarks <= 0) {
        return ['success' => false, 'message' => 'Max marks must be greater than zero.', 'errors' => ['max_marks' => 'Invalid.']];
    }
    $passingRaw = $input['passing_marks'] ?? '';
    $passingMarks = ($passingRaw === '' || $passingRaw === null) ? null : (float) $passingRaw;
    if ($passingMarks !== null && $passingMarks > $maxMarks) {
        return ['success' => false, 'message' => 'Passing marks cannot exceed max marks.', 'errors' => ['passing_marks' => 'Invalid.']];
    }
    $instructions = normalize_string((string) ($input['instructions'] ?? ''), 2000) ?: null;

    mysqli_begin_transaction($conn);

    if ($existing !== null) {
        $stmt = mysqli_prepare($conn, 'UPDATE exam_subjects SET duration_minutes = ?, max_marks = ?, passing_marks = ?, instructions = ?, is_deleted = 0, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
        $newId = (int) $existing['id'];
        mysqli_stmt_bind_param($stmt, 'iddsi', $duration, $maxMarks, $passingMarks, $instructions, $newId);
        $ok = mysqli_stmt_execute($stmt);
    } else {
        $stmt = mysqli_prepare($conn, 'INSERT INTO exam_subjects (exam_id, class_subject_id, duration_minutes, max_marks, passing_marks, instructions) VALUES (?, ?, ?, ?, ?, ?)');
        mysqli_stmt_bind_param($stmt, 'iiidds', $examId, $classSubjectId, $duration, $maxMarks, $passingMarks, $instructions);
        $ok = mysqli_stmt_execute($stmt);
        $newId = (int) mysqli_insert_id($conn);
    }
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Add exam subject failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to add subject.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'EXAM_SUBJECT_ADD', 'exam_subjects', $newId, null, ['exam_id' => $examId, 'class_subject_id' => $classSubjectId]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to add subject.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Subject added.', 'data' => ['id' => $newId]];
}

function update_exam_subject(mysqli $conn, int $actorUserId, int $id, array $input): array
{
    $before = get_exam_subject($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Exam subject not found.'];
    }

    $duration = (int) ($input['duration_minutes'] ?? 60);
    if ($duration <= 0) {
        return ['success' => false, 'message' => 'Duration must be greater than zero.', 'errors' => ['duration_minutes' => 'Invalid.']];
    }
    $maxMarks = (float) ($input['max_marks'] ?? 100);
    if ($maxMarks <= 0) {
        return ['success' => false, 'message' => 'Max marks must be greater than zero.', 'errors' => ['max_marks' => 'Invalid.']];
    }
    $passingRaw = $input['passing_marks'] ?? '';
    $passingMarks = ($passingRaw === '' || $passingRaw === null) ? null : (float) $passingRaw;
    if ($passingMarks !== null && $passingMarks > $maxMarks) {
        return ['success' => false, 'message' => 'Passing marks cannot exceed max marks.', 'errors' => ['passing_marks' => 'Invalid.']];
    }
    $instructions = normalize_string((string) ($input['instructions'] ?? ''), 2000) ?: null;

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE exam_subjects SET duration_minutes = ?, max_marks = ?, passing_marks = ?, instructions = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'iddsi', $duration, $maxMarks, $passingMarks, $instructions, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update subject.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'EXAM_SUBJECT_UPDATE', 'exam_subjects', $id, $before, ['duration_minutes' => $duration, 'max_marks' => $maxMarks]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update subject.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Subject updated.'];
}

function remove_exam_subject(mysqli $conn, int $actorUserId, int $id): array
{
    $before = get_exam_subject($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Exam subject not found.'];
    }

    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, 'UPDATE exam_subjects SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to remove subject.'];
    }

    insert_audit_log($conn, $actorUserId, 'EXAM_SUBJECT_REMOVE', 'exam_subjects', $id, $before, null);
    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Subject removed.'];
}
