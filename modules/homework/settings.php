<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/homework_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'homework.settings.manage', false);

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = update_homework_settings($conn, $userId, $_POST);
        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Unable to update settings.');
        }
    }
}

$settings = get_homework_settings($conn);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Homework Settings';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Homework Settings</h1>
            <a href="/School/modules/homework/index.php" class="text-blue-700 hover:underline text-sm">Back to Homework</a>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <div class="bg-white shadow rounded-xl p-6 max-w-xl">
            <h2 class="text-sm font-semibold text-slate-700 mb-4">Default Scoring</h2>
            <form method="post" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <div>
                    <label class="block text-sm font-medium text-slate-700">Default Max Score</label>
                    <input type="number" step="0.01" name="default_max_score" value="<?= h((string) $settings['default_max_score']) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Default Passing Score</label>
                    <input type="number" step="0.01" name="default_passing_score" value="<?= h((string) $settings['default_passing_score']) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div class="md:col-span-2">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5 text-sm font-medium">Save Settings</button>
                </div>
            </form>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
