<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/validation.php';
require_once __DIR__ . '/audit.php';

function is_valid_date(string $value): bool
{
    $parsed = DateTime::createFromFormat('Y-m-d', $value);
    return $parsed !== false && $parsed->format('Y-m-d') === $value;
}

function get_academic_years(mysqli $conn): array
{
    $sql = 'SELECT id, name, start_date, end_date, is_current FROM academic_years WHERE is_deleted = 0 ORDER BY start_date DESC';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Academic years list prepare failed: ' . mysqli_error($conn));
        return [];
    }

    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $years = [];

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $years[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'start_date' => (string) $row['start_date'],
                'end_date' => (string) $row['end_date'],
                'is_current' => ((int) $row['is_current']) === 1,
            ];
        }
    }

    mysqli_stmt_close($stmt);
    return $years;
}

function get_academic_year(mysqli $conn, int $yearId): ?array
{
    $sql = 'SELECT id, name, start_date, end_date, is_current FROM academic_years WHERE id = ? AND is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Academic year lookup prepare failed: ' . mysqli_error($conn));
        return null;
    }

    mysqli_stmt_bind_param($stmt, 'i', $yearId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = $result ? mysqli_fetch_assoc($result) : null;
    mysqli_stmt_close($stmt);

    if (!$row) {
        return null;
    }

    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'start_date' => (string) $row['start_date'],
        'end_date' => (string) $row['end_date'],
        'is_current' => ((int) $row['is_current']) === 1,
    ];
}

function get_current_academic_year(mysqli $conn): ?array
{
    $sql = 'SELECT id, name, start_date, end_date, is_current FROM academic_years WHERE is_current = 1 AND is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Current academic year prepare failed: ' . mysqli_error($conn));
        return null;
    }

    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = $result ? mysqli_fetch_assoc($result) : null;
    mysqli_stmt_close($stmt);

    if (!$row) {
        return null;
    }

    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'start_date' => (string) $row['start_date'],
        'end_date' => (string) $row['end_date'],
        'is_current' => true,
    ];
}

function create_academic_year(mysqli $conn, int $actorUserId, string $name, string $startDate, string $endDate): array
{
    $errors = [];
    $name = normalize_string($name, 50);

    if ($name === '') {
        $errors['name'] = 'Name is required.';
    }
    if (!is_valid_date($startDate)) {
        $errors['start_date'] = 'Start date must be a valid date (YYYY-MM-DD).';
    }
    if (!is_valid_date($endDate)) {
        $errors['end_date'] = 'End date must be a valid date (YYYY-MM-DD).';
    }
    if (empty($errors) && $startDate >= $endDate) {
        $errors['end_date'] = 'End date must be after start date.';
    }

    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $checkSql = 'SELECT id FROM academic_years WHERE name = ? AND is_deleted = 0 LIMIT 1';
    $checkStmt = mysqli_prepare($conn, $checkSql);
    mysqli_stmt_bind_param($checkStmt, 's', $name);
    mysqli_stmt_execute($checkStmt);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
    mysqli_stmt_close($checkStmt);

    if ($exists) {
        return ['success' => false, 'message' => 'An academic year with that name already exists.', 'errors' => ['name' => 'Already exists.']];
    }

    mysqli_begin_transaction($conn);

    $insertSql = 'INSERT INTO academic_years (name, start_date, end_date) VALUES (?, ?, ?)';
    $insertStmt = mysqli_prepare($conn, $insertSql);
    mysqli_stmt_bind_param($insertStmt, 'sss', $name, $startDate, $endDate);
    $ok = mysqli_stmt_execute($insertStmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($insertStmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create academic year failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create academic year.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'ACADEMIC_YEAR_CREATE', 'academic_years', $newId, null, [
        'name' => $name,
        'start_date' => $startDate,
        'end_date' => $endDate,
    ]);

    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create academic year.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Academic year created.', 'data' => ['id' => $newId]];
}

function set_current_academic_year(mysqli $conn, int $actorUserId, int $yearId): array
{
    $year = get_academic_year($conn, $yearId);
    if ($year === null) {
        return ['success' => false, 'message' => 'Academic year not found.'];
    }

    mysqli_begin_transaction($conn);

    $clearStmt = mysqli_prepare($conn, 'UPDATE academic_years SET is_current = 0 WHERE is_current = 1');
    mysqli_stmt_execute($clearStmt);
    mysqli_stmt_close($clearStmt);

    $clearTermsStmt = mysqli_prepare($conn, 'UPDATE terms SET is_current = 0 WHERE is_current = 1');
    mysqli_stmt_execute($clearTermsStmt);
    mysqli_stmt_close($clearTermsStmt);

    $setSql = 'UPDATE academic_years SET is_current = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $setStmt = mysqli_prepare($conn, $setSql);
    mysqli_stmt_bind_param($setStmt, 'i', $yearId);
    $ok = mysqli_stmt_execute($setStmt);
    mysqli_stmt_close($setStmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Set current academic year failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to set current academic year.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'ACADEMIC_YEAR_SET_CURRENT', 'academic_years', $yearId, null, ['is_current' => true]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to set current academic year.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Academic year set as current.'];
}

function delete_academic_year(mysqli $conn, int $actorUserId, int $yearId): array
{
    $year = get_academic_year($conn, $yearId);
    if ($year === null) {
        return ['success' => false, 'message' => 'Academic year not found.'];
    }

    $termsSql = 'SELECT COUNT(*) AS cnt FROM terms WHERE academic_year_id = ? AND is_deleted = 0';
    $termsStmt = mysqli_prepare($conn, $termsSql);
    mysqli_stmt_bind_param($termsStmt, 'i', $yearId);
    mysqli_stmt_execute($termsStmt);
    $count = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($termsStmt))['cnt'] ?? 0);
    mysqli_stmt_close($termsStmt);

    if ($count > 0) {
        return ['success' => false, 'message' => 'Remove or delete this year\'s terms before deleting the year.'];
    }

    mysqli_begin_transaction($conn);

    $deleteSql = 'UPDATE academic_years SET is_deleted = 1, is_current = 0, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $deleteStmt = mysqli_prepare($conn, $deleteSql);
    mysqli_stmt_bind_param($deleteStmt, 'i', $yearId);
    $ok = mysqli_stmt_execute($deleteStmt);
    mysqli_stmt_close($deleteStmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete academic year.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'ACADEMIC_YEAR_DELETE', 'academic_years', $yearId, $year, null);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete academic year.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Academic year deleted.'];
}

function get_terms_for_year(mysqli $conn, int $yearId): array
{
    $sql = 'SELECT id, academic_year_id, name, term_order, start_date, end_date, is_current
            FROM terms WHERE academic_year_id = ? AND is_deleted = 0 ORDER BY term_order ASC';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Terms list prepare failed: ' . mysqli_error($conn));
        return [];
    }

    mysqli_stmt_bind_param($stmt, 'i', $yearId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $terms = [];

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $terms[] = [
                'id' => (int) $row['id'],
                'academic_year_id' => (int) $row['academic_year_id'],
                'name' => (string) $row['name'],
                'term_order' => (int) $row['term_order'],
                'start_date' => (string) $row['start_date'],
                'end_date' => (string) $row['end_date'],
                'is_current' => ((int) $row['is_current']) === 1,
            ];
        }
    }

    mysqli_stmt_close($stmt);
    return $terms;
}

function get_term(mysqli $conn, int $termId): ?array
{
    $sql = 'SELECT id, academic_year_id, name, term_order, start_date, end_date, is_current
            FROM terms WHERE id = ? AND is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Term lookup prepare failed: ' . mysqli_error($conn));
        return null;
    }

    mysqli_stmt_bind_param($stmt, 'i', $termId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = $result ? mysqli_fetch_assoc($result) : null;
    mysqli_stmt_close($stmt);

    if (!$row) {
        return null;
    }

    return [
        'id' => (int) $row['id'],
        'academic_year_id' => (int) $row['academic_year_id'],
        'name' => (string) $row['name'],
        'term_order' => (int) $row['term_order'],
        'start_date' => (string) $row['start_date'],
        'end_date' => (string) $row['end_date'],
        'is_current' => ((int) $row['is_current']) === 1,
    ];
}

function get_current_term(mysqli $conn): ?array
{
    $sql = 'SELECT id, academic_year_id, name, term_order, start_date, end_date, is_current
            FROM terms WHERE is_current = 1 AND is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Current term prepare failed: ' . mysqli_error($conn));
        return null;
    }

    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = $result ? mysqli_fetch_assoc($result) : null;
    mysqli_stmt_close($stmt);

    if (!$row) {
        return null;
    }

    return [
        'id' => (int) $row['id'],
        'academic_year_id' => (int) $row['academic_year_id'],
        'name' => (string) $row['name'],
        'term_order' => (int) $row['term_order'],
        'start_date' => (string) $row['start_date'],
        'end_date' => (string) $row['end_date'],
        'is_current' => true,
    ];
}

function create_term(
    mysqli $conn,
    int $actorUserId,
    int $academicYearId,
    string $name,
    int $termOrder,
    string $startDate,
    string $endDate
): array {
    $errors = [];
    $name = normalize_string($name, 50);

    $year = get_academic_year($conn, $academicYearId);
    if ($year === null) {
        return ['success' => false, 'message' => 'Academic year not found.'];
    }

    if ($name === '') {
        $errors['name'] = 'Name is required.';
    }
    if ($termOrder < 1 || $termOrder > 12) {
        $errors['term_order'] = 'Term order must be between 1 and 12.';
    }
    if (!is_valid_date($startDate)) {
        $errors['start_date'] = 'Start date must be a valid date (YYYY-MM-DD).';
    }
    if (!is_valid_date($endDate)) {
        $errors['end_date'] = 'End date must be a valid date (YYYY-MM-DD).';
    }
    if (empty($errors) && $startDate >= $endDate) {
        $errors['end_date'] = 'End date must be after start date.';
    }
    if (empty($errors) && ($startDate < $year['start_date'] || $endDate > $year['end_date'])) {
        $errors['start_date'] = 'Term dates must fall within the academic year (' . $year['start_date'] . ' to ' . $year['end_date'] . ').';
    }

    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $checkSql = 'SELECT id FROM terms WHERE academic_year_id = ? AND term_order = ? AND is_deleted = 0 LIMIT 1';
    $checkStmt = mysqli_prepare($conn, $checkSql);
    mysqli_stmt_bind_param($checkStmt, 'ii', $academicYearId, $termOrder);
    mysqli_stmt_execute($checkStmt);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
    mysqli_stmt_close($checkStmt);

    if ($exists) {
        return ['success' => false, 'message' => 'A term with that order already exists for this year.', 'errors' => ['term_order' => 'Already exists.']];
    }

    mysqli_begin_transaction($conn);

    $insertSql = 'INSERT INTO terms (academic_year_id, name, term_order, start_date, end_date) VALUES (?, ?, ?, ?, ?)';
    $insertStmt = mysqli_prepare($conn, $insertSql);
    mysqli_stmt_bind_param($insertStmt, 'isiss', $academicYearId, $name, $termOrder, $startDate, $endDate);
    $ok = mysqli_stmt_execute($insertStmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($insertStmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create term failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create term.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'TERM_CREATE', 'terms', $newId, null, [
        'academic_year_id' => $academicYearId,
        'name' => $name,
        'term_order' => $termOrder,
        'start_date' => $startDate,
        'end_date' => $endDate,
    ]);

    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create term.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Term created.', 'data' => ['id' => $newId]];
}

function set_current_term(mysqli $conn, int $actorUserId, int $termId): array
{
    $term = get_term($conn, $termId);
    if ($term === null) {
        return ['success' => false, 'message' => 'Term not found.'];
    }

    mysqli_begin_transaction($conn);

    $clearYearsStmt = mysqli_prepare($conn, 'UPDATE academic_years SET is_current = 0 WHERE is_current = 1');
    mysqli_stmt_execute($clearYearsStmt);
    mysqli_stmt_close($clearYearsStmt);

    $clearTermsStmt = mysqli_prepare($conn, 'UPDATE terms SET is_current = 0 WHERE is_current = 1');
    mysqli_stmt_execute($clearTermsStmt);
    mysqli_stmt_close($clearTermsStmt);

    $setYearSql = 'UPDATE academic_years SET is_current = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $setYearStmt = mysqli_prepare($conn, $setYearSql);
    mysqli_stmt_bind_param($setYearStmt, 'i', $term['academic_year_id']);
    mysqli_stmt_execute($setYearStmt);
    mysqli_stmt_close($setYearStmt);

    $setTermSql = 'UPDATE terms SET is_current = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $setTermStmt = mysqli_prepare($conn, $setTermSql);
    mysqli_stmt_bind_param($setTermStmt, 'i', $termId);
    $ok = mysqli_stmt_execute($setTermStmt);
    mysqli_stmt_close($setTermStmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Set current term failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to set current term.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'TERM_SET_CURRENT', 'terms', $termId, null, ['is_current' => true]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to set current term.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Term set as current.'];
}

function delete_term(mysqli $conn, int $actorUserId, int $termId): array
{
    $term = get_term($conn, $termId);
    if ($term === null) {
        return ['success' => false, 'message' => 'Term not found.'];
    }

    mysqli_begin_transaction($conn);

    $deleteSql = 'UPDATE terms SET is_deleted = 1, is_current = 0, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $deleteStmt = mysqli_prepare($conn, $deleteSql);
    mysqli_stmt_bind_param($deleteStmt, 'i', $termId);
    $ok = mysqli_stmt_execute($deleteStmt);
    mysqli_stmt_close($deleteStmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete term.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'TERM_DELETE', 'terms', $termId, $term, null);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete term.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Term deleted.'];
}
