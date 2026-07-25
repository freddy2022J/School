<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/library_notification_service.php';

const LIBRARY_FINE_REASONS = ['late_return', 'lost_book', 'damaged_book', 'other'];
const LIBRARY_FINE_STATUSES = ['pending', 'paid', 'waived', 'cancelled'];

function generate_unique_fine_number(mysqli $conn): string
{
    do {
        $candidate = 'FN-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(4)));
        $stmt = mysqli_prepare($conn, 'SELECT id FROM library_fines WHERE fine_number = ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 's', $candidate);
        mysqli_stmt_execute($stmt);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
    } while ($exists);

    return $candidate;
}

const LIBRARY_FINE_SELECT = "SELECT lf.*, bb.borrow_number, bk.title AS book_title, bk.book_code,
        s.admission_number, s.first_name, s.middle_name, s.last_name, u.full_name AS staff_name,
        w.full_name AS waived_by_name
    FROM library_fines lf
    JOIN book_borrowings bb ON bb.id = lf.borrowing_id
    JOIN books bk ON bk.id = bb.book_id
    LEFT JOIN students s ON s.id = lf.student_id
    LEFT JOIN users u ON u.id = lf.staff_user_id
    LEFT JOIN users w ON w.id = lf.waived_by_user_id";

function library_fine_row_to_array(array $row): array
{
    $borrowerName = $row['student_id'] !== null
        ? trim(($row['first_name'] ?? '') . ' ' . ($row['middle_name'] ?? '') . ' ' . ($row['last_name'] ?? ''))
        : (string) ($row['staff_name'] ?? '');

    return [
        'id' => (int) $row['id'],
        'fine_number' => (string) $row['fine_number'],
        'borrowing_id' => (int) $row['borrowing_id'],
        'borrow_number' => (string) $row['borrow_number'],
        'book_title' => (string) $row['book_title'],
        'book_code' => (string) $row['book_code'],
        'student_id' => isset($row['student_id']) ? (int) $row['student_id'] : null,
        'staff_user_id' => isset($row['staff_user_id']) ? (int) $row['staff_user_id'] : null,
        'borrower_name' => $borrowerName,
        'admission_number' => $row['admission_number'] ?? null,
        'reason' => (string) $row['reason'],
        'amount' => (float) $row['amount'],
        'status' => (string) $row['status'],
        'paid_at' => $row['paid_at'],
        'waived_by_name' => $row['waived_by_name'] ?? null,
        'waived_reason' => $row['waived_reason'] ?? null,
        'created_at' => (string) $row['created_at'],
    ];
}

function get_library_fine(mysqli $conn, int $id): ?array
{
    $sql = LIBRARY_FINE_SELECT . ' WHERE lf.id = ? AND lf.is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? library_fine_row_to_array($row) : null;
}

function get_library_fines(mysqli $conn, array $filters = [], int $page = 1, int $perPage = 20): array
{
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = ['lf.is_deleted = 0'];
    $params = [];
    $types = '';

    $search = trim((string) ($filters['search'] ?? ''));
    if ($search !== '') {
        $where[] = '(lf.fine_number LIKE ? OR bb.borrow_number LIKE ? OR s.admission_number LIKE ? OR CONCAT(s.first_name, " ", s.last_name) LIKE ? OR u.full_name LIKE ?)';
        $like = '%' . $search . '%';
        $params = array_merge($params, [$like, $like, $like, $like, $like]);
        $types .= 'sssss';
    }

    $status = (string) ($filters['status'] ?? '');
    if (in_array($status, LIBRARY_FINE_STATUSES, true)) {
        $where[] = 'lf.status = ?';
        $params[] = $status;
        $types .= 's';
    }

    $studentId = (int) ($filters['student_id'] ?? 0);
    if ($studentId > 0) {
        $where[] = 'lf.student_id = ?';
        $params[] = $studentId;
        $types .= 'i';
    }

    $staffUserId = (int) ($filters['staff_user_id'] ?? 0);
    if ($staffUserId > 0) {
        $where[] = 'lf.staff_user_id = ?';
        $params[] = $staffUserId;
        $types .= 'i';
    }

    $borrowingId = (int) ($filters['borrowing_id'] ?? 0);
    if ($borrowingId > 0) {
        $where[] = 'lf.borrowing_id = ?';
        $params[] = $borrowingId;
        $types .= 'i';
    }

    $bookId = (int) ($filters['book_id'] ?? 0);
    if ($bookId > 0) {
        $where[] = 'bb.book_id = ?';
        $params[] = $bookId;
        $types .= 'i';
    }

    $whereSql = implode(' AND ', $where);
    $joinBase = 'FROM library_fines lf
        JOIN book_borrowings bb ON bb.id = lf.borrowing_id
        JOIN books bk ON bk.id = bb.book_id
        LEFT JOIN students s ON s.id = lf.student_id
        LEFT JOIN users u ON u.id = lf.staff_user_id
        LEFT JOIN users w ON w.id = lf.waived_by_user_id';

    $countStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS cnt $joinBase WHERE $whereSql");
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $listSql = "SELECT lf.*, bb.borrow_number, bk.title AS book_title, bk.book_code,
                s.admission_number, s.first_name, s.middle_name, s.last_name, u.full_name AS staff_name, w.full_name AS waived_by_name
                $joinBase WHERE $whereSql ORDER BY lf.created_at DESC LIMIT $perPage OFFSET $offset";
    $listStmt = mysqli_prepare($conn, $listSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($listStmt, $types, ...$params);
    }
    mysqli_stmt_execute($listStmt);
    $result = mysqli_stmt_get_result($listStmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = library_fine_row_to_array($row);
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

function get_fines_for_student(mysqli $conn, int $studentId, int $limit = 50): array
{
    return get_library_fines($conn, ['student_id' => $studentId], 1, $limit)['items'];
}

function get_fines_for_staff(mysqli $conn, int $staffUserId, int $limit = 50): array
{
    return get_library_fines($conn, ['staff_user_id' => $staffUserId], 1, $limit)['items'];
}

function get_outstanding_fine_total(mysqli $conn, ?int $studentId, ?int $staffUserId): float
{
    if ($studentId !== null) {
        $stmt = mysqli_prepare($conn, 'SELECT COALESCE(SUM(amount), 0) AS total FROM library_fines WHERE student_id = ? AND status = "pending" AND is_deleted = 0');
        mysqli_stmt_bind_param($stmt, 'i', $studentId);
    } elseif ($staffUserId !== null) {
        $stmt = mysqli_prepare($conn, 'SELECT COALESCE(SUM(amount), 0) AS total FROM library_fines WHERE staff_user_id = ? AND status = "pending" AND is_deleted = 0');
        mysqli_stmt_bind_param($stmt, 'i', $staffUserId);
    } else {
        return 0.0;
    }

    mysqli_stmt_execute($stmt);
    $total = (float) (mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['total'] ?? 0);
    mysqli_stmt_close($stmt);

    return $total;
}

// Called internally by library_return_service.php when a return is late or
// the book comes back damaged/lost -- fines are system-generated, never
// hand-typed by the librarian into an empty form.
function create_library_fine(
    mysqli $conn,
    int $actorUserId,
    int $borrowingId,
    ?int $returnId,
    ?int $studentId,
    ?int $staffUserId,
    string $reason,
    float $amount
): array {
    if (!in_array($reason, LIBRARY_FINE_REASONS, true) || $amount <= 0) {
        return ['success' => false, 'message' => 'Invalid fine parameters.'];
    }

    $fineNumber = generate_unique_fine_number($conn);
    $amount = round($amount, 2);

    $sql = 'INSERT INTO library_fines (fine_number, borrowing_id, return_id, student_id, staff_user_id, reason, amount, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Create library fine prepare failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create fine.'];
    }

    mysqli_stmt_bind_param($stmt, 'siiiisdi', $fineNumber, $borrowingId, $returnId, $studentId, $staffUserId, $reason, $amount, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        log_app_error('Create library fine failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create fine.'];
    }

    insert_audit_log($conn, $actorUserId, 'LIBRARY_FINE_CREATE', 'library_fines', $newId, null, ['fine_number' => $fineNumber, 'reason' => $reason, 'amount' => $amount]);

    create_library_notification(
        $conn,
        $studentId !== null ? 'student' : 'staff',
        $studentId,
        $staffUserId,
        $borrowingId,
        'fine_issued',
        'Library fine issued: ' . $fineNumber,
        'A fine of ' . number_format($amount, 2) . ' RWF has been issued (' . str_replace('_', ' ', $reason) . ').'
    );

    return ['success' => true, 'message' => 'Fine ' . $fineNumber . ' created.', 'data' => ['id' => $newId]];
}

function mark_fine_paid(mysqli $conn, int $actorUserId, int $id): array
{
    $before = get_library_fine($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Fine not found.'];
    }
    if ($before['status'] !== 'pending') {
        return ['success' => false, 'message' => 'Only a pending fine can be marked as paid.'];
    }

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE library_fines SET status = "paid", paid_at = NOW(), updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok || !insert_audit_log($conn, $actorUserId, 'LIBRARY_FINE_PAID', 'library_fines', $id, ['status' => 'pending'], ['status' => 'paid'])) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to mark fine as paid.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Fine marked as paid.'];
}

// Waiving is restricted to Director/Super Admin per the spec's explicit
// split -- librarians can create and collect fines but not waive them.
function waive_library_fine(mysqli $conn, int $actorUserId, int $id, string $reason): array
{
    $roleCode = get_user_role_code($conn, $actorUserId);
    if (!in_array($roleCode, ['director', 'super_admin'], true)) {
        return ['success' => false, 'message' => 'Only the Director or Super Admin may waive a fine.'];
    }

    $before = get_library_fine($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Fine not found.'];
    }
    if ($before['status'] !== 'pending') {
        return ['success' => false, 'message' => 'Only a pending fine can be waived.'];
    }

    $reason = normalize_string($reason, 255);
    if ($reason === '') {
        return ['success' => false, 'message' => 'A reason is required to waive a fine.'];
    }

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE library_fines SET status = "waived", waived_by_user_id = ?, waived_reason = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'isi', $actorUserId, $reason, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok || !insert_audit_log($conn, $actorUserId, 'LIBRARY_FINE_WAIVE', 'library_fines', $id, ['status' => 'pending'], ['status' => 'waived', 'reason' => $reason])) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to waive fine.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Fine waived.'];
}

function cancel_library_fine(mysqli $conn, int $actorUserId, int $id, string $reason): array
{
    $before = get_library_fine($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Fine not found.'];
    }
    if ($before['status'] !== 'pending') {
        return ['success' => false, 'message' => 'Only a pending fine can be cancelled.'];
    }

    $reason = normalize_string($reason, 255);

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE library_fines SET status = "cancelled", waived_reason = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'si', $reason, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok || !insert_audit_log($conn, $actorUserId, 'LIBRARY_FINE_CANCEL', 'library_fines', $id, ['status' => 'pending'], ['status' => 'cancelled', 'reason' => $reason])) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to cancel fine.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Fine cancelled.'];
}
