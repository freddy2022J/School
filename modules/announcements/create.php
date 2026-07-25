<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/class_service.php';
require_once __DIR__ . '/../../app/services/department_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'announcement.create', false);

$settings = get_communication_settings($conn);
$roles = mysqli_fetch_all(mysqli_query($conn, "SELECT id, name, code FROM roles
    WHERE code IN ('student','parent','teacher','dos','dean_of_discipline','director','secretary','accountant','librarian')
    AND is_deleted = 0 ORDER BY name"), MYSQLI_ASSOC);
$classes = get_classes($conn);
$departments = get_departments($conn);

$error = '';
$errors = [];
$input = ['title' => '', 'category' => 'general', 'description' => '', 'priority' => 'normal', 'publish_date' => date('Y-m-d'), 'expiry_date' => ''];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $input = $_POST;

        $targetType = (string) ($_POST['target_type'] ?? '');
        $targets = [];
        if ($targetType === 'everyone') {
            $targets[] = ['target_type' => 'everyone'];
        } elseif ($targetType === 'role') {
            foreach ((array) ($_POST['role_ids'] ?? []) as $rid) {
                $targets[] = ['target_type' => 'role', 'role_id' => (int) $rid];
            }
        } elseif ($targetType === 'class') {
            foreach ((array) ($_POST['class_ids'] ?? []) as $cid) {
                $targets[] = ['target_type' => 'class', 'class_id' => (int) $cid];
            }
        } elseif ($targetType === 'department') {
            foreach ((array) ($_POST['department_ids'] ?? []) as $did) {
                $targets[] = ['target_type' => 'department', 'department_id' => (int) $did];
            }
        } elseif ($targetType === 'user') {
            foreach ((array) ($_POST['user_ids'] ?? []) as $uid) {
                $targets[] = ['target_type' => 'user', 'target_user_id' => (int) $uid];
            }
        }
        $input['targets'] = $targets;

        $file = ($_FILES['attachment']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE ? $_FILES['attachment'] : null;

        $result = create_announcement($conn, $userId, $input, $file);
        if (!empty($result['success'])) {
            redirect_to('/School/modules/announcements/view.php?id=' . (int) $result['data']['id']);
        }
        $error = (string) ($result['message'] ?? 'Unable to create announcement.');
        $errors = $result['errors'] ?? [];
    }
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'New Announcement';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-3xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">New Announcement</h1>
                <a href="/School/modules/announcements/index.php" class="text-blue-700 hover:underline text-sm">Back to Announcements</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <form method="post" enctype="multipart/form-data" class="bg-white shadow rounded-xl p-6 space-y-4">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Title</label>
                    <input name="title" required maxlength="190" value="<?= h((string) $input['title']) ?>" class="w-full rounded-lg border-slate-300 text-sm">
                    <?php if (!empty($errors['title'])): ?><p class="text-xs text-red-600 mt-1"><?= h($errors['title']) ?></p><?php endif; ?>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Category</label>
                        <select name="category" class="w-full rounded-lg border-slate-300 text-sm">
                            <?php foreach (ANNOUNCEMENT_CATEGORIES as $c): ?>
                                <option value="<?= h($c) ?>" <?= $input['category'] === $c ? 'selected' : '' ?>><?= h(ucfirst($c)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Priority</label>
                        <select name="priority" class="w-full rounded-lg border-slate-300 text-sm">
                            <?php foreach (ANNOUNCEMENT_PRIORITIES as $p): ?>
                                <option value="<?= h($p) ?>" <?= $input['priority'] === $p ? 'selected' : '' ?>><?= h(ucfirst($p)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Description</label>
                    <textarea name="description" required rows="5" class="w-full rounded-lg border-slate-300 text-sm"><?= h((string) $input['description']) ?></textarea>
                    <?php if (!empty($errors['description'])): ?><p class="text-xs text-red-600 mt-1"><?= h($errors['description']) ?></p><?php endif; ?>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Publish Date</label>
                        <input type="date" name="publish_date" required value="<?= h((string) $input['publish_date']) ?>" class="w-full rounded-lg border-slate-300 text-sm">
                        <?php if (!empty($errors['publish_date'])): ?><p class="text-xs text-red-600 mt-1"><?= h($errors['publish_date']) ?></p><?php endif; ?>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Expiry Date</label>
                        <input type="date" name="expiry_date" required value="<?= h((string) $input['expiry_date']) ?>" class="w-full rounded-lg border-slate-300 text-sm">
                        <?php if (!empty($errors['expiry_date'])): ?><p class="text-xs text-red-600 mt-1"><?= h($errors['expiry_date']) ?></p><?php endif; ?>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Attachment (optional)</label>
                    <input type="file" name="attachment" class="w-full text-sm">
                </div>

                <div class="flex flex-wrap gap-6 text-sm">
                    <label class="flex items-center gap-2"><input type="checkbox" name="is_featured" value="1"> Featured announcement</label>
                    <label class="flex items-center gap-2"><input type="checkbox" name="require_read_confirmation" value="1"> Require read confirmation</label>
                    <?php if ($settings['announcement_comments_enabled']): ?>
                        <label class="flex items-center gap-2"><input type="checkbox" name="allow_comments" value="1"> Allow comments</label>
                    <?php endif; ?>
                </div>

                <div class="border-t border-slate-100 pt-4">
                    <label class="block text-sm font-medium text-slate-700 mb-2">Target Audience</label>
                    <?php if (!empty($errors['targets'])): ?><p class="text-xs text-red-600 mb-2"><?= h($errors['targets']) ?></p><?php endif; ?>
                    <div class="flex flex-wrap gap-4 text-sm mb-3">
                        <?php foreach (['everyone' => 'Everyone', 'role' => 'By Role', 'class' => 'Specific Class', 'department' => 'Specific Department', 'user' => 'Specific Users'] as $val => $label): ?>
                            <label class="flex items-center gap-1.5">
                                <input type="radio" name="target_type" value="<?= h($val) ?>" onchange="showTargetPanel('<?= h($val) ?>')" <?= ($input['target_type'] ?? 'everyone') === $val ? 'checked' : '' ?>>
                                <?= h($label) ?>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <div id="panel-role" class="target-panel hidden grid grid-cols-2 sm:grid-cols-3 gap-2 text-sm bg-slate-50 rounded-lg p-3">
                        <?php foreach ($roles as $r): ?>
                            <label class="flex items-center gap-1.5"><input type="checkbox" name="role_ids[]" value="<?= (int) $r['id'] ?>"> <?= h($r['name']) ?></label>
                        <?php endforeach; ?>
                    </div>

                    <div id="panel-class" class="target-panel hidden">
                        <select name="class_ids[]" multiple size="6" class="w-full rounded-lg border-slate-300 text-sm">
                            <?php foreach ($classes as $c): ?>
                                <option value="<?= (int) $c['id'] ?>"><?= h($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div id="panel-department" class="target-panel hidden">
                        <select name="department_ids[]" multiple size="6" class="w-full rounded-lg border-slate-300 text-sm">
                            <?php foreach ($departments as $d): ?>
                                <option value="<?= (int) $d['id'] ?>"><?= h($d['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div id="panel-user" class="target-panel hidden">
                        <select name="user_ids[]" multiple size="8" class="w-full rounded-lg border-slate-300 text-sm">
                            <?php
                            $activeUsers = mysqli_fetch_all(mysqli_query($conn, "SELECT u.id, u.full_name, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.is_active = 1 AND u.is_deleted = 0 ORDER BY u.full_name"), MYSQLI_ASSOC);
                            foreach ($activeUsers as $u): ?>
                                <option value="<?= (int) $u['id'] ?>"><?= h($u['full_name']) ?> (<?= h($u['role_name']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="pt-2">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-5 py-2.5 text-sm font-medium">Publish Announcement</button>
                </div>
            </form>
        </div>
    </main>
</div>
<script>
function showTargetPanel(type) {
    document.querySelectorAll('.target-panel').forEach(function (el) { el.classList.add('hidden'); });
    var panel = document.getElementById('panel-' + type);
    if (panel) { panel.classList.remove('hidden'); }
}
document.addEventListener('DOMContentLoaded', function () {
    var checked = document.querySelector('input[name="target_type"]:checked');
    if (checked) { showTargetPanel(checked.value); }
});
</script>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
