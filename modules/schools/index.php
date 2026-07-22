<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'schools.view', false);
$canManage = user_has_permission($conn, $userId, 'schools.manage');

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!$canManage) {
        http_response_code(403);
        exit('Access denied.');
    }

    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $schoolId = (int) ($_POST['school_id'] ?? 0);
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'set_status') {
            $result = set_school_status($conn, $userId, $schoolId, (string) ($_POST['status'] ?? ''));
        } elseif ($action === 'archive') {
            $result = delete_school($conn, $userId, $schoolId);
        } elseif ($action === 'restore') {
            $result = restore_school($conn, $userId, $schoolId);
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
    'status' => (string) ($_GET['status'] ?? ''),
    'education_level' => (string) ($_GET['education_level'] ?? ''),
    'ownership' => (string) ($_GET['ownership'] ?? ''),
    'school_type' => (string) ($_GET['school_type'] ?? ''),
    'deleted' => (string) ($_GET['deleted'] ?? ''),
];
$page = max(1, (int) ($_GET['page'] ?? 1));

if (($_GET['export'] ?? '') === 'csv') {
    $allSchools = get_schools($conn, $filters, 1, 10000)['items'];
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="schools.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Name', 'Code', 'Type', 'Education Level', 'Ownership', 'District', 'Status', 'Director', 'Created']);
    foreach ($allSchools as $s) {
        fputcsv($out, [$s['name'], $s['code'], $s['school_type'], $s['education_level'], $s['ownership'], $s['district'], $s['status'], $s['director_name'], $s['created_at']]);
    }
    fclose($out);
    exit;
}

$result = get_schools($conn, $filters, $page, 15);
$schools = $result['items'];

$statusBadge = [
    'active' => 'bg-green-100 text-green-700',
    'pending' => 'bg-amber-100 text-amber-700',
    'suspended' => 'bg-red-100 text-red-700',
    'expired' => 'bg-slate-200 text-slate-600',
    'closed' => 'bg-slate-300 text-slate-700',
];
$enumLabel = fn (string $v) => ucwords(str_replace('_', ' ', $v));

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Schools';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800"><?= $filters['deleted'] ? 'Archived Schools' : 'Schools' ?></h1>
            <div class="flex items-center gap-3">
                <a href="?<?= h(http_build_query(array_merge($filters, ['export' => 'csv']))) ?>" class="text-sm text-blue-700 hover:underline">Export CSV</a>
                <a href="?<?= h(http_build_query(array_merge($filters, ['deleted' => $filters['deleted'] ? '' : '1']))) ?>"
                   class="text-sm text-slate-500 hover:underline">
                    <?= $filters['deleted'] ? '← Back to active schools' : 'View archived schools' ?>
                </a>
                <?php if ($canManage && !$filters['deleted']): ?>
                    <a href="/School/modules/schools/create.php" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">
                        + Add School
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
            <input type="text" name="search" placeholder="Search name or code..." value="<?= h($filters['search']) ?>"
                   class="rounded-lg border-slate-300 text-sm lg:col-span-2">
            <select name="status" class="rounded-lg border-slate-300 text-sm">
                <option value="">All statuses</option>
                <?php foreach (SCHOOL_STATUSES as $status): ?>
                    <option value="<?= h($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= h($enumLabel($status)) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="education_level" class="rounded-lg border-slate-300 text-sm">
                <option value="">All levels</option>
                <?php foreach (EDUCATION_LEVELS as $level): ?>
                    <option value="<?= h($level) ?>" <?= $filters['education_level'] === $level ? 'selected' : '' ?>><?= h($enumLabel($level)) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="ownership" class="rounded-lg border-slate-300 text-sm">
                <option value="">All ownership</option>
                <?php foreach (SCHOOL_OWNERSHIPS as $ownership): ?>
                    <option value="<?= h($ownership) ?>" <?= $filters['ownership'] === $ownership ? 'selected' : '' ?>><?= h($enumLabel($ownership)) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="school_type" class="rounded-lg border-slate-300 text-sm">
                <option value="">All types</option>
                <?php foreach (SCHOOL_TYPES as $type): ?>
                    <option value="<?= h($type) ?>" <?= $filters['school_type'] === $type ? 'selected' : '' ?>><?= h($enumLabel($type)) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="lg:col-span-6 flex justify-end gap-2">
                <a href="/School/modules/schools/index.php" class="text-sm text-slate-500 hover:underline self-center">Clear</a>
                <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
            </div>
        </form>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 sticky top-0">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Name</th>
                        <th class="px-4 py-3">Code</th>
                        <th class="px-4 py-3">Level</th>
                        <th class="px-4 py-3">District</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($schools)): ?>
                        <tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">No schools found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($schools as $school): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800">
                                <a href="/School/modules/schools/view.php?id=<?= (int) $school['id'] ?>" class="hover:underline"><?= h($school['name']) ?></a>
                            </td>
                            <td class="px-4 py-3 text-slate-600"><?= h($school['code']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h($enumLabel($school['education_level'])) ?> &middot; <?= h($enumLabel($school['ownership'])) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h($school['district']) ?></td>
                            <td class="px-4 py-3">
                                <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$school['status']] ?? 'bg-slate-100 text-slate-600') ?>">
                                    <?= h($enumLabel($school['status'])) ?>
                                </span>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                <?php if ($filters['deleted']): ?>
                                    <?php if ($canManage): ?>
                                        <form method="post" class="inline">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="action" value="restore">
                                            <input type="hidden" name="school_id" value="<?= (int) $school['id'] ?>">
                                            <button class="text-blue-700 hover:underline text-xs">Restore</button>
                                        </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <a href="/School/modules/schools/view.php?id=<?= (int) $school['id'] ?>" class="text-blue-700 hover:underline text-xs">View</a>
                                    <?php if ($canManage): ?>
                                        <a href="/School/modules/schools/edit.php?id=<?= (int) $school['id'] ?>" class="text-blue-700 hover:underline text-xs">Edit</a>
                                        <a href="/School/modules/schools/logo.php?id=<?= (int) $school['id'] ?>" class="text-blue-700 hover:underline text-xs">Logo</a>
                                        <form method="post" class="inline" onsubmit="return confirm('Archive this school? It will be hidden from the active list but never permanently deleted.');">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="action" value="archive">
                                            <input type="hidden" name="school_id" value="<?= (int) $school['id'] ?>">
                                            <button class="text-red-600 hover:underline text-xs">Archive</button>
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
                   class="px-3 py-1 rounded <?= $p === $result['page'] ? 'bg-blue-800 text-white' : 'bg-white text-slate-600 hover:bg-slate-100' ?>">
                    <?= $p ?>
                </a>
            <?php endfor; ?>
        </div>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
