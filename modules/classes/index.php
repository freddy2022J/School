<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/class_service.php';
require_once __DIR__ . '/../../app/services/department_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'classes.view', false);
$canManage = user_has_permission($conn, $userId, 'classes.manage');

$error = '';
$message = '';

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

        if ($action === 'create_class') {
            $result = create_class($conn, $userId, $_POST);
        } elseif ($action === 'update_class') {
            $result = update_class($conn, $userId, (int) ($_POST['class_id'] ?? 0), $_POST);
        } elseif ($action === 'delete_class') {
            $result = delete_class($conn, $userId, (int) ($_POST['class_id'] ?? 0));
        } elseif ($action === 'create_stream') {
            $result = create_stream($conn, $userId, (int) ($_POST['class_id'] ?? 0), (string) ($_POST['name'] ?? ''), (int) ($_POST['capacity'] ?? 0) ?: null);
        } elseif ($action === 'delete_stream') {
            $result = delete_stream($conn, $userId, (int) ($_POST['stream_id'] ?? 0));
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$classes = get_classes($conn);
foreach ($classes as &$class) {
    $class['streams'] = get_streams_for_class($conn, $class['id']);
}
unset($class);

$departments = get_departments($conn);

$editId = (int) ($_GET['edit'] ?? 0);
$editing = null;
foreach ($classes as $class) {
    if ($class['id'] === $editId) {
        $editing = $class;
        break;
    }
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Classes';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Classes &amp; Streams</h1>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <?php if ($canManage): ?>
        <div class="bg-white shadow rounded-xl p-6 mb-6">
            <h2 class="text-sm font-semibold text-slate-700 mb-4"><?= $editing ? 'Edit Class' : 'Create Class' ?></h2>
            <form method="post" class="grid grid-cols-1 md:grid-cols-6 gap-4 items-end">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="<?= $editing ? 'update_class' : 'create_class' ?>">
                <?php if ($editing): ?><input type="hidden" name="class_id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Name</label>
                    <input name="name" required maxlength="50" placeholder="e.g. P1, S3" value="<?= h((string) ($editing['name'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Education Level</label>
                    <select name="education_level" class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach (EDUCATION_LEVELS as $level): ?>
                            <option value="<?= h($level) ?>" <?= ($editing['education_level'] ?? 'primary') === $level ? 'selected' : '' ?>><?= h(ucwords(str_replace('_', ' ', $level))) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Department</label>
                    <select name="department_id" class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="">None</option>
                        <?php foreach ($departments as $dept): ?>
                            <option value="<?= (int) $dept['id'] ?>" <?= (int) ($editing['department_id'] ?? 0) === $dept['id'] ? 'selected' : '' ?>><?= h($dept['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Capacity</label>
                    <input type="number" name="capacity" min="1" value="<?= h((string) ($editing['capacity'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Default Classroom</label>
                    <input name="default_classroom" maxlength="100" value="<?= h((string) ($editing['default_classroom'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Display Order</label>
                    <input type="number" name="display_order" value="<?= h((string) ($editing['display_order'] ?? 0)) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div class="flex gap-2 md:col-span-2">
                    <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2.5 font-medium"><?= $editing ? 'Save' : 'Create' ?></button>
                    <?php if ($editing): ?><a href="/School/modules/classes/index.php" class="w-full text-center rounded-lg py-2.5 font-medium border border-slate-300 text-slate-600 hover:bg-slate-50">Cancel</a><?php endif; ?>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <?php foreach ($classes as $class): ?>
                <div class="bg-white shadow rounded-xl p-5">
                    <div class="flex items-center justify-between mb-3">
                        <div>
                            <div class="text-lg font-bold text-slate-800"><?= h($class['name']) ?> <span class="text-xs font-normal text-slate-400 font-mono"><?= h((string) ($class['class_code'] ?? '')) ?></span></div>
                            <div class="text-xs text-slate-500">
                                <?= h(ucwords(str_replace('_', ' ', $class['education_level']))) ?>
                                <?= $class['department_name'] ? ' &middot; ' . h($class['department_name']) : '' ?>
                                &middot; <?= (int) $class['student_count'] ?> student(s)<?= $class['capacity'] ? ' / capacity ' . (int) $class['capacity'] : '' ?>
                            </div>
                            <div class="text-xs text-slate-400 mt-0.5">Class Teacher: <?= h((string) ($class['class_teacher_name'] ?? 'Unassigned')) ?> &middot; <?= (int) $class['subject_count'] ?> subject(s)</div>
                        </div>
                        <div class="flex items-center gap-2 text-xs">
                            <a href="/School/modules/classes/view.php?id=<?= (int) $class['id'] ?>" class="text-blue-700 hover:underline">View</a>
                            <?php if ($canManage): ?>
                                <a href="/School/modules/classes/index.php?edit=<?= (int) $class['id'] ?>" class="text-blue-700 hover:underline">Edit</a>
                                <?php if ((int) $class['student_count'] === 0): ?>
                                    <form method="post" onsubmit="return confirm('Delete class <?= h($class['name']) ?>?');">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="delete_class">
                                        <input type="hidden" name="class_id" value="<?= (int) $class['id'] ?>">
                                        <button class="text-red-600 hover:underline">Delete</button>
                                    </form>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-2 mb-3">
                        <?php if (empty($class['streams'])): ?>
                            <span class="text-xs text-slate-400">No streams yet.</span>
                        <?php endif; ?>
                        <?php foreach ($class['streams'] as $stream): ?>
                            <span class="inline-flex items-center gap-1 px-2 py-1 rounded-full text-xs font-medium bg-slate-100 text-slate-700">
                                <?= h($stream['name']) ?> (<?= (int) $stream['student_count'] ?>)
                                <?php if ($canManage && (int) $stream['student_count'] === 0): ?>
                                    <form method="post" class="inline" onsubmit="return confirm('Delete stream <?= h($stream['name']) ?>?');">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="delete_stream">
                                        <input type="hidden" name="stream_id" value="<?= (int) $stream['id'] ?>">
                                        <button class="text-slate-400 hover:text-red-600" title="Delete stream">&times;</button>
                                    </form>
                                <?php endif; ?>
                            </span>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($canManage): ?>
                    <form method="post" class="flex items-end gap-2">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="action" value="create_stream">
                        <input type="hidden" name="class_id" value="<?= (int) $class['id'] ?>">
                        <div class="flex-1">
                            <input name="name" required maxlength="50" placeholder="New stream name" class="w-full text-sm rounded-lg border-slate-300 py-1.5">
                        </div>
                        <div class="w-24">
                            <input type="number" name="capacity" min="0" placeholder="Cap." class="w-full text-sm rounded-lg border-slate-300 py-1.5">
                        </div>
                        <button class="text-xs bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-3 py-1.5">+ Stream</button>
                    </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if (empty($classes)): ?>
            <div class="bg-white shadow rounded-xl p-6 text-center text-slate-400">No classes yet.</div>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
