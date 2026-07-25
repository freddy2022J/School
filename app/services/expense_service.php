<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/../helpers/upload_helper.php';

const EXPENSE_CATEGORY_STATUSES = ['active', 'inactive'];
const EXPENSE_STATUSES = ['active', 'cancelled'];

function expense_category_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'description' => $row['description'],
        'status' => (string) $row['status'],
        'created_at' => (string) $row['created_at'],
    ];
}

function get_expense_categories(mysqli $conn, bool $activeOnly = false): array
{
    $sql = 'SELECT * FROM expense_categories WHERE is_deleted = 0' . ($activeOnly ? " AND status = 'active'" : '') . ' ORDER BY name ASC';
    $result = mysqli_query($conn, $sql);
    $items = [];

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = expense_category_row_to_array($row);
        }
    }

    return $items;
}

function get_expense_category(mysqli $conn, int $id): ?array
{
    $sql = 'SELECT * FROM expense_categories WHERE id = ? AND is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? expense_category_row_to_array($row) : null;
}

function validate_expense_category_input(mysqli $conn, array $input, ?int $excludeId = null): array
{
    $errors = [];
    $name = normalize_string($input['name'] ?? '', 100);

    if ($name === '') {
        $errors['name'] = 'Category name is required.';
    } else {
        $sql = 'SELECT id FROM expense_categories WHERE name = ? AND is_deleted = 0' . ($excludeId !== null ? ' AND id != ?' : '') . ' LIMIT 1';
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
            $errors['name'] = 'An expense category with that name already exists.';
        }
    }

    return $errors;
}

function create_expense_category(mysqli $conn, int $actorUserId, array $input): array
{
    $errors = validate_expense_category_input($conn, $input);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $name = normalize_string($input['name'], 100);
    $description = normalize_string((string) ($input['description'] ?? ''), 255) ?: null;

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'INSERT INTO expense_categories (name, description, created_by) VALUES (?, ?, ?)');
    mysqli_stmt_bind_param($stmt, 'ssi', $name, $description, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create expense category failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create expense category.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'EXPENSE_CATEGORY_CREATE', 'expense_categories', $newId, null, ['name' => $name]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create expense category.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Expense category created.', 'data' => ['id' => $newId]];
}

function update_expense_category(mysqli $conn, int $actorUserId, int $id, array $input): array
{
    $before = get_expense_category($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Expense category not found.'];
    }

    $errors = validate_expense_category_input($conn, $input, $id);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $name = normalize_string($input['name'], 100);
    $description = normalize_string((string) ($input['description'] ?? ''), 255) ?: null;

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE expense_categories SET name = ?, description = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'ssi', $name, $description, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update expense category.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'EXPENSE_CATEGORY_UPDATE', 'expense_categories', $id, $before, ['name' => $name]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update expense category.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Expense category updated.'];
}

function set_expense_category_status(mysqli $conn, int $actorUserId, int $id, string $status): array
{
    if (!in_array($status, EXPENSE_CATEGORY_STATUSES, true)) {
        return ['success' => false, 'message' => 'Invalid status.'];
    }

    $before = get_expense_category($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Expense category not found.'];
    }

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE expense_categories SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'si', $status, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update status.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'EXPENSE_CATEGORY_STATUS_CHANGE', 'expense_categories', $id, ['status' => $before['status']], ['status' => $status]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update status.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Status updated to ' . $status . '.'];
}

function delete_expense_category(mysqli $conn, int $actorUserId, int $id): array
{
    $before = get_expense_category($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Expense category not found.'];
    }

    $checkStmt = mysqli_prepare($conn, 'SELECT COUNT(*) AS cnt FROM expenses WHERE category_id = ? AND is_deleted = 0');
    mysqli_stmt_bind_param($checkStmt, 'i', $id);
    mysqli_stmt_execute($checkStmt);
    $inUse = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt))['cnt'] ?? 0);
    mysqli_stmt_close($checkStmt);

    if ($inUse > 0) {
        return ['success' => false, 'message' => 'This category has expenses recorded against it. Deactivate it instead of deleting.'];
    }

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE expense_categories SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete expense category.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'EXPENSE_CATEGORY_DELETE', 'expense_categories', $id, $before, null);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete expense category.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Expense category deleted.'];
}

const EXPENSE_SELECT = "SELECT e.*, ec.name AS category_name, pm.name AS payment_method_name, u.full_name AS paid_by_name
    FROM expenses e
    JOIN expense_categories ec ON ec.id = e.category_id
    LEFT JOIN payment_methods pm ON pm.id = e.payment_method_id
    LEFT JOIN users u ON u.id = e.paid_by_user_id";

function expense_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'title' => (string) $row['title'],
        'category_id' => (int) $row['category_id'],
        'category_name' => (string) $row['category_name'],
        'amount' => (float) $row['amount'],
        'expense_date' => (string) $row['expense_date'],
        'payment_method_name' => $row['payment_method_name'],
        'description' => $row['description'],
        'paid_by_name' => $row['paid_by_name'],
        'status' => (string) $row['status'],
        'created_at' => (string) $row['created_at'],
    ];
}

function get_expense(mysqli $conn, int $id): ?array
{
    $sql = EXPENSE_SELECT . ' WHERE e.id = ? AND e.is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$row) {
        return null;
    }

    $expense = expense_row_to_array($row);
    $expense['attachments'] = get_expense_attachments($conn, $id);

    return $expense;
}

function get_expenses(mysqli $conn, array $filters = [], int $page = 1, int $perPage = 20): array
{
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = ['e.is_deleted = 0'];
    $params = [];
    $types = '';

    $search = trim((string) ($filters['search'] ?? ''));
    if ($search !== '') {
        $where[] = 'e.title LIKE ?';
        $params[] = '%' . $search . '%';
        $types .= 's';
    }

    $categoryId = (int) ($filters['category_id'] ?? 0);
    if ($categoryId > 0) {
        $where[] = 'e.category_id = ?';
        $params[] = $categoryId;
        $types .= 'i';
    }

    $status = (string) ($filters['status'] ?? '');
    if (in_array($status, EXPENSE_STATUSES, true)) {
        $where[] = 'e.status = ?';
        $params[] = $status;
        $types .= 's';
    }

    $dateFrom = (string) ($filters['date_from'] ?? '');
    if ($dateFrom !== '' && is_valid_date($dateFrom)) {
        $where[] = 'e.expense_date >= ?';
        $params[] = $dateFrom;
        $types .= 's';
    }

    $dateTo = (string) ($filters['date_to'] ?? '');
    if ($dateTo !== '' && is_valid_date($dateTo)) {
        $where[] = 'e.expense_date <= ?';
        $params[] = $dateTo;
        $types .= 's';
    }

    $whereSql = implode(' AND ', $where);

    $countSql = "SELECT COUNT(*) AS cnt FROM expenses e WHERE $whereSql";
    $countStmt = mysqli_prepare($conn, $countSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $listSql = EXPENSE_SELECT . " WHERE $whereSql ORDER BY e.expense_date DESC, e.id DESC LIMIT $perPage OFFSET $offset";
    $listStmt = mysqli_prepare($conn, $listSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($listStmt, $types, ...$params);
    }
    mysqli_stmt_execute($listStmt);
    $result = mysqli_stmt_get_result($listStmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = expense_row_to_array($row);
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

function validate_expense_input(array $input): array
{
    $errors = [];

    $title = normalize_string($input['title'] ?? '', 190);
    $categoryId = (int) ($input['category_id'] ?? 0);
    $amount = (string) ($input['amount'] ?? '');
    $expenseDate = (string) ($input['expense_date'] ?? '');

    if ($title === '') {
        $errors['title'] = 'Expense title is required.';
    }
    if ($categoryId <= 0) {
        $errors['category_id'] = 'Select a category.';
    }
    if (!is_numeric($amount) || (float) $amount <= 0) {
        $errors['amount'] = 'Enter a valid amount greater than zero.';
    }
    if ($expenseDate === '' || !is_valid_date($expenseDate)) {
        $errors['expense_date'] = 'Enter a valid date.';
    }

    return $errors;
}

function create_expense(mysqli $conn, int $actorUserId, array $input): array
{
    $errors = validate_expense_input($input);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $title = normalize_string($input['title'], 190);
    $categoryId = (int) $input['category_id'];
    $amount = round((float) $input['amount'], 2);
    $expenseDate = (string) $input['expense_date'];
    $paymentMethodId = (int) ($input['payment_method_id'] ?? 0) ?: null;
    $description = normalize_string((string) ($input['description'] ?? ''), 500) ?: null;
    $paidByUserId = (int) ($input['paid_by_user_id'] ?? 0) ?: $actorUserId;

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO expenses (title, category_id, amount, expense_date, payment_method_id, description, paid_by_user_id, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        mysqli_rollback($conn);
        log_app_error('Create expense prepare failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to record expense.'];
    }

    mysqli_stmt_bind_param($stmt, 'sidsisii', $title, $categoryId, $amount, $expenseDate, $paymentMethodId, $description, $paidByUserId, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create expense failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to record expense.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'EXPENSE_CREATE', 'expenses', $newId, null, ['title' => $title, 'amount' => $amount]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to record expense.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Expense recorded.', 'data' => ['id' => $newId]];
}

function update_expense(mysqli $conn, int $actorUserId, int $id, array $input): array
{
    $before = get_expense($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Expense not found.'];
    }

    $errors = validate_expense_input($input);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $title = normalize_string($input['title'], 190);
    $categoryId = (int) $input['category_id'];
    $amount = round((float) $input['amount'], 2);
    $expenseDate = (string) $input['expense_date'];
    $paymentMethodId = (int) ($input['payment_method_id'] ?? 0) ?: null;
    $description = normalize_string((string) ($input['description'] ?? ''), 500) ?: null;

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE expenses SET title = ?, category_id = ?, amount = ?, expense_date = ?, payment_method_id = ?, description = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'sidsisi', $title, $categoryId, $amount, $expenseDate, $paymentMethodId, $description, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Update expense failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update expense.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'EXPENSE_UPDATE', 'expenses', $id, $before, ['title' => $title, 'amount' => $amount]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update expense.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Expense updated.'];
}

function cancel_expense(mysqli $conn, int $actorUserId, int $id, string $reason): array
{
    $before = get_expense($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Expense not found.'];
    }

    $reason = normalize_string($reason, 255);

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE expenses SET status = "cancelled", description = CONCAT(COALESCE(description, ""), ?), updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    $noteSuffix = ' [CANCELLED: ' . $reason . ']';
    mysqli_stmt_bind_param($stmt, 'si', $noteSuffix, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to cancel expense.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'EXPENSE_CANCEL', 'expenses', $id, ['status' => $before['status']], ['status' => 'cancelled', 'reason' => $reason]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to cancel expense.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Expense cancelled.'];
}

function get_expense_attachments(mysqli $conn, int $expenseId): array
{
    $sql = 'SELECT * FROM expense_attachments WHERE expense_id = ? AND is_deleted = 0 ORDER BY created_at DESC';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $expenseId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = [
                'id' => (int) $row['id'],
                'file_path' => (string) $row['file_path'],
                'original_name' => $row['original_name'],
                'mime_type' => $row['mime_type'],
                'created_at' => (string) $row['created_at'],
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return $items;
}

function get_expense_attachment(mysqli $conn, int $id): ?array
{
    $sql = 'SELECT * FROM expense_attachments WHERE id = ? AND is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ?: null;
}

function upload_expense_attachment(mysqli $conn, int $actorUserId, int $expenseId, array $file): array
{
    $expense = get_expense($conn, $expenseId);
    if ($expense === null) {
        return ['success' => false, 'message' => 'Expense not found.'];
    }

    $result = secure_upload_file($file, ['image/jpeg', 'image/png', 'application/pdf'], EXPENSE_ATTACHMENT_STORAGE_PATH);
    if (empty($result['success'])) {
        return $result;
    }

    $sql = 'INSERT INTO expense_attachments (expense_id, file_path, original_name, mime_type, file_size, uploaded_by) VALUES (?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    $originalName = normalize_string((string) ($file['name'] ?? ''), 255) ?: null;
    mysqli_stmt_bind_param($stmt, 'issssi', $expenseId, $result['data']['stored_name'], $originalName, $result['data']['mime_type'], $result['data']['size'], $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        log_app_error('Save expense attachment failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to save attachment.'];
    }

    insert_audit_log($conn, $actorUserId, 'EXPENSE_ATTACHMENT_UPLOAD', 'expenses', $expenseId, null, ['file' => $originalName]);

    return ['success' => true, 'message' => 'Attachment uploaded.', 'data' => ['id' => $newId]];
}
