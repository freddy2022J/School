<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/timetable_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'timetable.conflicts.view', false);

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

$conflicts = $termId > 0 ? detect_conflicts($conn, $termId) : [];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Timetable Conflicts';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';

$severityColors = ['critical' => 'bg-red-100 text-red-700', 'warning' => 'bg-amber-100 text-amber-700'];
$typeLabels = [
    'teacher_conflict' => 'Teacher Conflict',
    'exceeded_weekly_hours' => 'Exceeded Weekly Hours',
    'exceeded_daily_hours' => 'Exceeded Daily Hours',
    'missing_subject_hours' => 'Missing Subject Hours',
    'missing_teacher' => 'Missing Teacher',
];
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Timetable Conflicts</h1>
            <a href="/School/modules/timetables/index.php" class="text-blue-700 hover:underline text-sm">Back to Timetables</a>
        </div>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 flex items-center gap-3">
            <label class="text-sm font-medium text-slate-700">Term</label>
            <select name="term_id" class="rounded-lg border-slate-300 text-sm">
                <?php foreach ($allTerms as $term): ?>
                    <option value="<?= (int) $term['id'] ?>" <?= $termId === (int) $term['id'] ? 'selected' : '' ?>><?= h($term['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Check</button>
        </form>

        <div class="grid grid-cols-2 lg:grid-cols-3 gap-4 mb-6">
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Total Conflicts</div><div class="text-2xl font-semibold <?= count($conflicts) > 0 ? 'text-red-600' : 'text-slate-800' ?>"><?= count($conflicts) ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Critical</div><div class="text-2xl font-semibold text-red-600"><?= count(array_filter($conflicts, fn ($c) => $c['severity'] === 'critical')) ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Warnings</div><div class="text-2xl font-semibold text-amber-600"><?= count(array_filter($conflicts, fn ($c) => $c['severity'] === 'warning')) ?></div></div>
        </div>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Type</th>
                        <th class="px-4 py-3">Severity</th>
                        <th class="px-4 py-3">Description</th>
                        <th class="px-4 py-3">Suggested Solution</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($conflicts)): ?>
                        <tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">No conflicts detected for this term.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($conflicts as $c): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800"><?= h($typeLabels[$c['type']] ?? $c['type']) ?></td>
                            <td class="px-4 py-3"><span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($severityColors[$c['severity']] ?? 'bg-slate-100 text-slate-600') ?>"><?= h(ucfirst($c['severity'])) ?></span></td>
                            <td class="px-4 py-3 text-slate-600"><?= h($c['description']) ?></td>
                            <td class="px-4 py-3 text-slate-500 text-xs"><?= h($c['suggested_solution']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
