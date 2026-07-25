<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/homework_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'homework.view', false);
$canManage = user_has_permission($conn, $userId, 'homework.resources.manage');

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

        if ($action === 'upload') {
            $file = (!empty($_FILES['file']) && ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) ? $_FILES['file'] : null;
            $result = create_learning_material($conn, $userId, $_POST, $file);
            if (!empty($result['success'])) {
                $message = (string) $result['message'];
            } else {
                $error = (string) ($result['message'] ?? 'Unable to add learning material.');
            }
        } elseif ($action === 'delete') {
            $result = delete_learning_material($conn, $userId, (int) ($_POST['material_id'] ?? 0));
            if (!empty($result['success'])) {
                $message = (string) $result['message'];
            } else {
                $error = (string) ($result['message'] ?? 'Unable to delete learning material.');
            }
        }
    }
}

$filters = [
    'search' => (string) ($_GET['search'] ?? ''),
    'class_subject_id' => (string) ($_GET['class_subject_id'] ?? ''),
    'material_type' => (string) ($_GET['material_type'] ?? ''),
];
$page = max(1, (int) ($_GET['page'] ?? 1));
$result = get_learning_materials($conn, $filters, $page, 20);
$materials = $result['items'];
$classSubjectOptions = get_class_subject_options($conn);

$enumLabel = fn (string $v) => ucwords(str_replace('_', ' ', $v));

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Learning Materials';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <h1 class="text-2xl font-bold text-slate-800 mb-4">Learning Materials</h1>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <?php if ($canManage): ?>
        <div class="bg-white shadow rounded-xl p-6 mb-6">
            <h2 class="text-sm font-semibold text-slate-700 mb-4">Add Learning Material</h2>
            <form method="post" enctype="multipart/form-data" class="grid grid-cols-1 md:grid-cols-3 gap-4" id="materialForm">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="upload">
                <div>
                    <label class="block text-sm font-medium text-slate-700">Title *</label>
                    <input name="title" required maxlength="190" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Type *</label>
                    <select name="material_type" required class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach (LEARNING_MATERIAL_TYPES as $type): ?>
                            <option value="<?= h($type) ?>"><?= h($enumLabel($type)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Class / Subject</label>
                    <select name="class_subject_id" class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="">General (no specific class)</option>
                        <?php foreach ($classSubjectOptions as $cs): ?>
                            <option value="<?= (int) $cs['id'] ?>"><?= h($cs['class_name']) ?> &middot; <?= h($cs['subject_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="md:col-span-3">
                    <label class="block text-sm font-medium text-slate-700">Description</label>
                    <textarea name="description" rows="2" class="mt-1 w-full rounded-lg border-slate-300"></textarea>
                </div>
                <div class="md:col-span-3 flex items-center gap-4">
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="radio" name="source_mode" value="file" checked id="modeFile"> Upload a file
                    </label>
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="radio" name="source_mode" value="url" id="modeUrl"> Link to a URL
                    </label>
                </div>
                <div id="fileField">
                    <label class="block text-sm font-medium text-slate-700">File</label>
                    <input type="file" name="file" accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,image/jpeg,image/png,video/mp4,audio/mpeg" class="mt-1 w-full text-sm">
                </div>
                <div id="urlField" class="hidden md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">URL</label>
                    <input type="url" name="external_url" placeholder="https://..." class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div class="md:col-span-3">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5 text-sm font-medium">Add Material</button>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            <input type="text" name="search" placeholder="Search title..." value="<?= h($filters['search']) ?>" class="rounded-lg border-slate-300 text-sm lg:col-span-2">
            <select name="class_subject_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All classes/subjects</option>
                <?php foreach ($classSubjectOptions as $cs): ?>
                    <option value="<?= (int) $cs['id'] ?>" <?= $filters['class_subject_id'] === (string) $cs['id'] ? 'selected' : '' ?>><?= h($cs['class_name']) ?> &middot; <?= h($cs['subject_name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="material_type" class="rounded-lg border-slate-300 text-sm">
                <option value="">All types</option>
                <?php foreach (LEARNING_MATERIAL_TYPES as $type): ?>
                    <option value="<?= h($type) ?>" <?= $filters['material_type'] === $type ? 'selected' : '' ?>><?= h($enumLabel($type)) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="lg:col-span-4 flex justify-end gap-2">
                <a href="/School/modules/homework/materials.php" class="text-sm text-slate-500 hover:underline self-center">Clear</a>
                <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
            </div>
        </form>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 sticky top-0">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Title</th>
                        <th class="px-4 py-3">Type</th>
                        <th class="px-4 py-3">Class / Subject</th>
                        <th class="px-4 py-3">Uploaded By</th>
                        <th class="px-4 py-3">Date</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($materials)): ?>
                        <tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">No learning materials found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($materials as $m): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800">
                                <?php if ($m['external_url']): ?>
                                    <a href="<?= h($m['external_url']) ?>" target="_blank" rel="noopener" class="hover:underline"><?= h($m['title']) ?> &#8599;</a>
                                <?php else: ?>
                                    <a href="/School/modules/homework/material_download.php?id=<?= (int) $m['id'] ?>" class="hover:underline"><?= h($m['title']) ?></a>
                                <?php endif; ?>
                                <?php if ($m['description']): ?><div class="text-xs text-slate-400"><?= h((string) $m['description']) ?></div><?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-slate-600"><?= h($enumLabel($m['material_type'])) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= $m['class_name'] ? h((string) $m['class_name']) . ' &middot; ' . h((string) $m['subject_name']) : '—' ?></td>
                            <td class="px-4 py-3 text-slate-500"><?= h((string) ($m['uploader_name'] ?? '—')) ?></td>
                            <td class="px-4 py-3 text-slate-500 text-xs"><?= h($m['created_at']) ?></td>
                            <td class="px-4 py-3">
                                <?php if ($canManage): ?>
                                    <form method="post" class="inline" onsubmit="return confirm('Delete this learning material?');">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="material_id" value="<?= (int) $m['id'] ?>">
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
                   class="px-3 py-1 rounded <?= $p === $result['page'] ? 'bg-blue-800 text-white' : 'bg-white text-slate-600 hover:bg-slate-100' ?>"><?= $p ?></a>
            <?php endfor; ?>
        </div>
        <?php endif; ?>
    </main>
</div>
<?php if ($canManage): ?>
<script>
(function () {
    var modeFile = document.getElementById('modeFile');
    var modeUrl = document.getElementById('modeUrl');
    var fileField = document.getElementById('fileField');
    var urlField = document.getElementById('urlField');

    function sync() {
        var isFile = modeFile.checked;
        fileField.classList.toggle('hidden', !isFile);
        urlField.classList.toggle('hidden', isFile);
    }

    modeFile.addEventListener('change', sync);
    modeUrl.addEventListener('change', sync);
    sync();
})();
</script>
<?php endif; ?>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
