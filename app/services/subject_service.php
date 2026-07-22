<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/school_service.php';

const SUBJECT_CATEGORIES = ['compulsory', 'optional', 'elective'];

function subject_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'short_name' => $row['short_name'] ?? null,
        'code' => (string) $row['code'],
        'department_id' => isset($row['department_id']) ? (int) $row['department_id'] : null,
        'department_name' => $row['department_name'] ?? null,
        'education_level' => (string) $row['education_level'],
        'category' => (string) $row['category'],
        'description' => $row['description'],
        'class_count' => isset($row['class_count']) ? (int) $row['class_count'] : null,
        'teacher_count' => isset($row['teacher_count']) ? (int) $row['teacher_count'] : null,
        'created_at' => (string) $row['created_at'],
    ];
}

function get_subjects(mysqli $conn, array $filters = []): array
{
    $where = ['s.is_deleted = 0'];
    $params = [];
    $types = '';

    $search = trim((string) ($filters['search'] ?? ''));
    if ($search !== '') {
        $where[] = '(s.name LIKE ? OR s.code LIKE ?)';
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $types .= 'ss';
    }

    $departmentId = (int) ($filters['department_id'] ?? 0);
    if ($departmentId > 0) {
        $where[] = 's.department_id = ?';
        $params[] = $departmentId;
        $types .= 'i';
    }

    $educationLevel = (string) ($filters['education_level'] ?? '');
    if (in_array($educationLevel, EDUCATION_LEVELS, true)) {
        $where[] = 's.education_level = ?';
        $params[] = $educationLevel;
        $types .= 's';
    }

    $category = (string) ($filters['category'] ?? '');
    if (in_array($category, SUBJECT_CATEGORIES, true)) {
        $where[] = 's.category = ?';
        $params[] = $category;
        $types .= 's';
    }

    $whereSql = implode(' AND ', $where);
    $sql = "SELECT s.*, d.name AS department_name,
                (SELECT COUNT(DISTINCT class_id) FROM class_subjects cs WHERE cs.subject_id = s.id AND cs.is_deleted = 0) AS class_count,
                (SELECT COUNT(DISTINCT teacher_user_id) FROM class_subjects cs WHERE cs.subject_id = s.id AND cs.is_deleted = 0 AND cs.teacher_user_id IS NOT NULL) AS teacher_count
            FROM subjects s
            LEFT JOIN departments d ON d.id = s.department_id
            WHERE $whereSql
            ORDER BY s.name ASC";
    $stmt = mysqli_prepare($conn, $sql);
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = subject_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_subject(mysqli $conn, int $id): ?array
{
    $sql = "SELECT s.*, d.name AS department_name,
                (SELECT COUNT(DISTINCT class_id) FROM class_subjects cs WHERE cs.subject_id = s.id AND cs.is_deleted = 0) AS class_count,
                (SELECT COUNT(DISTINCT teacher_user_id) FROM class_subjects cs WHERE cs.subject_id = s.id AND cs.is_deleted = 0 AND cs.teacher_user_id IS NOT NULL) AS teacher_count
            FROM subjects s
            LEFT JOIN departments d ON d.id = s.department_id
            WHERE s.id = ? AND s.is_deleted = 0 LIMIT 1";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? subject_row_to_array($row) : null;
}

function generate_unique_subject_code(mysqli $conn, string $name): string
{
    $base = strtoupper(trim($name));
    $base = preg_replace('/[^A-Z0-9]+/', '', $base);
    $base = $base ?: 'SUBJ';
    $base = substr($base, 0, 20);

    $code = $base;
    $suffix = 1;
    while (true) {
        $stmt = mysqli_prepare($conn, 'SELECT id FROM subjects WHERE code = ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 's', $code);
        mysqli_stmt_execute($stmt);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (!$exists) {
            return $code;
        }
        $suffix++;
        $code = $base . $suffix;
    }
}

function validate_subject_input(array $input): array
{
    $errors = [];
    $name = normalize_string((string) ($input['name'] ?? ''), 100);
    $educationLevel = (string) ($input['education_level'] ?? '');
    $category = (string) ($input['category'] ?? '');

    if ($name === '') {
        $errors['name'] = 'Subject name is required.';
    }
    if (!in_array($educationLevel, EDUCATION_LEVELS, true)) {
        $errors['education_level'] = 'Select a valid education level.';
    }
    if (!in_array($category, SUBJECT_CATEGORIES, true)) {
        $errors['category'] = 'Select a valid category.';
    }

    return $errors;
}

function create_subject(mysqli $conn, int $actorUserId, array $input): array
{
    $errors = validate_subject_input($input);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $name = normalize_string((string) ($input['name'] ?? ''), 100);
    $shortName = normalize_string((string) ($input['short_name'] ?? ''), 20) ?: null;
    $educationLevel = (string) ($input['education_level'] ?? '');
    $category = (string) ($input['category'] ?? '');
    $departmentId = (int) ($input['department_id'] ?? 0) ?: null;
    $description = normalize_string((string) ($input['description'] ?? ''), 255) ?: null;
    $code = normalize_string((string) ($input['code'] ?? ''), 30);

    $nameCheck = mysqli_prepare($conn, 'SELECT id FROM subjects WHERE name = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($nameCheck, 's', $name);
    mysqli_stmt_execute($nameCheck);
    if (mysqli_fetch_assoc(mysqli_stmt_get_result($nameCheck))) {
        mysqli_stmt_close($nameCheck);
        return ['success' => false, 'message' => 'A subject with that name already exists.', 'errors' => ['name' => 'Already exists.']];
    }
    mysqli_stmt_close($nameCheck);

    if ($code === '') {
        $code = generate_unique_subject_code($conn, $name);
    } else {
        $codeCheck = mysqli_prepare($conn, 'SELECT id FROM subjects WHERE code = ? LIMIT 1');
        mysqli_stmt_bind_param($codeCheck, 's', $code);
        mysqli_stmt_execute($codeCheck);
        if (mysqli_fetch_assoc(mysqli_stmt_get_result($codeCheck))) {
            mysqli_stmt_close($codeCheck);
            return ['success' => false, 'message' => 'That subject code is already in use.', 'errors' => ['code' => 'Already in use.']];
        }
        mysqli_stmt_close($codeCheck);
    }

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO subjects (name, short_name, code, department_id, education_level, category, description, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'sssisssi', $name, $shortName, $code, $departmentId, $educationLevel, $category, $description, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create subject failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create subject.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'SUBJECT_CREATE', 'subjects', $newId, null, ['name' => $name, 'code' => $code]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create subject.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Subject created.', 'data' => ['id' => $newId, 'code' => $code]];
}

function update_subject(mysqli $conn, int $actorUserId, int $id, array $input): array
{
    $before = get_subject($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Subject not found.'];
    }

    $errors = validate_subject_input($input);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $name = normalize_string((string) ($input['name'] ?? ''), 100);
    $shortName = normalize_string((string) ($input['short_name'] ?? ''), 20) ?: null;
    $educationLevel = (string) ($input['education_level'] ?? '');
    $category = (string) ($input['category'] ?? '');
    $departmentId = (int) ($input['department_id'] ?? 0) ?: null;
    $description = normalize_string((string) ($input['description'] ?? ''), 255) ?: null;

    $nameCheck = mysqli_prepare($conn, 'SELECT id FROM subjects WHERE name = ? AND id != ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($nameCheck, 'si', $name, $id);
    mysqli_stmt_execute($nameCheck);
    if (mysqli_fetch_assoc(mysqli_stmt_get_result($nameCheck))) {
        mysqli_stmt_close($nameCheck);
        return ['success' => false, 'message' => 'A subject with that name already exists.', 'errors' => ['name' => 'Already exists.']];
    }
    mysqli_stmt_close($nameCheck);

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE subjects SET name = ?, short_name = ?, department_id = ?, education_level = ?, category = ?, description = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ssisssi', $name, $shortName, $departmentId, $educationLevel, $category, $description, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update subject.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'SUBJECT_UPDATE', 'subjects', $id, $before, ['name' => $name]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update subject.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Subject updated.'];
}

function delete_subject(mysqli $conn, int $actorUserId, int $id): array
{
    $subject = get_subject($conn, $id);
    if ($subject === null) {
        return ['success' => false, 'message' => 'Subject not found.'];
    }
    if (($subject['class_count'] ?? 0) > 0) {
        return ['success' => false, 'message' => 'Remove this subject from the ' . $subject['class_count'] . ' class(es) using it before deleting it.'];
    }

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE subjects SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete subject.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'SUBJECT_DELETE', 'subjects', $id, $subject, null);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete subject.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Subject deleted.'];
}

function class_subject_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'class_id' => (int) $row['class_id'],
        'class_name' => $row['class_name'] ?? null,
        'subject_id' => (int) $row['subject_id'],
        'subject_name' => $row['subject_name'] ?? null,
        'subject_code' => $row['subject_code'] ?? null,
        'academic_year_id' => (int) $row['academic_year_id'],
        'academic_year_name' => $row['academic_year_name'] ?? null,
        'teacher_user_id' => isset($row['teacher_user_id']) ? (int) $row['teacher_user_id'] : null,
        'teacher_name' => $row['teacher_name'] ?? null,
        'weekly_hours' => isset($row['weekly_hours']) ? (int) $row['weekly_hours'] : null,
        'lessons_per_week' => isset($row['lessons_per_week']) ? (int) $row['lessons_per_week'] : null,
        'lesson_duration_minutes' => isset($row['lesson_duration_minutes']) ? (int) $row['lesson_duration_minutes'] : null,
        'is_double_lesson' => ((int) ($row['is_double_lesson'] ?? 0)) === 1,
        'has_practical' => ((int) ($row['has_practical'] ?? 0)) === 1,
        'has_lab' => ((int) ($row['has_lab'] ?? 0)) === 1,
        'revision_sessions_per_week' => isset($row['revision_sessions_per_week']) ? (int) $row['revision_sessions_per_week'] : null,
        'status' => (string) $row['status'],
    ];
}

function get_class_subjects(mysqli $conn, int $classId): array
{
    $sql = "SELECT cs.*, s.name AS subject_name, s.code AS subject_code, y.name AS academic_year_name, u.full_name AS teacher_name
            FROM class_subjects cs
            JOIN subjects s ON s.id = cs.subject_id
            JOIN academic_years y ON y.id = cs.academic_year_id
            LEFT JOIN users u ON u.id = cs.teacher_user_id
            WHERE cs.class_id = ? AND cs.is_deleted = 0
            ORDER BY y.start_date DESC, s.name ASC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $classId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = class_subject_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_subject_classes(mysqli $conn, int $subjectId): array
{
    $sql = "SELECT cs.*, c.name AS class_name, y.name AS academic_year_name, u.full_name AS teacher_name
            FROM class_subjects cs
            JOIN classes c ON c.id = cs.class_id
            JOIN academic_years y ON y.id = cs.academic_year_id
            LEFT JOIN users u ON u.id = cs.teacher_user_id
            WHERE cs.subject_id = ? AND cs.is_deleted = 0
            ORDER BY y.start_date DESC, c.display_order ASC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $subjectId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = class_subject_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_class_subject(mysqli $conn, int $id): ?array
{
    $sql = "SELECT cs.*, c.name AS class_name, s.name AS subject_name, s.code AS subject_code, y.name AS academic_year_name, u.full_name AS teacher_name
            FROM class_subjects cs
            JOIN classes c ON c.id = cs.class_id
            JOIN subjects s ON s.id = cs.subject_id
            JOIN academic_years y ON y.id = cs.academic_year_id
            LEFT JOIN users u ON u.id = cs.teacher_user_id
            WHERE cs.id = ? AND cs.is_deleted = 0 LIMIT 1";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? class_subject_row_to_array($row) : null;
}

function assign_subject_to_class(mysqli $conn, int $actorUserId, int $classId, int $subjectId, int $academicYearId, array $input): array
{
    $checkStmt = mysqli_prepare($conn, 'SELECT id FROM class_subjects WHERE class_id = ? AND subject_id = ? AND academic_year_id = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($checkStmt, 'iii', $classId, $subjectId, $academicYearId);
    mysqli_stmt_execute($checkStmt);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
    mysqli_stmt_close($checkStmt);
    if ($exists) {
        return ['success' => false, 'message' => 'This subject is already assigned to that class for this academic year.'];
    }

    $weeklyHours = (int) ($input['weekly_hours'] ?? 0) ?: null;
    $lessonsPerWeek = (int) ($input['lessons_per_week'] ?? 0) ?: null;
    $lessonDuration = (int) ($input['lesson_duration_minutes'] ?? 0) ?: null;
    $isDouble = !empty($input['is_double_lesson']) ? 1 : 0;
    $hasPractical = !empty($input['has_practical']) ? 1 : 0;
    $hasLab = !empty($input['has_lab']) ? 1 : 0;
    $revisionSessions = (int) ($input['revision_sessions_per_week'] ?? 0) ?: null;
    $teacherUserId = (int) ($input['teacher_user_id'] ?? 0) ?: null;

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO class_subjects
        (class_id, subject_id, academic_year_id, teacher_user_id, weekly_hours, lessons_per_week, lesson_duration_minutes,
         is_double_lesson, has_practical, has_lab, revision_sessions_per_week, created_by)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param(
        $stmt,
        'iiiiiiiiiiii',
        $classId, $subjectId, $academicYearId, $teacherUserId, $weeklyHours, $lessonsPerWeek, $lessonDuration,
        $isDouble, $hasPractical, $hasLab, $revisionSessions, $actorUserId
    );
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Assign subject to class failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to assign subject to class.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'CLASS_SUBJECT_ASSIGN', 'class_subjects', $newId, null, ['class_id' => $classId, 'subject_id' => $subjectId]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to assign subject to class.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Subject assigned to class.', 'data' => ['id' => $newId]];
}

function update_class_subject_hours(mysqli $conn, int $actorUserId, int $id, array $input): array
{
    $before = get_class_subject($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'This class-subject assignment was not found.'];
    }

    $weeklyHours = (int) ($input['weekly_hours'] ?? 0) ?: null;
    $lessonsPerWeek = (int) ($input['lessons_per_week'] ?? 0) ?: null;
    $lessonDuration = (int) ($input['lesson_duration_minutes'] ?? 0) ?: null;
    $isDouble = !empty($input['is_double_lesson']) ? 1 : 0;
    $hasPractical = !empty($input['has_practical']) ? 1 : 0;
    $hasLab = !empty($input['has_lab']) ? 1 : 0;
    $revisionSessions = (int) ($input['revision_sessions_per_week'] ?? 0) ?: null;

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE class_subjects SET weekly_hours = ?, lessons_per_week = ?, lesson_duration_minutes = ?,
                is_double_lesson = ?, has_practical = ?, has_lab = ?, revision_sessions_per_week = ?, updated_at = CURRENT_TIMESTAMP
            WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'iiiiiiii', $weeklyHours, $lessonsPerWeek, $lessonDuration, $isDouble, $hasPractical, $hasLab, $revisionSessions, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update subject hours.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'CLASS_SUBJECT_HOURS_UPDATE', 'class_subjects', $id, $before, ['weekly_hours' => $weeklyHours]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update subject hours.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Subject hours updated.'];
}

function remove_class_subject(mysqli $conn, int $actorUserId, int $id): array
{
    $classSubject = get_class_subject($conn, $id);
    if ($classSubject === null) {
        return ['success' => false, 'message' => 'This class-subject assignment was not found.'];
    }

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE class_subjects SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to remove subject from class.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'CLASS_SUBJECT_REMOVE', 'class_subjects', $id, $classSubject, null);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to remove subject from class.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Subject removed from class.'];
}
