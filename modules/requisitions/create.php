<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/requisition_service.php';
require_once __DIR__ . '/../../app/services/department_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'requisition.create', false);

$errors = [];
$error = '';
$values = $_POST;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $items = [];
        if (!empty($_POST['item_name']) && is_array($_POST['item_name'])) {
            foreach ($_POST['item_name'] as $i => $name) {
                $items[] = [
                    'item_name' => $name,
                    'quantity' => $_POST['quantity'][$i] ?? 1,
                    'estimated_cost' => $_POST['estimated_cost'][$i] ?? null,
                ];
            }
        }

        $result = create_requisition($conn, $userId, $_POST, $items);

        if (!empty($result['success'])) {
            $newId = (int) $result['data']['id'];

            if (!empty($_FILES['attachment']) && ($_FILES['attachment']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                upload_requisition_attachment($conn, $userId, $newId, $_FILES['attachment']);
            }

            redirect_to('/School/modules/requisitions/view.php?id=' . $newId);
        }

        $error = (string) ($result['message'] ?? 'Unable to submit requisition.');
        $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
    }
}

$departments = get_departments($conn);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'New Requisition';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">New Requisition</h1>
                <a href="/School/modules/requisitions/index.php" class="text-blue-700 hover:underline text-sm">Back to Requisitions</a>
            </div>

            <?php if ($error !== ''): ?>
                <div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div>
            <?php endif; ?>

            <form method="post" enctype="multipart/form-data" class="bg-white shadow rounded-xl p-6 space-y-4">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

                <div>
                    <label class="block text-sm font-medium text-slate-700">Department</label>
                    <select name="department_id" class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="">Not department-specific</option>
                        <?php foreach ($departments as $dept): ?>
                            <option value="<?= (int) $dept['id'] ?>" <?= (string) ($values['department_id'] ?? '') === (string) $dept['id'] ? 'selected' : '' ?>><?= h($dept['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Reason</label>
                    <textarea name="reason" rows="2" maxlength="500" class="mt-1 w-full rounded-lg border-slate-300" placeholder="Why these items are needed"><?= h((string) ($values['reason'] ?? '')) ?></textarea>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Items *</label>
                    <?php if (!empty($errors['items'])): ?><p class="text-xs text-red-600 mb-1"><?= h((string) $errors['items']) ?></p><?php endif; ?>
                    <div id="itemRows" class="space-y-2">
                        <div class="grid grid-cols-12 gap-2 item-row">
                            <input name="item_name[]" placeholder="Item name (e.g. Chalk)" class="col-span-6 rounded-lg border-slate-300 text-sm">
                            <input type="number" name="quantity[]" value="1" min="1" placeholder="Qty" class="col-span-2 rounded-lg border-slate-300 text-sm">
                            <input type="number" step="0.01" name="estimated_cost[]" placeholder="Est. cost (RWF)" class="col-span-3 rounded-lg border-slate-300 text-sm">
                            <button type="button" onclick="removeRow(this)" class="col-span-1 text-red-500 text-xs">✕</button>
                        </div>
                    </div>
                    <button type="button" onclick="addRow()" class="mt-2 text-sm text-blue-700 hover:underline">+ Add another item</button>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Attachment</label>
                    <input type="file" name="attachment" accept="image/jpeg,image/png,application/pdf" class="mt-1 w-full text-sm">
                </div>

                <div class="flex justify-end pt-2 border-t border-slate-100">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-5 py-2.5 font-medium">Submit Requisition</button>
                </div>
            </form>
        </div>
    </main>
</div>
<script>
function addRow() {
    var rows = document.getElementById('itemRows');
    var row = rows.querySelector('.item-row').cloneNode(true);
    row.querySelectorAll('input').forEach(function (input) {
        if (input.name === 'quantity[]') { input.value = '1'; } else { input.value = ''; }
    });
    rows.appendChild(row);
}
function removeRow(btn) {
    var rows = document.getElementById('itemRows');
    if (rows.querySelectorAll('.item-row').length > 1) {
        btn.closest('.item-row').remove();
    }
}
</script>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
