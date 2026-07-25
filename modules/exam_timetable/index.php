<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/exam_service.php';
require_once __DIR__ . '/../../app/services/exam_timetable_service.php';
require_once __DIR__ . '/../../app/services/academic_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'exam_timetable.view', false);

$canGenerate = user_has_permission($conn, $userId, 'exam_timetable.generate');

$filters = [
    'academic_year_id' => (string) ($_GET['academic_year_id'] ?? ''),
    'term_id' => (string) ($_GET['term_id'] ?? ''),
    'status' => (string) ($_GET['status'] ?? ''),
];

$page = max(1, (int) ($_GET['page'] ?? 1));
$result = get_exams($conn, $filters, $page, 20);
$exams = $result['items'];

foreach ($exams as &$exam) {
    $exam['entry_count'] = count(get_exam_timetable_entries($conn, (int) $exam['id']));
}
unset($exam);

$years = get_academic_years($conn);
$allTerms = [];
foreach ($years as $y) {
    $allTerms = array_merge($allTerms, get_terms_for_year($conn, (int) $y['id']));
}

$statusBadge = [
    'draft' => 'bg-slate-100 text-slate-600',
    'published' => 'bg-green-100 text-green-700',
    'archived' => 'bg-amber-100 text-amber-700',
];

$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Exam Timetables';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Exam Timetables</h1>
            <div class="flex items-center gap-3">
                <?php if ($canGenerate): ?>
                    <a href="/School/modules/exam_timetable/generate.php" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Generate</a>
                <?php endif; ?>
            </div>
        </div>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            <select name="academic_year_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All years</option>
                <?php foreach ($years as $year): ?>
                    <option value="<?= (int) $year['id'] ?>" <?= $filters['academic_year_id'] === (string) $year['id'] ? 'selected' : '' ?>><?= h($year['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="term_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All terms</option>
                <?php foreach ($allTerms as $term): ?>
                    <option value="<?= (int) $term['id'] ?>" <?= $filters['term_id'] === (string) $term['id'] ? 'selected' : '' ?>><?= h($term['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="status" class="rounded-lg border-slate-300 text-sm">
                <option value="">All statuses</option>
                <?php foreach (EXAM_STATUSES as $status): ?>
                    <option value="<?= h($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= h(ucfirst($status)) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="flex justify-end gap-2">
                <a href="/School/modules/exam_timetable/index.php" class="text-sm text-slate-500 hover:underline self-center">Clear</a>
                <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
            </div>
        </form>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Exam</th>
                        <th class="px-4 py-3">Dates</th>
                        <th class="px-4 py-3">Scheduled / Subjects</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($exams)): ?>
                        <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">No exams found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($exams as $exam): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800"><?= h($exam['name']) ?><div class="text-xs text-slate-400 font-mono"><?= h($exam['exam_code']) ?></div></td>
                            <td class="px-4 py-3 text-slate-600"><?= h($exam['start_date']) ?> &ndash; <?= h($exam['end_date']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= (int) $exam['entry_count'] ?> / <?= (int) $exam['subject_count'] ?></td>
                            <td class="px-4 py-3"><span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$exam['status']] ?? 'bg-slate-100 text-slate-600') ?>"><?= h(ucfirst($exam['status'])) ?></span></td>
                            <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                <a href="/School/modules/exam_timetable/view.php?id=<?= (int) $exam['id'] ?>" class="text-blue-700 hover:underline text-xs">View</a>
                                <?php if ($canGenerate): ?>
                                    <a href="/School/modules/exam_timetable/generate.php?id=<?= (int) $exam['id'] ?>" class="text-blue-700 hover:underline text-xs">Generate</a>
                                <?php endif; ?>
                                <a href="/School/modules/exam_timetable/print.php?id=<?= (int) $exam['id'] ?>" target="_blank" class="text-blue-700 hover:underline text-xs">Print</a>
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
