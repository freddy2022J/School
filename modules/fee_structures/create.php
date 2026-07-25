<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/fee_structure_service.php';
require_once __DIR__ . '/../../app/services/fee_category_service.php';
require_once __DIR__ . '/../../app/services/academic_service.php';
require_once __DIR__ . '/../../app/services/class_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'fee_structure.manage', false);

$errors = [];
$error = '';
$values = $_POST;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = create_fee_structure($conn, $userId, $_POST);

        if (!empty($result['success'])) {
            redirect_to('/School/modules/fee_structures/index.php');
        }

        $error = (string) ($result['message'] ?? 'Unable to create fee structure.');
        $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
    }
}

$classes = get_classes($conn);
$categories = get_fee_categories($conn, true);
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
$pageTitle = 'New Fee Structure';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">New Fee Structure</h1>
                <a href="/School/modules/fee_structures/index.php" class="text-blue-700 hover:underline text-sm">Back to Fee Structures</a>
            </div>

            <?php if ($error !== ''): ?>
                <div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div>
            <?php endif; ?>

            <form method="post" class="bg-white shadow rounded-xl p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

                <div>
                    <label class="block text-sm font-medium text-slate-700">Academic Year / Term *</label>
                    <select name="term_id" required class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="">Select</option>
                        <?php foreach ($allTerms as $term): ?>
                            <option value="<?= (int) $term['id'] ?>" <?= (string) ($values['term_id'] ?? '') === (string) $term['id'] ? 'selected' : '' ?>><?= h($term['year_name']) ?> &middot; <?= h($term['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (!empty($errors['term_id'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['term_id']) ?></p><?php endif; ?>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Class *</label>
                    <select name="class_id" required class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="">Select</option>
                        <?php foreach ($classes as $cls): ?>
                            <option value="<?= (int) $cls['id'] ?>" <?= (string) ($values['class_id'] ?? '') === (string) $cls['id'] ? 'selected' : '' ?>><?= h($cls['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (!empty($errors['class_id'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['class_id']) ?></p><?php endif; ?>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Fee Category *</label>
                    <select name="fee_category_id" required class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="">Select</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>" <?= (string) ($values['fee_category_id'] ?? '') === (string) $cat['id'] ? 'selected' : '' ?>><?= h($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (!empty($errors['fee_category_id'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['fee_category_id']) ?></p><?php endif; ?>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Student Category</label>
                    <select name="student_category" class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach (FEE_STRUCTURE_STUDENT_CATEGORIES as $sc): ?>
                            <option value="<?= h($sc) ?>" <?= ($values['student_category'] ?? 'all') === $sc ? 'selected' : '' ?>><?= h(ucfirst($sc)) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="text-xs text-slate-400 mt-1">"All" applies to every student in the class regardless of day/boarding status.</p>
                </div>

                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Amount (RWF) *</label>
                    <input type="number" step="0.01" min="0.01" name="amount" required value="<?= h((string) ($values['amount'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300" placeholder="e.g. 100000">
                    <?php if (!empty($errors['amount'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['amount']) ?></p><?php endif; ?>
                </div>

                <div class="md:col-span-2 flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-5 py-2.5 font-medium">Create Fee Structure</button>
                </div>
            </form>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
