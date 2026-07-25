<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/payment_service.php';
require_once __DIR__ . '/../../app/services/school_service.php';
require_once __DIR__ . '/../../app/services/portal_account_service.php';

$userId = require_authentication(false);

$id = (int) ($_GET['id'] ?? 0);
$payment = get_payment($conn, $id);
if ($payment === null) {
    http_response_code(404);
    exit('Payment not found.');
}

// Staff use receipt.generate; a parent may view/print/download only their
// own linked child's receipt via the portal permission -- same ownership
// narrowing already used for the marks/results parent portal.
$isStaffAllowed = user_has_permission($conn, $userId, 'receipt.generate');
$isOwnChild = user_has_permission($conn, $userId, 'finance.portal.view')
    && in_array($payment['student_id'], array_column(get_portal_children_for_user($conn, $userId), 'student_id'), true);

if (!$isStaffAllowed && !$isOwnChild) {
    http_response_code(403);
    exit('Access denied.');
}

$logAction = (string) ($_GET['action'] ?? 'view');
log_receipt_event($conn, $id, $userId, in_array($logAction, ['print', 'download'], true) ? $logAction : 'view');

$school = get_primary_school($conn);
$schoolName = $school['name'] ?? APP_NAME;
$accountant = get_current_user_basic($conn, $userId);
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Receipt <?= h($payment['receipt_number']) ?></title>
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
        <a href="/School/modules/payments/view.php?id=<?= (int) $payment['id'] ?>" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50">Back</a>
        <button onclick="window.print()" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Print / Download</button>
    </div>

    <div class="max-w-xl mx-auto border-2 border-slate-800 p-6">
        <div class="flex items-center gap-3 border-b-2 border-slate-800 pb-4 mb-4">
            <?php if (!empty($school['logo_path'])): ?>
                <img src="<?= h((string) $school['logo_path']) ?>" alt="" class="h-14 w-14 object-contain">
            <?php endif; ?>
            <div>
                <div class="text-xl font-bold"><?= h((string) $schoolName) ?></div>
                <div class="text-xs text-slate-500"><?= h((string) ($school['district'] ?? '')) ?><?= !empty($school['phone']) ? ' &middot; ' . h((string) $school['phone']) : '' ?></div>
            </div>
        </div>

        <div class="text-center font-semibold text-lg mb-4">Payment Receipt</div>

        <table class="w-full text-sm mb-4">
            <tr><td class="py-1 text-slate-500 w-1/3">Receipt No.</td><td class="py-1 font-mono font-semibold"><?= h($payment['receipt_number']) ?></td></tr>
            <tr><td class="py-1 text-slate-500">Date</td><td class="py-1"><?= h($payment['payment_date']) ?></td></tr>
            <tr><td class="py-1 text-slate-500">Student Name</td><td class="py-1 font-medium"><?= h($payment['student_full_name']) ?></td></tr>
            <tr><td class="py-1 text-slate-500">Admission No.</td><td class="py-1"><?= h((string) ($payment['admission_number'] ?? '—')) ?></td></tr>
            <tr><td class="py-1 text-slate-500">Class</td><td class="py-1"><?= h((string) ($payment['class_name'] ?? '—')) ?></td></tr>
            <tr><td class="py-1 text-slate-500">Payment Category</td><td class="py-1"><?= h($payment['fee_category_name']) ?></td></tr>
            <tr><td class="py-1 text-slate-500">Payment Method</td><td class="py-1"><?= h($payment['payment_method_name']) ?></td></tr>
            <?php if (!empty($payment['reference_number'])): ?>
            <tr><td class="py-1 text-slate-500">Reference No.</td><td class="py-1"><?= h((string) $payment['reference_number']) ?></td></tr>
            <?php endif; ?>
        </table>

        <div class="border-t-2 border-b-2 border-slate-800 py-3 flex justify-between items-center mb-6">
            <span class="font-semibold">Amount Paid</span>
            <span class="text-xl font-bold">RWF <?= number_format($payment['amount'], 2) ?></span>
        </div>

        <?php if ($payment['status'] !== 'completed'): ?>
            <div class="text-center text-red-600 font-semibold mb-4">** THIS PAYMENT HAS BEEN <?= h(strtoupper($payment['status'])) ?> **</div>
        <?php endif; ?>

        <div class="flex justify-between text-sm mt-10">
            <div>Accountant: <?= h((string) ($accountant['full_name'] ?? '')) ?></div>
            <div>Signature: ____________________</div>
        </div>
    </div>
</body>
</html>
