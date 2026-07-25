<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/discipline_suspension_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'discipline.view', false);
$canApprove = user_has_permission($conn, $userId, 'discipline.suspension.approve');
$canEdit = user_has_permission($conn, $userId, 'discipline.edit');

$id = (int) ($_GET['id'] ?? 0);
$suspension = get_discipline_suspension($conn, $id);
if ($suspension === null) {
    redirect_to('/School/modules/discipline_suspensions/index.php');
}

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'approve' && $canApprove) {
            $result = approve_discipline_suspension($conn, $userId, $id);
        } elseif ($action === 'reject' && $canApprove) {
            $result = reject_discipline_suspension($conn, $userId, $id, (string) ($_POST['reason'] ?? ''));
        } elseif ($action === 'record_return' && $canEdit) {
            $result = record_suspension_return($conn, $userId, $id, (string) ($_POST['return_date'] ?? ''));
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
            $suspension = get_discipline_suspension($conn, $id);
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$statusBadge = ['pending' => 'bg-amber-100 text-amber-700', 'approved' => 'bg-blue-100 text-blue-700', 'active' => 'bg-red-100 text-red-700', 'completed' => 'bg-green-100 text-green-700', 'cancelled' => 'bg-slate-100 text-slate-400'];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Suspension ' . $suspension['suspension_number'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Suspension Details</h1>
                <a href="/School/modules/discipline_suspensions/index.php" class="text-blue-700 hover:underline text-sm">Back to Suspensions</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <div class="bg-white shadow rounded-xl p-6">
                <div class="flex items-center justify-between mb-4">
                    <div>
                        <div class="font-mono text-sm text-slate-500"><?= h($suspension['suspension_number']) ?></div>
                        <div class="text-lg font-bold text-slate-800"><?= h($suspension['student_full_name']) ?></div>
                    </div>
                    <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$suspension['effective_status']] ?? '') ?>"><?= h(ucfirst($suspension['effective_status'])) ?></span>
                </div>

                <!-- Suspension timeline -->
                <div class="flex items-center gap-2 text-xs text-slate-500 mb-4">
                    <span class="px-2 py-1 rounded <?= in_array($suspension['status'], ['pending','approved','active','completed'], true) ? 'bg-blue-100 text-blue-700' : 'bg-slate-100' ?>">Requested</span>
                    <span>&rarr;</span>
                    <span class="px-2 py-1 rounded <?= in_array($suspension['status'], ['approved','active','completed'], true) ? 'bg-blue-100 text-blue-700' : 'bg-slate-100' ?>">Approved</span>
                    <span>&rarr;</span>
                    <span class="px-2 py-1 rounded <?= $suspension['effective_status'] === 'active' ? 'bg-red-100 text-red-700' : ($suspension['status'] === 'completed' || $suspension['effective_status'] === 'completed' ? 'bg-blue-100 text-blue-700' : 'bg-slate-100') ?>">Active</span>
                    <span>&rarr;</span>
                    <span class="px-2 py-1 rounded <?= $suspension['status'] === 'completed' || $suspension['effective_status'] === 'completed' ? 'bg-green-100 text-green-700' : 'bg-slate-100' ?>">Completed</span>
                </div>

                <dl class="grid grid-cols-2 gap-4 text-sm border-t border-slate-100 pt-4">
                    <div><dt class="text-slate-500">Admission No.</dt><dd class="font-medium text-slate-800"><?= h((string) ($suspension['admission_number'] ?? '—')) ?></dd></div>
                    <div><dt class="text-slate-500">Class</dt><dd class="font-medium text-slate-800"><?= h((string) ($suspension['class_name'] ?? '—')) ?></dd></div>
                    <div><dt class="text-slate-500">Start Date</dt><dd class="font-medium text-slate-800"><?= h($suspension['start_date']) ?></dd></div>
                    <div><dt class="text-slate-500">End Date</dt><dd class="font-medium text-slate-800"><?= h($suspension['end_date']) ?></dd></div>
                    <div><dt class="text-slate-500">Days Suspended</dt><dd class="font-medium text-slate-800"><?= (int) $suspension['days_suspended'] ?></dd></div>
                    <div><dt class="text-slate-500">Return Date</dt><dd class="font-medium text-slate-800"><?= h((string) ($suspension['return_date'] ?? '—')) ?></dd></div>
                    <div><dt class="text-slate-500">Approved By</dt><dd class="font-medium text-slate-800"><?= h((string) ($suspension['approved_by_name'] ?? '—')) ?></dd></div>
                    <div><dt class="text-slate-500">Parent Meeting Required</dt><dd class="font-medium text-slate-800"><?= $suspension['parent_meeting_required'] ? 'Yes' : 'No' ?></dd></div>
                    <?php if (!empty($suspension['case_number'])): ?>
                    <div><dt class="text-slate-500">Related Case</dt><dd class="font-medium text-slate-800"><a href="/School/modules/discipline_cases/view.php?id=<?= (int) $suspension['case_id'] ?>" class="text-blue-700 hover:underline"><?= h($suspension['case_number']) ?></a></dd></div>
                    <?php endif; ?>
                    <div class="col-span-2"><dt class="text-slate-500">Reason</dt><dd class="font-medium text-slate-800"><?= h($suspension['reason']) ?></dd></div>
                    <div class="col-span-2"><dt class="text-slate-500">Conditions for Return</dt><dd class="font-medium text-slate-800"><?= h((string) ($suspension['conditions_for_return'] ?? '—')) ?></dd></div>
                </dl>

                <?php if ($canApprove && $suspension['status'] === 'pending'): ?>
                <div class="mt-6 pt-4 border-t border-slate-100 grid grid-cols-1 md:grid-cols-2 gap-4">
                    <form method="post"><input type="hidden" name="csrf_token" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="approve"><button class="w-full bg-green-700 hover:bg-green-600 text-white rounded-lg px-4 py-2.5 text-sm font-medium">Approve Suspension</button></form>
                    <form method="post" onsubmit="return confirm('Reject this suspension?');">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="action" value="reject">
                        <div class="flex gap-2">
                            <input name="reason" required maxlength="255" placeholder="Reason for rejection" class="flex-1 rounded-lg border-slate-300 text-sm">
                            <button class="bg-red-600 hover:bg-red-500 text-white rounded-lg px-4 text-sm font-medium">Reject</button>
                        </div>
                    </form>
                </div>
                <?php endif; ?>

                <?php if ($canEdit && $suspension['effective_status'] === 'completed' && empty($suspension['return_date'])): ?>
                <form method="post" class="mt-6 pt-4 border-t border-slate-100">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="action" value="record_return">
                    <label class="block text-xs font-medium text-slate-700">Record Return to School</label>
                    <div class="flex gap-2 mt-1">
                        <input type="date" name="return_date" required value="<?= h(date('Y-m-d')) ?>" class="flex-1 rounded-lg border-slate-300 text-sm">
                        <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 text-sm font-medium">Record Return</button>
                    </div>
                </form>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
