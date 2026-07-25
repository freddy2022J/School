<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';

// Every report generation/export must record who ran it, which report, the
// filters used, and the export type -- insert_audit_log() already captures
// user/date/time/IP/browser (user_agent), so this just shapes the
// report-specific payload on top of it rather than adding a parallel log.
function log_report_view(mysqli $conn, int $userId, string $category, string $reportType, array $filters = [], ?string $exportType = null): void
{
    insert_audit_log($conn, $userId, $exportType !== null ? 'REPORT_EXPORT' : 'REPORT_VIEW', 'reports', null, null, [
        'category' => $category,
        'report_type' => $reportType,
        'filters' => $filters,
        'export_type' => $exportType,
    ]);
}

// Head of Department access (spec's "Head of Department" user-access tier)
// reuses the existing department_heads table -- same pattern already
// established in marks_workflow_service.php's is_hod_for_class_subject().
// There is no separate 'hod' role; a teacher who currently heads a
// department simply also sees that one department's staff/subject reports.
function get_headed_department_id(mysqli $conn, int $userId): ?int
{
    $stmt = mysqli_prepare($conn, 'SELECT department_id FROM department_heads WHERE user_id = ? AND is_current = 1 AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? (int) $row['department_id'] : null;
}

function csv_export(string $filename, array $headers, array $rows, array $keys): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fputcsv($out, $headers);
    foreach ($rows as $row) {
        $line = [];
        foreach ($keys as $key) {
            $line[] = $row[$key] ?? '';
        }
        fputcsv($out, $line);
    }
    fclose($out);
}
