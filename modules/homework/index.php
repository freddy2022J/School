<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/homework_service.php';
require_once __DIR__ . '/../../app/services/academic_service.php';
require_once __DIR__ . '/../../app/services/class_service.php';
require_once __DIR__ . '/../../app/services/subject_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'homework.view', false);

$isAdmin = homework_user_sees_all($conn, $userId);
$canCreate = user_has_permission($conn, $userId, 'homework.create');
$canEdit = user_has_permission($conn, $userId, 'homework.edit');
$canDelete = user_has_permission($conn, $userId, 'homework.delete');
$canPublish = user_has_permission($conn, $userId, 'homework.publish');
$canArchive = user_has_permission($conn, $userId, 'homework.archive');
$canExport = user_has_permission($conn, $userId, 'homework.export');

$teachableClassSubjects = $isAdmin ? [] : get_teachable_class_subjects_for_teacher($conn, $userId);
$teachableIds = array_column($teachableClassSubjects, 'id');

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $homeworkId = (int) ($_POST['homework_id'] ?? 0);
        $homework = get_homework($conn, $homeworkId);
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($homework === null) {
            $result = ['success' => false, 'message' => 'Homework not found.'];
        } else {
            $ownsIt = $isAdmin || teacher_teaches_class_subject($conn, $userId, $homework['class_subject_id']);

            if (!$ownsIt) {
                $result = ['success' => false, 'message' => 'You do not have access to this homework.'];
            } elseif ($action === 'publish' && $canPublish) {
                $result = set_homework_status($conn, $userId, $homeworkId, 'published');
            } elseif ($action === 'archive' && $canArchive) {
                $result = set_homework_status($conn, $userId, $homeworkId, 'archived');
            } elseif ($action === 'restore' && $canArchive) {
                $result = set_homework_status($conn, $userId, $homeworkId, 'published');
            } elseif ($action === 'duplicate' && $canCreate) {
                $result = duplicate_homework($conn, $userId, $homeworkId);
            } elseif ($action === 'delete' && $canDelete) {
                $result = delete_homework($conn, $userId, $homeworkId);
            } else {
                $result = ['success' => false, 'message' => 'You do not have permission to perform this action.'];
            }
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
    'term_id' => (string) ($_GET['term_id'] ?? ''),
    'class_id' => (string) ($_GET['class_id'] ?? ''),
    'subject_id' => (string) ($_GET['subject_id'] ?? ''),
    'teacher_user_id' => (string) ($_GET['teacher_user_id'] ?? ''),
    'status' => (string) ($_GET['status'] ?? ''),
    'difficulty_level' => (string) ($_GET['difficulty_level'] ?? ''),
];

$serviceFilters = $filters;
if (!$isAdmin) {
    $serviceFilters['class_subject_ids'] = $teachableIds;
}

if ($canExport && ($_GET['export'] ?? '') === 'csv') {
    $rows = export_homeworks_rows($conn, $serviceFilters);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="homework.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Code', 'Title', 'Class', 'Subject', 'Teacher', 'Term', 'Type', 'Difficulty', 'Assigned Date', 'Due Date', 'Due Time', 'Max Score', 'Passing Score', 'Status', 'Created By', 'Created At']);
    foreach ($rows as $r) {
        fputcsv($out, [$r['homework_code'], $r['title'], $r['class_name'], $r['subject_name'], $r['teacher_name'], $r['term_name'], $r['homework_type'], $r['difficulty_level'], $r['assigned_date'], $r['due_date'], (string) $r['due_time'], $r['max_score'], $r['passing_score'], $r['status'], $r['created_by_name'], $r['created_at']]);
    }
    fclose($out);
    exit;
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$result = get_homeworks($conn, $serviceFilters, $page, 20);
$homeworks = $result['items'];

$classes = get_classes($conn);
$subjects = get_subjects($conn);
$teachers = get_teacher_users($conn);
$years = get_academic_years($conn);
$allTerms = [];
foreach ($years as $y) {
    $allTerms = array_merge($allTerms, get_terms_for_year($conn, (int) $y['id']));
}

$enumLabel = fn (string $v) => ucwords(str_replace('_', ' ', $v));
$statusBadge = [
    'draft' => 'bg-slate-100 text-slate-600',
    'published' => 'bg-green-100 text-green-700',
    'archived' => 'bg-amber-100 text-amber-700',
    'cancelled' => 'bg-red-100 text-red-700',
];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Homework';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Homework</h1>
            <div class="flex items-center gap-3">
                <?php if ($canExport): ?>
                    <a href="?<?= h(http_build_query(array_merge($filters, ['export' => 'csv']))) ?>" class="text-sm text-blue-700 hover:underline">Export CSV</a>
                <?php endif; ?>
                <?php if ($canCreate): ?>
                    <a href="/School/modules/homework/create.php" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">+ New Homework</a>
                <?php endif; ?>
            </div>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-7 gap-3">
            <input type="text" name="search" placeholder="Search title or code..." value="<?= h($filters['search']) ?>" class="rounded-lg border-slate-300 text-sm lg:col-span-2">
            <select name="class_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All classes</option>
                <?php foreach ($classes as $cls): ?>
                    <option value="<?= (int) $cls['id'] ?>" <?= $filters['class_id'] === (string) $cls['id'] ? 'selected' : '' ?>><?= h($cls['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="subject_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All subjects</option>
                <?php foreach ($subjects as $sub): ?>
                    <option value="<?= (int) $sub['id'] ?>" <?= $filters['subject_id'] === (string) $sub['id'] ? 'selected' : '' ?>><?= h($sub['name']) ?></option>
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
                <?php foreach (HOMEWORK_STATUSES as $status): ?>
                    <option value="<?= h($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= h($enumLabel($status)) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="difficulty_level" class="rounded-lg border-slate-300 text-sm">
                <option value="">All difficulties</option>
                <?php foreach (HOMEWORK_DIFFICULTY_LEVELS as $level): ?>
                    <option value="<?= h($level) ?>" <?= $filters['difficulty_level'] === $level ? 'selected' : '' ?>><?= h($enumLabel($level)) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if ($isAdmin): ?>
                <select name="teacher_user_id" class="rounded-lg border-slate-300 text-sm">
                    <option value="">All teachers</option>
                    <?php foreach ($teachers as $t): ?>
                        <option value="<?= (int) $t['id'] ?>" <?= $filters['teacher_user_id'] === (string) $t['id'] ? 'selected' : '' ?>><?= h($t['full_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
            <div class="lg:col-span-7 flex justify-end gap-2">
                <a href="/School/modules/homework/index.php" class="text-sm text-slate-500 hover:underline self-center">Clear</a>
                <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
            </div>
        </form>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 sticky top-0">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Title</th>
                        <th class="px-4 py-3">Class / Subject</th>
                        <th class="px-4 py-3">Teacher</th>
                        <th class="px-4 py-3">Due</th>
                        <th class="px-4 py-3">Difficulty</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($homeworks)): ?>
                        <tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">No homework found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($homeworks as $hw): ?>
                        <?php $rowOwns = $isAdmin || in_array($hw['class_subject_id'], $teachableIds, true); ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800">
                                <a href="/School/modules/homework/view.php?id=<?= (int) $hw['id'] ?>" class="hover:underline"><?= h($hw['title']) ?></a>
                                <div class="text-xs text-slate-400 font-mono"><?= h($hw['homework_code']) ?></div>
                            </td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) $hw['class_name']) ?> &middot; <?= h((string) $hw['subject_name']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) ($hw['teacher_name'] ?? '—')) ?></td>
                            <td class="px-4 py-3 text-slate-600">
                                <?= h($hw['due_date']) ?><?= $hw['due_time'] ? ' ' . h(substr((string) $hw['due_time'], 0, 5)) : '' ?>
                            </td>
                            <td class="px-4 py-3 text-slate-600"><?= h($enumLabel($hw['difficulty_level'])) ?></td>
                            <td class="px-4 py-3">
                                <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$hw['status']] ?? 'bg-slate-100 text-slate-600') ?>"><?= h($enumLabel($hw['status'])) ?></span>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                <a href="/School/modules/homework/view.php?id=<?= (int) $hw['id'] ?>" class="text-blue-700 hover:underline text-xs">View</a>
                                <?php if ($rowOwns && $canEdit): ?>
                                    <a href="/School/modules/homework/edit.php?id=<?= (int) $hw['id'] ?>" class="text-blue-700 hover:underline text-xs">Edit</a>
                                <?php endif; ?>
                                <?php if ($rowOwns && $canCreate): ?>
                                    <form method="post" class="inline">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="duplicate">
                                        <input type="hidden" name="homework_id" value="<?= (int) $hw['id'] ?>">
                                        <button class="text-blue-700 hover:underline text-xs">Duplicate</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($rowOwns && $canPublish && $hw['status'] === 'draft'): ?>
                                    <form method="post" class="inline">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="publish">
                                        <input type="hidden" name="homework_id" value="<?= (int) $hw['id'] ?>">
                                        <button class="text-green-700 hover:underline text-xs">Publish</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($rowOwns && $canArchive && $hw['status'] === 'published'): ?>
                                    <form method="post" class="inline">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="archive">
                                        <input type="hidden" name="homework_id" value="<?= (int) $hw['id'] ?>">
                                        <button class="text-amber-700 hover:underline text-xs">Archive</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($rowOwns && $canArchive && $hw['status'] === 'archived'): ?>
                                    <form method="post" class="inline">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="restore">
                                        <input type="hidden" name="homework_id" value="<?= (int) $hw['id'] ?>">
                                        <button class="text-blue-700 hover:underline text-xs">Restore</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($rowOwns && $canDelete): ?>
                                    <form method="post" class="inline" onsubmit="return confirm('Delete this homework? This can only be undone by a database administrator.');">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="homework_id" value="<?= (int) $hw['id'] ?>">
                                        <button class="text-red-600 hover:underline text-xs">Delete</button>
                                    </form>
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
