<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/fee_category_service.php';

const FEE_STRUCTURE_STATUSES = ['active', 'inactive'];
const FEE_STRUCTURE_STUDENT_CATEGORIES = ['all', 'day', 'boarding'];

function fee_structure_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'term_id' => (int) $row['term_id'],
        'term_name' => $row['term_name'] ?? null,
        'academic_year_name' => $row['academic_year_name'] ?? null,
        'class_id' => (int) $row['class_id'],
        'class_name' => $row['class_name'] ?? null,
        'fee_category_id' => (int) $row['fee_category_id'],
        'fee_category_name' => $row['fee_category_name'] ?? null,
        'student_category' => (string) $row['student_category'],
        'amount' => (float) $row['amount'],
        'status' => (string) $row['status'],
        'created_at' => (string) $row['created_at'],
        'updated_at' => (string) $row['updated_at'],
    ];
}

const FEE_STRUCTURE_SELECT = "SELECT fs.*, t.name AS term_name, y.name AS academic_year_name, c.name AS class_name, fc.name AS fee_category_name
        FROM fee_structures fs
        JOIN terms t ON t.id = fs.term_id
        JOIN academic_years y ON y.id = t.academic_year_id
        JOIN classes c ON c.id = fs.class_id
        JOIN fee_categories fc ON fc.id = fs.fee_category_id";

function get_fee_structures(mysqli $conn, array $filters = [], int $page = 1, int $perPage = 50): array
{
    $page = max(1, $page);
    $perPage = max(1, min(200, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = ['fs.is_deleted = 0'];
    $params = [];
    $types = '';

    $termId = (int) ($filters['term_id'] ?? 0);
    if ($termId > 0) {
        $where[] = 'fs.term_id = ?';
        $params[] = $termId;
        $types .= 'i';
    }

    $classId = (int) ($filters['class_id'] ?? 0);
    if ($classId > 0) {
        $where[] = 'fs.class_id = ?';
        $params[] = $classId;
        $types .= 'i';
    }

    $academicYearId = (int) ($filters['academic_year_id'] ?? 0);
    if ($academicYearId > 0) {
        $where[] = 'y.id = ?';
        $params[] = $academicYearId;
        $types .= 'i';
    }

    $status = (string) ($filters['status'] ?? '');
    if (in_array($status, FEE_STRUCTURE_STATUSES, true)) {
        $where[] = 'fs.status = ?';
        $params[] = $status;
        $types .= 's';
    }

    $whereSql = implode(' AND ', $where);

    $countSql = "SELECT COUNT(*) AS cnt FROM fee_structures fs JOIN terms t ON t.id = fs.term_id JOIN academic_years y ON y.id = t.academic_year_id WHERE $whereSql";
    $countStmt = mysqli_prepare($conn, $countSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $listSql = FEE_STRUCTURE_SELECT . " WHERE $whereSql ORDER BY y.start_date DESC, t.term_order ASC, c.name ASC, fc.name ASC LIMIT $perPage OFFSET $offset";
    $listStmt = mysqli_prepare($conn, $listSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($listStmt, $types, ...$params);
    }
    mysqli_stmt_execute($listStmt);
    $result = mysqli_stmt_get_result($listStmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = fee_structure_row_to_array($row);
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

function get_fee_structure(mysqli $conn, int $id): ?array
{
    $sql = FEE_STRUCTURE_SELECT . ' WHERE fs.id = ? AND fs.is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Get fee structure prepare failed: ' . mysqli_error($conn));
        return null;
    }

    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? fee_structure_row_to_array($row) : null;
}

// One row per (class, term): the categories making it up + the sum, used on
// the Fee Structures list page's "Total Fee" column.
function get_fee_structure_totals(mysqli $conn, int $termId, int $classId): array
{
    $sql = 'SELECT SUM(amount) AS total, COUNT(*) AS category_count FROM fee_structures
            WHERE term_id = ? AND class_id = ? AND status = "active" AND is_deleted = 0';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $termId, $classId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return [
        'total' => (float) ($row['total'] ?? 0),
        'category_count' => (int) ($row['category_count'] ?? 0),
    ];
}

function validate_fee_structure_input(mysqli $conn, array $input, ?int $excludeId = null): array
{
    $errors = [];

    $termId = (int) ($input['term_id'] ?? 0);
    $classId = (int) ($input['class_id'] ?? 0);
    $feeCategoryId = (int) ($input['fee_category_id'] ?? 0);
    $studentCategory = (string) ($input['student_category'] ?? 'all');
    $amount = (string) ($input['amount'] ?? '');

    if ($termId <= 0) {
        $errors['term_id'] = 'Select a term.';
    }
    if ($classId <= 0) {
        $errors['class_id'] = 'Select a class.';
    }
    if ($feeCategoryId <= 0) {
        $errors['fee_category_id'] = 'Select a fee category.';
    }
    if (!in_array($studentCategory, FEE_STRUCTURE_STUDENT_CATEGORIES, true)) {
        $errors['student_category'] = 'Select a valid student category.';
    }
    if (!is_numeric($amount) || (float) $amount <= 0) {
        $errors['amount'] = 'Enter a valid amount greater than zero.';
    }

    if (empty($errors)) {
        $sql = 'SELECT id FROM fee_structures WHERE term_id = ? AND class_id = ? AND fee_category_id = ? AND student_category = ? AND is_deleted = 0'
            . ($excludeId !== null ? ' AND id != ?' : '') . ' LIMIT 1';
        $stmt = mysqli_prepare($conn, $sql);
        if ($excludeId !== null) {
            mysqli_stmt_bind_param($stmt, 'iiisi', $termId, $classId, $feeCategoryId, $studentCategory, $excludeId);
        } else {
            mysqli_stmt_bind_param($stmt, 'iiis', $termId, $classId, $feeCategoryId, $studentCategory);
        }
        mysqli_stmt_execute($stmt);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if ($exists) {
            $errors['fee_category_id'] = 'A fee structure for this term/class/category/student-category already exists.';
        }
    }

    return $errors;
}

function create_fee_structure(mysqli $conn, int $actorUserId, array $input): array
{
    $errors = validate_fee_structure_input($conn, $input);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $termId = (int) $input['term_id'];
    $classId = (int) $input['class_id'];
    $feeCategoryId = (int) $input['fee_category_id'];
    $studentCategory = (string) ($input['student_category'] ?? 'all');
    $amount = (float) $input['amount'];

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO fee_structures (term_id, class_id, fee_category_id, student_category, amount, created_by) VALUES (?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        mysqli_rollback($conn);
        log_app_error('Create fee structure prepare failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create fee structure.'];
    }

    mysqli_stmt_bind_param($stmt, 'iiisdi', $termId, $classId, $feeCategoryId, $studentCategory, $amount, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create fee structure failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create fee structure.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'FEE_STRUCTURE_CREATE', 'fee_structures', $newId, null, ['term_id' => $termId, 'class_id' => $classId, 'fee_category_id' => $feeCategoryId, 'amount' => $amount]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create fee structure.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Fee structure created.', 'data' => ['id' => $newId]];
}

function update_fee_structure(mysqli $conn, int $actorUserId, int $id, array $input): array
{
    $before = get_fee_structure($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Fee structure not found.'];
    }

    $errors = validate_fee_structure_input($conn, $input, $id);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $termId = (int) $input['term_id'];
    $classId = (int) $input['class_id'];
    $feeCategoryId = (int) $input['fee_category_id'];
    $studentCategory = (string) ($input['student_category'] ?? 'all');
    $amount = (float) $input['amount'];

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE fee_structures SET term_id = ?, class_id = ?, fee_category_id = ?, student_category = ?, amount = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'iiisdi', $termId, $classId, $feeCategoryId, $studentCategory, $amount, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Update fee structure failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update fee structure.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'FEE_STRUCTURE_UPDATE', 'fee_structures', $id, $before, ['term_id' => $termId, 'class_id' => $classId, 'fee_category_id' => $feeCategoryId, 'amount' => $amount]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update fee structure.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Fee structure updated.'];
}

function set_fee_structure_status(mysqli $conn, int $actorUserId, int $id, string $status): array
{
    if (!in_array($status, FEE_STRUCTURE_STATUSES, true)) {
        return ['success' => false, 'message' => 'Invalid status.'];
    }

    $before = get_fee_structure($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Fee structure not found.'];
    }

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE fee_structures SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'si', $status, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update status.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'FEE_STRUCTURE_STATUS_CHANGE', 'fee_structures', $id, ['status' => $before['status']], ['status' => $status]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update status.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Status updated to ' . $status . '.'];
}

function delete_fee_structure(mysqli $conn, int $actorUserId, int $id): array
{
    $before = get_fee_structure($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Fee structure not found.'];
    }

    $checkSql = 'SELECT COUNT(*) AS cnt FROM student_fees WHERE fee_structure_id = ? AND is_deleted = 0';
    $checkStmt = mysqli_prepare($conn, $checkSql);
    mysqli_stmt_bind_param($checkStmt, 'i', $id);
    mysqli_stmt_execute($checkStmt);
    $inUse = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt))['cnt'] ?? 0);
    mysqli_stmt_close($checkStmt);

    if ($inUse > 0) {
        return ['success' => false, 'message' => 'This fee structure has already been assigned to students. Deactivate it instead of deleting.'];
    }

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE fee_structures SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete fee structure.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'FEE_STRUCTURE_DELETE', 'fee_structures', $id, $before, null);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete fee structure.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Fee structure deleted.'];
}

// Duplicates every active fee_structures row from $sourceTermId into
// $targetTermId for the same class, skipping any (class, category,
// student_category) combination that already exists on the target term --
// safe to run more than once.
function copy_fee_structures_to_term(mysqli $conn, int $actorUserId, int $sourceTermId, int $targetTermId, int $classId): array
{
    if ($sourceTermId === $targetTermId) {
        return ['success' => false, 'message' => 'Source and target term must be different.'];
    }

    $sql = 'SELECT fee_category_id, student_category, amount FROM fee_structures
            WHERE term_id = ? AND class_id = ? AND status = "active" AND is_deleted = 0';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $sourceTermId, $classId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $sourceRows = $result ? mysqli_fetch_all($result, MYSQLI_ASSOC) : [];
    mysqli_stmt_close($stmt);

    if (empty($sourceRows)) {
        return ['success' => false, 'message' => 'No active fee structures found for that class in the source term.'];
    }

    mysqli_begin_transaction($conn);
    $copied = 0;

    foreach ($sourceRows as $row) {
        $checkStmt = mysqli_prepare($conn, 'SELECT id FROM fee_structures WHERE term_id = ? AND class_id = ? AND fee_category_id = ? AND student_category = ? AND is_deleted = 0 LIMIT 1');
        $feeCategoryId = (int) $row['fee_category_id'];
        $studentCategory = (string) $row['student_category'];
        mysqli_stmt_bind_param($checkStmt, 'iiis', $targetTermId, $classId, $feeCategoryId, $studentCategory);
        mysqli_stmt_execute($checkStmt);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
        mysqli_stmt_close($checkStmt);

        if ($exists) {
            continue;
        }

        $amount = (float) $row['amount'];
        $insertStmt = mysqli_prepare($conn, 'INSERT INTO fee_structures (term_id, class_id, fee_category_id, student_category, amount, created_by) VALUES (?, ?, ?, ?, ?, ?)');
        mysqli_stmt_bind_param($insertStmt, 'iiisdi', $targetTermId, $classId, $feeCategoryId, $studentCategory, $amount, $actorUserId);
        $ok = mysqli_stmt_execute($insertStmt);
        mysqli_stmt_close($insertStmt);

        if (!$ok) {
            mysqli_rollback($conn);
            log_app_error('Copy fee structure failed: ' . mysqli_error($conn));
            return ['success' => false, 'message' => 'Unable to copy fee structures.'];
        }

        $copied++;
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'FEE_STRUCTURE_COPY_TERM', 'fee_structures', $classId, ['source_term_id' => $sourceTermId], ['target_term_id' => $targetTermId, 'copied' => $copied]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to copy fee structures.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => $copied . ' fee structure(s) copied.', 'data' => ['copied' => $copied]];
}
