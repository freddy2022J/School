<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/subject_service.php';
require_once __DIR__ . '/../../app/services/department_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'subjects.view', false);
$canCreate = user_has_permission($conn, $userId, 'subjects.create');
$canEdit = user_has_permission($conn, $userId, 'subjects.edit');

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!$canCreate) {
        http_response_code(403);
        exit('Access denied.');
    }
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'create') {
            $result = create_subject($conn, $userId, $_POST);
        } elseif ($action === 'delete') {
            $result = delete_subject($conn, $userId, (int) ($_POST['subject_id'] ?? 0));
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
    'department_id' => (string) ($_GET['department_id'] ?? ''),
    'education_level' => (string) ($_GET['education_level'] ?? ''),
    'category' => (string) ($_GET['category'] ?? ''),
];

if (($_GET['export'] ?? '') === 'csv') {
    $all = get_subjects($conn, $filters);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="subjects.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Name', 'Code', 'Department', 'Education Level', 'Category', 'Classes', 'Teachers']);
    foreach ($all as $s) {
        fputcsv($out, [$s['name'], $s['code'], $s['department_name'], $s['education_level'], $s['category'], $s['class_count'], $s['teacher_count']]);
    }
    fclose($out);
    exit;
}

$subjects = get_subjects($conn, $filters);
$departments = get_departments($conn);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Subjects';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Subjects</h1>
            <a href="?<?= h(http_build_query(array_merge($filters, ['export' => 'csv']))) ?>" class="text-sm text-blue-700 hover:underline">Export CSV</a>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <?php if ($canCreate): ?>
        <div class="bg-white shadow rounded-xl p-6 mb-6">
            <h2 class="text-sm font-semibold text-slate-700 mb-4">Create Subject</h2>
            <form method="post" class="grid grid-cols-1 md:grid-cols-6 gap-4 items-end">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="create">
                <div>
                    <label class="block text-sm font-medium text-slate-700">Name</label>
                    <input name="name" required maxlength="100" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Short Name</label>
                    <input name="short_name" maxlength="20" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Code</label>
                    <input name="code" maxlength="30" placeholder="Auto if blank" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Department</label>
                    <select name="department_id" class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="">None</option>
                        <?php foreach ($departments as $dept): ?>
                            <option value="<?= (int) $dept['id'] ?>"><?= h($dept['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Education Level</label>
                    <select name="education_level" class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach (EDUCATION_LEVELS as $level): ?>
                            <option value="<?= h($level) ?>"><?= h(ucwords(str_replace('_', ' ', $level))) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Category</label>
                    <select name="category" class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach (SUBJECT_CATEGORIES as $cat): ?>
                            <option value="<?= h($cat) ?>"><?= h(ucfirst($cat)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="md:col-span-5">
                    <label class="block text-sm font-medium text-slate-700">Description</label>
                    <input name="description" maxlength="255" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2.5 font-medium">Create</button>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            <input type="text" name="search" placeholder="Search name or code..." value="<?= h($filters['search']) ?>" class="rounded-lg border-slate-300 text-sm lg:col-span-2">
            <select name="department_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All departments</option>
                <?php foreach ($departments as $dept): ?>
                    <option value="<?= (int) $dept['id'] ?>" <?= $filters['department_id'] === (string) $dept['id'] ? 'selected' : '' ?>><?= h($dept['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="education_level" class="rounded-lg border-slate-300 text-sm">
                <option value="">All levels</option>
                <?php foreach (EDUCATION_LEVELS as $level): ?>
                    <option value="<?= h($level) ?>" <?= $filters['education_level'] === $level ? 'selected' : '' ?>><?= h(ucwords(str_replace('_', ' ', $level))) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="category" class="rounded-lg border-slate-300 text-sm">
                <option value="">All categories</option>
                <?php foreach (SUBJECT_CATEGORIES as $cat): ?>
                    <option value="<?= h($cat) ?>" <?= $filters['category'] === $cat ? 'selected' : '' ?>><?= h(ucfirst($cat)) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="lg:col-span-5 flex justify-end gap-2">
                <a href="/School/modules/subjects/index.php" class="text-sm text-slate-500 hover:underline self-center">Clear</a>
                <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
            </div>
        </form>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 sticky top-0">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Name</th>
                        <th class="px-4 py-3">Code</th>
                        <th class="px-4 py-3">Department</th>
                        <th class="px-4 py-3">Level</th>
                        <th class="px-4 py-3">Category</th>
                        <th class="px-4 py-3">Classes</th>
                        <th class="px-4 py-3">Teachers</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($subjects)): ?>
                        <tr><td colspan="8" class="px-4 py-6 text-center text-slate-400">No subjects found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($subjects as $s): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800"><?= h($s['name']) ?></td>
                            <td class="px-4 py-3 text-slate-500 font-mono text-xs"><?= h($s['code']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) ($s['department_name'] ?? '—')) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h(ucwords(str_replace('_', ' ', $s['education_level']))) ?></td>
                            <td class="px-4 py-3">
                                <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium bg-slate-100 text-slate-700"><?= h(ucfirst($s['category'])) ?></span>
                            </td>
                            <td class="px-4 py-3 text-slate-600"><?= (int) $s['class_count'] ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= (int) $s['teacher_count'] ?></td>
                            <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                <a href="/School/modules/subjects/view.php?id=<?= (int) $s['id'] ?>" class="text-blue-700 hover:underline text-xs">View</a>
                                <?php if ($canEdit): ?>
                                    <a href="/School/modules/subjects/edit.php?id=<?= (int) $s['id'] ?>" class="text-blue-700 hover:underline text-xs">Edit</a>
                                    <?php if ((int) $s['class_count'] === 0): ?>
                                        <form method="post" class="inline" onsubmit="return confirm('Delete subject <?= h($s['name']) ?>?');">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="subject_id" value="<?= (int) $s['id'] ?>">
                                            <button class="text-xs text-red-600 hover:underline">Delete</button>
                                        </form>
                                    <?php endif; ?>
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
