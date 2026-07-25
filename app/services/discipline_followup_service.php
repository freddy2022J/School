<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/discipline_case_service.php';

const DISCIPLINE_FOLLOWUP_STATUSES = ['open', 'closed', 'reopened'];

const DISCIPLINE_FOLLOWUP_SELECT = "SELECT df.*, s.admission_number, s.first_name, s.middle_name, s.last_name,
        u.full_name AS responsible_staff_name, dc.case_number
    FROM discipline_followups df
    JOIN students s ON s.id = df.student_id
    LEFT JOIN users u ON u.id = df.responsible_staff_user_id
    JOIN discipline_cases dc ON dc.id = df.case_id";

function discipline_followup_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'case_id' => (int) $row['case_id'],
        'case_number' => (string) $row['case_number'],
        'student_id' => (int) $row['student_id'],
        'student_full_name' => trim($row['first_name'] . ' ' . ($row['middle_name'] ?? '') . ' ' . $row['last_name']),
        'admission_number' => $row['admission_number'],
        'responsible_staff_user_id' => isset($row['responsible_staff_user_id']) ? (int) $row['responsible_staff_user_id'] : null,
        'responsible_staff_name' => $row['responsible_staff_name'],
        'follow_up_date' => $row['follow_up_date'],
        'comments' => $row['comments'],
        'outcome' => $row['outcome'],
        'next_action' => $row['next_action'],
        'review_date' => $row['review_date'],
        'status' => (string) $row['status'],
        'created_at' => (string) $row['created_at'],
    ];
}

function get_discipline_followup(mysqli $conn, int $id): ?array
{
    $sql = DISCIPLINE_FOLLOWUP_SELECT . ' WHERE df.id = ? AND df.is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? discipline_followup_row_to_array($row) : null;
}

function get_followups_for_case(mysqli $conn, int $caseId): array
{
    $sql = DISCIPLINE_FOLLOWUP_SELECT . ' WHERE df.case_id = ? AND df.is_deleted = 0 ORDER BY df.follow_up_date DESC, df.id DESC';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $caseId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = discipline_followup_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $items;
}

function get_discipline_followups(mysqli $conn, array $filters = [], int $page = 1, int $perPage = 20): array
{
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = ['df.is_deleted = 0'];
    $params = [];
    $types = '';

    $studentId = (int) ($filters['student_id'] ?? 0);
    if ($studentId > 0) {
        $where[] = 'df.student_id = ?';
        $params[] = $studentId;
        $types .= 'i';
    }

    $status = (string) ($filters['status'] ?? '');
    if (in_array($status, DISCIPLINE_FOLLOWUP_STATUSES, true)) {
        $where[] = 'df.status = ?';
        $params[] = $status;
        $types .= 's';
    }

    $responsibleUserId = (int) ($filters['responsible_staff_user_id'] ?? 0);
    if ($responsibleUserId > 0) {
        $where[] = 'df.responsible_staff_user_id = ?';
        $params[] = $responsibleUserId;
        $types .= 'i';
    }

    $whereSql = implode(' AND ', $where);
    $joinBase = 'FROM discipline_followups df
        JOIN students s ON s.id = df.student_id
        LEFT JOIN users u ON u.id = df.responsible_staff_user_id
        JOIN discipline_cases dc ON dc.id = df.case_id';

    $countStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS cnt $joinBase WHERE $whereSql");
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $listSql = "SELECT df.*, s.admission_number, s.first_name, s.middle_name, s.last_name, u.full_name AS responsible_staff_name, dc.case_number
                $joinBase WHERE $whereSql ORDER BY df.follow_up_date ASC, df.id DESC LIMIT $perPage OFFSET $offset";
    $listStmt = mysqli_prepare($conn, $listSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($listStmt, $types, ...$params);
    }
    mysqli_stmt_execute($listStmt);
    $result = mysqli_stmt_get_result($listStmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = discipline_followup_row_to_array($row);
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

function create_discipline_followup(mysqli $conn, int $actorUserId, int $caseId, array $input): array
{
    $case = get_discipline_case($conn, $caseId);
    if ($case === null) {
        return ['success' => false, 'message' => 'Discipline case not found.'];
    }

    $responsibleStaffUserId = (int) ($input['responsible_staff_user_id'] ?? 0) ?: null;
    $followUpDate = (string) ($input['follow_up_date'] ?? '') ?: null;
    $comments = normalize_string((string) ($input['comments'] ?? ''), 500) ?: null;
    $nextAction = normalize_string((string) ($input['next_action'] ?? ''), 255) ?: null;
    $reviewDate = (string) ($input['review_date'] ?? '') ?: null;

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO discipline_followups (case_id, student_id, academic_year_id, term_id, responsible_staff_user_id, follow_up_date, comments, next_action, review_date, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        mysqli_rollback($conn);
        log_app_error('Create followup prepare failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create follow-up.'];
    }

    mysqli_stmt_bind_param(
        $stmt,
        'iiiiissssi',
        $caseId, $case['student_id'], $case['academic_year_id'], $case['term_id'], $responsibleStaffUserId,
        $followUpDate, $comments, $nextAction, $reviewDate, $actorUserId
    );
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create followup failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create follow-up.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'DISCIPLINE_FOLLOWUP_CREATE', 'discipline_followups', $newId, null, ['case_id' => $caseId]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create follow-up.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Follow-up created.', 'data' => ['id' => $newId]];
}

function update_discipline_followup(mysqli $conn, int $actorUserId, int $id, array $input): array
{
    $before = get_discipline_followup($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Follow-up not found.'];
    }

    $outcome = normalize_string((string) ($input['outcome'] ?? ''), 500) ?: null;
    $nextAction = normalize_string((string) ($input['next_action'] ?? ''), 255) ?: null;
    $reviewDate = (string) ($input['review_date'] ?? '') ?: null;
    $comments = normalize_string((string) ($input['comments'] ?? ''), 500) ?: null;

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE discipline_followups SET outcome = ?, next_action = ?, review_date = ?, comments = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'ssssi', $outcome, $nextAction, $reviewDate, $comments, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update follow-up.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'DISCIPLINE_FOLLOWUP_UPDATE', 'discipline_followups', $id, $before, ['outcome' => $outcome, 'next_action' => $nextAction]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update follow-up.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Follow-up updated.'];
}

function set_discipline_followup_status(mysqli $conn, int $actorUserId, int $id, string $status): array
{
    if (!in_array($status, DISCIPLINE_FOLLOWUP_STATUSES, true)) {
        return ['success' => false, 'message' => 'Invalid status.'];
    }

    $before = get_discipline_followup($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Follow-up not found.'];
    }

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE discipline_followups SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'si', $status, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update status.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'DISCIPLINE_FOLLOWUP_STATUS_CHANGE', 'discipline_followups', $id, ['status' => $before['status']], ['status' => $status]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update status.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Status updated to ' . $status . '.'];
}
