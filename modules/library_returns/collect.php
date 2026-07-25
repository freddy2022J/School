<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/library_return_service.php';
require_once __DIR__ . '/../../app/services/library_settings_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'library.return.create', false);

$error = '';
$search = trim((string) ($_GET['search'] ?? ''));
$searchResults = $search !== '' ? search_active_borrowings($conn, $search) : [];

$borrowingId = (int) ($_GET['borrowing_id'] ?? 0);
$borrowing = $borrowingId > 0 ? get_book_borrowing($conn, $borrowingId) : null;
if ($borrowing !== null && !in_array($borrowing['status'], ['borrowed', 'overdue'], true)) {
    $borrowing = null;
}

$settings = get_library_settings($conn);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $postBorrowingId = (int) ($_POST['borrowing_id'] ?? 0);
        $result = process_book_return($conn, $userId, $postBorrowingId, $_POST);

        if (!empty($result['success'])) {
            redirect_to('/School/modules/library_borrowings/view.php?id=' . $postBorrowingId);
        }

        $error = (string) ($result['message'] ?? 'Unable to process return.');
    }
}

$today = date('Y-m-d');
$daysBorrowedPreview = $borrowing ? max(0, (int) ((strtotime($today) - strtotime($borrowing['borrow_date'])) / 86400)) : 0;
$lateDaysPreview = $borrowing ? max(0, (int) ((strtotime($today) - strtotime($borrowing['due_date'])) / 86400)) : 0;
$lateFeePreview = $lateDaysPreview * $settings['fine_per_late_day'];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Return Book';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Return Book</h1>
                <a href="/School/modules/library_borrowings/index.php" class="text-blue-700 hover:underline text-sm">Borrowing History</a>
            </div>

            <?php if ($error !== ''): ?>
                <div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div>
            <?php endif; ?>

            <?php if ($borrowing === null): ?>
                <div class="bg-white shadow rounded-xl p-6">
                    <h2 class="text-sm font-semibold text-slate-700 mb-4">Find Active Loan</h2>
                    <form method="get" class="flex gap-2 mb-4">
                        <input type="text" name="search" value="<?= h($search) ?>" placeholder="Borrow number, book code, or borrower name..." class="flex-1 rounded-lg border-slate-300 text-sm">
                        <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Search</button>
                    </form>
                    <?php if (!empty($searchResults)): ?>
                        <table class="w-full text-sm">
                            <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-3 py-2">Borrow No.</th><th class="px-3 py-2">Book</th><th class="px-3 py-2">Borrower</th><th class="px-3 py-2">Due</th><th class="px-3 py-2"></th></tr></thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach ($searchResults as $b): ?>
                                    <tr>
                                        <td class="px-3 py-2 font-mono text-xs text-slate-500"><?= h($b['borrow_number']) ?></td>
                                        <td class="px-3 py-2 font-medium text-slate-800"><?= h($b['book_title']) ?></td>
                                        <td class="px-3 py-2 text-slate-600"><?= h($b['borrower_name']) ?></td>
                                        <td class="px-3 py-2 <?= $b['is_overdue_now'] ? 'text-red-600 font-medium' : 'text-slate-500' ?>"><?= h($b['due_date']) ?></td>
                                        <td class="px-3 py-2 text-right"><a href="?borrowing_id=<?= (int) $b['id'] ?>" class="text-blue-700 hover:underline text-xs">Select</a></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php elseif ($search !== ''): ?>
                        <p class="text-sm text-slate-400">No matching active loans found.</p>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="bg-white shadow rounded-xl p-6 mb-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <div class="font-semibold text-slate-800"><?= h($borrowing['book_title']) ?></div>
                            <div class="text-xs text-slate-500"><?= h($borrowing['book_code']) ?> &middot; Borrowed by <?= h($borrowing['borrower_name']) ?></div>
                        </div>
                        <a href="/School/modules/library_returns/collect.php" class="text-xs text-blue-700 hover:underline">Change</a>
                    </div>
                    <div class="grid grid-cols-3 gap-3 mt-3 text-center text-sm">
                        <div><div class="font-semibold text-slate-800"><?= $daysBorrowedPreview ?></div><div class="text-xs text-slate-400">Days borrowed</div></div>
                        <div><div class="font-semibold <?= $lateDaysPreview > 0 ? 'text-red-700' : 'text-slate-800' ?>"><?= $lateDaysPreview ?></div><div class="text-xs text-slate-400">Late days</div></div>
                        <div><div class="font-semibold <?= $lateFeePreview > 0 ? 'text-red-700' : 'text-slate-800' ?>">RWF <?= number_format($lateFeePreview, 2) ?></div><div class="text-xs text-slate-400">Estimated late fee</div></div>
                    </div>
                </div>

                <form method="post" class="bg-white shadow rounded-xl p-6" id="returnForm">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="borrowing_id" value="<?= (int) $borrowing['id'] ?>">

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Book Condition *</label>
                            <select name="condition_status" id="conditionSelect" required class="mt-1 w-full rounded-lg border-slate-300" onchange="toggleFineField()">
                                <?php foreach (BOOK_CONDITIONS as $c): ?>
                                    <option value="<?= h($c) ?>" <?= $c === 'good' ? 'selected' : '' ?>><?= h(ucfirst($c)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div id="fineAmountField" class="hidden">
                            <label class="block text-sm font-medium text-slate-700">Fine Amount (RWF)</label>
                            <input type="number" step="0.01" name="fine_amount" id="fineAmountInput" min="0" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-slate-700">Return Notes</label>
                            <textarea name="notes" rows="2" class="mt-1 w-full rounded-lg border-slate-300"></textarea>
                        </div>
                    </div>

                    <div class="flex justify-end pt-4 mt-4 border-t border-slate-100">
                        <button class="bg-green-700 hover:bg-green-600 text-white rounded-lg px-5 py-2.5 font-medium">Process Return</button>
                    </div>
                </form>
                <script>
                function toggleFineField() {
                    var val = document.getElementById('conditionSelect').value;
                    var show = val === 'damaged' || val === 'lost';
                    document.getElementById('fineAmountField').classList.toggle('hidden', !show);
                    if (show) {
                        document.getElementById('fineAmountInput').value = val === 'lost' ? '<?= (float) $settings['lost_book_default_cost'] ?>' : '<?= (float) $settings['damaged_book_default_cost'] ?>';
                    }
                }
                </script>
            <?php endif; ?>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
