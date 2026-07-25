<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';

// Per-class/per-subject academic analysis already exists in
// results_service.php (get_class_performance_analysis, get_subject_analysis,
// get_class_subject_comparison) and is used as-is by modules/marks/*.php.
// This file only adds the school-wide views nothing else builds: rankings
// across classes/streams/departments, school-wide top/bottom performers,
// grade distribution, and a term-over-term trend.

function get_school_top_performers(mysqli $conn, int $termId, int $limit = 20): array
{
    $limit = max(1, min(100, $limit));
    $sql = "SELECT s.admission_number, s.first_name, s.last_name, c.name AS class_name,
                tr.average_percentage, tr.overall_grade, tr.class_position
            FROM term_results tr
            JOIN students s ON s.id = tr.student_id
            LEFT JOIN student_enrollments e ON e.student_id = tr.student_id AND e.is_current = 1 AND e.is_deleted = 0
            LEFT JOIN classes c ON c.id = e.class_id
            WHERE tr.term_id = ? AND tr.status = 'published'
            ORDER BY tr.average_percentage DESC LIMIT $limit";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $termId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    return academic_rows($result);
}

function get_school_bottom_performers(mysqli $conn, int $termId, int $limit = 20): array
{
    $limit = max(1, min(100, $limit));
    $sql = "SELECT s.admission_number, s.first_name, s.last_name, c.name AS class_name,
                tr.average_percentage, tr.overall_grade, tr.class_position
            FROM term_results tr
            JOIN students s ON s.id = tr.student_id
            LEFT JOIN student_enrollments e ON e.student_id = tr.student_id AND e.is_current = 1 AND e.is_deleted = 0
            LEFT JOIN classes c ON c.id = e.class_id
            WHERE tr.term_id = ? AND tr.status = 'published'
            ORDER BY tr.average_percentage ASC LIMIT $limit";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $termId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    return academic_rows($result);
}

function academic_rows($result): array
{
    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = [
            'admission_number' => $row['admission_number'],
            'full_name' => trim($row['first_name'] . ' ' . $row['last_name']),
            'class_name' => $row['class_name'] ?? '—',
            'average_percentage' => $row['average_percentage'] !== null ? (float) $row['average_percentage'] : null,
            'overall_grade' => $row['overall_grade'],
            'class_position' => $row['class_position'] !== null ? (int) $row['class_position'] : null,
        ];
    }

    return $rows;
}

function get_class_ranking(mysqli $conn, int $termId): array
{
    $sql = "SELECT c.name AS class_name, COUNT(tr.id) AS student_count, AVG(tr.average_percentage) AS avg_pct
            FROM term_results tr
            JOIN student_enrollments e ON e.student_id = tr.student_id AND e.is_current = 1 AND e.is_deleted = 0
            JOIN classes c ON c.id = e.class_id
            WHERE tr.term_id = ? AND tr.status = 'published'
            GROUP BY c.id, c.name ORDER BY avg_pct DESC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $termId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = ['name' => $row['class_name'], 'student_count' => (int) $row['student_count'], 'average_percentage' => round((float) $row['avg_pct'], 2)];
    }

    return $rows;
}

function get_stream_ranking(mysqli $conn, int $termId): array
{
    $sql = "SELECT cs.name AS stream_name, COUNT(tr.id) AS student_count, AVG(tr.average_percentage) AS avg_pct
            FROM term_results tr
            JOIN student_enrollments e ON e.student_id = tr.student_id AND e.is_current = 1 AND e.is_deleted = 0
            JOIN class_streams cs ON cs.id = e.stream_id
            WHERE tr.term_id = ? AND tr.status = 'published'
            GROUP BY cs.id, cs.name ORDER BY avg_pct DESC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $termId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = ['name' => $row['stream_name'], 'student_count' => (int) $row['student_count'], 'average_percentage' => round((float) $row['avg_pct'], 2)];
    }

    return $rows;
}

function get_department_ranking(mysqli $conn, int $termId): array
{
    $sql = "SELECT d.name AS department_name, COUNT(tr.id) AS student_count, AVG(tr.average_percentage) AS avg_pct
            FROM term_results tr
            JOIN student_enrollments e ON e.student_id = tr.student_id AND e.is_current = 1 AND e.is_deleted = 0
            JOIN classes c ON c.id = e.class_id
            JOIN departments d ON d.id = c.department_id
            WHERE tr.term_id = ? AND tr.status = 'published'
            GROUP BY d.id, d.name ORDER BY avg_pct DESC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $termId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = ['name' => $row['department_name'], 'student_count' => (int) $row['student_count'], 'average_percentage' => round((float) $row['avg_pct'], 2)];
    }

    return $rows;
}

function get_grade_distribution(mysqli $conn, int $termId): array
{
    $stmt = mysqli_prepare($conn, "SELECT overall_grade, COUNT(*) AS cnt FROM term_results
        WHERE term_id = ? AND status = 'published' AND overall_grade IS NOT NULL
        GROUP BY overall_grade ORDER BY cnt DESC");
    mysqli_stmt_bind_param($stmt, 'i', $termId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[(string) $row['overall_grade']] = (int) $row['cnt'];
    }

    return $rows;
}

function get_school_pass_fail_rate(mysqli $conn, int $termId): array
{
    $stmt = mysqli_prepare($conn, "SELECT
            SUM(promotion_status IN ('promoted', 'graduated')) AS pass_count,
            SUM(promotion_status IN ('repeat', 'conditional')) AS fail_count,
            COUNT(*) AS total
        FROM term_results WHERE term_id = ? AND status = 'published'");
    mysqli_stmt_bind_param($stmt, 'i', $termId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    $total = (int) ($row['total'] ?? 0);
    $pass = (int) ($row['pass_count'] ?? 0);
    $fail = (int) ($row['fail_count'] ?? 0);

    return [
        'total' => $total, 'pass_count' => $pass, 'fail_count' => $fail,
        'pass_rate' => $total > 0 ? round($pass / $total * 100, 1) : 0.0,
        'fail_rate' => $total > 0 ? round($fail / $total * 100, 1) : 0.0,
    ];
}

function get_academic_trend(mysqli $conn): array
{
    $sql = "SELECT t.name AS term_name, ay.name AS year_name, AVG(tr.average_percentage) AS avg_pct, COUNT(*) AS cnt
            FROM term_results tr
            JOIN terms t ON t.id = tr.term_id
            JOIN academic_years ay ON ay.id = tr.academic_year_id
            WHERE tr.status = 'published'
            GROUP BY tr.term_id, t.name, ay.name, t.term_order
            ORDER BY ay.name, t.term_order";
    $result = mysqli_query($conn, $sql);
    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = ['label' => $row['year_name'] . ' - ' . $row['term_name'], 'average_percentage' => round((float) $row['avg_pct'], 2), 'student_count' => (int) $row['cnt']];
    }

    return $rows;
}
