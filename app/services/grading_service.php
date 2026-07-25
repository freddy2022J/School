<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/school_service.php';

const PROMOTION_RULE_TYPES = ['promote_min_average', 'conditional_min_average', 'division_boundary'];
const REMARKS_TEMPLATE_CATEGORIES = ['teacher', 'dos', 'principal'];

// ============================================================
// Row normalizers
// ============================================================

function grading_scale_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'education_level' => (string) $row['education_level'],
        'is_default' => ((int) $row['is_default']) === 1,
        'is_active' => ((int) $row['is_active']) === 1,
        'is_deleted' => ((int) $row['is_deleted']) === 1,
        'created_by' => isset($row['created_by']) ? (int) $row['created_by'] : null,
        'created_at' => (string) $row['created_at'],
        'updated_at' => (string) $row['updated_at'],
    ];
}

function grade_boundary_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'scale_id' => (int) $row['scale_id'],
        'grade_letter' => (string) $row['grade_letter'],
        'min_score' => (float) $row['min_score'],
        'max_score' => (float) $row['max_score'],
        'grade_point' => isset($row['grade_point']) && $row['grade_point'] !== null ? (float) $row['grade_point'] : null,
        'remark' => $row['remark'],
        'is_pass' => ((int) $row['is_pass']) === 1,
        'display_order' => (int) $row['display_order'],
        'is_deleted' => ((int) $row['is_deleted']) === 1,
    ];
}

function exam_type_weight_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'education_level' => (string) $row['education_level'],
        'exam_type_id' => (int) $row['exam_type_id'],
        'exam_type_name' => $row['exam_type_name'] ?? null,
        'exam_type_code' => $row['exam_type_code'] ?? null,
        'weight_percent' => (float) $row['weight_percent'],
    ];
}

function promotion_rule_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'education_level' => (string) $row['education_level'],
        'rule_type' => (string) $row['rule_type'],
        'division_label' => $row['division_label'],
        'min_points' => isset($row['min_points']) && $row['min_points'] !== null ? (float) $row['min_points'] : null,
        'min_average' => isset($row['min_average']) && $row['min_average'] !== null ? (float) $row['min_average'] : null,
        'display_order' => (int) $row['display_order'],
        'is_active' => ((int) $row['is_active']) === 1,
        'is_deleted' => ((int) $row['is_deleted']) === 1,
    ];
}

function remarks_template_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'category' => (string) $row['category'],
        'grade_band' => $row['grade_band'],
        'remark_text' => (string) $row['remark_text'],
        'is_active' => ((int) $row['is_active']) === 1,
        'is_deleted' => ((int) $row['is_deleted']) === 1,
    ];
}

// ============================================================
// Grading scales
// ============================================================

function get_grading_scales(mysqli $conn, ?string $educationLevel = null, bool $includeDeleted = false): array
{
    $where = $includeDeleted ? [] : ['is_deleted = 0'];
    $params = [];
    $types = '';

    if ($educationLevel !== null && in_array($educationLevel, EDUCATION_LEVELS, true)) {
        $where[] = 'education_level = ?';
        $params[] = $educationLevel;
        $types .= 's';
    }

    $sql = 'SELECT * FROM grading_scales' . (empty($where) ? '' : ' WHERE ' . implode(' AND ', $where))
        . ' ORDER BY education_level ASC, is_default DESC, name ASC';
    $stmt = mysqli_prepare($conn, $sql);
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = grading_scale_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_grading_scale(mysqli $conn, int $id): ?array
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM grading_scales WHERE id = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? grading_scale_row_to_array($row) : null;
}

function get_default_grading_scale_for_level(mysqli $conn, string $educationLevel): ?array
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM grading_scales WHERE education_level = ? AND is_default = 1 AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($stmt, 's', $educationLevel);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if ($row) {
        return grading_scale_row_to_array($row);
    }

    // Fall back to any active scale for the level if none is marked default,
    // rather than returning null and forcing every caller to handle "no
    // scale configured at all" as a special case.
    $stmt = mysqli_prepare($conn, 'SELECT * FROM grading_scales WHERE education_level = ? AND is_active = 1 AND is_deleted = 0 ORDER BY id ASC LIMIT 1');
    mysqli_stmt_bind_param($stmt, 's', $educationLevel);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? grading_scale_row_to_array($row) : null;
}

function validate_grading_scale_input(array $input): array
{
    $errors = [];
    $name = normalize_string((string) ($input['name'] ?? ''), 100);
    $level = (string) ($input['education_level'] ?? '');

    if ($name === '') {
        $errors['name'] = 'Name is required.';
    }
    if (!in_array($level, EDUCATION_LEVELS, true)) {
        $errors['education_level'] = 'Select a valid education level.';
    }

    return $errors;
}

function create_grading_scale(mysqli $conn, int $actorUserId, array $input): array
{
    $errors = validate_grading_scale_input($input);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Please correct the errors below.', 'errors' => $errors];
    }

    $name = normalize_string((string) $input['name'], 100);
    $level = (string) $input['education_level'];
    $makeDefault = !empty($input['is_default']) ? 1 : 0;

    mysqli_begin_transaction($conn);

    if ($makeDefault === 1) {
        $clearStmt = mysqli_prepare($conn, 'UPDATE grading_scales SET is_default = 0 WHERE education_level = ?');
        mysqli_stmt_bind_param($clearStmt, 's', $level);
        mysqli_stmt_execute($clearStmt);
        mysqli_stmt_close($clearStmt);
    }

    $stmt = mysqli_prepare($conn, 'INSERT INTO grading_scales (name, education_level, is_default, is_active, created_by) VALUES (?, ?, ?, 1, ?)');
    mysqli_stmt_bind_param($stmt, 'ssii', $name, $level, $makeDefault, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create grading scale failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create grading scale.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'GRADING_SCALE_CREATE', 'grading_scales', $newId, null, ['name' => $name, 'education_level' => $level]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create grading scale.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Grading scale created.', 'data' => ['id' => $newId]];
}

function set_default_grading_scale(mysqli $conn, int $actorUserId, int $id): array
{
    $before = get_grading_scale($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Grading scale not found.'];
    }

    mysqli_begin_transaction($conn);

    $clearStmt = mysqli_prepare($conn, 'UPDATE grading_scales SET is_default = 0 WHERE education_level = ?');
    mysqli_stmt_bind_param($clearStmt, 's', $before['education_level']);
    mysqli_stmt_execute($clearStmt);
    mysqli_stmt_close($clearStmt);

    $stmt = mysqli_prepare($conn, 'UPDATE grading_scales SET is_default = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to set default grading scale.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'GRADING_SCALE_SET_DEFAULT', 'grading_scales', $id, ['is_default' => false], ['is_default' => true]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to set default grading scale.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Default grading scale updated.'];
}

function delete_grading_scale(mysqli $conn, int $actorUserId, int $id): array
{
    $before = get_grading_scale($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Grading scale not found.'];
    }
    if ($before['is_default']) {
        return ['success' => false, 'message' => 'Cannot delete the default scale for its education level. Set another scale as default first.'];
    }

    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, 'UPDATE grading_scales SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete grading scale.'];
    }

    insert_audit_log($conn, $actorUserId, 'GRADING_SCALE_DELETE', 'grading_scales', $id, $before, null);
    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Grading scale deleted.'];
}

// ============================================================
// Grade boundaries
// ============================================================

function get_grade_boundaries(mysqli $conn, int $scaleId): array
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM grade_boundaries WHERE scale_id = ? AND is_deleted = 0 ORDER BY display_order ASC, min_score DESC');
    mysqli_stmt_bind_param($stmt, 'i', $scaleId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = grade_boundary_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

// Never errors -- a score that matches no configured boundary (gap in the
// scale, or no scale configured at all) falls back to a synthetic
// "Ungraded" row rather than null/exception, so every caller (results
// engine, report card renderer) can display *something* without a
// null-check at every use site.
function resolve_grade_for_score(mysqli $conn, ?int $scaleId, float $score): array
{
    $fallback = [
        'id' => 0,
        'scale_id' => $scaleId,
        'grade_letter' => 'N/A',
        'min_score' => null,
        'max_score' => null,
        'grade_point' => null,
        'remark' => 'Ungraded',
        'is_pass' => false,
        'display_order' => 0,
    ];

    if ($scaleId === null || $scaleId <= 0) {
        return $fallback;
    }

    $stmt = mysqli_prepare($conn, 'SELECT * FROM grade_boundaries WHERE scale_id = ? AND is_deleted = 0 AND ? >= min_score AND ? <= max_score ORDER BY display_order ASC LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'idd', $scaleId, $score, $score);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? grade_boundary_row_to_array($row) : $fallback;
}

function resolve_grade_for_education_level(mysqli $conn, string $educationLevel, float $score): array
{
    $scale = get_default_grading_scale_for_level($conn, $educationLevel);

    return resolve_grade_for_score($conn, $scale['id'] ?? null, $score);
}

function upsert_grade_boundary(mysqli $conn, int $actorUserId, array $input): array
{
    $scaleId = (int) ($input['scale_id'] ?? 0);
    if ($scaleId <= 0 || get_grading_scale($conn, $scaleId) === null) {
        return ['success' => false, 'message' => 'Select a valid grading scale.', 'errors' => ['scale_id' => 'Required.']];
    }

    $gradeLetter = strtoupper(normalize_string((string) ($input['grade_letter'] ?? ''), 5));
    if ($gradeLetter === '') {
        return ['success' => false, 'message' => 'Grade letter is required.', 'errors' => ['grade_letter' => 'Required.']];
    }

    $minScore = (float) ($input['min_score'] ?? 0);
    $maxScore = (float) ($input['max_score'] ?? 0);
    if ($maxScore < $minScore) {
        return ['success' => false, 'message' => 'Max score cannot be below min score.', 'errors' => ['max_score' => 'Invalid range.']];
    }

    $gradePointRaw = $input['grade_point'] ?? '';
    $gradePoint = ($gradePointRaw === '' || $gradePointRaw === null) ? null : (float) $gradePointRaw;
    $remark = normalize_string((string) ($input['remark'] ?? ''), 190) ?: null;
    $isPass = !empty($input['is_pass']) ? 1 : 0;
    $displayOrder = (int) ($input['display_order'] ?? 0);
    $id = (int) ($input['id'] ?? 0);

    mysqli_begin_transaction($conn);

    if ($id > 0) {
        $stmt = mysqli_prepare($conn, 'UPDATE grade_boundaries SET grade_letter = ?, min_score = ?, max_score = ?, grade_point = ?, remark = ?, is_pass = ?, display_order = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND scale_id = ?');
        mysqli_stmt_bind_param($stmt, 'sdddsiiii', $gradeLetter, $minScore, $maxScore, $gradePoint, $remark, $isPass, $displayOrder, $id, $scaleId);
        $ok = mysqli_stmt_execute($stmt);
        $recordId = $id;
        $action = 'GRADE_BOUNDARY_UPDATE';
    } else {
        $stmt = mysqli_prepare($conn, 'INSERT INTO grade_boundaries (scale_id, grade_letter, min_score, max_score, grade_point, remark, is_pass, display_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        mysqli_stmt_bind_param($stmt, 'isdddsii', $scaleId, $gradeLetter, $minScore, $maxScore, $gradePoint, $remark, $isPass, $displayOrder);
        $ok = mysqli_stmt_execute($stmt);
        $recordId = (int) mysqli_insert_id($conn);
        $action = 'GRADE_BOUNDARY_CREATE';
    }
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Upsert grade boundary failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to save grade boundary.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, $action, 'grade_boundaries', $recordId, null, ['grade_letter' => $gradeLetter, 'min_score' => $minScore, 'max_score' => $maxScore]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to save grade boundary.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Grade boundary saved.', 'data' => ['id' => $recordId]];
}

function delete_grade_boundary(mysqli $conn, int $actorUserId, int $id): array
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM grade_boundaries WHERE id = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $before = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if ($before === null) {
        return ['success' => false, 'message' => 'Grade boundary not found.'];
    }

    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, 'UPDATE grade_boundaries SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete grade boundary.'];
    }

    insert_audit_log($conn, $actorUserId, 'GRADE_BOUNDARY_DELETE', 'grade_boundaries', $id, grade_boundary_row_to_array($before), null);
    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Grade boundary deleted.'];
}

// ============================================================
// Exam type weights
// ============================================================

function get_exam_type_weights(mysqli $conn, string $educationLevel): array
{
    $sql = 'SELECT w.*, et.name AS exam_type_name, et.code AS exam_type_code
            FROM exam_type_weights w
            JOIN exam_types et ON et.id = w.exam_type_id
            WHERE w.education_level = ? AND w.is_deleted = 0 AND et.is_deleted = 0
            ORDER BY et.display_order ASC';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 's', $educationLevel);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = exam_type_weight_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function update_exam_type_weight(mysqli $conn, int $actorUserId, string $educationLevel, int $examTypeId, float $weightPercent): array
{
    if (!in_array($educationLevel, EDUCATION_LEVELS, true)) {
        return ['success' => false, 'message' => 'Invalid education level.'];
    }
    if ($weightPercent < 0 || $weightPercent > 100) {
        return ['success' => false, 'message' => 'Weight must be between 0 and 100.'];
    }

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'INSERT INTO exam_type_weights (education_level, exam_type_id, weight_percent) VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE weight_percent = VALUES(weight_percent), is_deleted = 0, updated_at = CURRENT_TIMESTAMP');
    mysqli_stmt_bind_param($stmt, 'sid', $educationLevel, $examTypeId, $weightPercent);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Update exam type weight failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update weight.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'EXAM_TYPE_WEIGHT_UPDATE', 'exam_type_weights', null, null, [
        'education_level' => $educationLevel, 'exam_type_id' => $examTypeId, 'weight_percent' => $weightPercent,
    ]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update weight.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Weight updated.'];
}

// Sum of configured weights for a level -- used by the settings page to
// warn (not block; a term with an exam type not yet sat can legitimately
// have its present weights not yet sum to 100) if the total looks wrong.
function get_exam_type_weight_total(mysqli $conn, string $educationLevel): float
{
    $stmt = mysqli_prepare($conn, 'SELECT COALESCE(SUM(weight_percent), 0) AS total FROM exam_type_weights WHERE education_level = ? AND is_deleted = 0');
    mysqli_stmt_bind_param($stmt, 's', $educationLevel);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return (float) ($row['total'] ?? 0);
}

// ============================================================
// Promotion rules
// ============================================================

function get_promotion_rules(mysqli $conn, ?string $educationLevel = null): array
{
    $where = ['is_deleted = 0'];
    $params = [];
    $types = '';

    if ($educationLevel !== null) {
        $where[] = 'education_level = ?';
        $params[] = $educationLevel;
        $types .= 's';
    }

    $sql = 'SELECT * FROM promotion_rules WHERE ' . implode(' AND ', $where) . ' ORDER BY education_level ASC, rule_type ASC, display_order ASC';
    $stmt = mysqli_prepare($conn, $sql);
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = promotion_rule_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function upsert_promotion_rule(mysqli $conn, int $actorUserId, array $input): array
{
    $level = (string) ($input['education_level'] ?? '');
    $ruleType = (string) ($input['rule_type'] ?? '');
    if (!in_array($level, EDUCATION_LEVELS, true)) {
        return ['success' => false, 'message' => 'Select a valid education level.', 'errors' => ['education_level' => 'Required.']];
    }
    if (!in_array($ruleType, PROMOTION_RULE_TYPES, true)) {
        return ['success' => false, 'message' => 'Select a valid rule type.', 'errors' => ['rule_type' => 'Required.']];
    }

    $divisionLabel = normalize_string((string) ($input['division_label'] ?? ''), 20) ?: null;
    $minPointsRaw = $input['min_points'] ?? '';
    $minPoints = ($minPointsRaw === '' || $minPointsRaw === null) ? null : (float) $minPointsRaw;
    $minAverageRaw = $input['min_average'] ?? '';
    $minAverage = ($minAverageRaw === '' || $minAverageRaw === null) ? null : (float) $minAverageRaw;
    $displayOrder = (int) ($input['display_order'] ?? 0);
    $id = (int) ($input['id'] ?? 0);

    if ($ruleType === 'division_boundary' && $minPoints === null) {
        return ['success' => false, 'message' => 'Minimum points is required for a division boundary rule.', 'errors' => ['min_points' => 'Required.']];
    }
    if ($ruleType !== 'division_boundary' && $minAverage === null) {
        return ['success' => false, 'message' => 'Minimum average is required for this rule type.', 'errors' => ['min_average' => 'Required.']];
    }

    mysqli_begin_transaction($conn);

    if ($id > 0) {
        $stmt = mysqli_prepare($conn, 'UPDATE promotion_rules SET division_label = ?, min_points = ?, min_average = ?, display_order = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
        mysqli_stmt_bind_param($stmt, 'sddii', $divisionLabel, $minPoints, $minAverage, $displayOrder, $id);
        $ok = mysqli_stmt_execute($stmt);
        $recordId = $id;
        $action = 'PROMOTION_RULE_UPDATE';
    } else {
        $stmt = mysqli_prepare($conn, 'INSERT INTO promotion_rules (education_level, rule_type, division_label, min_points, min_average, display_order, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)');
        mysqli_stmt_bind_param($stmt, 'sssddii', $level, $ruleType, $divisionLabel, $minPoints, $minAverage, $displayOrder, $actorUserId);
        $ok = mysqli_stmt_execute($stmt);
        $recordId = (int) mysqli_insert_id($conn);
        $action = 'PROMOTION_RULE_CREATE';
    }
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Upsert promotion rule failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to save promotion rule.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, $action, 'promotion_rules', $recordId, null, ['education_level' => $level, 'rule_type' => $ruleType]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to save promotion rule.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Promotion rule saved.', 'data' => ['id' => $recordId]];
}

function delete_promotion_rule(mysqli $conn, int $actorUserId, int $id): array
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM promotion_rules WHERE id = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $before = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if ($before === null) {
        return ['success' => false, 'message' => 'Promotion rule not found.'];
    }

    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, 'UPDATE promotion_rules SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete promotion rule.'];
    }

    insert_audit_log($conn, $actorUserId, 'PROMOTION_RULE_DELETE', 'promotion_rules', $id, promotion_rule_row_to_array($before), null);
    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Promotion rule deleted.'];
}

// Pure decision function -- no DB writes. Returns only 'promoted'/
// 'conditional'/'repeat'; 'graduated'/'transferred' are always a manual
// DOS/Director decision applied via results_service::override_promotion_status(),
// never inferred here.
function determine_promotion_status(mysqli $conn, string $educationLevel, ?float $averagePercentage, ?float $totalPoints): array
{
    $rules = get_promotion_rules($conn, $educationLevel);
    $divisionRules = array_values(array_filter($rules, fn (array $r) => $r['rule_type'] === 'division_boundary'));

    if (!empty($divisionRules) && $totalPoints !== null) {
        // Highest-points-threshold-met wins -- rules are ascending by min_points
        // asc/desc irrelevant here since we explicitly sort descending.
        usort($divisionRules, fn (array $a, array $b) => $b['min_points'] <=> $a['min_points']);
        foreach ($divisionRules as $rule) {
            if ($totalPoints >= (float) $rule['min_points']) {
                return ['status' => 'promoted', 'label' => (string) $rule['division_label']];
            }
        }

        return ['status' => 'repeat', 'label' => 'Ungraded'];
    }

    $promoteRule = null;
    $conditionalRule = null;
    foreach ($rules as $rule) {
        if ($rule['rule_type'] === 'promote_min_average') {
            $promoteRule = $rule;
        } elseif ($rule['rule_type'] === 'conditional_min_average') {
            $conditionalRule = $rule;
        }
    }

    if ($averagePercentage === null) {
        return ['status' => 'repeat', 'label' => 'Repeat Class'];
    }
    if ($promoteRule !== null && $averagePercentage >= (float) $promoteRule['min_average']) {
        return ['status' => 'promoted', 'label' => 'Promoted'];
    }
    if ($conditionalRule !== null && $averagePercentage >= (float) $conditionalRule['min_average']) {
        return ['status' => 'conditional', 'label' => 'Conditional Promotion'];
    }

    return ['status' => 'repeat', 'label' => 'Repeat Class'];
}

// ============================================================
// Remarks templates
// ============================================================

function get_remarks_templates(mysqli $conn, ?string $category = null, ?string $gradeBand = null): array
{
    $where = ['is_deleted = 0', 'is_active = 1'];
    $params = [];
    $types = '';

    if ($category !== null && in_array($category, REMARKS_TEMPLATE_CATEGORIES, true)) {
        $where[] = 'category = ?';
        $params[] = $category;
        $types .= 's';
    }
    if ($gradeBand !== null) {
        $where[] = '(grade_band = ? OR grade_band IS NULL)';
        $params[] = $gradeBand;
        $types .= 's';
    }

    $sql = 'SELECT * FROM remarks_templates WHERE ' . implode(' AND ', $where) . ' ORDER BY category ASC, grade_band ASC, id ASC';
    $stmt = mysqli_prepare($conn, $sql);
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = remarks_template_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function create_remarks_template(mysqli $conn, int $actorUserId, array $input): array
{
    $category = (string) ($input['category'] ?? '');
    if (!in_array($category, REMARKS_TEMPLATE_CATEGORIES, true)) {
        return ['success' => false, 'message' => 'Select a valid category.', 'errors' => ['category' => 'Required.']];
    }

    $remarkText = normalize_string((string) ($input['remark_text'] ?? ''), 255);
    if ($remarkText === '') {
        return ['success' => false, 'message' => 'Remark text is required.', 'errors' => ['remark_text' => 'Required.']];
    }

    $gradeBand = strtoupper(normalize_string((string) ($input['grade_band'] ?? ''), 10)) ?: null;

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'INSERT INTO remarks_templates (category, grade_band, remark_text, created_by) VALUES (?, ?, ?, ?)');
    mysqli_stmt_bind_param($stmt, 'sssi', $category, $gradeBand, $remarkText, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create remarks template failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create remarks template.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'REMARKS_TEMPLATE_CREATE', 'remarks_templates', $newId, null, ['category' => $category, 'remark_text' => $remarkText]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create remarks template.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Remarks template created.', 'data' => ['id' => $newId]];
}

function delete_remarks_template(mysqli $conn, int $actorUserId, int $id): array
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM remarks_templates WHERE id = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $before = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if ($before === null) {
        return ['success' => false, 'message' => 'Remarks template not found.'];
    }

    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, 'UPDATE remarks_templates SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete remarks template.'];
    }

    insert_audit_log($conn, $actorUserId, 'REMARKS_TEMPLATE_DELETE', 'remarks_templates', $id, remarks_template_row_to_array($before), null);
    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Remarks template deleted.'];
}
