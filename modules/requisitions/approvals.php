<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/requisition_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'requisition.approve', false);

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $decisionMap = ['approve' => 'approved', 'reject' => 'rejected', 'forward' => 'forwarded', 'comment' => 'commented'];
        $decision = $decisionMap[$action] ?? '';
        $result = $decision !== ''
            ? decide_requisition_stage($conn, $userId, (int) ($_POST['requisition_id'] ?? 0), $decision, (string) ($_POST['comment'] ?? ''))
            : ['success' => false, 'message' => 'Unknown action.'];

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

// Pull every pending requisition and keep only the ones this user is the
// valid approver for right now -- reuses the exact same authorization
// function the decision endpoint enforces, so the queue can never show a
// requisition the user isn't actually allowed to act on.
$allPending = get_requisitions($conn, ['status' => 'pending'], 1, 500)['items'];
$queue = [];
foreach ($allPending as $req) {
    $full = get_requisition($conn, $req['id']);
    if ($full !== null && user_can_act_on_requisition($conn, $userId, $full)) {
        $queue[] = $full;
    }
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'My Approval Queue';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">My Approval Queue</h1>
            <a href="/School/modules/requisitions/index.php" class="text-blue-700 hover:underline text-sm">All Requisitions</a>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <?php if (empty($queue)): ?>
            <div class="bg-white shadow rounded-xl p-6 text-center text-slate-400">Nothing awaiting your approval right now.</div>
        <?php endif; ?>

        <div class="space-y-4">
            <?php foreach ($queue as $req): ?>
                <div class="bg-white shadow rounded-xl p-5">
                    <div class="flex items-center justify-between flex-wrap gap-2 mb-2">
                        <div>
                            <span class="font-mono text-xs text-slate-500"><?= h($req['requisition_number']) ?></span>
                            <span class="ml-2 font-semibold text-slate-800"><?= h($req['requester_name']) ?></span>
                            <span class="text-slate-400 text-sm"> &middot; <?= h((string) ($req['department_name'] ?? 'No department')) ?></span>
                        </div>
                        <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium bg-amber-100 text-amber-700">Stage: <?= h(ucfirst($req['current_stage'])) ?></span>
                    </div>

                    <?php if (!empty($req['reason'])): ?><p class="text-sm text-slate-600 mb-2"><?= h($req['reason']) ?></p><?php endif; ?>

                    <table class="w-full text-sm mb-3">
                        <thead><tr class="text-left text-slate-500"><th class="py-1">Item</th><th class="py-1">Qty</th><th class="py-1 text-right">Est. Cost</th></tr></thead>
                        <tbody>
                            <?php foreach ($req['items'] as $item): ?>
                                <tr><td class="py-1"><?= h($item['item_name']) ?></td><td class="py-1"><?= (int) $item['quantity'] ?></td><td class="py-1 text-right"><?= $item['estimated_cost'] !== null ? number_format($item['estimated_cost'], 2) : '—' ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p class="text-sm font-medium text-slate-700 mb-3">Total estimated: RWF <?= number_format($req['total_estimated_cost'], 2) ?></p>

                    <form method="post" class="flex flex-wrap items-center gap-2 pt-3 border-t border-slate-100">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="requisition_id" value="<?= (int) $req['id'] ?>">
                        <input name="comment" placeholder="Comment (optional for approve/forward, shown either way)" class="flex-1 min-w-[200px] rounded-lg border-slate-300 text-sm">
                        <button type="submit" name="action" value="approve" class="bg-green-700 hover:bg-green-600 text-white rounded-lg px-4 py-2 text-sm font-medium">Approve</button>
                        <button type="submit" name="action" value="forward" class="bg-blue-700 hover:bg-blue-600 text-white rounded-lg px-4 py-2 text-sm font-medium">Forward</button>
                        <button type="submit" name="action" value="reject" onclick="return confirm('Reject this requisition?');" class="bg-red-600 hover:bg-red-500 text-white rounded-lg px-4 py-2 text-sm font-medium">Reject</button>
                        <button type="submit" name="action" value="comment" class="border border-slate-300 text-slate-600 hover:bg-slate-50 rounded-lg px-4 py-2 text-sm font-medium">Comment Only</button>
                    </form>
                    <a href="/School/modules/requisitions/view.php?id=<?= (int) $req['id'] ?>" class="block mt-2 text-xs text-blue-700 hover:underline">View full history</a>
                </div>
            <?php endforeach; ?>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
