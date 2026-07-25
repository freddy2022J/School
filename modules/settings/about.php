<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'settings.view', false);

$currentYear = get_current_academic_year($conn);
$currentTerm = get_current_term($conn);

$countRow = fn (string $sql): int => (int) (mysqli_fetch_assoc(mysqli_query($conn, $sql))['cnt'] ?? 0);
$studentCount = $countRow('SELECT COUNT(*) AS cnt FROM students WHERE is_deleted = 0');
$userCount = $countRow('SELECT COUNT(*) AS cnt FROM users WHERE is_deleted = 0');
$teacherCount = $countRow("SELECT COUNT(*) AS cnt FROM users u JOIN roles r ON r.id = u.role_id WHERE r.code = 'teacher' AND u.is_deleted = 0");
$classCount = $countRow('SELECT COUNT(*) AS cnt FROM classes WHERE is_deleted = 0');
$subjectCount = $countRow('SELECT COUNT(*) AS cnt FROM subjects WHERE is_deleted = 0');

$dbSizeRow = mysqli_fetch_assoc(mysqli_query($conn, "SELECT SUM(data_length + index_length) AS size_bytes FROM information_schema.TABLES WHERE table_schema = DATABASE()"));
$dbSizeMb = $dbSizeRow && $dbSizeRow['size_bytes'] !== null ? round(((float) $dbSizeRow['size_bytes']) / 1024 / 1024, 2) : null;

$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'About System';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-3xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">About System</h1>
                <a href="/School/modules/settings/index.php" class="text-blue-700 hover:underline text-sm">Back to Settings</a>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
                <div class="bg-white shadow rounded-xl p-5">
                    <h2 class="text-sm font-semibold text-slate-700 mb-3">System</h2>
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between"><dt class="text-slate-500">Name</dt><dd class="font-medium text-slate-800"><?= h(APP_NAME) ?></dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Version</dt><dd class="font-medium text-slate-800">v<?= h(APP_VERSION) ?></dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Environment</dt><dd class="font-medium text-slate-800"><?= h(ucfirst(APP_ENV)) ?></dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">PHP Version</dt><dd class="font-medium text-slate-800"><?= h(phpversion()) ?></dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">MySQL Version</dt><dd class="font-medium text-slate-800"><?= h(mysqli_get_server_info($conn)) ?></dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Database Size</dt><dd class="font-medium text-slate-800"><?= $dbSizeMb !== null ? h((string) $dbSizeMb) . ' MB' : '—' ?></dd></div>
                    </dl>
                </div>

                <div class="bg-white shadow rounded-xl p-5">
                    <h2 class="text-sm font-semibold text-slate-700 mb-3">Academic Snapshot</h2>
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between"><dt class="text-slate-500">Current Academic Year</dt><dd class="font-medium text-slate-800"><?= h($currentYear['name'] ?? '—') ?></dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Current Term</dt><dd class="font-medium text-slate-800"><?= h($currentTerm['name'] ?? '—') ?></dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Students</dt><dd class="font-medium text-slate-800"><?= number_format($studentCount) ?></dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Teachers</dt><dd class="font-medium text-slate-800"><?= number_format($teacherCount) ?></dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Users</dt><dd class="font-medium text-slate-800"><?= number_format($userCount) ?></dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Classes</dt><dd class="font-medium text-slate-800"><?= number_format($classCount) ?></dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Subjects</dt><dd class="font-medium text-slate-800"><?= number_format($subjectCount) ?></dd></div>
                    </dl>
                </div>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
