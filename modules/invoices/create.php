<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/invoice_service.php';
require_once __DIR__ . '/../../app/services/academic_service.php';
require_once __DIR__ . '/../../app/services/class_service.php';
require_once __DIR__ . '/../../app/services/payment_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'invoice.create', false);

$error = '';
$search = trim((string) ($_GET['search'] ?? ''));
$searchResults = $search !== '' ? search_students_for_payment($conn, $search) : [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $scope = (string) ($_POST['scope'] ?? 'student');
        $termId = (int) ($_POST['term_id'] ?? 0);
        $dueDate = (string) ($_POST['due_date'] ?? '') ?: null;
        $notes = (string) ($_POST['notes'] ?? '') ?: null;

        if ($scope === 'class') {
            $result = generate_invoices_for_class($conn, $userId, (int) ($_POST['class_id'] ?? 0), $termId, $dueDate, $notes);
        } elseif ($scope === 'all') {
            $result = generate_invoices_for_all_students($conn, $userId, $termId, $dueDate, $notes);
        } else {
            $result = generate_invoice_for_student($conn, $userId, (int) ($_POST['student_id'] ?? 0), $termId, $dueDate, $notes);
        }

        if (!empty($result['success'])) {
            if (isset($result['data']['id'])) {
                redirect_to('/School/modules/invoices/view.php?id=' . (int) $result['data']['id']);
            }
            redirect_to('/School/modules/invoices/index.php?generated=1');
        }

        $error = (string) ($result['message'] ?? 'Unable to generate invoice(s).');
    }
}

$classes = get_classes($conn);
$years = get_academic_years($conn);
$allTerms = [];
foreach ($years as $y) {
    foreach (get_terms_for_year($conn, (int) $y['id']) as $t) {
        $t['year_name'] = $y['name'];
        $allTerms[] = $t;
    }
}
$currentTerm = get_current_term($conn);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Generate Invoice';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Generate Invoice</h1>
                <a href="/School/modules/invoices/index.php" class="text-blue-700 hover:underline text-sm">Back to Invoices</a>
            </div>

            <?php if ($error !== ''): ?>
                <div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div>
            <?php endif; ?>

            <form method="post" class="bg-white shadow rounded-xl p-6 space-y-4" id="invoiceForm">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Generate For</label>
                    <div class="flex gap-4 text-sm">
                        <label class="flex items-center gap-2"><input type="radio" name="scope" value="student" checked onchange="toggleScope()"> Single Student</label>
                        <label class="flex items-center gap-2"><input type="radio" name="scope" value="class" onchange="toggleScope()"> Whole Class</label>
                        <label class="flex items-center gap-2"><input type="radio" name="scope" value="all" onchange="toggleScope()"> All Students</label>
                    </div>
                </div>

                <div id="scopeStudent">
                    <label class="block text-sm font-medium text-slate-700">Find Student</label>
                    <div class="flex gap-2 mt-1">
                        <input type="text" id="studentSearch" value="<?= h($search) ?>" placeholder="Admission no. or name..." class="flex-1 rounded-lg border-slate-300 text-sm">
                        <button type="button" onclick="doSearch()" class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 text-sm font-medium">Search</button>
                    </div>
                    <select name="student_id" size="6" class="mt-2 w-full rounded-lg border-slate-300 text-sm">
                        <?php foreach ($searchResults as $s): ?>
                            <option value="<?= (int) $s['id'] ?>"><?= h($s['full_name']) ?> — <?= h((string) ($s['admission_number'] ?? $s['student_code'])) ?> (<?= h((string) ($s['class_name'] ?? '—')) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div id="scopeClass" class="hidden">
                    <label class="block text-sm font-medium text-slate-700">Class</label>
                    <select name="class_id" class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="">Select</option>
                        <?php foreach ($classes as $cls): ?><option value="<?= (int) $cls['id'] ?>"><?= h($cls['name']) ?></option><?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Term *</label>
                    <select name="term_id" required class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="">Select</option>
                        <?php foreach ($allTerms as $term): ?>
                            <option value="<?= (int) $term['id'] ?>" <?= ($currentTerm['id'] ?? 0) === (int) $term['id'] ? 'selected' : '' ?>><?= h($term['year_name']) ?> &middot; <?= h($term['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Due Date</label>
                    <input type="date" name="due_date" class="mt-1 w-full rounded-lg border-slate-300">
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Notes</label>
                    <textarea name="notes" rows="2" maxlength="255" class="mt-1 w-full rounded-lg border-slate-300"></textarea>
                </div>

                <div class="flex justify-end pt-2 border-t border-slate-100">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-5 py-2.5 font-medium">Generate Invoice(s)</button>
                </div>
            </form>
        </div>
    </main>
</div>
<script>
function toggleScope() {
    var scope = document.querySelector('input[name="scope"]:checked').value;
    document.getElementById('scopeStudent').classList.toggle('hidden', scope !== 'student');
    document.getElementById('scopeClass').classList.toggle('hidden', scope !== 'class');
}
function doSearch() {
    var q = document.getElementById('studentSearch').value;
    window.location.href = '/School/modules/invoices/create.php?search=' + encodeURIComponent(q);
}
</script>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
