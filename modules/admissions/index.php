<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/admission_service.php';
require_once __DIR__ . '/../../app/services/class_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'students.admit', false);
$canApprove = user_has_permission($conn, $userId, 'students.approve_admission');
$canDelete = user_has_permission($conn, $userId, 'students.admit');

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $admissionId = (int) ($_POST['admission_id'] ?? 0);
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'delete') {
            $result = delete_admission($conn, $userId, $admissionId);
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

function admission_age(string $dob): int
{
    $birth = date_create($dob);
    if ($birth === false) {
        return 0;
    }
    return (int) date_diff($birth, date_create('today'))->y;
}

$filters = [
    'search' => (string) ($_GET['search'] ?? ''),
    'status' => (string) ($_GET['status'] ?? ''),
    'class_id' => (string) ($_GET['class_id'] ?? ''),
];
$page = max(1, (int) ($_GET['page'] ?? 1));

$result = get_admissions($conn, $filters, $page, 15);
$admissions = $result['items'];
$classes = get_classes($conn);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Admissions';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Admissions</h1>
            <a href="/School/modules/admissions/create.php" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">+ New Admission</a>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            <input type="text" name="search" placeholder="Search name or admission #..." value="<?= h($filters['search']) ?>" class="rounded-lg border-slate-300 text-sm lg:col-span-2">
            <select name="status" class="rounded-lg border-slate-300 text-sm">
                <option value="">All statuses</option>
                <?php foreach (ADMISSION_STATUSES as $status): ?>
                    <option value="<?= h($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= h(ucwords(str_replace('_', ' ', $status))) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="class_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All classes</option>
                <?php foreach ($classes as $cls): ?>
                    <option value="<?= (int) $cls['id'] ?>" <?= $filters['class_id'] === (string) $cls['id'] ? 'selected' : '' ?>><?= h($cls['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="lg:col-span-4 flex justify-end gap-2">
                <a href="/School/modules/admissions/index.php" class="text-sm text-slate-500 hover:underline self-center">Clear</a>
                <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
            </div>
        </form>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 sticky top-0">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Admission #</th>
                        <th class="px-4 py-3">Student Name</th>
                        <th class="px-4 py-3">Gender</th>
                        <th class="px-4 py-3">Age</th>
                        <th class="px-4 py-3">Applied Class</th>
                        <th class="px-4 py-3">Previous School</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Admission Date</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($admissions)): ?>
                        <tr><td colspan="9" class="px-4 py-6 text-center text-slate-400">No admissions found.</td></tr>
                    <?php endif; ?>
                    <?php $statusColors = ['pending' => 'bg-amber-100 text-amber-700', 'approved' => 'bg-green-100 text-green-700', 'rejected' => 'bg-red-100 text-red-700', 'waiting_list' => 'bg-slate-200 text-slate-600']; ?>
                    <?php foreach ($admissions as $a): ?>
                        <tr>
                            <td class="px-4 py-3 font-mono text-xs text-slate-600"><?= h($a['admission_number']) ?></td>
                            <td class="px-4 py-3 font-medium text-slate-800"><?= h($a['full_name']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h(ucfirst($a['gender'])) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= admission_age($a['date_of_birth']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) ($a['class_applying_name'] ?? '—')) ?></td>
                            <td class="px-4 py-3 text-slate-500"><?= h((string) ($a['previous_school_name'] ?? '—')) ?></td>
                            <td class="px-4 py-3">
                                <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusColors[$a['admission_status']] ?? 'bg-slate-100 text-slate-600') ?>"><?= h(ucwords(str_replace('_', ' ', $a['admission_status']))) ?></span>
                                <?php if ($a['converted_student_id']): ?>
                                    <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-700 ml-1">Registered</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-slate-500 text-xs"><?= h($a['admission_date']) ?></td>
                            <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                <a href="/School/modules/admissions/view.php?id=<?= (int) $a['id'] ?>" class="text-blue-700 hover:underline text-xs">View</a>
                                <?php if ($a['converted_student_id'] === null): ?>
                                    <?php if ($canDelete): ?>
                                        <form method="post" class="inline" onsubmit="return confirm('Delete admission <?= h($a['admission_number']) ?>?');">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="admission_id" value="<?= (int) $a['id'] ?>">
                                            <button class="text-xs text-red-600 hover:underline">Delete</button>
                                        </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <a href="/School/modules/students/view.php?id=<?= (int) $a['converted_student_id'] ?>" class="text-green-700 hover:underline text-xs">View Student</a>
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
