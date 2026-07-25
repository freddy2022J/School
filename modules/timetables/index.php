<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/timetable_service.php';
require_once __DIR__ . '/../../app/services/class_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'timetable.view', false);
$canCreate = user_has_permission($conn, $userId, 'timetable.create');
$canPublish = user_has_permission($conn, $userId, 'timetable.publish');
$canDelete = user_has_permission($conn, $userId, 'timetable.delete');
$canManageSettings = user_has_permission($conn, $userId, 'timetable.settings.manage');

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $timetableId = (int) ($_POST['timetable_id'] ?? 0);
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'create' && $canCreate) {
            $result = create_timetable($conn, $userId, $_POST);
        } elseif ($action === 'duplicate' && $canCreate) {
            $result = duplicate_timetable($conn, $userId, $timetableId);
        } elseif ($action === 'publish' && $canPublish) {
            $result = set_timetable_status($conn, $userId, $timetableId, 'published');
        } elseif ($action === 'archive' && $canDelete) {
            $result = set_timetable_status($conn, $userId, $timetableId, 'archived');
        } elseif ($action === 'restore' && $canDelete) {
            $result = set_timetable_status($conn, $userId, $timetableId, 'draft');
        } elseif ($action === 'delete' && $canDelete) {
            $result = delete_timetable($conn, $userId, $timetableId);
        } else {
            http_response_code(403);
            exit('Access denied.');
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
    'academic_year_id' => (string) ($_GET['academic_year_id'] ?? ''),
    'term_id' => (string) ($_GET['term_id'] ?? ''),
    'class_id' => (string) ($_GET['class_id'] ?? ''),
    'status' => (string) ($_GET['status'] ?? ''),
];
$page = max(1, (int) ($_GET['page'] ?? 1));
$result = get_timetables($conn, $filters, $page, 20);
$timetables = $result['items'];

$years = get_academic_years($conn);
$classes = get_classes($conn);
$allTerms = [];
foreach ($years as $y) {
    $allTerms = array_merge($allTerms, get_terms_for_year($conn, $y['id']));
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Timetables';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';

$statusColors = ['draft' => 'bg-amber-100 text-amber-700', 'published' => 'bg-green-100 text-green-700', 'archived' => 'bg-slate-200 text-slate-600'];
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Timetables</h1>
            <div class="flex items-center gap-3">
                <a href="/School/modules/timetables/dashboard.php" class="text-sm text-blue-700 hover:underline">Dashboard</a>
                <a href="/School/modules/timetables/daily.php" class="text-sm text-blue-700 hover:underline">Daily</a>
                <a href="/School/modules/timetables/conflicts.php" class="text-sm text-blue-700 hover:underline">Conflicts</a>
                <?php if ($canManageSettings): ?><a href="/School/modules/timetables/settings.php" class="text-sm text-blue-700 hover:underline">Settings</a><?php endif; ?>
                <?php if (user_has_permission($conn, $userId, 'timetable.generate')): ?>
                    <a href="/School/modules/timetables/generate.php" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Generate</a>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($error !== ''): ?><div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div><?php endif; ?>
        <?php if ($message !== ''): ?><div class="mb-4 rounded-lg bg-green-50 border border-green-200 text-green-700 px-4 py-3 text-sm"><?= h($message) ?></div><?php endif; ?>

        <?php if ($canCreate): ?>
        <div class="bg-white shadow rounded-xl p-6 mb-6">
            <h2 class="text-sm font-semibold text-slate-700 mb-4">Create Timetable</h2>
            <form method="post" class="grid grid-cols-1 md:grid-cols-5 gap-4 items-end">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="create">
                <div>
                    <label class="block text-sm font-medium text-slate-700">Name</label>
                    <input name="name" maxlength="150" placeholder="e.g. P1 Term 1" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Academic Year</label>
                    <select name="academic_year_id" required class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach ($years as $year): ?>
                            <option value="<?= (int) $year['id'] ?>" <?= $year['is_current'] ? 'selected' : '' ?>><?= h($year['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Term</label>
                    <select name="term_id" required class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach ($allTerms as $term): ?>
                            <option value="<?= (int) $term['id'] ?>" <?= $term['is_current'] ? 'selected' : '' ?>><?= h($term['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Class</label>
                    <select name="class_id" required class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="">Select</option>
                        <?php foreach ($classes as $cls): ?>
                            <option value="<?= (int) $cls['id'] ?>"><?= h($cls['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2.5 font-medium">Create</button>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            <input type="text" name="search" placeholder="Search name..." value="<?= h($filters['search']) ?>" class="rounded-lg border-slate-300 text-sm lg:col-span-2">
            <select name="term_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All terms</option>
                <?php foreach ($allTerms as $term): ?>
                    <option value="<?= (int) $term['id'] ?>" <?= $filters['term_id'] === (string) $term['id'] ? 'selected' : '' ?>><?= h($term['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="class_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All classes</option>
                <?php foreach ($classes as $cls): ?>
                    <option value="<?= (int) $cls['id'] ?>" <?= $filters['class_id'] === (string) $cls['id'] ? 'selected' : '' ?>><?= h($cls['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="status" class="rounded-lg border-slate-300 text-sm">
                <option value="">All statuses</option>
                <?php foreach (TIMETABLE_STATUSES as $status): ?>
                    <option value="<?= h($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= h(ucfirst($status)) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="lg:col-span-5 flex justify-end gap-2">
                <a href="/School/modules/timetables/index.php" class="text-sm text-slate-500 hover:underline self-center">Clear</a>
                <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
            </div>
        </form>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 sticky top-0">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Name</th>
                        <th class="px-4 py-3">Class</th>
                        <th class="px-4 py-3">Term</th>
                        <th class="px-4 py-3">Version</th>
                        <th class="px-4 py-3">Lessons</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Created By</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($timetables)): ?>
                        <tr><td colspan="8" class="px-4 py-6 text-center text-slate-400">No timetables found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($timetables as $t): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800"><?= h($t['name']) ?><?= $t['stream_name'] ? ' — ' . h($t['stream_name']) : '' ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) $t['class_name']) ?></td>
                            <td class="px-4 py-3 text-slate-500 text-xs"><?= h((string) $t['term_name']) ?> (<?= h((string) $t['academic_year_name']) ?>)</td>
                            <td class="px-4 py-3 text-slate-600">v<?= (int) $t['version'] ?><?= $t['is_current'] ? ' (current)' : '' ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= (int) $t['entry_count'] ?></td>
                            <td class="px-4 py-3"><span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusColors[$t['status']] ?? 'bg-slate-100 text-slate-600') ?>"><?= h(ucfirst($t['status'])) ?></span></td>
                            <td class="px-4 py-3 text-slate-500 text-xs"><?= h((string) ($t['created_by_name'] ?? '—')) ?></td>
                            <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                <a href="/School/modules/timetables/view.php?id=<?= (int) $t['id'] ?>" class="text-blue-700 hover:underline text-xs">View</a>
                                <?php if ($canCreate): ?>
                                    <form method="post" class="inline">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="duplicate">
                                        <input type="hidden" name="timetable_id" value="<?= (int) $t['id'] ?>">
                                        <button class="text-xs text-blue-700 hover:underline">Duplicate</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($canPublish && $t['status'] !== 'published'): ?>
                                    <form method="post" class="inline">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="publish">
                                        <input type="hidden" name="timetable_id" value="<?= (int) $t['id'] ?>">
                                        <button class="text-xs text-green-700 hover:underline">Publish</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($canDelete): ?>
                                    <?php if ($t['status'] !== 'archived'): ?>
                                        <form method="post" class="inline">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="action" value="archive">
                                            <input type="hidden" name="timetable_id" value="<?= (int) $t['id'] ?>">
                                            <button class="text-xs text-amber-600 hover:underline">Archive</button>
                                        </form>
                                    <?php else: ?>
                                        <form method="post" class="inline">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="action" value="restore">
                                            <input type="hidden" name="timetable_id" value="<?= (int) $t['id'] ?>">
                                            <button class="text-xs text-green-700 hover:underline">Restore</button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="post" class="inline" onsubmit="return confirm('Delete timetable <?= h($t['name']) ?>?');">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="timetable_id" value="<?= (int) $t['id'] ?>">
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
