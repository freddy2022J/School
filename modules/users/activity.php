<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'users.view', false);

$targetId = (int) ($_GET['id'] ?? 0);
$target = get_user_full($conn, $targetId);
if ($target === null) {
    http_response_code(404);
    exit('User not found.');
}

$activity = get_user_activity($conn, $targetId, 40);

$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Activity — ' . $target['full_name'];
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
                    <p class="text-sm text-slate-500"><?= h($target['username']) ?> &middot; <?= h((string) $target['role_name']) ?></p>
                </div>
                <a href="/School/modules/users/index.php" class="text-blue-700 hover:underline text-sm">Back to Users</a>
            </div>

            <div class="bg-white shadow rounded-xl overflow-hidden">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50">
                        <tr class="text-left text-slate-600">
                            <th class="px-4 py-3">Event</th>
                            <th class="px-4 py-3">Source</th>
                            <th class="px-4 py-3">IP Address</th>
                            <th class="px-4 py-3">When</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (empty($activity)): ?>
                            <tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">No activity recorded yet.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($activity as $entry): ?>
                            <tr>
                                <td class="px-4 py-3 text-slate-800 font-medium"><?= h(strtolower(str_replace('_', ' ', $entry['label']))) ?></td>
                                <td class="px-4 py-3">
                                    <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= $entry['source'] === 'login' ? 'bg-blue-100 text-blue-700' : 'bg-slate-100 text-slate-600' ?>">
                                        <?= h(ucfirst($entry['source'])) ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-slate-500 font-mono text-xs"><?= h((string) ($entry['ip_address'] ?? '—')) ?></td>
                                <td class="px-4 py-3 text-slate-500 text-xs"><?= h($entry['created_at']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
