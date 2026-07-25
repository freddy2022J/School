<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/parent_notification_service.php';
require_once __DIR__ . '/academic_service.php';

const BEHAVIOR_RECORD_STATUSES = ['active', 'revoked'];

const BEHAVIOR_RECORD_SELECT = "SELECT br.*, bc.name AS category_name, bcr.name AS reward_name,
        s.student_code, s.admission_number, s.first_name, s.middle_name, s.last_name,
        c.name AS class_name, u.full_name AS recorded_by_name
    FROM behavior_records br
    JOIN behavior_categories bc ON bc.id = br.category_id
    LEFT JOIN behavior_rewards bcr ON bcr.id = br.reward_id
    JOIN students s ON s.id = br.student_id
    LEFT JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
    LEFT JOIN classes c ON c.id = e.class_id
    LEFT JOIN users u ON u.id = br.created_by";

function behavior_record_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'student_id' => (int) $row['student_id'],
        'student_full_name' => trim($row['first_name'] . ' ' . ($row['middle_name'] ?? '') . ' ' . $row['last_name']),
        'admission_number' => $row['admission_number'],
        'class_name' => $row['class_name'],
        'term_id' => (int) $row['term_id'],
        'category_id' => (int) $row['category_id'],
        'category_name' => (string) $row['category_name'],
        'reward_id' => isset($row['reward_id']) ? (int) $row['reward_id'] : null,
        'reward_name' => $row['reward_name'],
        'description' => $row['description'],
        'show_on_report_card' => ((int) $row['show_on_report_card']) === 1,
        'status' => (string) $row['status'],
        'recorded_by_name' => $row['recorded_by_name'],
        'created_at' => (string) $row['created_at'],
    ];
}

function get_behavior_record(mysqli $conn, int $id): ?array
{
    $sql = BEHAVIOR_RECORD_SELECT . ' WHERE br.id = ? AND br.is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? behavior_record_row_to_array($row) : null;
}

function get_behavior_records(mysqli $conn, array $filters = [], int $page = 1, int $perPage = 20): array
{
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = ['br.is_deleted = 0'];
    $params = [];
    $types = '';

    $search = trim((string) ($filters['search'] ?? ''));
    if ($search !== '') {
        $where[] = '(s.admission_number LIKE ? OR CONCAT(s.first_name, " ", s.last_name) LIKE ?)';
        $like = '%' . $search . '%';
        $params = array_merge($params, [$like, $like]);
        $types .= 'ss';
    }

    $studentId = (int) ($filters['student_id'] ?? 0);
    if ($studentId > 0) {
        $where[] = 'br.student_id = ?';
        $params[] = $studentId;
        $types .= 'i';
    }

    $categoryId = (int) ($filters['category_id'] ?? 0);
    if ($categoryId > 0) {
        $where[] = 'br.category_id = ?';
        $params[] = $categoryId;
        $types .= 'i';
    }

    $termId = (int) ($filters['term_id'] ?? 0);
    if ($termId > 0) {
        $where[] = 'br.term_id = ?';
        $params[] = $termId;
        $types .= 'i';
    }

    $whereSql = implode(' AND ', $where);
    $joinBase = 'FROM behavior_records br
        JOIN behavior_categories bc ON bc.id = br.category_id
        LEFT JOIN behavior_rewards bcr ON bcr.id = br.reward_id
        JOIN students s ON s.id = br.student_id
        LEFT JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
        LEFT JOIN classes c ON c.id = e.class_id
        LEFT JOIN users u ON u.id = br.created_by';

    $countStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS cnt $joinBase WHERE $whereSql");
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $listSql = "SELECT br.*, bc.name AS category_name, bcr.name AS reward_name,
                s.student_code, s.admission_number, s.first_name, s.middle_name, s.last_name,
                c.name AS class_name, u.full_name AS recorded_by_name
                $joinBase WHERE $whereSql ORDER BY br.created_at DESC LIMIT $perPage OFFSET $offset";
    $listStmt = mysqli_prepare($conn, $listSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($listStmt, $types, ...$params);
    }
    mysqli_stmt_execute($listStmt);
    $result = mysqli_stmt_get_result($listStmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = behavior_record_row_to_array($row);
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

function get_behavior_records_for_student(mysqli $conn, int $studentId, int $limit = 50): array
{
    return get_behavior_records($conn, ['student_id' => $studentId], 1, $limit)['items'];
}

// The report card's "Recognition" line only ever shows records explicitly
// flagged show_on_report_card=1 for that exact term -- a teacher recording
// behavior has to opt in per-record, it's never shown by default.
function get_report_card_behavior_records(mysqli $conn, int $studentId, int $termId): array
{
    $records = get_behavior_records($conn, ['student_id' => $studentId, 'term_id' => $termId], 1, 50)['items'];

    return array_values(array_filter($records, fn ($r) => $r['show_on_report_card'] && $r['status'] === 'active'));
}

function create_behavior_record(mysqli $conn, int $actorUserId, array $input): array
{
    $errors = [];
    $studentId = (int) ($input['student_id'] ?? 0);
    $categoryId = (int) ($input['category_id'] ?? 0);
    $termId = (int) ($input['term_id'] ?? 0);

    if ($studentId <= 0) {
        $errors['student_id'] = 'Select a valid student.';
    }
    if ($categoryId <= 0) {
        $errors['category_id'] = 'Select a behavior category.';
    }
    if ($termId <= 0) {
        $errors['term_id'] = 'Select a term.';
    }
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $termRow = get_term($conn, $termId);
    $academicYearId = $termRow['academic_year_id'] ?? 0;
    $rewardId = (int) ($input['reward_id'] ?? 0) ?: null;
    $description = normalize_string((string) ($input['description'] ?? ''), 2000) ?: null;
    $showOnReportCard = !empty($input['show_on_report_card']) ? 1 : 0;

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO behavior_records (student_id, academic_year_id, term_id, category_id, reward_id, description, show_on_report_card, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        mysqli_rollback($conn);
        log_app_error('Create behavior record prepare failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to record behavior.'];
    }

    mysqli_stmt_bind_param($stmt, 'iiiiisii', $studentId, $academicYearId, $termId, $categoryId, $rewardId, $description, $showOnReportCard, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create behavior record failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to record behavior.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'BEHAVIOR_RECORD_CREATE', 'behavior_records', $newId, null, ['student_id' => $studentId, 'category_id' => $categoryId]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to record behavior.'];
    }

    mysqli_commit($conn);

    create_parent_notification(
        $conn,
        $studentId,
        'behavior_improvement',
        'Positive behavior recorded',
        'Your child has been recognized for positive behavior.',
        'behavior_records',
        $newId,
        $academicYearId,
        $termId
    );

    return ['success' => true, 'message' => 'Behavior record created.', 'data' => ['id' => $newId]];
}

function set_behavior_record_status(mysqli $conn, int $actorUserId, int $id, string $status): array
{
    if (!in_array($status, BEHAVIOR_RECORD_STATUSES, true)) {
        return ['success' => false, 'message' => 'Invalid status.'];
    }

    $before = get_behavior_record($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Behavior record not found.'];
    }

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE behavior_records SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'si', $status, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update status.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'BEHAVIOR_RECORD_STATUS_CHANGE', 'behavior_records', $id, ['status' => $before['status']], ['status' => $status]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update status.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Status updated to ' . $status . '.'];
}
