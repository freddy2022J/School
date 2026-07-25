<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/discipline_case_service.php';
require_once __DIR__ . '/../../app/services/discipline_category_service.php';
require_once __DIR__ . '/../../app/services/class_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'discipline.view', false);
$canEdit = user_has_permission($conn, $userId, 'discipline.edit');
$canDelete = user_has_permission($conn, $userId, 'discipline.delete');
$canExport = user_has_permission($conn, $userId, 'discipline.export');
$seesAll = discipline_user_sees_all($conn, $userId);

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $caseId = (int) ($_POST['case_id'] ?? 0);
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'archive' && $canEdit) {
            $result = set_discipline_case_status($conn, $userId, $caseId, 'archived');
        } elseif ($action === 'close' && $canEdit) {
            $result = set_discipline_case_status($conn, $userId, $caseId, 'closed');
        } elseif ($action === 'delete' && $canDelete) {
            $result = delete_discipline_case($conn, $userId, $caseId);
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
    'class_id' => (string) ($_GET['class_id'] ?? ''),
    'category_id' => (string) ($_GET['category_id'] ?? ''),
    'severity' => (string) ($_GET['severity'] ?? ''),
    'status' => (string) ($_GET['status'] ?? ''),
    'date_from' => (string) ($_GET['date_from'] ?? ''),
    'date_to' => (string) ($_GET['date_to'] ?? ''),
];

$serviceFilters = $filters;
if (!$seesAll) {
    $serviceFilters['scoped_class_ids'] = get_teacher_class_ids($conn, $userId);
    $serviceFilters['scoped_user_id'] = $userId;
}

if ($canExport && ($_GET['export'] ?? '') === 'csv') {
    $rows = get_discipline_cases($conn, $serviceFilters, 1, 5000)['items'];
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="discipline_cases.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Case No.', 'Student', 'Admission No.', 'Class', 'Category', 'Severity', 'Reported By', 'Incident Date', 'Status']);
    foreach ($rows as $r) {
        fputcsv($out, [$r['case_number'], $r['student_full_name'], $r['admission_number'], $r['class_name'], $r['category_name'], $r['severity'], $r['reported_by_name'], $r['incident_date'], $r['status']]);
    }
    fclose($out);
    exit;
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$result = get_discipline_cases($conn, $serviceFilters, $page, 20);
$cases = $result['items'];
$classes = get_classes($conn);
$categories = get_discipline_categories($conn);

$severityBadge = ['low' => 'bg-slate-100 text-slate-600', 'medium' => 'bg-amber-100 text-amber-700', 'high' => 'bg-orange-100 text-orange-700', 'critical' => 'bg-red-100 text-red-700'];
$statusBadge = ['open' => 'bg-amber-100 text-amber-700', 'under_review' => 'bg-blue-100 text-blue-700', 'action_taken' => 'bg-violet-100 text-violet-700', 'closed' => 'bg-green-100 text-green-700', 'archived' => 'bg-slate-100 text-slate-400'];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Discipline Cases';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Discipline Cases</h1>
            <div class="flex items-center gap-3">
                <?php if ($canExport): ?>
                    <a href="?<?= h(http_build_query(array_merge($filters, ['export' => 'csv']))) ?>" class="text-sm text-blue-700 hover:underline">Export CSV</a>
                <?php endif; ?>
                <button onclick="window.print()" class="text-sm text-blue-700 hover:underline">Print</button>
                <a href="/School/modules/discipline_cases/create.php" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">+ New Case</a>
            </div>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-7 gap-3">
            <input type="text" name="search" placeholder="Case no., admission no., name..." value="<?= h($filters['search']) ?>" class="rounded-lg border-slate-300 text-sm lg:col-span-2">
            <select name="class_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All classes</option>
                <?php foreach ($classes as $cls): ?>
                    <option value="<?= (int) $cls['id'] ?>" <?= $filters['class_id'] === (string) $cls['id'] ? 'selected' : '' ?>><?= h($cls['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="category_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All categories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int) $cat['id'] ?>" <?= $filters['category_id'] === (string) $cat['id'] ? 'selected' : '' ?>><?= h($cat['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="severity" class="rounded-lg border-slate-300 text-sm">
                <option value="">All severities</option>
                <?php foreach (DISCIPLINE_SEVERITIES as $sev): ?>
                    <option value="<?= h($sev) ?>" <?= $filters['severity'] === $sev ? 'selected' : '' ?>><?= h(ucfirst($sev)) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="status" class="rounded-lg border-slate-300 text-sm">
                <option value="">All statuses</option>
                <?php foreach (DISCIPLINE_CASE_STATUSES as $s): ?>
                    <option value="<?= h($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= h(ucwords(str_replace('_', ' ', $s))) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="flex justify-end gap-2">
                <a href="/School/modules/discipline_cases/index.php" class="text-sm text-slate-500 hover:underline self-center">Clear</a>
                <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
            </div>
        </form>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 sticky top-0">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Case No.</th>
                        <th class="px-4 py-3">Student</th>
                        <th class="px-4 py-3">Category</th>
                        <th class="px-4 py-3">Severity</th>
                        <th class="px-4 py-3">Reported By</th>
                        <th class="px-4 py-3">Incident Date</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($cases)): ?>
                        <tr><td colspan="8" class="px-4 py-6 text-center text-slate-400">No discipline cases found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($cases as $case): ?>
                        <tr>
                            <td class="px-4 py-3 font-mono text-xs text-slate-500"><?= h($case['case_number']) ?></td>
                            <td class="px-4 py-3 font-medium text-slate-800">
                                <a href="/School/modules/discipline_cases/view.php?id=<?= (int) $case['id'] ?>" class="hover:underline"><?= h($case['student_full_name']) ?></a>
                                <div class="text-xs text-slate-400 font-normal"><?= h((string) ($case['admission_number'] ?? '')) ?> &middot; <?= h((string) ($case['class_name'] ?? '—')) ?></div>
                            </td>
                            <td class="px-4 py-3 text-slate-600"><?= h($case['category_name']) ?></td>
                            <td class="px-4 py-3">
                                <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($severityBadge[$case['severity']] ?? 'bg-slate-100 text-slate-600') ?>"><?= h(ucfirst($case['severity'])) ?></span>
                            </td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) ($case['reported_by_name'] ?? '—')) ?></td>
                            <td class="px-4 py-3 text-slate-500"><?= h($case['incident_date']) ?></td>
                            <td class="px-4 py-3">
                                <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$case['status']] ?? 'bg-slate-100 text-slate-600') ?>"><?= h(ucwords(str_replace('_', ' ', $case['status']))) ?></span>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                <a href="/School/modules/discipline_cases/view.php?id=<?= (int) $case['id'] ?>" class="text-blue-700 hover:underline text-xs">View</a>
                                <?php if ($canEdit): ?>
                                    <a href="/School/modules/discipline_cases/edit.php?id=<?= (int) $case['id'] ?>" class="text-blue-700 hover:underline text-xs">Edit</a>
                                <?php endif; ?>
                                <?php if ($canDelete): ?>
                                    <form method="post" class="inline" onsubmit="return confirm('Archive this case? This can only be undone by a database administrator.');">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="case_id" value="<?= (int) $case['id'] ?>">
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
