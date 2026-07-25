<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/parent_notification_service.php';
require_once __DIR__ . '/academic_service.php';

const DISCIPLINE_SUSPENSION_STATUSES = ['pending', 'approved', 'active', 'completed', 'cancelled'];

function generate_unique_suspension_number(mysqli $conn): string
{
    do {
        $candidate = 'SUS-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(4)));
        $stmt = mysqli_prepare($conn, 'SELECT id FROM discipline_suspensions WHERE suspension_number = ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 's', $candidate);
        mysqli_stmt_execute($stmt);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
    } while ($exists);

    return $candidate;
}

const DISCIPLINE_SUSPENSION_SELECT = "SELECT ds.*, s.student_code, s.admission_number, s.first_name, s.middle_name, s.last_name,
        c.name AS class_name, u.full_name AS approved_by_name, dc.case_number
    FROM discipline_suspensions ds
    JOIN students s ON s.id = ds.student_id
    LEFT JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
    LEFT JOIN classes c ON c.id = e.class_id
    LEFT JOIN users u ON u.id = ds.approved_by_user_id
    LEFT JOIN discipline_cases dc ON dc.id = ds.case_id";

// The stored status only changes on an explicit action (approve/reject); the
// EFFECTIVE status layers today's date on top for display, same "derive
// rather than cron-update" rule Finance's invoices use for overdue.
function suspension_effective_status(array $row): string
{
    if (!in_array($row['status'], ['approved', 'active'], true)) {
        return $row['status'];
    }

    $today = date('Y-m-d');
    if ($today < $row['start_date']) {
        return 'approved';
    }
    if ($today > $row['end_date']) {
        return 'completed';
    }

    return 'active';
}

function discipline_suspension_row_to_array(array $row): array
{
    $start = new DateTime($row['start_date']);
    $end = new DateTime($row['end_date']);
    $daysSuspended = (int) $start->diff($end)->days + 1;

    $base = [
        'id' => (int) $row['id'],
        'suspension_number' => (string) $row['suspension_number'],
        'student_id' => (int) $row['student_id'],
        'student_full_name' => trim($row['first_name'] . ' ' . ($row['middle_name'] ?? '') . ' ' . $row['last_name']),
        'admission_number' => $row['admission_number'],
        'class_name' => $row['class_name'],
        'case_id' => isset($row['case_id']) ? (int) $row['case_id'] : null,
        'case_number' => $row['case_number'] ?? null,
        'term_id' => (int) $row['term_id'],
        'reason' => (string) $row['reason'],
        'description' => $row['description'],
        'start_date' => (string) $row['start_date'],
        'end_date' => (string) $row['end_date'],
        'return_date' => $row['return_date'],
        'days_suspended' => $daysSuspended,
        'approved_by_user_id' => isset($row['approved_by_user_id']) ? (int) $row['approved_by_user_id'] : null,
        'approved_by_name' => $row['approved_by_name'],
        'conditions_for_return' => $row['conditions_for_return'],
        'parent_meeting_required' => ((int) $row['parent_meeting_required']) === 1,
        'status' => (string) $row['status'],
        'created_at' => (string) $row['created_at'],
    ];
    $base['effective_status'] = suspension_effective_status($base);

    return $base;
}

function get_discipline_suspension(mysqli $conn, int $id): ?array
{
    $sql = DISCIPLINE_SUSPENSION_SELECT . ' WHERE ds.id = ? AND ds.is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? discipline_suspension_row_to_array($row) : null;
}

function get_discipline_suspensions(mysqli $conn, array $filters = [], int $page = 1, int $perPage = 20): array
{
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = ['ds.is_deleted = 0'];
    $params = [];
    $types = '';

    $search = trim((string) ($filters['search'] ?? ''));
    if ($search !== '') {
        $where[] = '(ds.suspension_number LIKE ? OR s.admission_number LIKE ? OR CONCAT(s.first_name, " ", s.last_name) LIKE ?)';
        $like = '%' . $search . '%';
        $params = array_merge($params, [$like, $like, $like]);
        $types .= 'sss';
    }

    $studentId = (int) ($filters['student_id'] ?? 0);
    if ($studentId > 0) {
        $where[] = 'ds.student_id = ?';
        $params[] = $studentId;
        $types .= 'i';
    }

    $status = (string) ($filters['status'] ?? '');
    if (in_array($status, DISCIPLINE_SUSPENSION_STATUSES, true)) {
        $where[] = 'ds.status = ?';
        $params[] = $status;
        $types .= 's';
    }

    $whereSql = implode(' AND ', $where);
    $joinBase = 'FROM discipline_suspensions ds
        JOIN students s ON s.id = ds.student_id
        LEFT JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
        LEFT JOIN classes c ON c.id = e.class_id
        LEFT JOIN users u ON u.id = ds.approved_by_user_id
        LEFT JOIN discipline_cases dc ON dc.id = ds.case_id';

    $countStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS cnt $joinBase WHERE $whereSql");
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $listSql = "SELECT ds.*, s.student_code, s.admission_number, s.first_name, s.middle_name, s.last_name,
                c.name AS class_name, u.full_name AS approved_by_name, dc.case_number
                $joinBase WHERE $whereSql ORDER BY ds.start_date DESC, ds.id DESC LIMIT $perPage OFFSET $offset";
    $listStmt = mysqli_prepare($conn, $listSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($listStmt, $types, ...$params);
    }
    mysqli_stmt_execute($listStmt);
    $result = mysqli_stmt_get_result($listStmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = discipline_suspension_row_to_array($row);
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

function get_suspensions_for_student(mysqli $conn, int $studentId, int $limit = 50): array
{
    return get_discipline_suspensions($conn, ['student_id' => $studentId], 1, $limit)['items'];
}

function validate_discipline_suspension_input(array $input): array
{
    $errors = [];

    $studentId = (int) ($input['student_id'] ?? 0);
    $reason = normalize_string($input['reason'] ?? '', 255);
    $startDate = (string) ($input['start_date'] ?? '');
    $endDate = (string) ($input['end_date'] ?? '');
    $termId = (int) ($input['term_id'] ?? 0);

    if ($studentId <= 0) {
        $errors['student_id'] = 'Select a valid student.';
    }
    if ($reason === '') {
        $errors['reason'] = 'Reason is required.';
    }
    if ($startDate === '' || !is_valid_date($startDate)) {
        $errors['start_date'] = 'Enter a valid start date.';
    }
    if ($endDate === '' || !is_valid_date($endDate)) {
        $errors['end_date'] = 'Enter a valid end date.';
    } elseif ($startDate !== '' && is_valid_date($startDate) && $endDate <= $startDate) {
        $errors['end_date'] = 'End date must be after start date.';
    }
    if ($termId <= 0) {
        $errors['term_id'] = 'Select a term.';
    }

    return $errors;
}

function create_discipline_suspension(mysqli $conn, int $actorUserId, array $input): array
{
    $errors = validate_discipline_suspension_input($input);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $studentId = (int) $input['student_id'];
    $caseId = (int) ($input['case_id'] ?? 0) ?: null;
    $termId = (int) $input['term_id'];
    $termRow = get_term($conn, $termId);
    $academicYearId = $termRow['academic_year_id'] ?? 0;
    $reason = normalize_string($input['reason'], 255);
    $description = normalize_string((string) ($input['description'] ?? ''), 2000) ?: null;
    $startDate = (string) $input['start_date'];
    $endDate = (string) $input['end_date'];
    $conditionsForReturn = normalize_string((string) ($input['conditions_for_return'] ?? ''), 500) ?: null;
    $parentMeetingRequired = !empty($input['parent_meeting_required']) ? 1 : 0;
    $suspensionNumber = generate_unique_suspension_number($conn);

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO discipline_suspensions
        (suspension_number, student_id, case_id, academic_year_id, term_id, reason, description, start_date, end_date, conditions_for_return, parent_meeting_required, created_by)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        mysqli_rollback($conn);
        log_app_error('Create suspension prepare failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create suspension.'];
    }

    mysqli_stmt_bind_param(
        $stmt,
        'siiiisssssii',
        $suspensionNumber, $studentId, $caseId, $academicYearId, $termId, $reason, $description,
        $startDate, $endDate, $conditionsForReturn, $parentMeetingRequired, $actorUserId
    );
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create suspension failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create suspension.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'DISCIPLINE_SUSPENSION_CREATE', 'discipline_suspensions', $newId, null, [
        'suspension_number' => $suspensionNumber, 'student_id' => $studentId, 'start_date' => $startDate, 'end_date' => $endDate,
    ]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create suspension.'];
    }

    mysqli_commit($conn);

    create_parent_notification(
        $conn,
        $studentId,
        'suspension',
        'Suspension request created: ' . $suspensionNumber,
        'A suspension (' . $startDate . ' to ' . $endDate . ') has been recorded for your child, pending approval. Reason: ' . $reason,
        'discipline_suspensions',
        $newId,
        $academicYearId,
        $termId
    );

    return ['success' => true, 'message' => 'Suspension ' . $suspensionNumber . ' created, pending approval.', 'data' => ['id' => $newId]];
}

function approve_discipline_suspension(mysqli $conn, int $actorUserId, int $id): array
{
    $before = get_discipline_suspension($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Suspension not found.'];
    }
    if ($before['status'] !== 'pending') {
        return ['success' => false, 'message' => 'Only a pending suspension can be approved.'];
    }

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE discipline_suspensions SET status = "approved", approved_by_user_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'ii', $actorUserId, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to approve suspension.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'DISCIPLINE_SUSPENSION_APPROVE', 'discipline_suspensions', $id, ['status' => 'pending'], ['status' => 'approved']);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to approve suspension.'];
    }

    mysqli_commit($conn);

    create_parent_notification(
        $conn,
        $before['student_id'],
        'suspension',
        'Suspension approved: ' . $before['suspension_number'],
        'Your child\'s suspension has been approved, effective ' . $before['start_date'] . ' to ' . $before['end_date'] . '.',
        'discipline_suspensions',
        $id
    );

    return ['success' => true, 'message' => 'Suspension approved.'];
}

function reject_discipline_suspension(mysqli $conn, int $actorUserId, int $id, string $reason): array
{
    $before = get_discipline_suspension($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Suspension not found.'];
    }
    if ($before['status'] !== 'pending') {
        return ['success' => false, 'message' => 'Only a pending suspension can be rejected.'];
    }

    $reason = normalize_string($reason, 255);

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE discipline_suspensions SET status = "cancelled", conditions_for_return = CONCAT(COALESCE(conditions_for_return, ""), ?), updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    $noteSuffix = ' [REJECTED: ' . $reason . ']';
    mysqli_stmt_bind_param($stmt, 'si', $noteSuffix, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to reject suspension.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'DISCIPLINE_SUSPENSION_REJECT', 'discipline_suspensions', $id, ['status' => 'pending'], ['status' => 'cancelled', 'reason' => $reason]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to reject suspension.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Suspension rejected.'];
}

function record_suspension_return(mysqli $conn, int $actorUserId, int $id, string $returnDate): array
{
    $before = get_discipline_suspension($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Suspension not found.'];
    }

    if (!is_valid_date($returnDate)) {
        return ['success' => false, 'message' => 'Enter a valid return date.'];
    }

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE discipline_suspensions SET return_date = ?, status = "completed", updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'si', $returnDate, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to record return.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'DISCIPLINE_SUSPENSION_RETURN', 'discipline_suspensions', $id, ['status' => $before['status']], ['status' => 'completed', 'return_date' => $returnDate]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to record return.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Return recorded, suspension completed.'];
}
