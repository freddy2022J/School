<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/library_borrowing_service.php';

const BOOK_CONDITIONS = ['excellent', 'good', 'fair', 'damaged', 'lost'];

function book_return_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'borrowing_id' => (int) $row['borrowing_id'],
        'return_date' => (string) $row['return_date'],
        'days_borrowed' => (int) $row['days_borrowed'],
        'late_days' => (int) $row['late_days'],
        'condition_status' => (string) $row['condition_status'],
        'notes' => $row['notes'],
        'received_by_name' => $row['received_by_name'] ?? null,
        'created_at' => (string) $row['created_at'],
    ];
}

function get_book_return_for_borrowing(mysqli $conn, int $borrowingId): ?array
{
    $sql = 'SELECT br.*, u.full_name AS received_by_name FROM book_returns br
            LEFT JOIN users u ON u.id = br.received_by_user_id
            WHERE br.borrowing_id = ? LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $borrowingId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? book_return_row_to_array($row) : null;
}

// Search among currently-outstanding loans only -- borrow number, book code,
// or borrower name -- for the Return Book desk flow.
function search_active_borrowings(mysqli $conn, string $query, int $limit = 15): array
{
    refresh_overdue_borrowings($conn);
    $query = trim($query);
    if ($query === '') {
        return [];
    }

    return get_book_borrowings($conn, ['search' => $query], 1, $limit)['items'];
}

function process_book_return(mysqli $conn, int $actorUserId, int $borrowingId, array $input): array
{
    $borrowing = get_book_borrowing($conn, $borrowingId);
    if ($borrowing === null) {
        return ['success' => false, 'message' => 'Borrowing record not found.'];
    }
    if (!in_array($borrowing['status'], ['borrowed', 'overdue'], true)) {
        return ['success' => false, 'message' => 'This book has already been returned.'];
    }

    $condition = (string) ($input['condition_status'] ?? 'good');
    if (!in_array($condition, BOOK_CONDITIONS, true)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => ['condition_status' => 'Select a valid book condition.']];
    }

    $settings = get_library_settings($conn);
    $returnDate = date('Y-m-d');
    $daysBorrowed = max(0, (int) ((strtotime($returnDate) - strtotime($borrowing['borrow_date'])) / 86400));
    $lateDays = max(0, (int) ((strtotime($returnDate) - strtotime($borrowing['due_date'])) / 86400));
    $notes = normalize_string((string) ($input['notes'] ?? ''), 500) ?: null;

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO book_returns (borrowing_id, return_date, days_borrowed, late_days, condition_status, notes, received_by_user_id, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        mysqli_rollback($conn);
        log_app_error('Process return prepare failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to process return.'];
    }

    mysqli_stmt_bind_param($stmt, 'isiissii', $borrowingId, $returnDate, $daysBorrowed, $lateDays, $condition, $notes, $actorUserId, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $returnId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Process return failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to process return.'];
    }

    $borrowingStatus = $condition === 'lost' ? 'lost' : 'returned';
    $statusStmt = mysqli_prepare($conn, 'UPDATE book_borrowings SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($statusStmt, 'si', $borrowingStatus, $borrowingId);
    mysqli_stmt_execute($statusStmt);
    mysqli_stmt_close($statusStmt);

    $copyStatus = match ($condition) {
        'damaged' => 'damaged',
        'lost' => 'lost',
        default => 'available',
    };
    $copyStmt = mysqli_prepare($conn, 'UPDATE book_copies SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($copyStmt, 'si', $copyStatus, $borrowing['copy_id']);
    mysqli_stmt_execute($copyStmt);
    mysqli_stmt_close($copyStmt);

    $auditOk = insert_audit_log($conn, $actorUserId, 'LIBRARY_RETURN_CREATE', 'book_returns', $returnId, null, [
        'borrowing_id' => $borrowingId, 'condition_status' => $condition, 'late_days' => $lateDays,
    ]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to process return.'];
    }

    mysqli_commit($conn);

    // Fines are system-generated from settings, not hand-typed -- late fee
    // and/or condition fee can both apply to the same return.
    $fineMessages = [];
    if ($lateDays > 0) {
        $amount = $lateDays * $settings['fine_per_late_day'];
        if ($amount > 0) {
            $result = create_library_fine($conn, $actorUserId, $borrowingId, $returnId, $borrowing['student_id'], $borrowing['staff_user_id'], 'late_return', $amount);
            if (!empty($result['success'])) {
                $fineMessages[] = 'late fee ' . number_format($amount, 2) . ' RWF';
            }
        }
    }
    if ($condition === 'damaged') {
        $amount = (float) ($input['fine_amount'] ?? $settings['damaged_book_default_cost']);
        $result = create_library_fine($conn, $actorUserId, $borrowingId, $returnId, $borrowing['student_id'], $borrowing['staff_user_id'], 'damaged_book', $amount);
        if (!empty($result['success'])) {
            $fineMessages[] = 'damage fee ' . number_format($amount, 2) . ' RWF';
        }
    } elseif ($condition === 'lost') {
        $amount = (float) ($input['fine_amount'] ?? $settings['lost_book_default_cost']);
        $result = create_library_fine($conn, $actorUserId, $borrowingId, $returnId, $borrowing['student_id'], $borrowing['staff_user_id'], 'lost_book', $amount);
        if (!empty($result['success'])) {
            $fineMessages[] = 'lost book fee ' . number_format($amount, 2) . ' RWF';
        }
    }

    $message = 'Book returned.' . (!empty($fineMessages) ? ' Fine(s) issued: ' . implode(', ', $fineMessages) . '.' : '');

    return ['success' => true, 'message' => $message, 'data' => ['id' => $returnId]];
}
