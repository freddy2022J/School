<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/exam_service.php';
require_once __DIR__ . '/exam_timetable_service.php';
require_once __DIR__ . '/exam_conflict_service.php'; // sync_exam_conflicts()
require_once __DIR__ . '/attendance_service.php'; // is_holiday_date(), get_exam_class_roster()

function class_subject_has_practical(mysqli $conn, int $classSubjectId): bool
{
    $stmt = mysqli_prepare($conn, 'SELECT has_practical, has_lab FROM class_subjects WHERE id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $classSubjectId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row !== null && (((int) $row['has_practical']) === 1 || ((int) $row['has_lab']) === 1);
}

// Structurally parallel to generate_timetable_for_class(), scoped down for
// exams: no weekly recurrence, no double-lesson pairing. Occupancy is
// tracked only within THIS exam -- cross-exam teacher double-booking is an
// exam_conflicts detection concern (see sync_exam_conflicts()), not a
// generation-time one, mirroring the same asymmetry the class-timetable
// generator already has (it prevents some conflicts at generation time,
// only detects others after the fact).
function generate_exam_timetable(mysqli $conn, int $actorUserId, int $examId): array
{
    $exam = get_exam($conn, $examId);
    if ($exam === null) {
        return ['success' => false, 'message' => 'Exam not found.'];
    }
    if ($exam['status'] === 'archived') {
        return ['success' => false, 'message' => 'Cannot generate a timetable for an archived exam.'];
    }

    $subjects = get_exam_subjects($conn, $examId);
    if (empty($subjects)) {
        return ['success' => false, 'message' => 'Add at least one subject to this exam before generating a timetable.'];
    }

    // Clear unlocked entries, keep locked ones -- exact mirror of
    // generate_timetable_for_class()'s regenerate step (no version bump).
    $existingEntries = get_exam_timetable_entries($conn, $examId);
    $lockedEntries = array_values(array_filter($existingEntries, fn ($e) => $e['is_locked']));

    mysqli_begin_transaction($conn);
    $deleteStmt = mysqli_prepare($conn, 'UPDATE exam_timetable_entries SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE exam_id = ? AND is_locked = 0 AND is_deleted = 0');
    mysqli_stmt_bind_param($deleteStmt, 'i', $examId);
    $deleteOk = mysqli_stmt_execute($deleteStmt);
    mysqli_stmt_close($deleteStmt);
    if (!$deleteOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to clear the previous draft.'];
    }
    mysqli_commit($conn);

    // Working-date list: every date in range, excluding Sundays always,
    // Saturdays unless include_saturdays=1, and any holiday (direct reuse
    // of the existing is_holiday_date()).
    $settings = get_exam_settings($conn);
    $dates = [];
    $cursor = strtotime($exam['start_date']);
    $endTs = strtotime($exam['end_date']);
    while ($cursor <= $endTs) {
        $date = date('Y-m-d', $cursor);
        $dayOfWeek = (int) date('N', $cursor); // 1=Mon .. 7=Sun
        $isSunday = $dayOfWeek === 7;
        $isSaturday = $dayOfWeek === 6;
        if (!$isSunday && (!$isSaturday || $exam['include_saturdays']) && !is_holiday_date($conn, $date)) {
            $dates[] = $date;
        }
        $cursor = strtotime('+1 day', $cursor);
    }

    if (empty($dates)) {
        return ['success' => false, 'message' => 'No working days fall within the exam date range.'];
    }

    $periods = get_exam_periods($conn);
    if (empty($periods)) {
        return ['success' => false, 'message' => 'No exam periods are configured. Set these up first.'];
    }

    // Occupancy maps, scoped to this exam only, seeded from locked entries.
    $classOccupied = [];
    $teacherOccupied = [];
    $classDailyCount = [];
    $lockedSubjectIds = [];
    foreach ($lockedEntries as $entry) {
        $classOccupied[$entry['class_id']][$entry['exam_date']][$entry['exam_period_id']] = true;
        if ($entry['teacher_user_id'] !== null) {
            $teacherOccupied[$entry['teacher_user_id']][$entry['exam_date']][$entry['exam_period_id']] = true;
        }
        $classDailyCount[$entry['class_id']][$entry['exam_date']] = ($classDailyCount[$entry['class_id']][$entry['exam_date']] ?? 0) + 1;
        $lockedSubjectIds[$entry['exam_subject_id']] = true;
    }

    // Subjects still needing placement -- locked ones already have an entry.
    $toPlace = array_values(array_filter($subjects, fn ($s) => !isset($lockedSubjectIds[$s['id']])));

    // Priority inputs: candidate_count (class roster size) and
    // teacher_load_in_exam (how many other subjects in THIS exam share that
    // teacher -- a proxy for "teacher availability/scarcity": place a
    // busier teacher's subjects first, while more slots are still open).
    $rosterCountCache = [];
    $teacherLoadInExam = [];
    foreach ($subjects as $s) {
        if ($s['teacher_user_id'] !== null) {
            $teacherLoadInExam[$s['teacher_user_id']] = ($teacherLoadInExam[$s['teacher_user_id']] ?? 0) + 1;
        }
    }
    foreach ($toPlace as &$s) {
        if (!isset($rosterCountCache[$s['class_id']])) {
            $rosterCountCache[$s['class_id']] = count(get_exam_class_roster($conn, $s['class_id'], (int) $exam['academic_year_id']));
        }
        $s['_candidate_count'] = $rosterCountCache[$s['class_id']];
        $s['_has_practical'] = class_subject_has_practical($conn, $s['class_subject_id']);
        $s['_teacher_load'] = $s['teacher_user_id'] !== null ? ($teacherLoadInExam[$s['teacher_user_id']] ?? 0) : 0;
    }
    unset($s);

    usort($toPlace, function (array $a, array $b): int {
        if ($a['_candidate_count'] !== $b['_candidate_count']) {
            return $b['_candidate_count'] <=> $a['_candidate_count'];
        }
        if ($a['_has_practical'] !== $b['_has_practical']) {
            return $b['_has_practical'] <=> $a['_has_practical'];
        }
        if ($a['_teacher_load'] !== $b['_teacher_load']) {
            return $b['_teacher_load'] <=> $a['_teacher_load'];
        }
        return $a['id'] <=> $b['id'];
    });

    $placed = [];
    $unplaced = [];

    foreach ($toPlace as $subject) {
        $classId = $subject['class_id'];
        $teacherId = $subject['teacher_user_id'];
        $found = false;

        foreach ($dates as $date) {
            $dailyCount = $classDailyCount[$classId][$date] ?? 0;
            if ($dailyCount >= $settings['max_exams_per_day_per_class']) {
                continue;
            }
            foreach ($periods as $period) {
                $periodId = $period['id'];
                if (!empty($classOccupied[$classId][$date][$periodId])) {
                    continue;
                }
                if ($teacherId !== null && !empty($teacherOccupied[$teacherId][$date][$periodId])) {
                    continue;
                }

                $result = add_exam_entry($conn, $actorUserId, $subject['id'], $date, $periodId);
                if (!empty($result['success'])) {
                    $classOccupied[$classId][$date][$periodId] = true;
                    if ($teacherId !== null) {
                        $teacherOccupied[$teacherId][$date][$periodId] = true;
                    }
                    $classDailyCount[$classId][$date] = ($classDailyCount[$classId][$date] ?? 0) + 1;
                    $placed[] = ['exam_subject_id' => $subject['id'], 'date' => $date, 'period_id' => $periodId];
                    $found = true;
                    break 2;
                }
            }
        }

        if (!$found) {
            $unplaced[] = ['exam_subject_id' => $subject['id'], 'class_name' => $subject['class_name'], 'subject_name' => $subject['subject_name']];
        }
    }

    insert_audit_log($conn, $actorUserId, 'EXAM_TIMETABLE_GENERATE', 'exams', $examId, null, [
        'placed_count' => count($placed),
        'unplaced_count' => count($unplaced),
        'locked_count' => count($lockedEntries),
    ]);

    // Conflict sync (cross-exam teacher double-booking, etc.) runs right
    // after generation so the draft's conflict state is current before a
    // human ever looks at it.
    sync_exam_conflicts($conn, $examId);

    return [
        'success' => true,
        'message' => count($unplaced) === 0
            ? 'Timetable generated -- all subjects placed.'
            : count($placed) . ' subject(s) placed, ' . count($unplaced) . ' could not be placed.',
        'data' => ['placed' => count($placed), 'unplaced' => $unplaced],
    ];
}
