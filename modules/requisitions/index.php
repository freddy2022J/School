<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/requisition_service.php';
require_once __DIR__ . '/../../app/services/department_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'requisition.view', false);

$seesAll = user_has_permission($conn, $userId, 'requisition.approve') || get_user_role_code($conn, $userId) === 'super_admin';

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = cancel_requisition($conn, $userId, (int) ($_POST['requisition_id'] ?? 0), (string) ($_POST['reason'] ?? ''));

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
    'department_id' => (string) ($_GET['department_id'] ?? ''),
];

if (!$seesAll) {
    $filters['requester_user_id'] = $userId;
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$result = get_requisitions($conn, $filters, $page, 20);
$requisitions = $result['items'];
$departments = get_departments($conn);

$statusBadge = [
    'pending' => 'bg-amber-100 text-amber-700',
    'approved' => 'bg-blue-100 text-blue-700',
    'rejected' => 'bg-red-100 text-red-700',
    'purchased' => 'bg-teal-100 text-teal-700',
    'completed' => 'bg-green-100 text-green-700',
    'cancelled' => 'bg-slate-100 text-slate-400',
];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Requisitions';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800"><?= $seesAll ? 'Requisitions' : 'My Requisitions' ?></h1>
            <div class="flex items-center gap-3">
                <?php if ($seesAll): ?>
                    <a href="/School/modules/requisitions/approvals.php" class="text-sm text-blue-700 hover:underline">My Approval Queue</a>
                <?php endif; ?>
                <?php if (user_has_permission($conn, $userId, 'requisition.create')): ?>
                    <a href="/School/modules/requisitions/create.php" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">+ New Requisition</a>
                <?php endif; ?>
            </div>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            <input type="text" name="search" placeholder="Requisition no. or requester..." value="<?= h($filters['search']) ?>" class="rounded-lg border-slate-300 text-sm">
            <?php if ($seesAll): ?>
            <select name="department_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All departments</option>
                <?php foreach ($departments as $dept): ?>
                    <option value="<?= (int) $dept['id'] ?>" <?= $filters['department_id'] === (string) $dept['id'] ? 'selected' : '' ?>><?= h($dept['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <?php endif; ?>
            <select name="status" class="rounded-lg border-slate-300 text-sm">
                <option value="">All statuses</option>
                <?php foreach (REQUISITION_STATUSES as $s): ?>
                    <option value="<?= h($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= h(ucfirst($s)) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="flex justify-end gap-2">
                <a href="/School/modules/requisitions/index.php" class="text-sm text-slate-500 hover:underline self-center">Clear</a>
                <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
            </div>
        </form>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 sticky top-0">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Requisition No.</th>
                        <?php if ($seesAll): ?><th class="px-4 py-3">Requester</th><?php endif; ?>
                        <th class="px-4 py-3">Department</th>
                        <th class="px-4 py-3">Items</th>
                        <th class="px-4 py-3">Est. Cost</th>
                        <th class="px-4 py-3">Stage</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($requisitions)): ?>
                        <tr><td colspan="8" class="px-4 py-6 text-center text-slate-400">No requisitions found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($requisitions as $req): ?>
                        <tr>
                            <td class="px-4 py-3 font-mono text-xs text-slate-500"><?= h($req['requisition_number']) ?></td>
                            <?php if ($seesAll): ?><td class="px-4 py-3 text-slate-600"><?= h($req['requester_name']) ?></td><?php endif; ?>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) ($req['department_name'] ?? '—')) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= (int) $req['item_count'] ?></td>
                            <td class="px-4 py-3 text-slate-800">RWF <?= number_format($req['total_estimated_cost'], 2) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h(ucfirst($req['current_stage'])) ?></td>
                            <td class="px-4 py-3">
                                <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$req['status']] ?? 'bg-slate-100 text-slate-600') ?>"><?= h(ucfirst($req['status'])) ?></span>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                <a href="/School/modules/requisitions/view.php?id=<?= (int) $req['id'] ?>" class="text-blue-700 hover:underline text-xs">View</a>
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
