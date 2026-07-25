<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/academic_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'academic_reports.view', false);
$canExport = user_has_permission($conn, $userId, 'reports.export');

$years = get_academic_years($conn);
$allTerms = [];
foreach ($years as $y) {
    $allTerms = array_merge($allTerms, get_terms_for_year($conn, (int) $y['id']));
}
$currentTerm = get_current_term($conn);
$termId = (int) ($_GET['term_id'] ?? ($currentTerm['id'] ?? 0));

$reportTypes = [
    'top_performers' => 'Top Performing Students', 'bottom_performers' => 'Lowest Performing Students',
    'class_ranking' => 'Class Ranking', 'stream_ranking' => 'Stream Ranking', 'department_ranking' => 'Department Ranking',
    'grade_distribution' => 'Grade Distribution', 'trend' => 'Academic Trend',
];
$reportType = (string) ($_GET['report'] ?? 'top_performers');
if (!array_key_exists($reportType, $reportTypes)) {
    $reportType = 'top_performers';
}

$passFail = $termId > 0 ? get_school_pass_fail_rate($conn, $termId) : ['pass_rate' => 0, 'fail_rate' => 0, 'total' => 0];

$columns = [];
$data = [];

if ($termId > 0) {
    switch ($reportType) {
        case 'bottom_performers':
            $data = get_school_bottom_performers($conn, $termId, 25);
            $columns = ['admission_number' => 'Admission No.', 'full_name' => 'Name', 'class_name' => 'Class', 'average_percentage' => 'Average %', 'overall_grade' => 'Grade'];
            break;
        case 'class_ranking':
            $data = get_class_ranking($conn, $termId);
            $columns = ['name' => 'Class', 'student_count' => 'Students', 'average_percentage' => 'Average %'];
            break;
        case 'stream_ranking':
            $data = get_stream_ranking($conn, $termId);
            $columns = ['name' => 'Stream', 'student_count' => 'Students', 'average_percentage' => 'Average %'];
            break;
        case 'department_ranking':
            $data = get_department_ranking($conn, $termId);
            $columns = ['name' => 'Department', 'student_count' => 'Students', 'average_percentage' => 'Average %'];
            break;
        case 'grade_distribution':
            $dist = get_grade_distribution($conn, $termId);
            foreach ($dist as $grade => $cnt) {
                $data[] = ['grade' => $grade, 'count' => $cnt];
            }
            $columns = ['grade' => 'Grade', 'count' => 'Students'];
            break;
        case 'trend':
            $data = get_academic_trend($conn);
            $columns = ['label' => 'Term', 'average_percentage' => 'Average %', 'student_count' => 'Students'];
            break;
        case 'top_performers':
        default:
            $data = get_school_top_performers($conn, $termId, 25);
            $columns = ['admission_number' => 'Admission No.', 'full_name' => 'Name', 'class_name' => 'Class', 'average_percentage' => 'Average %', 'overall_grade' => 'Grade'];
            break;
    }
}

if ($canExport && ($_GET['export'] ?? '') === 'csv') {
    csv_export('academic_' . $reportType . '.csv', array_values($columns), $data, array_keys($columns));
    log_report_view($conn, $userId, 'academic_reports', $reportType, ['term_id' => $termId], 'csv');
    exit;
}
log_report_view($conn, $userId, 'academic_reports', $reportType, ['term_id' => $termId]);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Academic Reports';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Academic Reports</h1>
            <div class="flex items-center gap-3">
                <?php if ($canExport): ?><a href="?<?= h(http_build_query(['term_id' => $termId, 'report' => $reportType, 'export' => 'csv'])) ?>" class="text-sm text-blue-700 hover:underline">Export CSV</a><?php endif; ?>
                <button onclick="window.print()" class="text-sm text-blue-700 hover:underline">Print</button>
            </div>
        </div>

        <div class="bg-blue-50 text-blue-800 text-sm rounded-xl p-4 mb-4 flex flex-wrap gap-4">
            <a href="/School/modules/marks/results_dashboard.php" class="hover:underline">Results Dashboard →</a>
            <a href="/School/modules/marks/class_performance.php" class="hover:underline">Class Performance →</a>
            <a href="/School/modules/marks/subject_analysis.php" class="hover:underline">Subject Analysis →</a>
        </div>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 flex items-center gap-3">
            <input type="hidden" name="report" value="<?= h($reportType) ?>">
            <label class="text-sm font-medium text-slate-700">Term</label>
            <select name="term_id" class="rounded-lg border-slate-300 text-sm">
                <?php foreach ($allTerms as $term): ?>
                    <option value="<?= (int) $term['id'] ?>" <?= $termId === (int) $term['id'] ? 'selected' : '' ?>><?= h($term['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">View</button>
        </form>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Students with Results</p><p class="text-2xl font-bold text-slate-800"><?= (int) $passFail['total'] ?></p></div>
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Pass Rate</p><p class="text-2xl font-bold text-green-700"><?= h((string) $passFail['pass_rate']) ?>%</p></div>
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Fail Rate</p><p class="text-2xl font-bold text-red-700"><?= h((string) $passFail['fail_rate']) ?>%</p></div>
        </div>

        <div class="flex flex-wrap gap-2 mb-4">
            <?php foreach ($reportTypes as $key => $label): ?>
                <a href="?<?= h(http_build_query(['term_id' => $termId, 'report' => $key])) ?>" class="px-3 py-1.5 rounded-lg text-sm <?= $reportType === $key ? 'bg-blue-800 text-white' : 'bg-white text-slate-600 hover:bg-slate-100 shadow' ?>"><?= h($label) ?></a>
            <?php endforeach; ?>
        </div>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50"><tr class="text-left text-slate-600"><?php foreach ($columns as $label): ?><th class="px-4 py-3"><?= h($label) ?></th><?php endforeach; ?></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($data)): ?><tr><td colspan="<?= max(1, count($columns)) ?>" class="px-4 py-6 text-center text-slate-400">No published results for this term yet.</td></tr><?php endif; ?>
                    <?php foreach ($data as $row): ?>
                        <tr><?php foreach (array_keys($columns) as $key): ?><td class="px-4 py-3 text-slate-700"><?= h((string) ($row[$key] ?? '')) ?></td><?php endforeach; ?></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
