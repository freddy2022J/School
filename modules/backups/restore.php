<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/backup_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'restore.manage', false);

$backups = list_backup_files();
$backupNames = array_column($backups, 'filename');
$selectedFile = (string) ($_GET['filename'] ?? ($_POST['filename'] ?? ''));

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } elseif (!in_array($selectedFile, $backupNames, true)) {
        $error = 'Select a valid backup file.';
    } elseif (trim((string) ($_POST['confirmation'] ?? '')) !== 'RESTORE') {
        $error = 'Type RESTORE (in capital letters) to confirm.';
    } else {
        $result = restore_database_backup($conn, $userId, $selectedFile);
        if (!empty($result['success'])) {
            $message = (string) $result['message'];
            $backups = list_backup_files();
        } else {
            $error = (string) ($result['message'] ?? 'Restore failed.');
        }
    }
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Restore Backup';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Restore Backup</h1>
                <a href="/School/modules/backups/index.php" class="text-blue-700 hover:underline text-sm">Back to Backups</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm">
                <strong>This replaces every table's current contents with the backup's contents.</strong>
                A safety backup of the current database is always taken automatically right before the restore
                runs, so nothing is lost outright -- but the restore itself cannot be rolled back in one step, since
                database structure changes commit immediately. If it fails partway through, the database may be
                left partially restored; use the safety backup to recover manually in that case.
            </div>

            <?php if (empty($backups)): ?>
                <p class="bg-white shadow rounded-xl p-6 text-sm text-slate-400 text-center">No backups available to restore from. Create one first.</p>
            <?php else: ?>
            <form method="post" class="bg-white shadow rounded-xl p-6 space-y-4" id="restoreForm">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <div>
                    <label class="block text-sm font-medium text-slate-700">Backup File</label>
                    <select name="filename" required class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="">Select a backup</option>
                        <?php foreach ($backups as $b): ?>
                            <option value="<?= h($b['filename']) ?>" <?= $selectedFile === $b['filename'] ? 'selected' : '' ?>>
                                <?= h($b['filename']) ?> (<?= h(number_format($b['size'] / 1024 / 1024, 2)) ?> MB, <?= h($b['created_at']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Type <span class="font-mono font-semibold">RESTORE</span> to confirm</label>
                    <input type="text" name="confirmation" required autocomplete="off" class="mt-1 w-full rounded-lg border-slate-300" id="confirmInput">
                </div>
                <button type="submit" id="restoreBtn" class="bg-red-600 hover:bg-red-700 text-white rounded-lg px-6 py-2.5 text-sm font-medium" disabled>Restore Database</button>
            </form>
            <?php endif; ?>
        </div>
    </main>
</div>
<script>
(function () {
    var input = document.getElementById('confirmInput');
    var btn = document.getElementById('restoreBtn');
    if (!input || !btn) { return; }
    input.addEventListener('input', function () {
        btn.disabled = input.value !== 'RESTORE';
    });
})();
</script>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
