<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'attendance_reports.view', false);
$canExport = user_has_permission($conn, $userId, 'reports.export');

$dateFrom = (string) ($_GET['date_from'] ?? date('Y-m-01'));
$dateTo = (string) ($_GET['date_to'] ?? date('Y-m-d'));

$reportTypes = [
    'class' => 'Class Attendance', 'department' => 'Department Attendance', 'trend' => 'Attendance Trend',
    'late' => 'Late Arrival Report', 'absence' => 'Absence Report',
];
$reportType = (string) ($_GET['report'] ?? 'class');
if (!array_key_exists($reportType, $reportTypes)) {
    $reportType = 'class';
}

$overall = get_attendance_percent_for_range($conn, $dateFrom, $dateTo);
$bestWorst = get_best_worst_attendance_class($conn, $dateFrom, $dateTo);

$columns = [];
$data = [];

switch ($reportType) {
    case 'department':
        $data = get_department_attendance_report($conn, $dateFrom, $dateTo);
        $columns = ['department_name' => 'Department', 'attendance_percent' => 'Attendance %'];
        break;
    case 'trend':
        $trend = get_attendance_trend($conn, $dateFrom, $dateTo);
        foreach ($trend as $month => $pct) {
            $data[] = ['month' => $month, 'attendance_percent' => $pct];
        }
        $columns = ['month' => 'Month', 'attendance_percent' => 'Attendance %'];
        break;
    case 'late':
        $data = get_late_arrival_report($conn, $dateFrom, $dateTo);
        $columns = ['admission_number' => 'Admission No.', 'full_name' => 'Student', 'class_name' => 'Class', 'session_date' => 'Date'];
        break;
    case 'absence':
        $data = get_absence_report($conn, $dateFrom, $dateTo);
        $columns = ['admission_number' => 'Admission No.', 'full_name' => 'Student', 'class_name' => 'Class', 'session_date' => 'Date'];
        break;
    case 'class':
    default:
        $data = get_class_attendance_report($conn, $dateFrom, $dateTo);
        $columns = ['class_name' => 'Class', 'attendance_percent' => 'Attendance %'];
        break;
}

if ($canExport && ($_GET['export'] ?? '') === 'csv') {
    csv_export('attendance_' . $reportType . '.csv', array_values($columns), $data, array_keys($columns));
    log_report_view($conn, $userId, 'attendance_reports', $reportType, ['date_from' => $dateFrom, 'date_to' => $dateTo], 'csv');
    exit;
}
log_report_view($conn, $userId, 'attendance_reports', $reportType, ['date_from' => $dateFrom, 'date_to' => $dateTo]);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Attendance Reports';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Attendance Reports</h1>
            <div class="flex items-center gap-3">
                <?php if ($canExport): ?><a href="?<?= h(http_build_query(['date_from' => $dateFrom, 'date_to' => $dateTo, 'report' => $reportType, 'export' => 'csv'])) ?>" class="text-sm text-blue-700 hover:underline">Export CSV</a><?php endif; ?>
                <button onclick="window.print()" class="text-sm text-blue-700 hover:underline">Print</button>
                <a href="/School/modules/attendance/history.php" class="text-sm text-slate-500 hover:underline">Per-Student History →</a>
            </div>
        </div>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 flex flex-wrap items-center gap-3">
            <input type="hidden" name="report" value="<?= h($reportType) ?>">
            <label class="text-sm text-slate-600">From</label>
            <input type="date" name="date_from" value="<?= h($dateFrom) ?>" class="rounded-lg border-slate-300 text-sm">
            <label class="text-sm text-slate-600">To</label>
            <input type="date" name="date_to" value="<?= h($dateTo) ?>" class="rounded-lg border-slate-300 text-sm">
            <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">View</button>
        </form>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">School Attendance %</p><p class="text-2xl font-bold text-blue-700"><?= $overall['percent'] !== null ? h((string) $overall['percent']) . '%' : '—' ?></p></div>
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Sessions Marked</p><p class="text-2xl font-bold text-slate-800"><?= (int) $overall['sessions_marked'] ?></p></div>
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Best Class</p><p class="text-lg font-bold text-green-700"><?= $bestWorst['best'] ? h($bestWorst['best']['class_name']) . ' (' . $bestWorst['best']['attendance_percent'] . '%)' : '—' ?></p></div>
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Worst Class</p><p class="text-lg font-bold text-red-700"><?= $bestWorst['worst'] ? h($bestWorst['worst']['class_name']) . ' (' . $bestWorst['worst']['attendance_percent'] . '%)' : '—' ?></p></div>
        </div>

        <div class="flex flex-wrap gap-2 mb-4">
            <?php foreach ($reportTypes as $key => $label): ?>
                <a href="?<?= h(http_build_query(['date_from' => $dateFrom, 'date_to' => $dateTo, 'report' => $key])) ?>" class="px-3 py-1.5 rounded-lg text-sm <?= $reportType === $key ? 'bg-blue-800 text-white' : 'bg-white text-slate-600 hover:bg-slate-100 shadow' ?>"><?= h($label) ?></a>
            <?php endforeach; ?>
        </div>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50"><tr class="text-left text-slate-600"><?php foreach ($columns as $label): ?><th class="px-4 py-3"><?= h($label) ?></th><?php endforeach; ?></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($data)): ?><tr><td colspan="<?= max(1, count($columns)) ?>" class="px-4 py-6 text-center text-slate-400">No data for this range.</td></tr><?php endif; ?>
                    <?php foreach ($data as $row): ?>
                        <tr><?php foreach (array_keys($columns) as $key): ?><td class="px-4 py-3 text-slate-700"><?= h((string) ($row[$key] ?? '')) ?></td><?php endforeach; ?></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
