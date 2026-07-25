<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/discipline_case_service.php';
require_once __DIR__ . '/../../app/services/discipline_category_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'discipline.edit', false);

$id = (int) ($_GET['id'] ?? 0);
$case = get_discipline_case($conn, $id);
if ($case === null) {
    redirect_to('/School/modules/discipline_cases/index.php');
}

$errors = [];
$error = '';
$values = $case;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $values = $_POST;
        $result = update_discipline_case($conn, $userId, $id, $_POST);

        if (!empty($result['success'])) {
            redirect_to('/School/modules/discipline_cases/view.php?id=' . $id);
        }

        $error = (string) ($result['message'] ?? 'Unable to update discipline case.');
        $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
    }
}

$categories = get_discipline_categories($conn, true);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Edit Case ' . $case['case_number'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Edit Case <?= h($case['case_number']) ?></h1>
                <a href="/School/modules/discipline_cases/view.php?id=<?= (int) $id ?>" class="text-blue-700 hover:underline text-sm">Back to Case</a>
            </div>

            <?php if ($error !== ''): ?>
                <div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div>
            <?php endif; ?>

            <form method="post" class="bg-white shadow rounded-xl p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="term_id" value="<?= (int) $case['term_id'] ?>">

                <div>
                    <label class="block text-sm font-medium text-slate-700">Category *</label>
                    <select name="category_id" required class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>" <?= (string) ($values['category_id'] ?? '') === (string) $cat['id'] ? 'selected' : '' ?>><?= h($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (!empty($errors['category_id'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['category_id']) ?></p><?php endif; ?>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Severity *</label>
                    <select name="severity" required class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach (DISCIPLINE_SEVERITIES as $sev): ?>
                            <option value="<?= h($sev) ?>" <?= ($values['severity'] ?? '') === $sev ? 'selected' : '' ?>><?= h(ucfirst($sev)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Incident Date *</label>
                    <input type="date" name="incident_date" required max="<?= h(date('Y-m-d')) ?>" value="<?= h((string) ($values['incident_date'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                    <?php if (!empty($errors['incident_date'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['incident_date']) ?></p><?php endif; ?>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Incident Time</label>
                    <input type="time" name="incident_time" value="<?= h((string) ($values['incident_time'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Incident Location</label>
                    <input name="incident_location" maxlength="190" value="<?= h((string) ($values['incident_location'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Witnesses</label>
                    <input name="witnesses" maxlength="500" value="<?= h((string) ($values['witnesses'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Description</label>
                    <textarea name="description" rows="4" class="mt-1 w-full rounded-lg border-slate-300"><?= h((string) ($values['description'] ?? '')) ?></textarea>
                </div>

                <div class="md:col-span-2 flex justify-end pt-2 border-t border-slate-100">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-5 py-2.5 font-medium">Save Changes</button>
                </div>
            </form>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
