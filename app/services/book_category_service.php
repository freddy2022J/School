<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';

const BOOK_CATEGORY_STATUSES = ['active', 'inactive'];

function book_category_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'description' => $row['description'],
        'status' => (string) $row['status'],
        'book_count' => isset($row['book_count']) ? (int) $row['book_count'] : null,
        'created_at' => (string) $row['created_at'],
    ];
}

function get_book_categories(mysqli $conn, bool $activeOnly = false): array
{
    $sql = "SELECT bc.*, (SELECT COUNT(*) FROM books b WHERE b.category_id = bc.id AND b.is_deleted = 0) AS book_count
            FROM book_categories bc WHERE bc.is_deleted = 0"
        . ($activeOnly ? " AND bc.status = 'active'" : '')
        . ' ORDER BY bc.name ASC';
    $result = mysqli_query($conn, $sql);
    $items = [];

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = book_category_row_to_array($row);
        }
    }

    return $items;
}

function get_book_category(mysqli $conn, int $id): ?array
{
    $sql = 'SELECT * FROM book_categories WHERE id = ? AND is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? book_category_row_to_array($row) : null;
}

function validate_book_category_input(mysqli $conn, array $input, ?int $excludeId = null): array
{
    $errors = [];
    $name = normalize_string($input['name'] ?? '', 100);

    if ($name === '') {
        $errors['name'] = 'Category name is required.';
    } else {
        $sql = 'SELECT id FROM book_categories WHERE name = ? AND is_deleted = 0' . ($excludeId !== null ? ' AND id != ?' : '') . ' LIMIT 1';
        $stmt = mysqli_prepare($conn, $sql);
        if ($excludeId !== null) {
            mysqli_stmt_bind_param($stmt, 'si', $name, $excludeId);
        } else {
            mysqli_stmt_bind_param($stmt, 's', $name);
        }
        mysqli_stmt_execute($stmt);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if ($exists) {
            $errors['name'] = 'A book category with that name already exists.';
        }
    }

    return $errors;
}

function create_book_category(mysqli $conn, int $actorUserId, array $input): array
{
    $errors = validate_book_category_input($conn, $input);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $name = normalize_string($input['name'], 100);
    $description = normalize_string((string) ($input['description'] ?? ''), 255) ?: null;

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'INSERT INTO book_categories (name, description, created_by) VALUES (?, ?, ?)');
    mysqli_stmt_bind_param($stmt, 'ssi', $name, $description, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok || !insert_audit_log($conn, $actorUserId, 'BOOK_CATEGORY_CREATE', 'book_categories', $newId, null, ['name' => $name])) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create category.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Book category created.', 'data' => ['id' => $newId]];
}

function update_book_category(mysqli $conn, int $actorUserId, int $id, array $input): array
{
    $before = get_book_category($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Category not found.'];
    }

    $errors = validate_book_category_input($conn, $input, $id);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $name = normalize_string($input['name'], 100);
    $description = normalize_string((string) ($input['description'] ?? ''), 255) ?: null;

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE book_categories SET name = ?, description = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'ssi', $name, $description, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok || !insert_audit_log($conn, $actorUserId, 'BOOK_CATEGORY_UPDATE', 'book_categories', $id, $before, ['name' => $name])) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update category.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Book category updated.'];
}

function set_book_category_status(mysqli $conn, int $actorUserId, int $id, string $status): array
{
    if (!in_array($status, BOOK_CATEGORY_STATUSES, true)) {
        return ['success' => false, 'message' => 'Invalid status.'];
    }

    $before = get_book_category($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Category not found.'];
    }

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE book_categories SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'si', $status, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok || !insert_audit_log($conn, $actorUserId, 'BOOK_CATEGORY_STATUS_CHANGE', 'book_categories', $id, ['status' => $before['status']], ['status' => $status])) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update status.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Status updated to ' . $status . '.'];
}

function delete_book_category(mysqli $conn, int $actorUserId, int $id): array
{
    $before = get_book_category($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Category not found.'];
    }

    $checkStmt = mysqli_prepare($conn, 'SELECT COUNT(*) AS cnt FROM books WHERE category_id = ? AND is_deleted = 0');
    mysqli_stmt_bind_param($checkStmt, 'i', $id);
    mysqli_stmt_execute($checkStmt);
    $inUse = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt))['cnt'] ?? 0);
    mysqli_stmt_close($checkStmt);

    if ($inUse > 0) {
        return ['success' => false, 'message' => 'This category has books assigned to it. Deactivate it instead of deleting.'];
    }

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE book_categories SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok || !insert_audit_log($conn, $actorUserId, 'BOOK_CATEGORY_DELETE', 'book_categories', $id, $before, null)) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete category.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Book category deleted.'];
}
