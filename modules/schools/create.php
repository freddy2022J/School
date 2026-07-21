<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/school_form_fields.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'schools.manage', false);

$errors = [];
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = create_school($conn, $userId, $_POST);
        if (!empty($result['success'])) {
            redirect_to('/School/modules/schools/view.php?id=' . (int) $result['data']['id']);
        }
        $error = (string) ($result['message'] ?? 'Unable to create school.');
        $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
    }
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Add School';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-4xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Add School</h1>
                <a href="/School/modules/schools/index.php" class="text-blue-700 hover:underline text-sm">Back to Schools</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <form method="post" class="bg-white shadow rounded-xl p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <?php render_school_form_fields($_POST, $errors); ?>
                <div class="md:col-span-2">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5">Create School</button>
                </div>
            </form>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
