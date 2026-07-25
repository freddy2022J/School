<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/exam_service.php';
require_once __DIR__ . '/../../app/services/academic_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'exams.view', false);

$isAdmin = exam_user_sees_all($conn, $userId);
$canCreate = user_has_permission($conn, $userId, 'exams.create');
$canDelete = user_has_permission($conn, $userId, 'exams.delete');
$canExport = user_has_permission($conn, $userId, 'exam_reports.export');

$teachableIds = $isAdmin ? [] : array_column(get_teachable_class_subjects_for_exam($conn, $userId), 'id');

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } elseif (!$isAdmin) {
        $error = 'You do not have permission to perform this action.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $examId = (int) ($_POST['exam_id'] ?? 0);
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'archive' && $canDelete) {
            $result = set_exam_status($conn, $userId, $examId, 'archived');
        } elseif ($action === 'restore' && $canDelete) {
            $result = set_exam_status($conn, $userId, $examId, 'draft');
        } elseif ($action === 'delete' && $canDelete) {
            $result = delete_exam($conn, $userId, $examId);
        } else {
            $result = ['success' => false, 'message' => 'You do not have permission to perform this action.'];
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$filters = [
    'search' => (string) ($_GET['search'] ?? ''),
    'academic_year_id' => (string) ($_GET['academic_year_id'] ?? ''),
    'term_id' => (string) ($_GET['term_id'] ?? ''),
    'exam_type_id' => (string) ($_GET['exam_type_id'] ?? ''),
    'status' => (string) ($_GET['status'] ?? ''),
];

$serviceFilters = $filters;
if (!$isAdmin) {
    $serviceFilters['class_subject_ids'] = $teachableIds;
}

if ($canExport && ($_GET['export'] ?? '') === 'csv') {
    $rows = export_exams_rows($conn, $serviceFilters);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="exams.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Code', 'Name', 'Type', 'Academic Year', 'Term', 'Start Date', 'End Date', 'Subjects', 'Status', 'Created By', 'Created At']);
    foreach ($rows as $r) {
        fputcsv($out, [$r['exam_code'], $r['name'], $r['exam_type_name'], $r['academic_year_name'], $r['term_name'], $r['start_date'], $r['end_date'], $r['subject_count'], $r['status'], $r['created_by_name'], $r['created_at']]);
    }
    fclose($out);
    exit;
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$result = get_exams($conn, $serviceFilters, $page, 20);
$exams = $result['items'];

$examTypes = get_exam_types($conn);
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

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Exams';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Exams</h1>
            <div class="flex items-center gap-3">
                <?php if ($canExport): ?>
                    <a href="?<?= h(http_build_query(array_merge($filters, ['export' => 'csv']))) ?>" class="text-sm text-blue-700 hover:underline">Export CSV</a>
                <?php endif; ?>
                <?php if ($canCreate): ?>
                    <a href="/School/modules/exams/create.php" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">+ New Exam</a>
                <?php endif; ?>
            </div>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
            <input type="text" name="search" placeholder="Search name or code..." value="<?= h($filters['search']) ?>" class="rounded-lg border-slate-300 text-sm lg:col-span-2">
            <select name="exam_type_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All types</option>
                <?php foreach ($examTypes as $type): ?>
                    <option value="<?= (int) $type['id'] ?>" <?= $filters['exam_type_id'] === (string) $type['id'] ? 'selected' : '' ?>><?= h($type['name']) ?></option>
                <?php endforeach; ?>
            </select>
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
            <div class="lg:col-span-6 flex justify-end gap-2">
                <a href="/School/modules/exams/index.php" class="text-sm text-slate-500 hover:underline self-center">Clear</a>
                <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
            </div>
        </form>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Exam</th>
                        <th class="px-4 py-3">Type</th>
                        <th class="px-4 py-3">Year / Term</th>
                        <th class="px-4 py-3">Dates</th>
                        <th class="px-4 py-3">Subjects</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($exams)): ?>
                        <tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">No exams found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($exams as $exam): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800">
                                <a href="/School/modules/exams/view.php?id=<?= (int) $exam['id'] ?>" class="hover:underline"><?= h($exam['name']) ?></a>
                                <div class="text-xs text-slate-400 font-mono"><?= h($exam['exam_code']) ?></div>
                            </td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) $exam['exam_type_name']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) $exam['academic_year_name']) ?> &middot; <?= h((string) $exam['term_name']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h($exam['start_date']) ?> &ndash; <?= h($exam['end_date']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= (int) $exam['subject_count'] ?></td>
                            <td class="px-4 py-3">
                                <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$exam['status']] ?? 'bg-slate-100 text-slate-600') ?>"><?= h(ucfirst($exam['status'])) ?></span>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                <a href="/School/modules/exams/view.php?id=<?= (int) $exam['id'] ?>" class="text-blue-700 hover:underline text-xs">View</a>
                                <?php if ($isAdmin): ?>
                                    <a href="/School/modules/exams/edit.php?id=<?= (int) $exam['id'] ?>" class="text-blue-700 hover:underline text-xs">Edit</a>
                                    <?php if ($canDelete && $exam['status'] !== 'archived'): ?>
                                        <form method="post" class="inline">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="action" value="archive">
                                            <input type="hidden" name="exam_id" value="<?= (int) $exam['id'] ?>">
                                            <button class="text-amber-700 hover:underline text-xs">Archive</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($canDelete && $exam['status'] === 'archived'): ?>
                                        <form method="post" class="inline">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="action" value="restore">
                                            <input type="hidden" name="exam_id" value="<?= (int) $exam['id'] ?>">
                                            <button class="text-blue-700 hover:underline text-xs">Restore</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($canDelete): ?>
                                        <form method="post" class="inline" onsubmit="return confirm('Delete this exam? This can only be undone by a database administrator.');">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="exam_id" value="<?= (int) $exam['id'] ?>">
                                            <button class="text-red-600 hover:underline text-xs">Delete</button>
                                        </form>
                                    <?php endif; ?>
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
