<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/class_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'student_reports.view', false);
$canExport = user_has_permission($conn, $userId, 'reports.export');

$reportTypes = [
    'list' => 'Student List', 'admission' => 'Admission Report', 'promotion' => 'Promotion Report',
    'transfer' => 'Transfer Report', 'graduation' => 'Graduation Report', 'parent_linking' => 'Parent Linking Report',
    'age_distribution' => 'Age Distribution', 'gender_distribution' => 'Gender Distribution', 'enrollment_trend' => 'Enrollment Trend',
];
$reportType = (string) ($_GET['report'] ?? 'list');
if (!array_key_exists($reportType, $reportTypes)) {
    $reportType = 'list';
}

$filters = ['search' => (string) ($_GET['search'] ?? ''), 'status' => (string) ($_GET['status'] ?? ''), 'gender' => (string) ($_GET['gender'] ?? ''), 'class_id' => (int) ($_GET['class_id'] ?? 0)];
$classes = get_classes($conn);
$stats = get_student_report_dashboard_stats($conn);

$columns = [];
$data = [];

switch ($reportType) {
    case 'admission':
        $data = get_admission_report($conn, $filters);
        $columns = ['admission_number' => 'Admission No.', 'full_name' => 'Name', 'gender' => 'Gender', 'admission_date' => 'Admission Date', 'admission_status' => 'Status'];
        break;
    case 'promotion':
        $data = get_promotion_transfer_report($conn, 'promoted');
        $columns = ['admission_number' => 'Admission No.', 'full_name' => 'Name', 'class_name' => 'Class', 'status' => 'Status', 'updated_at' => 'Date'];
        break;
    case 'transfer':
        $data = get_promotion_transfer_report($conn, 'transferred');
        $columns = ['admission_number' => 'Admission No.', 'full_name' => 'Name', 'class_name' => 'Class', 'status' => 'Status', 'updated_at' => 'Date'];
        break;
    case 'graduation':
        $data = get_graduation_report($conn);
        $columns = ['admission_number' => 'Admission No.', 'full_name' => 'Name', 'updated_at' => 'Graduation Date'];
        break;
    case 'parent_linking':
        $data = get_parent_linking_report($conn);
        $columns = ['admission_number' => 'Admission No.', 'full_name' => 'Name', 'parent_count' => 'Linked Parents'];
        break;
    case 'age_distribution':
        $dist = get_student_age_distribution($conn);
        foreach ($dist as $age => $cnt) {
            $data[] = ['age' => $age . ' years', 'count' => $cnt];
        }
        $columns = ['age' => 'Age', 'count' => 'Students'];
        break;
    case 'gender_distribution':
        $dist = get_student_gender_distribution($conn);
        foreach ($dist as $gender => $cnt) {
            $data[] = ['gender' => $gender, 'count' => $cnt];
        }
        $columns = ['gender' => 'Gender', 'count' => 'Students'];
        break;
    case 'enrollment_trend':
        $trend = get_student_enrollment_trend($conn);
        foreach ($trend as $year => $cnt) {
            $data[] = ['year' => $year, 'count' => $cnt];
        }
        $columns = ['year' => 'Academic Year', 'count' => 'Enrolled Students'];
        break;
    case 'list':
    default:
        $result = get_students($conn, $filters, 1, 500);
        foreach ($result['items'] as $s) {
            $data[] = [
                'admission_number' => $s['admission_number'], 'full_name' => trim($s['first_name'] . ' ' . $s['last_name']),
                'gender' => ucfirst($s['gender']), 'class_name' => $s['class_name'] ?? '—', 'status' => ucfirst($s['status']),
            ];
        }
        $columns = ['admission_number' => 'Admission No.', 'full_name' => 'Name', 'gender' => 'Gender', 'class_name' => 'Class', 'status' => 'Status'];
        break;
}

if ($canExport && ($_GET['export'] ?? '') === 'csv') {
    csv_export('student_' . $reportType . '.csv', array_values($columns), $data, array_keys($columns));
    log_report_view($conn, $userId, 'student_reports', $reportType, $filters, 'csv');
    exit;
}
log_report_view($conn, $userId, 'student_reports', $reportType, $filters);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Student Reports';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Student Reports</h1>
            <div class="flex items-center gap-3">
                <?php if ($canExport): ?><a href="?<?= h(http_build_query(array_merge($filters, ['report' => $reportType, 'export' => 'csv']))) ?>" class="text-sm text-blue-700 hover:underline">Export CSV</a><?php endif; ?>
                <button onclick="window.print()" class="text-sm text-blue-700 hover:underline">Print</button>
                <a href="?<?= h(http_build_query(['report' => $reportType])) ?>" class="text-sm text-slate-500 hover:underline">Refresh</a>
            </div>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-5 gap-3 mb-6">
            <div class="bg-white shadow rounded-xl p-3"><p class="text-xs text-slate-500">Total</p><p class="text-xl font-bold text-slate-800"><?= $stats['total_students'] ?></p></div>
            <div class="bg-white shadow rounded-xl p-3"><p class="text-xs text-slate-500">Male</p><p class="text-xl font-bold text-blue-700"><?= $stats['male_students'] ?></p></div>
            <div class="bg-white shadow rounded-xl p-3"><p class="text-xs text-slate-500">Female</p><p class="text-xl font-bold text-pink-700"><?= $stats['female_students'] ?></p></div>
            <div class="bg-white shadow rounded-xl p-3"><p class="text-xs text-slate-500">Active</p><p class="text-xl font-bold text-green-700"><?= $stats['active_students'] ?></p></div>
            <div class="bg-white shadow rounded-xl p-3"><p class="text-xs text-slate-500">Graduated</p><p class="text-xl font-bold text-slate-800"><?= $stats['graduated_students'] ?></p></div>
        </div>

        <div class="flex flex-wrap gap-2 mb-4">
            <?php foreach ($reportTypes as $key => $label): ?>
                <a href="?report=<?= h($key) ?>" class="px-3 py-1.5 rounded-lg text-sm <?= $reportType === $key ? 'bg-blue-800 text-white' : 'bg-white text-slate-600 hover:bg-slate-100 shadow' ?>"><?= h($label) ?></a>
            <?php endforeach; ?>
        </div>

        <?php if ($reportType === 'list'): ?>
        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            <input type="hidden" name="report" value="list">
            <input type="text" name="search" placeholder="Name, admission no..." value="<?= h($filters['search']) ?>" class="rounded-lg border-slate-300 text-sm lg:col-span-2">
            <select name="class_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All classes</option>
                <?php foreach ($classes as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $filters['class_id'] === (int) $c['id'] ? 'selected' : '' ?>><?= h($c['name']) ?></option><?php endforeach; ?>
            </select>
            <select name="gender" class="rounded-lg border-slate-300 text-sm">
                <option value="">All genders</option>
                <option value="male" <?= $filters['gender'] === 'male' ? 'selected' : '' ?>>Male</option>
                <option value="female" <?= $filters['gender'] === 'female' ? 'selected' : '' ?>>Female</option>
            </select>
            <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
        </form>
        <?php endif; ?>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50"><tr class="text-left text-slate-600"><?php foreach ($columns as $label): ?><th class="px-4 py-3"><?= h($label) ?></th><?php endforeach; ?></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($data)): ?><tr><td colspan="<?= count($columns) ?>" class="px-4 py-6 text-center text-slate-400">No data for this report.</td></tr><?php endif; ?>
                    <?php foreach ($data as $row): ?>
                        <tr><?php foreach (array_keys($columns) as $key): ?><td class="px-4 py-3 text-slate-700"><?= h((string) ($row[$key] ?? '')) ?></td><?php endforeach; ?></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
