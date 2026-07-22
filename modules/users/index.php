<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/department_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'users.view', false);
$canManage = user_has_permission($conn, $userId, 'users.manage');
$canCreate = user_has_permission($conn, $userId, 'users.create');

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
        $targetId = (int) ($_POST['user_id'] ?? 0);
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'activate') {
            $result = set_user_active($conn, $userId, $targetId, true);
        } elseif ($action === 'deactivate') {
            $result = set_user_active($conn, $userId, $targetId, false);
        } elseif ($action === 'delete') {
            $result = admin_delete_user($conn, $userId, $targetId);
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
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$filters = [
    'search' => (string) ($_GET['search'] ?? ''),
    'role_id' => (string) ($_GET['role_id'] ?? ''),
    'status' => (string) ($_GET['status'] ?? ''),
    'department_id' => (string) ($_GET['department_id'] ?? ''),
];

if (($_GET['export'] ?? '') === 'csv') {
    $all = get_users($conn, $filters, 1, 100000);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="users.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Full Name', 'Username', 'Email', 'Role', 'Department', 'Employee ID', 'Status', 'Last Login', 'Created']);
    foreach ($all['items'] as $u) {
        fputcsv($out, [
            $u['full_name'], $u['username'], $u['email'], $u['role_name'], $u['department_name'], $u['employee_id'],
            $u['is_active'] ? 'Active' : 'Inactive', $u['last_login_at'], $u['created_at'],
        ]);
    }
    fclose($out);
    exit;
}

$page = max(1, (int) ($_GET['page'] ?? 1));

$result = get_users($conn, $filters, $page, 15);
$users = $result['items'];
$roles = get_active_roles($conn);
$departments = get_departments($conn);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Users';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Users</h1>
            <div class="flex items-center gap-3">
                <a href="?<?= h(http_build_query(array_merge($filters, ['export' => 'csv']))) ?>" class="text-sm text-blue-700 hover:underline">Export CSV</a>
                <?php if ($canCreate): ?>
                    <a href="/School/modules/users/create.php" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">
                        + Add User
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <?php if ($tempPassword !== null): ?>
            <div class="mb-4 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 text-sm">
                Temporary password (shown once — share it securely): <code class="font-mono font-semibold"><?= h($tempPassword) ?></code>
            </div>
        <?php endif; ?>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            <input type="text" name="search" placeholder="Search name, username, email..." value="<?= h($filters['search']) ?>"
                   class="rounded-lg border-slate-300 text-sm lg:col-span-2">
            <select name="role_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All roles</option>
                <?php foreach ($roles as $role): ?>
                    <option value="<?= (int) $role['id'] ?>" <?= $filters['role_id'] === (string) $role['id'] ? 'selected' : '' ?>><?= h($role['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="status" class="rounded-lg border-slate-300 text-sm">
                <option value="">All statuses</option>
                <option value="active" <?= $filters['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                <option value="inactive" <?= $filters['status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option>
            </select>
            <select name="department_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All departments</option>
                <?php foreach ($departments as $dept): ?>
                    <option value="<?= (int) $dept['id'] ?>" <?= $filters['department_id'] === (string) $dept['id'] ? 'selected' : '' ?>><?= h($dept['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="lg:col-span-4 flex justify-end gap-2">
                <a href="/School/modules/users/index.php" class="text-sm text-slate-500 hover:underline self-center">Clear</a>
                <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
            </div>
        </form>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 sticky top-0">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Name</th>
                        <th class="px-4 py-3">Username / Email</th>
                        <th class="px-4 py-3">Role</th>
                        <th class="px-4 py-3">Department</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Last Login</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($users)): ?>
                        <tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">No users found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($users as $u): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800">
                                <div class="flex items-center gap-2">
                                    <?php if (!empty($u['photo_path'])): ?>
                                        <img src="<?= h((string) $u['photo_path']) ?>" alt="" class="h-8 w-8 rounded-full object-cover border border-slate-200">
                                    <?php else: ?>
                                        <span class="h-8 w-8 rounded-full bg-slate-200 flex items-center justify-center text-slate-500 text-xs font-semibold"><?= h(strtoupper(substr($u['full_name'], 0, 1))) ?></span>
                                    <?php endif; ?>
                                    <span>
                                        <?= h($u['full_name']) ?>
                                        <?php if ($u['force_password_change']): ?>
                                            <span class="ml-1 inline-block px-1.5 py-0.5 rounded bg-amber-100 text-amber-700 text-[10px] font-semibold uppercase align-middle">Pwd reset</span>
                                        <?php endif; ?>
                                    </span>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-slate-600">
                                <?= h($u['username']) ?><br>
                                <span class="text-xs text-slate-400"><?= h($u['email']) ?></span>
                            </td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) $u['role_name']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) ($u['department_name'] ?? '—')) ?></td>
                            <td class="px-4 py-3">
                                <?php if ($u['is_active']): ?>
                                    <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">Active</span>
                                <?php else: ?>
                                    <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium bg-slate-200 text-slate-600">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-slate-500 text-xs"><?= h((string) ($u['last_login_at'] ?? 'Never')) ?></td>
                            <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                <a href="/School/modules/users/view.php?id=<?= (int) $u['id'] ?>" class="text-blue-700 hover:underline text-xs">View</a>
                                <a href="/School/modules/users/activity.php?id=<?= (int) $u['id'] ?>" class="text-blue-700 hover:underline text-xs">Activity</a>
                                <?php if ($canManage): ?>
                                    <a href="/School/modules/users/edit.php?id=<?= (int) $u['id'] ?>" class="text-blue-700 hover:underline text-xs">Edit</a>
                                    <a href="/School/modules/permissions/user_overrides.php?id=<?= (int) $u['id'] ?>" class="text-blue-700 hover:underline text-xs">Permissions</a>
                                    <a href="/School/modules/permissions/effective.php?user_id=<?= (int) $u['id'] ?>" class="text-blue-700 hover:underline text-xs">Effective</a>

                                    <form method="post" class="inline">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="<?= $u['is_active'] ? 'deactivate' : 'activate' ?>">
                                        <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                        <button class="text-xs <?= $u['is_active'] ? 'text-amber-600' : 'text-green-700' ?> hover:underline"><?= $u['is_active'] ? 'Deactivate' : 'Activate' ?></button>
                                    </form>

                                    <form method="post" class="inline" onsubmit="return confirm('Reset password for <?= h($u['full_name']) ?>? A temporary password will be generated.');">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="reset_password">
                                        <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                        <button class="text-xs text-slate-500 hover:underline">Reset PW</button>
                                    </form>

                                    <form method="post" class="inline">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="unlock">
                                        <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                        <button class="text-xs text-slate-500 hover:underline">Unlock</button>
                                    </form>

                                    <form method="post" class="inline" onsubmit="return confirm('Delete <?= h($u['full_name']) ?>? This cannot be undone from the UI.');">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                        <button class="text-xs text-red-600 hover:underline">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($result['total_pages'] > 1): ?>
        <div class="flex justify-center gap-2 mt-4 text-sm">
            <?php for ($p = 1; $p <= $result['total_pages']; $p++): ?>
                <a href="?<?= h(http_build_query(array_merge($filters, ['page' => $p]))) ?>"
                   class="px-3 py-1 rounded <?= $p === $result['page'] ? 'bg-blue-800 text-white' : 'bg-white text-slate-600 hover:bg-slate-100' ?>">
                    <?= $p ?>
                </a>
            <?php endfor; ?>
        </div>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
