<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/exam_service.php';
require_once __DIR__ . '/../../app/services/exam_conflict_service.php';
require_once __DIR__ . '/../../app/services/exam_eligibility_service.php';
require_once __DIR__ . '/../../app/services/exam_invigilator_service.php';
require_once __DIR__ . '/../../app/services/academic_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'exam_reports.view', false);
$canExport = user_has_permission($conn, $userId, 'exam_reports.export');

$years = get_academic_years($conn);
$allTerms = [];
foreach ($years as $y) {
    $allTerms = array_merge($allTerms, get_terms_for_year($conn, (int) $y['id']));
}
$currentTerm = get_current_term($conn);
$termId = (int) ($_GET['term_id'] ?? ($currentTerm['id'] ?? 0));

$examsResult = $termId > 0 ? get_exams($conn, ['term_id' => (string) $termId], 1, 500) : ['items' => []];
$exams = $examsResult['items'];

$statusCounts = ['draft' => 0, 'published' => 0, 'archived' => 0];
$conflictCounts = ['open' => 0, 'resolved' => 0, 'ignored' => 0];
$eligibleTotal = 0;
$candidateTotal = 0;

foreach ($exams as $exam) {
    $statusCounts[$exam['status']] = ($statusCounts[$exam['status']] ?? 0) + 1;

    foreach (get_exam_conflicts($conn, (int) $exam['id']) as $c) {
        $conflictCounts[$c['status']] = ($conflictCounts[$c['status']] ?? 0) + 1;
    }

    $summary = get_exam_eligibility_summary($conn, (int) $exam['id']);
    $eligibleTotal += $summary['eligible_count'];
    $candidateTotal += $summary['total_candidates'];
}

$eligibilityRate = $candidateTotal > 0 ? round(($eligibleTotal / $candidateTotal) * 100, 1) : null;
$invigilatorWorkloads = get_all_invigilator_workloads($conn);

if ($canExport && ($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="exam_report.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Exam', 'Code', 'Type', 'Status', 'Start Date', 'End Date', 'Subjects']);
    foreach ($exams as $exam) {
        fputcsv($out, [$exam['name'], $exam['exam_code'], $exam['exam_type_name'], $exam['status'], $exam['start_date'], $exam['end_date'], $exam['subject_count']]);
    }
    fclose($out);
    exit;
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Exam Reports';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Exam Reports</h1>
            <div class="flex items-center gap-3">
                <?php if ($canExport): ?>
                    <a href="?<?= h(http_build_query(['term_id' => $termId, 'export' => 'csv'])) ?>" class="text-sm text-blue-700 hover:underline">Export CSV</a>
                <?php endif; ?>
                <a href="/School/modules/exams/index.php" class="text-blue-700 hover:underline text-sm">Back to Exams</a>
            </div>
        </div>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 flex items-center gap-3">
            <label class="text-sm font-medium text-slate-700">Term</label>
            <select name="term_id" class="rounded-lg border-slate-300 text-sm">
                <?php foreach ($allTerms as $term): ?>
                    <option value="<?= (int) $term['id'] ?>" <?= $termId === (int) $term['id'] ? 'selected' : '' ?>><?= h($term['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">View</button>
        </form>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Exams This Term</div><div class="text-2xl font-semibold text-slate-800"><?= count($exams) ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Published</div><div class="text-2xl font-semibold text-green-600"><?= $statusCounts['published'] ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Eligibility Pass Rate</div><div class="text-2xl font-semibold text-slate-800"><?= $eligibilityRate !== null ? h((string) $eligibilityRate) . '%' : '—' ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Conflicts Open / Resolved</div><div class="text-2xl font-semibold text-slate-800"><span class="text-red-600"><?= $conflictCounts['open'] ?></span> / <span class="text-green-600"><?= $conflictCounts['resolved'] ?></span></div></div>
        </div>

        <div class="bg-white shadow rounded-xl overflow-hidden mb-6">
            <div class="px-4 py-3 border-b border-slate-100"><h2 class="text-sm font-semibold text-slate-700">Exams</h2></div>
            <table class="w-full text-sm">
                <thead class="bg-slate-50">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-2">Exam</th>
                        <th class="px-4 py-2">Type</th>
                        <th class="px-4 py-2">Dates</th>
                        <th class="px-4 py-2">Subjects</th>
                        <th class="px-4 py-2">Status</th>
                        <th class="px-4 py-2">Print</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($exams)): ?>
                        <tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">No exams found for this term.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($exams as $exam): ?>
                        <tr>
                            <td class="px-4 py-2 font-medium text-slate-800"><a href="/School/modules/exams/view.php?id=<?= (int) $exam['id'] ?>" class="hover:underline"><?= h($exam['name']) ?></a></td>
                            <td class="px-4 py-2 text-slate-600"><?= h((string) $exam['exam_type_name']) ?></td>
                            <td class="px-4 py-2 text-slate-600"><?= h($exam['start_date']) ?> &ndash; <?= h($exam['end_date']) ?></td>
                            <td class="px-4 py-2 text-slate-600"><?= (int) $exam['subject_count'] ?></td>
                            <td class="px-4 py-2 text-slate-600"><?= h(ucfirst($exam['status'])) ?></td>
                            <td class="px-4 py-2"><a href="/School/modules/exam_timetable/print.php?id=<?= (int) $exam['id'] ?>" target="_blank" class="text-xs text-blue-700 hover:underline">Print</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <div class="px-4 py-3 border-b border-slate-100"><h2 class="text-sm font-semibold text-slate-700">Invigilator Load Spread</h2></div>
            <table class="w-full text-sm">
                <thead class="bg-slate-50">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-2">Teacher</th>
                        <th class="px-4 py-2">Invigilation Assignments</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($invigilatorWorkloads)): ?>
                        <tr><td colspan="2" class="px-4 py-6 text-center text-slate-400">No invigilator assignments yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($invigilatorWorkloads as $w): ?>
                        <tr>
                            <td class="px-4 py-2 text-slate-700"><?= h((string) $w['teacher_name']) ?></td>
                            <td class="px-4 py-2 text-slate-600"><?= (int) $w['invigilation_count'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
