<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/../helpers/upload_helper.php';

const REQUISITION_STATUSES = ['pending', 'approved', 'rejected', 'purchased', 'completed', 'cancelled'];
const REQUISITION_STAGES = ['hod', 'accountant', 'director', 'purchase', 'completed'];

function generate_unique_requisition_number(mysqli $conn): string
{
    do {
        $candidate = 'REQ-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(4)));
        $stmt = mysqli_prepare($conn, 'SELECT id FROM requisitions WHERE requisition_number = ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 's', $candidate);
        mysqli_stmt_execute($stmt);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
    } while ($exists);

    return $candidate;
}

const REQUISITION_SELECT = "SELECT r.*, u.full_name AS requester_name, d.name AS department_name, d.head_user_id
    FROM requisitions r
    JOIN users u ON u.id = r.requester_user_id
    LEFT JOIN departments d ON d.id = r.department_id";

function requisition_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'requisition_number' => (string) $row['requisition_number'],
        'requester_user_id' => (int) $row['requester_user_id'],
        'requester_name' => (string) $row['requester_name'],
        'department_id' => isset($row['department_id']) ? (int) $row['department_id'] : null,
        'department_name' => $row['department_name'],
        'department_head_user_id' => isset($row['head_user_id']) ? (int) $row['head_user_id'] : null,
        'reason' => $row['reason'],
        'status' => (string) $row['status'],
        'current_stage' => (string) $row['current_stage'],
        'created_at' => (string) $row['created_at'],
        'updated_at' => (string) $row['updated_at'],
    ];
}

function get_requisition_items(mysqli $conn, int $requisitionId): array
{
    $sql = 'SELECT * FROM requisition_items WHERE requisition_id = ? ORDER BY id ASC';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $requisitionId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $items = [];
    $total = 0.0;
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $cost = $row['estimated_cost'] !== null ? (float) $row['estimated_cost'] : null;
            $total += $cost ?? 0;
            $items[] = [
                'id' => (int) $row['id'],
                'item_name' => (string) $row['item_name'],
                'quantity' => (int) $row['quantity'],
                'estimated_cost' => $cost,
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return ['items' => $items, 'total_estimated_cost' => round($total, 2)];
}

function get_requisition_approvals(mysqli $conn, int $requisitionId): array
{
    $sql = 'SELECT ra.*, u.full_name AS approver_name FROM requisition_approvals ra
            JOIN users u ON u.id = ra.approver_user_id
            WHERE ra.requisition_id = ? ORDER BY ra.id ASC';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $requisitionId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = [
                'id' => (int) $row['id'],
                'stage' => (string) $row['stage'],
                'approver_name' => (string) $row['approver_name'],
                'decision' => (string) $row['decision'],
                'comment' => $row['comment'],
                'created_at' => (string) $row['created_at'],
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return $items;
}

function get_requisition_attachments(mysqli $conn, int $requisitionId): array
{
    $sql = 'SELECT * FROM requisition_attachments WHERE requisition_id = ? AND is_deleted = 0 ORDER BY created_at DESC';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $requisitionId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = [
                'id' => (int) $row['id'],
                'file_path' => (string) $row['file_path'],
                'original_name' => $row['original_name'],
                'created_at' => (string) $row['created_at'],
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return $items;
}

function get_purchase_record(mysqli $conn, int $requisitionId): ?array
{
    $sql = "SELECT pr.*, pm.name AS payment_method_name, u.full_name AS completed_by_name
            FROM purchase_records pr
            LEFT JOIN payment_methods pm ON pm.id = pr.payment_method_id
            LEFT JOIN users u ON u.id = pr.completed_by_user_id
            WHERE pr.requisition_id = ? AND pr.is_deleted = 0 LIMIT 1";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $requisitionId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$row) {
        return null;
    }

    return [
        'id' => (int) $row['id'],
        'supplier_name' => $row['supplier_name'],
        'purchase_date' => $row['purchase_date'],
        'amount_paid' => (float) $row['amount_paid'],
        'payment_method_name' => $row['payment_method_name'],
        'receipt_number' => $row['receipt_number'],
        'items_received' => $row['items_received'],
        'completed_by_name' => $row['completed_by_name'],
        'notes' => $row['notes'],
        'created_at' => (string) $row['created_at'],
    ];
}

function get_requisition(mysqli $conn, int $id): ?array
{
    $sql = REQUISITION_SELECT . ' WHERE r.id = ? AND r.is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Get requisition prepare failed: ' . mysqli_error($conn));
        return null;
    }

    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$row) {
        return null;
    }

    $requisition = requisition_row_to_array($row);
    $itemsResult = get_requisition_items($conn, $id);
    $requisition['items'] = $itemsResult['items'];
    $requisition['total_estimated_cost'] = $itemsResult['total_estimated_cost'];
    $requisition['approvals'] = get_requisition_approvals($conn, $id);
    $requisition['attachments'] = get_requisition_attachments($conn, $id);
    $requisition['purchase'] = get_purchase_record($conn, $id);

    return $requisition;
}

function get_requisitions(mysqli $conn, array $filters = [], int $page = 1, int $perPage = 20): array
{
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = ['r.is_deleted = 0'];
    $params = [];
    $types = '';

    $search = trim((string) ($filters['search'] ?? ''));
    if ($search !== '') {
        $where[] = '(r.requisition_number LIKE ? OR u.full_name LIKE ?)';
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $types .= 'ss';
    }

    $status = (string) ($filters['status'] ?? '');
    if (in_array($status, REQUISITION_STATUSES, true)) {
        $where[] = 'r.status = ?';
        $params[] = $status;
        $types .= 's';
    }

    $departmentId = (int) ($filters['department_id'] ?? 0);
    if ($departmentId > 0) {
        $where[] = 'r.department_id = ?';
        $params[] = $departmentId;
        $types .= 'i';
    }

    $requesterUserId = (int) ($filters['requester_user_id'] ?? 0);
    if ($requesterUserId > 0) {
        $where[] = 'r.requester_user_id = ?';
        $params[] = $requesterUserId;
        $types .= 'i';
    }

    $pendingStage = (string) ($filters['pending_stage'] ?? '');
    if ($pendingStage !== '') {
        $where[] = 'r.current_stage = ?';
        $params[] = $pendingStage;
        $types .= 's';
        $where[] = "r.status = 'pending'";
    }

    $whereSql = implode(' AND ', $where);

    $countSql = "SELECT COUNT(*) AS cnt FROM requisitions r JOIN users u ON u.id = r.requester_user_id WHERE $whereSql";
    $countStmt = mysqli_prepare($conn, $countSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $listSql = REQUISITION_SELECT . " WHERE $whereSql ORDER BY r.created_at DESC LIMIT $perPage OFFSET $offset";
    $listStmt = mysqli_prepare($conn, $listSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($listStmt, $types, ...$params);
    }
    mysqli_stmt_execute($listStmt);
    $result = mysqli_stmt_get_result($listStmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $requisition = requisition_row_to_array($row);
            $itemsResult = get_requisition_items($conn, $requisition['id']);
            $requisition['total_estimated_cost'] = $itemsResult['total_estimated_cost'];
            $requisition['item_count'] = count($itemsResult['items']);
            $items[] = $requisition;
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

// A requisition without a department (or whose department has no assigned
// head) has nothing to gate on at the HOD stage, so it starts at
// 'accountant' instead -- otherwise it would sit forever with no valid approver.
function initial_requisition_stage(mysqli $conn, ?int $departmentId): string
{
    if ($departmentId === null) {
        return 'accountant';
    }

    $stmt = mysqli_prepare($conn, 'SELECT head_user_id FROM departments WHERE id = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $departmentId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return (!empty($row['head_user_id'])) ? 'hod' : 'accountant';
}

function create_requisition(mysqli $conn, int $actorUserId, array $input, array $items): array
{
    $errors = [];
    $reason = normalize_string((string) ($input['reason'] ?? ''), 500);
    $departmentId = (int) ($input['department_id'] ?? 0) ?: null;

    $cleanItems = [];
    foreach ($items as $item) {
        $itemName = normalize_string((string) ($item['item_name'] ?? ''), 190);
        if ($itemName === '') {
            continue;
        }
        $quantity = max(1, (int) ($item['quantity'] ?? 1));
        $estimatedCost = isset($item['estimated_cost']) && $item['estimated_cost'] !== '' ? (float) $item['estimated_cost'] : null;
        $cleanItems[] = ['item_name' => $itemName, 'quantity' => $quantity, 'estimated_cost' => $estimatedCost];
    }

    if (empty($cleanItems)) {
        $errors['items'] = 'Add at least one item to request.';
    }

    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $requisitionNumber = generate_unique_requisition_number($conn);
    $stage = initial_requisition_stage($conn, $departmentId);

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO requisitions (requisition_number, requester_user_id, department_id, reason, current_stage, created_by)
            VALUES (?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        mysqli_rollback($conn);
        log_app_error('Create requisition prepare failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to submit requisition.'];
    }

    mysqli_stmt_bind_param($stmt, 'siissi', $requisitionNumber, $actorUserId, $departmentId, $reason, $stage, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $requisitionId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create requisition failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to submit requisition.'];
    }

    foreach ($cleanItems as $item) {
        $itemStmt = mysqli_prepare($conn, 'INSERT INTO requisition_items (requisition_id, item_name, quantity, estimated_cost) VALUES (?, ?, ?, ?)');
        mysqli_stmt_bind_param($itemStmt, 'isid', $requisitionId, $item['item_name'], $item['quantity'], $item['estimated_cost']);
        mysqli_stmt_execute($itemStmt);
        mysqli_stmt_close($itemStmt);
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'REQUISITION_CREATE', 'requisitions', $requisitionId, null, ['requisition_number' => $requisitionNumber, 'department_id' => $departmentId, 'item_count' => count($cleanItems)]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to submit requisition.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Requisition ' . $requisitionNumber . ' submitted.', 'data' => ['id' => $requisitionId]];
}

// Authorization for the CURRENT approval stage: requisition.approve is the
// broad permission gate (checked by the caller via require_permission), this
// narrows it to whether THIS user is the valid approver for THIS requisition
// right now (department head at the hod stage, accountant/director role
// beyond that) -- exactly the same "permission + role/ownership" narrowing
// pattern already used for HOD marks review via department_heads.
function user_can_act_on_requisition(mysqli $conn, int $userId, array $requisition): bool
{
    if (get_user_role_code($conn, $userId) === 'super_admin') {
        return true;
    }

    $stage = $requisition['current_stage'];

    if ($stage === 'hod') {
        return $requisition['department_head_user_id'] !== null && $requisition['department_head_user_id'] === $userId;
    }

    if ($stage === 'accountant') {
        return get_user_role_code($conn, $userId) === 'accountant';
    }

    if ($stage === 'director') {
        return get_user_role_code($conn, $userId) === 'director';
    }

    return false;
}

function decide_requisition_stage(mysqli $conn, int $actorUserId, int $requisitionId, string $decision, string $comment): array
{
    if (!in_array($decision, ['approved', 'rejected', 'forwarded', 'commented'], true)) {
        return ['success' => false, 'message' => 'Invalid decision.'];
    }

    $requisition = get_requisition($conn, $requisitionId);
    if ($requisition === null) {
        return ['success' => false, 'message' => 'Requisition not found.'];
    }

    if ($decision !== 'commented' && $requisition['status'] !== 'pending') {
        return ['success' => false, 'message' => 'This requisition is no longer pending approval.'];
    }

    if (!user_can_act_on_requisition($conn, $actorUserId, $requisition)) {
        return ['success' => false, 'message' => 'You are not the approver for this requisition at its current stage.'];
    }

    $stage = $requisition['current_stage'];
    $comment = normalize_string($comment, 500) ?: null;

    mysqli_begin_transaction($conn);

    $logStmt = mysqli_prepare($conn, 'INSERT INTO requisition_approvals (requisition_id, stage, approver_user_id, decision, comment) VALUES (?, ?, ?, ?, ?)');
    mysqli_stmt_bind_param($logStmt, 'isiss', $requisitionId, $stage, $actorUserId, $decision, $comment);
    mysqli_stmt_execute($logStmt);
    mysqli_stmt_close($logStmt);

    if ($decision === 'commented') {
        mysqli_commit($conn);
        return ['success' => true, 'message' => 'Comment added.'];
    }

    if ($decision === 'rejected') {
        $stmt = mysqli_prepare($conn, 'UPDATE requisitions SET status = "rejected", updated_at = CURRENT_TIMESTAMP WHERE id = ?');
        mysqli_stmt_bind_param($stmt, 'i', $requisitionId);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    } else {
        // approved or forwarded both advance the workflow to the next stage.
        $nextStage = match ($stage) {
            'hod' => 'accountant',
            'accountant' => 'director',
            'director' => 'purchase',
            default => 'completed',
        };
        $newStatus = $nextStage === 'purchase' ? 'approved' : 'pending';

        $stmt = mysqli_prepare($conn, 'UPDATE requisitions SET current_stage = ?, status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
        mysqli_stmt_bind_param($stmt, 'ssi', $nextStage, $newStatus, $requisitionId);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Decide requisition stage failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to record decision.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'REQUISITION_' . strtoupper($decision), 'requisitions', $requisitionId, ['stage' => $stage], ['decision' => $decision, 'comment' => $comment]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to record decision.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Requisition ' . $decision . '.'];
}

function cancel_requisition(mysqli $conn, int $actorUserId, int $id, string $reason): array
{
    $requisition = get_requisition($conn, $id);
    if ($requisition === null) {
        return ['success' => false, 'message' => 'Requisition not found.'];
    }

    if (!in_array($requisition['status'], ['pending', 'approved'], true)) {
        return ['success' => false, 'message' => 'Only a pending or approved requisition can be cancelled.'];
    }

    if ($requisition['requester_user_id'] !== $actorUserId && get_user_role_code($conn, $actorUserId) !== 'super_admin') {
        return ['success' => false, 'message' => 'Only the requester or a super admin can cancel this requisition.'];
    }

    $reason = normalize_string($reason, 255);

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE requisitions SET status = "cancelled", updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to cancel requisition.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'REQUISITION_CANCEL', 'requisitions', $id, ['status' => $requisition['status']], ['status' => 'cancelled', 'reason' => $reason]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to cancel requisition.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Requisition cancelled.'];
}

function record_purchase(mysqli $conn, int $actorUserId, int $requisitionId, array $input): array
{
    $requisition = get_requisition($conn, $requisitionId);
    if ($requisition === null) {
        return ['success' => false, 'message' => 'Requisition not found.'];
    }

    if ($requisition['current_stage'] !== 'purchase' || $requisition['status'] !== 'approved') {
        return ['success' => false, 'message' => 'This requisition is not ready for a purchase to be recorded.'];
    }

    $errors = [];
    $amountPaid = (string) ($input['amount_paid'] ?? '');
    if (!is_numeric($amountPaid) || (float) $amountPaid <= 0) {
        $errors['amount_paid'] = 'Enter a valid amount greater than zero.';
    }

    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $supplierName = normalize_string((string) ($input['supplier_name'] ?? ''), 190) ?: null;
    $purchaseDate = (string) ($input['purchase_date'] ?? '') ?: date('Y-m-d');
    $paymentMethodId = (int) ($input['payment_method_id'] ?? 0) ?: null;
    $receiptNumber = normalize_string((string) ($input['receipt_number'] ?? ''), 60) ?: null;
    $itemsReceived = normalize_string((string) ($input['items_received'] ?? ''), 500) ?: null;
    $notes = normalize_string((string) ($input['notes'] ?? ''), 255) ?: null;

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO purchase_records (requisition_id, supplier_name, purchase_date, amount_paid, payment_method_id, receipt_number, items_received, completed_by_user_id, notes, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        mysqli_rollback($conn);
        log_app_error('Record purchase prepare failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to record purchase.'];
    }

    $amount = round((float) $amountPaid, 2);
    mysqli_stmt_bind_param($stmt, 'issdissisi', $requisitionId, $supplierName, $purchaseDate, $amount, $paymentMethodId, $receiptNumber, $itemsReceived, $actorUserId, $notes, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Record purchase failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to record purchase.'];
    }

    $updateStmt = mysqli_prepare($conn, 'UPDATE requisitions SET status = "completed", current_stage = "completed", updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($updateStmt, 'i', $requisitionId);
    $ok = mysqli_stmt_execute($updateStmt);
    mysqli_stmt_close($updateStmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to record purchase.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'REQUISITION_PURCHASE_RECORDED', 'requisitions', $requisitionId, null, ['purchase_record_id' => $newId, 'amount_paid' => $amount]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to record purchase.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Purchase recorded and requisition completed.', 'data' => ['id' => $newId]];
}

function upload_requisition_attachment(mysqli $conn, int $actorUserId, int $requisitionId, array $file): array
{
    $requisition = get_requisition($conn, $requisitionId);
    if ($requisition === null) {
        return ['success' => false, 'message' => 'Requisition not found.'];
    }

    $result = secure_upload_file($file, ['image/jpeg', 'image/png', 'application/pdf'], REQUISITION_ATTACHMENT_STORAGE_PATH);
    if (empty($result['success'])) {
        return $result;
    }

    $sql = 'INSERT INTO requisition_attachments (requisition_id, file_path, original_name, mime_type, file_size, uploaded_by) VALUES (?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    $originalName = normalize_string((string) ($file['name'] ?? ''), 255) ?: null;
    mysqli_stmt_bind_param($stmt, 'issssi', $requisitionId, $result['data']['stored_name'], $originalName, $result['data']['mime_type'], $result['data']['size'], $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        log_app_error('Save requisition attachment failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to save attachment.'];
    }

    return ['success' => true, 'message' => 'Attachment uploaded.'];
}
