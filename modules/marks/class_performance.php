<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/results_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'results.view', false);

$classes = get_classes($conn);
$currentTerm = get_current_term($conn);
$classId = (int) ($_GET['class_id'] ?? ($classes[0]['id'] ?? 0));
$termId = (int) ($_GET['term_id'] ?? ($currentTerm['id'] ?? 0));
$terms = $currentTerm !== null ? get_terms_for_year($conn, (int) $currentTerm['academic_year_id']) : [];

$perf = ($classId > 0 && $termId > 0) ? get_class_performance_analysis($conn, $classId, $termId) : ['students' => [], 'class_average' => null, 'pass_rate' => null, 'fail_rate' => null, 'grade_distribution' => [], 'top_10' => [], 'bottom_10' => []];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Class Performance';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>
    <main class="flex-1 p-6">
        <h1 class="text-2xl font-bold text-slate-800 mb-4">Class Performance</h1>
        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <form method="get" class="flex flex-wrap gap-3 mb-6">
            <select name="class_id" onchange="this.form.submit()" class="rounded-lg border-slate-300 text-sm">
                <?php foreach ($classes as $c): ?>
                    <option value="<?= (int) $c['id'] ?>" <?= $classId === (int) $c['id'] ? 'selected' : '' ?>><?= h($c['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="term_id" onchange="this.form.submit()" class="rounded-lg border-slate-300 text-sm">
                <?php foreach ($terms as $t): ?>
                    <option value="<?= (int) $t['id'] ?>" <?= $termId === (int) $t['id'] ? 'selected' : '' ?>><?= h($t['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </form>

        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Class Average</p><p class="text-2xl font-bold"><?= $perf['class_average'] !== null ? number_format($perf['class_average'], 1) . '%' : '—' ?></p></div>
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Pass Rate</p><p class="text-2xl font-bold text-green-700"><?= $perf['pass_rate'] !== null ? number_format($perf['pass_rate'], 1) . '%' : '—' ?></p></div>
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Fail Rate</p><p class="text-2xl font-bold text-red-600"><?= $perf['fail_rate'] !== null ? number_format($perf['fail_rate'], 1) . '%' : '—' ?></p></div>
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Students</p><p class="text-2xl font-bold"><?= count($perf['students']) ?></p></div>
        </div>

        <?php if (!empty($perf['grade_distribution'])): ?>
        <div class="bg-white shadow rounded-xl p-6 mb-6">
            <h2 class="text-sm font-semibold text-slate-700 mb-3">Grade Distribution</h2>
            <div class="flex flex-wrap gap-3">
                <?php foreach ($perf['grade_distribution'] as $grade => $count): ?>
                    <div class="bg-slate-50 rounded-lg px-4 py-2 text-sm"><span class="font-semibold"><?= h((string) $grade) ?></span>: <?= (int) $count ?></div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white shadow rounded-xl overflow-hidden">
                <div class="px-6 py-3 border-b border-slate-100"><h2 class="text-sm font-semibold text-slate-700">Top 10</h2></div>
                <table class="w-full text-sm">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-2">#</th><th class="px-4 py-2">Student</th><th class="px-4 py-2">Average</th><th class="px-4 py-2">Grade</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (empty($perf['top_10'])): ?><tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">No results yet.</td></tr><?php endif; ?>
                        <?php foreach ($perf['top_10'] as $s): ?>
                            <tr>
                                <td class="px-4 py-2"><?= (int) $s['class_position'] ?></td>
                                <td class="px-4 py-2"><a href="/School/modules/marks/student_result.php?student_id=<?= (int) $s['student_id'] ?>&term_id=<?= $termId ?>" class="text-blue-700 hover:underline"><?= h($s['student_name']) ?></a></td>
                                <td class="px-4 py-2"><?= number_format((float) $s['average_percentage'], 1) ?>%</td>
                                <td class="px-4 py-2"><?= h((string) $s['overall_grade']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="bg-white shadow rounded-xl overflow-hidden">
                <div class="px-6 py-3 border-b border-slate-100"><h2 class="text-sm font-semibold text-slate-700">Bottom 10</h2></div>
                <table class="w-full text-sm">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-2">#</th><th class="px-4 py-2">Student</th><th class="px-4 py-2">Average</th><th class="px-4 py-2">Grade</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (empty($perf['bottom_10'])): ?><tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">No results yet.</td></tr><?php endif; ?>
                        <?php foreach ($perf['bottom_10'] as $s): ?>
                            <tr>
                                <td class="px-4 py-2"><?= (int) $s['class_position'] ?></td>
                                <td class="px-4 py-2"><a href="/School/modules/marks/student_result.php?student_id=<?= (int) $s['student_id'] ?>&term_id=<?= $termId ?>" class="text-blue-700 hover:underline"><?= h($s['student_name']) ?></a></td>
                                <td class="px-4 py-2"><?= number_format((float) $s['average_percentage'], 1) ?>%</td>
                                <td class="px-4 py-2"><?= h((string) $s['overall_grade']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white shadow rounded-xl overflow-hidden mt-6">
            <div class="px-6 py-3 border-b border-slate-100"><h2 class="text-sm font-semibold text-slate-700">All Students</h2></div>
            <table class="w-full text-sm">
                <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-2">#</th><th class="px-4 py-2">Admission #</th><th class="px-4 py-2">Student</th><th class="px-4 py-2">Average</th><th class="px-4 py-2">Grade</th><th class="px-4 py-2">Promotion</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($perf['students'])): ?><tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">No results generated for this class/term yet.</td></tr><?php endif; ?>
                    <?php foreach ($perf['students'] as $s): ?>
                        <tr>
                            <td class="px-4 py-2"><?= (int) $s['class_position'] ?></td>
                            <td class="px-4 py-2 font-mono text-xs"><?= h((string) $s['admission_number']) ?></td>
                            <td class="px-4 py-2"><a href="/School/modules/marks/student_result.php?student_id=<?= (int) $s['student_id'] ?>&term_id=<?= $termId ?>" class="text-blue-700 hover:underline"><?= h($s['student_name']) ?></a></td>
                            <td class="px-4 py-2"><?= number_format((float) $s['average_percentage'], 1) ?>%</td>
                            <td class="px-4 py-2"><?= h((string) $s['overall_grade']) ?></td>
                            <td class="px-4 py-2 capitalize"><?= h((string) $s['promotion_status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
