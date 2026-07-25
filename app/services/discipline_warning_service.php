<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/parent_notification_service.php';
require_once __DIR__ . '/academic_service.php';

const DISCIPLINE_WARNING_TYPES = ['verbal', 'written', 'final'];
const DISCIPLINE_WARNING_STATUSES = ['active', 'resolved', 'escalated'];

function generate_unique_warning_number(mysqli $conn): string
{
    do {
        $candidate = 'WN-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(4)));
        $stmt = mysqli_prepare($conn, 'SELECT id FROM discipline_warnings WHERE warning_number = ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 's', $candidate);
        mysqli_stmt_execute($stmt);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
    } while ($exists);

    return $candidate;
}

const DISCIPLINE_WARNING_SELECT = "SELECT dw.*, s.student_code, s.admission_number, s.first_name, s.middle_name, s.last_name,
        c.name AS class_name, u.full_name AS issued_by_name, dc.case_number
    FROM discipline_warnings dw
    JOIN students s ON s.id = dw.student_id
    LEFT JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
    LEFT JOIN classes c ON c.id = e.class_id
    LEFT JOIN users u ON u.id = dw.issued_by_user_id
    LEFT JOIN discipline_cases dc ON dc.id = dw.case_id";

function discipline_warning_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'warning_number' => (string) $row['warning_number'],
        'student_id' => (int) $row['student_id'],
        'student_full_name' => trim($row['first_name'] . ' ' . ($row['middle_name'] ?? '') . ' ' . $row['last_name']),
        'admission_number' => $row['admission_number'],
        'class_name' => $row['class_name'],
        'case_id' => isset($row['case_id']) ? (int) $row['case_id'] : null,
        'case_number' => $row['case_number'] ?? null,
        'term_id' => (int) $row['term_id'],
        'warning_type' => (string) $row['warning_type'],
        'reason' => (string) $row['reason'],
        'description' => $row['description'],
        'issued_by_user_id' => isset($row['issued_by_user_id']) ? (int) $row['issued_by_user_id'] : null,
        'issued_by_name' => $row['issued_by_name'],
        'warning_date' => (string) $row['warning_date'],
        'parent_notified' => ((int) $row['parent_notified']) === 1,
        'follow_up_date' => $row['follow_up_date'],
        'status' => (string) $row['status'],
        'created_at' => (string) $row['created_at'],
    ];
}

function get_discipline_warning(mysqli $conn, int $id): ?array
{
    $sql = DISCIPLINE_WARNING_SELECT . ' WHERE dw.id = ? AND dw.is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? discipline_warning_row_to_array($row) : null;
}

function get_discipline_warnings(mysqli $conn, array $filters = [], int $page = 1, int $perPage = 20): array
{
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = ['dw.is_deleted = 0'];
    $params = [];
    $types = '';

    $search = trim((string) ($filters['search'] ?? ''));
    if ($search !== '') {
        $where[] = '(dw.warning_number LIKE ? OR s.admission_number LIKE ? OR CONCAT(s.first_name, " ", s.last_name) LIKE ?)';
        $like = '%' . $search . '%';
        $params = array_merge($params, [$like, $like, $like]);
        $types .= 'sss';
    }

    $studentId = (int) ($filters['student_id'] ?? 0);
    if ($studentId > 0) {
        $where[] = 'dw.student_id = ?';
        $params[] = $studentId;
        $types .= 'i';
    }

    $caseId = (int) ($filters['case_id'] ?? 0);
    if ($caseId > 0) {
        $where[] = 'dw.case_id = ?';
        $params[] = $caseId;
        $types .= 'i';
    }

    $warningType = (string) ($filters['warning_type'] ?? '');
    if (in_array($warningType, DISCIPLINE_WARNING_TYPES, true)) {
        $where[] = 'dw.warning_type = ?';
        $params[] = $warningType;
        $types .= 's';
    }

    $status = (string) ($filters['status'] ?? '');
    if (in_array($status, DISCIPLINE_WARNING_STATUSES, true)) {
        $where[] = 'dw.status = ?';
        $params[] = $status;
        $types .= 's';
    }

    $whereSql = implode(' AND ', $where);
    $joinBase = 'FROM discipline_warnings dw
        JOIN students s ON s.id = dw.student_id
        LEFT JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
        LEFT JOIN classes c ON c.id = e.class_id
        LEFT JOIN users u ON u.id = dw.issued_by_user_id
        LEFT JOIN discipline_cases dc ON dc.id = dw.case_id';

    $countStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS cnt $joinBase WHERE $whereSql");
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $listSql = "SELECT dw.*, s.student_code, s.admission_number, s.first_name, s.middle_name, s.last_name,
                c.name AS class_name, u.full_name AS issued_by_name, dc.case_number
                $joinBase WHERE $whereSql ORDER BY dw.warning_date DESC, dw.id DESC LIMIT $perPage OFFSET $offset";
    $listStmt = mysqli_prepare($conn, $listSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($listStmt, $types, ...$params);
    }
    mysqli_stmt_execute($listStmt);
    $result = mysqli_stmt_get_result($listStmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = discipline_warning_row_to_array($row);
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

function get_warnings_for_student(mysqli $conn, int $studentId, int $limit = 50): array
{
    return get_discipline_warnings($conn, ['student_id' => $studentId], 1, $limit)['items'];
}

function validate_discipline_warning_input(array $input): array
{
    $errors = [];

    $studentId = (int) ($input['student_id'] ?? 0);
    $warningType = (string) ($input['warning_type'] ?? '');
    $reason = normalize_string($input['reason'] ?? '', 255);
    $warningDate = (string) ($input['warning_date'] ?? '');
    $termId = (int) ($input['term_id'] ?? 0);

    if ($studentId <= 0) {
        $errors['student_id'] = 'Select a valid student.';
    }
    if (!in_array($warningType, DISCIPLINE_WARNING_TYPES, true)) {
        $errors['warning_type'] = 'Select a valid warning type.';
    }
    if ($reason === '') {
        $errors['reason'] = 'Reason is required.';
    }
    if ($warningDate === '' || !is_valid_date($warningDate)) {
        $errors['warning_date'] = 'Enter a valid warning date.';
    }
    if ($termId <= 0) {
        $errors['term_id'] = 'Select a term.';
    }

    return $errors;
}

function create_discipline_warning(mysqli $conn, int $actorUserId, array $input): array
{
    $errors = validate_discipline_warning_input($input);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $studentId = (int) $input['student_id'];
    $caseId = (int) ($input['case_id'] ?? 0) ?: null;
    $termId = (int) $input['term_id'];
    $termRow = get_term($conn, $termId);
    $academicYearId = $termRow['academic_year_id'] ?? 0;
    $warningType = (string) $input['warning_type'];
    $reason = normalize_string($input['reason'], 255);
    $description = normalize_string((string) ($input['description'] ?? ''), 2000) ?: null;
    $warningDate = (string) $input['warning_date'];
    $parentNotified = !empty($input['notify_parent']) ? 1 : 0;
    $followUpDate = (string) ($input['follow_up_date'] ?? '') ?: null;
    $warningNumber = generate_unique_warning_number($conn);

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO discipline_warnings
        (warning_number, student_id, case_id, academic_year_id, term_id, warning_type, reason, description, issued_by_user_id, warning_date, parent_notified, follow_up_date, created_by)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        mysqli_rollback($conn);
        log_app_error('Create discipline warning prepare failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to issue warning.'];
    }

    mysqli_stmt_bind_param(
        $stmt,
        'siiiisssisisi',
        $warningNumber, $studentId, $caseId, $academicYearId, $termId, $warningType, $reason, $description,
        $actorUserId, $warningDate, $parentNotified, $followUpDate, $actorUserId
    );
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create discipline warning failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to issue warning.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'DISCIPLINE_WARNING_CREATE', 'discipline_warnings', $newId, null, [
        'warning_number' => $warningNumber, 'student_id' => $studentId, 'warning_type' => $warningType,
    ]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to issue warning.'];
    }

    mysqli_commit($conn);

    if ($parentNotified) {
        create_parent_notification(
            $conn,
            $studentId,
            'warning',
            ucfirst($warningType) . ' warning issued: ' . $warningNumber,
            'A ' . $warningType . ' warning has been issued to your child. Reason: ' . $reason,
            'discipline_warnings',
            $newId,
            $academicYearId,
            $termId
        );
    }

    return ['success' => true, 'message' => 'Warning ' . $warningNumber . ' issued.', 'data' => ['id' => $newId]];
}

function set_discipline_warning_status(mysqli $conn, int $actorUserId, int $id, string $status): array
{
    if (!in_array($status, DISCIPLINE_WARNING_STATUSES, true)) {
        return ['success' => false, 'message' => 'Invalid status.'];
    }

    $before = get_discipline_warning($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Warning not found.'];
    }

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE discipline_warnings SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'si', $status, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update status.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'DISCIPLINE_WARNING_STATUS_CHANGE', 'discipline_warnings', $id, ['status' => $before['status']], ['status' => $status]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update status.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Status updated to ' . $status . '.'];
}
