<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'announcement.view', false);
$canCreate = user_has_permission($conn, $userId, 'announcement.create');
$canEdit = user_has_permission($conn, $userId, 'announcement.edit');
$canDelete = user_has_permission($conn, $userId, 'announcement.delete');

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $id = (int) ($_POST['announcement_id'] ?? 0);
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'archive' && $canEdit) {
            $result = archive_announcement($conn, $userId, $id);
        } elseif ($action === 'delete' && $canDelete) {
            $result = delete_announcement($conn, $userId, $id);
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
    'category' => (string) ($_GET['category'] ?? ''),
    'status' => (string) ($_GET['status'] ?? ''),
];

$page = max(1, (int) ($_GET['page'] ?? 1));
$result = get_announcements($conn, $filters, $page, 20);
$announcements = $result['items'];

$priorityBadge = ['low' => 'bg-slate-100 text-slate-500', 'normal' => 'bg-blue-100 text-blue-700', 'high' => 'bg-amber-100 text-amber-700', 'urgent' => 'bg-orange-100 text-orange-700', 'emergency' => 'bg-red-100 text-red-700'];
$statusBadge = ['draft' => 'bg-slate-100 text-slate-500', 'published' => 'bg-green-100 text-green-700', 'archived' => 'bg-slate-100 text-slate-400'];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Announcements';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Announcements</h1>
            <div class="flex items-center gap-3">
                <?php if ($canCreate): ?><a href="/School/modules/announcements/create.php" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">+ New Announcement</a><?php endif; ?>
                <button onclick="window.print()" class="text-sm text-blue-700 hover:underline">Print</button>
            </div>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            <input type="text" name="search" placeholder="Search title..." value="<?= h($filters['search']) ?>" class="rounded-lg border-slate-300 text-sm lg:col-span-2">
            <select name="category" class="rounded-lg border-slate-300 text-sm">
                <option value="">All categories</option>
                <?php foreach (ANNOUNCEMENT_CATEGORIES as $c): ?>
                    <option value="<?= h($c) ?>" <?= $filters['category'] === $c ? 'selected' : '' ?>><?= h(ucfirst($c)) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="status" class="rounded-lg border-slate-300 text-sm">
                <option value="">All statuses</option>
                <?php foreach (['draft', 'published', 'archived'] as $s): ?>
                    <option value="<?= h($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= h(ucfirst($s)) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="flex justify-end gap-2 lg:col-span-4">
                <a href="/School/modules/announcements/index.php" class="text-sm text-slate-500 hover:underline self-center">Clear</a>
                <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
            </div>
        </form>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 sticky top-0">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Title</th>
                        <th class="px-4 py-3">Category</th>
                        <th class="px-4 py-3">Priority</th>
                        <th class="px-4 py-3">Publish Date</th>
                        <th class="px-4 py-3">Expiry Date</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Read</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($announcements)): ?>
                        <tr><td colspan="8" class="px-4 py-6 text-center text-slate-400">No announcements found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($announcements as $a): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800">
                                <a href="/School/modules/announcements/view.php?id=<?= (int) $a['id'] ?>" class="text-blue-700 hover:underline"><?= h($a['title']) ?></a>
                                <?php if ($a['is_featured']): ?><span class="ml-1 text-amber-500" title="Featured">★</span><?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-slate-600"><?= h(ucfirst($a['category'])) ?></td>
                            <td class="px-4 py-3"><span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($priorityBadge[$a['priority']] ?? '') ?>"><?= h(ucfirst($a['priority'])) ?></span></td>
                            <td class="px-4 py-3 text-slate-600"><?= h(date('d M Y', strtotime($a['publish_date']))) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h(date('d M Y', strtotime($a['expiry_date']))) ?></td>
                            <td class="px-4 py-3"><span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$a['status']] ?? '') ?>"><?= h(ucfirst($a['status'])) ?></span></td>
                            <td class="px-4 py-3 text-slate-600"><?= (int) $a['read_stats']['read'] ?>/<?= (int) $a['read_stats']['total'] ?></td>
                            <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                <a href="/School/modules/announcements/view.php?id=<?= (int) $a['id'] ?>" class="text-blue-700 hover:underline text-xs">View</a>
                                <?php if ($canEdit && $a['status'] !== 'archived'): ?>
                                    <a href="/School/modules/announcements/edit.php?id=<?= (int) $a['id'] ?>" class="text-slate-600 hover:underline text-xs">Edit</a>
                                    <form method="post" class="inline" onsubmit="return confirm('Archive this announcement?');">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="archive">
                                        <input type="hidden" name="announcement_id" value="<?= (int) $a['id'] ?>">
                                        <button class="text-amber-700 hover:underline text-xs">Archive</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($canDelete): ?>
                                    <form method="post" class="inline" onsubmit="return confirm('Delete this announcement? This can be reversed by a Super Admin only.');">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="announcement_id" value="<?= (int) $a['id'] ?>">
                                        <button class="text-red-700 hover:underline text-xs">Delete</button>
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
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
