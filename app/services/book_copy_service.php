<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';

const BOOK_COPY_STATUSES = ['available', 'borrowed', 'lost', 'damaged', 'reserved', 'archived'];

function book_copy_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'book_id' => (int) $row['book_id'],
        'copy_number' => (string) $row['copy_number'],
        'barcode' => $row['barcode'],
        'qr_code' => $row['qr_code'],
        'status' => (string) $row['status'],
        'acquisition_date' => $row['acquisition_date'],
        'created_at' => (string) $row['created_at'],
    ];
}

function get_book_copies(mysqli $conn, int $bookId, ?string $status = null): array
{
    $sql = 'SELECT * FROM book_copies WHERE book_id = ? AND is_deleted = 0';
    $types = 'i';
    $params = [$bookId];

    if ($status !== null && in_array($status, BOOK_COPY_STATUSES, true)) {
        $sql .= ' AND status = ?';
        $types .= 's';
        $params[] = $status;
    }

    $sql .= ' ORDER BY copy_number ASC';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = book_copy_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $items;
}

function get_book_copy(mysqli $conn, int $id): ?array
{
    $sql = 'SELECT * FROM book_copies WHERE id = ? AND is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? book_copy_row_to_array($row) : null;
}

function get_available_copy_for_book(mysqli $conn, int $bookId): ?array
{
    $sql = 'SELECT * FROM book_copies WHERE book_id = ? AND status = "available" AND is_deleted = 0 ORDER BY copy_number ASC LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $bookId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? book_copy_row_to_array($row) : null;
}

function set_book_copy_status(mysqli $conn, int $actorUserId, int $copyId, string $status): array
{
    if (!in_array($status, BOOK_COPY_STATUSES, true)) {
        return ['success' => false, 'message' => 'Invalid copy status.'];
    }

    $before = get_book_copy($conn, $copyId);
    if ($before === null) {
        return ['success' => false, 'message' => 'Copy not found.'];
    }

    $stmt = mysqli_prepare($conn, 'UPDATE book_copies SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'si', $status, $copyId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        log_app_error('Set copy status failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update copy status.'];
    }

    insert_audit_log($conn, $actorUserId, 'BOOK_COPY_STATUS_CHANGE', 'book_copies', $copyId, ['status' => $before['status']], ['status' => $status]);

    return ['success' => true, 'message' => 'Copy status updated.'];
}
