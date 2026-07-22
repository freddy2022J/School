<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/user_management_service.php';
require_once __DIR__ . '/../../app/services/department_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'users.manage', false);

$targetId = (int) ($_GET['id'] ?? ($_POST['id'] ?? 0));
$target = get_user_full($conn, $targetId);
if ($target === null) {
    http_response_code(404);
    exit('User not found.');
}

$error = '';
$message = '';
$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'add') {
            $result = add_employment_record($conn, $userId, $targetId, $_POST);
        } elseif ($action === 'set_current') {
            $result = set_current_employment($conn, $userId, $targetId, (int) ($_POST['record_id'] ?? 0));
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
            $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
        }
    }
}

$history = get_employment_history($conn, $targetId);
$departments = get_departments($conn);
$activeUsers = get_active_users_basic($conn);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Employment — ' . $target['full_name'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-5xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Employment History — <?= h($target['full_name']) ?></h1>
                <a href="/School/modules/users/view.php?id=<?= $targetId ?>" class="text-blue-700 hover:underline text-sm">Back to Profile</a>
            </div>

            <?php if ($error !== ''): ?>
                <div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div>
            <?php endif; ?>
            <?php if ($message !== ''): ?>
                <div class="mb-4 rounded-lg bg-green-50 border border-green-200 text-green-700 px-4 py-3 text-sm"><?= h($message) ?></div>
            <?php endif; ?>

            <div class="bg-white shadow rounded-xl p-6 mb-6">
                <h2 class="text-sm font-semibold text-slate-700 mb-4">Add Employment Record</h2>
                <form method="post" class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="id" value="<?= $targetId ?>">
                    <input type="hidden" name="action" value="add">

                    <div>
                        <label class="block text-sm font-medium text-slate-700">Position</label>
                        <input name="position" maxlength="150" class="mt-1 w-full rounded-lg border-slate-300">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Employment Type</label>
                        <select name="employment_type" class="mt-1 w-full rounded-lg border-slate-300">
                            <?php foreach (EMPLOYMENT_TYPES as $type): ?>
                                <option value="<?= h($type) ?>"><?= h(ucwords(str_replace('_', ' ', $type))) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (!empty($errors['employment_type'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['employment_type']) ?></p><?php endif; ?>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Status</label>
                        <select name="status" class="mt-1 w-full rounded-lg border-slate-300">
                            <?php foreach (EMPLOYMENT_STATUSES as $status): ?>
                                <option value="<?= h($status) ?>"><?= h(ucwords(str_replace('_', ' ', $status))) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Department</label>
                        <select name="department_id" class="mt-1 w-full rounded-lg border-slate-300">
                            <option value="">None</option>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?= (int) $dept['id'] ?>"><?= h($dept['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Supervisor</label>
                        <select name="supervisor_user_id" class="mt-1 w-full rounded-lg border-slate-300">
                            <option value="">None</option>
                            <?php foreach ($activeUsers as $u): ?>
                                <?php if ($u['id'] !== $targetId): ?>
                                    <option value="<?= (int) $u['id'] ?>"><?= h($u['full_name']) ?></option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Joining Date</label>
                        <input type="date" name="joining_date" class="mt-1 w-full rounded-lg border-slate-300">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Confirmation Date</label>
                        <input type="date" name="confirmation_date" class="mt-1 w-full rounded-lg border-slate-300">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Contract Start</label>
                        <input type="date" name="contract_start" class="mt-1 w-full rounded-lg border-slate-300">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Contract End</label>
                        <input type="date" name="contract_end" class="mt-1 w-full rounded-lg border-slate-300">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Salary Grade</label>
                        <input name="salary_grade" maxlength="50" class="mt-1 w-full rounded-lg border-slate-300">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Working Hours</label>
                        <input name="working_hours" maxlength="100" class="mt-1 w-full rounded-lg border-slate-300">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Office</label>
                        <input name="office" maxlength="100" class="mt-1 w-full rounded-lg border-slate-300">
                    </div>
                    <div class="md:col-span-3">
                        <label class="block text-sm font-medium text-slate-700">Notes</label>
                        <textarea name="notes" rows="2" class="mt-1 w-full rounded-lg border-slate-300"></textarea>
                    </div>
                    <div class="flex items-center gap-2">
                        <input type="checkbox" name="is_current" value="1" id="is_current" class="rounded border-slate-300">
                        <label for="is_current" class="text-sm text-slate-700">Make this the current record</label>
                    </div>
                    <div class="md:col-span-2 flex justify-end">
                        <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5">Add Record</button>
                    </div>
                </form>
            </div>

            <div class="bg-white shadow rounded-xl overflow-hidden">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50">
                        <tr class="text-left text-slate-600">
                            <th class="px-4 py-3">Position</th>
                            <th class="px-4 py-3">Type</th>
                            <th class="px-4 py-3">Department</th>
                            <th class="px-4 py-3">Joining Date</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Current</th>
                            <th class="px-4 py-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (empty($history)): ?>
                            <tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">No employment records yet.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($history as $record): ?>
                            <tr>
                                <td class="px-4 py-3 text-slate-800 font-medium"><?= h((string) ($record['position'] ?? '—')) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h(ucwords(str_replace('_', ' ', $record['employment_type']))) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h((string) ($record['department_name'] ?? '—')) ?></td>
                                <td class="px-4 py-3 text-slate-500 text-xs"><?= h((string) ($record['joining_date'] ?? '—')) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h(ucfirst(str_replace('_', ' ', $record['status']))) ?></td>
                                <td class="px-4 py-3">
                                    <?php if ($record['is_current']): ?>
                                        <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">Current</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3">
                                    <?php if (!$record['is_current']): ?>
                                        <form method="post" class="inline">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="id" value="<?= $targetId ?>">
                                            <input type="hidden" name="action" value="set_current">
                                            <input type="hidden" name="record_id" value="<?= (int) $record['id'] ?>">
                                            <button class="text-xs text-blue-700 hover:underline">Set as current</button>
                                        </form>
                                    <?php endif; ?>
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
