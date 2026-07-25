<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/invoice_service.php';
require_once __DIR__ . '/../../app/services/school_service.php';
require_once __DIR__ . '/../../app/services/portal_account_service.php';

$userId = require_authentication(false);

$id = (int) ($_GET['id'] ?? 0);
$invoice = get_invoice($conn, $id);
if ($invoice === null) {
    http_response_code(404);
    exit('Invoice not found.');
}

// Staff use invoice.view; a parent may view only their own linked child's
// invoice via the portal permission -- same ownership narrowing already
// used for the marks/results parent portal.
$isStaffAllowed = user_has_permission($conn, $userId, 'invoice.view');
$isOwnChild = user_has_permission($conn, $userId, 'finance.portal.view')
    && in_array($invoice['student_id'], array_column(get_portal_children_for_user($conn, $userId), 'student_id'), true);

if (!$isStaffAllowed && !$isOwnChild) {
    http_response_code(403);
    exit('Access denied.');
}

$school = get_primary_school($conn);
$schoolName = $school['name'] ?? APP_NAME;
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Invoice <?= h($invoice['invoice_number']) ?></title>
<script src="https://cdn.tailwindcss.com"></script>
<style>
@media print {
    .no-print { display: none !important; }
    body { print-color-adjust: exact; -webkit-print-color-adjust: exact; }
}
</style>
</head>
<body class="p-8 bg-white text-slate-800">
    <div class="no-print mb-4 flex justify-end gap-2">
        <a href="/School/modules/invoices/view.php?id=<?= (int) $invoice['id'] ?>" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50">Back</a>
        <button onclick="window.print()" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Print / Download</button>
    </div>

    <div class="max-w-2xl mx-auto border-2 border-slate-800 p-6">
        <div class="flex items-center justify-between border-b-2 border-slate-800 pb-4 mb-4">
            <div class="flex items-center gap-3">
                <?php if (!empty($school['logo_path'])): ?>
                    <img src="<?= h((string) $school['logo_path']) ?>" alt="" class="h-14 w-14 object-contain">
                <?php endif; ?>
                <div>
                    <div class="text-xl font-bold"><?= h((string) $schoolName) ?></div>
                    <div class="text-xs text-slate-500"><?= h((string) ($school['district'] ?? '')) ?></div>
                </div>
            </div>
            <div class="text-right text-sm">
                <div class="font-semibold">INVOICE</div>
                <div class="font-mono text-xs text-slate-500"><?= h($invoice['invoice_number']) ?></div>
            </div>
        </div>

        <table class="w-full text-sm mb-4">
            <tr><td class="py-1 text-slate-500 w-1/3">Student Name</td><td class="py-1 font-medium"><?= h($invoice['student_full_name']) ?></td></tr>
            <tr><td class="py-1 text-slate-500">Admission No.</td><td class="py-1"><?= h((string) ($invoice['admission_number'] ?? '—')) ?></td></tr>
            <tr><td class="py-1 text-slate-500">Class</td><td class="py-1"><?= h((string) ($invoice['class_name'] ?? '—')) ?></td></tr>
            <tr><td class="py-1 text-slate-500">Term</td><td class="py-1"><?= h($invoice['term_name']) ?></td></tr>
            <?php if (!empty($invoice['due_date'])): ?><tr><td class="py-1 text-slate-500">Due Date</td><td class="py-1"><?= h($invoice['due_date']) ?></td></tr><?php endif; ?>
        </table>

        <table class="w-full text-sm border-collapse mb-4">
            <thead><tr class="bg-slate-100"><th class="border border-slate-300 px-3 py-2 text-left">Fee Item</th><th class="border border-slate-300 px-3 py-2 text-right">Amount (RWF)</th></tr></thead>
            <tbody>
                <?php foreach ($invoice['items'] as $item): ?>
                    <tr><td class="border border-slate-300 px-3 py-2"><?= h($item['fee_category_name']) ?></td><td class="border border-slate-300 px-3 py-2 text-right"><?= number_format($item['amount'], 2) ?></td></tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr class="font-semibold"><td class="border border-slate-300 px-3 py-2">Total</td><td class="border border-slate-300 px-3 py-2 text-right"><?= number_format($invoice['totals']['total'], 2) ?></td></tr>
                <tr><td class="border border-slate-300 px-3 py-2">Paid</td><td class="border border-slate-300 px-3 py-2 text-right text-green-700"><?= number_format($invoice['totals']['paid'], 2) ?></td></tr>
                <tr class="font-semibold"><td class="border border-slate-300 px-3 py-2">Balance Due</td><td class="border border-slate-300 px-3 py-2 text-right text-red-700"><?= number_format($invoice['totals']['balance'], 2) ?></td></tr>
            </tfoot>
        </table>

        <?php if (!empty($invoice['notes'])): ?><p class="text-sm text-slate-500 mb-4">Notes: <?= h($invoice['notes']) ?></p><?php endif; ?>

        <div class="text-xs text-slate-400 mt-8">Status: <?= h(ucfirst($invoice['status'])) ?> &middot; Generated: <?= h(date('Y-m-d H:i')) ?></div>
    </div>
</body>
</html>
