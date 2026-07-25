<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/attendance_service.php';
require_once __DIR__ . '/../../app/services/class_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'attendance.view', false);
$canExport = user_has_permission($conn, $userId, 'attendance.export');
$canDelete = user_has_permission($conn, $userId, 'attendance.delete');

$settings = get_attendance_settings($conn);

$filters = [
    'date_from' => (string) ($_GET['date_from'] ?? date('Y-m-d')),
    'date_to' => (string) ($_GET['date_to'] ?? date('Y-m-d')),
    'academic_year_id' => (int) ($_GET['academic_year_id'] ?? 0),
    'term_id' => (int) ($_GET['term_id'] ?? 0),
    'class_id' => (int) ($_GET['class_id'] ?? 0),
    'stream_id' => (int) ($_GET['stream_id'] ?? 0),
    'session_type' => (string) ($_GET['session_type'] ?? ''),
    'status' => (string) ($_GET['status'] ?? ''),
    'sort' => (string) ($_GET['sort'] ?? 'session_date'),
    'dir' => (string) ($_GET['dir'] ?? 'DESC'),
];

if ($canExport && ($_GET['export'] ?? '') === 'csv') {
    $rows = export_attendance_register_rows($conn, $filters);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="attendance_register.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Date', 'Class', 'Stream', 'Session Type', 'Present', 'Absent', 'Late', 'Total Marked', 'Percentage', 'Status', 'Submitted By']);
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['session_date'], $r['class_name'], $r['stream_name'], $r['session_type'],
            $r['present_count'], $r['absent_count'], $r['late_count'], $r['total_marked'],
            $r['attendance_percent'] !== null ? $r['attendance_percent'] . '%' : '',
            $r['status'], $r['submitted_by_name'],
        ]);
    }
    fclose($out);
    exit;
}

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'delete_session' && $canDelete) {
            $result = delete_attendance_session($conn, $userId, (int) ($_POST['session_id'] ?? 0));
            if (!empty($result['success'])) {
                $message = (string) $result['message'];
            } else {
                $error = (string) ($result['message'] ?? 'Unable to delete session.');
            }
        }
    }
}

$pagination = parse_pagination(20, 100);
$register = get_daily_register($conn, $filters, $pagination['page'], $pagination['per_page']);
$classes = get_classes($conn);

$statusBadgeColors = ['draft' => 'bg-slate-100 text-slate-600', 'submitted' => 'bg-blue-100 text-blue-700', 'locked' => 'bg-amber-100 text-amber-700'];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Daily Register';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Daily Register</h1>
            <?php if ($canExport): ?>
                <a href="?<?= h(http_build_query(array_merge($filters, ['export' => 'csv']))) ?>" class="text-sm text-blue-700 hover:underline">Export CSV</a>
            <?php endif; ?>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <form method="get" class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-5 mb-6 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
            <div>
                <label class="block text-xs font-medium text-slate-500 mb-1">From</label>
                <input type="date" name="date_from" value="<?= h($filters['date_from']) ?>" class="w-full rounded-lg border-slate-300 text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-500 mb-1">To</label>
                <input type="date" name="date_to" value="<?= h($filters['date_to']) ?>" class="w-full rounded-lg border-slate-300 text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-500 mb-1">Class</label>
                <select name="class_id" class="w-full rounded-lg border-slate-300 text-sm">
                    <option value="">All classes</option>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?= (int) $c['id'] ?>" <?= $filters['class_id'] === (int) $c['id'] ? 'selected' : '' ?>><?= h($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-500 mb-1">Session</label>
                <select name="session_type" class="w-full rounded-lg border-slate-300 text-sm">
                    <option value="">All</option>
                    <?php foreach (ATTENDANCE_SESSION_TYPES as $type): ?>
                        <option value="<?= h($type) ?>" <?= $filters['session_type'] === $type ? 'selected' : '' ?>><?= h(ucfirst(str_replace('_', ' ', $type))) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-500 mb-1">Status</label>
                <select name="status" class="w-full rounded-lg border-slate-300 text-sm">
                    <option value="">All</option>
                    <?php foreach (ATTENDANCE_SESSION_STATUSES as $st): ?>
                        <option value="<?= h($st) ?>" <?= $filters['status'] === $st ? 'selected' : '' ?>><?= h(ucfirst($st)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="flex items-end">
                <button type="submit" class="w-full px-4 py-2 rounded-lg text-sm font-medium text-white bg-blue-800 hover:bg-blue-700 transition">Filter</button>
            </div>
        </form>

        <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl overflow-hidden">
            <?php if (empty($register['items'])): ?>
                <p class="text-sm text-slate-400 text-center py-10">No attendance sessions found for these filters.</p>
            <?php else: ?>
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wide">
                    <tr>
                        <th class="px-4 py-2 text-left">Date</th>
                        <th class="px-4 py-2 text-left">Class</th>
                        <th class="px-4 py-2 text-left">Type</th>
                        <th class="px-4 py-2 text-center">Present</th>
                        <th class="px-4 py-2 text-center">Absent</th>
                        <th class="px-4 py-2 text-center">Late</th>
                        <th class="px-4 py-2 text-center">%</th>
                        <th class="px-4 py-2 text-left">Status</th>
                        <th class="px-4 py-2 text-left">Submitted By</th>
                        <th class="px-4 py-2 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($register['items'] as $row): ?>
                        <?php
                            $pct = $row['attendance_percent'];
                            $pctClass = $pct === null ? 'text-slate-400' : ($pct >= $settings['min_attendance_percent_for_exams'] ? 'text-green-600' : 'text-red-600');
                        ?>
                        <tr>
                            <td class="px-4 py-2"><?= h($row['session_date']) ?></td>
                            <td class="px-4 py-2"><?= h($row['class_name']) ?><?= $row['stream_name'] ? ' - ' . h($row['stream_name']) : '' ?></td>
                            <td class="px-4 py-2 text-slate-500"><?= h(ucfirst(str_replace('_', ' ', $row['session_type']))) ?></td>
                            <td class="px-4 py-2 text-center"><?= (int) $row['present_count'] ?></td>
                            <td class="px-4 py-2 text-center"><?= (int) $row['absent_count'] ?></td>
                            <td class="px-4 py-2 text-center"><?= (int) $row['late_count'] ?></td>
                            <td class="px-4 py-2 text-center font-medium [font-variant-numeric:tabular-nums] <?= $pctClass ?>"><?= $pct !== null ? h((string) $pct) . '%' : '-' ?></td>
                            <td class="px-4 py-2"><span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadgeColors[$row['status']] ?? 'bg-slate-100 text-slate-600') ?>"><?= h(ucfirst($row['status'])) ?></span></td>
                            <td class="px-4 py-2 text-slate-500"><?= h((string) ($row['submitted_by_name'] ?? '-')) ?></td>
                            <td class="px-4 py-2 text-right">
                                <a href="/School/modules/attendance/edit.php?session_id=<?= (int) $row['id'] ?>" class="text-blue-700 hover:underline">View/Edit</a>
                                <?php if ($canDelete): ?>
                                    <form method="post" class="inline" onsubmit="return confirm('Delete this attendance session? This cannot be undone.')">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="delete_session">
                                        <input type="hidden" name="session_id" value="<?= (int) $row['id'] ?>">
                                        <button type="submit" class="text-red-600 hover:underline ml-2">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>

        <?php if ($register['total_pages'] > 1): ?>
            <div class="flex items-center justify-between mt-4 text-sm text-slate-500">
                <span>Page <?= (int) $register['page'] ?> of <?= (int) $register['total_pages'] ?> (<?= (int) $register['total'] ?> sessions)</span>
                <div class="flex gap-2">
                    <?php if ($register['page'] > 1): ?>
                        <a href="?<?= h(http_build_query(array_merge($filters, ['page' => $register['page'] - 1]))) ?>" class="px-3 py-1.5 rounded-lg ring-1 ring-slate-300 hover:bg-slate-50">Previous</a>
                    <?php endif; ?>
                    <?php if ($register['page'] < $register['total_pages']): ?>
                        <a href="?<?= h(http_build_query(array_merge($filters, ['page' => $register['page'] + 1]))) ?>" class="px-3 py-1.5 rounded-lg ring-1 ring-slate-300 hover:bg-slate-50">Next</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
