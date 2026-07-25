<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/library_fine_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'library.view', false);
$canManage = user_has_permission($conn, $userId, 'library.fine.manage');
$canExport = user_has_permission($conn, $userId, 'library.export');
$roleCode = get_user_role_code($conn, $userId);
$canWaive = in_array($roleCode, ['director', 'super_admin'], true);

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $id = (int) ($_POST['fine_id'] ?? 0);
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'mark_paid' && $canManage) {
            $result = mark_fine_paid($conn, $userId, $id);
        } elseif ($action === 'waive' && $canWaive) {
            $result = waive_library_fine($conn, $userId, $id, (string) ($_POST['reason'] ?? ''));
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

if ($canExport && ($_GET['export'] ?? '') === 'csv') {
    $rows = get_library_fines($conn, $filters, 1, 5000)['items'];
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="library_fines.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Fine No.', 'Borrower', 'Book', 'Reason', 'Amount', 'Status', 'Date']);
    foreach ($rows as $r) {
        fputcsv($out, [$r['fine_number'], $r['borrower_name'], $r['book_title'], $r['reason'], $r['amount'], $r['status'], $r['created_at']]);
    }
    fclose($out);
    exit;
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$result = get_library_fines($conn, $filters, $page, 20);
$fines = $result['items'];

$statusBadge = ['pending' => 'bg-amber-100 text-amber-700', 'paid' => 'bg-green-100 text-green-700', 'waived' => 'bg-violet-100 text-violet-700', 'cancelled' => 'bg-slate-100 text-slate-400'];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Library Fines';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Library Fines</h1>
            <div class="flex items-center gap-3">
                <?php if ($canExport): ?><a href="?<?= h(http_build_query(array_merge($filters, ['export' => 'csv']))) ?>" class="text-sm text-blue-700 hover:underline">Export CSV</a><?php endif; ?>
                <button onclick="window.print()" class="text-sm text-blue-700 hover:underline">Print</button>
            </div>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            <input type="text" name="search" placeholder="Fine no., borrower..." value="<?= h($filters['search']) ?>" class="rounded-lg border-slate-300 text-sm lg:col-span-2">
            <select name="status" class="rounded-lg border-slate-300 text-sm">
                <option value="">All statuses</option>
                <?php foreach (LIBRARY_FINE_STATUSES as $s): ?>
                    <option value="<?= h($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= h(ucfirst($s)) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="flex justify-end gap-2">
                <a href="/School/modules/library_fines/index.php" class="text-sm text-slate-500 hover:underline self-center">Clear</a>
                <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
            </div>
        </form>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 sticky top-0">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Fine No.</th>
                        <th class="px-4 py-3">Borrower</th>
                        <th class="px-4 py-3">Book</th>
                        <th class="px-4 py-3">Reason</th>
                        <th class="px-4 py-3">Amount</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($fines)): ?>
                        <tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">No fines found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($fines as $f): ?>
                        <tr>
                            <td class="px-4 py-3 font-mono text-xs text-slate-500"><a href="/School/modules/library_fines/view.php?id=<?= (int) $f['id'] ?>" class="text-blue-700 hover:underline"><?= h($f['fine_number']) ?></a></td>
                            <td class="px-4 py-3 font-medium text-slate-800"><?= h($f['borrower_name']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h($f['book_title']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h(ucwords(str_replace('_', ' ', $f['reason']))) ?></td>
                            <td class="px-4 py-3 text-slate-700">RWF <?= number_format($f['amount'], 2) ?></td>
                            <td class="px-4 py-3"><span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$f['status']] ?? '') ?>"><?= h(ucfirst($f['status'])) ?></span></td>
                            <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                <a href="/School/modules/library_fines/view.php?id=<?= (int) $f['id'] ?>" class="text-blue-700 hover:underline text-xs">View</a>
                                <?php if ($canManage && $f['status'] === 'pending'): ?>
                                    <form method="post" class="inline">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="mark_paid">
                                        <input type="hidden" name="fine_id" value="<?= (int) $f['id'] ?>">
                                        <button class="text-green-700 hover:underline text-xs">Mark Paid</button>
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
