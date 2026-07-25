<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/fee_structure_service.php';

const STUDENT_FEE_SELECT = "SELECT sf.*, fc.name AS fee_category_name,
        COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.student_fee_id = sf.id AND p.status = 'completed'), 0) AS paid_amount
    FROM student_fees sf
    JOIN fee_categories fc ON fc.id = sf.fee_category_id";

function student_fee_row_to_array(array $row): array
{
    $amount = (float) $row['amount'];
    $paid = (float) $row['paid_amount'];

    return [
        'id' => (int) $row['id'],
        'student_id' => (int) $row['student_id'],
        'term_id' => (int) $row['term_id'],
        'fee_category_id' => (int) $row['fee_category_id'],
        'fee_category_name' => (string) $row['fee_category_name'],
        'fee_structure_id' => isset($row['fee_structure_id']) ? (int) $row['fee_structure_id'] : null,
        'amount' => $amount,
        'paid_amount' => $paid,
        'balance' => round($amount - $paid, 2),
        'due_date' => $row['due_date'],
        'status' => (string) $row['status'],
        'created_at' => (string) $row['created_at'],
    ];
}

function get_student_fees(mysqli $conn, int $studentId, ?int $termId = null): array
{
    $sql = STUDENT_FEE_SELECT . ' WHERE sf.student_id = ? AND sf.is_deleted = 0';
    $types = 'i';
    $params = [$studentId];

    if ($termId !== null) {
        $sql .= ' AND sf.term_id = ?';
        $types .= 'i';
        $params[] = $termId;
    }

    $sql .= ' ORDER BY fc.name ASC';

    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Get student fees prepare failed: ' . mysqli_error($conn));
        return [];
    }

    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = student_fee_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $items;
}

function get_student_fee(mysqli $conn, int $id): ?array
{
    $sql = STUDENT_FEE_SELECT . ' WHERE sf.id = ? AND sf.is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Get student fee prepare failed: ' . mysqli_error($conn));
        return null;
    }

    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? student_fee_row_to_array($row) : null;
}

function get_student_balance_summary(mysqli $conn, int $studentId, ?int $termId = null): array
{
    $fees = get_student_fees($conn, $studentId, $termId);
    $totalRequired = 0.0;
    $totalPaid = 0.0;

    foreach ($fees as $fee) {
        $totalRequired += $fee['amount'];
        $totalPaid += $fee['paid_amount'];
    }

    return [
        'total_required' => round($totalRequired, 2),
        'total_paid' => round($totalPaid, 2),
        'balance' => round($totalRequired - $totalPaid, 2),
        'fees' => $fees,
    ];
}

// Generates the missing student_fees ledger rows for one student/term from
// whatever active fee_structures apply to their current class + boarding
// status. Safe to call repeatedly (existing rows are left untouched via
// ON DUPLICATE KEY UPDATE id=id against uq_student_fees) -- called lazily
// whenever a student's fee status is viewed, so accountants never have to
// remember a separate "assign fees" step for the common case.
function ensure_student_fees_for_term(mysqli $conn, int $actorUserId, int $studentId, int $termId): array
{
    $sql = 'SELECT s.boarding_status, e.class_id
            FROM students s
            LEFT JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
            WHERE s.id = ? AND s.is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $studentId);
    mysqli_stmt_execute($stmt);
    $studentRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$studentRow || empty($studentRow['class_id'])) {
        return ['success' => false, 'message' => 'Student has no current class enrollment.'];
    }

    $classId = (int) $studentRow['class_id'];
    $boardingStatus = (string) $studentRow['boarding_status'];

    // If a school defines both a 'day'/'boarding'-specific rate and an 'all'
    // rate for the same category/class/term, the specific one wins -- sorted
    // first so it's the one that lands in student_fees (whose unique key is
    // per student+term+category, so only the first processed row per
    // category actually gets inserted).
    $sql = 'SELECT fs.id, fs.fee_category_id, fs.amount, t.end_date
            FROM fee_structures fs
            JOIN terms t ON t.id = fs.term_id
            WHERE fs.term_id = ? AND fs.class_id = ? AND fs.status = "active" AND fs.is_deleted = 0
              AND fs.student_category IN ("all", ?)
            ORDER BY (fs.student_category = "all") ASC';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'iis', $termId, $classId, $boardingStatus);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $structures = $result ? mysqli_fetch_all($result, MYSQLI_ASSOC) : [];
    mysqli_stmt_close($stmt);

    $created = 0;
    foreach ($structures as $st) {
        $insertSql = 'INSERT INTO student_fees (student_id, term_id, fee_category_id, fee_structure_id, amount, due_date, created_by)
                      VALUES (?, ?, ?, ?, ?, ?, ?)
                      ON DUPLICATE KEY UPDATE id = id';
        $insertStmt = mysqli_prepare($conn, $insertSql);
        $structureId = (int) $st['id'];
        $feeCategoryId = (int) $st['fee_category_id'];
        $amount = (float) $st['amount'];
        $dueDate = $st['end_date'];
        mysqli_stmt_bind_param($insertStmt, 'iiiidsi', $studentId, $termId, $feeCategoryId, $structureId, $amount, $dueDate, $actorUserId);
        mysqli_stmt_execute($insertStmt);
        if (mysqli_stmt_affected_rows($insertStmt) === 1) {
            $created++;
        }
        mysqli_stmt_close($insertStmt);
    }

    return ['success' => true, 'message' => $created . ' fee line(s) assigned.', 'data' => ['created' => $created]];
}

// Bulk-assigns fees for every currently-enrolled student in a class (or, if
// $classId is null, every currently-enrolled student school-wide) for the
// given term -- the spec's "assign to whole class / all students" action.
function assign_fees_for_term(mysqli $conn, int $actorUserId, int $termId, ?int $classId = null): array
{
    $sql = 'SELECT s.id FROM students s
            JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
            WHERE s.is_deleted = 0 AND s.status = "active"'
        . ($classId !== null ? ' AND e.class_id = ?' : '');
    $stmt = mysqli_prepare($conn, $sql);
    if ($classId !== null) {
        mysqli_stmt_bind_param($stmt, 'i', $classId);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $studentIds = $result ? array_map(fn ($r) => (int) $r['id'], mysqli_fetch_all($result, MYSQLI_ASSOC)) : [];
    mysqli_stmt_close($stmt);

    if (empty($studentIds)) {
        return ['success' => false, 'message' => 'No active enrolled students found.'];
    }

    $studentsAffected = 0;
    $linesCreated = 0;

    foreach ($studentIds as $studentId) {
        $result = ensure_student_fees_for_term($conn, $actorUserId, $studentId, $termId);
        if (!empty($result['success']) && (int) ($result['data']['created'] ?? 0) > 0) {
            $studentsAffected++;
            $linesCreated += (int) $result['data']['created'];
        }
    }

    insert_audit_log($conn, $actorUserId, 'STUDENT_FEES_BULK_ASSIGN', 'student_fees', $termId, null, [
        'term_id' => $termId, 'class_id' => $classId, 'students_affected' => $studentsAffected, 'lines_created' => $linesCreated,
    ]);

    return ['success' => true, 'message' => "Fees assigned to $studentsAffected student(s) ($linesCreated fee line(s) created).", 'data' => ['students_affected' => $studentsAffected, 'lines_created' => $linesCreated]];
}
