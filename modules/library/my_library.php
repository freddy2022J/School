<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/library_borrowing_service.php';
require_once __DIR__ . '/../../app/services/library_fine_service.php';
require_once __DIR__ . '/../../app/services/book_service.php';
require_once __DIR__ . '/../../app/services/portal_account_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'library.portal.view', false);

$roleCode = get_user_role_code($conn, $userId);
$studentId = null;
$staffUserId = null;

if ($roleCode === 'student') {
    $studentId = get_portal_student_id_for_user($conn, $userId);
} else {
    $staffUserId = $userId;
}

$menuItems = build_sidebar_menu($conn, $userId);

if ($studentId === null && $staffUserId === null) {
    $pageTitle = 'My Library';
    require __DIR__ . '/../../app/includes/header.php';
    require __DIR__ . '/../../app/includes/navbar.php';
    ?>
    <div class="flex min-h-screen">
        <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>
        <main class="flex-1 p-6">
            <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-6 text-center text-slate-400">
                Your account is not yet linked to a student record. Contact your school administrator.
            </div>
        </main>
    </div>
    <?php require __DIR__ . '/../../app/includes/footer.php'; ?>
    <?php
    exit;
}

$borrowings = $studentId !== null ? get_borrowings_for_student($conn, $studentId, 30) : get_borrowings_for_staff($conn, $staffUserId, 30);
$fines = $studentId !== null ? get_fines_for_student($conn, $studentId, 30) : get_fines_for_staff($conn, $staffUserId, 30);
$availableBooks = get_books($conn, ['status' => 'active'], 1, 12)['items'];

$statusBadge = ['borrowed' => 'bg-blue-100 text-blue-700', 'returned' => 'bg-green-100 text-green-700', 'overdue' => 'bg-red-100 text-red-700', 'lost' => 'bg-slate-100 text-slate-600'];
$fineBadge = ['pending' => 'bg-amber-100 text-amber-700', 'paid' => 'bg-green-100 text-green-700', 'waived' => 'bg-violet-100 text-violet-700', 'cancelled' => 'bg-slate-100 text-slate-400'];

$pageTitle = 'My Library';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <h1 class="text-xl font-bold text-slate-800 mb-4">My Library</h1>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
            <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-5"><div class="text-sm text-slate-500">Books Borrowed</div><div class="mt-2 text-2xl font-semibold text-slate-800"><?= count($borrowings) ?></div></div>
            <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-5"><div class="text-sm text-slate-500">Currently Out</div><div class="mt-2 text-2xl font-semibold text-blue-700"><?= count(array_filter($borrowings, fn ($b) => in_array($b['status'], ['borrowed', 'overdue'], true))) ?></div></div>
            <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-5"><div class="text-sm text-slate-500">Outstanding Fines</div><div class="mt-2 text-2xl font-semibold text-red-700">RWF <?= number_format(array_sum(array_map(fn ($f) => $f['status'] === 'pending' ? $f['amount'] : 0, $fines)), 2) ?></div></div>
        </div>

        <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl overflow-hidden mb-6">
            <h2 class="text-sm font-semibold text-slate-700 px-4 pt-4">My Borrowing History</h2>
            <table class="w-full text-sm mt-2">
                <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Book</th><th class="px-4 py-3">Borrow Date</th><th class="px-4 py-3">Due Date</th><th class="px-4 py-3">Status</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($borrowings)): ?><tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">No borrowing history.</td></tr><?php endif; ?>
                    <?php foreach ($borrowings as $b): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800"><?= h($b['book_title']) ?></td>
                            <td class="px-4 py-3 text-slate-500"><?= h($b['borrow_date']) ?></td>
                            <td class="px-4 py-3 <?= $b['is_overdue_now'] ? 'text-red-600 font-medium' : 'text-slate-500' ?>"><?= h($b['due_date']) ?></td>
                            <td class="px-4 py-3"><span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$b['status']] ?? '') ?>"><?= h(ucfirst($b['status'])) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl overflow-hidden mb-6">
            <h2 class="text-sm font-semibold text-slate-700 px-4 pt-4">My Fines</h2>
            <table class="w-full text-sm mt-2">
                <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Book</th><th class="px-4 py-3">Reason</th><th class="px-4 py-3">Amount</th><th class="px-4 py-3">Status</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($fines)): ?><tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">No fines.</td></tr><?php endif; ?>
                    <?php foreach ($fines as $f): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800"><?= h($f['book_title']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h(ucwords(str_replace('_', ' ', $f['reason']))) ?></td>
                            <td class="px-4 py-3 text-slate-700">RWF <?= number_format($f['amount'], 2) ?></td>
                            <td class="px-4 py-3"><span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($fineBadge[$f['status']] ?? '') ?>"><?= h(ucfirst($f['status'])) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-5">
            <h2 class="text-sm font-semibold text-slate-700 mb-4">Available Books</h2>
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3">
                <?php foreach ($availableBooks as $book): ?>
                    <div class="rounded-lg border border-slate-200 p-3">
                        <?php if (!empty($book['cover_image_path'])): ?>
                            <img src="<?= h($book['cover_image_path']) ?>" class="h-24 w-full object-cover rounded mb-2" alt="">
                        <?php else: ?>
                            <div class="h-24 w-full rounded bg-slate-100 flex items-center justify-center text-2xl mb-2">📕</div>
                        <?php endif; ?>
                        <div class="text-sm font-medium text-slate-800 truncate"><?= h($book['title']) ?></div>
                        <div class="text-xs text-slate-400"><?= h((string) ($book['category_name'] ?? '')) ?></div>
                        <div class="text-xs <?= $book['copies']['available'] > 0 ? 'text-green-700' : 'text-red-500' ?> mt-1"><?= $book['copies']['available'] > 0 ? (int) $book['copies']['available'] . ' available' : 'Not available' ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
