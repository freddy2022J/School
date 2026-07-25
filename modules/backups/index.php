<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/backup_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'backup.manage', false);
$canRestore = user_has_permission($conn, $userId, 'restore.manage');

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'create') {
            $result = create_database_backup($conn, $userId);
        } elseif ($action === 'delete') {
            $result = delete_backup_file($conn, $userId, (string) ($_POST['filename'] ?? ''));
        } else {
            $result = ['success' => false, 'message' => 'Unknown action.'];
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$backups = list_backup_files();

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Backup & Restore';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-4xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Backup &amp; Restore</h1>
                <a href="/School/modules/settings/index.php" class="text-blue-700 hover:underline text-sm">Back to Settings</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <div class="bg-white shadow rounded-xl p-6 mb-6 flex items-center justify-between flex-wrap gap-3">
                <div>
                    <h2 class="text-sm font-semibold text-slate-700">Create a Backup</h2>
                    <p class="text-xs text-slate-500 mt-1">Generates a full database snapshot as a downloadable .sql file. No external tools required.</p>
                </div>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="action" value="create">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5 text-sm font-medium">Create Backup</button>
                </form>
            </div>

            <?php if ($canRestore): ?>
            <div class="mb-6 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 text-sm">
                Restoring replaces the current database with a backup's contents. A safety backup is always taken
                automatically right before a restore, but the restore itself cannot be undone in one step (database
                structure changes commit immediately and can't be rolled back). <a href="/School/modules/backups/restore.php" class="underline font-medium">Go to Restore &rarr;</a>
            </div>
            <?php endif; ?>

            <div class="bg-white shadow rounded-xl overflow-hidden">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50">
                        <tr class="text-left text-slate-600">
                            <th class="px-4 py-3">File</th>
                            <th class="px-4 py-3">Size</th>
                            <th class="px-4 py-3">Created</th>
                            <th class="px-4 py-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (empty($backups)): ?>
                            <tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">No backups yet.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($backups as $b): ?>
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs text-slate-700"><?= h($b['filename']) ?></td>
                                <td class="px-4 py-3 text-slate-500"><?= h(number_format($b['size'] / 1024 / 1024, 2)) ?> MB</td>
                                <td class="px-4 py-3 text-slate-500"><?= h($b['created_at']) ?></td>
                                <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                    <a href="/School/modules/backups/download.php?filename=<?= urlencode($b['filename']) ?>" class="text-blue-700 hover:underline text-xs">Download</a>
                                    <?php if ($canRestore): ?>
                                        <a href="/School/modules/backups/restore.php?filename=<?= urlencode($b['filename']) ?>" class="text-amber-700 hover:underline text-xs">Restore</a>
                                    <?php endif; ?>
                                    <form method="post" class="inline" onsubmit="return confirm('Delete this backup file? This cannot be undone.');">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="filename" value="<?= h($b['filename']) ?>">
                                        <button class="text-red-600 hover:underline text-xs">Delete</button>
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
