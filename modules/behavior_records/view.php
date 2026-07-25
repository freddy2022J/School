<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/behavior_record_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'behavior.view', false);
$canCreate = user_has_permission($conn, $userId, 'behavior.create');

$id = (int) ($_GET['id'] ?? 0);
$record = get_behavior_record($conn, $id);
if ($record === null) {
    redirect_to('/School/modules/behavior_records/index.php');
}

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!$canCreate) {
        http_response_code(403);
        exit('Access denied.');
    }
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = set_behavior_record_status($conn, $userId, $id, 'revoked');
        if (!empty($result['success'])) {
            $message = (string) $result['message'];
            $record = get_behavior_record($conn, $id);
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Behavior Record';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Behavior Record</h1>
                <a href="/School/modules/behavior_records/index.php" class="text-blue-700 hover:underline text-sm">Back to Behavior Records</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <div class="bg-white shadow rounded-xl p-6">
                <div class="flex items-center justify-between mb-4">
                    <div class="text-lg font-bold text-slate-800"><?= h($record['student_full_name']) ?></div>
                    <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= $record['status'] === 'active' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' ?>"><?= h(ucfirst($record['status'])) ?></span>
                </div>

                <dl class="grid grid-cols-2 gap-4 text-sm border-t border-slate-100 pt-4">
                    <div><dt class="text-slate-500">Admission No.</dt><dd class="font-medium text-slate-800"><?= h((string) ($record['admission_number'] ?? '—')) ?></dd></div>
                    <div><dt class="text-slate-500">Class</dt><dd class="font-medium text-slate-800"><?= h((string) ($record['class_name'] ?? '—')) ?></dd></div>
                    <div><dt class="text-slate-500">Behavior Type</dt><dd class="font-medium text-slate-800"><?= h($record['category_name']) ?></dd></div>
                    <div><dt class="text-slate-500">Award</dt><dd class="font-medium text-slate-800"><?= h((string) ($record['reward_name'] ?? '—')) ?></dd></div>
                    <div><dt class="text-slate-500">Recorded By</dt><dd class="font-medium text-slate-800"><?= h((string) ($record['recorded_by_name'] ?? '—')) ?></dd></div>
                    <div><dt class="text-slate-500">Date</dt><dd class="font-medium text-slate-800"><?= h(date('d M Y', strtotime($record['created_at']))) ?></dd></div>
                    <div><dt class="text-slate-500">Shown on Report Card</dt><dd class="font-medium text-slate-800"><?= $record['show_on_report_card'] ? 'Yes' : 'No' ?></dd></div>
                    <div class="col-span-2"><dt class="text-slate-500">Description</dt><dd class="font-medium text-slate-800"><?= h((string) ($record['description'] ?? '—')) ?></dd></div>
                </dl>

                <?php if ($canCreate && $record['status'] === 'active'): ?>
                <form method="post" class="mt-6 pt-4 border-t border-slate-100" onsubmit="return confirm('Revoke this behavior record?');">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <button class="bg-red-600 hover:bg-red-500 text-white rounded-lg px-4 py-2 text-sm font-medium">Revoke Record</button>
                </form>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
