<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'staff_reports.view', false);
$canExport = user_has_permission($conn, $userId, 'reports.export');
$roleCode = get_user_role_code($conn, $userId);

// Head of Department access (spec's "Head of Department" tier) reuses the
// department_heads table, same as marks_workflow_service.php -- a teacher
// who is not currently heading any department has nothing to see here.
$restrictToDepartmentId = null;
if ($roleCode === 'teacher') {
    $restrictToDepartmentId = get_headed_department_id($conn, $userId);
    if ($restrictToDepartmentId === null) {
        http_response_code(403);
        exit('Access denied: Staff Reports are available to department heads only.');
    }
}

$reportTypes = [
    'directory' => 'Staff Directory', 'department' => 'Department Report', 'teacher_allocation' => 'Teacher Allocation',
    'employment' => 'Employment Report', 'role_summary' => 'Role Summary',
];
$reportType = (string) ($_GET['report'] ?? 'directory');
if (!array_key_exists($reportType, $reportTypes)) {
    $reportType = 'directory';
}

$filters = ['search' => (string) ($_GET['search'] ?? ''), 'department_id' => $restrictToDepartmentId ?? (int) ($_GET['department_id'] ?? 0)];

$columns = [];
$data = [];

switch ($reportType) {
    case 'department':
        $data = get_department_staff_report($conn);
        if ($restrictToDepartmentId !== null) {
            $deptName = mysqli_fetch_assoc(mysqli_query($conn, 'SELECT name FROM departments WHERE id = ' . (int) $restrictToDepartmentId))['name'] ?? '';
            $data = array_values(array_filter($data, fn ($d) => $d['department_name'] === $deptName));
        }
        $columns = ['department_name' => 'Department', 'head_name' => 'Head', 'staff_count' => 'Staff Count'];
        break;
    case 'teacher_allocation':
        $data = get_teacher_allocation_report($conn);
        $columns = ['teacher_name' => 'Teacher', 'class_count' => 'Classes', 'subject_count' => 'Subjects', 'allocation_count' => 'Allocations'];
        break;
    case 'employment':
        $data = get_employment_report($conn);
        if ($restrictToDepartmentId !== null) {
            $deptName = mysqli_fetch_assoc(mysqli_query($conn, 'SELECT name FROM departments WHERE id = ' . (int) $restrictToDepartmentId))['name'] ?? '';
            $data = array_values(array_filter($data, fn ($d) => $d['department_name'] === $deptName));
        }
        $columns = ['full_name' => 'Name', 'employment_type' => 'Type', 'position' => 'Position', 'department_name' => 'Department', 'joining_date' => 'Joining Date'];
        break;
    case 'role_summary':
        foreach (get_users_by_role($conn) as $r) {
            $data[] = ['role_name' => $r['role_name'], 'count' => $r['count']];
        }
        $columns = ['role_name' => 'Role', 'count' => 'Users'];
        break;
    case 'directory':
    default:
        $data = get_staff_directory($conn, $filters);
        $columns = ['employee_id' => 'Employee ID', 'full_name' => 'Name', 'role_name' => 'Role', 'department_name' => 'Department', 'email' => 'Email', 'is_active' => 'Status'];
        break;
}

if ($canExport && ($_GET['export'] ?? '') === 'csv') {
    csv_export('staff_' . $reportType . '.csv', array_values($columns), $data, array_keys($columns));
    log_report_view($conn, $userId, 'staff_reports', $reportType, $filters, 'csv');
    exit;
}
log_report_view($conn, $userId, 'staff_reports', $reportType, $filters);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Staff Reports';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Staff Reports</h1>
            <div class="flex items-center gap-3">
                <?php if ($canExport): ?><a href="?<?= h(http_build_query(['report' => $reportType, 'export' => 'csv'])) ?>" class="text-sm text-blue-700 hover:underline">Export CSV</a><?php endif; ?>
                <button onclick="window.print()" class="text-sm text-blue-700 hover:underline">Print</button>
            </div>
        </div>

        <?php if ($restrictToDepartmentId !== null): ?>
            <div class="bg-blue-50 text-blue-800 text-sm rounded-xl p-3 mb-4">Showing your department only (Head of Department access).</div>
        <?php endif; ?>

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
