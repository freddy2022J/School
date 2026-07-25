<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/grading_service.php';
require_once __DIR__ . '/academic_service.php';
require_once __DIR__ . '/class_service.php';
require_once __DIR__ . '/subject_service.php';
require_once __DIR__ . '/attendance_service.php';

const RESULT_STATUSES = ['draft', 'final', 'published'];
const PROMOTION_STATUSES = ['promoted', 'conditional', 'repeat', 'graduated', 'transferred'];

// ============================================================
// Row normalizers
// ============================================================

function subject_result_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'student_id' => (int) $row['student_id'],
        'class_subject_id' => (int) $row['class_subject_id'],
        'subject_name' => $row['subject_name'] ?? null,
        'weighted_percentage' => isset($row['weighted_percentage']) && $row['weighted_percentage'] !== null ? (float) $row['weighted_percentage'] : null,
        'grade_letter' => $row['grade_letter'],
        'grade_point' => isset($row['grade_point']) && $row['grade_point'] !== null ? (float) $row['grade_point'] : null,
        'is_pass' => ((int) $row['is_pass']) === 1,
        'subject_rank_class' => isset($row['subject_rank_class']) ? (int) $row['subject_rank_class'] : null,
        'subject_rank_stream' => isset($row['subject_rank_stream']) ? (int) $row['subject_rank_stream'] : null,
        'teacher_remark' => $row['teacher_remark'],
        'academic_year_id' => (int) $row['academic_year_id'],
        'term_id' => (int) $row['term_id'],
        'status' => (string) $row['status'],
    ];
}

function term_result_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'student_id' => (int) $row['student_id'],
        'total_marks' => isset($row['total_marks']) && $row['total_marks'] !== null ? (float) $row['total_marks'] : null,
        'average_percentage' => isset($row['average_percentage']) && $row['average_percentage'] !== null ? (float) $row['average_percentage'] : null,
        'total_points' => isset($row['total_points']) && $row['total_points'] !== null ? (float) $row['total_points'] : null,
        'overall_grade' => $row['overall_grade'],
        'class_position' => isset($row['class_position']) ? (int) $row['class_position'] : null,
        'stream_position' => isset($row['stream_position']) ? (int) $row['stream_position'] : null,
        'promotion_status' => $row['promotion_status'],
        'promotion_override_reason' => $row['promotion_override_reason'],
        'teacher_comment' => $row['teacher_comment'],
        'dos_comment' => $row['dos_comment'],
        'principal_comment' => $row['principal_comment'],
        'academic_year_id' => (int) $row['academic_year_id'],
        'term_id' => (int) $row['term_id'],
        'status' => (string) $row['status'],
    ];
}

function annual_result_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'student_id' => (int) $row['student_id'],
        'average_percentage' => isset($row['average_percentage']) && $row['average_percentage'] !== null ? (float) $row['average_percentage'] : null,
        'total_points' => isset($row['total_points']) && $row['total_points'] !== null ? (float) $row['total_points'] : null,
        'final_grade' => $row['final_grade'],
        'promotion_status' => $row['promotion_status'],
        'promotion_override_reason' => $row['promotion_override_reason'],
        'academic_year_id' => (int) $row['academic_year_id'],
        'status' => (string) $row['status'],
    ];
}

// ============================================================
// Ranking
// ============================================================

// Standard competition ranking (1-2-2-4): ties share a rank, the next
// distinct (lower) score's rank equals its position in the sorted list,
// so a rank is never "used up" by a tie. $scores is [id => numeric score],
// higher score = better rank.
function compute_competition_ranks(array $scores): array
{
    arsort($scores, SORT_NUMERIC);

    $ranks = [];
    $position = 0;
    $lastScore = null;
    $lastRank = 0;
    foreach ($scores as $id => $score) {
        $position++;
        if ($lastScore === null || $score < $lastScore) {
            $lastRank = $position;
        }
        $ranks[$id] = $lastRank;
        $lastScore = $score;
    }

    return $ranks;
}

// ============================================================
// Student / class lookups
// ============================================================

function get_student_stream_map(mysqli $conn, int $classId, int $academicYearId): array
{
    $stmt = mysqli_prepare($conn, 'SELECT student_id, stream_id FROM student_enrollments WHERE class_id = ? AND academic_year_id = ? AND is_current = 1 AND is_deleted = 0');
    mysqli_stmt_bind_param($stmt, 'ii', $classId, $academicYearId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $map = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $map[(int) $row['student_id']] = $row['stream_id'] !== null ? (int) $row['stream_id'] : 0;
        }
    }
    mysqli_stmt_close($stmt);

    return $map;
}

function get_student_education_level(mysqli $conn, int $studentId, int $academicYearId): ?string
{
    $sql = 'SELECT c.education_level
            FROM student_enrollments e
            JOIN classes c ON c.id = e.class_id
            WHERE e.student_id = ? AND e.academic_year_id = ? AND e.is_current = 1 AND e.is_deleted = 0
            LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $studentId, $academicYearId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? (string) $row['education_level'] : null;
}

// True if $userId is the current homeroom Class Teacher (class_teachers
// assignment from Academic Structure) for $classId this academic year --
// distinct from being a subject teacher there. Used to grant a homeroom
// teacher read-only visibility into every subject's results for their own
// class, even subjects they don't personally teach. Editing marks stays
// governed entirely by class_subjects/teacher_allocations ownership
// (marks_user_can_access_exam_subject() in marks_service.php), which this
// function has no bearing on -- a class teacher who doesn't teach a given
// subject still cannot enter or change marks for it.
function is_class_teacher_for_class(mysqli $conn, int $userId, int $classId, int $academicYearId): bool
{
    $stmt = mysqli_prepare($conn, 'SELECT 1 FROM class_teachers WHERE class_id = ? AND academic_year_id = ? AND user_id = ? AND is_current = 1 AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'iii', $classId, $academicYearId, $userId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row !== null;
}

function get_class_subjects_for_year(mysqli $conn, int $classId, int $academicYearId): array
{
    $sql = "SELECT cs.*, s.name AS subject_name
            FROM class_subjects cs
            JOIN subjects s ON s.id = cs.subject_id
            WHERE cs.class_id = ? AND cs.academic_year_id = ? AND cs.status = 'active' AND cs.is_deleted = 0
            ORDER BY s.name ASC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $classId, $academicYearId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = class_subject_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_class_size_for_term(mysqli $conn, int $classId, int $termId): int
{
    $term = get_term($conn, $termId);
    if ($term === null) {
        return 0;
    }

    return count(get_exam_class_roster($conn, $classId, (int) $term['academic_year_id']));
}

// ============================================================
// Locked exam subjects (the results-eligibility gate)
// ============================================================

// Only DOS-approved (locked) marks count toward results -- this is the
// hard dependency the marks workflow phase guarantees.
function get_locked_exam_subjects_for_term(mysqli $conn, int $classId, int $termId): array
{
    $sql = "SELECT es.id, es.class_subject_id, es.max_marks, ex.exam_type_id
            FROM exam_subjects es
            JOIN exams ex ON ex.id = es.exam_id
            JOIN class_subjects cs ON cs.id = es.class_subject_id
            JOIN mark_submissions ms ON ms.exam_subject_id = es.id
            WHERE cs.class_id = ? AND ex.term_id = ? AND es.is_deleted = 0
              AND ms.status IN ('dos_approved', 'locked')";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $classId, $termId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = [
                'id' => (int) $row['id'],
                'class_subject_id' => (int) $row['class_subject_id'],
                'max_marks' => (float) $row['max_marks'],
                'exam_type_id' => (int) $row['exam_type_id'],
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_class_term_readiness(mysqli $conn, int $classId, int $termId): array
{
    $sql = "SELECT COUNT(*) AS total, SUM(CASE WHEN ms.status IN ('dos_approved', 'locked') THEN 1 ELSE 0 END) AS locked
            FROM exam_subjects es
            JOIN exams ex ON ex.id = es.exam_id
            JOIN class_subjects cs ON cs.id = es.class_subject_id
            LEFT JOIN mark_submissions ms ON ms.exam_subject_id = es.id
            WHERE cs.class_id = ? AND ex.term_id = ? AND es.is_deleted = 0";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $classId, $termId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    $total = (int) ($row['total'] ?? 0);
    $locked = (int) ($row['locked'] ?? 0);

    return ['total' => $total, 'locked' => $locked, 'ready' => $total > 0 && $total === $locked];
}

// ============================================================
// mark_entries lookup for the weighting engine
// ============================================================

function get_marks_by_exam_subject_and_student(mysqli $conn, array $examSubjectIds): array
{
    if (empty($examSubjectIds)) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($examSubjectIds), '?'));
    $types = str_repeat('i', count($examSubjectIds));
    $sql = "SELECT exam_subject_id, student_id, marks_obtained, is_absent FROM mark_entries WHERE exam_subject_id IN ($placeholders)";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, $types, ...$examSubjectIds);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $map = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $examSubjectId = (int) $row['exam_subject_id'];
            $studentId = (int) $row['student_id'];
            $isAbsent = ((int) $row['is_absent']) === 1;
            $map[$examSubjectId][$studentId] = $isAbsent || $row['marks_obtained'] === null ? 0.0 : (float) $row['marks_obtained'];
        }
    }
    mysqli_stmt_close($stmt);

    return $map;
}

// ============================================================
// Subject results
// ============================================================

function upsert_subject_result(mysqli $conn, int $actorUserId, int $studentId, int $classSubjectId, int $academicYearId, int $termId, float $weightedPercentage, string $gradeLetter, ?float $gradePoint, bool $isPass): bool
{
    $sql = 'INSERT INTO subject_results (student_id, class_subject_id, weighted_percentage, grade_letter, grade_point, is_pass, academic_year_id, term_id, status, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, \'final\', ?)
            ON DUPLICATE KEY UPDATE weighted_percentage = VALUES(weighted_percentage), grade_letter = VALUES(grade_letter),
                grade_point = VALUES(grade_point), is_pass = VALUES(is_pass), status = \'final\', updated_at = CURRENT_TIMESTAMP';
    $isPassInt = $isPass ? 1 : 0;
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'iidsdiiii', $studentId, $classSubjectId, $weightedPercentage, $gradeLetter, $gradePoint, $isPassInt, $academicYearId, $termId, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    return $ok;
}

function rank_and_store_subject_positions(mysqli $conn, int $classSubjectId, int $termId): void
{
    $stmt = mysqli_prepare($conn, 'SELECT student_id, weighted_percentage FROM subject_results WHERE class_subject_id = ? AND term_id = ?');
    mysqli_stmt_bind_param($stmt, 'ii', $classSubjectId, $termId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $scores = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $scores[(int) $row['student_id']] = (float) $row['weighted_percentage'];
        }
    }
    mysqli_stmt_close($stmt);

    if (empty($scores)) {
        return;
    }

    $classSubject = get_class_subject($conn, $classSubjectId);
    if ($classSubject === null) {
        return;
    }

    $classRanks = compute_competition_ranks($scores);

    $streamMap = get_student_stream_map($conn, $classSubject['class_id'], $classSubject['academic_year_id']);
    $byStream = [];
    foreach ($scores as $studentId => $score) {
        $streamId = $streamMap[$studentId] ?? 0;
        $byStream[$streamId][$studentId] = $score;
    }
    $streamRanks = [];
    foreach ($byStream as $streamScores) {
        $streamRanks += compute_competition_ranks($streamScores);
    }

    $updateStmt = mysqli_prepare($conn, 'UPDATE subject_results SET subject_rank_class = ?, subject_rank_stream = ? WHERE class_subject_id = ? AND term_id = ? AND student_id = ?');
    foreach ($scores as $studentId => $score) {
        $classRank = $classRanks[$studentId];
        $streamRank = $streamRanks[$studentId] ?? null;
        mysqli_stmt_bind_param($updateStmt, 'iiiii', $classRank, $streamRank, $classSubjectId, $termId, $studentId);
        mysqli_stmt_execute($updateStmt);
    }
    mysqli_stmt_close($updateStmt);
}

// Weights each locked exam_subject's percentage by exam_type_weights for
// the class's education level, normalized only over the exam types
// actually present this term (a type with no locked exam_subject yet
// simply is not counted -- a student isn't penalized for an exam that
// hasn't happened). Within a type, multiple locked exam_subjects (e.g. two
// CATs) are averaged before weighting. A present-but-unmarked/absent
// student scores 0 for that component, same as everyone else who sat it.
function generate_subject_results_for_term(mysqli $conn, int $actorUserId, int $classId, int $termId): array
{
    $term = get_term($conn, $termId);
    if ($term === null) {
        return ['success' => false, 'message' => 'Term not found.'];
    }
    $academicYearId = (int) $term['academic_year_id'];

    $lockedExamSubjects = get_locked_exam_subjects_for_term($conn, $classId, $termId);
    if (empty($lockedExamSubjects)) {
        return ['success' => false, 'message' => 'No DOS-approved (locked) marks found for this class and term yet.'];
    }

    $byClassSubject = [];
    foreach ($lockedExamSubjects as $es) {
        $byClassSubject[$es['class_subject_id']][$es['exam_type_id']][] = $es;
    }

    $roster = get_exam_class_roster($conn, $classId, $academicYearId);
    $studentIds = array_column($roster, 'student_id');
    if (empty($studentIds)) {
        return ['success' => false, 'message' => 'No students enrolled in this class.'];
    }

    $classRow = get_school_class($conn, $classId);
    $educationLevel = $classRow['education_level'] ?? 'mixed';

    $weights = get_exam_type_weights($conn, $educationLevel);
    $weightByType = [];
    foreach ($weights as $w) {
        $weightByType[$w['exam_type_id']] = $w['weight_percent'];
    }

    $scale = get_default_grading_scale_for_level($conn, $educationLevel);
    $scaleId = $scale['id'] ?? null;

    $subjectsProcessed = 0;
    foreach ($byClassSubject as $classSubjectId => $typeGroups) {
        $examSubjectIds = [];
        foreach ($typeGroups as $rows) {
            foreach ($rows as $r) {
                $examSubjectIds[] = $r['id'];
            }
        }
        $marksMap = get_marks_by_exam_subject_and_student($conn, $examSubjectIds);

        foreach ($studentIds as $studentId) {
            $weightedSum = 0.0;
            $totalWeight = 0.0;
            $simpleSum = 0.0;
            $simpleCount = 0;

            foreach ($typeGroups as $examTypeId => $rows) {
                $pctSum = 0.0;
                $n = 0;
                foreach ($rows as $r) {
                    $mark = $marksMap[$r['id']][$studentId] ?? 0.0;
                    $pctSum += $r['max_marks'] > 0 ? ($mark / $r['max_marks']) * 100 : 0.0;
                    $n++;
                }
                $typePct = $n > 0 ? $pctSum / $n : 0.0;
                $weight = (float) ($weightByType[$examTypeId] ?? 0);

                $weightedSum += $typePct * $weight;
                $totalWeight += $weight;
                $simpleSum += $typePct;
                $simpleCount++;
            }

            $finalPct = $totalWeight > 0 ? ($weightedSum / $totalWeight) : ($simpleCount > 0 ? $simpleSum / $simpleCount : 0.0);
            $finalPct = round($finalPct, 2);

            $grade = resolve_grade_for_score($conn, $scaleId, $finalPct);
            upsert_subject_result($conn, $actorUserId, $studentId, $classSubjectId, $academicYearId, $termId, $finalPct, $grade['grade_letter'], $grade['grade_point'], $grade['is_pass']);
        }

        rank_and_store_subject_positions($conn, $classSubjectId, $termId);
        $subjectsProcessed++;
    }

    insert_audit_log($conn, $actorUserId, 'RESULTS_SUBJECT_GENERATE', 'subject_results', null, null, ['class_id' => $classId, 'term_id' => $termId, 'subjects_processed' => $subjectsProcessed]);

    return ['success' => true, 'message' => "Generated subject results for $subjectsProcessed subject(s) across " . count($studentIds) . ' student(s).'];
}

// ============================================================
// Term results
// ============================================================

function upsert_term_result(mysqli $conn, int $actorUserId, int $studentId, int $academicYearId, int $termId, float $totalMarks, float $averagePercentage, ?float $totalPoints, string $overallGrade, ?int $classPosition, ?int $streamPosition, string $promotionStatus): bool
{
    $sql = 'INSERT INTO term_results (student_id, total_marks, average_percentage, total_points, overall_grade, class_position, stream_position, promotion_status, academic_year_id, term_id, status, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'final\', ?)
            ON DUPLICATE KEY UPDATE total_marks = VALUES(total_marks), average_percentage = VALUES(average_percentage),
                total_points = VALUES(total_points), overall_grade = VALUES(overall_grade), class_position = VALUES(class_position),
                stream_position = VALUES(stream_position), promotion_status = VALUES(promotion_status), status = \'final\', updated_at = CURRENT_TIMESTAMP';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'idddsiisiii', $studentId, $totalMarks, $averagePercentage, $totalPoints, $overallGrade, $classPosition, $streamPosition, $promotionStatus, $academicYearId, $termId, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    return $ok;
}

function generate_term_results(mysqli $conn, int $actorUserId, int $classId, int $termId): array
{
    $term = get_term($conn, $termId);
    if ($term === null) {
        return ['success' => false, 'message' => 'Term not found.'];
    }
    $academicYearId = (int) $term['academic_year_id'];

    $classRow = get_school_class($conn, $classId);
    $educationLevel = $classRow['education_level'] ?? 'mixed';
    $isALevel = $educationLevel === 'a_level';

    $roster = get_exam_class_roster($conn, $classId, $academicYearId);
    $studentIds = array_column($roster, 'student_id');
    if (empty($studentIds)) {
        return ['success' => false, 'message' => 'No students enrolled in this class.'];
    }

    $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
    $types = str_repeat('i', count($studentIds));
    $sql = "SELECT student_id, weighted_percentage, grade_point FROM subject_results sr
            JOIN class_subjects cs ON cs.id = sr.class_subject_id
            WHERE cs.class_id = ? AND sr.term_id = ? AND sr.student_id IN ($placeholders)";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii' . $types, $classId, $termId, ...$studentIds);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $byStudent = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $sid = (int) $row['student_id'];
            $byStudent[$sid]['pct_sum'] = ($byStudent[$sid]['pct_sum'] ?? 0) + (float) $row['weighted_percentage'];
            $byStudent[$sid]['points_sum'] = ($byStudent[$sid]['points_sum'] ?? 0) + (float) ($row['grade_point'] ?? 0);
            $byStudent[$sid]['n'] = ($byStudent[$sid]['n'] ?? 0) + 1;
        }
    }
    mysqli_stmt_close($stmt);

    if (empty($byStudent)) {
        return ['success' => false, 'message' => 'No subject results found for this class and term. Generate subject results first.'];
    }

    $studentTotals = [];
    foreach ($byStudent as $sid => $t) {
        $n = $t['n'];
        $studentTotals[$sid] = [
            'total_marks' => round($t['pct_sum'], 2),
            'average' => $n > 0 ? round($t['pct_sum'] / $n, 2) : 0.0,
            'total_points' => round($t['points_sum'], 2),
        ];
    }

    $rankScores = [];
    foreach ($studentTotals as $sid => $t) {
        $rankScores[$sid] = $isALevel ? $t['total_points'] : $t['average'];
    }
    $classRanks = compute_competition_ranks($rankScores);

    $streamMap = get_student_stream_map($conn, $classId, $academicYearId);
    $byStream = [];
    foreach ($rankScores as $sid => $score) {
        $streamId = $streamMap[$sid] ?? 0;
        $byStream[$streamId][$sid] = $score;
    }
    $streamRanks = [];
    foreach ($byStream as $streamScores) {
        $streamRanks += compute_competition_ranks($streamScores);
    }

    foreach ($studentTotals as $sid => $t) {
        $promo = determine_promotion_status($conn, $educationLevel, $t['average'], $t['total_points']);
        upsert_term_result(
            $conn,
            $actorUserId,
            $sid,
            $academicYearId,
            $termId,
            $t['total_marks'],
            $t['average'],
            $t['total_points'],
            $promo['label'],
            $classRanks[$sid],
            $streamRanks[$sid] ?? null,
            $promo['status']
        );
    }

    insert_audit_log($conn, $actorUserId, 'RESULTS_TERM_GENERATE', 'term_results', null, null, ['class_id' => $classId, 'term_id' => $termId, 'students' => count($studentTotals)]);

    return ['success' => true, 'message' => 'Generated term results for ' . count($studentTotals) . ' student(s).'];
}

// ============================================================
// Annual results
// ============================================================

function upsert_annual_result(mysqli $conn, int $actorUserId, int $studentId, int $academicYearId, float $averagePercentage, ?float $totalPoints, string $finalGrade, string $promotionStatus): bool
{
    $sql = 'INSERT INTO annual_results (student_id, average_percentage, total_points, final_grade, promotion_status, academic_year_id, status, created_by)
            VALUES (?, ?, ?, ?, ?, ?, \'final\', ?)
            ON DUPLICATE KEY UPDATE average_percentage = VALUES(average_percentage), total_points = VALUES(total_points),
                final_grade = VALUES(final_grade), promotion_status = VALUES(promotion_status), status = \'final\', updated_at = CURRENT_TIMESTAMP';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'iddssii', $studentId, $averagePercentage, $totalPoints, $finalGrade, $promotionStatus, $academicYearId, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    return $ok;
}

function generate_annual_results(mysqli $conn, int $actorUserId, int $academicYearId): array
{
    $terms = get_terms_for_year($conn, $academicYearId);
    $termIds = array_column($terms, 'id');
    if (empty($termIds)) {
        return ['success' => false, 'message' => 'No terms found for this academic year.'];
    }

    $placeholders = implode(',', array_fill(0, count($termIds), '?'));
    $types = str_repeat('i', count($termIds));
    $sql = "SELECT student_id, average_percentage, total_points FROM term_results WHERE term_id IN ($placeholders) AND status != 'draft'";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, $types, ...$termIds);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $byStudent = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $sid = (int) $row['student_id'];
            $byStudent[$sid]['avg_sum'] = ($byStudent[$sid]['avg_sum'] ?? 0) + (float) $row['average_percentage'];
            $byStudent[$sid]['points_sum'] = ($byStudent[$sid]['points_sum'] ?? 0) + (float) ($row['total_points'] ?? 0);
            $byStudent[$sid]['n'] = ($byStudent[$sid]['n'] ?? 0) + 1;
        }
    }
    mysqli_stmt_close($stmt);

    if (empty($byStudent)) {
        return ['success' => false, 'message' => 'No finalized term results found for this academic year yet.'];
    }

    $processed = 0;
    foreach ($byStudent as $sid => $t) {
        $n = max(1, $t['n']);
        $avg = round($t['avg_sum'] / $n, 2);
        $avgPoints = round($t['points_sum'] / $n, 2);
        $educationLevel = get_student_education_level($conn, $sid, $academicYearId) ?? 'mixed';
        $promo = determine_promotion_status($conn, $educationLevel, $avg, $avgPoints);
        upsert_annual_result($conn, $actorUserId, $sid, $academicYearId, $avg, $avgPoints, $promo['label'], $promo['status']);
        $processed++;
    }

    insert_audit_log($conn, $actorUserId, 'RESULTS_ANNUAL_GENERATE', 'annual_results', null, null, ['academic_year_id' => $academicYearId, 'students' => $processed]);

    return ['success' => true, 'message' => "Generated annual results for $processed student(s)."];
}

// ============================================================
// Overrides / comments
// ============================================================

function override_promotion_status(mysqli $conn, int $actorUserId, int $termResultId, string $newStatus, string $reason): array
{
    if (!in_array($newStatus, PROMOTION_STATUSES, true)) {
        return ['success' => false, 'message' => 'Invalid promotion status.'];
    }

    $stmt = mysqli_prepare($conn, 'SELECT * FROM term_results WHERE id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $termResultId);
    mysqli_stmt_execute($stmt);
    $before = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if ($before === null) {
        return ['success' => false, 'message' => 'Term result not found.'];
    }

    $reason = normalize_string($reason, 255);

    mysqli_begin_transaction($conn);
    $updateStmt = mysqli_prepare($conn, 'UPDATE term_results SET promotion_status = ?, promotion_override_reason = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($updateStmt, 'ssi', $newStatus, $reason, $termResultId);
    $ok = mysqli_stmt_execute($updateStmt);
    mysqli_stmt_close($updateStmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to override promotion status.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'PROMOTION_OVERRIDE', 'term_results', $termResultId, ['promotion_status' => $before['promotion_status']], ['promotion_status' => $newStatus, 'reason' => $reason]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to override promotion status.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Promotion status overridden.'];
}

function update_term_result_comment(mysqli $conn, int $actorUserId, int $termResultId, string $field, string $comment): array
{
    $allowedFields = ['teacher_comment', 'dos_comment', 'principal_comment'];
    if (!in_array($field, $allowedFields, true)) {
        return ['success' => false, 'message' => 'Invalid comment field.'];
    }

    $comment = normalize_string($comment, 255);

    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, "UPDATE term_results SET $field = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
    mysqli_stmt_bind_param($stmt, 'si', $comment, $termResultId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to save comment.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'RESULTS_COMMENT_UPDATE', 'term_results', $termResultId, null, [$field => $comment]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to save comment.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Comment saved.'];
}

// ============================================================
// Reads
// ============================================================

function get_student_term_result(mysqli $conn, int $studentId, int $termId): ?array
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM term_results WHERE student_id = ? AND term_id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'ii', $studentId, $termId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? term_result_row_to_array($row) : null;
}

function get_student_annual_result(mysqli $conn, int $studentId, int $academicYearId): ?array
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM annual_results WHERE student_id = ? AND academic_year_id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'ii', $studentId, $academicYearId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? annual_result_row_to_array($row) : null;
}

function get_student_subject_results(mysqli $conn, int $studentId, int $termId): array
{
    $sql = 'SELECT sr.*, s.name AS subject_name
            FROM subject_results sr
            JOIN class_subjects cs ON cs.id = sr.class_subject_id
            JOIN subjects s ON s.id = cs.subject_id
            WHERE sr.student_id = ? AND sr.term_id = ?
            ORDER BY s.name ASC';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $studentId, $termId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = subject_result_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_student_result_history(mysqli $conn, int $studentId): array
{
    $sql = "SELECT tr.*, t.name AS term_name, ay.name AS academic_year_name
            FROM term_results tr
            JOIN terms t ON t.id = tr.term_id
            JOIN academic_years ay ON ay.id = tr.academic_year_id
            WHERE tr.student_id = ? AND tr.status != 'draft'
            ORDER BY ay.start_date DESC, t.term_order DESC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $studentId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $item = term_result_row_to_array($row);
            $item['term_name'] = $row['term_name'];
            $item['academic_year_name'] = $row['academic_year_name'];
            $rows[] = $item;
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

// ============================================================
// Dashboards / analysis (computed live, never cached)
// ============================================================

function get_class_performance_analysis(mysqli $conn, int $classId, int $termId): array
{
    $sql = "SELECT tr.*, CONCAT_WS(' ', s.first_name, NULLIF(s.middle_name, ''), s.last_name) AS student_name, s.admission_number
            FROM term_results tr
            JOIN students s ON s.id = tr.student_id
            JOIN student_enrollments e ON e.student_id = tr.student_id AND e.is_current = 1 AND e.is_deleted = 0
            WHERE e.class_id = ? AND tr.term_id = ? AND tr.status != 'draft'
            ORDER BY tr.average_percentage DESC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $classId, $termId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $students = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $item = term_result_row_to_array($row);
            $item['student_name'] = $row['student_name'];
            $item['admission_number'] = $row['admission_number'];
            $students[] = $item;
        }
    }
    mysqli_stmt_close($stmt);

    $n = count($students);
    $sumAvg = 0;
    $passCount = 0;
    $gradeCounts = [];
    foreach ($students as $s) {
        $sumAvg += $s['average_percentage'] ?? 0;
        if (($s['average_percentage'] ?? 0) >= 50) {
            $passCount++;
        }
        $grade = $s['overall_grade'] ?? 'N/A';
        $gradeCounts[$grade] = ($gradeCounts[$grade] ?? 0) + 1;
    }

    return [
        'students' => $students,
        'class_average' => $n > 0 ? round($sumAvg / $n, 1) : null,
        'highest' => $students[0] ?? null,
        'lowest' => $n > 0 ? $students[$n - 1] : null,
        'pass_rate' => $n > 0 ? round(($passCount / $n) * 100, 1) : null,
        'fail_rate' => $n > 0 ? round((($n - $passCount) / $n) * 100, 1) : null,
        'grade_distribution' => $gradeCounts,
        'top_10' => array_slice($students, 0, 10),
        'bottom_10' => array_slice(array_reverse($students), 0, 10),
    ];
}

function get_class_subject_comparison(mysqli $conn, int $classId, int $termId): array
{
    $sql = "SELECT s.name AS subject_name, AVG(sr.weighted_percentage) AS avg_pct,
                SUM(CASE WHEN sr.is_pass = 1 THEN 1 ELSE 0 END) AS pass_count, COUNT(*) AS n
            FROM subject_results sr
            JOIN class_subjects cs ON cs.id = sr.class_subject_id
            JOIN subjects s ON s.id = cs.subject_id
            WHERE cs.class_id = ? AND sr.term_id = ?
            GROUP BY cs.subject_id, s.name
            ORDER BY avg_pct DESC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $classId, $termId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $n = (int) $row['n'];
            $rows[] = [
                'subject_name' => $row['subject_name'],
                'average' => round((float) $row['avg_pct'], 1),
                'pass_rate' => $n > 0 ? round(((int) $row['pass_count'] / $n) * 100, 1) : null,
                'entered_count' => $n,
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_subject_analysis(mysqli $conn, int $classSubjectId, int $termId): array
{
    $sql = "SELECT sr.*, CONCAT_WS(' ', s.first_name, NULLIF(s.middle_name, ''), s.last_name) AS student_name, s.admission_number
            FROM subject_results sr
            JOIN students s ON s.id = sr.student_id
            WHERE sr.class_subject_id = ? AND sr.term_id = ?
            ORDER BY sr.weighted_percentage DESC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $classSubjectId, $termId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $students = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $item = subject_result_row_to_array($row);
            $item['student_name'] = $row['student_name'];
            $item['admission_number'] = $row['admission_number'];
            $students[] = $item;
        }
    }
    mysqli_stmt_close($stmt);

    $n = count($students);
    $sum = 0;
    $passCount = 0;
    $gradeCounts = [];
    foreach ($students as $s) {
        $sum += $s['weighted_percentage'] ?? 0;
        if ($s['is_pass']) {
            $passCount++;
        }
        $grade = $s['grade_letter'] ?? 'N/A';
        $gradeCounts[$grade] = ($gradeCounts[$grade] ?? 0) + 1;
    }

    return [
        'students' => $students,
        'average' => $n > 0 ? round($sum / $n, 1) : null,
        'highest' => $students[0] ?? null,
        'lowest' => $n > 0 ? $students[$n - 1] : null,
        'pass_rate' => $n > 0 ? round(($passCount / $n) * 100, 1) : null,
        'fail_rate' => $n > 0 ? round((($n - $passCount) / $n) * 100, 1) : null,
        'grade_distribution' => $gradeCounts,
    ];
}
