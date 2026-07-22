<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/user_management_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'users.view', false);
$canManage = user_has_permission($conn, $userId, 'users.manage');

$targetId = (int) ($_GET['id'] ?? 0);
$target = get_user_full($conn, $targetId);
if ($target === null) {
    http_response_code(404);
    exit('User not found.');
}

$error = '';
$message = '';
$tempPassword = null;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!$canManage) {
        http_response_code(403);
        exit('Access denied.');
    }

    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'activate') {
            $result = set_user_active($conn, $userId, $targetId, true);
        } elseif ($action === 'deactivate') {
            $result = set_user_active($conn, $userId, $targetId, false);
        } elseif ($action === 'reset_password') {
            $result = admin_reset_password($conn, $userId, $targetId);
            if (!empty($result['success'])) {
                $tempPassword = $result['data']['temp_password'] ?? null;
            }
        } elseif ($action === 'unlock') {
            $result = admin_unlock_account($conn, $userId, $targetId);
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
            $target = get_user_full($conn, $targetId);
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$staffProfile = get_staff_profile($conn, $targetId);
$employmentHistory = get_employment_history($conn, $targetId);
$currentEmployment = null;
foreach ($employmentHistory as $record) {
    if ($record['is_current']) {
        $currentEmployment = $record;
        break;
    }
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Profile — ' . $target['full_name'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Staff Profile</h1>
            <a href="/School/modules/users/index.php" class="text-blue-700 hover:underline text-sm">Back to Users</a>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <?php if ($tempPassword !== null): ?>
            <div class="mb-4 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 text-sm">
                Temporary password (shown once — share it securely): <code class="font-mono font-semibold"><?= h($tempPassword) ?></code>
            </div>
        <?php endif; ?>

        <!-- Header card -->
        <div class="bg-white shadow rounded-xl p-6 mb-6 flex flex-col md:flex-row md:items-center gap-6">
            <div class="flex items-center gap-4">
                <?php if (!empty($target['photo_path'])): ?>
                    <img src="<?= h((string) $target['photo_path']) ?>" alt="" class="h-20 w-20 rounded-full object-cover border border-slate-200">
                <?php else: ?>
                    <div class="h-20 w-20 rounded-full bg-slate-200 flex items-center justify-center text-slate-500 text-2xl font-semibold">
                        <?= h(strtoupper(substr($target['full_name'], 0, 1))) ?>
                    </div>
                <?php endif; ?>
                <div>
                    <div class="text-xl font-bold text-slate-800"><?= h($target['full_name']) ?></div>
                    <div class="text-sm text-slate-500"><?= h($target['username']) ?> &middot; <?= h($target['email']) ?></div>
                    <div class="mt-1 flex items-center gap-2">
                        <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-700"><?= h((string) $target['role_name']) ?></span>
                        <?php if ($target['is_active']): ?>
                            <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">Active</span>
                        <?php else: ?>
                            <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium bg-slate-200 text-slate-600">Inactive</span>
                        <?php endif; ?>
                        <?php if ($staffProfile['employee_id'] ?? null): ?>
                            <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium bg-slate-100 text-slate-600 font-mono"><?= h((string) $staffProfile['employee_id']) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <?php if ($canManage): ?>
            <div class="md:ml-auto flex flex-wrap items-center gap-2 text-xs">
                <a href="/School/modules/users/edit.php?id=<?= $targetId ?>" class="px-3 py-1.5 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-50">Edit Account</a>
                <a href="/School/modules/users/staff_profile.php?id=<?= $targetId ?>" class="px-3 py-1.5 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-50">Edit Staff Profile</a>
                <a href="/School/modules/users/photo.php?id=<?= $targetId ?>" class="px-3 py-1.5 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-50">Photo</a>
                <a href="/School/modules/users/employment.php?id=<?= $targetId ?>" class="px-3 py-1.5 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-50">Employment</a>
                <a href="/School/modules/users/activity.php?id=<?= $targetId ?>" class="px-3 py-1.5 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-50">Activity</a>
                <a href="/School/modules/permissions/user_overrides.php?id=<?= $targetId ?>" class="px-3 py-1.5 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-50">Permissions</a>

                <form method="post" class="inline">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="action" value="<?= $target['is_active'] ? 'deactivate' : 'activate' ?>">
                    <button class="px-3 py-1.5 rounded-lg border <?= $target['is_active'] ? 'border-amber-300 text-amber-700 hover:bg-amber-50' : 'border-green-300 text-green-700 hover:bg-green-50' ?>"><?= $target['is_active'] ? 'Deactivate' : 'Activate' ?></button>
                </form>
                <form method="post" class="inline" onsubmit="return confirm('Reset password for <?= h($target['full_name']) ?>?');">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="action" value="reset_password">
                    <button class="px-3 py-1.5 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-50">Reset PW</button>
                </form>
                <form method="post" class="inline">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="action" value="unlock">
                    <button class="px-3 py-1.5 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-50">Unlock</button>
                </form>
            </div>
            <?php endif; ?>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
            <!-- Personal -->
            <div class="bg-white shadow rounded-xl p-6">
                <h2 class="text-sm font-semibold text-slate-700 mb-3">Personal Information</h2>
                <?php if ($staffProfile === null): ?>
                    <p class="text-sm text-slate-400">No staff profile on file yet.</p>
                <?php else: ?>
                    <dl class="grid grid-cols-2 gap-3 text-sm">
                        <div><dt class="text-slate-400">Name</dt><dd class="text-slate-700"><?= h(trim(($staffProfile['first_name'] ?? '') . ' ' . ($staffProfile['middle_name'] ?? '') . ' ' . ($staffProfile['last_name'] ?? '')) ?: '—') ?></dd></div>
                        <div><dt class="text-slate-400">Gender</dt><dd class="text-slate-700"><?= h(ucfirst((string) ($staffProfile['gender'] ?? '')) ?: '—') ?></dd></div>
                        <div><dt class="text-slate-400">Date of Birth</dt><dd class="text-slate-700"><?= h((string) ($staffProfile['date_of_birth'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-400">Nationality</dt><dd class="text-slate-700"><?= h((string) ($staffProfile['nationality'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-400">National ID / Passport</dt><dd class="text-slate-700"><?= h((string) ($staffProfile['national_id_or_passport'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-400">Department</dt><dd class="text-slate-700"><?= h((string) ($staffProfile['department_name'] ?? '—')) ?></dd></div>
                    </dl>
                <?php endif; ?>
            </div>

            <!-- Current employment -->
            <div class="bg-white shadow rounded-xl p-6">
                <h2 class="text-sm font-semibold text-slate-700 mb-3">Current Employment</h2>
                <?php if ($currentEmployment === null): ?>
                    <p class="text-sm text-slate-400">No current employment record.</p>
                <?php else: ?>
                    <dl class="grid grid-cols-2 gap-3 text-sm">
                        <div><dt class="text-slate-400">Position</dt><dd class="text-slate-700"><?= h((string) ($currentEmployment['position'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-400">Type</dt><dd class="text-slate-700"><?= h(ucwords(str_replace('_', ' ', $currentEmployment['employment_type']))) ?></dd></div>
                        <div><dt class="text-slate-400">Department</dt><dd class="text-slate-700"><?= h((string) ($currentEmployment['department_name'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-400">Supervisor</dt><dd class="text-slate-700"><?= h((string) ($currentEmployment['supervisor_name'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-400">Joining Date</dt><dd class="text-slate-700"><?= h((string) ($currentEmployment['joining_date'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-400">Status</dt><dd class="text-slate-700"><?= h(ucfirst(str_replace('_', ' ', $currentEmployment['status']))) ?></dd></div>
                    </dl>
                <?php endif; ?>
            </div>

            <!-- Address -->
            <div class="bg-white shadow rounded-xl p-6">
                <h2 class="text-sm font-semibold text-slate-700 mb-3">Address</h2>
                <?php if ($staffProfile === null): ?>
                    <p class="text-sm text-slate-400">No address on file yet.</p>
                <?php else: ?>
                    <dl class="grid grid-cols-2 gap-3 text-sm">
                        <div><dt class="text-slate-400">Country</dt><dd class="text-slate-700"><?= h((string) ($staffProfile['country'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-400">Province</dt><dd class="text-slate-700"><?= h((string) ($staffProfile['province'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-400">District</dt><dd class="text-slate-700"><?= h((string) ($staffProfile['district'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-400">Sector</dt><dd class="text-slate-700"><?= h((string) ($staffProfile['sector'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-400">Cell</dt><dd class="text-slate-700"><?= h((string) ($staffProfile['cell'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-400">Village</dt><dd class="text-slate-700"><?= h((string) ($staffProfile['village'] ?? '—')) ?></dd></div>
                        <div class="col-span-2"><dt class="text-slate-400">Street</dt><dd class="text-slate-700"><?= h((string) ($staffProfile['street'] ?? '—')) ?></dd></div>
                    </dl>
                <?php endif; ?>
            </div>

            <!-- Emergency contact -->
            <div class="bg-white shadow rounded-xl p-6">
                <h2 class="text-sm font-semibold text-slate-700 mb-3">Emergency Contact</h2>
                <?php if ($staffProfile === null): ?>
                    <p class="text-sm text-slate-400">No emergency contact on file yet.</p>
                <?php else: ?>
                    <dl class="grid grid-cols-2 gap-3 text-sm">
                        <div><dt class="text-slate-400">Name</dt><dd class="text-slate-700"><?= h((string) ($staffProfile['emergency_contact_name'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-400">Relationship</dt><dd class="text-slate-700"><?= h((string) ($staffProfile['emergency_contact_relationship'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-400">Phone</dt><dd class="text-slate-700"><?= h((string) ($staffProfile['emergency_contact_phone'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-400">Email</dt><dd class="text-slate-700"><?= h((string) ($staffProfile['emergency_contact_email'] ?? '—')) ?></dd></div>
                    </dl>
                <?php endif; ?>
            </div>
        </div>

        <!-- Employment history -->
        <div class="bg-white shadow rounded-xl overflow-hidden">
            <div class="flex items-center justify-between px-4 py-3 border-b border-slate-100">
                <h2 class="text-sm font-semibold text-slate-700">Employment History</h2>
                <?php if ($canManage): ?><a href="/School/modules/users/employment.php?id=<?= $targetId ?>" class="text-xs text-blue-700 hover:underline">Manage &rarr;</a><?php endif; ?>
            </div>
            <table class="w-full text-sm">
                <thead class="bg-slate-50">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Position</th>
                        <th class="px-4 py-3">Type</th>
                        <th class="px-4 py-3">Department</th>
                        <th class="px-4 py-3">Joining Date</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Current</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($employmentHistory)): ?>
                        <tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">No employment records yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($employmentHistory as $record): ?>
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
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
