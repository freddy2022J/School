<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/invoice_service.php';
require_once __DIR__ . '/../../app/services/academic_service.php';
require_once __DIR__ . '/../../app/services/class_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'invoice.view', false);
$canCreate = user_has_permission($conn, $userId, 'invoice.create');
$canExport = user_has_permission($conn, $userId, 'finance.export');

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $invoiceId = (int) ($_POST['invoice_id'] ?? 0);
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'cancel' && user_has_permission($conn, $userId, 'invoice.create')) {
            $result = cancel_invoice($conn, $userId, $invoiceId, (string) ($_POST['reason'] ?? ''));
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
    'status' => (string) ($_GET['status'] ?? ''),
    'term_id' => (string) ($_GET['term_id'] ?? ''),
    'class_id' => (string) ($_GET['class_id'] ?? ''),
];

if ($canExport && ($_GET['export'] ?? '') === 'csv') {
    $rows = get_invoices($conn, $filters, 1, 5000)['items'];
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="invoices.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Invoice No.', 'Student', 'Admission No.', 'Class', 'Term', 'Total', 'Paid', 'Balance', 'Due Date', 'Status']);
    foreach ($rows as $r) {
        fputcsv($out, [$r['invoice_number'], $r['student_full_name'], $r['admission_number'], $r['class_name'], $r['term_name'], $r['totals']['total'], $r['totals']['paid'], $r['totals']['balance'], $r['due_date'], $r['status']]);
    }
    fclose($out);
    exit;
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$result = get_invoices($conn, $filters, $page, 20);
$invoices = $result['items'];
$classes = get_classes($conn);
$years = get_academic_years($conn);
$allTerms = [];
foreach ($years as $y) {
    foreach (get_terms_for_year($conn, (int) $y['id']) as $t) {
        $t['year_name'] = $y['name'];
        $allTerms[] = $t;
    }
}

$statusBadge = [
    'paid' => 'bg-green-100 text-green-700',
    'partial' => 'bg-amber-100 text-amber-700',
    'pending' => 'bg-slate-100 text-slate-600',
    'overdue' => 'bg-red-100 text-red-700',
    'cancelled' => 'bg-slate-100 text-slate-400',
];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Invoices';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Invoices</h1>
            <div class="flex items-center gap-3">
                <?php if ($canExport): ?>
                    <a href="?<?= h(http_build_query(array_merge($filters, ['export' => 'csv']))) ?>" class="text-sm text-blue-700 hover:underline">Export CSV</a>
                <?php endif; ?>
                <?php if ($canCreate): ?>
                    <a href="/School/modules/invoices/create.php" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">+ Generate Invoice</a>
                <?php endif; ?>
            </div>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            <input type="text" name="search" placeholder="Invoice no., admission no., name..." value="<?= h($filters['search']) ?>" class="rounded-lg border-slate-300 text-sm lg:col-span-2">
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
                <?php foreach (INVOICE_STATUSES as $s): ?>
                    <option value="<?= h($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= h(ucfirst($s)) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="lg:col-span-5 flex justify-end gap-2">
                <a href="/School/modules/invoices/index.php" class="text-sm text-slate-500 hover:underline self-center">Clear</a>
                <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
            </div>
        </form>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 sticky top-0">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Invoice No.</th>
                        <th class="px-4 py-3">Student</th>
                        <th class="px-4 py-3">Total</th>
                        <th class="px-4 py-3">Paid</th>
                        <th class="px-4 py-3">Balance</th>
                        <th class="px-4 py-3">Due Date</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($invoices)): ?>
                        <tr><td colspan="8" class="px-4 py-6 text-center text-slate-400">No invoices found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($invoices as $inv): ?>
                        <tr>
                            <td class="px-4 py-3 font-mono text-xs text-slate-500"><?= h($inv['invoice_number']) ?></td>
                            <td class="px-4 py-3 font-medium text-slate-800">
                                <?= h($inv['student_full_name']) ?>
                                <div class="text-xs text-slate-400 font-normal"><?= h((string) ($inv['admission_number'] ?? '')) ?> &middot; <?= h((string) ($inv['class_name'] ?? '—')) ?></div>
                            </td>
                            <td class="px-4 py-3 text-slate-800">RWF <?= number_format($inv['totals']['total'], 2) ?></td>
                            <td class="px-4 py-3 text-green-700">RWF <?= number_format($inv['totals']['paid'], 2) ?></td>
                            <td class="px-4 py-3 <?= $inv['totals']['balance'] > 0 ? 'text-red-700 font-medium' : 'text-slate-500' ?>">RWF <?= number_format($inv['totals']['balance'], 2) ?></td>
                            <td class="px-4 py-3 text-slate-500"><?= h((string) ($inv['due_date'] ?? '—')) ?></td>
                            <td class="px-4 py-3">
                                <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$inv['status']] ?? 'bg-slate-100 text-slate-600') ?>"><?= h(ucfirst($inv['status'])) ?></span>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                <a href="/School/modules/invoices/view.php?id=<?= (int) $inv['id'] ?>" class="text-blue-700 hover:underline text-xs">View</a>
                                <a href="/School/modules/invoices/print.php?id=<?= (int) $inv['id'] ?>" class="text-blue-700 hover:underline text-xs">Print</a>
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
