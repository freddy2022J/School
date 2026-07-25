<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/library_borrowing_service.php';
require_once __DIR__ . '/../../app/services/library_settings_service.php';
require_once __DIR__ . '/../../app/services/book_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'library.borrow.create', false);

$error = '';

$borrowerType = (string) ($_GET['borrower_type'] ?? '');
$borrowerId = (int) ($_GET['borrower_id'] ?? 0);
$borrowerSearch = trim((string) ($_GET['borrower_search'] ?? ''));
$borrowerResults = $borrowerSearch !== '' ? search_borrowers($conn, $borrowerSearch) : [];

$bookSearch = trim((string) ($_GET['book_search'] ?? ''));
$bookId = (int) ($_GET['book_id'] ?? 0);
$bookResults = $bookSearch !== '' ? get_books($conn, ['search' => $bookSearch], 1, 15)['items'] : [];

$settings = get_library_settings($conn);

$student = null;
$staff = null;
$activeCount = 0;
$outstandingFines = 0.0;
$maxBooks = 0;
$history = [];

if (in_array($borrowerType, BORROWER_TYPES, true) && $borrowerId > 0) {
    if ($borrowerType === 'student') {
        $student = get_student($conn, $borrowerId);
        $maxBooks = $settings['max_books_student'];
        $activeCount = get_active_borrowing_count($conn, $borrowerId, null);
        $outstandingFines = get_outstanding_fine_total($conn, $borrowerId, null);
        $history = get_borrowings_for_student($conn, $borrowerId, 5);
    } else {
        $staff = get_user_full($conn, $borrowerId);
        $maxBooks = $settings['max_books_teacher'];
        $activeCount = get_active_borrowing_count($conn, null, $borrowerId);
        $outstandingFines = get_outstanding_fine_total($conn, null, $borrowerId);
        $history = get_borrowings_for_staff($conn, $borrowerId, 5);
    }
}

$book = $bookId > 0 ? get_book($conn, $bookId) : null;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = collect_book_borrowing($conn, $userId, $_POST);

        if (!empty($result['success'])) {
            redirect_to('/School/modules/library_borrowings/view.php?id=' . (int) $result['data']['id']);
        }

        $error = (string) ($result['message'] ?? 'Unable to record borrowing.');
        if (!empty($result['errors'])) {
            $error .= ' ' . implode(' ', $result['errors']);
        }
    }
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Borrow Book';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-3xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Borrow Book</h1>
                <a href="/School/modules/library_borrowings/index.php" class="text-blue-700 hover:underline text-sm">Borrowing History</a>
            </div>

            <?php if ($error !== ''): ?>
                <div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div>
            <?php endif; ?>

            <!-- Step 1: Borrower -->
            <div class="bg-white shadow rounded-xl p-6 mb-4">
                <h2 class="text-sm font-semibold text-slate-700 mb-4">1. Find Borrower</h2>
                <?php if ($student === null && $staff === null): ?>
                    <form method="get" class="flex gap-2 mb-4">
                        <input type="text" name="borrower_search" value="<?= h($borrowerSearch) ?>" placeholder="Admission number, staff number, or name..." class="flex-1 rounded-lg border-slate-300 text-sm">
                        <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Search</button>
                    </form>
                    <?php if (!empty($borrowerResults)): ?>
                        <table class="w-full text-sm">
                            <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-3 py-2">ID</th><th class="px-3 py-2">Name</th><th class="px-3 py-2">Type</th><th class="px-3 py-2">Detail</th><th class="px-3 py-2"></th></tr></thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach ($borrowerResults as $r): ?>
                                    <tr class="<?= !$r['is_active'] ? 'opacity-50' : '' ?>">
                                        <td class="px-3 py-2 font-mono text-xs text-slate-500"><?= h((string) ($r['identifier'] ?? '—')) ?></td>
                                        <td class="px-3 py-2 font-medium text-slate-800"><?= h($r['full_name']) ?></td>
                                        <td class="px-3 py-2 text-slate-600"><?= h(ucfirst($r['borrower_type'])) ?></td>
                                        <td class="px-3 py-2 text-slate-500"><?= h((string) ($r['detail'] ?? '—')) ?></td>
                                        <td class="px-3 py-2 text-right">
                                            <?php if ($r['is_active']): ?>
                                                <a href="?borrower_type=<?= h($r['borrower_type']) ?>&borrower_id=<?= (int) $r['id'] ?>" class="text-blue-700 hover:underline text-xs">Select</a>
                                            <?php else: ?>
                                                <span class="text-xs text-red-500">Inactive</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php elseif ($borrowerSearch !== ''): ?>
                        <p class="text-sm text-slate-400">No matching students or staff found.</p>
                    <?php endif; ?>
                <?php else: ?>
                    <?php $borrowerName = $student ? $student['full_name'] : $staff['full_name']; ?>
                    <div class="rounded-lg border border-slate-200 p-4">
                        <div class="flex items-center justify-between">
                            <div>
                                <div class="font-semibold text-slate-800"><?= h($borrowerName) ?></div>
                                <div class="text-xs text-slate-500">
                                    <?= $student ? h((string) ($student['admission_number'] ?? '—')) . ' &middot; ' . h((string) ($student['class_name'] ?? '—')) : 'Staff' ?>
                                </div>
                            </div>
                            <a href="/School/modules/library_borrowings/collect.php" class="text-xs text-blue-700 hover:underline">Change</a>
                        </div>
                        <div class="grid grid-cols-3 gap-3 mt-3 text-center text-sm">
                            <div><div class="font-semibold text-slate-800"><?= $activeCount ?>/<?= $maxBooks ?></div><div class="text-xs text-slate-400">Books out</div></div>
                            <div><div class="font-semibold <?= $outstandingFines > 0 ? 'text-red-700' : 'text-slate-800' ?>">RWF <?= number_format($outstandingFines, 2) ?></div><div class="text-xs text-slate-400">Outstanding fines</div></div>
                            <div><div class="font-semibold text-slate-800"><?= count($history) ?></div><div class="text-xs text-slate-400">Recent loans</div></div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($student !== null || $staff !== null): ?>
            <!-- Step 2: Book -->
            <div class="bg-white shadow rounded-xl p-6 mb-4">
                <h2 class="text-sm font-semibold text-slate-700 mb-4">2. Find Book</h2>
                <?php if ($book === null): ?>
                    <form method="get" class="flex gap-2 mb-4">
                        <input type="hidden" name="borrower_type" value="<?= h($borrowerType) ?>">
                        <input type="hidden" name="borrower_id" value="<?= (int) $borrowerId ?>">
                        <input type="text" name="book_search" value="<?= h($bookSearch) ?>" placeholder="Title, book code, ISBN, author..." class="flex-1 rounded-lg border-slate-300 text-sm">
                        <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Search</button>
                    </form>
                    <?php if (!empty($bookResults)): ?>
                        <table class="w-full text-sm">
                            <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-3 py-2">Title</th><th class="px-3 py-2">Code</th><th class="px-3 py-2">Available</th><th class="px-3 py-2"></th></tr></thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach ($bookResults as $b): ?>
                                    <tr>
                                        <td class="px-3 py-2 font-medium text-slate-800"><?= h($b['title']) ?></td>
                                        <td class="px-3 py-2 font-mono text-xs text-slate-500"><?= h($b['book_code']) ?></td>
                                        <td class="px-3 py-2 <?= $b['copies']['available'] > 0 ? 'text-green-700' : 'text-red-600' ?>"><?= (int) $b['copies']['available'] ?></td>
                                        <td class="px-3 py-2 text-right">
                                            <?php if ($b['copies']['available'] > 0): ?>
                                                <a href="?borrower_type=<?= h($borrowerType) ?>&borrower_id=<?= (int) $borrowerId ?>&book_id=<?= (int) $b['id'] ?>" class="text-blue-700 hover:underline text-xs">Select</a>
                                            <?php else: ?>
                                                <span class="text-xs text-red-500">None available</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php elseif ($bookSearch !== ''): ?>
                        <p class="text-sm text-slate-400">No matching books found.</p>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="rounded-lg border border-slate-200 p-4 flex items-center justify-between">
                        <div>
                            <div class="font-semibold text-slate-800"><?= h($book['title']) ?></div>
                            <div class="text-xs text-slate-500"><?= h($book['book_code']) ?> &middot; <?= (int) $book['copies']['available'] ?> available</div>
                        </div>
                        <a href="?borrower_type=<?= h($borrowerType) ?>&borrower_id=<?= (int) $borrowerId ?>" class="text-xs text-blue-700 hover:underline">Change</a>
                    </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if (($student !== null || $staff !== null) && $book !== null): ?>
            <!-- Step 3: Confirm -->
            <form method="post" class="bg-white shadow rounded-xl p-6">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="borrower_type" value="<?= h($borrowerType) ?>">
                <input type="hidden" name="borrower_id" value="<?= (int) $borrowerId ?>">
                <input type="hidden" name="book_id" value="<?= (int) $book['id'] ?>">

                <h2 class="text-sm font-semibold text-slate-700 mb-4">3. Confirm Borrowing</h2>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Borrow Period (days)</label>
                        <input type="number" name="borrow_period_days" min="1" value="<?= (int) $settings['borrow_period_days'] ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        <p class="text-xs text-slate-400 mt-1">Due date: <?= h(date('Y-m-d', strtotime('+' . $settings['borrow_period_days'] . ' days'))) ?> (default)</p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Notes</label>
                        <input name="notes" maxlength="500" class="mt-1 w-full rounded-lg border-slate-300">
                    </div>
                </div>

                <div class="flex justify-end pt-4 mt-4 border-t border-slate-100">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-5 py-2.5 font-medium">Record Borrowing</button>
                </div>
            </form>
            <?php endif; ?>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
