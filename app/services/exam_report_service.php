<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';

// Exam schedule/calendar/conflicts/eligibility/invigilator-load reporting
// already exists at modules/exams/reports.php (permission exam_reports.view,
// pre-seeded ahead of this phase) -- reused as-is via a link from the
// Reports hub, not rebuilt. This file adds the one thing that page doesn't
// have: per-exam mark statistics (participation/average/highest/lowest),
// computed from mark_entries (the actual per-exam-subject scores), since
// subject_results is a term-level aggregate across possibly several exams.

function get_exam_statistics(mysqli $conn, int $examId): array
{
    $sql = "SELECT
                COUNT(me.id) AS total_candidates,
                SUM(me.marks_obtained IS NOT NULL) AS marks_entered,
                SUM(me.is_absent = 1) AS absent_count,
                ROUND(AVG(me.marks_obtained), 2) AS average_marks,
                MAX(me.marks_obtained) AS highest_marks,
                MIN(me.marks_obtained) AS lowest_marks
            FROM mark_entries me
            JOIN exam_subjects es ON es.id = me.exam_subject_id
            WHERE es.exam_id = ?";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $examId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    $total = (int) ($row['total_candidates'] ?? 0);
    $entered = (int) ($row['marks_entered'] ?? 0);

    return [
        'total_candidates' => $total,
        'marks_entered' => $entered,
        'absent_count' => (int) ($row['absent_count'] ?? 0),
        'participation_rate' => $total > 0 ? round($entered / $total * 100, 1) : 0.0,
        'average_marks' => $row['average_marks'] !== null ? (float) $row['average_marks'] : null,
        'highest_marks' => $row['highest_marks'] !== null ? (float) $row['highest_marks'] : null,
        'lowest_marks' => $row['lowest_marks'] !== null ? (float) $row['lowest_marks'] : null,
    ];
}

function get_exam_subject_statistics(mysqli $conn, int $examId): array
{
    $sql = "SELECT sub.name AS subject_name, c.name AS class_name,
                ROUND(AVG(me.marks_obtained), 2) AS average_marks,
                MAX(me.marks_obtained) AS highest_marks, MIN(me.marks_obtained) AS lowest_marks,
                SUM(me.marks_obtained IS NOT NULL) AS marks_entered
            FROM mark_entries me
            JOIN exam_subjects es ON es.id = me.exam_subject_id
            JOIN class_subjects cs ON cs.id = es.class_subject_id
            JOIN subjects sub ON sub.id = cs.subject_id
            JOIN classes c ON c.id = cs.class_id
            WHERE es.exam_id = ?
            GROUP BY es.id, sub.name, c.name ORDER BY c.name, sub.name";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $examId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = [
            'subject_name' => $row['subject_name'], 'class_name' => $row['class_name'],
            'average_marks' => $row['average_marks'] !== null ? (float) $row['average_marks'] : null,
            'highest_marks' => $row['highest_marks'] !== null ? (float) $row['highest_marks'] : null,
            'lowest_marks' => $row['lowest_marks'] !== null ? (float) $row['lowest_marks'] : null,
            'marks_entered' => (int) $row['marks_entered'],
        ];
    }
    mysqli_stmt_close($stmt);

    return $rows;
}
