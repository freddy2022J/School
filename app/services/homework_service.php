<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/../helpers/upload_helper.php';
require_once __DIR__ . '/subject_service.php';

const HOMEWORK_TYPES = ['homework', 'assignment', 'project', 'research', 'practical', 'group_assignment', 'revision_exercise', 'quiz_preparation'];
const HOMEWORK_DIFFICULTY_LEVELS = ['easy', 'medium', 'hard'];
const HOMEWORK_STATUSES = ['draft', 'published', 'archived', 'cancelled'];
const LEARNING_MATERIAL_TYPES = ['lesson_notes', 'reference_book', 'worksheet', 'video', 'audio', 'external_link', 'presentation'];

const HOMEWORK_ATTACHMENT_MIME_TYPES = [
    'application/pdf', 'image/jpeg', 'image/png',
    'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'application/vnd.ms-powerpoint', 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
];
const LEARNING_MATERIAL_MIME_TYPES = [
    'application/pdf', 'image/jpeg', 'image/png',
    'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'application/vnd.ms-powerpoint', 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'video/mp4', 'audio/mpeg',
];

// ============================================================
// Row normalizers
// ============================================================

function homework_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'class_subject_id' => (int) $row['class_subject_id'],
        'class_name' => $row['class_name'] ?? null,
        'subject_name' => $row['subject_name'] ?? null,
        'teacher_name' => $row['teacher_name'] ?? null,
        'teacher_user_id' => isset($row['teacher_user_id']) ? (int) $row['teacher_user_id'] : null,
        'term_id' => (int) $row['term_id'],
        'term_name' => $row['term_name'] ?? null,
        'homework_code' => (string) $row['homework_code'],
        'title' => (string) $row['title'],
        'homework_type' => (string) $row['homework_type'],
        'description' => $row['description'],
        'objectives' => $row['objectives'],
        'expected_outcome' => $row['expected_outcome'],
        'submission_guidelines' => $row['submission_guidelines'],
        'estimated_completion_minutes' => isset($row['estimated_completion_minutes']) ? (int) $row['estimated_completion_minutes'] : null,
        'max_score' => (float) $row['max_score'],
        'passing_score' => isset($row['passing_score']) && $row['passing_score'] !== null ? (float) $row['passing_score'] : null,
        'difficulty_level' => (string) $row['difficulty_level'],
        'assigned_date' => (string) $row['assigned_date'],
        'due_date' => (string) $row['due_date'],
        'due_time' => $row['due_time'],
        'is_visible_to_students' => ((int) $row['is_visible_to_students']) === 1,
        'status' => (string) $row['status'],
        'created_by' => isset($row['created_by']) ? (int) $row['created_by'] : null,
        'created_by_name' => $row['created_by_name'] ?? null,
        'attachment_count' => isset($row['attachment_count']) ? (int) $row['attachment_count'] : null,
        'created_at' => (string) $row['created_at'],
        'updated_at' => (string) $row['updated_at'],
    ];
}

function learning_material_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'class_subject_id' => isset($row['class_subject_id']) ? (int) $row['class_subject_id'] : null,
        'class_name' => $row['class_name'] ?? null,
        'subject_name' => $row['subject_name'] ?? null,
        'title' => (string) $row['title'],
        'description' => $row['description'],
        'material_type' => (string) $row['material_type'],
        'file_path' => $row['file_path'],
        'original_name' => $row['original_name'],
        'mime_type' => $row['mime_type'],
        'file_size' => isset($row['file_size']) ? (int) $row['file_size'] : null,
        'external_url' => $row['external_url'],
        'uploaded_by' => isset($row['uploaded_by']) ? (int) $row['uploaded_by'] : null,
        'uploader_name' => $row['uploader_name'] ?? null,
        'created_at' => (string) $row['created_at'],
    ];
}

// ============================================================
// Ownership / scoping
// ============================================================

function teacher_teaches_class_subject(mysqli $conn, int $teacherUserId, int $classSubjectId): bool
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

function get_class_subject_options(mysqli $conn): array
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

function get_teachable_class_subjects_for_teacher(mysqli $conn, int $teacherUserId): array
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

// The "sees every homework, not ownership-scoped" signal -- reuses existing
// oversight permissions rather than inventing a new code, same reasoning as
// user_sees_all_attendance().
function homework_user_sees_all(mysqli $conn, int $userId): bool
{
    return user_has_permission($conn, $userId, 'homework.export') || user_has_permission($conn, $userId, 'homework.settings.manage');
}

function get_teacher_users(mysqli $conn): array
{
    $sql = "SELECT u.id, u.full_name FROM users u
            JOIN roles r ON r.id = u.role_id
            WHERE r.code = 'teacher' AND u.is_active = 1 AND u.is_deleted = 0
            ORDER BY u.full_name ASC";
    $result = mysqli_query($conn, $sql);

    return $result ? mysqli_fetch_all($result, MYSQLI_ASSOC) : [];
}

// ============================================================
// Homework: list / fetch
// ============================================================

function homework_select_sql(): string
{
    return "SELECT h.*, c.name AS class_name, sub.name AS subject_name, u.full_name AS teacher_name, cs.teacher_user_id,
                t.name AS term_name, cu.full_name AS created_by_name,
                (SELECT COUNT(*) FROM homework_attachments a WHERE a.homework_id = h.id AND a.is_deleted = 0) AS attachment_count
            FROM homeworks h
            JOIN class_subjects cs ON cs.id = h.class_subject_id
            JOIN classes c ON c.id = cs.class_id
            JOIN subjects sub ON sub.id = cs.subject_id
            LEFT JOIN users u ON u.id = cs.teacher_user_id
            JOIN terms t ON t.id = h.term_id
            LEFT JOIN users cu ON cu.id = h.created_by";
}

function build_homework_where(array $filters): array
{
    $where = ['h.is_deleted = 0'];
    $params = [];
    $types = '';

    $search = trim((string) ($filters['search'] ?? ''));
    if ($search !== '') {
        $where[] = '(h.title LIKE ? OR h.homework_code LIKE ?)';
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $types .= 'ss';
    }

    $termId = (int) ($filters['term_id'] ?? 0);
    if ($termId > 0) {
        $where[] = 'h.term_id = ?';
        $params[] = $termId;
        $types .= 'i';
    }

    $classId = (int) ($filters['class_id'] ?? 0);
    if ($classId > 0) {
        $where[] = 'cs.class_id = ?';
        $params[] = $classId;
        $types .= 'i';
    }

    $subjectId = (int) ($filters['subject_id'] ?? 0);
    if ($subjectId > 0) {
        $where[] = 'cs.subject_id = ?';
        $params[] = $subjectId;
        $types .= 'i';
    }

    // UI-filter convenience only (browsing/reporting by teacher), not an
    // ownership/security check -- ownership scoping uses class_subject_ids
    // below (populated from get_teachable_class_subjects_for_teacher(),
    // which does check teacher_allocations too).
    $teacherUserId = (int) ($filters['teacher_user_id'] ?? 0);
    if ($teacherUserId > 0) {
        $where[] = 'cs.teacher_user_id = ?';
        $params[] = $teacherUserId;
        $types .= 'i';
    }

    $status = (string) ($filters['status'] ?? '');
    if (in_array($status, HOMEWORK_STATUSES, true)) {
        $where[] = 'h.status = ?';
        $params[] = $status;
        $types .= 's';
    }

    $difficulty = (string) ($filters['difficulty_level'] ?? '');
    if (in_array($difficulty, HOMEWORK_DIFFICULTY_LEVELS, true)) {
        $where[] = 'h.difficulty_level = ?';
        $params[] = $difficulty;
        $types .= 's';
    }

    if (!empty($filters['class_subject_ids']) && is_array($filters['class_subject_ids'])) {
        $ids = array_values(array_unique(array_map('intval', $filters['class_subject_ids'])));
        if (empty($ids)) {
            // Teacher has no teachable class_subjects at all -- force zero rows
            // rather than accidentally falling through to an unscoped list.
            $where[] = '1 = 0';
        } else {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $where[] = "h.class_subject_id IN ($placeholders)";
            foreach ($ids as $classSubjectId) {
                $params[] = $classSubjectId;
                $types .= 'i';
            }
        }
    }

    return [implode(' AND ', $where), $params, $types];
}

function get_homeworks(mysqli $conn, array $filters, int $page = 1, int $perPage = 20): array
{
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    [$whereSql, $params, $types] = build_homework_where($filters);

    $countSql = "SELECT COUNT(*) AS cnt FROM homeworks h JOIN class_subjects cs ON cs.id = h.class_subject_id WHERE $whereSql";
    $countStmt = mysqli_prepare($conn, $countSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $sortColumns = [
        'due_date' => 'h.due_date',
        'assigned_date' => 'h.assigned_date',
        'title' => 'h.title',
        'status' => 'h.status',
        'created_at' => 'h.created_at',
    ];
    $sortKey = (string) ($filters['sort'] ?? 'due_date');
    $sortCol = $sortColumns[$sortKey] ?? $sortColumns['due_date'];
    $dir = (strtoupper((string) ($filters['dir'] ?? 'DESC')) === 'ASC') ? 'ASC' : 'DESC';

    $listSql = homework_select_sql() . " WHERE $whereSql ORDER BY $sortCol $dir LIMIT $perPage OFFSET $offset";
    $listStmt = mysqli_prepare($conn, $listSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($listStmt, $types, ...$params);
    }
    mysqli_stmt_execute($listStmt);
    $result = mysqli_stmt_get_result($listStmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = homework_row_to_array($row);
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

function export_homeworks_rows(mysqli $conn, array $filters): array
{
    [$whereSql, $params, $types] = build_homework_where($filters);

    $sql = homework_select_sql() . " WHERE $whereSql ORDER BY h.due_date DESC";
    $stmt = mysqli_prepare($conn, $sql);
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = homework_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_homework(mysqli $conn, int $id): ?array
{
    $sql = homework_select_sql() . ' WHERE h.id = ? AND h.is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? homework_row_to_array($row) : null;
}

function generate_unique_homework_code(mysqli $conn, string $title): string
{
    $base = strtoupper(trim($title));
    $base = preg_replace('/[^A-Z0-9]+/', '', $base);
    $base = $base ? substr($base, 0, 15) : 'HW';

    $code = $base;
    $suffix = 1;
    while (true) {
        $stmt = mysqli_prepare($conn, 'SELECT id FROM homeworks WHERE homework_code = ? LIMIT 1');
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
// Homework: mutations
// ============================================================

function validate_homework_input(mysqli $conn, array $input, ?int $classSubjectId = null): array
{
    $errors = [];

    $title = normalize_string((string) ($input['title'] ?? ''), 190);
    if ($title === '') {
        $errors['title'] = 'Title is required.';
    }

    $type = (string) ($input['homework_type'] ?? '');
    if (!in_array($type, HOMEWORK_TYPES, true)) {
        $errors['homework_type'] = 'Select a valid homework type.';
    }

    $difficulty = (string) ($input['difficulty_level'] ?? '');
    if (!in_array($difficulty, HOMEWORK_DIFFICULTY_LEVELS, true)) {
        $errors['difficulty_level'] = 'Select a valid difficulty level.';
    }

    $assignedDate = (string) ($input['assigned_date'] ?? '');
    $dueDate = (string) ($input['due_date'] ?? '');
    if (!is_valid_date($assignedDate)) {
        $errors['assigned_date'] = 'Enter a valid assigned date.';
    }
    if (!is_valid_date($dueDate)) {
        $errors['due_date'] = 'Enter a valid due date.';
    }
    if (is_valid_date($assignedDate) && is_valid_date($dueDate) && $dueDate < $assignedDate) {
        $errors['due_date'] = 'Due date must be on or after the assigned date.';
    }

    $maxScore = (float) ($input['max_score'] ?? 0);
    if ($maxScore <= 0) {
        $errors['max_score'] = 'Maximum score must be greater than zero.';
    }
    $passingScoreRaw = $input['passing_score'] ?? '';
    $passingScore = ($passingScoreRaw === '' || $passingScoreRaw === null) ? null : (float) $passingScoreRaw;
    if ($passingScore !== null && $maxScore > 0 && $passingScore > $maxScore) {
        $errors['passing_score'] = 'Passing score cannot exceed the maximum score.';
    }

    $termId = (int) ($input['term_id'] ?? 0);
    if ($termId <= 0) {
        $errors['term_id'] = 'Select a term.';
    } elseif ($classSubjectId !== null) {
        $checkStmt = mysqli_prepare($conn, 'SELECT cs.academic_year_id AS cs_year, t.academic_year_id AS term_year FROM class_subjects cs, terms t WHERE cs.id = ? AND t.id = ?');
        mysqli_stmt_bind_param($checkStmt, 'ii', $classSubjectId, $termId);
        mysqli_stmt_execute($checkStmt);
        $yearRow = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
        mysqli_stmt_close($checkStmt);
        if ($yearRow === null || (int) $yearRow['cs_year'] !== (int) $yearRow['term_year']) {
            $errors['term_id'] = "This term does not belong to the selected class/subject's academic year.";
        }
    }

    return $errors;
}

function create_homework(mysqli $conn, int $actorUserId, array $input): array
{
    $classSubjectId = (int) ($input['class_subject_id'] ?? 0);
    if ($classSubjectId <= 0 || get_class_subject($conn, $classSubjectId) === null) {
        return ['success' => false, 'message' => 'Select a valid class/subject.', 'errors' => ['class_subject_id' => 'Required.']];
    }

    $errors = validate_homework_input($conn, $input, $classSubjectId);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Please correct the errors below.', 'errors' => $errors];
    }

    $homeworkCode = strtoupper(normalize_string((string) ($input['homework_code'] ?? ''), 30));
    if ($homeworkCode === '') {
        $homeworkCode = generate_unique_homework_code($conn, (string) ($input['title'] ?? ''));
    } else {
        $checkStmt = mysqli_prepare($conn, 'SELECT id FROM homeworks WHERE homework_code = ? LIMIT 1');
        mysqli_stmt_bind_param($checkStmt, 's', $homeworkCode);
        mysqli_stmt_execute($checkStmt);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
        mysqli_stmt_close($checkStmt);
        if ($exists) {
            return ['success' => false, 'message' => 'That homework code is already in use.', 'errors' => ['homework_code' => 'Already exists.']];
        }
    }

    $title = normalize_string((string) $input['title'], 190);
    $termId = (int) $input['term_id'];
    $type = (string) $input['homework_type'];
    $description = normalize_string((string) ($input['description'] ?? ''), 4000) ?: null;
    $objectives = normalize_string((string) ($input['objectives'] ?? ''), 2000) ?: null;
    $expectedOutcome = normalize_string((string) ($input['expected_outcome'] ?? ''), 2000) ?: null;
    $submissionGuidelines = normalize_string((string) ($input['submission_guidelines'] ?? ''), 2000) ?: null;
    $estimatedMinutes = (int) ($input['estimated_completion_minutes'] ?? 0) ?: null;
    $maxScore = (float) $input['max_score'];
    $passingScoreRaw = $input['passing_score'] ?? '';
    $passingScore = ($passingScoreRaw === '' || $passingScoreRaw === null) ? null : (float) $passingScoreRaw;
    $difficulty = (string) $input['difficulty_level'];
    $assignedDate = (string) $input['assigned_date'];
    $dueDate = (string) $input['due_date'];
    $dueTime = normalize_string((string) ($input['due_time'] ?? ''), 8) ?: null;
    $isVisible = !empty($input['is_visible_to_students']) ? 1 : 0;

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO homeworks
            (class_subject_id, term_id, homework_code, title, homework_type, description, objectives, expected_outcome,
             submission_guidelines, estimated_completion_minutes, max_score, passing_score, difficulty_level,
             assigned_date, due_date, due_time, is_visible_to_students, status, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'draft\', ?)';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param(
        $stmt,
        'iisssssssiddssssii',
        $classSubjectId, $termId, $homeworkCode, $title, $type, $description, $objectives, $expectedOutcome,
        $submissionGuidelines, $estimatedMinutes, $maxScore, $passingScore, $difficulty,
        $assignedDate, $dueDate, $dueTime, $isVisible, $actorUserId
    );
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create homework failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create homework.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'HOMEWORK_CREATE', 'homeworks', $newId, null, ['title' => $title, 'homework_code' => $homeworkCode]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create homework.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Homework created.', 'data' => ['id' => $newId]];
}

function update_homework(mysqli $conn, int $actorUserId, int $id, array $input): array
{
    $before = get_homework($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Homework not found.'];
    }

    // class_subject_id/term_id are not editable here -- not re-parentable
    // after creation, matching how timetable entries don't let you re-point
    // a class_subject_id either. Re-validate against the ORIGINAL pairing.
    $errors = validate_homework_input($conn, array_merge($input, ['term_id' => $before['term_id']]), $before['class_subject_id']);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Please correct the errors below.', 'errors' => $errors];
    }

    $homeworkCode = strtoupper(normalize_string((string) ($input['homework_code'] ?? ''), 30));
    if ($homeworkCode === '') {
        return ['success' => false, 'message' => 'Homework code is required.', 'errors' => ['homework_code' => 'Required.']];
    }
    if ($homeworkCode !== $before['homework_code']) {
        $checkStmt = mysqli_prepare($conn, 'SELECT id FROM homeworks WHERE homework_code = ? AND id != ? LIMIT 1');
        mysqli_stmt_bind_param($checkStmt, 'si', $homeworkCode, $id);
        mysqli_stmt_execute($checkStmt);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
        mysqli_stmt_close($checkStmt);
        if ($exists) {
            return ['success' => false, 'message' => 'That homework code is already in use.', 'errors' => ['homework_code' => 'Already exists.']];
        }
    }

    $title = normalize_string((string) $input['title'], 190);
    $type = (string) $input['homework_type'];
    $description = normalize_string((string) ($input['description'] ?? ''), 4000) ?: null;
    $objectives = normalize_string((string) ($input['objectives'] ?? ''), 2000) ?: null;
    $expectedOutcome = normalize_string((string) ($input['expected_outcome'] ?? ''), 2000) ?: null;
    $submissionGuidelines = normalize_string((string) ($input['submission_guidelines'] ?? ''), 2000) ?: null;
    $estimatedMinutes = (int) ($input['estimated_completion_minutes'] ?? 0) ?: null;
    $maxScore = (float) $input['max_score'];
    $passingScoreRaw = $input['passing_score'] ?? '';
    $passingScore = ($passingScoreRaw === '' || $passingScoreRaw === null) ? null : (float) $passingScoreRaw;
    $difficulty = (string) $input['difficulty_level'];
    $assignedDate = (string) $input['assigned_date'];
    $dueDate = (string) $input['due_date'];
    $dueTime = normalize_string((string) ($input['due_time'] ?? ''), 8) ?: null;
    $isVisible = !empty($input['is_visible_to_students']) ? 1 : 0;

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE homeworks SET homework_code = ?, title = ?, homework_type = ?, description = ?, objectives = ?,
                expected_outcome = ?, submission_guidelines = ?, estimated_completion_minutes = ?, max_score = ?,
                passing_score = ?, difficulty_level = ?, assigned_date = ?, due_date = ?, due_time = ?,
                is_visible_to_students = ?, updated_at = CURRENT_TIMESTAMP
            WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param(
        $stmt,
        'sssssssiddssssii',
        $homeworkCode, $title, $type, $description, $objectives, $expectedOutcome, $submissionGuidelines,
        $estimatedMinutes, $maxScore, $passingScore, $difficulty, $assignedDate, $dueDate, $dueTime, $isVisible, $id
    );
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update homework.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'HOMEWORK_UPDATE', 'homeworks', $id, $before, ['title' => $title, 'homework_code' => $homeworkCode]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update homework.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Homework updated.'];
}

function set_homework_status(mysqli $conn, int $actorUserId, int $id, string $newStatus): array
{
    if (!in_array($newStatus, HOMEWORK_STATUSES, true)) {
        return ['success' => false, 'message' => 'Invalid status.'];
    }

    $before = get_homework($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Homework not found.'];
    }

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE homeworks SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'si', $newStatus, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update status.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'HOMEWORK_STATUS_CHANGE', 'homeworks', $id, ['status' => $before['status']], ['status' => $newStatus]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update status.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Homework status updated.'];
}

function delete_homework(mysqli $conn, int $actorUserId, int $id): array
{
    $before = get_homework($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Homework not found.'];
    }

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE homeworks SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete homework.'];
    }

    insert_audit_log($conn, $actorUserId, 'HOMEWORK_DELETE', 'homeworks', $id, $before, null);
    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Homework deleted.'];
}

function duplicate_homework(mysqli $conn, int $actorUserId, int $id): array
{
    $source = get_homework($conn, $id);
    if ($source === null) {
        return ['success' => false, 'message' => 'Homework not found.'];
    }

    $result = create_homework($conn, $actorUserId, [
        'class_subject_id' => $source['class_subject_id'],
        'term_id' => $source['term_id'],
        'homework_code' => '', // always regenerate -- never reuse the source's code
        'title' => $source['title'] . ' (Copy)',
        'homework_type' => $source['homework_type'],
        'description' => $source['description'],
        'objectives' => $source['objectives'],
        'expected_outcome' => $source['expected_outcome'],
        'submission_guidelines' => $source['submission_guidelines'],
        'estimated_completion_minutes' => $source['estimated_completion_minutes'],
        'max_score' => $source['max_score'],
        'passing_score' => $source['passing_score'],
        'difficulty_level' => $source['difficulty_level'],
        'assigned_date' => $source['assigned_date'],
        'due_date' => $source['due_date'],
        'due_time' => $source['due_time'],
        'is_visible_to_students' => $source['is_visible_to_students'],
    ]);

    if (!empty($result['success'])) {
        insert_audit_log($conn, $actorUserId, 'HOMEWORK_DUPLICATE', 'homeworks', $result['data']['id'], ['source_id' => $id], null);
    }

    return $result;
}

// ============================================================
// Homework attachments
// ============================================================

function get_homework_attachments(mysqli $conn, int $homeworkId): array
{
    $sql = 'SELECT a.*, u.full_name AS uploader_name
            FROM homework_attachments a
            LEFT JOIN users u ON u.id = a.uploaded_by
            WHERE a.homework_id = ? AND a.is_deleted = 0
            ORDER BY a.created_at DESC';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $homeworkId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    return $result ? mysqli_fetch_all($result, MYSQLI_ASSOC) : [];
}

function get_homework_attachment(mysqli $conn, int $id): ?array
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM homework_attachments WHERE id = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row;
}

function upload_homework_attachment(mysqli $conn, int $actorUserId, int $homeworkId, array $file): array
{
    if (get_homework($conn, $homeworkId) === null) {
        return ['success' => false, 'message' => 'Homework not found.'];
    }

    $uploadResult = secure_upload_file($file, HOMEWORK_ATTACHMENT_MIME_TYPES, HOMEWORK_ATTACHMENT_STORAGE_PATH);
    if (empty($uploadResult['success'])) {
        return ['success' => false, 'message' => (string) ($uploadResult['message'] ?? 'Unable to upload file.')];
    }

    $storedName = $uploadResult['data']['stored_name'];
    $mimeType = $uploadResult['data']['mime_type'];
    $size = $uploadResult['data']['size'];
    $originalName = normalize_string((string) ($file['name'] ?? ''), 255) ?: null;

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO homework_attachments (homework_id, file_path, original_name, mime_type, file_size, uploaded_by) VALUES (?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'isssii', $homeworkId, $storedName, $originalName, $mimeType, $size, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Upload homework attachment failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to save attachment.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'HOMEWORK_ATTACHMENT_UPLOAD', 'homework_attachments', $newId, null, ['homework_id' => $homeworkId, 'original_name' => $originalName]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to save attachment.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Attachment uploaded.', 'data' => ['id' => $newId]];
}

function delete_homework_attachment(mysqli $conn, int $actorUserId, int $id): array
{
    $attachment = get_homework_attachment($conn, $id);
    if ($attachment === null) {
        return ['success' => false, 'message' => 'Attachment not found.'];
    }

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE homework_attachments SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete attachment.'];
    }

    insert_audit_log($conn, $actorUserId, 'HOMEWORK_ATTACHMENT_DELETE', 'homework_attachments', $id, ['original_name' => $attachment['original_name']], null);
    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Attachment removed.'];
}

// ============================================================
// Learning materials
// ============================================================

function get_learning_materials(mysqli $conn, array $filters, int $page = 1, int $perPage = 20): array
{
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = ['m.is_deleted = 0'];
    $params = [];
    $types = '';

    $search = trim((string) ($filters['search'] ?? ''));
    if ($search !== '') {
        $where[] = 'm.title LIKE ?';
        $params[] = '%' . $search . '%';
        $types .= 's';
    }
    $classSubjectId = (int) ($filters['class_subject_id'] ?? 0);
    if ($classSubjectId > 0) {
        $where[] = 'm.class_subject_id = ?';
        $params[] = $classSubjectId;
        $types .= 'i';
    }
    $materialType = (string) ($filters['material_type'] ?? '');
    if (in_array($materialType, LEARNING_MATERIAL_TYPES, true)) {
        $where[] = 'm.material_type = ?';
        $params[] = $materialType;
        $types .= 's';
    }

    $whereSql = implode(' AND ', $where);
    $joinSql = 'LEFT JOIN class_subjects cs ON cs.id = m.class_subject_id
                LEFT JOIN classes c ON c.id = cs.class_id
                LEFT JOIN subjects sub ON sub.id = cs.subject_id
                LEFT JOIN users u ON u.id = m.uploaded_by';

    $countSql = "SELECT COUNT(*) AS cnt FROM learning_materials m $joinSql WHERE $whereSql";
    $countStmt = mysqli_prepare($conn, $countSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $listSql = "SELECT m.*, c.name AS class_name, sub.name AS subject_name, u.full_name AS uploader_name
                FROM learning_materials m $joinSql
                WHERE $whereSql
                ORDER BY m.created_at DESC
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
            $items[] = learning_material_row_to_array($row);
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

function get_learning_material(mysqli $conn, int $id): ?array
{
    $sql = 'SELECT m.*, c.name AS class_name, sub.name AS subject_name, u.full_name AS uploader_name
            FROM learning_materials m
            LEFT JOIN class_subjects cs ON cs.id = m.class_subject_id
            LEFT JOIN classes c ON c.id = cs.class_id
            LEFT JOIN subjects sub ON sub.id = cs.subject_id
            LEFT JOIN users u ON u.id = m.uploaded_by
            WHERE m.id = ? AND m.is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? learning_material_row_to_array($row) : null;
}

function create_learning_material(mysqli $conn, int $actorUserId, array $input, ?array $file): array
{
    $title = normalize_string((string) ($input['title'] ?? ''), 190);
    if ($title === '') {
        return ['success' => false, 'message' => 'Title is required.', 'errors' => ['title' => 'Required.']];
    }

    $materialType = (string) ($input['material_type'] ?? '');
    if (!in_array($materialType, LEARNING_MATERIAL_TYPES, true)) {
        return ['success' => false, 'message' => 'Select a valid material type.', 'errors' => ['material_type' => 'Invalid.']];
    }

    $classSubjectId = (int) ($input['class_subject_id'] ?? 0) ?: null;
    if ($classSubjectId !== null && get_class_subject($conn, $classSubjectId) === null) {
        return ['success' => false, 'message' => 'Select a valid class/subject.', 'errors' => ['class_subject_id' => 'Invalid.']];
    }

    $externalUrl = trim((string) ($input['external_url'] ?? ''));
    $hasFile = $file !== null && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK;
    $hasUrl = $externalUrl !== '';

    if ($hasFile && $hasUrl) {
        return ['success' => false, 'message' => 'Provide either a file or a link, not both.', 'errors' => ['source' => 'Choose one.']];
    }
    if (!$hasFile && !$hasUrl) {
        return ['success' => false, 'message' => 'Provide either a file or a link.', 'errors' => ['source' => 'Required.']];
    }
    if ($hasUrl && filter_var($externalUrl, FILTER_VALIDATE_URL) === false) {
        return ['success' => false, 'message' => 'Enter a valid URL.', 'errors' => ['external_url' => 'Invalid.']];
    }

    $description = normalize_string((string) ($input['description'] ?? ''), 2000) ?: null;
    $storedName = null;
    $originalName = null;
    $mimeType = null;
    $size = null;

    if ($hasFile) {
        $uploadResult = secure_upload_file($file, LEARNING_MATERIAL_MIME_TYPES, LEARNING_MATERIAL_STORAGE_PATH);
        if (empty($uploadResult['success'])) {
            return ['success' => false, 'message' => (string) ($uploadResult['message'] ?? 'Unable to upload file.')];
        }
        $storedName = $uploadResult['data']['stored_name'];
        $mimeType = $uploadResult['data']['mime_type'];
        $size = $uploadResult['data']['size'];
        $originalName = normalize_string((string) ($file['name'] ?? ''), 255) ?: null;
    }

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO learning_materials (class_subject_id, title, description, material_type, file_path, original_name, mime_type, file_size, external_url, uploaded_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    $urlValue = $hasUrl ? $externalUrl : null;
    mysqli_stmt_bind_param($stmt, 'issssssisi', $classSubjectId, $title, $description, $materialType, $storedName, $originalName, $mimeType, $size, $urlValue, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create learning material failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create learning material.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'LEARNING_MATERIAL_CREATE', 'learning_materials', $newId, null, ['title' => $title]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create learning material.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Learning material added.', 'data' => ['id' => $newId]];
}

function delete_learning_material(mysqli $conn, int $actorUserId, int $id): array
{
    $material = get_learning_material($conn, $id);
    if ($material === null) {
        return ['success' => false, 'message' => 'Learning material not found.'];
    }

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE learning_materials SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete learning material.'];
    }

    insert_audit_log($conn, $actorUserId, 'LEARNING_MATERIAL_DELETE', 'learning_materials', $id, ['title' => $material['title']], null);
    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Learning material removed.'];
}

// ============================================================
// Settings
// ============================================================

function get_homework_settings(mysqli $conn): array
{
    $result = mysqli_query($conn, 'SELECT * FROM homework_settings WHERE id = 1');
    $row = $result ? mysqli_fetch_assoc($result) : null;

    if (!$row) {
        return ['default_max_score' => 100.00, 'default_passing_score' => 50.00];
    }

    return [
        'default_max_score' => (float) $row['default_max_score'],
        'default_passing_score' => (float) $row['default_passing_score'],
    ];
}

function update_homework_settings(mysqli $conn, int $actorUserId, array $input): array
{
    $before = get_homework_settings($conn);

    $maxScore = (float) ($input['default_max_score'] ?? 0);
    if ($maxScore <= 0) {
        return ['success' => false, 'message' => 'Default maximum score must be greater than zero.', 'errors' => ['default_max_score' => 'Must be > 0.']];
    }
    $passingScore = (float) ($input['default_passing_score'] ?? 0);
    if ($passingScore < 0 || $passingScore > $maxScore) {
        return ['success' => false, 'message' => 'Default passing score must be between 0 and the maximum score.', 'errors' => ['default_passing_score' => 'Out of range.']];
    }

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE homework_settings SET default_max_score = ?, default_passing_score = ?, updated_by = ?, updated_at = CURRENT_TIMESTAMP WHERE id = 1');
    mysqli_stmt_bind_param($stmt, 'ddi', $maxScore, $passingScore, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update settings.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'HOMEWORK_SETTINGS_UPDATE', 'homework_settings', 1, $before, ['default_max_score' => $maxScore, 'default_passing_score' => $passingScore]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update settings.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Settings updated.'];
}

function get_published_homework_count(mysqli $conn): int
{
    $result = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM homeworks WHERE status = 'published' AND is_deleted = 0");
    $row = $result ? mysqli_fetch_assoc($result) : null;

    return (int) ($row['cnt'] ?? 0);
}
