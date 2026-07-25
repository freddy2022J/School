<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/marks_service.php';

const MARK_IMPORT_STATUSES = ['previewed', 'partial', 'completed', 'rolled_back'];

// CSV only -- .xlsx would need a Composer OOP library, which conflicts with
// this codebase's pure-procedural, no-framework constraint.

function mark_import_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'exam_subject_id' => (int) $row['exam_subject_id'],
        'original_name' => $row['original_name'],
        'total_rows' => (int) $row['total_rows'],
        'success_rows' => (int) $row['success_rows'],
        'failed_rows' => (int) $row['failed_rows'],
        'status' => (string) $row['status'],
        'imported_by' => isset($row['imported_by']) ? (int) $row['imported_by'] : null,
        'imported_by_name' => $row['imported_by_name'] ?? null,
        'created_at' => (string) $row['created_at'],
    ];
}

// ============================================================
// Template
// ============================================================

function build_marks_csv_template_rows(mysqli $conn, int $examSubjectId): array
{
    $grid = get_mark_entry_grid($conn, $examSubjectId);

    $rows = [['admission_number', 'full_name', 'marks_obtained', 'is_absent', 'remarks']];
    foreach ($grid as $row) {
        $rows[] = [
            $row['admission_number'],
            $row['full_name'],
            $row['marks_obtained'] ?? '',
            $row['is_absent'] ? '1' : '0',
            $row['remarks'] ?? '',
        ];
    }

    return $rows;
}

// ============================================================
// Parse
// ============================================================

function parse_marks_csv(string $rawContent): array
{
    $rawContent = preg_replace('/^\xEF\xBB\xBF/', '', $rawContent); // strip UTF-8 BOM if present
    $lines = preg_split('/\r\n|\r|\n/', trim((string) $rawContent));
    if (empty($lines)) {
        return [];
    }

    $header = array_map(function ($h) {
        return strtolower(trim((string) $h));
    }, str_getcsv(array_shift($lines)));

    $rows = [];
    foreach ($lines as $line) {
        if (trim($line) === '') {
            continue;
        }
        $values = str_getcsv($line);
        $row = [];
        foreach ($header as $i => $key) {
            $row[$key] = $values[$i] ?? '';
        }
        $rows[] = $row;
    }

    return $rows;
}

// ============================================================
// Validate (dry-run, never writes)
// ============================================================

// Students are resolved ONLY by admission_number -- full_name is
// decorative/ignored, since names are free-text and admission_number is
// the roster's actual unique identifier.
function validate_marks_import_rows(mysqli $conn, int $examSubjectId, array $rows): array
{
    $detail = get_exam_subject_detail($conn, $examSubjectId);
    if ($detail === null) {
        return [];
    }

    $roster = get_exam_class_roster($conn, $detail['class_id'], $detail['academic_year_id']);
    $byAdmission = [];
    foreach ($roster as $student) {
        $byAdmission[strtolower(trim((string) $student['admission_number']))] = $student;
    }

    $seenAdmissions = [];
    $results = [];
    $rowNumber = 1;
    foreach ($rows as $row) {
        $rowNumber++;
        $admission = trim((string) ($row['admission_number'] ?? ''));
        $admissionKey = strtolower($admission);

        $entry = [
            'row_number' => $rowNumber,
            'admission_number' => $admission,
            'student_id' => null,
            'marks_obtained' => null,
            'is_absent' => false,
            'remarks' => normalize_string((string) ($row['remarks'] ?? ''), 255) ?: null,
            'status' => 'error',
            'error_message' => '',
        ];

        if ($admission === '') {
            $entry['error_message'] = 'Missing admission number.';
            $results[] = $entry;
            continue;
        }

        if (isset($seenAdmissions[$admissionKey])) {
            $entry['status'] = 'duplicate';
            $entry['error_message'] = 'Duplicate admission number in this file.';
            $results[] = $entry;
            continue;
        }
        $seenAdmissions[$admissionKey] = true;

        if (!isset($byAdmission[$admissionKey])) {
            $entry['error_message'] = 'Admission number not found in this class.';
            $results[] = $entry;
            continue;
        }

        $student = $byAdmission[$admissionKey];
        $entry['student_id'] = $student['student_id'];

        $isAbsent = in_array(strtolower(trim((string) ($row['is_absent'] ?? ''))), ['1', 'true', 'yes', 'abs'], true);
        $entry['is_absent'] = $isAbsent;

        $marksRaw = trim((string) ($row['marks_obtained'] ?? ''));
        if (!$isAbsent) {
            if ($marksRaw === '') {
                $entry['error_message'] = 'Marks obtained is required (or mark the student absent).';
                $results[] = $entry;
                continue;
            }
            if (!is_numeric($marksRaw)) {
                $entry['error_message'] = 'Marks must be a number.';
                $results[] = $entry;
                continue;
            }
            $marks = (float) $marksRaw;
            if ($marks < 0) {
                $entry['error_message'] = 'Marks cannot be negative.';
                $results[] = $entry;
                continue;
            }
            if ($marks > $detail['max_marks']) {
                $entry['error_message'] = 'Marks cannot exceed the maximum of ' . $detail['max_marks'] . '.';
                $results[] = $entry;
                continue;
            }
            $entry['marks_obtained'] = $marks;
        }

        $entry['status'] = 'success';
        $results[] = $entry;
    }

    return $results;
}

// ============================================================
// Commit (partial import -- writes only validated rows)
// ============================================================

function commit_marks_import(mysqli $conn, int $actorUserId, int $examSubjectId, array $validatedRows, string $originalName): array
{
    $detail = get_exam_subject_detail($conn, $examSubjectId);
    if ($detail === null) {
        return ['success' => false, 'message' => 'Exam subject not found.'];
    }
    if (!marks_user_can_access_exam_subject($conn, $actorUserId, $examSubjectId)) {
        return ['success' => false, 'message' => 'You do not have access to import marks for this subject.'];
    }
    if ($detail['is_locked']) {
        return ['success' => false, 'message' => 'Marks are locked and cannot be imported. Ask a DOS to unlock this subject first.'];
    }

    $totalRows = count($validatedRows);
    $successRows = 0;
    $failedRows = 0;

    mysqli_begin_transaction($conn);

    ensure_mark_submission_draft($conn, $actorUserId, $examSubjectId);

    $importStmt = mysqli_prepare($conn, "INSERT INTO mark_imports (exam_subject_id, original_name, total_rows, success_rows, failed_rows, status, imported_by, academic_year_id, term_id) VALUES (?, ?, 0, 0, 0, 'previewed', ?, ?, ?)");
    mysqli_stmt_bind_param($importStmt, 'isiii', $examSubjectId, $originalName, $actorUserId, $detail['academic_year_id'], $detail['term_id']);
    $ok = mysqli_stmt_execute($importStmt);
    $importId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($importStmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create mark import failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to start import.'];
    }

    $selectStmt = mysqli_prepare($conn, 'SELECT * FROM mark_entries WHERE exam_subject_id = ? AND student_id = ? LIMIT 1');
    $insertStmt = mysqli_prepare($conn, 'INSERT INTO mark_entries (exam_subject_id, student_id, marks_obtained, is_absent, remarks, academic_year_id, term_id, status, created_by)
        VALUES (?, ?, ?, ?, ?, ?, ?, \'draft\', ?)');
    $updateStmt = mysqli_prepare($conn, 'UPDATE mark_entries SET marks_obtained = ?, is_absent = ?, remarks = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    $historyStmt = mysqli_prepare($conn, 'INSERT INTO mark_entry_history (mark_entry_id, old_marks, new_marks, old_is_absent, new_is_absent, reason, changed_by) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $logStmt = mysqli_prepare($conn, 'INSERT INTO mark_import_logs (mark_import_id, row_number, admission_number, status, error_message, mark_entry_id, previous_marks_obtained, previous_is_absent) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');

    $nullEntryId = null;
    $nullPrevMarks = null;
    $nullPrevAbsent = null;

    foreach ($validatedRows as $row) {
        if (($row['status'] ?? '') !== 'success') {
            $failedRows++;
            $errMsg = (string) ($row['error_message'] ?? 'Invalid row.');
            mysqli_stmt_bind_param($logStmt, 'iisssidi', $importId, $row['row_number'], $row['admission_number'], $row['status'], $errMsg, $nullEntryId, $nullPrevMarks, $nullPrevAbsent);
            mysqli_stmt_execute($logStmt);
            continue;
        }

        $studentId = (int) $row['student_id'];
        mysqli_stmt_bind_param($selectStmt, 'ii', $examSubjectId, $studentId);
        mysqli_stmt_execute($selectStmt);
        $existing = mysqli_fetch_assoc(mysqli_stmt_get_result($selectStmt));

        $prevMarks = null;
        $prevAbsent = null;
        $entryId = null;
        $writeOk = false;
        $isAbsentInt = $row['is_absent'] ? 1 : 0;

        if ($existing === null) {
            mysqli_stmt_bind_param(
                $insertStmt,
                'iidisiii',
                $examSubjectId,
                $studentId,
                $row['marks_obtained'],
                $isAbsentInt,
                $row['remarks'],
                $detail['academic_year_id'],
                $detail['term_id'],
                $actorUserId
            );
            $writeOk = mysqli_stmt_execute($insertStmt);
            $entryId = (int) mysqli_insert_id($conn);
            // previous_* stay NULL -- this row did not exist before the import (pure create).
        } else {
            $prevMarks = $existing['marks_obtained'] !== null ? (float) $existing['marks_obtained'] : null;
            $prevAbsent = (int) $existing['is_absent'];
            $entryId = (int) $existing['id'];

            mysqli_stmt_bind_param($updateStmt, 'disi', $row['marks_obtained'], $isAbsentInt, $row['remarks'], $entryId);
            $writeOk = mysqli_stmt_execute($updateStmt);

            if ($writeOk && (($prevMarks !== $row['marks_obtained']) || ($prevAbsent !== $isAbsentInt))) {
                $reason = 'Marks updated via CSV import.';
                mysqli_stmt_bind_param($historyStmt, 'iddiisi', $entryId, $prevMarks, $row['marks_obtained'], $prevAbsent, $isAbsentInt, $reason, $actorUserId);
                mysqli_stmt_execute($historyStmt);
            }
        }

        if ($writeOk) {
            $successRows++;
            $status = 'success';
            $errMsg = null;
        } else {
            $failedRows++;
            $status = 'error';
            $errMsg = 'Database write failed.';
            $entryId = null;
        }

        mysqli_stmt_bind_param($logStmt, 'iisssidi', $importId, $row['row_number'], $row['admission_number'], $status, $errMsg, $entryId, $prevMarks, $prevAbsent);
        mysqli_stmt_execute($logStmt);
    }

    mysqli_stmt_close($selectStmt);
    mysqli_stmt_close($insertStmt);
    mysqli_stmt_close($updateStmt);
    mysqli_stmt_close($historyStmt);
    mysqli_stmt_close($logStmt);

    $finalStatus = $failedRows === 0 ? 'completed' : ($successRows > 0 ? 'partial' : 'completed');
    $updateImportStmt = mysqli_prepare($conn, 'UPDATE mark_imports SET total_rows = ?, success_rows = ?, failed_rows = ?, status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($updateImportStmt, 'iiisi', $totalRows, $successRows, $failedRows, $finalStatus, $importId);
    mysqli_stmt_execute($updateImportStmt);
    mysqli_stmt_close($updateImportStmt);

    $auditOk = insert_audit_log($conn, $actorUserId, 'MARKS_IMPORT', 'mark_imports', $importId, null, ['exam_subject_id' => $examSubjectId, 'success_rows' => $successRows, 'failed_rows' => $failedRows]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to complete import.'];
    }

    mysqli_commit($conn);
    return [
        'success' => true,
        'message' => "Import complete: $successRows succeeded, $failedRows failed.",
        'data' => ['id' => $importId, 'success_rows' => $successRows, 'failed_rows' => $failedRows],
    ];
}

// ============================================================
// History / rollback
// ============================================================

function get_mark_imports(mysqli $conn, int $examSubjectId): array
{
    $sql = 'SELECT i.*, u.full_name AS imported_by_name
            FROM mark_imports i
            LEFT JOIN users u ON u.id = i.imported_by
            WHERE i.exam_subject_id = ?
            ORDER BY i.created_at DESC';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $examSubjectId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = mark_import_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_mark_import_logs(mysqli $conn, int $importId): array
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM mark_import_logs WHERE mark_import_id = ? ORDER BY row_number ASC');
    mysqli_stmt_bind_param($stmt, 'i', $importId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = [
                'id' => (int) $row['id'],
                'row_number' => (int) $row['row_number'],
                'admission_number' => $row['admission_number'],
                'status' => (string) $row['status'],
                'error_message' => $row['error_message'],
                'mark_entry_id' => isset($row['mark_entry_id']) ? (int) $row['mark_entry_id'] : null,
                'previous_marks_obtained' => isset($row['previous_marks_obtained']) && $row['previous_marks_obtained'] !== null ? (float) $row['previous_marks_obtained'] : null,
                'previous_is_absent' => $row['previous_is_absent'] !== null ? ((int) $row['previous_is_absent']) === 1 : null,
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

// Restores each touched mark_entries row to its pre-import snapshot, or
// deletes it entirely if the import created it fresh (NULL
// previous_is_absent is the sentinel for "did not exist before").
function rollback_marks_import(mysqli $conn, int $actorUserId, int $importId): array
{
    $importStmt = mysqli_prepare($conn, 'SELECT * FROM mark_imports WHERE id = ? LIMIT 1');
    mysqli_stmt_bind_param($importStmt, 'i', $importId);
    mysqli_stmt_execute($importStmt);
    $import = mysqli_fetch_assoc(mysqli_stmt_get_result($importStmt));
    mysqli_stmt_close($importStmt);

    if ($import === null) {
        return ['success' => false, 'message' => 'Import not found.'];
    }
    if ($import['status'] === 'rolled_back') {
        return ['success' => false, 'message' => 'This import has already been rolled back.'];
    }

    $logs = get_mark_import_logs($conn, $importId);

    mysqli_begin_transaction($conn);

    $restoreStmt = mysqli_prepare($conn, 'UPDATE mark_entries SET marks_obtained = ?, is_absent = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    $deleteStmt = mysqli_prepare($conn, 'DELETE FROM mark_entries WHERE id = ?');

    foreach ($logs as $log) {
        if ($log['status'] !== 'success' || $log['mark_entry_id'] === null) {
            continue;
        }

        if ($log['previous_is_absent'] === null) {
            mysqli_stmt_bind_param($deleteStmt, 'i', $log['mark_entry_id']);
            mysqli_stmt_execute($deleteStmt);
        } else {
            $prevAbsentInt = $log['previous_is_absent'] ? 1 : 0;
            mysqli_stmt_bind_param($restoreStmt, 'dii', $log['previous_marks_obtained'], $prevAbsentInt, $log['mark_entry_id']);
            mysqli_stmt_execute($restoreStmt);
        }
    }
    mysqli_stmt_close($restoreStmt);
    mysqli_stmt_close($deleteStmt);

    $updateStmt = mysqli_prepare($conn, "UPDATE mark_imports SET status = 'rolled_back', updated_at = CURRENT_TIMESTAMP WHERE id = ?");
    mysqli_stmt_bind_param($updateStmt, 'i', $importId);
    $ok = mysqli_stmt_execute($updateStmt);
    mysqli_stmt_close($updateStmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to roll back import.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'MARKS_IMPORT_ROLLBACK', 'mark_imports', $importId, ['status' => $import['status']], ['status' => 'rolled_back']);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to roll back import.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Import rolled back.'];
}
