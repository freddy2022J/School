<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/library_report_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'library.view', false);

$stats = get_library_dashboard_stats($conn);
$recentActivity = get_library_recent_activity($conn, 8);
$recentBorrowings = get_book_borrowings($conn, [], 1, 5)['items'];
$recentReturns = array_slice(get_return_report($conn, []), 0, 5);
$card = 'bg-white rounded-xl p-5 shadow-sm ring-1 ring-black/5';

$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Library Dashboard';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between flex-wrap gap-2 mb-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-800">Library Dashboard</h1>
                <p class="text-slate-500 text-sm mt-0.5">Overview of books, borrowing, and fines.</p>
            </div>
            <div class="flex items-center gap-3">
                <?php if (user_has_permission($conn, $userId, 'library.report.view')): ?>
                    <a href="/School/modules/library/reports.php" class="text-sm text-blue-700 hover:underline">View Full Reports</a>
                <?php endif; ?>
                <?php if (user_has_permission($conn, $userId, 'library.borrow.create')): ?>
                    <a href="/School/modules/library_borrowings/collect.php" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">+ Borrow Book</a>
                <?php endif; ?>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <div class="<?= $card ?>">
                <div class="text-sm text-slate-500">Total Books</div>
                <div class="mt-3 text-2xl font-semibold text-slate-800"><?= number_format($stats['total_books']) ?></div>
            </div>
            <div class="<?= $card ?>">
                <div class="text-sm text-slate-500">Available Books</div>
                <div class="mt-3 text-2xl font-semibold text-green-700"><?= number_format($stats['available_books']) ?></div>
            </div>
            <div class="<?= $card ?>">
                <div class="text-sm text-slate-500">Borrowed Books</div>
                <div class="mt-3 text-2xl font-semibold text-blue-700"><?= number_format($stats['borrowed_books']) ?></div>
            </div>
            <a href="/School/modules/library_borrowings/index.php?status=overdue" class="<?= $card ?> block hover:ring-2 hover:ring-red-200 transition">
                <div class="text-sm text-slate-500">Overdue Books</div>
                <div class="mt-3 text-2xl font-semibold <?= $stats['overdue_books'] > 0 ? 'text-red-700' : 'text-slate-800' ?>"><?= number_format($stats['overdue_books']) ?></div>
            </a>
            <div class="<?= $card ?>">
                <div class="text-sm text-slate-500">Returned Today</div>
                <div class="mt-3 text-2xl font-semibold text-slate-800"><?= number_format($stats['returned_today']) ?></div>
            </div>
            <a href="/School/modules/library_fines/index.php?status=pending" class="<?= $card ?> block hover:ring-2 hover:ring-amber-200 transition">
                <div class="text-sm text-slate-500">Pending Fines</div>
                <div class="mt-3 text-2xl font-semibold <?= $stats['pending_fines_count'] > 0 ? 'text-amber-700' : 'text-slate-800' ?>"><?= number_format($stats['pending_fines_count']) ?></div>
                <div class="text-xs text-slate-400 mt-0.5">RWF <?= number_format($stats['pending_fines_total'], 2) ?></div>
            </a>
            <div class="<?= $card ?>">
                <div class="text-sm text-slate-500">Collected Fines</div>
                <div class="mt-3 text-2xl font-semibold text-green-700">RWF <?= number_format($stats['collected_fines_total'], 2) ?></div>
            </div>
            <a href="/School/modules/library_inventory/index.php?inventory_status=low_stock" class="<?= $card ?> block hover:ring-2 hover:ring-amber-200 transition">
                <div class="text-sm text-slate-500">Low Stock Books</div>
                <div class="mt-3 text-2xl font-semibold <?= $stats['low_stock_books'] > 0 ? 'text-amber-700' : 'text-slate-800' ?>"><?= number_format($stats['low_stock_books']) ?></div>
            </a>
            <div class="<?= $card ?>">
                <div class="text-sm text-slate-500">Lost Books</div>
                <div class="mt-3 text-2xl font-semibold text-red-700"><?= number_format($stats['lost_books']) ?></div>
            </div>
            <div class="<?= $card ?>">
                <div class="text-sm text-slate-500">Damaged Books</div>
                <div class="mt-3 text-2xl font-semibold text-orange-700"><?= number_format($stats['damaged_books']) ?></div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <div class="<?= $card ?>">
                <h2 class="text-sm font-semibold text-slate-700 mb-4">Recent Borrowings</h2>
                <?php if (empty($recentBorrowings)): ?>
                    <p class="text-sm text-slate-400">No borrowings yet.</p>
                <?php else: ?>
                    <ul class="space-y-2">
                        <?php foreach ($recentBorrowings as $b): ?>
                            <li class="text-sm">
                                <a href="/School/modules/library_borrowings/view.php?id=<?= (int) $b['id'] ?>" class="font-medium text-slate-800 hover:underline"><?= h($b['book_title']) ?></a>
                                <span class="block text-xs text-slate-400"><?= h($b['borrower_name']) ?> &middot; <?= h($b['borrow_date']) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <div class="<?= $card ?>">
                <h2 class="text-sm font-semibold text-slate-700 mb-4">Recent Returns</h2>
                <?php if (empty($recentReturns)): ?>
                    <p class="text-sm text-slate-400">No returns yet.</p>
                <?php else: ?>
                    <ul class="space-y-2">
                        <?php foreach ($recentReturns as $r): ?>
                            <li class="text-sm">
                                <span class="font-medium text-slate-800"><?= h((string) $r['book_title']) ?></span>
                                <span class="block text-xs text-slate-400"><?= h((string) $r['borrower_name']) ?> &middot; <?= h((string) $r['return_date']) ?><?= $r['late_days'] > 0 ? ' (' . $r['late_days'] . 'd late)' : '' ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <div class="<?= $card ?>">
                <h2 class="text-sm font-semibold text-slate-700 mb-4">Recent Activity</h2>
                <?php if (empty($recentActivity)): ?>
                    <p class="text-sm text-slate-400">No activity recorded yet.</p>
                <?php else: ?>
                    <ul class="space-y-2 max-h-64 overflow-y-auto">
                        <?php foreach ($recentActivity as $entry): ?>
                            <li class="text-sm">
                                <span class="font-medium text-slate-800"><?= h((string) $entry['actor']) ?></span>
                                <span class="text-slate-500"> <?= h(strtolower(str_replace('_', ' ', $entry['action']))) ?></span>
                                <span class="block text-xs text-slate-400"><?= h(date('d M Y H:i', strtotime($entry['created_at']))) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
