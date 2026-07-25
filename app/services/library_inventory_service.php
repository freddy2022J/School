<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/book_service.php';
require_once __DIR__ . '/book_copy_service.php';

const LIBRARY_ADJUSTMENT_TYPES = ['initial', 'add', 'remove', 'lost_replacement', 'damaged', 'donated'];
const LIBRARY_INVENTORY_STATUSES = ['available', 'low_stock', 'out_of_stock', 'damaged', 'lost', 'archived'];
const LOW_STOCK_THRESHOLD = 2;

// One overall status per book for the Inventory page -- priority order:
// archived > lost/damaged (when nothing is available) > out_of_stock > low_stock > available.
function compute_inventory_status(array $counts, string $bookStatus): string
{
    if ($bookStatus === 'archived') {
        return 'archived';
    }
    if ($counts['available'] === 0) {
        if ($counts['lost'] > 0 && $counts['lost'] >= $counts['damaged']) {
            return 'lost';
        }
        if ($counts['damaged'] > 0) {
            return 'damaged';
        }
        return 'out_of_stock';
    }
    if ($counts['available'] <= LOW_STOCK_THRESHOLD) {
        return 'low_stock';
    }

    return 'available';
}

function library_inventory_entry_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'book_id' => (int) $row['book_id'],
        'adjustment_type' => (string) $row['adjustment_type'],
        'quantity' => (int) $row['quantity'],
        'notes' => $row['notes'],
        'performed_by_name' => $row['performed_by_name'] ?? null,
        'created_at' => (string) $row['created_at'],
    ];
}

function get_inventory_ledger(mysqli $conn, int $bookId, int $limit = 50): array
{
    $sql = 'SELECT li.*, u.full_name AS performed_by_name FROM library_inventory li
            LEFT JOIN users u ON u.id = li.performed_by
            WHERE li.book_id = ? ORDER BY li.created_at DESC LIMIT ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $bookId, $limit);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = library_inventory_entry_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $items;
}

function get_library_inventory_overview(mysqli $conn, array $filters = [], int $page = 1, int $perPage = 20): array
{
    $result = get_books($conn, $filters, $page, $perPage);

    $items = [];
    foreach ($result['items'] as $book) {
        $book['inventory_status'] = compute_inventory_status($book['copies'], $book['status']);
        $statusFilter = (string) ($filters['inventory_status'] ?? '');
        if ($statusFilter !== '' && $book['inventory_status'] !== $statusFilter) {
            continue;
        }
        $items[] = $book;
    }

    $result['items'] = $items;
    return $result;
}

function validate_stock_adjustment(array $input): array
{
    $errors = [];
    $adjustmentType = (string) ($input['adjustment_type'] ?? '');
    $quantity = (int) ($input['quantity'] ?? 0);

    if (!in_array($adjustmentType, ['add', 'remove', 'lost_replacement', 'damaged', 'donated'], true)) {
        $errors['adjustment_type'] = 'Select a valid adjustment type.';
    }
    if ($quantity <= 0) {
        $errors['quantity'] = 'Quantity must be greater than zero.';
    }

    return $errors;
}

// Add/donated/lost_replacement create new available copies; remove archives
// N available copies; damaged flips N available copies to damaged status.
// Every adjustment is written to the library_inventory ledger.
function adjust_book_stock(mysqli $conn, int $actorUserId, int $bookId, array $input): array
{
    $book = get_book($conn, $bookId);
    if ($book === null) {
        return ['success' => false, 'message' => 'Book not found.'];
    }

    $errors = validate_stock_adjustment($input);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $adjustmentType = (string) $input['adjustment_type'];
    $quantity = (int) $input['quantity'];
    $notes = normalize_string((string) ($input['notes'] ?? ''), 500) ?: null;

    if (in_array($adjustmentType, ['remove', 'damaged'], true) && $book['copies']['available'] < $quantity) {
        return ['success' => false, 'message' => 'Only ' . $book['copies']['available'] . ' available cop(y/ies) -- cannot adjust ' . $quantity . '.'];
    }

    mysqli_begin_transaction($conn);

    if (in_array($adjustmentType, ['add', 'donated', 'lost_replacement'], true)) {
        $existingCopies = get_book_copies($conn, $bookId);
        $nextNumber = count($existingCopies) + 1;
        for ($i = 0; $i < $quantity; $i++) {
            $copyNumber = (string) ($nextNumber + $i);
            $copyStmt = mysqli_prepare($conn, 'INSERT INTO book_copies (book_id, copy_number, acquisition_date, created_by) VALUES (?, ?, CURDATE(), ?)');
            mysqli_stmt_bind_param($copyStmt, 'isi', $bookId, $copyNumber, $actorUserId);
            mysqli_stmt_execute($copyStmt);
            mysqli_stmt_close($copyStmt);
        }
    } elseif ($adjustmentType === 'remove') {
        $available = get_book_copies($conn, $bookId, 'available');
        for ($i = 0; $i < $quantity && $i < count($available); $i++) {
            $removeStmt = mysqli_prepare($conn, 'UPDATE book_copies SET status = "archived", is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
            mysqli_stmt_bind_param($removeStmt, 'i', $available[$i]['id']);
            mysqli_stmt_execute($removeStmt);
            mysqli_stmt_close($removeStmt);
        }
    } elseif ($adjustmentType === 'damaged') {
        $available = get_book_copies($conn, $bookId, 'available');
        for ($i = 0; $i < $quantity && $i < count($available); $i++) {
            $damageStmt = mysqli_prepare($conn, 'UPDATE book_copies SET status = "damaged", updated_at = CURRENT_TIMESTAMP WHERE id = ?');
            mysqli_stmt_bind_param($damageStmt, 'i', $available[$i]['id']);
            mysqli_stmt_execute($damageStmt);
            mysqli_stmt_close($damageStmt);
        }
    }

    $ledgerQuantity = $adjustmentType === 'remove' ? -$quantity : $quantity;
    $ledgerStmt = mysqli_prepare($conn, 'INSERT INTO library_inventory (book_id, adjustment_type, quantity, notes, performed_by) VALUES (?, ?, ?, ?, ?)');
    mysqli_stmt_bind_param($ledgerStmt, 'isisi', $bookId, $adjustmentType, $ledgerQuantity, $notes, $actorUserId);
    $ok = mysqli_stmt_execute($ledgerStmt);
    $ledgerId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($ledgerStmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Stock adjustment ledger failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to record stock adjustment.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'LIBRARY_STOCK_ADJUSTMENT', 'library_inventory', $ledgerId, null, [
        'book_id' => $bookId, 'adjustment_type' => $adjustmentType, 'quantity' => $quantity,
    ]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to record stock adjustment.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Stock adjustment recorded.', 'data' => ['id' => $ledgerId]];
}
