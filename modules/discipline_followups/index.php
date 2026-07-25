<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/discipline_followup_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'discipline.followup.manage', false);

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $id = (int) ($_POST['followup_id'] ?? 0);
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'close') {
            $result = set_discipline_followup_status($conn, $userId, $id, 'closed');
        } elseif ($action === 'reopen') {
            $result = set_discipline_followup_status($conn, $userId, $id, 'reopened');
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$filters = [
    'status' => (string) ($_GET['status'] ?? ''),
    'responsible_staff_user_id' => (string) ($_GET['responsible_staff_user_id'] ?? ''),
];

$page = max(1, (int) ($_GET['page'] ?? 1));
$result = get_discipline_followups($conn, $filters, $page, 20);
$followups = $result['items'];

$statusBadge = ['open' => 'bg-amber-100 text-amber-700', 'closed' => 'bg-green-100 text-green-700', 'reopened' => 'bg-red-100 text-red-700'];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Follow-ups';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Discipline Follow-ups</h1>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 grid grid-cols-1 sm:grid-cols-3 gap-3">
            <select name="status" class="rounded-lg border-slate-300 text-sm">
                <option value="">All statuses</option>
                <?php foreach (DISCIPLINE_FOLLOWUP_STATUSES as $s): ?>
                    <option value="<?= h($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= h(ucfirst($s)) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="sm:col-span-2 flex justify-end gap-2">
                <a href="/School/modules/discipline_followups/index.php" class="text-sm text-slate-500 hover:underline self-center">Clear</a>
                <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
            </div>
        </form>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 sticky top-0">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Student</th>
                        <th class="px-4 py-3">Case</th>
                        <th class="px-4 py-3">Responsible Staff</th>
                        <th class="px-4 py-3">Follow-up Date</th>
                        <th class="px-4 py-3">Next Review</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($followups)): ?>
                        <tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">No follow-ups found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($followups as $f): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800">
                                <a href="/School/modules/discipline_followups/view.php?id=<?= (int) $f['id'] ?>" class="hover:underline"><?= h($f['student_full_name']) ?></a>
                            </td>
                            <td class="px-4 py-3 text-slate-600"><a href="/School/modules/discipline_cases/view.php?id=<?= (int) $f['case_id'] ?>" class="text-blue-700 hover:underline"><?= h($f['case_number']) ?></a></td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) ($f['responsible_staff_name'] ?? '—')) ?></td>
                            <td class="px-4 py-3 text-slate-500"><?= h((string) ($f['follow_up_date'] ?? '—')) ?></td>
                            <td class="px-4 py-3 text-slate-500"><?= h((string) ($f['review_date'] ?? '—')) ?></td>
                            <td class="px-4 py-3"><span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$f['status']] ?? '') ?>"><?= h(ucfirst($f['status'])) ?></span></td>
                            <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                <a href="/School/modules/discipline_followups/view.php?id=<?= (int) $f['id'] ?>" class="text-blue-700 hover:underline text-xs">View</a>
                                <?php if ($f['status'] !== 'closed'): ?>
                                    <form method="post" class="inline">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="close">
                                        <input type="hidden" name="followup_id" value="<?= (int) $f['id'] ?>">
                                        <button class="text-green-700 hover:underline text-xs">Close</button>
                                    </form>
                                <?php else: ?>
                                    <form method="post" class="inline">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="reopen">
                                        <input type="hidden" name="followup_id" value="<?= (int) $f['id'] ?>">
                                        <button class="text-amber-700 hover:underline text-xs">Reopen</button>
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
