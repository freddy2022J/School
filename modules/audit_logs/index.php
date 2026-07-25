<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/audit_log_service.php';
require_once __DIR__ . '/../../app/services/user_management_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'system_logs.view', false);
$canExport = user_has_permission($conn, $userId, 'system_logs.export');

$filters = [
    'search' => (string) ($_GET['search'] ?? ''),
    'user_id' => (string) ($_GET['user_id'] ?? ''),
    'action' => (string) ($_GET['action'] ?? ''),
    'table_affected' => (string) ($_GET['table_affected'] ?? ''),
    'date_from' => (string) ($_GET['date_from'] ?? ''),
    'date_to' => (string) ($_GET['date_to'] ?? ''),
];

if ($canExport && ($_GET['export'] ?? '') === 'csv') {
    $rows = export_audit_logs_rows($conn, $filters);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="audit_logs.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Date', 'User', 'Action', 'Table', 'Record ID', 'IP Address']);
    foreach ($rows as $r) {
        fputcsv($out, [$r['created_at'], $r['actor_name'] ?? 'System', $r['action'], $r['table_affected'], $r['record_id'], $r['ip_address']]);
    }
    fclose($out);
    exit;
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$result = get_audit_logs($conn, $filters, $page, 25);
$logs = $result['items'];

$users = get_active_users_basic($conn);
$actions = get_distinct_audit_actions($conn);
$tables = get_distinct_audit_tables($conn);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'System Logs';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">System Logs</h1>
            <?php if ($canExport): ?>
                <a href="?<?= h(http_build_query(array_merge($filters, ['export' => 'csv']))) ?>" class="text-sm text-blue-700 hover:underline">Export CSV</a>
            <?php endif; ?>
        </div>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
            <input type="text" name="search" placeholder="Search action or table..." value="<?= h($filters['search']) ?>" class="rounded-lg border-slate-300 text-sm lg:col-span-2">
            <select name="user_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All users</option>
                <?php foreach ($users as $u): ?>
                    <option value="<?= (int) $u['id'] ?>" <?= $filters['user_id'] === (string) $u['id'] ? 'selected' : '' ?>><?= h($u['full_name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="action" class="rounded-lg border-slate-300 text-sm">
                <option value="">All actions</option>
                <?php foreach ($actions as $a): ?>
                    <option value="<?= h($a) ?>" <?= $filters['action'] === $a ? 'selected' : '' ?>><?= h(ucwords(strtolower(str_replace('_', ' ', $a)))) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="table_affected" class="rounded-lg border-slate-300 text-sm">
                <option value="">All tables</option>
                <?php foreach ($tables as $t): ?>
                    <option value="<?= h($t) ?>" <?= $filters['table_affected'] === $t ? 'selected' : '' ?>><?= h($t) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="flex gap-2">
                <input type="date" name="date_from" value="<?= h($filters['date_from']) ?>" class="rounded-lg border-slate-300 text-sm w-full">
                <input type="date" name="date_to" value="<?= h($filters['date_to']) ?>" class="rounded-lg border-slate-300 text-sm w-full">
            </div>
            <div class="lg:col-span-6 flex justify-end gap-2">
                <a href="/School/modules/audit_logs/index.php" class="text-sm text-slate-500 hover:underline self-center">Clear</a>
                <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
            </div>
        </form>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 sticky top-0">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Date</th>
                        <th class="px-4 py-3">User</th>
                        <th class="px-4 py-3">Action</th>
                        <th class="px-4 py-3">Table</th>
                        <th class="px-4 py-3">Record</th>
                        <th class="px-4 py-3">IP Address</th>
                        <th class="px-4 py-3">Details</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($logs)): ?>
                        <tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">No log entries found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td class="px-4 py-3 text-slate-500 text-xs whitespace-nowrap"><?= h($log['created_at']) ?></td>
                            <td class="px-4 py-3 text-slate-700"><?= h((string) ($log['actor_name'] ?? 'System')) ?></td>
                            <td class="px-4 py-3 text-slate-700"><?= h(ucwords(strtolower(str_replace('_', ' ', $log['action'])))) ?></td>
                            <td class="px-4 py-3 text-slate-600 font-mono text-xs"><?= h($log['table_affected']) ?></td>
                            <td class="px-4 py-3 text-slate-500"><?= $log['record_id'] !== null ? (int) $log['record_id'] : '—' ?></td>
                            <td class="px-4 py-3 text-slate-500 text-xs"><?= h((string) ($log['ip_address'] ?? '—')) ?></td>
                            <td class="px-4 py-3">
                                <?php if ($log['old_value'] !== null || $log['new_value'] !== null): ?>
                                    <details>
                                        <summary class="text-blue-700 hover:underline cursor-pointer text-xs">View</summary>
                                        <div class="mt-1 text-xs text-slate-500 max-w-xs break-words space-y-1">
                                            <?php if ($log['old_value'] !== null): ?><div><span class="font-medium">Before:</span> <?= h((string) $log['old_value']) ?></div><?php endif; ?>
                                            <?php if ($log['new_value'] !== null): ?><div><span class="font-medium">After:</span> <?= h((string) $log['new_value']) ?></div><?php endif; ?>
                                        </div>
                                    </details>
                                <?php else: ?>
                                    <span class="text-slate-300">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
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
