<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/academic_service.php';
require_once __DIR__ . '/../../app/services/exam_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'exam_reports.view', false);
$canExport = user_has_permission($conn, $userId, 'reports.export');

$years = get_academic_years($conn);
$allTerms = [];
foreach ($years as $y) {
    $allTerms = array_merge($allTerms, get_terms_for_year($conn, (int) $y['id']));
}
$currentTerm = get_current_term($conn);
$termId = (int) ($_GET['term_id'] ?? ($currentTerm['id'] ?? 0));

$exams = $termId > 0 ? get_exams($conn, ['term_id' => (string) $termId], 1, 200)['items'] : [];
$examId = (int) ($_GET['exam_id'] ?? ($exams[0]['id'] ?? 0));

$statistics = $examId > 0 ? get_exam_statistics($conn, $examId) : null;
$subjectStats = $examId > 0 ? get_exam_subject_statistics($conn, $examId) : [];

if ($canExport && ($_GET['export'] ?? '') === 'csv' && $examId > 0) {
    csv_export('exam_statistics.csv', ['Subject', 'Class', 'Average', 'Highest', 'Lowest', 'Marks Entered'], $subjectStats, ['subject_name', 'class_name', 'average_marks', 'highest_marks', 'lowest_marks', 'marks_entered']);
    log_report_view($conn, $userId, 'exam_reports', 'statistics', ['exam_id' => $examId], 'csv');
    exit;
}
log_report_view($conn, $userId, 'exam_reports', 'statistics', ['term_id' => $termId, 'exam_id' => $examId]);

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
                <?php if ($canExport && $examId > 0): ?><a href="?<?= h(http_build_query(['term_id' => $termId, 'exam_id' => $examId, 'export' => 'csv'])) ?>" class="text-sm text-blue-700 hover:underline">Export CSV</a><?php endif; ?>
                <button onclick="window.print()" class="text-sm text-blue-700 hover:underline">Print</button>
            </div>
        </div>

        <div class="bg-blue-50 text-blue-800 text-sm rounded-xl p-4 mb-4">
            <a href="/School/modules/exams/reports.php" class="hover:underline">Schedule, Eligibility &amp; Invigilator Reports →</a>
        </div>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 flex flex-wrap items-center gap-3">
            <label class="text-sm font-medium text-slate-700">Term</label>
            <select name="term_id" class="rounded-lg border-slate-300 text-sm" onchange="this.form.submit()">
                <?php foreach ($allTerms as $term): ?>
                    <option value="<?= (int) $term['id'] ?>" <?= $termId === (int) $term['id'] ? 'selected' : '' ?>><?= h($term['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <label class="text-sm font-medium text-slate-700">Exam</label>
            <select name="exam_id" class="rounded-lg border-slate-300 text-sm">
                <?php foreach ($exams as $exam): ?>
                    <option value="<?= (int) $exam['id'] ?>" <?= $examId === (int) $exam['id'] ? 'selected' : '' ?>><?= h($exam['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">View</button>
        </form>

        <?php if ($statistics !== null): ?>
        <div class="grid grid-cols-2 lg:grid-cols-5 gap-4 mb-6">
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Candidates</p><p class="text-2xl font-bold text-slate-800"><?= $statistics['total_candidates'] ?></p></div>
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Participation Rate</p><p class="text-2xl font-bold text-blue-700"><?= $statistics['participation_rate'] ?>%</p></div>
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Average</p><p class="text-2xl font-bold text-slate-800"><?= $statistics['average_marks'] ?? '—' ?></p></div>
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Highest</p><p class="text-2xl font-bold text-green-700"><?= $statistics['highest_marks'] ?? '—' ?></p></div>
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Lowest</p><p class="text-2xl font-bold text-red-700"><?= $statistics['lowest_marks'] ?? '—' ?></p></div>
        </div>
        <?php endif; ?>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <div class="px-4 py-3 border-b border-slate-100"><h2 class="text-sm font-semibold text-slate-700">Per Subject/Class Statistics</h2></div>
            <table class="w-full text-sm">
                <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Subject</th><th class="px-4 py-3">Class</th><th class="px-4 py-3">Average</th><th class="px-4 py-3">Highest</th><th class="px-4 py-3">Lowest</th><th class="px-4 py-3">Marks Entered</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($subjectStats)): ?><tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">No exam selected or no marks entered yet.</td></tr><?php endif; ?>
                    <?php foreach ($subjectStats as $row): ?>
                        <tr>
                            <td class="px-4 py-3 text-slate-700"><?= h($row['subject_name']) ?></td>
                            <td class="px-4 py-3 text-slate-700"><?= h($row['class_name']) ?></td>
                            <td class="px-4 py-3 text-slate-700"><?= $row['average_marks'] ?? '—' ?></td>
                            <td class="px-4 py-3 text-slate-700"><?= $row['highest_marks'] ?? '—' ?></td>
                            <td class="px-4 py-3 text-slate-700"><?= $row['lowest_marks'] ?? '—' ?></td>
                            <td class="px-4 py-3 text-slate-700"><?= (int) $row['marks_entered'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
