<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/timetable_service.php';
require_once __DIR__ . '/../../app/services/department_service.php';
require_once __DIR__ . '/../../app/services/class_service.php';
require_once __DIR__ . '/../../app/services/subject_service.php';
require_once __DIR__ . '/../../app/services/user_management_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'timetable.view', false);
$canViewAll = user_has_permission($conn, $userId, 'timetable.daily.view');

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

$date = (string) ($_GET['date'] ?? date('Y-m-d'));
if (!is_valid_date($date)) {
    $date = date('Y-m-d');
}
$dayOfWeek = (int) date('N', strtotime($date));

$filters = [];
if ($canViewAll) {
    $filters = array_filter([
        'department_id' => (int) ($_GET['department_id'] ?? 0),
        'class_id' => (int) ($_GET['class_id'] ?? 0),
        'teacher_user_id' => (int) ($_GET['teacher_user_id'] ?? 0),
        'subject_id' => (int) ($_GET['subject_id'] ?? 0),
        'period_id' => (int) ($_GET['period_id'] ?? 0),
    ]);
} else {
    // No timetable.daily.view -- scoped to this teacher's own day only,
    // same "base permission = self, escalated permission = everyone"
    // pattern already used by my.php/teacher.php.
    $filters = ['teacher_user_id' => $userId];
}

$entries = $termId > 0 ? get_daily_timetable($conn, $termId, $dayOfWeek, $filters) : [];

$teachingPeriods = get_teaching_periods($conn);
$distinctPeriodsUsed = count(array_unique(array_column($entries, 'period_id')));
$freePeriods = max(0, count($teachingPeriods) - $distinctPeriodsUsed);
$distinctClasses = count(array_unique(array_column($entries, 'class_name')));
$distinctTeachers = count(array_unique(array_filter(array_column($entries, 'teacher_name'))));

$departments = $canViewAll ? get_departments($conn) : [];
$classes = $canViewAll ? get_classes($conn) : [];
$subjects = $canViewAll ? get_subjects($conn) : [];
$activeUsers = $canViewAll ? get_active_users_basic($conn) : [];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Daily Timetable';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Daily Timetable</h1>
            <div class="flex items-center gap-3">
                <button onclick="window.print()" class="text-sm text-blue-700 hover:underline">Print</button>
                <a href="/School/modules/timetables/index.php" class="text-blue-700 hover:underline text-sm">Back to Timetables</a>
            </div>
        </div>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 flex items-center gap-3 flex-wrap">
            <label class="text-sm font-medium text-slate-700">Date</label>
            <input type="date" name="date" value="<?= h($date) ?>" class="rounded-lg border-slate-300 text-sm">
            <label class="text-sm font-medium text-slate-700">Term</label>
            <select name="term_id" class="rounded-lg border-slate-300 text-sm">
                <?php foreach ($allTerms as $term): ?>
                    <option value="<?= (int) $term['id'] ?>" <?= $termId === (int) $term['id'] ? 'selected' : '' ?>><?= h($term['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if ($canViewAll): ?>
                <label class="text-sm font-medium text-slate-700">Department</label>
                <select name="department_id" class="rounded-lg border-slate-300 text-sm">
                    <option value="">All</option>
                    <?php foreach ($departments as $dept): ?>
                        <option value="<?= (int) $dept['id'] ?>" <?= (int) ($_GET['department_id'] ?? 0) === (int) $dept['id'] ? 'selected' : '' ?>><?= h($dept['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <label class="text-sm font-medium text-slate-700">Class</label>
                <select name="class_id" class="rounded-lg border-slate-300 text-sm">
                    <option value="">All</option>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?= (int) $c['id'] ?>" <?= (int) ($_GET['class_id'] ?? 0) === (int) $c['id'] ? 'selected' : '' ?>><?= h($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <label class="text-sm font-medium text-slate-700">Teacher</label>
                <select name="teacher_user_id" class="rounded-lg border-slate-300 text-sm">
                    <option value="">All</option>
                    <?php foreach ($activeUsers as $u): ?>
                        <option value="<?= (int) $u['id'] ?>" <?= (int) ($_GET['teacher_user_id'] ?? 0) === (int) $u['id'] ? 'selected' : '' ?>><?= h($u['full_name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <label class="text-sm font-medium text-slate-700">Subject</label>
                <select name="subject_id" class="rounded-lg border-slate-300 text-sm">
                    <option value="">All</option>
                    <?php foreach ($subjects as $s): ?>
                        <option value="<?= (int) $s['id'] ?>" <?= (int) ($_GET['subject_id'] ?? 0) === (int) $s['id'] ? 'selected' : '' ?>><?= h($s['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <label class="text-sm font-medium text-slate-700">Period</label>
                <select name="period_id" class="rounded-lg border-slate-300 text-sm">
                    <option value="">All</option>
                    <?php foreach ($teachingPeriods as $p): ?>
                        <option value="<?= (int) $p['id'] ?>" <?= (int) ($_GET['period_id'] ?? 0) === (int) $p['id'] ? 'selected' : '' ?>><?= h($p['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php else: ?>
                <span class="text-sm text-slate-400">Showing your own lessons today.</span>
            <?php endif; ?>
            <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">View</button>
        </form>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Total Lessons</div><div class="text-2xl font-semibold text-slate-800"><?= count($entries) ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Classes With Lessons</div><div class="text-2xl font-semibold text-slate-800"><?= $distinctClasses ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Teachers Teaching</div><div class="text-2xl font-semibold text-slate-800"><?= $distinctTeachers ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Free Periods</div><div class="text-2xl font-semibold text-slate-800"><?= $freePeriods ?></div></div>
        </div>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Period</th>
                        <th class="px-4 py-3">Class</th>
                        <th class="px-4 py-3">Subject</th>
                        <th class="px-4 py-3">Teacher</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($entries)): ?>
                        <tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">No lessons found for <?= h(TIMETABLE_DAY_NAMES[$dayOfWeek] ?? '') ?>, <?= h($date) ?>.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($entries as $e): ?>
                        <tr>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) $e['period_name']) ?></td>
                            <td class="px-4 py-3 font-medium text-slate-800"><?= h((string) $e['class_name']) ?></td>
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
