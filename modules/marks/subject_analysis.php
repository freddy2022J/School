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

$classSubjects = $classId > 0 && $currentTerm !== null ? get_class_subjects_for_year($conn, $classId, (int) $currentTerm['academic_year_id']) : [];
$classSubjectId = (int) ($_GET['class_subject_id'] ?? ($classSubjects[0]['id'] ?? 0));

$analysis = ($classSubjectId > 0 && $termId > 0)
    ? get_subject_analysis($conn, $classSubjectId, $termId)
    : ['students' => [], 'average' => null, 'pass_rate' => null, 'fail_rate' => null, 'grade_distribution' => [], 'highest' => null, 'lowest' => null];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Subject Analysis';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>
    <main class="flex-1 p-6">
        <h1 class="text-2xl font-bold text-slate-800 mb-4">Subject Analysis</h1>
        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <form method="get" class="flex flex-wrap gap-3 mb-6">
            <select name="class_id" onchange="this.form.submit()" class="rounded-lg border-slate-300 text-sm">
                <?php foreach ($classes as $c): ?>
                    <option value="<?= (int) $c['id'] ?>" <?= $classId === (int) $c['id'] ? 'selected' : '' ?>><?= h($c['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="class_subject_id" onchange="this.form.submit()" class="rounded-lg border-slate-300 text-sm">
                <?php foreach ($classSubjects as $cs): ?>
                    <option value="<?= (int) $cs['id'] ?>" <?= $classSubjectId === (int) $cs['id'] ? 'selected' : '' ?>><?= h((string) $cs['subject_name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="term_id" onchange="this.form.submit()" class="rounded-lg border-slate-300 text-sm">
                <?php foreach ($terms as $t): ?>
                    <option value="<?= (int) $t['id'] ?>" <?= $termId === (int) $t['id'] ? 'selected' : '' ?>><?= h($t['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </form>

        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Average</p><p class="text-2xl font-bold"><?= $analysis['average'] !== null ? number_format($analysis['average'], 1) . '%' : '—' ?></p></div>
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Highest</p><p class="text-2xl font-bold text-green-700"><?= $analysis['highest'] !== null ? number_format((float) $analysis['highest']['weighted_percentage'], 1) . '%' : '—' ?></p></div>
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Lowest</p><p class="text-2xl font-bold text-red-600"><?= $analysis['lowest'] !== null ? number_format((float) $analysis['lowest']['weighted_percentage'], 1) . '%' : '—' ?></p></div>
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Pass Rate</p><p class="text-2xl font-bold"><?= $analysis['pass_rate'] !== null ? number_format($analysis['pass_rate'], 1) . '%' : '—' ?></p></div>
        </div>

        <?php if (!empty($analysis['grade_distribution'])): ?>
        <div class="bg-white shadow rounded-xl p-6 mb-6">
            <h2 class="text-sm font-semibold text-slate-700 mb-3">Grade Distribution</h2>
            <div class="flex flex-wrap gap-3">
                <?php foreach ($analysis['grade_distribution'] as $grade => $count): ?>
                    <div class="bg-slate-50 rounded-lg px-4 py-2 text-sm"><span class="font-semibold"><?= h((string) $grade) ?></span>: <?= (int) $count ?></div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-2">Rank</th><th class="px-4 py-2">Admission #</th><th class="px-4 py-2">Student</th><th class="px-4 py-2">%</th><th class="px-4 py-2">Grade</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($analysis['students'])): ?><tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">No results generated for this subject/term yet.</td></tr><?php endif; ?>
                    <?php foreach ($analysis['students'] as $s): ?>
                        <tr>
                            <td class="px-4 py-2"><?= (int) $s['subject_rank_class'] ?></td>
                            <td class="px-4 py-2 font-mono text-xs"><?= h((string) $s['admission_number']) ?></td>
                            <td class="px-4 py-2"><?= h($s['student_name']) ?></td>
                            <td class="px-4 py-2"><?= number_format((float) $s['weighted_percentage'], 1) ?>%</td>
                            <td class="px-4 py-2"><?= h((string) $s['grade_letter']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
