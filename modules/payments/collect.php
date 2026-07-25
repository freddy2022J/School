<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/payment_service.php';
require_once __DIR__ . '/../../app/services/academic_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'payment.create', false);

$error = '';
$message = '';
$currentTerm = get_current_term($conn);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = collect_payment($conn, $userId, $_POST);

        if (!empty($result['success'])) {
            redirect_to('/School/modules/payments/receipt.php?id=' . (int) $result['data']['id'] . '&collected=1');
        }

        $error = (string) ($result['message'] ?? 'Unable to record payment.');
    }
}

$search = trim((string) ($_GET['search'] ?? ''));
$studentId = (int) ($_GET['student_id'] ?? 0);
$searchResults = $search !== '' && $studentId === 0 ? search_students_for_payment($conn, $search) : [];

$student = null;
$balanceSummary = null;
$history = [];
$paymentMethods = get_payment_methods($conn);

if ($studentId > 0 && $currentTerm !== null) {
    $student = get_student($conn, $studentId);
    if ($student !== null) {
        ensure_student_fees_for_term($conn, $userId, $studentId, (int) $currentTerm['id']);
        $balanceSummary = get_student_balance_summary($conn, $studentId, (int) $currentTerm['id']);
        $history = get_payment_history_for_student($conn, $studentId, 10);
    }
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Collect Payment';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-4xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Collect Payment</h1>
                <a href="/School/modules/payments/index.php" class="text-blue-700 hover:underline text-sm">Payment History</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <?php if ($currentTerm === null): ?>
                <div class="mb-4 rounded-lg bg-amber-50 border border-amber-200 text-amber-700 px-4 py-3 text-sm">No current academic term is set. Set one before collecting payments.</div>
            <?php endif; ?>

            <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 flex gap-3">
                <input type="text" name="search" value="<?= h($search) ?>" placeholder="Search by admission number, student name, or parent phone..." class="flex-1 rounded-lg border-slate-300 text-sm">
                <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Search</button>
            </form>

            <?php if (!empty($searchResults)): ?>
                <div class="bg-white shadow rounded-xl overflow-hidden mb-4">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50"><tr class="text-left text-slate-600">
                            <th class="px-4 py-3">Admission No.</th><th class="px-4 py-3">Name</th><th class="px-4 py-3">Class</th><th class="px-4 py-3"></th>
                        </tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($searchResults as $s): ?>
                                <tr>
                                    <td class="px-4 py-3 font-mono text-xs text-slate-500"><?= h((string) ($s['admission_number'] ?? $s['student_code'])) ?></td>
                                    <td class="px-4 py-3 font-medium text-slate-800"><?= h($s['full_name']) ?></td>
                                    <td class="px-4 py-3 text-slate-600"><?= h((string) ($s['class_name'] ?? '—')) ?></td>
                                    <td class="px-4 py-3 text-right"><a href="?student_id=<?= (int) $s['id'] ?>" class="text-blue-700 hover:underline text-xs">Select</a></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php elseif ($search !== '' && $studentId === 0): ?>
                <div class="mb-4 rounded-lg bg-slate-50 border border-slate-200 text-slate-500 px-4 py-3 text-sm">No matching students found.</div>
            <?php endif; ?>

            <?php if ($student !== null && $balanceSummary !== null): ?>
                <div class="bg-white shadow rounded-xl p-6 mb-4">
                    <div class="flex items-center justify-between flex-wrap gap-2 mb-4">
                        <div>
                            <h2 class="text-lg font-bold text-slate-800"><?= h($student['full_name']) ?></h2>
                            <p class="text-sm text-slate-500"><?= h((string) ($student['admission_number'] ?? $student['student_code'])) ?> &middot; <?= h((string) ($student['class_name'] ?? '—')) ?> &middot; <?= h($currentTerm['name']) ?></p>
                        </div>
                        <a href="/School/modules/payments/collect.php" class="text-xs text-slate-500 hover:underline">Search another student</a>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
                        <div class="rounded-lg bg-slate-50 p-4">
                            <div class="text-xs text-slate-500">Total Required Fees</div>
                            <div class="text-xl font-semibold text-slate-800 mt-1">RWF <?= number_format($balanceSummary['total_required'], 2) ?></div>
                        </div>
                        <div class="rounded-lg bg-green-50 p-4">
                            <div class="text-xs text-green-700">Amount Paid</div>
                            <div class="text-xl font-semibold text-green-700 mt-1">RWF <?= number_format($balanceSummary['total_paid'], 2) ?></div>
                        </div>
                        <div class="rounded-lg <?= $balanceSummary['balance'] > 0 ? 'bg-red-50' : 'bg-slate-50' ?> p-4">
                            <div class="text-xs <?= $balanceSummary['balance'] > 0 ? 'text-red-700' : 'text-slate-500' ?>">Balance</div>
                            <div class="text-xl font-semibold <?= $balanceSummary['balance'] > 0 ? 'text-red-700' : 'text-slate-800' ?> mt-1">RWF <?= number_format($balanceSummary['balance'], 2) ?></div>
                        </div>
                    </div>

                    <?php if (empty($balanceSummary['fees'])): ?>
                        <p class="text-sm text-slate-400 mb-4">No fee lines exist for this student/term yet. Ask an accountant to add a fee structure for this class and term.</p>
                    <?php else: ?>
                    <form method="post" class="grid grid-cols-1 md:grid-cols-2 gap-4 border-t border-slate-100 pt-4">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="student_id" value="<?= (int) $student['id'] ?>">

                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-slate-700">Fee Category *</label>
                            <select name="student_fee_id" required class="mt-1 w-full rounded-lg border-slate-300" id="feeSelect">
                                <option value="">Select</option>
                                <?php foreach ($balanceSummary['fees'] as $fee): ?>
                                    <option value="<?= (int) $fee['id'] ?>" data-balance="<?= h((string) $fee['balance']) ?>" <?= $fee['balance'] <= 0 ? 'disabled' : '' ?>>
                                        <?= h($fee['fee_category_name']) ?> &mdash; balance RWF <?= number_format($fee['balance'], 2) ?><?= $fee['balance'] <= 0 ? ' (fully paid)' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-slate-700">Amount (RWF) *</label>
                            <input type="number" step="0.01" min="0.01" name="amount" id="amountInput" required class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Payment Date *</label>
                            <input type="date" name="payment_date" required value="<?= h(date('Y-m-d')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Payment Method *</label>
                            <select name="payment_method_id" required class="mt-1 w-full rounded-lg border-slate-300">
                                <option value="">Select</option>
                                <?php foreach ($paymentMethods as $pm): ?>
                                    <option value="<?= (int) $pm['id'] ?>"><?= h($pm['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Reference Number</label>
                            <input name="reference_number" maxlength="100" class="mt-1 w-full rounded-lg border-slate-300" placeholder="Transaction/cheque ref.">
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-slate-700">Notes</label>
                            <textarea name="notes" rows="2" maxlength="255" class="mt-1 w-full rounded-lg border-slate-300"></textarea>
                        </div>
                        <div class="md:col-span-2 flex justify-end">
                            <button class="bg-green-700 hover:bg-green-600 text-white rounded-lg px-5 py-2.5 font-medium">Record Payment</button>
                        </div>
                    </form>
                    <script>
                        document.getElementById('feeSelect').addEventListener('change', function () {
                            var opt = this.options[this.selectedIndex];
                            var balance = opt.getAttribute('data-balance');
                            if (balance) { document.getElementById('amountInput').setAttribute('max', balance); }
                        });
                    </script>
                    <?php endif; ?>
                </div>

                <div class="bg-white shadow rounded-xl overflow-hidden">
                    <h2 class="text-sm font-semibold text-slate-700 px-4 pt-4">Recent Payment History</h2>
                    <table class="w-full text-sm mt-2">
                        <thead class="bg-slate-50"><tr class="text-left text-slate-600">
                            <th class="px-4 py-3">Receipt No.</th><th class="px-4 py-3">Category</th><th class="px-4 py-3">Amount</th><th class="px-4 py-3">Date</th><th class="px-4 py-3">Status</th><th class="px-4 py-3"></th>
                        </tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if (empty($history)): ?>
                                <tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">No payments recorded yet.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($history as $p): ?>
                                <tr>
                                    <td class="px-4 py-3 font-mono text-xs text-slate-500"><?= h($p['receipt_number']) ?></td>
                                    <td class="px-4 py-3 text-slate-600"><?= h($p['fee_category_name']) ?></td>
                                    <td class="px-4 py-3 font-medium text-slate-800">RWF <?= number_format($p['amount'], 2) ?></td>
                                    <td class="px-4 py-3 text-slate-500"><?= h($p['payment_date']) ?></td>
                                    <td class="px-4 py-3">
                                        <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= $p['status'] === 'completed' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' ?>"><?= h(ucfirst($p['status'])) ?></span>
                                    </td>
                                    <td class="px-4 py-3 text-right"><a href="/School/modules/payments/receipt.php?id=<?= (int) $p['id'] ?>" class="text-blue-700 hover:underline text-xs">Receipt</a></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
