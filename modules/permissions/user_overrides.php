<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'permissions.manage', false);

$targetId = (int) ($_GET['id'] ?? ($_POST['user_id'] ?? 0));
$target = get_user_full($conn, $targetId);
if ($target === null) {
    http_response_code(404);
    exit('User not found.');
}

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'add') {
            $result = set_user_permission_override(
                $conn,
                $userId,
                $targetId,
                (int) ($_POST['permission_id'] ?? 0),
                (string) ($_POST['type'] ?? '') === 'grant',
                (string) ($_POST['reason'] ?? ''),
                (string) ($_POST['expires_at'] ?? ''),
                (string) ($_POST['approval_notes'] ?? '')
            );
        } elseif ($action === 'remove') {
            $result = remove_user_permission_override($conn, $userId, $targetId, (int) ($_POST['permission_id'] ?? 0));
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$overrides = get_user_permission_overrides($conn, $targetId);
$grouped = get_permissions_grouped($conn);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Permission Overrides — ' . $target['full_name'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-3xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h1 class="text-2xl font-bold text-slate-800"><?= h($target['full_name']) ?></h1>
                    <p class="text-sm text-slate-500">Role: <?= h((string) $target['role_name']) ?> &middot; Individual permission overrides</p>
                </div>
                <a href="/School/modules/users/index.php" class="text-blue-700 hover:underline text-sm">Back to Users</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <div class="bg-white shadow rounded-xl p-6 mb-6">
                <h2 class="text-sm font-semibold text-slate-700 mb-4">Grant or deny a specific permission</h2>
                <p class="text-xs text-slate-500 mb-4">An individual override always wins over the role default — grant something their role doesn't have, or deny something it does.</p>
                <form method="post" class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="action" value="add">
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-slate-700">Permission</label>
                        <select name="permission_id" required class="mt-1 w-full rounded-lg border-slate-300">
                            <?php foreach ($grouped as $module => $permissions): ?>
                                <optgroup label="<?= h(ucfirst($module)) ?>">
                                    <?php foreach ($permissions as $perm): ?>
                                        <option value="<?= (int) $perm['id'] ?>"><?= h($perm['name']) ?> (<?= h($perm['code']) ?>)</option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Type</label>
                        <select name="type" required class="mt-1 w-full rounded-lg border-slate-300">
                            <option value="grant">Grant (allow)</option>
                            <option value="deny">Deny (block)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Reason</label>
                        <input name="reason" placeholder="Optional" class="mt-1 w-full rounded-lg border-slate-300">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Expires</label>
                        <input type="datetime-local" name="expires_at" class="mt-1 w-full rounded-lg border-slate-300">
                        <p class="text-xs text-slate-400 mt-1">Leave blank for a permanent override.</p>
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-slate-700">Approval Notes</label>
                        <input name="approval_notes" placeholder="e.g. Approved by Director on call, ref #123" class="mt-1 w-full rounded-lg border-slate-300">
                    </div>
                    <div class="md:col-span-4">
                        <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5 text-sm font-medium">Save Override</button>
                    </div>
                </form>
            </div>

            <div class="bg-white shadow rounded-xl overflow-hidden">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50">
                        <tr class="text-left text-slate-600">
                            <th class="px-4 py-3">Permission</th>
                            <th class="px-4 py-3">Type</th>
                            <th class="px-4 py-3">Reason</th>
                            <th class="px-4 py-3">Expires</th>
                            <th class="px-4 py-3">Set On</th>
                            <th class="px-4 py-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (empty($overrides)): ?>
                            <tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">No individual overrides for this user.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($overrides as $override): ?>
                            <tr class="<?= $override['is_expired'] ? 'opacity-50' : '' ?>">
                                <td class="px-4 py-3">
                                    <div class="text-slate-800"><?= h($override['name']) ?></div>
                                    <div class="text-xs text-slate-400 font-mono"><?= h($override['code']) ?></div>
                                </td>
                                <td class="px-4 py-3">
                                    <?php if ($override['type'] === 'grant'): ?>
                                        <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">Grant</span>
                                    <?php else: ?>
                                        <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-700">Deny</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3 text-slate-500"><?= h((string) ($override['reason'] ?? '—')) ?></td>
                                <td class="px-4 py-3 text-xs">
                                    <?php if ($override['expires_at'] === null): ?>
                                        <span class="text-slate-400">Never</span>
                                    <?php elseif ($override['is_expired']): ?>
                                        <span class="inline-block px-2 py-0.5 rounded-full font-medium bg-amber-100 text-amber-700">Expired <?= h($override['expires_at']) ?></span>
                                    <?php else: ?>
                                        <span class="text-slate-600"><?= h($override['expires_at']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3 text-slate-500 text-xs"><?= h($override['created_at']) ?></td>
                                <td class="px-4 py-3">
                                    <form method="post" onsubmit="return confirm('Remove this override?');">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="remove">
                                        <input type="hidden" name="user_id" value="<?= $targetId ?>">
                                        <input type="hidden" name="permission_id" value="<?= (int) $override['permission_id'] ?>">
                                        <button class="text-xs text-red-600 hover:underline">Remove</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
