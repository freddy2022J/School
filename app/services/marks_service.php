<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/exam_service.php';
require_once __DIR__ . '/academic_service.php';
require_once __DIR__ . '/attendance_service.php';

const MARK_SUBMISSION_STATUSES = ['draft', 'submitted', 'hod_approved', 'rejected', 'correction_requested', 'dos_approved', 'locked'];
const MARK_SUBMISSION_EDITABLE_STATUSES = ['draft', 'rejected', 'correction_requested'];
const MARK_SUBMISSION_LOCKED_STATUSES = ['dos_approved', 'locked'];

// ============================================================
// Row normalizers
// ============================================================

function mark_entry_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'exam_subject_id' => (int) $row['exam_subject_id'],
        'student_id' => (int) $row['student_id'],
        'marks_obtained' => isset($row['marks_obtained']) && $row['marks_obtained'] !== null ? (float) $row['marks_obtained'] : null,
        'is_absent' => ((int) $row['is_absent']) === 1,
        'remarks' => $row['remarks'],
        'is_locked' => ((int) $row['is_locked']) === 1,
        'academic_year_id' => (int) $row['academic_year_id'],
        'term_id' => (int) $row['term_id'],
        'status' => (string) $row['status'],
        'created_by' => isset($row['created_by']) ? (int) $row['created_by'] : null,
        'created_at' => (string) $row['created_at'],
        'updated_at' => (string) $row['updated_at'],
    ];
}

function mark_entry_history_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'mark_entry_id' => (int) $row['mark_entry_id'],
        'old_marks' => isset($row['old_marks']) && $row['old_marks'] !== null ? (float) $row['old_marks'] : null,
        'new_marks' => isset($row['new_marks']) && $row['new_marks'] !== null ? (float) $row['new_marks'] : null,
        'old_is_absent' => ((int) $row['old_is_absent']) === 1,
        'new_is_absent' => ((int) $row['new_is_absent']) === 1,
        'reason' => $row['reason'],
        'changed_by' => isset($row['changed_by']) ? (int) $row['changed_by'] : null,
        'changed_by_name' => $row['changed_by_name'] ?? null,
        'created_at' => (string) $row['created_at'],
    ];
}

// ============================================================
// Exam subject context (anchor lookup shared by marks/workflow/results)
// ============================================================

function exam_subject_context_select_sql(): string
{
    return "SELECT es.id, es.exam_id, es.class_subject_id, es.duration_minutes, es.max_marks, es.passing_marks, es.instructions,
                ex.name AS exam_name, ex.academic_year_id, ex.term_id, ex.status AS exam_status,
                et.name AS exam_type_name, et.code AS exam_type_code,
                cs.class_id, cs.subject_id, cs.teacher_user_id,
                c.name AS class_name, sub.name AS subject_name, sub.education_level, u.full_name AS teacher_name,
                ms.id AS submission_id, ms.status AS submission_status, ms.hod_comments, ms.dos_comments,
                ms.submitted_at, ms.hod_reviewed_at, ms.dos_reviewed_at
            FROM exam_subjects es
            JOIN exams ex ON ex.id = es.exam_id
            JOIN exam_types et ON et.id = ex.exam_type_id
            JOIN class_subjects cs ON cs.id = es.class_subject_id
            JOIN classes c ON c.id = cs.class_id
            JOIN subjects sub ON sub.id = cs.subject_id
            LEFT JOIN users u ON u.id = cs.teacher_user_id
            LEFT JOIN mark_submissions ms ON ms.exam_subject_id = es.id";
}

function exam_subject_context_row_to_array(array $row): array
{
    $submissionStatus = (string) ($row['submission_status'] ?? 'draft');

    return [
        'id' => (int) $row['id'],
        'exam_id' => (int) $row['exam_id'],
        'exam_name' => (string) $row['exam_name'],
        'exam_type_name' => (string) $row['exam_type_name'],
        'exam_type_code' => (string) $row['exam_type_code'],
        'exam_status' => (string) $row['exam_status'],
        'academic_year_id' => (int) $row['academic_year_id'],
        'term_id' => (int) $row['term_id'],
        'class_subject_id' => (int) $row['class_subject_id'],
        'class_id' => (int) $row['class_id'],
        'class_name' => (string) $row['class_name'],
        'subject_id' => (int) $row['subject_id'],
        'subject_name' => (string) $row['subject_name'],
        'education_level' => (string) $row['education_level'],
        'teacher_user_id' => isset($row['teacher_user_id']) ? (int) $row['teacher_user_id'] : null,
        'teacher_name' => $row['teacher_name'] ?? null,
        'duration_minutes' => (int) $row['duration_minutes'],
        'max_marks' => (float) $row['max_marks'],
        'passing_marks' => isset($row['passing_marks']) && $row['passing_marks'] !== null ? (float) $row['passing_marks'] : null,
        'instructions' => $row['instructions'],
        'submission_id' => isset($row['submission_id']) ? (int) $row['submission_id'] : null,
        'submission_status' => $submissionStatus,
        'hod_comments' => $row['hod_comments'] ?? null,
        'dos_comments' => $row['dos_comments'] ?? null,
        'submitted_at' => $row['submitted_at'] ?? null,
        'hod_reviewed_at' => $row['hod_reviewed_at'] ?? null,
        'dos_reviewed_at' => $row['dos_reviewed_at'] ?? null,
        'is_locked' => in_array($submissionStatus, MARK_SUBMISSION_LOCKED_STATUSES, true),
        'is_editable' => in_array($submissionStatus, MARK_SUBMISSION_EDITABLE_STATUSES, true),
    ];
}

function get_exam_subject_detail(mysqli $conn, int $examSubjectId): ?array
{
    $sql = exam_subject_context_select_sql() . ' WHERE es.id = ? AND es.is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $examSubjectId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? exam_subject_context_row_to_array($row) : null;
}

// ============================================================
// Ownership / scoping
// ============================================================

function marks_user_sees_all(mysqli $conn, int $userId): bool
{
    return user_has_permission($conn, $userId, 'marks.approve') || user_has_permission($conn, $userId, 'results.generate');
}

function marks_user_can_access_exam_subject(mysqli $conn, int $userId, int $examSubjectId): bool
{
    if (marks_user_sees_all($conn, $userId)) {
        return true;
    }

    $detail = get_exam_subject_detail($conn, $examSubjectId);
    if ($detail === null) {
        return false;
    }

    return teacher_teaches_class_subject_for_exam($conn, $userId, $detail['class_subject_id']);
}

function get_teachable_exam_subjects_for_marks(mysqli $conn, int $userId): array
{
    $classSubjectIds = get_teacher_class_subject_ids($conn, $userId);

    return $classSubjectIds;
}

// ============================================================
// Marks entry candidates (picker)
// ============================================================

function build_marks_candidate_where(array $filters): array
{
    $where = ['es.is_deleted = 0', 'ex.is_deleted = 0'];
    $params = [];
    $types = '';

    $academicYearId = (int) ($filters['academic_year_id'] ?? 0);
    if ($academicYearId > 0) {
        $where[] = 'ex.academic_year_id = ?';
        $params[] = $academicYearId;
        $types .= 'i';
    }

    $termId = (int) ($filters['term_id'] ?? 0);
    if ($termId > 0) {
        $where[] = 'ex.term_id = ?';
        $params[] = $termId;
        $types .= 'i';
    }

    $examId = (int) ($filters['exam_id'] ?? 0);
    if ($examId > 0) {
        $where[] = 'es.exam_id = ?';
        $params[] = $examId;
        $types .= 'i';
    }

    $status = (string) ($filters['status'] ?? '');
    if ($status !== '' && in_array($status, MARK_SUBMISSION_STATUSES, true)) {
        if ($status === 'draft') {
            $where[] = "(ms.status IS NULL OR ms.status = 'draft')";
        } else {
            $where[] = 'ms.status = ?';
            $params[] = $status;
            $types .= 's';
        }
    }

    $search = trim((string) ($filters['search'] ?? ''));
    if ($search !== '') {
        $where[] = '(c.name LIKE ? OR sub.name LIKE ? OR ex.name LIKE ?)';
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $types .= 'sss';
    }

    if (!empty($filters['class_subject_ids']) && is_array($filters['class_subject_ids'])) {
        $ids = array_values(array_unique(array_map('intval', $filters['class_subject_ids'])));
        if (empty($ids)) {
            $where[] = '1 = 0';
        } else {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $where[] = "es.class_subject_id IN ($placeholders)";
            foreach ($ids as $csId) {
                $params[] = $csId;
                $types .= 'i';
            }
        }
    }

    return [implode(' AND ', $where), $params, $types];
}

function get_marks_entry_candidates(mysqli $conn, array $filters, int $page = 1, int $perPage = 20): array
{
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    [$whereSql, $params, $types] = build_marks_candidate_where($filters);

    $baseSql = exam_subject_context_select_sql() . " WHERE $whereSql";

    $countSql = "SELECT COUNT(*) AS cnt FROM ($baseSql) t";
    $countStmt = mysqli_prepare($conn, $countSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $listSql = $baseSql . " ORDER BY ex.start_date DESC, c.display_order ASC, sub.name ASC LIMIT $perPage OFFSET $offset";
    $listStmt = mysqli_prepare($conn, $listSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($listStmt, $types, ...$params);
    }
    mysqli_stmt_execute($listStmt);
    $result = mysqli_stmt_get_result($listStmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $item = exam_subject_context_row_to_array($row);
            $item['entered_count'] = count_entered_marks($conn, $item['id']);
            $item['roster_count'] = count_exam_subject_roster($conn, $item['id']);
            $items[] = $item;
        }
    }
    mysqli_stmt_close($listStmt);

    return [
        'items' => $items,
        'total' => $total,
        'page' => $page,
        'per_page' => $perPage,
        'total_pages' => (int) ceil($total / max(1, $perPage)),
    ];
}

function count_entered_marks(mysqli $conn, int $examSubjectId): int
{
    $stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS cnt FROM mark_entries WHERE exam_subject_id = ? AND (marks_obtained IS NOT NULL OR is_absent = 1)");
    mysqli_stmt_bind_param($stmt, 'i', $examSubjectId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return (int) ($row['cnt'] ?? 0);
}

function count_exam_subject_roster(mysqli $conn, int $examSubjectId): int
{
    $detail = get_exam_subject_detail($conn, $examSubjectId);
    if ($detail === null) {
        return 0;
    }

    return count(get_exam_class_roster($conn, $detail['class_id'], $detail['academic_year_id']));
}

// ============================================================
// Marks entry grid
// ============================================================

function get_mark_entry_grid(mysqli $conn, int $examSubjectId): array
{
    $detail = get_exam_subject_detail($conn, $examSubjectId);
    if ($detail === null) {
        return [];
    }

    $roster = get_exam_class_roster($conn, $detail['class_id'], $detail['academic_year_id']);

    $stmt = mysqli_prepare($conn, 'SELECT * FROM mark_entries WHERE exam_subject_id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $examSubjectId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $existingByStudent = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $existingByStudent[(int) $row['student_id']] = mark_entry_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    $grid = [];
    foreach ($roster as $student) {
        $entry = $existingByStudent[$student['student_id']] ?? null;
        $grid[] = [
            'student_id' => $student['student_id'],
            'admission_number' => $student['admission_number'],
            'full_name' => $student['full_name'],
            'gender' => $student['gender'],
            'photo_path' => $student['photo_path'],
            'mark_entry_id' => $entry['id'] ?? null,
            'marks_obtained' => $entry['marks_obtained'] ?? null,
            'is_absent' => $entry['is_absent'] ?? false,
            'remarks' => $entry['remarks'] ?? null,
            'status' => $entry['status'] ?? 'draft',
        ];
    }

    return $grid;
}

function ensure_mark_submission_draft(mysqli $conn, int $actorUserId, int $examSubjectId): array
{
    $stmt = mysqli_prepare($conn, 'SELECT id FROM mark_submissions WHERE exam_subject_id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $examSubjectId);
    mysqli_stmt_execute($stmt);
    $existing = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if ($existing !== null) {
        return ['success' => true, 'message' => 'Draft already exists.', 'data' => ['id' => (int) $existing['id']]];
    }

    $detail = get_exam_subject_detail($conn, $examSubjectId);
    if ($detail === null) {
        return ['success' => false, 'message' => 'Exam subject not found.'];
    }

    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, 'INSERT INTO mark_submissions (exam_subject_id, status, academic_year_id, term_id, created_by) VALUES (?, \'draft\', ?, ?, ?)');
    mysqli_stmt_bind_param($stmt, 'iiii', $examSubjectId, $detail['academic_year_id'], $detail['term_id'], $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Ensure mark submission draft failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to start mark entry for this subject.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Draft started.', 'data' => ['id' => $newId]];
}

// Bulk validate + upsert. All-or-nothing: if any row fails validation,
// nothing is written -- matches create_exam()'s "half-saved exam is worse
// than a full failure" reasoning, and avoids a teacher having to guess
// which of 40 students silently failed to save.
function save_mark_entries(mysqli $conn, int $actorUserId, int $examSubjectId, array $rows): array
{
    $detail = get_exam_subject_detail($conn, $examSubjectId);
    if ($detail === null) {
        return ['success' => false, 'message' => 'Exam subject not found.'];
    }
    // Enforced here, not just by the calling page -- a teacher must never
    // be able to change marks another teacher entered for a class/subject
    // they are not assigned to, regardless of caller.
    if (!marks_user_can_access_exam_subject($conn, $actorUserId, $examSubjectId)) {
        return ['success' => false, 'message' => 'You do not have access to enter marks for this subject.'];
    }
    if ($detail['is_locked']) {
        return ['success' => false, 'message' => 'Marks are locked and cannot be edited. Ask a DOS to unlock this subject first.'];
    }
    if ($detail['submission_status'] !== 'draft' && !in_array($detail['submission_status'], MARK_SUBMISSION_EDITABLE_STATUSES, true)) {
        return ['success' => false, 'message' => 'This submission is not currently editable.'];
    }

    $rosterIds = array_column(get_exam_class_roster($conn, $detail['class_id'], $detail['academic_year_id']), 'student_id');
    $maxMarks = $detail['max_marks'];

    $clean = [];
    foreach ($rows as $row) {
        $studentId = (int) ($row['student_id'] ?? 0);
        if ($studentId <= 0 || !in_array($studentId, $rosterIds, true)) {
            continue;
        }

        $isAbsent = !empty($row['is_absent']);
        $marksRaw = $row['marks_obtained'] ?? '';
        $marksObtained = null;
        if (!$isAbsent && $marksRaw !== '' && $marksRaw !== null) {
            $marksObtained = (float) $marksRaw;
            if ($marksObtained < 0) {
                return ['success' => false, 'message' => "Marks cannot be negative (student ID $studentId).", 'errors' => ['marks' => 'Negative value.']];
            }
            if ($marksObtained > $maxMarks) {
                return ['success' => false, 'message' => "Marks cannot exceed the maximum of $maxMarks (student ID $studentId).", 'errors' => ['marks' => 'Exceeds maximum.']];
            }
        }

        $clean[] = [
            'student_id' => $studentId,
            'marks_obtained' => $marksObtained,
            'is_absent' => $isAbsent ? 1 : 0,
            'remarks' => normalize_string((string) ($row['remarks'] ?? ''), 255) ?: null,
        ];
    }

    if (empty($clean)) {
        return ['success' => false, 'message' => 'No valid rows to save.'];
    }

    mysqli_begin_transaction($conn);

    ensure_mark_submission_draft($conn, $actorUserId, $examSubjectId);

    $selectStmt = mysqli_prepare($conn, 'SELECT * FROM mark_entries WHERE exam_subject_id = ? AND student_id = ? LIMIT 1');
    $insertStmt = mysqli_prepare($conn, 'INSERT INTO mark_entries (exam_subject_id, student_id, marks_obtained, is_absent, remarks, academic_year_id, term_id, status, created_by)
        VALUES (?, ?, ?, ?, ?, ?, ?, \'draft\', ?)');
    $updateStmt = mysqli_prepare($conn, 'UPDATE mark_entries SET marks_obtained = ?, is_absent = ?, remarks = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    $historyStmt = mysqli_prepare($conn, 'INSERT INTO mark_entry_history (mark_entry_id, old_marks, new_marks, old_is_absent, new_is_absent, reason, changed_by) VALUES (?, ?, ?, ?, ?, ?, ?)');

    $changedCount = 0;
    $historyReason = 'Marks updated during entry.';
    foreach ($clean as $row) {
        mysqli_stmt_bind_param($selectStmt, 'ii', $examSubjectId, $row['student_id']);
        mysqli_stmt_execute($selectStmt);
        $existing = mysqli_fetch_assoc(mysqli_stmt_get_result($selectStmt));

        if ($existing === null) {
            mysqli_stmt_bind_param(
                $insertStmt,
                'iidisiii',
                $examSubjectId,
                $row['student_id'],
                $row['marks_obtained'],
                $row['is_absent'],
                $row['remarks'],
                $detail['academic_year_id'],
                $detail['term_id'],
                $actorUserId
            );
            $ok = mysqli_stmt_execute($insertStmt);
            if ($ok) {
                $changedCount++;
            }
        } else {
            $oldMarks = $existing['marks_obtained'] !== null ? (float) $existing['marks_obtained'] : null;
            $oldAbsent = (int) $existing['is_absent'];
            $changed = ($oldMarks !== $row['marks_obtained']) || ($oldAbsent !== $row['is_absent']);

            mysqli_stmt_bind_param($updateStmt, 'disi', $row['marks_obtained'], $row['is_absent'], $row['remarks'], $existing['id']);
            $ok = mysqli_stmt_execute($updateStmt);

            if ($ok && $changed) {
                $entryId = (int) $existing['id'];
                mysqli_stmt_bind_param($historyStmt, 'iddiisi', $entryId, $oldMarks, $row['marks_obtained'], $oldAbsent, $row['is_absent'], $historyReason, $actorUserId);
                mysqli_stmt_execute($historyStmt);
                $changedCount++;
            }
        }

        if (!$ok) {
            mysqli_stmt_close($selectStmt);
            mysqli_stmt_close($insertStmt);
            mysqli_stmt_close($updateStmt);
            mysqli_stmt_close($historyStmt);
            mysqli_rollback($conn);
            log_app_error('Save mark entries failed: ' . mysqli_error($conn));
            return ['success' => false, 'message' => 'Unable to save one or more marks.'];
        }
    }
    mysqli_stmt_close($selectStmt);
    mysqli_stmt_close($insertStmt);
    mysqli_stmt_close($updateStmt);
    mysqli_stmt_close($historyStmt);

    // Editing marks on a returned submission pulls it back into draft --
    // both a full rejection and a lighter correction request are "the
    // teacher is now expected to act," so both auto-revert the same way.
    if (in_array($detail['submission_status'], ['rejected', 'correction_requested'], true)) {
        $revertStmt = mysqli_prepare($conn, "UPDATE mark_submissions SET status = 'draft', updated_at = CURRENT_TIMESTAMP WHERE exam_subject_id = ? AND status IN ('rejected', 'correction_requested')");
        mysqli_stmt_bind_param($revertStmt, 'i', $examSubjectId);
        mysqli_stmt_execute($revertStmt);
        mysqli_stmt_close($revertStmt);
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'MARKS_SAVE', 'mark_entries', $examSubjectId, null, ['exam_subject_id' => $examSubjectId, 'rows_changed' => $changedCount]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to save marks.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => "Marks saved ($changedCount row(s) updated)."];
}

function submit_marks_for_review(mysqli $conn, int $actorUserId, int $examSubjectId): array
{
    $detail = get_exam_subject_detail($conn, $examSubjectId);
    if ($detail === null) {
        return ['success' => false, 'message' => 'Exam subject not found.'];
    }
    if (!marks_user_can_access_exam_subject($conn, $actorUserId, $examSubjectId)) {
        return ['success' => false, 'message' => 'You do not have access to submit marks for this subject.'];
    }
    if (!in_array($detail['submission_status'], ['draft', 'rejected', 'correction_requested'], true)) {
        return ['success' => false, 'message' => 'This submission has already been submitted or approved.'];
    }

    $entered = count_entered_marks($conn, $examSubjectId);
    if ($entered === 0) {
        return ['success' => false, 'message' => 'Enter at least one mark before submitting for review.'];
    }

    mysqli_begin_transaction($conn);

    ensure_mark_submission_draft($conn, $actorUserId, $examSubjectId);

    $stmt = mysqli_prepare($conn, "UPDATE mark_submissions SET status = 'submitted', submitted_by = ?, submitted_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE exam_subject_id = ?");
    mysqli_stmt_bind_param($stmt, 'ii', $actorUserId, $examSubjectId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if ($ok) {
        $markStmt = mysqli_prepare($conn, "UPDATE mark_entries SET status = 'submitted', updated_at = CURRENT_TIMESTAMP WHERE exam_subject_id = ?");
        mysqli_stmt_bind_param($markStmt, 'i', $examSubjectId);
        mysqli_stmt_execute($markStmt);
        mysqli_stmt_close($markStmt);
    }

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Submit marks for review failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to submit marks for review.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'MARKS_SUBMIT', 'mark_submissions', $detail['submission_id'], ['status' => $detail['submission_status']], ['status' => 'submitted']);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to submit marks for review.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Marks submitted for HOD review.'];
}

function get_mark_entry_history(mysqli $conn, int $markEntryId): array
{
    $sql = 'SELECT h.*, u.full_name AS changed_by_name
            FROM mark_entry_history h
            LEFT JOIN users u ON u.id = h.changed_by
            WHERE h.mark_entry_id = ?
            ORDER BY h.created_at DESC';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $markEntryId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = mark_entry_history_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

// ============================================================
// Teacher self-service assessment creation
// ============================================================

// Lets a teacher create their own quiz/assignment/test for a class+subject
// they teach, without going through the DOS-controlled Examination
// module's create-exam wizard. Reuses exam_service.php's create_exam()
// directly -- a teacher-created assessment is a perfectly normal `exams`
// row (anchored on the same exam_subjects table everything else in this
// module reads), so DOS/Director retain full visibility of it in the
// Examination module automatically. The only thing scoped here is WHO may
// call this: create_exam() itself performs no ownership check, so that
// check lives entirely in this wrapper.
function create_teacher_assessment(mysqli $conn, int $actorUserId, array $input): array
{
    $classSubjectId = (int) ($input['class_subject_id'] ?? 0);
    $classSubject = $classSubjectId > 0 ? get_class_subject($conn, $classSubjectId) : null;
    if ($classSubject === null) {
        return ['success' => false, 'message' => 'Select a valid class and subject.', 'errors' => ['class_subject_id' => 'Required.']];
    }

    if (!marks_user_sees_all($conn, $actorUserId) && !teacher_teaches_class_subject_for_exam($conn, $actorUserId, $classSubjectId)) {
        return ['success' => false, 'message' => 'You may only create assessments for your own assigned classes.'];
    }

    $examTypeId = (int) ($input['exam_type_id'] ?? 0);
    if ($examTypeId <= 0 || get_exam_type($conn, $examTypeId) === null) {
        return ['success' => false, 'message' => 'Select a valid assessment category.', 'errors' => ['exam_type_id' => 'Required.']];
    }

    $academicYearId = (int) $classSubject['academic_year_id'];
    $term = get_current_term($conn);
    if ($term === null || (int) $term['academic_year_id'] !== $academicYearId) {
        return ['success' => false, 'message' => 'No current term found for this class\'s academic year.'];
    }

    $name = normalize_string((string) ($input['name'] ?? ''), 190);
    if ($name === '') {
        return ['success' => false, 'message' => 'Assessment name is required.', 'errors' => ['name' => 'Required.']];
    }

    $date = normalize_string((string) ($input['assessment_date'] ?? ''), 20);
    if (!is_valid_date($date)) {
        $date = date('Y-m-d');
    }

    $maxMarks = (float) ($input['max_marks'] ?? 100);
    if ($maxMarks <= 0) {
        return ['success' => false, 'message' => 'Max marks must be greater than zero.', 'errors' => ['max_marks' => 'Invalid.']];
    }
    $passingRaw = $input['passing_marks'] ?? '';
    $passingMarks = ($passingRaw === '' || $passingRaw === null) ? null : (float) $passingRaw;
    if ($passingMarks !== null && $passingMarks > $maxMarks) {
        return ['success' => false, 'message' => 'Passing marks cannot exceed max marks.', 'errors' => ['passing_marks' => 'Invalid.']];
    }

    $examResult = create_exam(
        $conn,
        $actorUserId,
        [
            'exam_type_id' => $examTypeId,
            'name' => $name,
            'academic_year_id' => $academicYearId,
            'term_id' => (int) $term['id'],
            'start_date' => $date,
            'end_date' => $date,
        ],
        [[
            'class_subject_id' => $classSubjectId,
            'duration_minutes' => (int) ($input['duration_minutes'] ?? 40),
            'max_marks' => $maxMarks,
            'passing_marks' => $passingMarks,
            'instructions' => normalize_string((string) ($input['description'] ?? ''), 2000) ?: null,
        ]]
    );
    if (empty($examResult['success'])) {
        return $examResult;
    }

    $examId = (int) $examResult['data']['id'];
    $examSubjects = get_exam_subjects($conn, $examId);

    return [
        'success' => true,
        'message' => 'Assessment created.',
        'data' => ['exam_id' => $examId, 'exam_subject_id' => $examSubjects[0]['id'] ?? null],
    ];
}
