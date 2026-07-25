<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/results_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'results.view', false);

$canGenerate = user_has_permission($conn, $userId, 'results.generate');

$error = '';
$message = '';

$classes = get_classes($conn);
$currentYear = get_current_academic_year($conn);
$academicYearId = (int) ($_GET['academic_year_id'] ?? ($currentYear['id'] ?? 0));
$terms = $academicYearId > 0 ? get_terms_for_year($conn, $academicYearId) : [];
$currentTerm = get_current_term($conn);
$termId = (int) ($_GET['term_id'] ?? ($currentTerm['id'] ?? ($terms[0]['id'] ?? 0)));
$classId = (int) ($_GET['class_id'] ?? ($classes[0]['id'] ?? 0));

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $canGenerate) {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $postClassId = (int) ($_POST['class_id'] ?? 0);
        $postTermId = (int) ($_POST['term_id'] ?? 0);
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'generate_subjects') {
            $result = generate_subject_results_for_term($conn, $userId, $postClassId, $postTermId);
        } elseif ($action === 'generate_term') {
            $result = generate_term_results($conn, $userId, $postClassId, $postTermId);
        } elseif ($action === 'generate_annual') {
            $result = generate_annual_results($conn, $userId, $academicYearId);
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
        $classId = $postClassId ?: $classId;
        $termId = $postTermId ?: $termId;
    }
}

$readiness = ($classId > 0 && $termId > 0) ? get_class_term_readiness($conn, $classId, $termId) : ['total' => 0, 'locked' => 0, 'ready' => false];
$perf = ($classId > 0 && $termId > 0) ? get_class_performance_analysis($conn, $classId, $termId) : ['students' => [], 'class_average' => null, 'pass_rate' => null];
$subjectComparison = ($classId > 0 && $termId > 0) ? get_class_subject_comparison($conn, $classId, $termId) : [];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Results Dashboard';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>
    <main class="flex-1 p-6">
        <h1 class="text-2xl font-bold text-slate-800 mb-4">Results Dashboard</h1>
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

        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
            <div class="bg-white shadow rounded-xl p-4">
                <p class="text-xs text-slate-500">Assessments Locked</p>
                <p class="text-2xl font-bold text-slate-800"><?= $readiness['locked'] ?> / <?= $readiness['total'] ?></p>
            </div>
            <div class="bg-white shadow rounded-xl p-4">
                <p class="text-xs text-slate-500">Class Average</p>
                <p class="text-2xl font-bold text-slate-800"><?= $perf['class_average'] !== null ? number_format($perf['class_average'], 1) . '%' : '—' ?></p>
            </div>
            <div class="bg-white shadow rounded-xl p-4">
                <p class="text-xs text-slate-500">Pass Rate</p>
                <p class="text-2xl font-bold text-slate-800"><?= $perf['pass_rate'] !== null ? number_format($perf['pass_rate'], 1) . '%' : '—' ?></p>
            </div>
            <div class="bg-white shadow rounded-xl p-4">
                <p class="text-xs text-slate-500">Students with Results</p>
                <p class="text-2xl font-bold text-slate-800"><?= count($perf['students']) ?></p>
            </div>
        </div>

        <?php if ($canGenerate): ?>
        <div class="bg-white shadow rounded-xl p-6 mb-6">
            <h2 class="text-sm font-semibold text-slate-700 mb-3">Generate Results</h2>
            <?php if (!$readiness['ready']): ?>
                <p class="text-sm text-amber-700 mb-3">Not all assessments for this class/term are DOS-approved yet (<?= $readiness['locked'] ?>/<?= $readiness['total'] ?> locked). You can still generate a partial result from what is locked.</p>
            <?php endif; ?>
            <div class="flex flex-wrap gap-3">
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="action" value="generate_subjects">
                    <input type="hidden" name="class_id" value="<?= $classId ?>">
                    <input type="hidden" name="term_id" value="<?= $termId ?>">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">1. Generate Subject Results</button>
                </form>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="action" value="generate_term">
                    <input type="hidden" name="class_id" value="<?= $classId ?>">
                    <input type="hidden" name="term_id" value="<?= $termId ?>">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">2. Generate Term Results</button>
                </form>
                <form method="post" onsubmit="return confirm('Generate annual results for the whole academic year from all finalized term results?');">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="action" value="generate_annual">
                    <input type="hidden" name="class_id" value="<?= $classId ?>">
                    <input type="hidden" name="term_id" value="<?= $termId ?>">
                    <button class="bg-slate-700 hover:bg-slate-600 text-white rounded-lg px-4 py-2 text-sm font-medium">3. Generate Annual Results</button>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
            <div class="bg-white shadow rounded-xl overflow-hidden">
                <div class="px-6 py-3 border-b border-slate-100 flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-slate-700">Subject Comparison</h2>
                </div>
                <table class="w-full text-sm">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-2">Subject</th><th class="px-4 py-2">Average</th><th class="px-4 py-2">Pass Rate</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (empty($subjectComparison)): ?>
                            <tr><td colspan="3" class="px-4 py-6 text-center text-slate-400">No subject results generated yet.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($subjectComparison as $s): ?>
                            <tr>
                                <td class="px-4 py-2"><?= h($s['subject_name']) ?></td>
                                <td class="px-4 py-2"><?= number_format($s['average'], 1) ?>%</td>
                                <td class="px-4 py-2"><?= $s['pass_rate'] !== null ? number_format($s['pass_rate'], 1) . '%' : '—' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="bg-white shadow rounded-xl overflow-hidden">
                <div class="px-6 py-3 border-b border-slate-100 flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-slate-700">Top 10</h2>
                    <a href="/School/modules/marks/class_performance.php?class_id=<?= $classId ?>&term_id=<?= $termId ?>" class="text-xs text-blue-700 hover:underline">Full Class Performance</a>
                </div>
                <table class="w-full text-sm">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-2">#</th><th class="px-4 py-2">Student</th><th class="px-4 py-2">Average</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (empty($perf['top_10'])): ?>
                            <tr><td colspan="3" class="px-4 py-6 text-center text-slate-400">No term results generated yet.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($perf['top_10'] as $s): ?>
                            <tr>
                                <td class="px-4 py-2"><?= (int) $s['class_position'] ?></td>
                                <td class="px-4 py-2"><a href="/School/modules/marks/student_result.php?student_id=<?= (int) $s['student_id'] ?>&term_id=<?= $termId ?>" class="text-blue-700 hover:underline"><?= h($s['student_name']) ?></a></td>
                                <td class="px-4 py-2"><?= number_format((float) $s['average_percentage'], 1) ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
