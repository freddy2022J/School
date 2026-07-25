<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/attendance_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'attendance.settings.manage', false);

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'update_settings') {
            $result = update_attendance_settings($conn, $userId, $_POST);
        } elseif ($action === 'create_status') {
            $result = create_attendance_status($conn, $userId, $_POST);
        } elseif ($action === 'update_status') {
            $result = update_attendance_status($conn, $userId, (int) ($_POST['status_id'] ?? 0), $_POST);
        } elseif ($action === 'delete_status') {
            $result = delete_attendance_status($conn, $userId, (int) ($_POST['status_id'] ?? 0));
        } elseif ($action === 'create_holiday') {
            $result = create_attendance_holiday($conn, $userId, $_POST);
        } elseif ($action === 'delete_holiday') {
            $result = delete_attendance_holiday($conn, $userId, (int) ($_POST['holiday_id'] ?? 0));
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$settings = get_attendance_settings($conn);
$statuses = get_attendance_statuses($conn);
$holidays = get_attendance_holidays($conn, (int) date('Y'));

$editStatusId = (int) ($_GET['edit_status'] ?? 0);
$editingStatus = null;
foreach ($statuses as $s) {
    if ($s['id'] === $editStatusId) {
        $editingStatus = $s;
        break;
    }
}

$colorOptions = ['slate', 'blue', 'green', 'red', 'amber', 'teal', 'violet'];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Attendance Settings';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Attendance Settings</h1>
            <a href="/School/modules/attendance/register.php" class="text-blue-700 hover:underline text-sm">Back to Register</a>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-6 mb-6">
            <h2 class="text-sm font-semibold text-slate-700 mb-4">General Rules</h2>
            <form method="post" class="grid grid-cols-1 md:grid-cols-5 gap-4 items-end">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="update_settings">
                <div>
                    <label class="block text-sm font-medium text-slate-700">Late After</label>
                    <input type="time" name="late_after_time" value="<?= h(substr($settings['late_after_time'], 0, 5)) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Min % for Exams</label>
                    <input type="number" step="0.01" min="0" max="100" name="min_attendance_percent_for_exams" value="<?= h((string) $settings['min_attendance_percent_for_exams']) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Warning After (absences)</label>
                    <input type="number" min="1" name="warning_absence_threshold" value="<?= (int) $settings['warning_absence_threshold'] ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Auto-lock After (days)</label>
                    <input type="number" min="1" name="auto_lock_after_days" value="<?= (int) $settings['auto_lock_after_days'] ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Default Session</label>
                    <select name="default_session_type" class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach (ATTENDANCE_SESSION_TYPES as $type): ?>
                            <option value="<?= h($type) ?>" <?= $settings['default_session_type'] === $type ? 'selected' : '' ?>><?= h(ucfirst(str_replace('_', ' ', $type))) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="md:col-span-5">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5 font-medium">Save Settings</button>
                </div>
            </form>
        </div>

        <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-6 mb-6">
            <h2 class="text-sm font-semibold text-slate-700 mb-4"><?= $editingStatus ? 'Edit Status' : 'Add Status' ?></h2>
            <form method="post" class="grid grid-cols-1 md:grid-cols-6 gap-4 items-end">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="<?= $editingStatus ? 'update_status' : 'create_status' ?>">
                <?php if ($editingStatus): ?><input type="hidden" name="status_id" value="<?= (int) $editingStatus['id'] ?>"><?php endif; ?>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Name</label>
                    <input name="name" required maxlength="50" value="<?= h((string) ($editingStatus['name'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Short Code</label>
                    <input name="short_code" required maxlength="10" value="<?= h((string) ($editingStatus['short_code'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Color</label>
                    <select name="color" class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach ($colorOptions as $c): ?>
                            <option value="<?= h($c) ?>" <?= ($editingStatus['color'] ?? 'slate') === $c ? 'selected' : '' ?>><?= h(ucfirst($c)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Counts % (blank = excluded)</label>
                    <input type="number" step="0.01" min="0" max="100" name="counts_towards_percentage" value="<?= h((string) ($editingStatus['counts_towards_percentage'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div class="flex items-center gap-1">
                    <input type="checkbox" name="send_notification" value="1" <?= ($editingStatus['send_notification'] ?? false) ? 'checked' : '' ?> class="rounded border-slate-300">
                    <label class="text-sm text-slate-700">Notify</label>
                </div>
                <div class="flex gap-2">
                    <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2.5 font-medium"><?= $editingStatus ? 'Save' : 'Add' ?></button>
                    <?php if ($editingStatus): ?><a href="/School/modules/attendance/settings.php" class="w-full text-center rounded-lg py-2.5 font-medium border border-slate-300 text-slate-600 hover:bg-slate-50">Cancel</a><?php endif; ?>
                </div>
            </form>
        </div>

        <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl overflow-hidden mb-6">
            <table class="w-full text-sm">
                <thead class="bg-slate-50">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Name</th>
                        <th class="px-4 py-3">Code</th>
                        <th class="px-4 py-3">Counts %</th>
                        <th class="px-4 py-3">Notify</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($statuses as $s): ?>
                        <tr>
                            <td class="px-4 py-3">
                                <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium bg-<?= h($s['color']) ?>-100 text-<?= h($s['color']) ?>-700"><?= h($s['name']) ?></span>
                                <?php if ($s['is_system']): ?><span class="text-xs text-slate-400 ml-1">System</span><?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-slate-600"><?= h($s['short_code']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= $s['counts_towards_percentage'] !== null ? h((string) $s['counts_towards_percentage']) . '%' : '&mdash;' ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= $s['send_notification'] ? 'Yes' : 'No' ?></td>
                            <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                <a href="/School/modules/attendance/settings.php?edit_status=<?= (int) $s['id'] ?>" class="text-xs text-blue-700 hover:underline">Edit</a>
                                <?php if (!$s['is_system']): ?>
                                    <form method="post" class="inline" onsubmit="return confirm('Delete status <?= h($s['name']) ?>?');">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="delete_status">
                                        <input type="hidden" name="status_id" value="<?= (int) $s['id'] ?>">
                                        <button class="text-xs text-red-600 hover:underline">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-6 mb-6">
            <h2 class="text-sm font-semibold text-slate-700 mb-4">Add Holiday</h2>
            <form method="post" class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="create_holiday">
                <div>
                    <label class="block text-sm font-medium text-slate-700">Date</label>
                    <input type="date" name="holiday_date" required class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Name</label>
                    <input name="name" required maxlength="150" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div class="flex items-center gap-1">
                    <input type="checkbox" name="is_recurring" value="1" class="rounded border-slate-300">
                    <label class="text-sm text-slate-700">Repeats yearly</label>
                </div>
                <div>
                    <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2.5 font-medium">Add Holiday</button>
                </div>
            </form>
        </div>

        <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Date</th>
                        <th class="px-4 py-3">Name</th>
                        <th class="px-4 py-3">Repeats</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($holidays as $hday): ?>
                        <tr>
                            <td class="px-4 py-3"><?= h($hday['holiday_date']) ?></td>
                            <td class="px-4 py-3 font-medium text-slate-800"><?= h($hday['name']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= $hday['is_recurring'] ? 'Yearly' : 'Once' ?></td>
                            <td class="px-4 py-3">
                                <form method="post" onsubmit="return confirm('Remove holiday <?= h($hday['name']) ?>?');">
                                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                    <input type="hidden" name="action" value="delete_holiday">
                                    <input type="hidden" name="holiday_id" value="<?= (int) $hday['id'] ?>">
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
