<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/report_card_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'report_cards.template.manage', false);

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'create') {
            $result = create_report_card_template($conn, $userId, $_POST);
        } elseif ($action === 'set_default') {
            $result = set_default_report_card_template($conn, $userId, (int) ($_POST['template_id'] ?? 0));
        } elseif ($action === 'delete') {
            $result = delete_report_card_template($conn, $userId, (int) ($_POST['template_id'] ?? 0));
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$templates = get_report_card_templates($conn);
$levelLabels = ['nursery' => 'Nursery', 'primary' => 'Primary', 'o_level' => 'O-Level', 'a_level' => 'A-Level', 'tvet' => 'TVET', 'mixed' => 'Mixed'];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Report Card Templates';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>
    <main class="flex-1 p-6">
        <h1 class="text-2xl font-bold text-slate-800 mb-4">Report Card Templates</h1>
        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-1 bg-white shadow rounded-xl p-6">
                <h2 class="text-sm font-semibold text-slate-700 mb-4">New Template</h2>
                <form method="post" class="space-y-3">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="action" value="create">
                    <div>
                        <label class="block text-xs font-medium text-slate-600">Name</label>
                        <input name="name" required maxlength="100" class="mt-1 w-full rounded-lg border-slate-300">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600">Education Level</label>
                        <select name="education_level" class="mt-1 w-full rounded-lg border-slate-300">
                            <?php foreach ($levelLabels as $val => $label): ?>
                                <option value="<?= h($val) ?>"><?= h($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600">Watermark Text (optional)</label>
                        <input name="watermark_text" maxlength="100" class="mt-1 w-full rounded-lg border-slate-300">
                    </div>
                    <div class="space-y-1">
                        <label class="flex items-center gap-2 text-xs text-slate-600"><input type="checkbox" name="show_attendance" value="1" checked> Show attendance</label>
                        <label class="flex items-center gap-2 text-xs text-slate-600"><input type="checkbox" name="show_teacher_comment" value="1" checked> Show teacher comment</label>
                        <label class="flex items-center gap-2 text-xs text-slate-600"><input type="checkbox" name="show_dos_comment" value="1" checked> Show DOS comment</label>
                        <label class="flex items-center gap-2 text-xs text-slate-600"><input type="checkbox" name="show_principal_comment" value="1" checked> Show principal comment</label>
                        <label class="flex items-center gap-2 text-xs text-slate-600"><input type="checkbox" name="is_default" value="1"> Set as default for this level</label>
                    </div>
                    <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2 text-sm font-medium">Create Template</button>
                </form>
            </div>

            <div class="lg:col-span-2 bg-white shadow rounded-xl overflow-hidden">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-2">Name</th><th class="px-4 py-2">Level</th><th class="px-4 py-2">Default</th><th class="px-4 py-2"></th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (empty($templates)): ?><tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">No templates yet.</td></tr><?php endif; ?>
                        <?php foreach ($templates as $t): ?>
                            <tr>
                                <td class="px-4 py-2 font-medium text-slate-800"><?= h($t['name']) ?></td>
                                <td class="px-4 py-2"><?= h($levelLabels[$t['education_level']] ?? $t['education_level']) ?></td>
                                <td class="px-4 py-2">
                                    <?php if ($t['is_default']): ?>
                                        <span class="inline-block px-2 py-0.5 rounded-full text-xs bg-green-100 text-green-700">Default</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-2 whitespace-nowrap space-x-2">
                                    <?php if (!$t['is_default']): ?>
                                        <form method="post" class="inline">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="action" value="set_default">
                                            <input type="hidden" name="template_id" value="<?= (int) $t['id'] ?>">
                                            <button class="text-xs text-blue-700 hover:underline">Set Default</button>
                                        </form>
                                        <form method="post" class="inline" onsubmit="return confirm('Delete template <?= h($t['name']) ?>?');">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="template_id" value="<?= (int) $t['id'] ?>">
                                            <button class="text-xs text-red-600 hover:underline">Delete</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
