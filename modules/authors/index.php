<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/author_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'library.view', false);
$canManage = user_has_permission($conn, $userId, 'library.category.manage');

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

        if ($action === 'create') {
            $result = create_author($conn, $userId, $_POST);
        } elseif ($action === 'activate') {
            $result = set_author_status($conn, $userId, (int) ($_POST['author_id'] ?? 0), 'active');
        } elseif ($action === 'deactivate') {
            $result = set_author_status($conn, $userId, (int) ($_POST['author_id'] ?? 0), 'inactive');
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$authors = get_authors($conn);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Authors';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Authors</h1>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <?php if ($canManage): ?>
        <div class="bg-white shadow rounded-xl p-6 mb-6">
            <h2 class="text-sm font-semibold text-slate-700 mb-4">Add Author</h2>
            <form method="post" class="grid grid-cols-1 md:grid-cols-3 gap-4 items-end">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="create">
                <div>
                    <label class="block text-sm font-medium text-slate-700">Author Name</label>
                    <input name="name" required maxlength="190" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Bio</label>
                    <input name="bio" maxlength="500" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div class="md:col-span-3">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-5 py-2.5 font-medium">Add Author</button>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Name</th><th class="px-4 py-3">Bio</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Actions</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($authors)): ?><tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">No authors yet.</td></tr><?php endif; ?>
                    <?php foreach ($authors as $a): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800"><?= h($a['name']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) ($a['bio'] ?? '—')) ?></td>
                            <td class="px-4 py-3"><span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= $a['status'] === 'active' ? 'bg-green-100 text-green-700' : 'bg-slate-100 text-slate-600' ?>"><?= h(ucfirst($a['status'])) ?></span></td>
                            <td class="px-4 py-3">
                                <?php if ($canManage): ?>
                                <form method="post" class="inline">
                                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                    <input type="hidden" name="action" value="<?= $a['status'] === 'active' ? 'deactivate' : 'activate' ?>">
                                    <input type="hidden" name="author_id" value="<?= (int) $a['id'] ?>">
                                    <button class="text-amber-700 hover:underline text-xs"><?= $a['status'] === 'active' ? 'Deactivate' : 'Activate' ?></button>
                                </form>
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
