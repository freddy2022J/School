<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/fee_structure_service.php';
require_once __DIR__ . '/../../app/services/academic_service.php';
require_once __DIR__ . '/../../app/services/class_service.php';
require_once __DIR__ . '/../../app/services/student_fee_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'finance.view', false);
$canManage = user_has_permission($conn, $userId, 'fee_structure.manage');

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

        if ($action === 'activate') {
            $result = set_fee_structure_status($conn, $userId, (int) ($_POST['structure_id'] ?? 0), 'active');
        } elseif ($action === 'deactivate') {
            $result = set_fee_structure_status($conn, $userId, (int) ($_POST['structure_id'] ?? 0), 'inactive');
        } elseif ($action === 'delete') {
            $result = delete_fee_structure($conn, $userId, (int) ($_POST['structure_id'] ?? 0));
        } elseif ($action === 'copy_term') {
            $result = copy_fee_structures_to_term(
                $conn,
                $userId,
                (int) ($_POST['source_term_id'] ?? 0),
                (int) ($_POST['target_term_id'] ?? 0),
                (int) ($_POST['class_id'] ?? 0)
            );
        } elseif ($action === 'assign_fees') {
            $classId = (int) ($_POST['assign_class_id'] ?? 0) ?: null;
            $result = assign_fees_for_term($conn, $userId, (int) ($_POST['assign_term_id'] ?? 0), $classId);
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$filters = [
    'term_id' => (string) ($_GET['term_id'] ?? ''),
    'class_id' => (string) ($_GET['class_id'] ?? ''),
    'status' => (string) ($_GET['status'] ?? ''),
];

$page = max(1, (int) ($_GET['page'] ?? 1));
$result = get_fee_structures($conn, $filters, $page, 50);
$structures = $result['items'];

$classes = get_classes($conn);
$years = get_academic_years($conn);
$allTerms = [];
foreach ($years as $y) {
    foreach (get_terms_for_year($conn, (int) $y['id']) as $t) {
        $t['year_name'] = $y['name'];
        $allTerms[] = $t;
    }
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Fee Structures';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Fee Structures</h1>
            <?php if ($canManage): ?>
                <a href="/School/modules/fee_structures/create.php" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">+ New Fee Structure</a>
            <?php endif; ?>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            <select name="term_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All terms</option>
                <?php foreach ($allTerms as $term): ?>
                    <option value="<?= (int) $term['id'] ?>" <?= $filters['term_id'] === (string) $term['id'] ? 'selected' : '' ?>><?= h($term['year_name']) ?> &middot; <?= h($term['name']) ?></option>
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
                <?php foreach (FEE_STRUCTURE_STATUSES as $s): ?>
                    <option value="<?= h($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= h(ucfirst($s)) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="flex justify-end gap-2">
                <a href="/School/modules/fee_structures/index.php" class="text-sm text-slate-500 hover:underline self-center">Clear</a>
                <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
            </div>
        </form>

        <?php if ($canManage): ?>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
            <div class="bg-white shadow rounded-xl p-4">
                <h2 class="text-sm font-semibold text-slate-700 mb-3">Copy Previous Term</h2>
                <form method="post" class="grid grid-cols-2 gap-2">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="action" value="copy_term">
                    <select name="class_id" required class="col-span-2 rounded-lg border-slate-300 text-sm">
                        <option value="">Select class</option>
                        <?php foreach ($classes as $cls): ?><option value="<?= (int) $cls['id'] ?>"><?= h($cls['name']) ?></option><?php endforeach; ?>
                    </select>
                    <select name="source_term_id" required class="rounded-lg border-slate-300 text-sm">
                        <option value="">From term</option>
                        <?php foreach ($allTerms as $term): ?><option value="<?= (int) $term['id'] ?>"><?= h($term['year_name']) ?> &middot; <?= h($term['name']) ?></option><?php endforeach; ?>
                    </select>
                    <select name="target_term_id" required class="rounded-lg border-slate-300 text-sm">
                        <option value="">To term</option>
                        <?php foreach ($allTerms as $term): ?><option value="<?= (int) $term['id'] ?>"><?= h($term['year_name']) ?> &middot; <?= h($term['name']) ?></option><?php endforeach; ?>
                    </select>
                    <button class="col-span-2 bg-slate-800 hover:bg-slate-700 text-white rounded-lg py-2 text-sm font-medium">Copy</button>
                </form>
            </div>
            <div class="bg-white shadow rounded-xl p-4">
                <h2 class="text-sm font-semibold text-slate-700 mb-3">Assign Fees to Students</h2>
                <p class="text-xs text-slate-400 mb-2">Generates each student's fee ledger from active fee structures for a term (leave class blank for all students).</p>
                <form method="post" class="grid grid-cols-2 gap-2">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="action" value="assign_fees">
                    <select name="assign_term_id" required class="col-span-2 rounded-lg border-slate-300 text-sm">
                        <option value="">Select term</option>
                        <?php foreach ($allTerms as $term): ?><option value="<?= (int) $term['id'] ?>"><?= h($term['year_name']) ?> &middot; <?= h($term['name']) ?></option><?php endforeach; ?>
                    </select>
                    <select name="assign_class_id" class="col-span-2 rounded-lg border-slate-300 text-sm">
                        <option value="">All classes / students</option>
                        <?php foreach ($classes as $cls): ?><option value="<?= (int) $cls['id'] ?>"><?= h($cls['name']) ?></option><?php endforeach; ?>
                    </select>
                    <button class="col-span-2 bg-green-700 hover:bg-green-600 text-white rounded-lg py-2 text-sm font-medium">Assign</button>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 sticky top-0">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Class</th>
                        <th class="px-4 py-3">Academic Year</th>
                        <th class="px-4 py-3">Term</th>
                        <th class="px-4 py-3">Fee Category</th>
                        <th class="px-4 py-3">Student Category</th>
                        <th class="px-4 py-3">Amount</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($structures)): ?>
                        <tr><td colspan="8" class="px-4 py-6 text-center text-slate-400">No fee structures found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($structures as $fs): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800"><?= h($fs['class_name']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h($fs['academic_year_name']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h($fs['term_name']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h($fs['fee_category_name']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h(ucfirst($fs['student_category'])) ?></td>
                            <td class="px-4 py-3 text-slate-800 font-medium">RWF <?= number_format($fs['amount'], 2) ?></td>
                            <td class="px-4 py-3">
                                <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= $fs['status'] === 'active' ? 'bg-green-100 text-green-700' : 'bg-slate-100 text-slate-600' ?>"><?= h(ucfirst($fs['status'])) ?></span>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                <?php if ($canManage): ?>
                                    <a href="/School/modules/fee_structures/edit.php?id=<?= (int) $fs['id'] ?>" class="text-blue-700 hover:underline text-xs">Edit</a>
                                    <form method="post" class="inline">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="<?= $fs['status'] === 'active' ? 'deactivate' : 'activate' ?>">
                                        <input type="hidden" name="structure_id" value="<?= (int) $fs['id'] ?>">
                                        <button class="text-amber-700 hover:underline text-xs"><?= $fs['status'] === 'active' ? 'Deactivate' : 'Activate' ?></button>
                                    </form>
                                    <form method="post" class="inline" onsubmit="return confirm('Delete this fee structure?');">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="structure_id" value="<?= (int) $fs['id'] ?>">
                                        <button class="text-red-600 hover:underline text-xs">Delete</button>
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
