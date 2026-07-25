<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/library_fine_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'library.view', false);
$canManage = user_has_permission($conn, $userId, 'library.fine.manage');
$roleCode = get_user_role_code($conn, $userId);
$canWaive = in_array($roleCode, ['director', 'super_admin'], true);

$id = (int) ($_GET['id'] ?? 0);
$fine = get_library_fine($conn, $id);
if ($fine === null) {
    redirect_to('/School/modules/library_fines/index.php');
}

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'mark_paid' && $canManage) {
            $result = mark_fine_paid($conn, $userId, $id);
        } elseif ($action === 'waive' && $canWaive) {
            $result = waive_library_fine($conn, $userId, $id, (string) ($_POST['reason'] ?? ''));
        } elseif ($action === 'cancel' && $canManage) {
            $result = cancel_library_fine($conn, $userId, $id, (string) ($_POST['reason'] ?? ''));
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
            $fine = get_library_fine($conn, $id);
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$statusBadge = ['pending' => 'bg-amber-100 text-amber-700', 'paid' => 'bg-green-100 text-green-700', 'waived' => 'bg-violet-100 text-violet-700', 'cancelled' => 'bg-slate-100 text-slate-400'];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Fine ' . $fine['fine_number'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Fine Details</h1>
                <a href="/School/modules/library_fines/index.php" class="text-blue-700 hover:underline text-sm">Back to Fines</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <div class="bg-white shadow rounded-xl p-6">
                <div class="flex items-center justify-between mb-4">
                    <div class="font-mono text-sm text-slate-500"><?= h($fine['fine_number']) ?></div>
                    <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$fine['status']] ?? '') ?>"><?= h(ucfirst($fine['status'])) ?></span>
                </div>

                <dl class="grid grid-cols-2 gap-4 text-sm border-t border-slate-100 pt-4">
                    <div><dt class="text-slate-500">Borrower</dt><dd class="font-medium text-slate-800"><?= h($fine['borrower_name']) ?></dd></div>
                    <div><dt class="text-slate-500">Book</dt><dd class="font-medium text-slate-800"><?= h($fine['book_title']) ?> <span class="text-xs text-slate-400 font-mono"><?= h($fine['book_code']) ?></span></dd></div>
                    <div><dt class="text-slate-500">Borrow No.</dt><dd class="font-medium text-slate-800"><a href="/School/modules/library_borrowings/view.php?id=<?= (int) $fine['borrowing_id'] ?>" class="text-blue-700 hover:underline"><?= h($fine['borrow_number']) ?></a></dd></div>
                    <div><dt class="text-slate-500">Reason</dt><dd class="font-medium text-slate-800"><?= h(ucwords(str_replace('_', ' ', $fine['reason']))) ?></dd></div>
                    <div><dt class="text-slate-500">Amount</dt><dd class="font-medium text-slate-800">RWF <?= number_format($fine['amount'], 2) ?></dd></div>
                    <div><dt class="text-slate-500">Date</dt><dd class="font-medium text-slate-800"><?= h(date('d M Y', strtotime($fine['created_at']))) ?></dd></div>
                    <?php if ($fine['status'] === 'paid'): ?>
                        <div><dt class="text-slate-500">Paid At</dt><dd class="font-medium text-slate-800"><?= h((string) $fine['paid_at']) ?></dd></div>
                    <?php endif; ?>
                    <?php if ($fine['status'] === 'waived'): ?>
                        <div><dt class="text-slate-500">Waived By</dt><dd class="font-medium text-slate-800"><?= h((string) ($fine['waived_by_name'] ?? '—')) ?></dd></div>
                        <div class="col-span-2"><dt class="text-slate-500">Waive Reason</dt><dd class="font-medium text-slate-800"><?= h((string) ($fine['waived_reason'] ?? '—')) ?></dd></div>
                    <?php endif; ?>
                </dl>

                <?php if ($fine['status'] === 'pending'): ?>
                <div class="mt-6 pt-4 border-t border-slate-100 space-y-3">
                    <?php if ($canManage): ?>
                        <form method="post"><input type="hidden" name="csrf_token" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="mark_paid"><button class="bg-green-700 hover:bg-green-600 text-white rounded-lg px-4 py-2 text-sm font-medium">Mark as Paid</button></form>
                    <?php endif; ?>
                    <?php if ($canWaive): ?>
                        <form method="post" class="flex gap-2" onsubmit="return confirm('Waive this fine?');">
                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                            <input type="hidden" name="action" value="waive">
                            <input name="reason" required maxlength="255" placeholder="Reason for waiving" class="flex-1 rounded-lg border-slate-300 text-sm">
                            <button class="bg-violet-700 hover:bg-violet-600 text-white rounded-lg px-4 text-sm font-medium">Waive Fine</button>
                        </form>
                        <p class="text-xs text-slate-400">Only Director/Super Admin may waive a fine.</p>
                    <?php else: ?>
                        <p class="text-xs text-slate-400">Waiving a fine requires Director or Super Admin approval.</p>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
