<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/marks_service.php';

const MARK_APPROVAL_STAGES = ['hod', 'dos'];
const MARK_APPROVAL_DECISIONS = ['approved', 'rejected', 'correction_requested'];

// ============================================================
// HOD / oversight scoping
// ============================================================

// HOD-ness is a position (department_heads), not a role -- no dedicated
// 'hod' role exists anywhere in this codebase.
function is_hod_for_class_subject(mysqli $conn, int $userId, int $classSubjectId): bool
{
    $sql = 'SELECT 1
            FROM class_subjects cs
            JOIN subjects sub ON sub.id = cs.subject_id
            JOIN department_heads dh ON dh.department_id = sub.department_id
            WHERE cs.id = ? AND dh.user_id = ? AND dh.is_current = 1 AND dh.is_deleted = 0
            LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $classSubjectId, $userId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row !== null;
}

function get_department_hod_user_ids(mysqli $conn, int $departmentId): array
{
    $stmt = mysqli_prepare($conn, 'SELECT user_id FROM department_heads WHERE department_id = ? AND is_current = 1 AND is_deleted = 0');
    mysqli_stmt_bind_param($stmt, 'i', $departmentId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $ids = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $ids[] = (int) $row['user_id'];
        }
    }
    mysqli_stmt_close($stmt);

    return $ids;
}

function get_marks_oversight_user_ids(mysqli $conn): array
{
    $sql = "SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
            WHERE r.code IN ('dos', 'super_admin') AND u.is_active = 1 AND u.is_deleted = 0";
    $result = mysqli_query($conn, $sql);

    $ids = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $ids[] = (int) $row['id'];
        }
    }

    return $ids;
}

// ============================================================
// Notifications (in-app only, same reasoning as exam_notifications --
// no email/SMS/WhatsApp transport exists anywhere in this codebase)
// ============================================================

function notify_marks_stage_transition(mysqli $conn, string $eventType, string $message, array $recipientUserIds, ?int $relatedId, ?int $academicYearId, ?int $termId): void
{
    if (empty($recipientUserIds)) {
        return;
    }

    $stmt = mysqli_prepare($conn, 'INSERT INTO result_notifications (recipient_user_id, event_type, message, related_id, academic_year_id, term_id) VALUES (?, ?, ?, ?, ?, ?)');
    foreach (array_unique($recipientUserIds) as $recipientId) {
        mysqli_stmt_bind_param($stmt, 'issiii', $recipientId, $eventType, $message, $relatedId, $academicYearId, $termId);
        mysqli_stmt_execute($stmt);
    }
    mysqli_stmt_close($stmt);
}

function get_result_notifications(mysqli $conn, int $userId, bool $unreadOnly = false, int $limit = 20): array
{
    $where = 'recipient_user_id = ? AND is_deleted = 0' . ($unreadOnly ? ' AND is_read = 0' : '');
    $limit = max(1, min(100, $limit));
    $sql = "SELECT * FROM result_notifications WHERE $where ORDER BY created_at DESC LIMIT $limit";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = [
                'id' => (int) $row['id'],
                'event_type' => (string) $row['event_type'],
                'message' => (string) $row['message'],
                'related_id' => isset($row['related_id']) ? (int) $row['related_id'] : null,
                'is_read' => ((int) $row['is_read']) === 1,
                'created_at' => (string) $row['created_at'],
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

// ============================================================
// Submission lookups
// ============================================================

function get_mark_submission(mysqli $conn, int $markSubmissionId): ?array
{
    $stmt = mysqli_prepare($conn, 'SELECT exam_subject_id FROM mark_submissions WHERE id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $markSubmissionId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if ($row === null) {
        return null;
    }

    return get_exam_subject_detail($conn, (int) $row['exam_subject_id']);
}

// Mean/stddev/min/max/pass-rate over entered (non-absent) marks, plus a
// >2-standard-deviation outlier flag per student -- a lightweight signal
// for HOD review, not a statistical claim.
function get_exam_subject_stats(mysqli $conn, int $examSubjectId): array
{
    $detail = get_exam_subject_detail($conn, $examSubjectId);
    if ($detail === null) {
        return [];
    }

    $sql = 'SELECT COUNT(*) AS n, AVG(marks_obtained) AS avg_marks, STDDEV_POP(marks_obtained) AS stddev_marks,
                MIN(marks_obtained) AS min_marks, MAX(marks_obtained) AS max_marks,
                SUM(CASE WHEN marks_obtained >= ? THEN 1 ELSE 0 END) AS pass_count
            FROM mark_entries WHERE exam_subject_id = ? AND is_absent = 0 AND marks_obtained IS NOT NULL';
    $passingMarks = $detail['passing_marks'] ?? ($detail['max_marks'] * 0.5);
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'di', $passingMarks, $examSubjectId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    $n = (int) ($row['n'] ?? 0);
    $avg = $n > 0 ? (float) $row['avg_marks'] : null;
    $stddev = $n > 0 ? (float) $row['stddev_marks'] : null;

    $absentStmt = mysqli_prepare($conn, 'SELECT COUNT(*) AS cnt FROM mark_entries WHERE exam_subject_id = ? AND is_absent = 1');
    mysqli_stmt_bind_param($absentStmt, 'i', $examSubjectId);
    mysqli_stmt_execute($absentStmt);
    $absentCount = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($absentStmt))['cnt'] ?? 0);
    mysqli_stmt_close($absentStmt);

    $anomalyCount = 0;
    if ($avg !== null && $stddev !== null && $stddev > 0) {
        $anomalyStmt = mysqli_prepare($conn, 'SELECT COUNT(*) AS cnt FROM mark_entries WHERE exam_subject_id = ? AND is_absent = 0 AND marks_obtained IS NOT NULL AND ABS(marks_obtained - ?) > (2 * ?)');
        mysqli_stmt_bind_param($anomalyStmt, 'idd', $examSubjectId, $avg, $stddev);
        mysqli_stmt_execute($anomalyStmt);
        $anomalyCount = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($anomalyStmt))['cnt'] ?? 0);
        mysqli_stmt_close($anomalyStmt);
    }

    return [
        'entered_count' => $n,
        'absent_count' => $absentCount,
        'average' => $avg,
        'stddev' => $stddev,
        'min' => $n > 0 ? (float) $row['min_marks'] : null,
        'max' => $n > 0 ? (float) $row['max_marks'] : null,
        'pass_count' => $n > 0 ? (int) $row['pass_count'] : 0,
        'pass_rate' => $n > 0 ? round(((int) $row['pass_count'] / $n) * 100, 1) : null,
        'anomaly_count' => $anomalyCount,
    ];
}

// ============================================================
// HOD review
// ============================================================

function build_workflow_where(string $submissionStatus, int $userId, bool $seesAll): array
{
    $where = ["ms.status = '" . $submissionStatus . "'"];
    $params = [];
    $types = '';

    if (!$seesAll) {
        $where[] = 'EXISTS (SELECT 1 FROM department_heads dh WHERE dh.department_id = sub.department_id AND dh.user_id = ? AND dh.is_current = 1 AND dh.is_deleted = 0)';
        $params[] = $userId;
        $types .= 'i';
    }

    return [implode(' AND ', $where), $params, $types];
}

function get_pending_hod_reviews(mysqli $conn, int $userId, bool $seesAll): array
{
    [$whereSql, $params, $types] = build_workflow_where('submitted', $userId, $seesAll);

    $sql = exam_subject_context_select_sql() . " WHERE es.is_deleted = 0 AND $whereSql ORDER BY ms.submitted_at ASC";
    $stmt = mysqli_prepare($conn, $sql);
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $item = exam_subject_context_row_to_array($row);
            $item['stats'] = get_exam_subject_stats($conn, $item['id']);
            $rows[] = $item;
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

// Applies a 3-way decision (approved/rejected/correction_requested) at a
// given review stage. Both non-approved outcomes send the submission back
// to the teacher and immediately reopen mark_entries for editing -- they
// only differ in the label/comment shown to the teacher, not in what
// happens to the data.
function apply_mark_review_decision(mysqli $conn, int $actorUserId, int $markSubmissionId, string $stage, string $decision, ?string $comments): array
{
    if (!in_array($stage, MARK_APPROVAL_STAGES, true) || !in_array($decision, MARK_APPROVAL_DECISIONS, true)) {
        return ['success' => false, 'message' => 'Invalid review stage or decision.'];
    }

    $detail = get_mark_submission($conn, $markSubmissionId);
    if ($detail === null || $detail['submission_id'] === null) {
        return ['success' => false, 'message' => 'Submission not found.'];
    }

    $expectedStatus = $stage === 'hod' ? 'submitted' : 'hod_approved';
    if ($detail['submission_status'] !== $expectedStatus) {
        return ['success' => false, 'message' => 'This submission is not awaiting ' . strtoupper($stage) . ' review.'];
    }

    if ($stage === 'hod' && !is_hod_for_class_subject($conn, $actorUserId, $detail['class_subject_id']) && !marks_user_sees_all($conn, $actorUserId)) {
        return ['success' => false, 'message' => 'You are not the Head of Department for this subject.'];
    }

    $comments = $comments !== null ? normalize_string($comments, 500) : null;
    $examSubjectId = $detail['id'];

    if ($decision === 'approved') {
        $newStatus = $stage === 'hod' ? 'hod_approved' : 'dos_approved';
    } else {
        $newStatus = $decision; // 'rejected' or 'correction_requested'
    }

    mysqli_begin_transaction($conn);

    if ($stage === 'hod') {
        $stmt = mysqli_prepare($conn, 'UPDATE mark_submissions SET status = ?, hod_reviewed_by = ?, hod_reviewed_at = CURRENT_TIMESTAMP, hod_comments = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
        mysqli_stmt_bind_param($stmt, 'sisi', $newStatus, $actorUserId, $comments, $markSubmissionId);
    } else {
        $stmt = mysqli_prepare($conn, 'UPDATE mark_submissions SET status = ?, dos_reviewed_by = ?, dos_reviewed_at = CURRENT_TIMESTAMP, dos_comments = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
        mysqli_stmt_bind_param($stmt, 'sisi', $newStatus, $actorUserId, $comments, $markSubmissionId);
    }
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if ($ok && $decision === 'approved' && $stage === 'dos') {
        $lockStmt = mysqli_prepare($conn, "UPDATE mark_entries SET is_locked = 1, status = 'approved', updated_at = CURRENT_TIMESTAMP WHERE exam_subject_id = ?");
        mysqli_stmt_bind_param($lockStmt, 'i', $examSubjectId);
        mysqli_stmt_execute($lockStmt);
        mysqli_stmt_close($lockStmt);

        $lockedAtStmt = mysqli_prepare($conn, 'UPDATE mark_submissions SET locked_by = ?, locked_at = CURRENT_TIMESTAMP WHERE id = ?');
        mysqli_stmt_bind_param($lockedAtStmt, 'ii', $actorUserId, $markSubmissionId);
        mysqli_stmt_execute($lockedAtStmt);
        mysqli_stmt_close($lockedAtStmt);
    } elseif ($ok && $decision !== 'approved') {
        $revertStmt = mysqli_prepare($conn, "UPDATE mark_entries SET status = 'draft', updated_at = CURRENT_TIMESTAMP WHERE exam_subject_id = ?");
        mysqli_stmt_bind_param($revertStmt, 'i', $examSubjectId);
        mysqli_stmt_execute($revertStmt);
        mysqli_stmt_close($revertStmt);
    }

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Mark review decision failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to record decision.'];
    }

    $logStmt = mysqli_prepare($conn, 'INSERT INTO mark_approvals (mark_submission_id, stage, decision, comments, actor_user_id, academic_year_id, term_id) VALUES (?, ?, ?, ?, ?, ?, ?)');
    mysqli_stmt_bind_param($logStmt, 'isssiii', $markSubmissionId, $stage, $decision, $comments, $actorUserId, $detail['academic_year_id'], $detail['term_id']);
    $logOk = mysqli_stmt_execute($logStmt);
    mysqli_stmt_close($logStmt);

    if (!$logOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to record decision.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'MARKS_' . strtoupper($stage) . '_' . strtoupper($decision), 'mark_submissions', $markSubmissionId, ['status' => $detail['submission_status']], ['status' => $newStatus]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to record decision.'];
    }

    mysqli_commit($conn);

    $messages = [
        'approved' => $stage === 'hod' ? 'Approved and forwarded to the Dean of Studies.' : 'Approved and locked.',
        'rejected' => $detail['subject_name'] . ' (' . $detail['class_name'] . ') marks were rejected.',
        'correction_requested' => 'A minor correction was requested on ' . $detail['subject_name'] . ' (' . $detail['class_name'] . ').',
    ];
    $notifyEvent = $stage === 'hod'
        ? ($decision === 'approved' ? 'hod_reviewed' : $decision)
        : ($decision === 'approved' ? 'dos_approved' : $decision);
    $recipients = $detail['teacher_user_id'] ? [$detail['teacher_user_id']] : [];
    if ($stage === 'hod' && $decision === 'approved') {
        $recipients = get_marks_oversight_user_ids($conn);
    }
    notify_marks_stage_transition($conn, $notifyEvent, $messages[$decision], $recipients, $markSubmissionId, $detail['academic_year_id'], $detail['term_id']);

    return ['success' => true, 'message' => 'Decision recorded: ' . str_replace('_', ' ', $newStatus) . '.'];
}

function hod_review_submission(mysqli $conn, int $actorUserId, int $markSubmissionId, string $decision, ?string $comments): array
{
    return apply_mark_review_decision($conn, $actorUserId, $markSubmissionId, 'hod', $decision, $comments);
}

function dos_review_submission(mysqli $conn, int $actorUserId, int $markSubmissionId, string $decision, ?string $comments): array
{
    return apply_mark_review_decision($conn, $actorUserId, $markSubmissionId, 'dos', $decision, $comments);
}

// ============================================================
// DOS approval / locking
// ============================================================

function get_pending_dos_approvals(mysqli $conn): array
{
    $sql = exam_subject_context_select_sql() . " WHERE es.is_deleted = 0 AND ms.status = 'hod_approved' ORDER BY ms.hod_reviewed_at ASC";
    $result = mysqli_query($conn, $sql);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $item = exam_subject_context_row_to_array($row);
            $item['stats'] = get_exam_subject_stats($conn, $item['id']);
            $rows[] = $item;
        }
    }

    return $rows;
}

function get_locked_submissions(mysqli $conn): array
{
    $sql = exam_subject_context_select_sql() . " WHERE es.is_deleted = 0 AND ms.status IN ('dos_approved', 'locked') ORDER BY ms.dos_reviewed_at DESC";
    $result = mysqli_query($conn, $sql);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = exam_subject_context_row_to_array($row);
        }
    }

    return $rows;
}

// Distinct from DOS approval -- an explicit, stronger confirmation the DOS
// dashboard exposes as its own "Lock Marks" action per the spec, on top of
// the implicit lock that approval already applies to mark_entries.
function lock_marks_submission(mysqli $conn, int $actorUserId, int $examSubjectId): array
{
    $detail = get_exam_subject_detail($conn, $examSubjectId);
    if ($detail === null || $detail['submission_id'] === null) {
        return ['success' => false, 'message' => 'Submission not found.'];
    }
    if ($detail['submission_status'] !== 'dos_approved') {
        return ['success' => false, 'message' => 'Only DOS-approved submissions can be locked.'];
    }

    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, "UPDATE mark_submissions SET status = 'locked', locked_by = ?, locked_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE exam_subject_id = ?");
    mysqli_stmt_bind_param($stmt, 'ii', $actorUserId, $examSubjectId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to lock marks.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'MARKS_LOCK', 'mark_submissions', $detail['submission_id'], ['status' => 'dos_approved'], ['status' => 'locked']);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to lock marks.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Marks locked.'];
}

// Reopens a dos_approved/locked submission all the way back to draft --
// both the submission workflow state and the row-level mark_entries edit
// gate are reset together, so the teacher immediately sees an editable grid
// rather than a still-locked one waiting on a save to notice the change.
function unlock_marks(mysqli $conn, int $actorUserId, int $examSubjectId, ?string $reason = null): array
{
    $detail = get_exam_subject_detail($conn, $examSubjectId);
    if ($detail === null || $detail['submission_id'] === null) {
        return ['success' => false, 'message' => 'Submission not found.'];
    }
    if (!in_array($detail['submission_status'], MARK_SUBMISSION_LOCKED_STATUSES, true)) {
        return ['success' => false, 'message' => 'This submission is not locked.'];
    }

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, "UPDATE mark_submissions SET status = 'draft', locked_by = NULL, locked_at = NULL, updated_at = CURRENT_TIMESTAMP WHERE exam_subject_id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $examSubjectId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if ($ok) {
        $entryStmt = mysqli_prepare($conn, "UPDATE mark_entries SET is_locked = 0, status = 'draft', updated_at = CURRENT_TIMESTAMP WHERE exam_subject_id = ?");
        mysqli_stmt_bind_param($entryStmt, 'i', $examSubjectId);
        mysqli_stmt_execute($entryStmt);
        mysqli_stmt_close($entryStmt);
    }

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to unlock marks.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'MARKS_UNLOCK', 'mark_submissions', $detail['submission_id'], ['status' => $detail['submission_status']], ['status' => 'draft', 'reason' => $reason]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to unlock marks.'];
    }

    mysqli_commit($conn);

    if ($detail['teacher_user_id']) {
        notify_marks_stage_transition($conn, 'rejected', 'Marks for ' . $detail['subject_name'] . ' (' . $detail['class_name'] . ') were unlocked for correction.', [$detail['teacher_user_id']], $detail['submission_id'], $detail['academic_year_id'], $detail['term_id']);
    }

    return ['success' => true, 'message' => 'Marks unlocked and reopened for editing.'];
}

// ============================================================
// History / logs
// ============================================================

function get_mark_approval_history(mysqli $conn, int $markSubmissionId): array
{
    $sql = 'SELECT a.*, u.full_name AS actor_name
            FROM mark_approvals a
            LEFT JOIN users u ON u.id = a.actor_user_id
            WHERE a.mark_submission_id = ?
            ORDER BY a.created_at ASC';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $markSubmissionId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = [
                'id' => (int) $row['id'],
                'stage' => (string) $row['stage'],
                'decision' => (string) $row['decision'],
                'comments' => $row['comments'],
                'actor_name' => $row['actor_name'] ?? 'Unknown',
                'created_at' => (string) $row['created_at'],
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_hod_decision_log(mysqli $conn, int $userId, bool $seesAll): array
{
    $where = ["ms.hod_reviewed_by IS NOT NULL"];
    $params = [];
    $types = '';

    if (!$seesAll) {
        $where[] = 'ms.hod_reviewed_by = ?';
        $params[] = $userId;
        $types .= 'i';
    }

    $sql = exam_subject_context_select_sql() . ' WHERE es.is_deleted = 0 AND ' . implode(' AND ', $where) . ' ORDER BY ms.hod_reviewed_at DESC';
    $stmt = mysqli_prepare($conn, $sql);
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = exam_subject_context_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

// Rejected AND correction-requested submissions -- teachers need to find
// both to correct and resubmit; the two are visually distinguished by
// submission_status in the UI, not split into separate queries.
function get_rejected_submissions(mysqli $conn, int $userId, bool $seesAll): array
{
    $where = ["ms.status IN ('rejected', 'correction_requested')"];
    $params = [];
    $types = '';

    if (!$seesAll) {
        $where[] = 'cs.teacher_user_id = ?';
        $params[] = $userId;
        $types .= 'i';
    }

    $sql = exam_subject_context_select_sql() . ' WHERE es.is_deleted = 0 AND ' . implode(' AND ', $where) . ' ORDER BY ms.updated_at DESC';
    $stmt = mysqli_prepare($conn, $sql);
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = exam_subject_context_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}
