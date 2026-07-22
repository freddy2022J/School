<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/department_service.php';
require_once __DIR__ . '/../../app/services/user_management_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'departments.view', false);
$canAssignHod = user_has_permission($conn, $userId, 'departments.assign_hod');

$departmentId = (int) ($_GET['id'] ?? ($_POST['department_id'] ?? 0));
$department = get_department($conn, $departmentId);
if ($department === null) {
    http_response_code(404);
    exit('Department not found.');
}

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!$canAssignHod) {
        http_response_code(403);
        exit('Access denied.');
    }
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'assign_hod') {
            $result = assign_department_head(
                $conn, $userId, $departmentId,
                (int) ($_POST['user_id'] ?? 0),
                (string) ($_POST['qualification'] ?? ''),
                (int) ($_POST['experience_years'] ?? 0) ?: null,
                (string) ($_POST['appointment_date'] ?? '')
            );
        } elseif ($action === 'end_hod') {
            $result = end_department_head($conn, $userId, $departmentId);
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
            $department = get_department($conn, $departmentId);
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$hodHistory = get_department_head_history($conn, $departmentId);
$activeUsers = get_active_users_basic($conn);

$subjectsStmt = mysqli_prepare($conn, 'SELECT id, name, code FROM subjects WHERE department_id = ? AND is_deleted = 0 ORDER BY name');
mysqli_stmt_bind_param($subjectsStmt, 'i', $departmentId);
mysqli_stmt_execute($subjectsStmt);
$deptSubjects = mysqli_fetch_all(mysqli_stmt_get_result($subjectsStmt), MYSQLI_ASSOC);
mysqli_stmt_close($subjectsStmt);

$classesStmt = mysqli_prepare($conn, 'SELECT id, name FROM classes WHERE department_id = ? AND is_deleted = 0 ORDER BY display_order');
mysqli_stmt_bind_param($classesStmt, 'i', $departmentId);
mysqli_stmt_execute($classesStmt);
$deptClasses = mysqli_fetch_all(mysqli_stmt_get_result($classesStmt), MYSQLI_ASSOC);
mysqli_stmt_close($classesStmt);

$activityStmt = mysqli_prepare($conn, "SELECT al.action, al.created_at, u.full_name AS actor
    FROM audit_logs al LEFT JOIN users u ON u.id = al.user_id
    WHERE (al.table_affected = 'departments' AND al.record_id = ?)
       OR (al.table_affected = 'department_heads' AND al.record_id IN (SELECT id FROM department_heads WHERE department_id = ?))
    ORDER BY al.created_at DESC LIMIT 20");
mysqli_stmt_bind_param($activityStmt, 'ii', $departmentId, $departmentId);
mysqli_stmt_execute($activityStmt);
$recentActivity = mysqli_fetch_all(mysqli_stmt_get_result($activityStmt), MYSQLI_ASSOC);
mysqli_stmt_close($activityStmt);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Department — ' . $department['name'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <div class="flex items-center gap-3">
                <span class="h-10 w-10 rounded-lg flex items-center justify-center <?= h(color_badge_classes($department['color'])) ?>">
                    <span class="h-3 w-3 rounded-full <?= h(color_dot_class($department['color'])) ?>"></span>
                </span>
                <div>
                    <h1 class="text-2xl font-bold text-slate-800"><?= h($department['name']) ?></h1>
                    <p class="text-sm text-slate-500 font-mono"><?= h($department['code']) ?></p>
                </div>
            </div>
            <a href="/School/modules/departments/index.php" class="text-blue-700 hover:underline text-sm">Back to Departments</a>
        </div>

        <?php if ($error !== ''): ?><div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div><?php endif; ?>
        <?php if ($message !== ''): ?><div class="mb-4 rounded-lg bg-green-50 border border-green-200 text-green-700 px-4 py-3 text-sm"><?= h($message) ?></div><?php endif; ?>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Staff</div><div class="text-xl font-semibold text-slate-800"><?= (int) $department['staff_count'] ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Subjects</div><div class="text-xl font-semibold text-slate-800"><?= (int) $department['subject_count'] ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Classes</div><div class="text-xl font-semibold text-slate-800"><?= count($deptClasses) ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Type</div><div class="text-xl font-semibold text-slate-800"><?= h(ucfirst($department['department_type'])) ?></div></div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white shadow rounded-xl p-6">
                <h2 class="text-sm font-semibold text-slate-700 mb-3">Department Information</h2>
                <dl class="grid grid-cols-2 gap-3 text-sm">
                    <div><dt class="text-slate-400">Description</dt><dd class="text-slate-700"><?= h((string) ($department['description'] ?? '—')) ?></dd></div>
                    <div><dt class="text-slate-400">Created</dt><dd class="text-slate-700"><?= h($department['created_at']) ?></dd></div>
                </dl>
            </div>

            <div class="bg-white shadow rounded-xl p-6">
                <div class="flex items-center justify-between mb-3">
                    <h2 class="text-sm font-semibold text-slate-700">Head of Department</h2>
                </div>
                <?php if ($department['head_user_id']): ?>
                    <div class="flex items-center justify-between mb-3">
                        <div>
                            <div class="text-slate-800 font-medium"><?= h((string) $department['head_name']) ?></div>
                            <div class="text-xs text-slate-400">Current HOD</div>
                        </div>
                        <?php if ($canAssignHod): ?>
                            <form method="post" onsubmit="return confirm('End the current HOD appointment?');">
                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                <input type="hidden" name="action" value="end_hod">
                                <button class="text-xs text-red-600 hover:underline">End appointment</button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <p class="text-sm text-slate-400 mb-3">No head of department assigned.</p>
                <?php endif; ?>

                <?php if ($canAssignHod): ?>
                <form method="post" class="grid grid-cols-2 gap-3 border-t border-slate-100 pt-3">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="action" value="assign_hod">
                    <div class="col-span-2">
                        <label class="block text-xs font-medium text-slate-700">Teacher</label>
                        <select name="user_id" required class="mt-1 w-full text-sm rounded-lg border-slate-300">
                            <option value="">Select</option>
                            <?php foreach ($activeUsers as $u): ?>
                                <option value="<?= (int) $u['id'] ?>"><?= h($u['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Qualification</label>
                        <input name="qualification" maxlength="190" class="mt-1 w-full text-sm rounded-lg border-slate-300">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Experience (years)</label>
                        <input type="number" name="experience_years" min="0" class="mt-1 w-full text-sm rounded-lg border-slate-300">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Appointment Date</label>
                        <input type="date" name="appointment_date" value="<?= h(date('Y-m-d')) ?>" class="mt-1 w-full text-sm rounded-lg border-slate-300">
                    </div>
                    <div class="flex items-end">
                        <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2 text-sm font-medium"><?= $department['head_user_id'] ? 'Replace HOD' : 'Assign HOD' ?></button>
                    </div>
                </form>
                <?php endif; ?>

                <?php if (!empty($hodHistory)): ?>
                    <h3 class="text-xs font-semibold text-slate-500 uppercase mt-4 mb-2">History</h3>
                    <ul class="space-y-1 text-sm">
                        <?php foreach ($hodHistory as $h): ?>
                            <li class="flex items-center justify-between">
                                <span class="text-slate-700"><?= h((string) $h['user_name']) ?></span>
                                <span class="text-xs text-slate-400"><?= h((string) ($h['appointment_date'] ?? '—')) ?> &ndash; <?= h((string) ($h['end_date'] ?? 'present')) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <div class="bg-white shadow rounded-xl p-6">
                <h2 class="text-sm font-semibold text-slate-700 mb-3">Subjects</h2>
                <?php if (empty($deptSubjects)): ?>
                    <p class="text-sm text-slate-400">No subjects assigned to this department.</p>
                <?php else: ?>
                    <ul class="space-y-1 text-sm">
                        <?php foreach ($deptSubjects as $s): ?>
                            <li><a href="/School/modules/subjects/view.php?id=<?= (int) $s['id'] ?>" class="text-blue-700 hover:underline"><?= h($s['name']) ?></a> <span class="text-xs text-slate-400 font-mono"><?= h($s['code']) ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <div class="bg-white shadow rounded-xl p-6">
                <h2 class="text-sm font-semibold text-slate-700 mb-3">Classes</h2>
                <?php if (empty($deptClasses)): ?>
                    <p class="text-sm text-slate-400">No classes assigned to this department.</p>
                <?php else: ?>
                    <div class="flex flex-wrap gap-2">
                        <?php foreach ($deptClasses as $c): ?>
                            <span class="inline-block px-2 py-1 rounded-full text-xs font-medium bg-slate-100 text-slate-700"><?= h($c['name']) ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="bg-white shadow rounded-xl overflow-hidden mt-6">
            <div class="px-4 py-3 border-b border-slate-100"><h2 class="text-sm font-semibold text-slate-700">Recent Activity</h2></div>
            <ul class="divide-y divide-slate-100">
                <?php if (empty($recentActivity)): ?>
                    <li class="px-4 py-6 text-center text-slate-400 text-sm">No activity recorded yet.</li>
                <?php endif; ?>
                <?php foreach ($recentActivity as $entry): ?>
                    <li class="px-4 py-3 flex items-center justify-between text-sm">
                        <span class="text-slate-700"><?= h(ucwords(strtolower(str_replace('_', ' ', $entry['action'])))) ?> <span class="text-xs text-slate-400">by <?= h((string) ($entry['actor'] ?? 'System')) ?></span></span>
                        <span class="text-xs text-slate-400"><?= h($entry['created_at']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
