<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'communication.report.view', false);

$reportTypes = [
    'announcement' => 'Announcement Report',
    'messaging' => 'Messaging Report',
    'parent_communication' => 'Parent Communication Report',
    'notification' => 'Notification Report',
    'chat_activity' => 'Chat Activity Report',
    'staff_communication' => 'Staff Communication Report',
    'summary' => 'Communication Summary',
];

$reportType = (string) ($_GET['report'] ?? 'summary');
if (!array_key_exists($reportType, $reportTypes)) {
    $reportType = 'summary';
}

$data = [];
$columns = [];

switch ($reportType) {
    case 'announcement':
        $data = get_announcement_report($conn);
        $columns = ['title' => 'Title', 'category' => 'Category', 'priority' => 'Priority', 'publish_date' => 'Publish Date', 'status' => 'Status'];
        break;
    case 'messaging':
        $data = get_messaging_report($conn);
        $columns = ['sender_name' => 'Sender', 'total_sent' => 'Total Sent', 'total_recipients' => 'Total Recipients', 'total_read' => 'Total Read'];
        break;
    case 'parent_communication':
        $data = get_parent_communication_report($conn);
        $columns = ['parent_name' => 'Parent', 'sent_by_parent' => 'Sent by Parent', 'received_by_parent' => 'Received by Parent'];
        break;
    case 'notification':
        $data = get_notification_report($conn);
        $columns = ['source_module' => 'Source Module', 'total_notifications' => 'Total Notifications', 'total_recipients' => 'Total Recipients', 'total_read' => 'Total Read'];
        break;
    case 'chat_activity':
        $data = get_chat_activity_report($conn);
        $columns = ['participants' => 'Participants', 'message_count' => 'Messages', 'last_message_at' => 'Last Message At'];
        break;
    case 'staff_communication':
        $data = get_staff_communication_report($conn);
        $columns = ['staff_name' => 'Staff', 'role_name' => 'Role', 'messages_sent' => 'Messages Sent', 'announcements_created' => 'Announcements Created'];
        break;
    case 'summary':
    default:
        $summary = get_communication_summary($conn);
        $data = [$summary];
        $columns = ['total_announcements' => 'Total Announcements', 'total_messages' => 'Total Messages', 'total_chat_messages' => 'Total Chat Messages', 'total_notifications' => 'Total Notifications'];
        break;
}

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $reportType . '_report.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, array_values($columns));
    foreach ($data as $row) {
        $line = [];
        foreach (array_keys($columns) as $key) {
            $line[] = $row[$key] ?? '';
        }
        fputcsv($out, $line);
    }
    fclose($out);
    exit;
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Communication Reports';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Communication Reports</h1>
            <div class="flex items-center gap-3">
                <a href="?<?= h(http_build_query(['report' => $reportType, 'export' => 'csv'])) ?>" class="text-sm text-blue-700 hover:underline">Export CSV</a>
                <button onclick="window.print()" class="text-sm text-blue-700 hover:underline">Print</button>
            </div>
        </div>

        <div class="flex flex-wrap gap-2 mb-4">
            <?php foreach ($reportTypes as $key => $label): ?>
                <a href="?report=<?= h($key) ?>" class="px-3 py-1.5 rounded-lg text-sm <?= $reportType === $key ? 'bg-blue-800 text-white' : 'bg-white text-slate-600 hover:bg-slate-100 shadow' ?>"><?= h($label) ?></a>
            <?php endforeach; ?>
        </div>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50">
                    <tr class="text-left text-slate-600">
                        <?php foreach ($columns as $label): ?><th class="px-4 py-3"><?= h($label) ?></th><?php endforeach; ?>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($data)): ?>
                        <tr><td colspan="<?= count($columns) ?>" class="px-4 py-6 text-center text-slate-400">No data for this report.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($data as $row): ?>
                        <tr>
                            <?php foreach (array_keys($columns) as $key): ?>
                                <td class="px-4 py-3 text-slate-700"><?= h((string) ($row[$key] ?? '')) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
