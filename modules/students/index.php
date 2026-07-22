<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/student_service.php';
require_once __DIR__ . '/../../app/services/class_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'students.view', false);
$canEdit = user_has_permission($conn, $userId, 'students.edit');

$filters = [
    'search' => (string) ($_GET['search'] ?? ''),
    'gender' => (string) ($_GET['gender'] ?? ''),
    'status' => (string) ($_GET['status'] ?? ''),
    'class_id' => (string) ($_GET['class_id'] ?? ''),
    'stream_id' => (string) ($_GET['stream_id'] ?? ''),
    'academic_year_id' => (string) ($_GET['academic_year_id'] ?? ''),
];

if (($_GET['export'] ?? '') === 'csv') {
    $all = get_students($conn, $filters, 1, 100000);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="students.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Student Code', 'Admission #', 'Full Name', 'Gender', 'Class', 'Stream', 'Academic Year', 'Status', 'Created']);
    foreach ($all['items'] as $s) {
        fputcsv($out, [$s['student_code'], $s['admission_number'], $s['full_name'], $s['gender'], $s['class_name'], $s['stream_name'], $s['academic_year_name'], $s['status'], $s['created_at']]);
    }
    fclose($out);
    exit;
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$result = get_students($conn, $filters, $page, 20);
$students = $result['items'];
$classes = get_classes($conn);
$years = get_academic_years($conn);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Students';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';

$statusColors = ['active' => 'bg-green-100 text-green-700', 'transferred' => 'bg-amber-100 text-amber-700', 'graduated' => 'bg-blue-100 text-blue-700', 'withdrawn' => 'bg-slate-200 text-slate-600', 'archived' => 'bg-slate-200 text-slate-500'];
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Students</h1>
            <div class="flex items-center gap-3">
                <a href="?<?= h(http_build_query(array_merge($filters, ['export' => 'csv']))) ?>" class="text-sm text-blue-700 hover:underline">Export CSV</a>
                <a href="/School/modules/admissions/create.php" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">+ New Admission</a>
            </div>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
            <input type="text" name="search" placeholder="Search name, code, admission #..." value="<?= h($filters['search']) ?>" class="rounded-lg border-slate-300 text-sm lg:col-span-2">
            <select name="class_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All classes</option>
                <?php foreach ($classes as $cls): ?>
                    <option value="<?= (int) $cls['id'] ?>" <?= $filters['class_id'] === (string) $cls['id'] ? 'selected' : '' ?>><?= h($cls['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="gender" class="rounded-lg border-slate-300 text-sm">
                <option value="">All genders</option>
                <?php foreach (STUDENT_GENDERS as $g): ?>
                    <option value="<?= h($g) ?>" <?= $filters['gender'] === $g ? 'selected' : '' ?>><?= h(ucfirst($g)) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="academic_year_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All years</option>
                <?php foreach ($years as $year): ?>
                    <option value="<?= (int) $year['id'] ?>" <?= $filters['academic_year_id'] === (string) $year['id'] ? 'selected' : '' ?>><?= h($year['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="status" class="rounded-lg border-slate-300 text-sm">
                <option value="">All statuses</option>
                <?php foreach (STUDENT_STATUSES as $status): ?>
                    <option value="<?= h($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= h(ucfirst($status)) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="lg:col-span-6 flex justify-end gap-2">
                <a href="/School/modules/students/index.php" class="text-sm text-slate-500 hover:underline self-center">Clear</a>
                <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
            </div>
        </form>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 sticky top-0">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Student</th>
                        <th class="px-4 py-3">Student Code</th>
                        <th class="px-4 py-3">Gender</th>
                        <th class="px-4 py-3">Class</th>
                        <th class="px-4 py-3">Stream</th>
                        <th class="px-4 py-3">Academic Year</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($students)): ?>
                        <tr><td colspan="8" class="px-4 py-6 text-center text-slate-400">No students found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($students as $s): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800">
                                <div class="flex items-center gap-2">
                                    <?php if (!empty($s['photo_path'])): ?>
                                        <img src="/School/modules/students/photo_view.php?id=<?= (int) $s['id'] ?>" alt="" class="h-8 w-8 rounded-full object-cover border border-slate-200">
                                    <?php else: ?>
                                        <span class="h-8 w-8 rounded-full bg-slate-200 flex items-center justify-center text-slate-500 text-xs font-semibold"><?= h(strtoupper(substr($s['full_name'], 0, 1))) ?></span>
                                    <?php endif; ?>
                                    <?= h($s['full_name']) ?>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-slate-600 font-mono text-xs"><?= h($s['student_code']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h(ucfirst($s['gender'])) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) ($s['class_name'] ?? '—')) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) ($s['stream_name'] ?? '—')) ?></td>
                            <td class="px-4 py-3 text-slate-500 text-xs"><?= h((string) ($s['academic_year_name'] ?? '—')) ?></td>
                            <td class="px-4 py-3"><span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusColors[$s['status']] ?? 'bg-slate-100 text-slate-600') ?>"><?= h(ucfirst($s['status'])) ?></span></td>
                            <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                <a href="/School/modules/students/view.php?id=<?= (int) $s['id'] ?>" class="text-blue-700 hover:underline text-xs">View</a>
                                <?php if ($canEdit): ?>
                                    <a href="/School/modules/students/edit.php?id=<?= (int) $s['id'] ?>" class="text-blue-700 hover:underline text-xs">Edit</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($result['total_pages'] > 1): ?>
        <div class="flex justify-center gap-2 mt-4 text-sm">
            <?php for ($p = 1; $p <= $result['total_pages']; $p++): ?>
                <a href="?<?= h(http_build_query(array_merge($filters, ['page' => $p]))) ?>"
                   class="px-3 py-1 rounded <?= $p === $result['page'] ? 'bg-blue-800 text-white' : 'bg-white text-slate-600 hover:bg-slate-100' ?>"><?= $p ?></a>
            <?php endfor; ?>
        </div>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
