<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'homework_reports.view', false);
$canExport = user_has_permission($conn, $userId, 'reports.export');

$reportTypes = [
    'class' => 'Class Homework Report', 'subject' => 'Subject Homework Report', 'teacher_activity' => 'Teacher Activity',
];
$reportType = (string) ($_GET['report'] ?? 'class');
if (!array_key_exists($reportType, $reportTypes)) {
    $reportType = 'class';
}

$statusSummary = get_homework_status_summary($conn);

$columns = [];
$data = [];

switch ($reportType) {
    case 'subject':
        $data = get_subject_homework_report($conn);
        $columns = ['subject_name' => 'Subject', 'homework_count' => 'Homework Count'];
        break;
    case 'teacher_activity':
        $data = get_teacher_homework_activity($conn);
        $columns = ['teacher_name' => 'Teacher', 'homework_count' => 'Total Created', 'published_count' => 'Published'];
        break;
    case 'class':
    default:
        $data = get_class_homework_report($conn);
        $columns = ['class_name' => 'Class', 'homework_count' => 'Homework Count'];
        break;
}

if ($canExport && ($_GET['export'] ?? '') === 'csv') {
    csv_export('homework_' . $reportType . '.csv', array_values($columns), $data, array_keys($columns));
    log_report_view($conn, $userId, 'homework_reports', $reportType, [], 'csv');
    exit;
}
log_report_view($conn, $userId, 'homework_reports', $reportType, []);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Homework Reports';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Homework Reports</h1>
            <div class="flex items-center gap-3">
                <?php if ($canExport): ?><a href="?<?= h(http_build_query(['report' => $reportType, 'export' => 'csv'])) ?>" class="text-sm text-blue-700 hover:underline">Export CSV</a><?php endif; ?>
                <button onclick="window.print()" class="text-sm text-blue-700 hover:underline">Print</button>
                <a href="/School/modules/homework/index.php" class="text-sm text-slate-500 hover:underline">Homework List →</a>
            </div>
        </div>

        <p class="text-xs text-slate-400 mb-4">Note: this system does not yet track individual student submissions, so submission/late-submission/completion-rate reports are not available -- only assignment-level reporting below.</p>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Draft</p><p class="text-2xl font-bold text-slate-800"><?= $statusSummary['draft'] ?></p></div>
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Published</p><p class="text-2xl font-bold text-green-700"><?= $statusSummary['published'] ?></p></div>
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Archived</p><p class="text-2xl font-bold text-slate-500"><?= $statusSummary['archived'] ?></p></div>
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Cancelled</p><p class="text-2xl font-bold text-red-700"><?= $statusSummary['cancelled'] ?></p></div>
        </div>

        <div class="flex flex-wrap gap-2 mb-4">
            <?php foreach ($reportTypes as $key => $label): ?>
                <a href="?report=<?= h($key) ?>" class="px-3 py-1.5 rounded-lg text-sm <?= $reportType === $key ? 'bg-blue-800 text-white' : 'bg-white text-slate-600 hover:bg-slate-100 shadow' ?>"><?= h($label) ?></a>
            <?php endforeach; ?>
        </div>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50"><tr class="text-left text-slate-600"><?php foreach ($columns as $label): ?><th class="px-4 py-3"><?= h($label) ?></th><?php endforeach; ?></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($data)): ?><tr><td colspan="<?= max(1, count($columns)) ?>" class="px-4 py-6 text-center text-slate-400">No data for this report.</td></tr><?php endif; ?>
                    <?php foreach ($data as $row): ?>
                        <tr><?php foreach (array_keys($columns) as $key): ?><td class="px-4 py-3 text-slate-700"><?= h((string) ($row[$key] ?? '')) ?></td><?php endforeach; ?></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
