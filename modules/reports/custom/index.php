<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'custom_reports.create', false);
$canManage = user_has_permission($conn, $userId, 'custom_reports.manage');

$error = '';
$message = '';

if ($canManage && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = delete_custom_report_template($conn, $userId, (int) ($_POST['template_id'] ?? 0));
        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) $result['message'];
        }
    }
}

$templates = get_custom_report_templates($conn);
$sources = get_custom_report_sources();

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Custom Reports';
require __DIR__ . '/../../../app/includes/header.php';
require __DIR__ . '/../../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Custom Reports</h1>
            <a href="/School/modules/reports/custom/builder.php" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">+ Build a Report</a>
        </div>

        <?php require __DIR__ . '/../../../app/includes/alerts.php'; ?>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Name</th><th class="px-4 py-3">Source</th><th class="px-4 py-3">Created By</th><th class="px-4 py-3">Created</th><th class="px-4 py-3">Actions</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($templates)): ?><tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">No saved templates yet.</td></tr><?php endif; ?>
                    <?php foreach ($templates as $t): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800"><?= h($t['name']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h($sources[$t['source']]['label'] ?? $t['source']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h($t['created_by_name']) ?></td>
                            <td class="px-4 py-3 text-slate-500"><?= h(date('d M Y', strtotime($t['created_at']))) ?></td>
                            <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                <a href="/School/modules/reports/custom/builder.php?template_id=<?= (int) $t['id'] ?>" class="text-blue-700 hover:underline text-xs">Run</a>
                                <?php if ($canManage): ?>
                                    <form method="post" class="inline" onsubmit="return confirm('Delete this template?');">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="template_id" value="<?= (int) $t['id'] ?>">
                                        <button class="text-red-700 hover:underline text-xs">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../../app/includes/footer.php'; ?>
