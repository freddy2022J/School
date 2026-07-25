<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/payment_service.php';
require_once __DIR__ . '/../../app/services/class_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'payment.view', false);
$canEdit = user_has_permission($conn, $userId, 'payment.edit');
$canExport = user_has_permission($conn, $userId, 'finance.export');

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!$canEdit) {
        http_response_code(403);
        exit('Access denied.');
    }

    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $paymentId = (int) ($_POST['payment_id'] ?? 0);
        $reason = (string) ($_POST['reason'] ?? '');
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'cancel') {
            $result = change_payment_status($conn, $userId, $paymentId, 'cancelled', $reason);
        } elseif ($action === 'reverse') {
            $result = change_payment_status($conn, $userId, $paymentId, 'reversed', $reason);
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
    'payment_method_id' => (string) ($_GET['payment_method_id'] ?? ''),
    'class_id' => (string) ($_GET['class_id'] ?? ''),
    'date_from' => (string) ($_GET['date_from'] ?? ''),
    'date_to' => (string) ($_GET['date_to'] ?? ''),
];

if ($canExport && ($_GET['export'] ?? '') === 'csv') {
    $rows = get_payments($conn, $filters, 1, 5000)['items'];
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="payments.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Receipt No.', 'Student', 'Admission No.', 'Class', 'Fee Category', 'Amount', 'Method', 'Date', 'Collected By', 'Status']);
    foreach ($rows as $r) {
        fputcsv($out, [$r['receipt_number'], $r['student_full_name'], $r['admission_number'], $r['class_name'], $r['fee_category_name'], $r['amount'], $r['payment_method_name'], $r['payment_date'], $r['collected_by_name'], $r['status']]);
    }
    fclose($out);
    exit;
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$result = get_payments($conn, $filters, $page, 20);
$payments = $result['items'];
$paymentMethods = get_payment_methods($conn, false);
$classes = get_classes($conn);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Payment History';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Payment History</h1>
            <div class="flex items-center gap-3">
                <?php if ($canExport): ?>
                    <a href="?<?= h(http_build_query(array_merge($filters, ['export' => 'csv']))) ?>" class="text-sm text-blue-700 hover:underline">Export CSV</a>
                <?php endif; ?>
                <?php if (user_has_permission($conn, $userId, 'payment.create')): ?>
                    <a href="/School/modules/payments/collect.php" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">+ Collect Payment</a>
                <?php endif; ?>
            </div>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
            <input type="text" name="search" placeholder="Admission no., name, receipt no..." value="<?= h($filters['search']) ?>" class="rounded-lg border-slate-300 text-sm lg:col-span-2">
            <select name="class_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All classes</option>
                <?php foreach ($classes as $cls): ?>
                    <option value="<?= (int) $cls['id'] ?>" <?= $filters['class_id'] === (string) $cls['id'] ? 'selected' : '' ?>><?= h($cls['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="payment_method_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All methods</option>
                <?php foreach ($paymentMethods as $pm): ?>
                    <option value="<?= (int) $pm['id'] ?>" <?= $filters['payment_method_id'] === (string) $pm['id'] ? 'selected' : '' ?>><?= h($pm['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="status" class="rounded-lg border-slate-300 text-sm">
                <option value="">All statuses</option>
                <?php foreach (PAYMENT_STATUSES as $s): ?>
                    <option value="<?= h($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= h(ucfirst($s)) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="date" name="date_from" value="<?= h($filters['date_from']) ?>" class="rounded-lg border-slate-300 text-sm">
            <input type="date" name="date_to" value="<?= h($filters['date_to']) ?>" class="rounded-lg border-slate-300 text-sm">
            <div class="lg:col-span-6 flex justify-end gap-2">
                <a href="/School/modules/payments/index.php" class="text-sm text-slate-500 hover:underline self-center">Clear</a>
                <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
            </div>
        </form>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 sticky top-0">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Receipt No.</th>
                        <th class="px-4 py-3">Student</th>
                        <th class="px-4 py-3">Amount</th>
                        <th class="px-4 py-3">Method</th>
                        <th class="px-4 py-3">Date</th>
                        <th class="px-4 py-3">Collected By</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($payments)): ?>
                        <tr><td colspan="8" class="px-4 py-6 text-center text-slate-400">No payments found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($payments as $p): ?>
                        <tr>
                            <td class="px-4 py-3 font-mono text-xs text-slate-500"><?= h($p['receipt_number']) ?></td>
                            <td class="px-4 py-3 font-medium text-slate-800">
                                <?= h($p['student_full_name']) ?>
                                <div class="text-xs text-slate-400 font-normal"><?= h((string) ($p['admission_number'] ?? '')) ?> &middot; <?= h((string) ($p['class_name'] ?? '—')) ?></div>
                            </td>
                            <td class="px-4 py-3 font-medium text-slate-800">RWF <?= number_format($p['amount'], 2) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h($p['payment_method_name']) ?></td>
                            <td class="px-4 py-3 text-slate-500"><?= h($p['payment_date']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) ($p['collected_by_name'] ?? '—')) ?></td>
                            <td class="px-4 py-3">
                                <?php $statusBadge = ['completed' => 'bg-green-100 text-green-700', 'cancelled' => 'bg-red-100 text-red-700', 'reversed' => 'bg-amber-100 text-amber-700']; ?>
                                <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$p['status']] ?? 'bg-slate-100 text-slate-600') ?>"><?= h(ucfirst($p['status'])) ?></span>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                <a href="/School/modules/payments/view.php?id=<?= (int) $p['id'] ?>" class="text-blue-700 hover:underline text-xs">View</a>
                                <a href="/School/modules/payments/receipt.php?id=<?= (int) $p['id'] ?>" class="text-blue-700 hover:underline text-xs">Receipt</a>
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
