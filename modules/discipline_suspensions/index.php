<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/discipline_suspension_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'discipline.view', false);
$canCreate = user_has_permission($conn, $userId, 'discipline.suspension.create');
$canApprove = user_has_permission($conn, $userId, 'discipline.suspension.approve');

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $id = (int) ($_POST['suspension_id'] ?? 0);
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'approve' && $canApprove) {
            $result = approve_discipline_suspension($conn, $userId, $id);
        } elseif ($action === 'reject' && $canApprove) {
            $result = reject_discipline_suspension($conn, $userId, $id, (string) ($_POST['reason'] ?? ''));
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
];

$page = max(1, (int) ($_GET['page'] ?? 1));
$result = get_discipline_suspensions($conn, $filters, $page, 20);
$suspensions = $result['items'];

$statusBadge = ['pending' => 'bg-amber-100 text-amber-700', 'approved' => 'bg-blue-100 text-blue-700', 'active' => 'bg-red-100 text-red-700', 'completed' => 'bg-green-100 text-green-700', 'cancelled' => 'bg-slate-100 text-slate-400'];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Suspensions';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Suspensions</h1>
            <?php if ($canCreate): ?>
                <a href="/School/modules/discipline_suspensions/create.php" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">+ Create Suspension</a>
            <?php endif; ?>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            <input type="text" name="search" placeholder="Suspension no., admission no., name..." value="<?= h($filters['search']) ?>" class="rounded-lg border-slate-300 text-sm lg:col-span-2">
            <select name="status" class="rounded-lg border-slate-300 text-sm">
                <option value="">All statuses</option>
                <?php foreach (DISCIPLINE_SUSPENSION_STATUSES as $s): ?>
                    <option value="<?= h($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= h(ucfirst($s)) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="flex justify-end gap-2">
                <a href="/School/modules/discipline_suspensions/index.php" class="text-sm text-slate-500 hover:underline self-center">Clear</a>
                <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
            </div>
        </form>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 sticky top-0">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Suspension No.</th>
                        <th class="px-4 py-3">Student</th>
                        <th class="px-4 py-3">Start Date</th>
                        <th class="px-4 py-3">End Date</th>
                        <th class="px-4 py-3">Days</th>
                        <th class="px-4 py-3">Approved By</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($suspensions)): ?>
                        <tr><td colspan="8" class="px-4 py-6 text-center text-slate-400">No suspensions found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($suspensions as $s): ?>
                        <tr>
                            <td class="px-4 py-3 font-mono text-xs text-slate-500"><?= h($s['suspension_number']) ?></td>
                            <td class="px-4 py-3 font-medium text-slate-800">
                                <a href="/School/modules/discipline_suspensions/view.php?id=<?= (int) $s['id'] ?>" class="hover:underline"><?= h($s['student_full_name']) ?></a>
                            </td>
                            <td class="px-4 py-3 text-slate-600"><?= h($s['start_date']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h($s['end_date']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= (int) $s['days_suspended'] ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) ($s['approved_by_name'] ?? '—')) ?></td>
                            <td class="px-4 py-3"><span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$s['effective_status']] ?? '') ?>"><?= h(ucfirst($s['effective_status'])) ?></span></td>
                            <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                <a href="/School/modules/discipline_suspensions/view.php?id=<?= (int) $s['id'] ?>" class="text-blue-700 hover:underline text-xs">View</a>
                                <?php if ($canApprove && $s['status'] === 'pending'): ?>
                                    <form method="post" class="inline">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="approve">
                                        <input type="hidden" name="suspension_id" value="<?= (int) $s['id'] ?>">
                                        <button class="text-green-700 hover:underline text-xs">Approve</button>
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
