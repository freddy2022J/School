<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/school_form_fields.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'schools.manage', false);

$schoolId = (int) ($_GET['id'] ?? ($_POST['id'] ?? 0));
$school = get_school($conn, $schoolId);
if ($school === null) {
    http_response_code(404);
    exit('School not found.');
}

$errors = [];
$error = '';
$values = $school;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = update_school($conn, $userId, $schoolId, $_POST);
        if (!empty($result['success'])) {
            redirect_to('/School/modules/schools/view.php?id=' . $schoolId);
        }
        $error = (string) ($result['message'] ?? 'Unable to update school.');
        $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
        $values = $_POST;
    }
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Edit School';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-4xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Edit School</h1>
                <a href="/School/modules/schools/view.php?id=<?= $schoolId ?>" class="text-blue-700 hover:underline text-sm">Back to School</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <form method="post" class="bg-white shadow rounded-xl p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="id" value="<?= $schoolId ?>">
                <?php render_school_form_fields($values, $errors); ?>
                <div class="md:col-span-2">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5">Save Changes</button>
                </div>
            </form>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
