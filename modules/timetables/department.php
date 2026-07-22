<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/timetable_service.php';
require_once __DIR__ . '/../../app/services/department_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'timetable.department.view', false);

$departments = get_departments($conn);
$years = get_academic_years($conn);
$allTerms = [];
foreach ($years as $y) {
    $allTerms = array_merge($allTerms, get_terms_for_year($conn, $y['id']));
}
$currentTerm = null;
foreach ($allTerms as $t) {
    if ($t['is_current']) {
        $currentTerm = $t;
        break;
    }
}
$termId = (int) ($_GET['term_id'] ?? ($currentTerm['id'] ?? 0));
$departmentId = (int) ($_GET['department_id'] ?? ($departments[0]['id'] ?? 0));

$entries = ($departmentId > 0 && $termId > 0) ? get_department_timetable($conn, $departmentId, $termId) : [];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Department Timetable';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Department Timetable</h1>
            <a href="/School/modules/timetables/index.php" class="text-blue-700 hover:underline text-sm">Back to Timetables</a>
        </div>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 flex items-center gap-3 flex-wrap">
            <label class="text-sm font-medium text-slate-700">Department</label>
            <select name="department_id" class="rounded-lg border-slate-300 text-sm">
                <?php foreach ($departments as $dept): ?>
                    <option value="<?= (int) $dept['id'] ?>" <?= $departmentId === (int) $dept['id'] ? 'selected' : '' ?>><?= h($dept['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <label class="text-sm font-medium text-slate-700">Term</label>
            <select name="term_id" class="rounded-lg border-slate-300 text-sm">
                <?php foreach ($allTerms as $term): ?>
                    <option value="<?= (int) $term['id'] ?>" <?= $termId === (int) $term['id'] ? 'selected' : '' ?>><?= h($term['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">View</button>
        </form>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Class</th>
                        <th class="px-4 py-3">Day</th>
                        <th class="px-4 py-3">Period</th>
                        <th class="px-4 py-3">Subject</th>
                        <th class="px-4 py-3">Teacher</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($entries)): ?>
                        <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">No lessons found for this department/term.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($entries as $e): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800"><?= h((string) $e['class_name']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h($e['day_name']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) $e['period_name']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) $e['subject_name']) ?></td>
                            <td class="px-4 py-3 text-slate-500"><?= h((string) ($e['teacher_name'] ?? 'Unassigned')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
