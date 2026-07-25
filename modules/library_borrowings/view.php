<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/library_borrowing_service.php';
require_once __DIR__ . '/../../app/services/library_return_service.php';
require_once __DIR__ . '/../../app/services/library_fine_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'library.view', false);

$id = (int) ($_GET['id'] ?? 0);
$borrowing = get_book_borrowing($conn, $id);
if ($borrowing === null) {
    redirect_to('/School/modules/library_borrowings/index.php');
}

$return = get_book_return_for_borrowing($conn, $id);
$fines = get_library_fines($conn, ['borrowing_id' => $id], 1, 50)['items'];

$statusBadge = ['borrowed' => 'bg-blue-100 text-blue-700', 'returned' => 'bg-green-100 text-green-700', 'overdue' => 'bg-red-100 text-red-700', 'lost' => 'bg-slate-100 text-slate-600'];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Borrowing ' . $borrowing['borrow_number'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Borrowing Details</h1>
                <a href="/School/modules/library_borrowings/index.php" class="text-blue-700 hover:underline text-sm">Back to Borrowing History</a>
            </div>

            <div class="bg-white shadow rounded-xl p-6 mb-4">
                <div class="flex items-center justify-between mb-4">
                    <div class="font-mono text-sm text-slate-500"><?= h($borrowing['borrow_number']) ?></div>
                    <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$borrowing['status']] ?? '') ?>"><?= h(ucfirst($borrowing['status'])) ?></span>
                </div>

                <dl class="grid grid-cols-2 gap-4 text-sm">
                    <div><dt class="text-slate-500">Book</dt><dd class="font-medium text-slate-800"><a href="/School/modules/books/view.php?id=<?= (int) $borrowing['book_id'] ?>" class="text-blue-700 hover:underline"><?= h($borrowing['book_title']) ?></a></dd></div>
                    <div><dt class="text-slate-500">Book Code</dt><dd class="font-medium text-slate-800 font-mono"><?= h($borrowing['book_code']) ?></dd></div>
                    <div><dt class="text-slate-500">Borrower</dt><dd class="font-medium text-slate-800"><?= h($borrowing['borrower_name']) ?></dd></div>
                    <div><dt class="text-slate-500">Class</dt><dd class="font-medium text-slate-800"><?= h((string) ($borrowing['class_name'] ?? '—')) ?></dd></div>
                    <div><dt class="text-slate-500">Borrow Date</dt><dd class="font-medium text-slate-800"><?= h($borrowing['borrow_date']) ?></dd></div>
                    <div><dt class="text-slate-500">Due Date</dt><dd class="font-medium <?= $borrowing['is_overdue_now'] ? 'text-red-700' : 'text-slate-800' ?>"><?= h($borrowing['due_date']) ?><?= $borrowing['is_overdue_now'] ? ' (' . $borrowing['days_overdue_now'] . ' day(s) late)' : '' ?></dd></div>
                    <div><dt class="text-slate-500">Librarian</dt><dd class="font-medium text-slate-800"><?= h((string) ($borrowing['librarian_name'] ?? '—')) ?></dd></div>
                    <div class="col-span-2"><dt class="text-slate-500">Notes</dt><dd class="font-medium text-slate-800"><?= h((string) ($borrowing['notes'] ?? '—')) ?></dd></div>
                </dl>

                <?php if (in_array($borrowing['status'], ['borrowed', 'overdue'], true) && user_has_permission($conn, $userId, 'library.return.create')): ?>
                    <a href="/School/modules/library_returns/collect.php?borrowing_id=<?= (int) $id ?>" class="inline-block mt-4 bg-green-700 hover:bg-green-600 text-white rounded-lg px-4 py-2 text-sm font-medium">Return This Book</a>
                <?php endif; ?>
            </div>

            <?php if ($return !== null): ?>
            <div class="bg-white shadow rounded-xl p-6 mb-4">
                <h2 class="text-sm font-semibold text-slate-700 mb-3">Return Details</h2>
                <dl class="grid grid-cols-2 gap-4 text-sm">
                    <div><dt class="text-slate-500">Return Date</dt><dd class="font-medium text-slate-800"><?= h($return['return_date']) ?></dd></div>
                    <div><dt class="text-slate-500">Days Borrowed</dt><dd class="font-medium text-slate-800"><?= (int) $return['days_borrowed'] ?></dd></div>
                    <div><dt class="text-slate-500">Late Days</dt><dd class="font-medium <?= $return['late_days'] > 0 ? 'text-red-700' : 'text-slate-800' ?>"><?= (int) $return['late_days'] ?></dd></div>
                    <div><dt class="text-slate-500">Condition</dt><dd class="font-medium text-slate-800"><?= h(ucfirst($return['condition_status'])) ?></dd></div>
                    <div><dt class="text-slate-500">Received By</dt><dd class="font-medium text-slate-800"><?= h((string) ($return['received_by_name'] ?? '—')) ?></dd></div>
                    <div class="col-span-2"><dt class="text-slate-500">Notes</dt><dd class="font-medium text-slate-800"><?= h((string) ($return['notes'] ?? '—')) ?></dd></div>
                </dl>
            </div>
            <?php endif; ?>

            <?php if (!empty($fines)): ?>
            <div class="bg-white shadow rounded-xl overflow-hidden">
                <h2 class="text-sm font-semibold text-slate-700 px-4 pt-4">Fines</h2>
                <table class="w-full text-sm mt-2">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Fine No.</th><th class="px-4 py-3">Reason</th><th class="px-4 py-3">Amount</th><th class="px-4 py-3">Status</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($fines as $f): ?>
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs text-slate-500"><a href="/School/modules/library_fines/view.php?id=<?= (int) $f['id'] ?>" class="text-blue-700 hover:underline"><?= h($f['fine_number']) ?></a></td>
                                <td class="px-4 py-3 text-slate-600"><?= h(ucwords(str_replace('_', ' ', $f['reason']))) ?></td>
                                <td class="px-4 py-3 text-slate-700">RWF <?= number_format($f['amount'], 2) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h(ucfirst($f['status'])) ?></td>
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
