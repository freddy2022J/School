<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/timetable_service.php';

/**
 * Rule-based greedy timetable generator for a single class.
 *
 * Priority order (matches the spec, minus "rare teachers" -- there is no
 * teacher-scarcity signal in this codebase to rank on, so that step is
 * skipped and noted as deferred): locked lessons are preserved as-is,
 * then subjects are placed highest-weekly-lessons-first, with
 * practical/lab subjects bumped ahead of plain ones so their double
 * periods get first pick of the remaining teaching slots.
 *
 * This generates ONE class at a time (not a whole-school simultaneous
 * solve) but still respects every other class's already-scheduled
 * teacher commitments in the same term, so classes can be generated in
 * any order without creating teacher double-bookings.
 */
function generate_timetable_for_class(mysqli $conn, int $actorUserId, int $classId, int $termId, int $academicYearId): array
{
    $timetable = get_current_timetable_for_class($conn, $classId, $termId);
    if ($timetable === null) {
        $createResult = create_timetable($conn, $actorUserId, [
            'name' => 'Generated Timetable',
            'academic_year_id' => $academicYearId,
            'term_id' => $termId,
            'class_id' => $classId,
        ]);
        if (empty($createResult['success'])) {
            return $createResult;
        }
        $timetable = get_timetable($conn, (int) $createResult['data']['id']);
    }
    $timetableId = $timetable['id'];

    $classSubjectsSql = "SELECT cs.* FROM class_subjects cs
        WHERE cs.class_id = ? AND cs.academic_year_id = ? AND cs.is_deleted = 0 AND cs.status = 'active'";
    $stmt = mysqli_prepare($conn, $classSubjectsSql);
    mysqli_stmt_bind_param($stmt, 'ii', $classId, $academicYearId);
    mysqli_stmt_execute($stmt);
    $classSubjects = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);

    if (empty($classSubjects)) {
        return ['success' => false, 'message' => 'This class has no subjects assigned for this academic year. Assign subjects first.'];
    }

    $existingEntries = get_timetable_entries($conn, $timetableId);
    $lockedEntries = array_values(array_filter($existingEntries, fn ($e) => $e['is_locked']));

    // Clear every unlocked entry so generation starts from a clean slate
    // (locked lessons are the highest priority and are never touched).
    foreach ($existingEntries as $entry) {
        if (!$entry['is_locked']) {
            $delStmt = mysqli_prepare($conn, 'DELETE FROM timetable_entries WHERE id = ?');
            mysqli_stmt_bind_param($delStmt, 'i', $entry['id']);
            mysqli_stmt_execute($delStmt);
            mysqli_stmt_close($delStmt);
        }
    }

    $settings = get_timetable_settings($conn);
    $workingDays = $settings['working_days'];
    $teachingPeriods = get_teaching_periods($conn);
    if (empty($workingDays) || empty($teachingPeriods)) {
        return ['success' => false, 'message' => 'No working days or teaching periods are configured. Check Timetable Settings.'];
    }

    // classOccupied[day][period_id] = true once a slot is filled for this class.
    // classDailyCount[day] and classDoubleLessonsThisWeek enforce the two
    // class-level settings the generator used to read from Settings but
    // never actually applied (max_lessons_per_student_per_day capped
    // nothing, max_double_lessons_per_week capped nothing).
    $classOccupied = [];
    $classDailyCount = [];
    $classDoubleLessonsThisWeek = 0;
    foreach ($lockedEntries as $entry) {
        $classOccupied[$entry['day_of_week']][$entry['period_id']] = true;
        $classDailyCount[$entry['day_of_week']] = ($classDailyCount[$entry['day_of_week']] ?? 0) + 1;
    }
    // Locked double-lesson periods come through as two separate entries
    // (one per period) sharing a class_subject -- count pairs, not rows.
    $lockedDoubleRows = array_filter($lockedEntries, fn ($e) => $e['is_double_lesson']);
    $classDoubleLessonsThisWeek = (int) floor(count($lockedDoubleRows) / 2);

    // teacherOccupied[teacher_id][day][period_id] = true, seeded from every
    // OTHER current timetable this term so cross-class conflicts are respected.
    $teacherOccupied = [];
    $teacherWeeklyCount = [];
    $teacherDailyCount = [];
    $occSql = "SELECT en.teacher_user_id, en.day_of_week, en.period_id
               FROM timetable_entries en
               JOIN timetables t ON t.id = en.timetable_id
               WHERE t.term_id = ? AND t.is_current = 1 AND t.is_deleted = 0 AND en.teacher_user_id IS NOT NULL";
    $occStmt = mysqli_prepare($conn, $occSql);
    mysqli_stmt_bind_param($occStmt, 'i', $termId);
    mysqli_stmt_execute($occStmt);
    $occResult = mysqli_stmt_get_result($occStmt);
    if ($occResult) {
        while ($row = mysqli_fetch_assoc($occResult)) {
            $tid = (int) $row['teacher_user_id'];
            $teacherOccupied[$tid][(int) $row['day_of_week']][(int) $row['period_id']] = true;
            $teacherWeeklyCount[$tid] = ($teacherWeeklyCount[$tid] ?? 0) + 1;
            $teacherDailyCount[$tid][(int) $row['day_of_week']] = ($teacherDailyCount[$tid][(int) $row['day_of_week']] ?? 0) + 1;
        }
    }
    mysqli_stmt_close($occStmt);

    // Priority sort: highest lessons_per_week first, practicals/labs bumped ahead of equal-hour plain subjects.
    usort($classSubjects, function ($a, $b) {
        $aPractical = ((int) $a['has_practical'] || (int) $a['has_lab']) ? 1 : 0;
        $bPractical = ((int) $b['has_practical'] || (int) $b['has_lab']) ? 1 : 0;
        if ($aPractical !== $bPractical) {
            return $bPractical <=> $aPractical;
        }
        $aHours = (int) ($a['lessons_per_week'] ?? $a['weekly_hours'] ?? 1);
        $bHours = (int) ($b['lessons_per_week'] ?? $b['weekly_hours'] ?? 1);
        return $bHours <=> $aHours;
    });

    $addedCount = count($lockedEntries);
    $unplaced = [];

    foreach ($classSubjects as $cs) {
        $classSubjectId = (int) $cs['id'];
        $teacherId = isset($cs['teacher_user_id']) ? (int) $cs['teacher_user_id'] : null;
        $needed = (int) ($cs['lessons_per_week'] ?? $cs['weekly_hours'] ?? 1);
        $isDouble = ((int) $cs['is_double_lesson']) === 1;

        $alreadyScheduled = 0;
        foreach ($lockedEntries as $entry) {
            if ($entry['class_subject_id'] === $classSubjectId) {
                $alreadyScheduled++;
            }
        }
        $remaining = $needed - $alreadyScheduled;
        if ($remaining <= 0) {
            continue;
        }

        $daysUsedForThisSubject = [];

        while ($remaining > 0) {
            $placed = false;

            foreach ($workingDays as $day) {
                if ($remaining <= 0) {
                    break;
                }
                // Prefer a day this subject hasn't used yet, to spread lessons across the week.
                if (in_array($day, $daysUsedForThisSubject, true) && count($daysUsedForThisSubject) < count($workingDays)) {
                    continue;
                }
                if ($teacherId !== null && ($teacherDailyCount[$teacherId][$day] ?? 0) >= $settings['max_lessons_per_teacher_per_day']) {
                    continue;
                }
                $classLessonsToday = $classDailyCount[$day] ?? 0;
                if ($classLessonsToday >= $settings['max_lessons_per_student_per_day']) {
                    continue;
                }

                if ($isDouble && $remaining >= 2
                    && ($classLessonsToday + 2) <= $settings['max_lessons_per_student_per_day']
                    && $classDoubleLessonsThisWeek < $settings['max_double_lessons_per_week']) {
                    for ($i = 0; $i < count($teachingPeriods) - 1; $i++) {
                        $p1 = $teachingPeriods[$i];
                        $p2 = $teachingPeriods[$i + 1];
                        if ($p2['period_order'] !== $p1['period_order'] + 1) {
                            continue;
                        }
                        if (!empty($classOccupied[$day][$p1['id']]) || !empty($classOccupied[$day][$p2['id']])) {
                            continue;
                        }
                        if ($teacherId !== null && (!empty($teacherOccupied[$teacherId][$day][$p1['id']]) || !empty($teacherOccupied[$teacherId][$day][$p2['id']]))) {
                            continue;
                        }

                        add_entry($conn, $actorUserId, $timetableId, $day, $p1['id'], $classSubjectId, null, true);
                        add_entry($conn, $actorUserId, $timetableId, $day, $p2['id'], $classSubjectId, null, true);
                        $classOccupied[$day][$p1['id']] = true;
                        $classOccupied[$day][$p2['id']] = true;
                        if ($teacherId !== null) {
                            $teacherOccupied[$teacherId][$day][$p1['id']] = true;
                            $teacherOccupied[$teacherId][$day][$p2['id']] = true;
                            $teacherDailyCount[$teacherId][$day] = ($teacherDailyCount[$teacherId][$day] ?? 0) + 2;
                            $teacherWeeklyCount[$teacherId] = ($teacherWeeklyCount[$teacherId] ?? 0) + 2;
                        }
                        $remaining -= 2;
                        $addedCount += 2;
                        $classDailyCount[$day] = ($classDailyCount[$day] ?? 0) + 2;
                        $classDoubleLessonsThisWeek++;
                        $daysUsedForThisSubject[] = $day;
                        $placed = true;
                        break;
                    }
                    if ($placed) {
                        continue;
                    }
                }

                foreach ($teachingPeriods as $period) {
                    $periodId = $period['id'];
                    if (!empty($classOccupied[$day][$periodId])) {
                        continue;
                    }
                    if ($teacherId !== null && !empty($teacherOccupied[$teacherId][$day][$periodId])) {
                        continue;
                    }
                    if ($teacherId !== null && ($teacherWeeklyCount[$teacherId] ?? 0) >= $settings['max_lessons_per_teacher_per_week']) {
                        continue 2;
                    }

                    add_entry($conn, $actorUserId, $timetableId, $day, $periodId, $classSubjectId, null, true);
                    $classOccupied[$day][$periodId] = true;
                    if ($teacherId !== null) {
                        $teacherOccupied[$teacherId][$day][$periodId] = true;
                        $teacherDailyCount[$teacherId][$day] = ($teacherDailyCount[$teacherId][$day] ?? 0) + 1;
                        $teacherWeeklyCount[$teacherId] = ($teacherWeeklyCount[$teacherId] ?? 0) + 1;
                    }
                    $remaining--;
                    $addedCount++;
                    $classDailyCount[$day] = ($classDailyCount[$day] ?? 0) + 1;
                    $daysUsedForThisSubject[] = $day;
                    $placed = true;
                    break;
                }

                if ($placed) {
                    continue;
                }
            }

            if (!$placed) {
                // No free slot found this pass -- allow reusing an already-used day next time round, then give up.
                if (count($daysUsedForThisSubject) < count($workingDays)) {
                    $daysUsedForThisSubject = [];
                    continue;
                }
                break;
            }
        }

        if ($remaining > 0) {
            $unplaced[] = ['subject_id' => (int) $cs['subject_id'], 'class_subject_id' => $classSubjectId, 'unplaced_lessons' => $remaining];
        }
    }

    insert_audit_log($conn, $actorUserId, 'TIMETABLE_GENERATE', 'timetables', $timetableId, null, ['class_id' => $classId, 'term_id' => $termId, 'entries_added' => $addedCount, 'unplaced_count' => count($unplaced)]);

    $message = 'Timetable generated with ' . $addedCount . ' lesson(s).';
    if (!empty($unplaced)) {
        $message .= ' ' . count($unplaced) . ' subject(s) could not be fully scheduled -- see details.';
    }

    return ['success' => true, 'message' => $message, 'data' => ['timetable_id' => $timetableId, 'entries_added' => $addedCount, 'unplaced' => $unplaced]];
}
