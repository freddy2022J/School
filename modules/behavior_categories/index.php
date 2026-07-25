<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/behavior_category_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'behavior.view', false);
$canManage = user_has_permission($conn, $userId, 'behavior.create');

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!$canManage) {
        http_response_code(403);
        exit('Access denied.');
    }

    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'create_category') {
            $result = create_behavior_category($conn, $userId, $_POST);
        } elseif ($action === 'category_activate') {
            $result = set_behavior_category_status($conn, $userId, (int) ($_POST['category_id'] ?? 0), 'active');
        } elseif ($action === 'category_deactivate') {
            $result = set_behavior_category_status($conn, $userId, (int) ($_POST['category_id'] ?? 0), 'inactive');
        } elseif ($action === 'create_reward') {
            $result = create_behavior_reward($conn, $userId, $_POST);
        } elseif ($action === 'reward_activate') {
            $result = set_behavior_reward_status($conn, $userId, (int) ($_POST['reward_id'] ?? 0), 'active');
        } elseif ($action === 'reward_deactivate') {
            $result = set_behavior_reward_status($conn, $userId, (int) ($_POST['reward_id'] ?? 0), 'inactive');
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$categories = get_behavior_categories($conn);
$rewards = get_behavior_rewards($conn);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Behavior Categories & Rewards';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Behavior Categories &amp; Rewards</h1>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div>
                <?php if ($canManage): ?>
                <div class="bg-white shadow rounded-xl p-6 mb-4">
                    <h2 class="text-sm font-semibold text-slate-700 mb-4">Add Behavior Category</h2>
                    <form method="post" class="space-y-3">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="action" value="create_category">
                        <input name="name" required maxlength="100" placeholder="e.g. Leadership" class="w-full rounded-lg border-slate-300">
                        <input name="description" maxlength="255" placeholder="Description" class="w-full rounded-lg border-slate-300">
                        <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2.5 font-medium">Add Category</button>
                    </form>
                </div>
                <?php endif; ?>
                <div class="bg-white shadow rounded-xl overflow-hidden">
                    <h2 class="text-sm font-semibold text-slate-700 px-4 pt-4">Behavior Categories</h2>
                    <table class="w-full text-sm mt-2">
                        <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Name</th><th class="px-4 py-3">Status</th><th class="px-4 py-3"></th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($categories as $cat): ?>
                                <tr>
                                    <td class="px-4 py-3 font-medium text-slate-800"><?= h($cat['name']) ?></td>
                                    <td class="px-4 py-3"><span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= $cat['status'] === 'active' ? 'bg-green-100 text-green-700' : 'bg-slate-100 text-slate-600' ?>"><?= h(ucfirst($cat['status'])) ?></span></td>
                                    <td class="px-4 py-3 text-right">
                                        <?php if ($canManage): ?>
                                        <form method="post" class="inline">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="action" value="<?= $cat['status'] === 'active' ? 'category_deactivate' : 'category_activate' ?>">
                                            <input type="hidden" name="category_id" value="<?= (int) $cat['id'] ?>">
                                            <button class="text-amber-700 hover:underline text-xs"><?= $cat['status'] === 'active' ? 'Deactivate' : 'Activate' ?></button>
                                        </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div>
                <?php if ($canManage): ?>
                <div class="bg-white shadow rounded-xl p-6 mb-4">
                    <h2 class="text-sm font-semibold text-slate-700 mb-4">Add Reward Type</h2>
                    <form method="post" class="space-y-3">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="action" value="create_reward">
                        <input name="name" required maxlength="100" placeholder="e.g. Certificate" class="w-full rounded-lg border-slate-300">
                        <input name="description" maxlength="255" placeholder="Description" class="w-full rounded-lg border-slate-300">
                        <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2.5 font-medium">Add Reward</button>
                    </form>
                </div>
                <?php endif; ?>
                <div class="bg-white shadow rounded-xl overflow-hidden">
                    <h2 class="text-sm font-semibold text-slate-700 px-4 pt-4">Reward Types</h2>
                    <table class="w-full text-sm mt-2">
                        <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Name</th><th class="px-4 py-3">Status</th><th class="px-4 py-3"></th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($rewards as $rw): ?>
                                <tr>
                                    <td class="px-4 py-3 font-medium text-slate-800"><?= h($rw['name']) ?></td>
                                    <td class="px-4 py-3"><span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= $rw['status'] === 'active' ? 'bg-green-100 text-green-700' : 'bg-slate-100 text-slate-600' ?>"><?= h(ucfirst($rw['status'])) ?></span></td>
                                    <td class="px-4 py-3 text-right">
                                        <?php if ($canManage): ?>
                                        <form method="post" class="inline">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="action" value="<?= $rw['status'] === 'active' ? 'reward_deactivate' : 'reward_activate' ?>">
                                            <input type="hidden" name="reward_id" value="<?= (int) $rw['id'] ?>">
                                            <button class="text-amber-700 hover:underline text-xs"><?= $rw['status'] === 'active' ? 'Deactivate' : 'Activate' ?></button>
                                        </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
