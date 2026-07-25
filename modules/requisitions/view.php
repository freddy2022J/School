<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/requisition_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'requisition.view', false);

$id = (int) ($_GET['id'] ?? 0);
$requisition = get_requisition($conn, $id);
if ($requisition === null) {
    redirect_to('/School/modules/requisitions/index.php');
}

$seesAll = user_has_permission($conn, $userId, 'requisition.approve') || get_user_role_code($conn, $userId) === 'super_admin';
if (!$seesAll && $requisition['requester_user_id'] !== $userId) {
    http_response_code(403);
    exit('Access denied.');
}

$error = '';
$message = '';
$canDecide = user_has_permission($conn, $userId, 'requisition.approve') && user_can_act_on_requisition($conn, $userId, $requisition) && $requisition['status'] === 'pending';
$canCancel = in_array($requisition['status'], ['pending', 'approved'], true)
    && ($requisition['requester_user_id'] === $userId || get_user_role_code($conn, $userId) === 'super_admin');
$canPurchase = user_has_permission($conn, $userId, 'purchase.manage') && $requisition['current_stage'] === 'purchase' && $requisition['status'] === 'approved';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $decisionMap = ['approve' => 'approved', 'reject' => 'rejected', 'forward' => 'forwarded', 'comment' => 'commented'];
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if (isset($decisionMap[$action]) && $canDecide) {
            $result = decide_requisition_stage($conn, $userId, $id, $decisionMap[$action], (string) ($_POST['comment'] ?? ''));
        } elseif ($action === 'cancel' && $canCancel) {
            $result = cancel_requisition($conn, $userId, $id, (string) ($_POST['reason'] ?? ''));
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
            $requisition = get_requisition($conn, $id);
            $canDecide = user_has_permission($conn, $userId, 'requisition.approve') && user_can_act_on_requisition($conn, $userId, $requisition) && $requisition['status'] === 'pending';
            $canCancel = in_array($requisition['status'], ['pending', 'approved'], true)
                && ($requisition['requester_user_id'] === $userId || get_user_role_code($conn, $userId) === 'super_admin');
            $canPurchase = user_has_permission($conn, $userId, 'purchase.manage') && $requisition['current_stage'] === 'purchase' && $requisition['status'] === 'approved';
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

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
$pageTitle = 'Requisition ' . $requisition['requisition_number'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Requisition Details</h1>
                <a href="/School/modules/requisitions/index.php" class="text-blue-700 hover:underline text-sm">Back to Requisitions</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <div class="bg-white shadow rounded-xl p-6">
                <div class="flex items-center justify-between flex-wrap gap-2 mb-4">
                    <div>
                        <div class="font-mono text-sm text-slate-500"><?= h($requisition['requisition_number']) ?></div>
                        <div class="text-lg font-bold text-slate-800"><?= h($requisition['requester_name']) ?></div>
                        <div class="text-xs text-slate-400"><?= h((string) ($requisition['department_name'] ?? 'No department')) ?> &middot; <?= h(date('d M Y', strtotime($requisition['created_at']))) ?></div>
                    </div>
                    <div class="text-right">
                        <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$requisition['status']] ?? 'bg-slate-100 text-slate-600') ?>"><?= h(ucfirst($requisition['status'])) ?></span>
                        <div class="text-xs text-slate-400 mt-1">Stage: <?= h(ucfirst($requisition['current_stage'])) ?></div>
                    </div>
                </div>

                <?php if (!empty($requisition['reason'])): ?><p class="text-sm text-slate-600 mb-4"><?= h($requisition['reason']) ?></p><?php endif; ?>

                <table class="w-full text-sm border-t border-slate-100 pt-2">
                    <thead><tr class="text-left text-slate-500"><th class="py-2">Item</th><th class="py-2">Qty</th><th class="py-2 text-right">Est. Cost</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($requisition['items'] as $item): ?>
                            <tr><td class="py-2"><?= h($item['item_name']) ?></td><td class="py-2"><?= (int) $item['quantity'] ?></td><td class="py-2 text-right"><?= $item['estimated_cost'] !== null ? 'RWF ' . number_format($item['estimated_cost'], 2) : '—' ?></td></tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot><tr class="font-semibold"><td class="py-2" colspan="2">Total Estimated</td><td class="py-2 text-right">RWF <?= number_format($requisition['total_estimated_cost'], 2) ?></td></tr></tfoot>
                </table>

                <?php if (!empty($requisition['attachments'])): ?>
                <div class="mt-4 pt-4 border-t border-slate-100">
                    <h2 class="text-sm font-semibold text-slate-700 mb-2">Attachments</h2>
                    <ul class="space-y-1">
                        <?php foreach ($requisition['attachments'] as $att): ?>
                            <li><a href="/School/modules/requisitions/attachment_download.php?id=<?= (int) $att['id'] ?>" class="text-blue-700 hover:underline text-sm"><?= h((string) ($att['original_name'] ?? 'Attachment')) ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <?php endif; ?>

                <div class="mt-4 pt-4 border-t border-slate-100">
                    <h2 class="text-sm font-semibold text-slate-700 mb-2">Approval History</h2>
                    <?php if (empty($requisition['approvals'])): ?>
                        <p class="text-sm text-slate-400">No decisions recorded yet.</p>
                    <?php else: ?>
                        <ul class="space-y-2 text-sm">
                            <?php foreach ($requisition['approvals'] as $a): ?>
                                <li class="border border-slate-100 rounded-lg p-2">
                                    <span class="font-medium text-slate-800"><?= h($a['approver_name']) ?></span>
                                    <span class="text-slate-500"> (<?= h(ucfirst($a['stage'])) ?>) — </span>
                                    <span class="font-medium <?= $a['decision'] === 'rejected' ? 'text-red-600' : 'text-slate-700' ?>"><?= h(ucfirst($a['decision'])) ?></span>
                                    <?php if (!empty($a['comment'])): ?><div class="text-slate-500 mt-1"><?= h($a['comment']) ?></div><?php endif; ?>
                                    <div class="text-xs text-slate-400 mt-1"><?= h(date('d M Y H:i', strtotime($a['created_at']))) ?></div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>

                <?php if ($requisition['purchase'] !== null): ?>
                <div class="mt-4 pt-4 border-t border-slate-100">
                    <h2 class="text-sm font-semibold text-slate-700 mb-2">Purchase Record</h2>
                    <dl class="grid grid-cols-2 gap-2 text-sm">
                        <div><dt class="text-slate-500">Supplier</dt><dd class="font-medium"><?= h((string) ($requisition['purchase']['supplier_name'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-500">Purchase Date</dt><dd class="font-medium"><?= h((string) ($requisition['purchase']['purchase_date'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-500">Amount Paid</dt><dd class="font-medium">RWF <?= number_format($requisition['purchase']['amount_paid'], 2) ?></dd></div>
                        <div><dt class="text-slate-500">Payment Method</dt><dd class="font-medium"><?= h((string) ($requisition['purchase']['payment_method_name'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-500">Receipt No.</dt><dd class="font-medium"><?= h((string) ($requisition['purchase']['receipt_number'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-500">Completed By</dt><dd class="font-medium"><?= h((string) ($requisition['purchase']['completed_by_name'] ?? '—')) ?></dd></div>
                        <div class="col-span-2"><dt class="text-slate-500">Items Received</dt><dd class="font-medium"><?= h((string) ($requisition['purchase']['items_received'] ?? '—')) ?></dd></div>
                    </dl>
                </div>
                <?php endif; ?>

                <?php if ($canDecide): ?>
                <form method="post" class="mt-6 pt-4 border-t border-slate-100 flex flex-wrap items-center gap-2">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input name="comment" placeholder="Comment (optional)" class="flex-1 min-w-[200px] rounded-lg border-slate-300 text-sm">
                    <button type="submit" name="action" value="approve" class="bg-green-700 hover:bg-green-600 text-white rounded-lg px-4 py-2 text-sm font-medium">Approve</button>
                    <button type="submit" name="action" value="forward" class="bg-blue-700 hover:bg-blue-600 text-white rounded-lg px-4 py-2 text-sm font-medium">Forward</button>
                    <button type="submit" name="action" value="reject" onclick="return confirm('Reject this requisition?');" class="bg-red-600 hover:bg-red-500 text-white rounded-lg px-4 py-2 text-sm font-medium">Reject</button>
                    <button type="submit" name="action" value="comment" class="border border-slate-300 text-slate-600 hover:bg-slate-50 rounded-lg px-4 py-2 text-sm font-medium">Comment Only</button>
                </form>
                <?php endif; ?>

                <?php if ($canPurchase): ?>
                <div class="mt-4">
                    <a href="/School/modules/requisitions/purchase.php?id=<?= (int) $requisition['id'] ?>" class="bg-teal-700 hover:bg-teal-600 text-white rounded-lg px-4 py-2 text-sm font-medium inline-block">Record Purchase</a>
                </div>
                <?php endif; ?>

                <?php if ($canCancel): ?>
                <form method="post" class="mt-6 pt-4 border-t border-slate-100" onsubmit="return confirm('Cancel this requisition?');">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="action" value="cancel">
                    <label class="block text-xs font-medium text-slate-700">Cancel Requisition</label>
                    <div class="flex gap-2 mt-1">
                        <input name="reason" required maxlength="255" placeholder="Reason for cancelling" class="flex-1 rounded-lg border-slate-300 text-sm">
                        <button class="bg-red-600 hover:bg-red-500 text-white rounded-lg px-4 text-sm font-medium">Cancel</button>
                    </div>
                </form>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
