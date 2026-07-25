<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/exam_timetable_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'exam_settings.manage', false);

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'update_settings') {
            $result = update_exam_settings($conn, $userId, $_POST);
        } elseif ($action === 'create_period') {
            $result = create_exam_period($conn, $userId, $_POST);
        } elseif ($action === 'update_period') {
            $result = update_exam_period($conn, $userId, (int) ($_POST['period_id'] ?? 0), $_POST);
        } elseif ($action === 'delete_period') {
            $result = delete_exam_period($conn, $userId, (int) ($_POST['period_id'] ?? 0));
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
            $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
        }
    }
}

$errors = $errors ?? [];
$settings = get_exam_settings($conn);
$periods = get_exam_periods($conn);
$editId = (int) ($_GET['edit'] ?? 0);
$editing = null;
foreach ($periods as $p) {
    if ($p['id'] === $editId) {
        $editing = $p;
        break;
    }
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Exam Settings';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Exam Settings</h1>
            <a href="/School/modules/exams/index.php" class="text-blue-700 hover:underline text-sm">Back to Exams</a>
        </div>

        <?php if ($error !== ''): ?><div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div><?php endif; ?>
        <?php if ($message !== ''): ?><div class="mb-4 rounded-lg bg-green-50 border border-green-200 text-green-700 px-4 py-3 text-sm"><?= h($message) ?></div><?php endif; ?>

        <div class="bg-white shadow rounded-xl p-6 mb-6">
            <h2 class="text-sm font-semibold text-slate-700 mb-4">Generator &amp; Notification Rules</h2>
            <form method="post" class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="update_settings">
                <div>
                    <label class="block text-sm font-medium text-slate-700">Max Exams/Day/Class</label>
                    <input type="number" name="max_exams_per_day_per_class" min="1" max="10" value="<?= (int) $settings['max_exams_per_day_per_class'] ?>" class="mt-1 w-full rounded-lg border-slate-300">
                    <?php if (!empty($errors['max_exams_per_day_per_class'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['max_exams_per_day_per_class']) ?></p><?php endif; ?>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Default Duration (min)</label>
                    <input type="number" name="default_duration_minutes" min="15" max="300" value="<?= (int) $settings['default_duration_minutes'] ?>" class="mt-1 w-full rounded-lg border-slate-300">
                    <?php if (!empty($errors['default_duration_minutes'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['default_duration_minutes']) ?></p><?php endif; ?>
                </div>
                <div class="flex items-end pb-2">
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="checkbox" name="include_saturdays_default" value="1" <?= $settings['include_saturdays_default'] ? 'checked' : '' ?>>
                        Include Saturdays by default
                    </label>
                </div>
                <div class="flex items-end pb-2">
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="checkbox" name="notifications_enabled" value="1" <?= $settings['notifications_enabled'] ? 'checked' : '' ?>>
                        In-app notifications enabled
                    </label>
                </div>
                <div class="md:col-span-4">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5 font-medium">Save Settings</button>
                </div>
            </form>
        </div>

        <div class="bg-white shadow rounded-xl p-6 mb-6">
            <h2 class="text-sm font-semibold text-slate-700 mb-4"><?= $editing ? 'Edit Period' : 'Add Period' ?></h2>
            <form method="post" class="grid grid-cols-1 md:grid-cols-5 gap-4 items-end">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="<?= $editing ? 'update_period' : 'create_period' ?>">
                <?php if ($editing): ?><input type="hidden" name="period_id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Name</label>
                    <input name="name" required maxlength="50" value="<?= h((string) ($editing['name'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Start</label>
                    <input type="time" name="start_time" required value="<?= h(substr((string) ($editing['start_time'] ?? ''), 0, 5)) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">End</label>
                    <input type="time" name="end_time" required value="<?= h(substr((string) ($editing['end_time'] ?? ''), 0, 5)) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Order</label>
                    <input type="number" name="period_order" required min="1" value="<?= h((string) ($editing['period_order'] ?? (count($periods) + 1))) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div class="flex gap-2">
                    <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2.5 font-medium"><?= $editing ? 'Save' : 'Add' ?></button>
                    <?php if ($editing): ?><a href="/School/modules/exam_timetable/settings.php" class="w-full text-center rounded-lg py-2.5 font-medium border border-slate-300 text-slate-600 hover:bg-slate-50">Cancel</a><?php endif; ?>
                </div>
            </form>
        </div>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">#</th>
                        <th class="px-4 py-3">Name</th>
                        <th class="px-4 py-3">Time</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($periods)): ?>
                        <tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">No periods configured yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($periods as $p): ?>
                        <tr>
                            <td class="px-4 py-3 text-slate-500"><?= (int) $p['period_order'] ?></td>
                            <td class="px-4 py-3 font-medium text-slate-800"><?= h($p['name']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h(substr($p['start_time'], 0, 5)) ?> &ndash; <?= h(substr($p['end_time'], 0, 5)) ?></td>
                            <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                <a href="/School/modules/exam_timetable/settings.php?edit=<?= (int) $p['id'] ?>" class="text-xs text-blue-700 hover:underline">Edit</a>
                                <form method="post" class="inline" onsubmit="return confirm('Delete period <?= h($p['name']) ?>?');">
                                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                    <input type="hidden" name="action" value="delete_period">
                                    <input type="hidden" name="period_id" value="<?= (int) $p['id'] ?>">
                                    <button class="text-xs text-red-600 hover:underline">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
