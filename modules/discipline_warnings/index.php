<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/discipline_warning_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'discipline.view', false);
$canIssue = user_has_permission($conn, $userId, 'discipline.warning.issue');
$canEdit = user_has_permission($conn, $userId, 'discipline.edit');

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!$canEdit) {
        http_response_code(403);
        exit('Access denied.');
    }
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $id = (int) ($_POST['warning_id'] ?? 0);
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'resolve') {
            $result = set_discipline_warning_status($conn, $userId, $id, 'resolved');
        } elseif ($action === 'escalate') {
            $result = set_discipline_warning_status($conn, $userId, $id, 'escalated');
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
    'warning_type' => (string) ($_GET['warning_type'] ?? ''),
    'status' => (string) ($_GET['status'] ?? ''),
];

$page = max(1, (int) ($_GET['page'] ?? 1));
$result = get_discipline_warnings($conn, $filters, $page, 20);
$warnings = $result['items'];

$typeBadge = ['verbal' => 'bg-slate-100 text-slate-600', 'written' => 'bg-amber-100 text-amber-700', 'final' => 'bg-red-100 text-red-700'];
$statusBadge = ['active' => 'bg-amber-100 text-amber-700', 'resolved' => 'bg-green-100 text-green-700', 'escalated' => 'bg-red-100 text-red-700'];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Warnings';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Warnings</h1>
            <?php if ($canIssue): ?>
                <a href="/School/modules/discipline_warnings/create.php" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">+ Issue Warning</a>
            <?php endif; ?>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            <input type="text" name="search" placeholder="Warning no., admission no., name..." value="<?= h($filters['search']) ?>" class="rounded-lg border-slate-300 text-sm lg:col-span-2">
            <select name="warning_type" class="rounded-lg border-slate-300 text-sm">
                <option value="">All types</option>
                <?php foreach (DISCIPLINE_WARNING_TYPES as $t): ?>
                    <option value="<?= h($t) ?>" <?= $filters['warning_type'] === $t ? 'selected' : '' ?>><?= h(ucfirst($t)) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="status" class="rounded-lg border-slate-300 text-sm">
                <option value="">All statuses</option>
                <?php foreach (DISCIPLINE_WARNING_STATUSES as $s): ?>
                    <option value="<?= h($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= h(ucfirst($s)) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="flex justify-end gap-2">
                <a href="/School/modules/discipline_warnings/index.php" class="text-sm text-slate-500 hover:underline self-center">Clear</a>
                <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
            </div>
        </form>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 sticky top-0">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Warning No.</th>
                        <th class="px-4 py-3">Student</th>
                        <th class="px-4 py-3">Type</th>
                        <th class="px-4 py-3">Reason</th>
                        <th class="px-4 py-3">Issued By</th>
                        <th class="px-4 py-3">Date</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($warnings)): ?>
                        <tr><td colspan="8" class="px-4 py-6 text-center text-slate-400">No warnings found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($warnings as $w): ?>
                        <tr>
                            <td class="px-4 py-3 font-mono text-xs text-slate-500"><?= h($w['warning_number']) ?></td>
                            <td class="px-4 py-3 font-medium text-slate-800">
                                <a href="/School/modules/discipline_warnings/view.php?id=<?= (int) $w['id'] ?>" class="hover:underline"><?= h($w['student_full_name']) ?></a>
                            </td>
                            <td class="px-4 py-3"><span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($typeBadge[$w['warning_type']] ?? '') ?>"><?= h(ucfirst($w['warning_type'])) ?></span></td>
                            <td class="px-4 py-3 text-slate-600"><?= h($w['reason']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) ($w['issued_by_name'] ?? '—')) ?></td>
                            <td class="px-4 py-3 text-slate-500"><?= h($w['warning_date']) ?></td>
                            <td class="px-4 py-3"><span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$w['status']] ?? '') ?>"><?= h(ucfirst($w['status'])) ?></span></td>
                            <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                <a href="/School/modules/discipline_warnings/view.php?id=<?= (int) $w['id'] ?>" class="text-blue-700 hover:underline text-xs">View</a>
                                <?php if ($canEdit && $w['status'] === 'active'): ?>
                                    <form method="post" class="inline">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="resolve">
                                        <input type="hidden" name="warning_id" value="<?= (int) $w['id'] ?>">
                                        <button class="text-green-700 hover:underline text-xs">Resolve</button>
                                    </form>
                                    <form method="post" class="inline">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="escalate">
                                        <input type="hidden" name="warning_id" value="<?= (int) $w['id'] ?>">
                                        <button class="text-red-600 hover:underline text-xs">Escalate</button>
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
