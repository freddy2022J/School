<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/student_fee_service.php';

const INVOICE_STATUSES = ['pending', 'partial', 'paid', 'overdue', 'cancelled'];

function generate_unique_invoice_number(mysqli $conn): string
{
    do {
        $candidate = 'INV-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(4)));
        $stmt = mysqli_prepare($conn, 'SELECT id FROM invoices WHERE invoice_number = ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 's', $candidate);
        mysqli_stmt_execute($stmt);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
    } while ($exists);

    return $candidate;
}

function invoice_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'invoice_number' => (string) $row['invoice_number'],
        'student_id' => (int) $row['student_id'],
        'student_full_name' => trim(($row['first_name'] ?? '') . ' ' . ($row['middle_name'] ?? '') . ' ' . ($row['last_name'] ?? '')),
        'admission_number' => $row['admission_number'] ?? null,
        'class_name' => $row['class_name'] ?? null,
        'term_id' => (int) $row['term_id'],
        'term_name' => $row['term_name'] ?? null,
        'due_date' => $row['due_date'],
        'notes' => $row['notes'],
        'status' => (string) $row['status'],
        'created_at' => (string) $row['created_at'],
    ];
}

const INVOICE_SELECT = "SELECT i.*, t.name AS term_name, s.first_name, s.middle_name, s.last_name, s.admission_number,
        c.name AS class_name
    FROM invoices i
    JOIN terms t ON t.id = i.term_id
    JOIN students s ON s.id = i.student_id
    LEFT JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
    LEFT JOIN classes c ON c.id = e.class_id";

// Paid/balance/effective status are always computed live from invoice_items
// -> student_fees -> payments, never cached, so they can't drift.
function get_invoice_totals(mysqli $conn, int $invoiceId): array
{
    $sql = "SELECT COALESCE(SUM(ii.amount), 0) AS total,
                COALESCE(SUM(CASE WHEN ii.student_fee_id IS NOT NULL THEN
                    (SELECT COALESCE(SUM(p.amount), 0) FROM payments p WHERE p.student_fee_id = ii.student_fee_id AND p.status = 'completed')
                ELSE 0 END), 0) AS paid
            FROM invoice_items ii WHERE ii.invoice_id = ?";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $invoiceId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    $total = (float) ($row['total'] ?? 0);
    $paid = min((float) ($row['paid'] ?? 0), $total);

    return ['total' => round($total, 2), 'paid' => round($paid, 2), 'balance' => round($total - $paid, 2)];
}

// Recomputes and persists status (pending/partial/paid/overdue), leaving a
// manually 'cancelled' invoice untouched.
function refresh_invoice_status(mysqli $conn, int $invoiceId): string
{
    $sql = 'SELECT status, due_date FROM invoices WHERE id = ? LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $invoiceId);
    mysqli_stmt_execute($stmt);
    $invoice = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$invoice || $invoice['status'] === 'cancelled') {
        return $invoice['status'] ?? 'cancelled';
    }

    $totals = get_invoice_totals($conn, $invoiceId);
    $today = date('Y-m-d');

    if ($totals['paid'] <= 0) {
        $status = (!empty($invoice['due_date']) && $invoice['due_date'] < $today) ? 'overdue' : 'pending';
    } elseif ($totals['balance'] <= 0.001) {
        $status = 'paid';
    } else {
        $status = (!empty($invoice['due_date']) && $invoice['due_date'] < $today) ? 'overdue' : 'partial';
    }

    $updateStmt = mysqli_prepare($conn, 'UPDATE invoices SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status != ?');
    mysqli_stmt_bind_param($updateStmt, 'sis', $status, $invoiceId, $status);
    mysqli_stmt_execute($updateStmt);
    mysqli_stmt_close($updateStmt);

    return $status;
}

function get_invoice(mysqli $conn, int $id): ?array
{
    $sql = INVOICE_SELECT . ' WHERE i.id = ? AND i.is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Get invoice prepare failed: ' . mysqli_error($conn));
        return null;
    }

    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$row) {
        return null;
    }

    refresh_invoice_status($conn, $id);
    $row['status'] = get_invoice_current_status($conn, $id);
    $invoice = invoice_row_to_array($row);
    $invoice['items'] = get_invoice_items($conn, $id);
    $invoice['totals'] = get_invoice_totals($conn, $id);

    return $invoice;
}

function get_invoice_current_status(mysqli $conn, int $id): string
{
    $stmt = mysqli_prepare($conn, 'SELECT status FROM invoices WHERE id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? (string) $row['status'] : 'pending';
}

function get_invoice_items(mysqli $conn, int $invoiceId): array
{
    $sql = 'SELECT ii.*, fc.name AS fee_category_name FROM invoice_items ii
            JOIN fee_categories fc ON fc.id = ii.fee_category_id
            WHERE ii.invoice_id = ? ORDER BY ii.id ASC';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $invoiceId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = [
                'id' => (int) $row['id'],
                'fee_category_name' => (string) $row['fee_category_name'],
                'description' => $row['description'],
                'amount' => (float) $row['amount'],
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return $items;
}

function get_invoices(mysqli $conn, array $filters = [], int $page = 1, int $perPage = 20): array
{
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = ['i.is_deleted = 0'];
    $params = [];
    $types = '';

    $search = trim((string) ($filters['search'] ?? ''));
    if ($search !== '') {
        $where[] = '(i.invoice_number LIKE ? OR s.admission_number LIKE ? OR CONCAT(s.first_name, " ", s.last_name) LIKE ?)';
        $like = '%' . $search . '%';
        $params = array_merge($params, [$like, $like, $like]);
        $types .= 'sss';
    }

    $status = (string) ($filters['status'] ?? '');
    if (in_array($status, INVOICE_STATUSES, true)) {
        $where[] = 'i.status = ?';
        $params[] = $status;
        $types .= 's';
    }

    $termId = (int) ($filters['term_id'] ?? 0);
    if ($termId > 0) {
        $where[] = 'i.term_id = ?';
        $params[] = $termId;
        $types .= 'i';
    }

    $classId = (int) ($filters['class_id'] ?? 0);
    if ($classId > 0) {
        $where[] = 'e.class_id = ?';
        $params[] = $classId;
        $types .= 'i';
    }

    $studentId = (int) ($filters['student_id'] ?? 0);
    if ($studentId > 0) {
        $where[] = 'i.student_id = ?';
        $params[] = $studentId;
        $types .= 'i';
    }

    $whereSql = implode(' AND ', $where);

    $countSql = "SELECT COUNT(*) AS cnt FROM invoices i JOIN students s ON s.id = i.student_id
        LEFT JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
        WHERE $whereSql";
    $countStmt = mysqli_prepare($conn, $countSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $listSql = INVOICE_SELECT . " WHERE $whereSql ORDER BY i.created_at DESC LIMIT $perPage OFFSET $offset";
    $listStmt = mysqli_prepare($conn, $listSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($listStmt, $types, ...$params);
    }
    mysqli_stmt_execute($listStmt);
    $result = mysqli_stmt_get_result($listStmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            refresh_invoice_status($conn, (int) $row['id']);
            $invoice = invoice_row_to_array($row);
            $invoice['status'] = get_invoice_current_status($conn, (int) $row['id']);
            $invoice['totals'] = get_invoice_totals($conn, (int) $row['id']);
            $items[] = $invoice;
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

// Generates one invoice for a single student, snapshotting every student_fees
// line for the given term as invoice_items. Assumes the ledger already
// exists or creates it via ensure_student_fees_for_term first.
function generate_invoice_for_student(mysqli $conn, int $actorUserId, int $studentId, int $termId, ?string $dueDate, ?string $notes): array
{
    ensure_student_fees_for_term($conn, $actorUserId, $studentId, $termId);
    $fees = get_student_fees($conn, $studentId, $termId);

    if (empty($fees)) {
        return ['success' => false, 'message' => 'This student has no applicable fee lines for the selected term.'];
    }

    $invoiceNumber = generate_unique_invoice_number($conn);
    $notes = $notes !== null ? (normalize_string($notes, 255) ?: null) : null;

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO invoices (invoice_number, student_id, term_id, due_date, notes, created_by) VALUES (?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        mysqli_rollback($conn);
        log_app_error('Generate invoice prepare failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to generate invoice.'];
    }

    mysqli_stmt_bind_param($stmt, 'siissi', $invoiceNumber, $studentId, $termId, $dueDate, $notes, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $invoiceId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Generate invoice failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to generate invoice.'];
    }

    foreach ($fees as $fee) {
        $itemStmt = mysqli_prepare($conn, 'INSERT INTO invoice_items (invoice_id, fee_category_id, student_fee_id, description, amount) VALUES (?, ?, ?, ?, ?)');
        $description = $fee['fee_category_name'];
        mysqli_stmt_bind_param($itemStmt, 'iiisd', $invoiceId, $fee['fee_category_id'], $fee['id'], $description, $fee['amount']);
        mysqli_stmt_execute($itemStmt);
        mysqli_stmt_close($itemStmt);
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'INVOICE_CREATE', 'invoices', $invoiceId, null, ['invoice_number' => $invoiceNumber, 'student_id' => $studentId, 'term_id' => $termId]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to generate invoice.'];
    }

    mysqli_commit($conn);
    refresh_invoice_status($conn, $invoiceId);

    return ['success' => true, 'message' => 'Invoice ' . $invoiceNumber . ' generated.', 'data' => ['id' => $invoiceId]];
}

function generate_invoices_for_class(mysqli $conn, int $actorUserId, int $classId, int $termId, ?string $dueDate, ?string $notes): array
{
    $sql = 'SELECT s.id FROM students s
            JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
            WHERE e.class_id = ? AND s.is_deleted = 0 AND s.status = "active"';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $classId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $studentIds = $result ? array_map(fn ($r) => (int) $r['id'], mysqli_fetch_all($result, MYSQLI_ASSOC)) : [];
    mysqli_stmt_close($stmt);

    return generate_invoices_for_student_list($conn, $actorUserId, $studentIds, $termId, $dueDate, $notes);
}

function generate_invoices_for_all_students(mysqli $conn, int $actorUserId, int $termId, ?string $dueDate, ?string $notes): array
{
    $sql = 'SELECT s.id FROM students s
            JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
            WHERE s.is_deleted = 0 AND s.status = "active"';
    $result = mysqli_query($conn, $sql);
    $studentIds = $result ? array_map(fn ($r) => (int) $r['id'], mysqli_fetch_all($result, MYSQLI_ASSOC)) : [];

    return generate_invoices_for_student_list($conn, $actorUserId, $studentIds, $termId, $dueDate, $notes);
}

function generate_invoices_for_student_list(mysqli $conn, int $actorUserId, array $studentIds, int $termId, ?string $dueDate, ?string $notes): array
{
    if (empty($studentIds)) {
        return ['success' => false, 'message' => 'No active enrolled students found.'];
    }

    $created = 0;
    $skipped = 0;

    foreach ($studentIds as $studentId) {
        $result = generate_invoice_for_student($conn, $actorUserId, $studentId, $termId, $dueDate, $notes);
        if (!empty($result['success'])) {
            $created++;
        } else {
            $skipped++;
        }
    }

    return ['success' => true, 'message' => "$created invoice(s) generated" . ($skipped > 0 ? ", $skipped student(s) skipped (no applicable fees)." : '.'), 'data' => ['created' => $created, 'skipped' => $skipped]];
}

function cancel_invoice(mysqli $conn, int $actorUserId, int $id, string $reason): array
{
    $invoice = get_invoice($conn, $id);
    if ($invoice === null) {
        return ['success' => false, 'message' => 'Invoice not found.'];
    }

    if ($invoice['status'] === 'paid') {
        return ['success' => false, 'message' => 'A fully paid invoice cannot be cancelled.'];
    }

    $reason = normalize_string($reason, 255);

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE invoices SET status = "cancelled", notes = CONCAT(COALESCE(notes, ""), ?), updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    $noteSuffix = ' [CANCELLED: ' . $reason . ']';
    mysqli_stmt_bind_param($stmt, 'si', $noteSuffix, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to cancel invoice.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'INVOICE_CANCEL', 'invoices', $id, ['status' => $invoice['status']], ['status' => 'cancelled', 'reason' => $reason]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to cancel invoice.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Invoice cancelled.'];
}
