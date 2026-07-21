<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'academic.view', false);
$canManage = user_has_permission($conn, $userId, 'academic.manage');

$yearId = (int) ($_GET['year_id'] ?? ($_POST['academic_year_id'] ?? 0));
$year = $yearId > 0 ? get_academic_year($conn, $yearId) : null;

if ($year === null) {
    http_response_code(404);
    exit('Academic year not found.');
}

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!$canManage) {
        http_response_code(403);
        exit('Access denied.');
    }

    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'create') {
            $result = create_term(
                $conn,
                $userId,
                $yearId,
                (string) ($_POST['name'] ?? ''),
                (int) ($_POST['term_order'] ?? 0),
                (string) ($_POST['start_date'] ?? ''),
                (string) ($_POST['end_date'] ?? '')
            );
            $message = (string) ($result['message'] ?? '');
            if (empty($result['success'])) {
                $error = $message;
                $message = '';
            }
        } elseif ($action === 'set_current') {
            $result = set_current_term($conn, $userId, (int) ($_POST['term_id'] ?? 0));
            $message = (string) ($result['message'] ?? '');
            if (empty($result['success'])) {
                $error = $message;
                $message = '';
            }
        } elseif ($action === 'delete') {
            $result = delete_term($conn, $userId, (int) ($_POST['term_id'] ?? 0));
            $message = (string) ($result['message'] ?? '');
            if (empty($result['success'])) {
                $error = $message;
                $message = '';
            }
        }
    }
}

$terms = get_terms_for_year($conn, $yearId);
$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h(APP_NAME) ?> | Terms</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-100 min-h-screen">
<div class="flex min-h-screen">
    <aside class="w-64 bg-blue-900 text-white p-4 hidden md:block">
        <h2 class="text-xl font-bold mb-6">School SMS</h2>
        <nav class="space-y-2">
            <?php foreach ($menuItems as $item): ?>
                <a class="block rounded px-3 py-2 hover:bg-blue-800 transition" href="<?= h($item['path']) ?>">
                    <?= h($item['label']) ?>
                </a>
            <?php endforeach; ?>
            <a class="block rounded px-3 py-2 hover:bg-blue-800 transition" href="/School/modules/logout.php">Logout</a>
        </nav>
    </aside>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <div>
                <h1 class="text-2xl font-bold text-slate-800">Terms &mdash; <?= h($year['name']) ?></h1>
                <p class="text-sm text-slate-500"><?= h($year['start_date']) ?> to <?= h($year['end_date']) ?></p>
            </div>
            <a href="/School/modules/academic/years.php" class="text-blue-700 hover:underline text-sm">Back to Academic Years</a>
        </div>

        <?php if ($error !== ''): ?>
            <div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div>
        <?php endif; ?>
        <?php if ($message !== ''): ?>
            <div class="mb-4 rounded-lg bg-green-50 border border-green-200 text-green-700 px-4 py-3 text-sm"><?= h($message) ?></div>
        <?php endif; ?>

        <?php if ($canManage): ?>
        <div class="bg-white shadow rounded-xl p-6 mb-6">
            <h2 class="text-lg font-semibold text-slate-800 mb-4">Add Term</h2>
            <form method="post" class="grid grid-cols-1 md:grid-cols-5 gap-4 items-end">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="create">
                <input type="hidden" name="academic_year_id" value="<?= (int) $yearId ?>">
                <div>
                    <label class="block text-sm font-medium text-slate-700">Name</label>
                    <input name="name" required placeholder="Term 1" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Order</label>
                    <input type="number" name="term_order" min="1" max="12" required class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Start Date</label>
                    <input type="date" name="start_date" required class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">End Date</label>
                    <input type="date" name="end_date" required class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2.5 font-medium">Add</button>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 sticky top-0">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">#</th>
                        <th class="px-4 py-3">Name</th>
                        <th class="px-4 py-3">Start</th>
                        <th class="px-4 py-3">End</th>
                        <th class="px-4 py-3">Status</th>
                        <?php if ($canManage): ?><th class="px-4 py-3">Actions</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($terms)): ?>
                        <tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">No terms yet for this year.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($terms as $term): ?>
                        <tr>
                            <td class="px-4 py-3"><?= (int) $term['term_order'] ?></td>
                            <td class="px-4 py-3 font-medium text-slate-800"><?= h($term['name']) ?></td>
                            <td class="px-4 py-3"><?= h($term['start_date']) ?></td>
                            <td class="px-4 py-3"><?= h($term['end_date']) ?></td>
                            <td class="px-4 py-3">
                                <?php if ($term['is_current']): ?>
                                    <span class="inline-block px-2 py-0.5 rounded-full bg-green-100 text-green-700 text-xs font-medium">Current</span>
                                <?php else: ?>
                                    <span class="inline-block px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 text-xs font-medium">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <?php if ($canManage): ?>
                            <td class="px-4 py-3 space-x-2 whitespace-nowrap">
                                <?php if (!$term['is_current']): ?>
                                <form method="post" class="inline">
                                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                    <input type="hidden" name="action" value="set_current">
                                    <input type="hidden" name="term_id" value="<?= (int) $term['id'] ?>">
                                    <button class="text-xs text-blue-700 hover:underline">Set Current</button>
                                </form>
                                <?php endif; ?>
                                <form method="post" class="inline" onsubmit="return confirm('Delete this term?');">
                                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="term_id" value="<?= (int) $term['id'] ?>">
                                    <button class="text-xs text-red-600 hover:underline">Delete</button>
                                </form>
                            </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
</body>
</html>
