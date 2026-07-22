<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/parent_service.php';
require_once __DIR__ . '/../../app/services/student_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'students.parent.manage', false);

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'create') {
            $result = create_parent($conn, $userId, $_POST);
        } elseif ($action === 'update') {
            $result = update_parent($conn, $userId, (int) ($_POST['parent_id'] ?? 0), $_POST);
        } elseif ($action === 'delete') {
            $result = delete_parent($conn, $userId, (int) ($_POST['parent_id'] ?? 0));
        } elseif ($action === 'link') {
            $result = link_parent_to_student(
                $conn, $userId,
                (int) ($_POST['student_id'] ?? 0),
                (int) ($_POST['parent_id'] ?? 0),
                (string) ($_POST['relationship_type'] ?? ''),
                !empty($_POST['is_primary_contact']),
                !empty($_POST['is_emergency_contact']),
                !empty($_POST['receive_notifications'])
            );
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$filters = ['search' => (string) ($_GET['search'] ?? '')];
$page = max(1, (int) ($_GET['page'] ?? 1));
$result = get_parents($conn, $filters, $page, 20);
$parents = $result['items'];

$editId = (int) ($_GET['edit'] ?? 0);
$editing = null;
if ($editId > 0) {
    $editing = get_parent($conn, $editId);
}

$linkStudentId = (int) ($_GET['link_student_id'] ?? 0);
$linkStudent = $linkStudentId > 0 ? get_student($conn, $linkStudentId) : null;

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Parents';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Parents / Guardians</h1>
        </div>

        <?php if ($error !== ''): ?><div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div><?php endif; ?>
        <?php if ($message !== ''): ?><div class="mb-4 rounded-lg bg-green-50 border border-green-200 text-green-700 px-4 py-3 text-sm"><?= h($message) ?></div><?php endif; ?>

        <?php if ($linkStudent !== null): ?>
        <div class="bg-white shadow rounded-xl p-6 mb-6 border-2 border-blue-200">
            <h2 class="text-sm font-semibold text-slate-700 mb-4">Link a Parent to <?= h($linkStudent['full_name']) ?></h2>
            <form method="post" class="grid grid-cols-1 md:grid-cols-5 gap-4 items-end">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="link">
                <input type="hidden" name="student_id" value="<?= $linkStudentId ?>">
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Parent</label>
                    <select name="parent_id" required class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="">Select an existing parent</option>
                        <?php foreach ($parents as $p): ?>
                            <option value="<?= (int) $p['id'] ?>"><?= h($p['full_name']) ?><?= $p['phone'] ? ' — ' . h($p['phone']) : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="text-xs text-slate-400 mt-1">Not listed? Create the parent below first, then come back and select them here.</p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Relationship</label>
                    <select name="relationship_type" required class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach (RELATIONSHIP_TYPES as $rel): ?>
                            <option value="<?= h($rel) ?>"><?= h(ucfirst($rel)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="flex items-center gap-3 text-sm text-slate-600">
                    <label class="flex items-center gap-1"><input type="checkbox" name="is_primary_contact" value="1" class="rounded border-slate-300"> Primary</label>
                    <label class="flex items-center gap-1"><input type="checkbox" name="is_emergency_contact" value="1" class="rounded border-slate-300"> Emergency</label>
                </div>
                <div>
                    <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2.5 font-medium">Link</button>
                </div>
                <input type="hidden" name="receive_notifications" value="1">
            </form>
        </div>
        <?php endif; ?>

        <div class="bg-white shadow rounded-xl p-6 mb-6">
            <h2 class="text-sm font-semibold text-slate-700 mb-4"><?= $editing ? 'Edit Parent' : 'Create Parent' ?></h2>
            <form method="post" class="grid grid-cols-1 md:grid-cols-3 gap-4 items-end">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="<?= $editing ? 'update' : 'create' ?>">
                <?php if ($editing): ?><input type="hidden" name="parent_id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Full Name *</label>
                    <input name="full_name" required maxlength="190" value="<?= h((string) ($editing['full_name'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Phone</label>
                    <input name="phone" maxlength="20" value="<?= h((string) ($editing['phone'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Email</label>
                    <input type="email" name="email" maxlength="190" value="<?= h((string) ($editing['email'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">National ID</label>
                    <input name="national_id" maxlength="50" value="<?= h((string) ($editing['national_id'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Occupation</label>
                    <input name="occupation" maxlength="100" value="<?= h((string) ($editing['occupation'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Address</label>
                    <input name="address" maxlength="255" value="<?= h((string) ($editing['address'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div class="flex gap-2">
                    <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2.5 font-medium"><?= $editing ? 'Save' : 'Create' ?></button>
                    <?php if ($editing): ?><a href="/School/modules/parents/index.php" class="w-full text-center rounded-lg py-2.5 font-medium border border-slate-300 text-slate-600 hover:bg-slate-50">Cancel</a><?php endif; ?>
                </div>
            </form>
        </div>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 flex gap-3">
            <input type="text" name="search" placeholder="Search name, phone, email..." value="<?= h($filters['search']) ?>" class="rounded-lg border-slate-300 text-sm flex-1">
            <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Search</button>
        </form>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Name</th>
                        <th class="px-4 py-3">Phone</th>
                        <th class="px-4 py-3">Email</th>
                        <th class="px-4 py-3">Children</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($parents)): ?>
                        <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">No parents found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($parents as $p): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800"><?= h($p['full_name']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) ($p['phone'] ?? '—')) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) ($p['email'] ?? '—')) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= (int) $p['student_count'] ?></td>
                            <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                <a href="/School/modules/parents/view.php?id=<?= (int) $p['id'] ?>" class="text-blue-700 hover:underline text-xs">View</a>
                                <a href="/School/modules/parents/index.php?edit=<?= (int) $p['id'] ?>" class="text-blue-700 hover:underline text-xs">Edit</a>
                                <?php if ((int) $p['student_count'] === 0): ?>
                                    <form method="post" class="inline" onsubmit="return confirm('Delete <?= h($p['full_name']) ?>?');">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="parent_id" value="<?= (int) $p['id'] ?>">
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
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
