<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/student_fee_service.php';

const PAYMENT_STATUSES = ['completed', 'cancelled', 'reversed'];

function payment_method_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'is_active' => ((int) $row['is_active']) === 1,
    ];
}

function get_payment_methods(mysqli $conn, bool $activeOnly = true): array
{
    $sql = 'SELECT * FROM payment_methods WHERE is_deleted = 0' . ($activeOnly ? ' AND is_active = 1' : '') . ' ORDER BY name ASC';
    $result = mysqli_query($conn, $sql);
    $items = [];

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = payment_method_row_to_array($row);
        }
    }

    return $items;
}

// Search-to-collect: matches admission number, student name, or a linked
// parent's phone number, mirroring the three lookup fields the Collect
// Payment page's spec calls for.
function search_students_for_payment(mysqli $conn, string $query, int $limit = 15): array
{
    $query = trim($query);
    if ($query === '') {
        return [];
    }

    $like = '%' . $query . '%';
    $limit = max(1, min(50, $limit));

    $sql = "SELECT DISTINCT s.id, s.student_code, s.admission_number, s.first_name, s.middle_name, s.last_name,
                c.name AS class_name
            FROM students s
            LEFT JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
            LEFT JOIN classes c ON c.id = e.class_id
            LEFT JOIN student_parent_relationships spr ON spr.student_id = s.id AND spr.is_deleted = 0
            LEFT JOIN parents pa ON pa.id = spr.parent_id AND pa.is_deleted = 0
            WHERE s.is_deleted = 0
              AND (s.admission_number LIKE ? OR s.student_code LIKE ?
                   OR CONCAT(s.first_name, ' ', COALESCE(s.middle_name, ''), ' ', s.last_name) LIKE ?
                   OR pa.phone LIKE ?)
            ORDER BY s.first_name ASC
            LIMIT $limit";
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Search students for payment prepare failed: ' . mysqli_error($conn));
        return [];
    }

    mysqli_stmt_bind_param($stmt, 'ssss', $like, $like, $like, $like);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = [
                'id' => (int) $row['id'],
                'student_code' => (string) $row['student_code'],
                'admission_number' => $row['admission_number'],
                'full_name' => trim($row['first_name'] . ' ' . ($row['middle_name'] ?? '') . ' ' . $row['last_name']),
                'class_name' => $row['class_name'],
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return $items;
}

function generate_unique_receipt_number(mysqli $conn): string
{
    do {
        $candidate = 'RCT-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $stmt = mysqli_prepare($conn, 'SELECT id FROM payments WHERE receipt_number = ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 's', $candidate);
        mysqli_stmt_execute($stmt);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
    } while ($exists);

    return $candidate;
}

// paid/amount -> pending/partial/paid on the underlying student_fees ledger
// line, kept in sync after every payment create/cancel/reverse.
function recompute_student_fee_status(mysqli $conn, int $studentFeeId): void
{
    $sql = 'SELECT sf.amount, COALESCE(SUM(p.amount), 0) AS paid
            FROM student_fees sf
            LEFT JOIN payments p ON p.student_fee_id = sf.id AND p.status = "completed"
            WHERE sf.id = ?
            GROUP BY sf.id';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $studentFeeId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$row) {
        return;
    }

    $amount = (float) $row['amount'];
    $paid = (float) $row['paid'];

    if ($paid <= 0) {
        $status = 'pending';
    } elseif ($paid >= $amount) {
        $status = 'paid';
    } else {
        $status = 'partial';
    }

    $updateStmt = mysqli_prepare($conn, 'UPDATE student_fees SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($updateStmt, 'si', $status, $studentFeeId);
    mysqli_stmt_execute($updateStmt);
    mysqli_stmt_close($updateStmt);
}

function validate_payment_input(mysqli $conn, array $input): array
{
    $errors = [];

    $studentId = (int) ($input['student_id'] ?? 0);
    $studentFeeId = (int) ($input['student_fee_id'] ?? 0);
    $amount = (string) ($input['amount'] ?? '');
    $paymentDate = (string) ($input['payment_date'] ?? '');
    $paymentMethodId = (int) ($input['payment_method_id'] ?? 0);

    if ($studentId <= 0) {
        $errors['student_id'] = 'Select a valid student.';
    }
    if ($studentFeeId <= 0) {
        $errors['student_fee_id'] = 'Select the fee this payment applies to.';
    }
    if (!is_numeric($amount) || (float) $amount <= 0) {
        $errors['amount'] = 'Enter a valid amount greater than zero.';
    }
    if ($paymentDate === '' || !is_valid_date($paymentDate)) {
        $errors['payment_date'] = 'Enter a valid payment date.';
    }
    if ($paymentMethodId <= 0) {
        $errors['payment_method_id'] = 'Select a payment method.';
    }

    if (!empty($errors)) {
        return $errors;
    }

    $fee = get_student_fee($conn, $studentFeeId);
    if ($fee === null || $fee['student_id'] !== $studentId) {
        $errors['student_fee_id'] = 'That fee line was not found for this student.';
        return $errors;
    }

    if ((float) $amount > $fee['balance'] + 0.001) {
        $errors['amount'] = 'Amount exceeds the outstanding balance of ' . number_format($fee['balance'], 2) . ' for this fee.';
    }

    return $errors;
}

function collect_payment(mysqli $conn, int $actorUserId, array $input): array
{
    $errors = validate_payment_input($conn, $input);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $studentId = (int) $input['student_id'];
    $studentFeeId = (int) $input['student_fee_id'];
    $fee = get_student_fee($conn, $studentFeeId);
    $feeCategoryId = $fee['fee_category_id'];
    $amount = round((float) $input['amount'], 2);
    $paymentDate = (string) $input['payment_date'];
    $paymentMethodId = (int) $input['payment_method_id'];
    $referenceNumber = normalize_string((string) ($input['reference_number'] ?? ''), 100) ?: null;
    $notes = normalize_string((string) ($input['notes'] ?? ''), 255) ?: null;
    $receiptNumber = generate_unique_receipt_number($conn);

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO payments (student_id, student_fee_id, fee_category_id, amount, payment_date, payment_method_id, reference_number, notes, receipt_number, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        mysqli_rollback($conn);
        log_app_error('Collect payment prepare failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to record payment.'];
    }

    mysqli_stmt_bind_param($stmt, 'iiidsisssi', $studentId, $studentFeeId, $feeCategoryId, $amount, $paymentDate, $paymentMethodId, $referenceNumber, $notes, $receiptNumber, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Collect payment failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to record payment.'];
    }

    recompute_student_fee_status($conn, $studentFeeId);

    $auditOk = insert_audit_log($conn, $actorUserId, 'PAYMENT_CREATE', 'payments', $newId, null, [
        'student_id' => $studentId, 'student_fee_id' => $studentFeeId, 'amount' => $amount, 'receipt_number' => $receiptNumber,
    ]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to record payment.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Payment of ' . number_format($amount, 2) . ' recorded.', 'data' => ['id' => $newId, 'receipt_number' => $receiptNumber]];
}

const PAYMENT_SELECT = "SELECT p.*, fc.name AS fee_category_name, pm.name AS payment_method_name,
        s.student_code, s.admission_number, s.first_name, s.middle_name, s.last_name,
        c.name AS class_name, u.full_name AS collected_by_name
    FROM payments p
    JOIN fee_categories fc ON fc.id = p.fee_category_id
    JOIN payment_methods pm ON pm.id = p.payment_method_id
    JOIN students s ON s.id = p.student_id
    LEFT JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
    LEFT JOIN classes c ON c.id = e.class_id
    LEFT JOIN users u ON u.id = p.created_by";

function payment_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'student_id' => (int) $row['student_id'],
        'student_fee_id' => isset($row['student_fee_id']) ? (int) $row['student_fee_id'] : null,
        'student_full_name' => trim($row['first_name'] . ' ' . ($row['middle_name'] ?? '') . ' ' . $row['last_name']),
        'admission_number' => $row['admission_number'],
        'class_name' => $row['class_name'],
        'fee_category_name' => (string) $row['fee_category_name'],
        'amount' => (float) $row['amount'],
        'payment_date' => (string) $row['payment_date'],
        'payment_method_name' => (string) $row['payment_method_name'],
        'reference_number' => $row['reference_number'],
        'notes' => $row['notes'],
        'receipt_number' => (string) $row['receipt_number'],
        'status' => (string) $row['status'],
        'collected_by_name' => $row['collected_by_name'],
        'created_at' => (string) $row['created_at'],
    ];
}

function get_payment(mysqli $conn, int $id): ?array
{
    $sql = PAYMENT_SELECT . ' WHERE p.id = ? LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Get payment prepare failed: ' . mysqli_error($conn));
        return null;
    }

    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? payment_row_to_array($row) : null;
}

function get_payments(mysqli $conn, array $filters = [], int $page = 1, int $perPage = 20): array
{
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = ['1=1'];
    $params = [];
    $types = '';

    $search = trim((string) ($filters['search'] ?? ''));
    if ($search !== '') {
        $where[] = '(s.admission_number LIKE ? OR s.student_code LIKE ? OR p.receipt_number LIKE ? OR CONCAT(s.first_name, " ", s.last_name) LIKE ?)';
        $like = '%' . $search . '%';
        $params = array_merge($params, [$like, $like, $like, $like]);
        $types .= 'ssss';
    }

    $status = (string) ($filters['status'] ?? '');
    if (in_array($status, PAYMENT_STATUSES, true)) {
        $where[] = 'p.status = ?';
        $params[] = $status;
        $types .= 's';
    }

    $methodId = (int) ($filters['payment_method_id'] ?? 0);
    if ($methodId > 0) {
        $where[] = 'p.payment_method_id = ?';
        $params[] = $methodId;
        $types .= 'i';
    }

    $classId = (int) ($filters['class_id'] ?? 0);
    if ($classId > 0) {
        $where[] = 'e.class_id = ?';
        $params[] = $classId;
        $types .= 'i';
    }

    $dateFrom = (string) ($filters['date_from'] ?? '');
    if ($dateFrom !== '' && is_valid_date($dateFrom)) {
        $where[] = 'p.payment_date >= ?';
        $params[] = $dateFrom;
        $types .= 's';
    }

    $dateTo = (string) ($filters['date_to'] ?? '');
    if ($dateTo !== '' && is_valid_date($dateTo)) {
        $where[] = 'p.payment_date <= ?';
        $params[] = $dateTo;
        $types .= 's';
    }

    $studentId = (int) ($filters['student_id'] ?? 0);
    if ($studentId > 0) {
        $where[] = 'p.student_id = ?';
        $params[] = $studentId;
        $types .= 'i';
    }

    $whereSql = implode(' AND ', $where);
    $joinBase = 'FROM payments p
        JOIN fee_categories fc ON fc.id = p.fee_category_id
        JOIN payment_methods pm ON pm.id = p.payment_method_id
        JOIN students s ON s.id = p.student_id
        LEFT JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
        LEFT JOIN classes c ON c.id = e.class_id
        LEFT JOIN users u ON u.id = p.created_by';

    $countSql = "SELECT COUNT(*) AS cnt $joinBase WHERE $whereSql";
    $countStmt = mysqli_prepare($conn, $countSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $listSql = "SELECT p.*, fc.name AS fee_category_name, pm.name AS payment_method_name,
                s.student_code, s.admission_number, s.first_name, s.middle_name, s.last_name,
                c.name AS class_name, u.full_name AS collected_by_name
                $joinBase WHERE $whereSql ORDER BY p.created_at DESC LIMIT $perPage OFFSET $offset";
    $listStmt = mysqli_prepare($conn, $listSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($listStmt, $types, ...$params);
    }
    mysqli_stmt_execute($listStmt);
    $result = mysqli_stmt_get_result($listStmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = payment_row_to_array($row);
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

function get_payment_history_for_student(mysqli $conn, int $studentId, int $limit = 50): array
{
    $result = get_payments($conn, ['student_id' => $studentId], 1, $limit);
    return $result['items'];
}

// Payments are never hard-deleted or soft-deleted -- only status-transitioned,
// so the money trail always stays intact for audit.
function change_payment_status(mysqli $conn, int $actorUserId, int $paymentId, string $newStatus, string $reason): array
{
    if (!in_array($newStatus, ['cancelled', 'reversed'], true)) {
        return ['success' => false, 'message' => 'Invalid status transition.'];
    }

    $before = get_payment($conn, $paymentId);
    if ($before === null) {
        return ['success' => false, 'message' => 'Payment not found.'];
    }

    if ($before['status'] !== 'completed') {
        return ['success' => false, 'message' => 'Only a completed payment can be ' . $newStatus . '.'];
    }

    $reason = normalize_string($reason, 255);
    if ($reason === '') {
        return ['success' => false, 'message' => 'A reason is required to ' . rtrim($newStatus, 'd') . ' a payment.'];
    }

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE payments SET status = ?, notes = CONCAT(COALESCE(notes, ""), ?), updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    $noteSuffix = ' [' . strtoupper($newStatus) . ': ' . $reason . ']';
    mysqli_stmt_bind_param($stmt, 'ssi', $newStatus, $noteSuffix, $paymentId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Change payment status failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update payment status.'];
    }

    if ($before['student_fee_id'] !== null) {
        recompute_student_fee_status($conn, $before['student_fee_id']);
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'PAYMENT_' . strtoupper($newStatus), 'payments', $paymentId, ['status' => $before['status']], ['status' => $newStatus, 'reason' => $reason]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update payment status.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Payment ' . $newStatus . '.'];
}

// Print/download/view event trail for a receipt -- audit visibility into who
// accessed a financial document and when, without duplicating the payment
// itself into a second document table.
function log_receipt_event(mysqli $conn, int $paymentId, ?int $userId, string $action): void
{
    if (!in_array($action, ['view', 'print', 'download'], true)) {
        return;
    }

    $sql = 'INSERT INTO payment_receipts (payment_id, action, performed_by) VALUES (?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Log receipt event prepare failed: ' . mysqli_error($conn));
        return;
    }

    mysqli_stmt_bind_param($stmt, 'isi', $paymentId, $action, $userId);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}
