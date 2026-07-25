<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/results_service.php';
require_once __DIR__ . '/marks_workflow_service.php';
require_once __DIR__ . '/student_service.php';
require_once __DIR__ . '/school_service.php';

const REPORT_CARD_STATUSES = ['draft', 'pending_approval', 'published', 'archived'];
const REPORT_CARD_TEMPLATE_TOGGLES = ['show_attendance', 'show_teacher_comment', 'show_dos_comment', 'show_principal_comment'];

// ============================================================
// Row normalizers
// ============================================================

function report_card_template_row_to_array(array $row): array
{
    $layout = [];
    if (!empty($row['layout_config'])) {
        $decoded = json_decode((string) $row['layout_config'], true);
        $layout = is_array($decoded) ? $decoded : [];
    }

    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'education_level' => (string) $row['education_level'],
        'layout_config' => $layout,
        'is_default' => ((int) $row['is_default']) === 1,
        'is_active' => ((int) $row['is_active']) === 1,
        'is_deleted' => ((int) $row['is_deleted']) === 1,
        'created_at' => (string) $row['created_at'],
    ];
}

function report_card_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'student_id' => (int) $row['student_id'],
        'template_id' => isset($row['template_id']) ? (int) $row['template_id'] : null,
        'card_type' => (string) $row['card_type'],
        'class_id' => isset($row['class_id']) && $row['class_id'] !== null ? (int) $row['class_id'] : null,
        'stream_id' => isset($row['stream_id']) && $row['stream_id'] !== null ? (int) $row['stream_id'] : null,
        'status' => (string) $row['status'],
        'generated_by' => isset($row['generated_by']) ? (int) $row['generated_by'] : null,
        'generated_at' => $row['generated_at'],
        'academic_year_id' => (int) $row['academic_year_id'],
        'term_id' => isset($row['term_id']) && $row['term_id'] !== null ? (int) $row['term_id'] : null,
        'created_at' => (string) $row['created_at'],
    ];
}

// ============================================================
// Templates
// ============================================================

function get_report_card_templates(mysqli $conn, ?string $educationLevel = null, bool $includeDeleted = false): array
{
    $where = $includeDeleted ? [] : ['is_deleted = 0'];
    $params = [];
    $types = '';

    if ($educationLevel !== null) {
        $where[] = 'education_level = ?';
        $params[] = $educationLevel;
        $types .= 's';
    }

    $sql = 'SELECT * FROM report_card_templates' . (empty($where) ? '' : ' WHERE ' . implode(' AND ', $where)) . ' ORDER BY education_level ASC, is_default DESC, name ASC';
    $stmt = mysqli_prepare($conn, $sql);
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = report_card_template_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_report_card_template(mysqli $conn, int $id): ?array
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM report_card_templates WHERE id = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? report_card_template_row_to_array($row) : null;
}

function get_default_report_card_template(mysqli $conn, string $educationLevel): ?array
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM report_card_templates WHERE education_level = ? AND is_default = 1 AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($stmt, 's', $educationLevel);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if ($row) {
        return report_card_template_row_to_array($row);
    }

    $stmt = mysqli_prepare($conn, 'SELECT * FROM report_card_templates WHERE education_level = ? AND is_active = 1 AND is_deleted = 0 ORDER BY id ASC LIMIT 1');
    mysqli_stmt_bind_param($stmt, 's', $educationLevel);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? report_card_template_row_to_array($row) : null;
}

function create_report_card_template(mysqli $conn, int $actorUserId, array $input): array
{
    $name = normalize_string((string) ($input['name'] ?? ''), 100);
    $level = (string) ($input['education_level'] ?? '');
    if ($name === '') {
        return ['success' => false, 'message' => 'Name is required.', 'errors' => ['name' => 'Required.']];
    }
    if (!in_array($level, EDUCATION_LEVELS, true)) {
        return ['success' => false, 'message' => 'Select a valid education level.', 'errors' => ['education_level' => 'Required.']];
    }

    $layout = [
        'show_attendance' => !empty($input['show_attendance']),
        'show_teacher_comment' => !empty($input['show_teacher_comment']),
        'show_dos_comment' => !empty($input['show_dos_comment']),
        'show_principal_comment' => !empty($input['show_principal_comment']),
        'watermark_text' => normalize_string((string) ($input['watermark_text'] ?? ''), 100),
    ];
    $layoutJson = json_encode($layout, JSON_UNESCAPED_UNICODE);
    $makeDefault = !empty($input['is_default']) ? 1 : 0;

    mysqli_begin_transaction($conn);

    if ($makeDefault === 1) {
        $clearStmt = mysqli_prepare($conn, 'UPDATE report_card_templates SET is_default = 0 WHERE education_level = ?');
        mysqli_stmt_bind_param($clearStmt, 's', $level);
        mysqli_stmt_execute($clearStmt);
        mysqli_stmt_close($clearStmt);
    }

    $stmt = mysqli_prepare($conn, 'INSERT INTO report_card_templates (name, education_level, layout_config, is_default, is_active, created_by) VALUES (?, ?, ?, ?, 1, ?)');
    mysqli_stmt_bind_param($stmt, 'sssii', $name, $level, $layoutJson, $makeDefault, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create report card template failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create template.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'REPORT_CARD_TEMPLATE_CREATE', 'report_card_templates', $newId, null, ['name' => $name, 'education_level' => $level]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create template.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Template created.', 'data' => ['id' => $newId]];
}

function set_default_report_card_template(mysqli $conn, int $actorUserId, int $id): array
{
    $before = get_report_card_template($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Template not found.'];
    }

    mysqli_begin_transaction($conn);

    $clearStmt = mysqli_prepare($conn, 'UPDATE report_card_templates SET is_default = 0 WHERE education_level = ?');
    mysqli_stmt_bind_param($clearStmt, 's', $before['education_level']);
    mysqli_stmt_execute($clearStmt);
    mysqli_stmt_close($clearStmt);

    $stmt = mysqli_prepare($conn, 'UPDATE report_card_templates SET is_default = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to set default template.'];
    }

    insert_audit_log($conn, $actorUserId, 'REPORT_CARD_TEMPLATE_SET_DEFAULT', 'report_card_templates', $id, null, ['is_default' => true]);
    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Default template updated.'];
}

function delete_report_card_template(mysqli $conn, int $actorUserId, int $id): array
{
    $before = get_report_card_template($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Template not found.'];
    }
    if ($before['is_default']) {
        return ['success' => false, 'message' => 'Cannot delete the default template for its education level.'];
    }

    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, 'UPDATE report_card_templates SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete template.'];
    }

    insert_audit_log($conn, $actorUserId, 'REPORT_CARD_TEMPLATE_DELETE', 'report_card_templates', $id, $before, null);
    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Template deleted.'];
}

// ============================================================
// Generation (Fix B: snapshot class_id/stream_id at generation time)
// ============================================================

function resolve_student_class_snapshot(mysqli $conn, int $studentId, int $academicYearId): array
{
    $stmt = mysqli_prepare($conn, 'SELECT class_id, stream_id FROM student_enrollments WHERE student_id = ? AND academic_year_id = ? AND is_current = 1 AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'ii', $studentId, $academicYearId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return [
        'class_id' => $row !== null && $row['class_id'] !== null ? (int) $row['class_id'] : null,
        'stream_id' => $row !== null && $row['stream_id'] !== null ? (int) $row['stream_id'] : null,
    ];
}

// One report_cards row per (student, term). class_id/stream_id are
// snapshotted from the student's enrollment at generation time -- both the
// first generation and any later regeneration -- so a promotion/transfer
// after this point never changes how this specific card is filtered or
// rendered (Fix B).
function generate_report_card(mysqli $conn, int $actorUserId, int $studentId, int $termId, ?int $templateId = null): array
{
    $term = get_term($conn, $termId);
    if ($term === null) {
        return ['success' => false, 'message' => 'Term not found.'];
    }
    $academicYearId = (int) $term['academic_year_id'];

    $termResult = get_student_term_result($conn, $studentId, $termId);
    if ($termResult === null) {
        return ['success' => false, 'message' => 'No generated term result found for this student. Generate results first.'];
    }

    $snapshot = resolve_student_class_snapshot($conn, $studentId, $academicYearId);

    if ($templateId === null) {
        $educationLevel = get_student_education_level($conn, $studentId, $academicYearId) ?? 'mixed';
        $template = get_default_report_card_template($conn, $educationLevel);
        $templateId = $template['id'] ?? null;
    }

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO report_cards (student_id, template_id, card_type, class_id, stream_id, status, generated_by, generated_at, academic_year_id, term_id, created_by)
            VALUES (?, ?, \'term\', ?, ?, \'draft\', ?, CURRENT_TIMESTAMP, ?, ?, ?)
            ON DUPLICATE KEY UPDATE template_id = VALUES(template_id), class_id = VALUES(class_id), stream_id = VALUES(stream_id),
                generated_by = VALUES(generated_by), generated_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'iiiiiiii', $studentId, $templateId, $snapshot['class_id'], $snapshot['stream_id'], $actorUserId, $academicYearId, $termId, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Generate report card failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to generate report card.'];
    }

    $idStmt = mysqli_prepare($conn, "SELECT id FROM report_cards WHERE student_id = ? AND term_id = ? AND card_type = 'term' LIMIT 1");
    mysqli_stmt_bind_param($idStmt, 'ii', $studentId, $termId);
    mysqli_stmt_execute($idStmt);
    $cardId = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($idStmt))['id'] ?? 0);
    mysqli_stmt_close($idStmt);

    $auditOk = insert_audit_log($conn, $actorUserId, 'REPORT_CARD_GENERATE', 'report_cards', $cardId, null, ['student_id' => $studentId, 'term_id' => $termId]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to generate report card.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Report card generated.', 'data' => ['id' => $cardId]];
}

function bulk_generate_report_cards(mysqli $conn, int $actorUserId, int $classId, int $termId): array
{
    $term = get_term($conn, $termId);
    if ($term === null) {
        return ['success' => false, 'message' => 'Term not found.'];
    }

    $roster = get_exam_class_roster($conn, $classId, (int) $term['academic_year_id']);
    $generated = 0;
    $skipped = 0;
    foreach ($roster as $student) {
        $result = generate_report_card($conn, $actorUserId, $student['student_id'], $termId);
        if (!empty($result['success'])) {
            $generated++;
        } else {
            $skipped++;
        }
    }

    return ['success' => true, 'message' => "Generated $generated report card(s), $skipped skipped (no term result yet)."];
}

// ============================================================
// Render-time data assembly (Fix B: snapshot-aware class/stream + class_size)
// ============================================================

function get_report_card_data(mysqli $conn, int $studentId, int $termId, ?int $templateIdOverride = null): ?array
{
    $stmt = mysqli_prepare($conn, "SELECT * FROM report_cards WHERE student_id = ? AND term_id = ? AND card_type = 'term' LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'ii', $studentId, $termId);
    mysqli_stmt_execute($stmt);
    $cardRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if ($cardRow === null) {
        return null;
    }
    $card = report_card_row_to_array($cardRow);

    $student = get_student($conn, $studentId);
    if ($student === null) {
        return null;
    }

    $classSize = null;

    // Overlay the SNAPSHOTTED class/stream (not the student's current
    // enrollment) so a promotion/transfer after this card was generated
    // never changes what it displays (Fix B).
    if ($card['class_id'] !== null) {
        $classStmt = mysqli_prepare($conn, 'SELECT name FROM classes WHERE id = ? LIMIT 1');
        mysqli_stmt_bind_param($classStmt, 'i', $card['class_id']);
        mysqli_stmt_execute($classStmt);
        $classRow = mysqli_fetch_assoc(mysqli_stmt_get_result($classStmt));
        mysqli_stmt_close($classStmt);
        $student['class_name'] = $classRow['name'] ?? $student['class_name'];

        if ($card['stream_id'] !== null) {
            $streamStmt = mysqli_prepare($conn, 'SELECT name FROM class_streams WHERE id = ? LIMIT 1');
            mysqli_stmt_bind_param($streamStmt, 'i', $card['stream_id']);
            mysqli_stmt_execute($streamStmt);
            $streamRow = mysqli_fetch_assoc(mysqli_stmt_get_result($streamStmt));
            mysqli_stmt_close($streamStmt);
            $student['stream_name'] = $streamRow['name'] ?? null;
        } else {
            $student['stream_name'] = null;
        }

        $classSize = get_class_size_for_term($conn, $card['class_id'], $termId);
    }

    $term = get_term($conn, $termId);
    $termResult = get_student_term_result($conn, $studentId, $termId);
    $subjectResults = get_student_subject_results($conn, $studentId, $termId);
    $attendance = get_student_attendance_summary($conn, $studentId, $termId);
    $school = get_primary_school($conn);

    if ($templateIdOverride !== null) {
        $template = get_report_card_template($conn, $templateIdOverride);
    } elseif ($card['template_id'] !== null) {
        $template = get_report_card_template($conn, $card['template_id']);
    } else {
        $template = null;
    }
    if ($template === null) {
        $educationLevel = get_student_education_level($conn, $studentId, (int) ($term['academic_year_id'] ?? 0)) ?? 'mixed';
        $template = get_default_report_card_template($conn, $educationLevel);
    }

    return [
        'report_card' => $card,
        'school' => $school,
        'student' => $student,
        'term' => $term,
        'term_result' => $termResult,
        'subject_results' => $subjectResults,
        'attendance' => $attendance,
        'template' => $template,
        'class_size' => $classSize,
    ];
}

// ============================================================
// Listing (Fix B: filter/join on the stored snapshot, not current enrollment)
// ============================================================

function get_report_cards(mysqli $conn, array $filters = [], int $page = 1, int $perPage = 20): array
{
    $page = max(1, $page);
    $perPage = max(1, min(200, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = ['rc.card_type = \'term\''];
    $params = [];
    $types = '';

    $classId = (int) ($filters['class_id'] ?? 0);
    if ($classId > 0) {
        $where[] = 'rc.class_id = ?';
        $params[] = $classId;
        $types .= 'i';
    }
    $streamId = (int) ($filters['stream_id'] ?? 0);
    if ($streamId > 0) {
        $where[] = 'rc.stream_id = ?';
        $params[] = $streamId;
        $types .= 'i';
    }
    $termId = (int) ($filters['term_id'] ?? 0);
    if ($termId > 0) {
        $where[] = 'rc.term_id = ?';
        $params[] = $termId;
        $types .= 'i';
    }
    $status = (string) ($filters['status'] ?? '');
    if (in_array($status, REPORT_CARD_STATUSES, true)) {
        $where[] = 'rc.status = ?';
        $params[] = $status;
        $types .= 's';
    }

    $whereSql = implode(' AND ', $where);

    $countStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS cnt FROM report_cards rc WHERE $whereSql");
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $sql = "SELECT rc.*, CONCAT_WS(' ', s.first_name, NULLIF(s.middle_name, ''), s.last_name) AS student_name,
                s.admission_number, c.name AS class_name, st.name AS stream_name
            FROM report_cards rc
            JOIN students s ON s.id = rc.student_id
            LEFT JOIN classes c ON c.id = rc.class_id
            LEFT JOIN class_streams st ON st.id = rc.stream_id
            WHERE $whereSql
            ORDER BY s.last_name ASC, s.first_name ASC
            LIMIT $perPage OFFSET $offset";
    $stmt = mysqli_prepare($conn, $sql);
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $item = report_card_row_to_array($row);
            $item['student_name'] = $row['student_name'];
            $item['admission_number'] = $row['admission_number'];
            $item['class_name'] = $row['class_name'];
            $item['stream_name'] = $row['stream_name'];
            $items[] = $item;
        }
    }
    mysqli_stmt_close($stmt);

    return [
        'items' => $items,
        'total' => $total,
        'page' => $page,
        'per_page' => $perPage,
        'total_pages' => (int) ceil($total / max(1, $perPage)),
    ];
}

function get_report_card(mysqli $conn, int $id): ?array
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM report_cards WHERE id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? report_card_row_to_array($row) : null;
}

function archive_report_card(mysqli $conn, int $actorUserId, int $id): array
{
    $before = get_report_card($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Report card not found.'];
    }

    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, "UPDATE report_cards SET status = 'archived', updated_at = CURRENT_TIMESTAMP WHERE id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to archive report card.'];
    }

    insert_audit_log($conn, $actorUserId, 'REPORT_CARD_ARCHIVE', 'report_cards', $id, ['status' => $before['status']], ['status' => 'archived']);
    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Report card archived.'];
}

// ============================================================
// Publish
// ============================================================

function publish_results_and_report_cards(mysqli $conn, int $actorUserId, string $scope, ?int $classId, ?int $streamId, int $academicYearId, ?int $termId): array
{
    if (!in_array($scope, ['class', 'stream', 'school'], true)) {
        return ['success' => false, 'message' => 'Invalid publish scope.'];
    }
    if ($scope !== 'school' && $classId === null) {
        return ['success' => false, 'message' => 'Select a class.'];
    }
    if ($scope === 'stream' && $streamId === null) {
        return ['success' => false, 'message' => 'Select a stream.'];
    }
    if ($termId === null) {
        return ['success' => false, 'message' => 'Select a term.'];
    }

    mysqli_begin_transaction($conn);

    // term_results: scoped via current enrollment (this is a forward
    // "publish for who's here now" action, not a historical lookup).
    if ($scope === 'school') {
        $trStmt = mysqli_prepare($conn, "UPDATE term_results SET status = 'published', updated_at = CURRENT_TIMESTAMP WHERE term_id = ?");
        mysqli_stmt_bind_param($trStmt, 'i', $termId);
    } elseif ($scope === 'class') {
        $trStmt = mysqli_prepare($conn, "UPDATE term_results tr JOIN student_enrollments e ON e.student_id = tr.student_id AND e.is_current = 1 AND e.is_deleted = 0
            SET tr.status = 'published', tr.updated_at = CURRENT_TIMESTAMP WHERE tr.term_id = ? AND e.class_id = ?");
        mysqli_stmt_bind_param($trStmt, 'ii', $termId, $classId);
    } else {
        $trStmt = mysqli_prepare($conn, "UPDATE term_results tr JOIN student_enrollments e ON e.student_id = tr.student_id AND e.is_current = 1 AND e.is_deleted = 0
            SET tr.status = 'published', tr.updated_at = CURRENT_TIMESTAMP WHERE tr.term_id = ? AND e.class_id = ? AND e.stream_id = ?");
        mysqli_stmt_bind_param($trStmt, 'iii', $termId, $classId, $streamId);
    }
    $ok = mysqli_stmt_execute($trStmt);
    mysqli_stmt_close($trStmt);

    if ($ok) {
        if ($scope === 'school') {
            $srStmt = mysqli_prepare($conn, "UPDATE subject_results SET status = 'published', updated_at = CURRENT_TIMESTAMP WHERE term_id = ?");
            mysqli_stmt_bind_param($srStmt, 'i', $termId);
        } elseif ($scope === 'class') {
            $srStmt = mysqli_prepare($conn, "UPDATE subject_results sr JOIN class_subjects cs ON cs.id = sr.class_subject_id
                SET sr.status = 'published', sr.updated_at = CURRENT_TIMESTAMP WHERE sr.term_id = ? AND cs.class_id = ?");
            mysqli_stmt_bind_param($srStmt, 'ii', $termId, $classId);
        } else {
            $srStmt = mysqli_prepare($conn, "UPDATE subject_results sr JOIN class_subjects cs ON cs.id = sr.class_subject_id
                JOIN student_enrollments e ON e.student_id = sr.student_id AND e.is_current = 1 AND e.is_deleted = 0
                SET sr.status = 'published', sr.updated_at = CURRENT_TIMESTAMP WHERE sr.term_id = ? AND cs.class_id = ? AND e.stream_id = ?");
            mysqli_stmt_bind_param($srStmt, 'iii', $termId, $classId, $streamId);
        }
        $ok = mysqli_stmt_execute($srStmt);
        mysqli_stmt_close($srStmt);
    }

    if ($ok) {
        // report_cards: scoped via the SNAPSHOTTED class/stream, consistent with Fix B.
        if ($scope === 'school') {
            $rcStmt = mysqli_prepare($conn, "UPDATE report_cards SET status = 'published', updated_at = CURRENT_TIMESTAMP WHERE term_id = ? AND card_type = 'term'");
            mysqli_stmt_bind_param($rcStmt, 'i', $termId);
        } elseif ($scope === 'class') {
            $rcStmt = mysqli_prepare($conn, "UPDATE report_cards SET status = 'published', updated_at = CURRENT_TIMESTAMP WHERE term_id = ? AND card_type = 'term' AND class_id = ?");
            mysqli_stmt_bind_param($rcStmt, 'ii', $termId, $classId);
        } else {
            $rcStmt = mysqli_prepare($conn, "UPDATE report_cards SET status = 'published', updated_at = CURRENT_TIMESTAMP WHERE term_id = ? AND card_type = 'term' AND class_id = ? AND stream_id = ?");
            mysqli_stmt_bind_param($rcStmt, 'iii', $termId, $classId, $streamId);
        }
        $ok = mysqli_stmt_execute($rcStmt);
        mysqli_stmt_close($rcStmt);
    }

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Publish results failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to publish results.'];
    }

    $pubStmt = mysqli_prepare($conn, "INSERT INTO result_publications (scope, class_id, stream_id, published_by, published_at, academic_year_id, term_id, status, created_by) VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP, ?, ?, 'published', ?)");
    mysqli_stmt_bind_param($pubStmt, 'siiiiii', $scope, $classId, $streamId, $actorUserId, $academicYearId, $termId, $actorUserId);
    $pubOk = mysqli_stmt_execute($pubStmt);
    $publicationId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($pubStmt);

    if (!$pubOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to publish results.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'RESULTS_PUBLISH', 'result_publications', $publicationId, null, ['scope' => $scope, 'class_id' => $classId, 'stream_id' => $streamId, 'term_id' => $termId]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to publish results.'];
    }

    mysqli_commit($conn);

    notify_published_results($conn, $scope, $classId, $streamId, $academicYearId, $termId, $publicationId);

    return ['success' => true, 'message' => 'Results and report cards published.', 'data' => ['id' => $publicationId]];
}

// In-app notification fan-out to students and their linked parents whose
// results were just published, plus the class's subject teachers.
function notify_published_results(mysqli $conn, string $scope, ?int $classId, ?int $streamId, int $academicYearId, ?int $termId, int $publicationId): void
{
    $where = ["e.is_current = 1", "e.is_deleted = 0", "e.academic_year_id = ?"];
    $params = [$academicYearId];
    $types = 'i';

    if ($scope !== 'school') {
        $where[] = 'e.class_id = ?';
        $params[] = $classId;
        $types .= 'i';
    }
    if ($scope === 'stream') {
        $where[] = 'e.stream_id = ?';
        $params[] = $streamId;
        $types .= 'i';
    }

    $sql = 'SELECT DISTINCT s.user_id AS student_user_id, p.user_id AS parent_user_id
            FROM student_enrollments e
            JOIN students s ON s.id = e.student_id
            LEFT JOIN student_parent_relationships spr ON spr.student_id = s.id AND spr.is_deleted = 0
            LEFT JOIN parents p ON p.id = spr.parent_id
            WHERE ' . implode(' AND ', $where);
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $recipients = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            if (!empty($row['student_user_id'])) {
                $recipients[] = (int) $row['student_user_id'];
            }
            if (!empty($row['parent_user_id'])) {
                $recipients[] = (int) $row['parent_user_id'];
            }
        }
    }
    mysqli_stmt_close($stmt);

    if (empty($recipients)) {
        return;
    }

    notify_marks_stage_transition($conn, 'results_published', 'New results have been published.', $recipients, $publicationId, $academicYearId, $termId);
}

function get_result_publications(mysqli $conn, array $filters = []): array
{
    $where = ['1 = 1'];
    $params = [];
    $types = '';

    $academicYearId = (int) ($filters['academic_year_id'] ?? 0);
    if ($academicYearId > 0) {
        $where[] = 'rp.academic_year_id = ?';
        $params[] = $academicYearId;
        $types .= 'i';
    }

    $sql = "SELECT rp.*, c.name AS class_name, st.name AS stream_name, u.full_name AS published_by_name
            FROM result_publications rp
            LEFT JOIN classes c ON c.id = rp.class_id
            LEFT JOIN class_streams st ON st.id = rp.stream_id
            LEFT JOIN users u ON u.id = rp.published_by
            WHERE " . implode(' AND ', $where) . '
            ORDER BY rp.published_at DESC';
    $stmt = mysqli_prepare($conn, $sql);
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = [
                'id' => (int) $row['id'],
                'scope' => (string) $row['scope'],
                'class_name' => $row['class_name'],
                'stream_name' => $row['stream_name'],
                'published_by_name' => $row['published_by_name'],
                'published_at' => $row['published_at'],
                'status' => (string) $row['status'],
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}
