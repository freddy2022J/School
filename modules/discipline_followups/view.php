<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/discipline_followup_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'discipline.followup.manage', false);

$id = (int) ($_GET['id'] ?? 0);
$followup = get_discipline_followup($conn, $id);
if ($followup === null) {
    redirect_to('/School/modules/discipline_followups/index.php');
}

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'update') {
            $result = update_discipline_followup($conn, $userId, $id, $_POST);
        } elseif ($action === 'close') {
            $result = set_discipline_followup_status($conn, $userId, $id, 'closed');
        } elseif ($action === 'reopen') {
            $result = set_discipline_followup_status($conn, $userId, $id, 'reopened');
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
            $followup = get_discipline_followup($conn, $id);
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$statusBadge = ['open' => 'bg-amber-100 text-amber-700', 'closed' => 'bg-green-100 text-green-700', 'reopened' => 'bg-red-100 text-red-700'];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Follow-up Details';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Follow-up Details</h1>
                <a href="/School/modules/discipline_followups/index.php" class="text-blue-700 hover:underline text-sm">Back to Follow-ups</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <div class="bg-white shadow rounded-xl p-6 mb-4">
                <div class="flex items-center justify-between mb-4">
                    <div>
                        <div class="font-semibold text-slate-800"><?= h($followup['student_full_name']) ?></div>
                        <div class="text-xs text-slate-500">Case: <a href="/School/modules/discipline_cases/view.php?id=<?= (int) $followup['case_id'] ?>" class="text-blue-700 hover:underline"><?= h($followup['case_number']) ?></a></div>
                    </div>
                    <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$followup['status']] ?? '') ?>"><?= h(ucfirst($followup['status'])) ?></span>
                </div>

                <form method="post" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="action" value="update">
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Next Action</label>
                        <input name="next_action" maxlength="255" value="<?= h((string) ($followup['next_action'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Review Date</label>
                        <input type="date" name="review_date" value="<?= h((string) ($followup['review_date'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-slate-700">Comments</label>
                        <textarea name="comments" rows="2" class="mt-1 w-full rounded-lg border-slate-300"><?= h((string) ($followup['comments'] ?? '')) ?></textarea>
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-slate-700">Outcome</label>
                        <textarea name="outcome" rows="2" class="mt-1 w-full rounded-lg border-slate-300"><?= h((string) ($followup['outcome'] ?? '')) ?></textarea>
                    </div>
                    <div class="md:col-span-2 flex justify-end pt-2 border-t border-slate-100">
                        <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-5 py-2.5 font-medium">Save Changes</button>
                    </div>
                </form>

                <div class="flex gap-3 mt-4 pt-4 border-t border-slate-100">
                    <?php if ($followup['status'] !== 'closed'): ?>
                        <form method="post"><input type="hidden" name="csrf_token" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="close"><button class="bg-green-700 hover:bg-green-600 text-white rounded-lg px-4 py-2 text-sm font-medium">Close Follow-up</button></form>
                    <?php else: ?>
                        <form method="post"><input type="hidden" name="csrf_token" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="reopen"><button class="bg-amber-700 hover:bg-amber-600 text-white rounded-lg px-4 py-2 text-sm font-medium">Reopen Follow-up</button></form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
