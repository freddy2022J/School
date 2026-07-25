<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/library_borrowing_service.php';
require_once __DIR__ . '/../../app/services/library_fine_service.php';
require_once __DIR__ . '/../../app/services/portal_account_service.php';
require_once __DIR__ . '/../../app/services/student_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'library.portal.view', false);

$children = get_portal_children_for_user($conn, $userId);
$menuItems = build_sidebar_menu($conn, $userId);

if (empty($children)) {
    $pageTitle = "My Children's Library Records";
    require __DIR__ . '/../../app/includes/header.php';
    require __DIR__ . '/../../app/includes/navbar.php';
    ?>
    <div class="flex min-h-screen">
        <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>
        <main class="flex-1 p-6">
            <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-6 text-center text-slate-400">
                No students are linked to your account yet. Contact your school administrator.
            </div>
        </main>
    </div>
    <?php require __DIR__ . '/../../app/includes/footer.php'; ?>
    <?php
    exit;
}

$requestedId = (int) ($_GET['student_id'] ?? 0);
$studentId = null;
foreach ($children as $child) {
    if ($child['student_id'] === $requestedId) {
        $studentId = $requestedId;
        break;
    }
}
if ($studentId === null) {
    $studentId = $children[0]['student_id'];
}

$student = get_student($conn, $studentId);
$borrowings = get_borrowings_for_student($conn, $studentId, 30);
$fines = get_fines_for_student($conn, $studentId, 30);

$statusBadge = ['borrowed' => 'bg-blue-100 text-blue-700', 'returned' => 'bg-green-100 text-green-700', 'overdue' => 'bg-red-100 text-red-700', 'lost' => 'bg-slate-100 text-slate-600'];
$fineBadge = ['pending' => 'bg-amber-100 text-amber-700', 'paid' => 'bg-green-100 text-green-700', 'waived' => 'bg-violet-100 text-violet-700', 'cancelled' => 'bg-slate-100 text-slate-400'];

$pageTitle = "My Children's Library Records";
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <h1 class="text-xl font-bold text-slate-800 mb-4">My Children's Library Records</h1>

        <div class="flex flex-wrap gap-2 mb-4">
            <?php foreach ($children as $child): ?>
                <a href="?student_id=<?= $child['student_id'] ?>"
                   class="flex items-center gap-2 px-3 py-2 rounded-lg border text-sm <?= $studentId === $child['student_id'] ? 'bg-blue-800 text-white border-blue-800' : 'bg-white text-slate-600 border-slate-300 hover:bg-slate-50' ?>">
                    <?php if (!empty($child['photo_path'])): ?>
                        <img src="/School/modules/students/photo_view.php?id=<?= $child['student_id'] ?>" class="h-6 w-6 rounded-full object-cover" alt="">
                    <?php endif; ?>
                    <?= h($child['full_name']) ?>
                </a>
            <?php endforeach; ?>
        </div>

        <p class="text-sm text-slate-500 mb-4"><?= h($student['full_name']) ?> &middot; <?= h((string) ($student['class_name'] ?? '—')) ?></p>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
            <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-5"><div class="text-sm text-slate-500">Books Borrowed</div><div class="mt-2 text-2xl font-semibold text-slate-800"><?= count($borrowings) ?></div></div>
            <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-5"><div class="text-sm text-slate-500">Currently Out</div><div class="mt-2 text-2xl font-semibold text-blue-700"><?= count(array_filter($borrowings, fn ($b) => in_array($b['status'], ['borrowed', 'overdue'], true))) ?></div></div>
            <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-5"><div class="text-sm text-slate-500">Outstanding Fines</div><div class="mt-2 text-2xl font-semibold text-red-700">RWF <?= number_format(array_sum(array_map(fn ($f) => $f['status'] === 'pending' ? $f['amount'] : 0, $fines)), 2) ?></div></div>
        </div>

        <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl overflow-hidden mb-6">
            <h2 class="text-sm font-semibold text-slate-700 px-4 pt-4">Borrowed Books</h2>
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

        <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl overflow-hidden">
            <h2 class="text-sm font-semibold text-slate-700 px-4 pt-4">Fines</h2>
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
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
