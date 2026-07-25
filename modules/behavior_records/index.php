<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/behavior_record_service.php';
require_once __DIR__ . '/../../app/services/behavior_category_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'behavior.view', false);
$canCreate = user_has_permission($conn, $userId, 'behavior.create');

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!$canCreate) {
        http_response_code(403);
        exit('Access denied.');
    }
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = set_behavior_record_status($conn, $userId, (int) ($_POST['record_id'] ?? 0), 'revoked');
        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$filters = [
    'search' => (string) ($_GET['search'] ?? ''),
    'category_id' => (string) ($_GET['category_id'] ?? ''),
];

$page = max(1, (int) ($_GET['page'] ?? 1));
$result = get_behavior_records($conn, $filters, $page, 20);
$records = $result['items'];
$categories = get_behavior_categories($conn);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Behavior Records';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Behavior Records</h1>
            <?php if ($canCreate): ?>
                <a href="/School/modules/behavior_records/create.php" class="bg-green-700 hover:bg-green-600 text-white rounded-lg px-4 py-2 text-sm font-medium">+ Record Behavior</a>
            <?php endif; ?>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            <input type="text" name="search" placeholder="Admission no. or name..." value="<?= h($filters['search']) ?>" class="rounded-lg border-slate-300 text-sm lg:col-span-2">
            <select name="category_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All types</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int) $cat['id'] ?>" <?= $filters['category_id'] === (string) $cat['id'] ? 'selected' : '' ?>><?= h($cat['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="flex justify-end gap-2">
                <a href="/School/modules/behavior_records/index.php" class="text-sm text-slate-500 hover:underline self-center">Clear</a>
                <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
            </div>
        </form>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            <?php if (empty($records)): ?>
                <div class="bg-white shadow rounded-xl p-6 text-center text-slate-400 lg:col-span-3">No behavior records found.</div>
            <?php endif; ?>
            <?php foreach ($records as $rec): ?>
                <div class="bg-white shadow rounded-xl p-5">
                    <div class="flex items-center justify-between mb-2">
                        <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700"><?= h($rec['category_name']) ?></span>
                        <?php if ($rec['status'] === 'revoked'): ?><span class="text-xs text-red-500">Revoked</span><?php endif; ?>
                    </div>
                    <a href="/School/modules/behavior_records/view.php?id=<?= (int) $rec['id'] ?>" class="font-semibold text-slate-800 hover:underline"><?= h($rec['student_full_name']) ?></a>
                    <div class="text-xs text-slate-400 mb-2"><?= h((string) ($rec['admission_number'] ?? '')) ?> &middot; <?= h((string) ($rec['class_name'] ?? '—')) ?></div>
                    <?php if (!empty($rec['reward_name'])): ?><div class="text-sm text-slate-600 mb-1">Award: <?= h($rec['reward_name']) ?></div><?php endif; ?>
                    <p class="text-sm text-slate-500"><?= h((string) ($rec['description'] ?? '—')) ?></p>
                    <div class="text-xs text-slate-400 mt-2">By <?= h((string) ($rec['recorded_by_name'] ?? '—')) ?> &middot; <?= h(date('d M Y', strtotime($rec['created_at']))) ?></div>
                    <?php if ($canCreate && $rec['status'] === 'active'): ?>
                        <form method="post" class="mt-2" onsubmit="return confirm('Revoke this behavior record?');">
                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                            <input type="hidden" name="record_id" value="<?= (int) $rec['id'] ?>">
                            <button class="text-xs text-red-600 hover:underline">Revoke</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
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
