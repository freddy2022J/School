<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'custom_reports.create', false);
$canManageTemplates = user_has_permission($conn, $userId, 'custom_reports.manage');
$canExport = user_has_permission($conn, $userId, 'reports.export');

$sources = get_custom_report_sources();
$error = '';
$message = '';

$templateId = (int) ($_GET['template_id'] ?? 0);
$template = $templateId > 0 ? get_custom_report_template($conn, $templateId) : null;

$source = (string) ($_REQUEST['source'] ?? ($template['source'] ?? array_key_first($sources)));
if (!isset($sources[$source])) {
    $source = array_key_first($sources);
}
$selectedColumns = $_REQUEST['columns'] ?? ($template['selected_columns'] ?? array_keys($sources[$source]['columns']));
$filters = $_REQUEST['filters'] ?? ($template['filters'] ?? []);

$result = ['columns' => [], 'rows' => []];
$hasRun = false;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? 'run');

        if ($action === 'save' && $canManageTemplates) {
            $saveResult = save_custom_report_template($conn, $userId, (string) ($_POST['template_name'] ?? ''), $source, (array) $selectedColumns, (array) $filters);
            if (!empty($saveResult['success'])) {
                $message = (string) $saveResult['message'];
            } else {
                $error = (string) $saveResult['message'];
            }
        }

        $result = run_custom_report($conn, $source, (array) $selectedColumns, (array) $filters);
        $hasRun = true;

        if ($canExport && $action === 'export') {
            csv_export('custom_report_' . $source . '.csv', array_values($result['columns']), $result['rows'], array_keys($result['columns']));
            log_report_view($conn, $userId, 'custom_reports', $source, (array) $filters, 'csv');
            exit;
        }
        log_report_view($conn, $userId, 'custom_reports', $source, (array) $filters);
    }
} elseif ($template !== null) {
    $result = run_custom_report($conn, $source, (array) $selectedColumns, (array) $filters);
    $hasRun = true;
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Custom Report Builder';
require __DIR__ . '/../../../app/includes/header.php';
require __DIR__ . '/../../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Custom Report Builder</h1>
            <a href="/School/modules/reports/custom/index.php" class="text-blue-700 hover:underline text-sm">Saved Templates →</a>
        </div>

        <?php require __DIR__ . '/../../../app/includes/alerts.php'; ?>

        <form method="post" class="bg-white shadow rounded-xl p-6 space-y-4 mb-6">
            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Data Source</label>
                <select name="source" onchange="this.form.action='run'; this.form.submit()" class="w-full sm:w-80 rounded-lg border-slate-300 text-sm">
                    <?php foreach ($sources as $key => $def): ?>
                        <option value="<?= h($key) ?>" <?= $source === $key ? 'selected' : '' ?>><?= h($def['label']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700 mb-2">Columns to Display</label>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 text-sm bg-slate-50 rounded-lg p-3">
                    <?php foreach ($sources[$source]['columns'] as $key => $col): ?>
                        <label class="flex items-center gap-1.5"><input type="checkbox" name="columns[]" value="<?= h($key) ?>" <?= in_array($key, (array) $selectedColumns, true) ? 'checked' : '' ?>> <?= h($col['label']) ?></label>
                    <?php endforeach; ?>
                </div>
            </div>

            <?php if (!empty($sources[$source]['filters'])): ?>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-2">Filters</label>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <?php foreach ($sources[$source]['filters'] as $key => $filterDef): ?>
                        <div>
                            <label class="block text-xs text-slate-500 mb-1"><?= h($filterDef['label']) ?></label>
                            <?php if ($filterDef['type'] === 'select'): ?>
                                <select name="filters[<?= h($key) ?>]" class="w-full rounded-lg border-slate-300 text-sm">
                                    <option value="">Any</option>
                                    <?php foreach ($filterDef['options'] as $opt): ?>
                                        <option value="<?= h($opt) ?>" <?= (string) ($filters[$key] ?? '') === $opt ? 'selected' : '' ?>><?= h(ucwords(str_replace('_', ' ', $opt))) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            <?php elseif (in_array($filterDef['type'], ['date_from', 'date_to'], true)): ?>
                                <input type="date" name="filters[<?= h($key) ?>]" value="<?= h((string) ($filters[$key] ?? '')) ?>" class="w-full rounded-lg border-slate-300 text-sm">
                            <?php elseif ($filterDef['type'] === 'class'): ?>
                                <input type="number" name="filters[<?= h($key) ?>]" placeholder="Class ID" value="<?= h((string) ($filters[$key] ?? '')) ?>" class="w-full rounded-lg border-slate-300 text-sm">
                            <?php elseif ($filterDef['type'] === 'term'): ?>
                                <input type="number" name="filters[<?= h($key) ?>]" placeholder="Term ID" value="<?= h((string) ($filters[$key] ?? '')) ?>" class="w-full rounded-lg border-slate-300 text-sm">
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <div class="flex flex-wrap items-center gap-3 pt-2 border-t border-slate-100">
                <button type="submit" name="action" value="run" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Run Report</button>
                <?php if ($canExport): ?><button type="submit" name="action" value="export" class="bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg px-4 py-2 text-sm font-medium">Export CSV</button><?php endif; ?>
                <?php if ($canManageTemplates): ?>
                    <input type="text" name="template_name" placeholder="Template name" class="rounded-lg border-slate-300 text-sm">
                    <button type="submit" name="action" value="save" class="bg-green-700 hover:bg-green-600 text-white rounded-lg px-4 py-2 text-sm font-medium">Save Template</button>
                <?php endif; ?>
            </div>
        </form>

        <?php if ($hasRun): ?>
        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50"><tr class="text-left text-slate-600"><?php foreach ($result['columns'] as $label): ?><th class="px-4 py-3"><?= h($label) ?></th><?php endforeach; ?></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($result['rows'])): ?><tr><td colspan="<?= max(1, count($result['columns'])) ?>" class="px-4 py-6 text-center text-slate-400">No results for this filter combination.</td></tr><?php endif; ?>
                    <?php foreach ($result['rows'] as $row): ?>
                        <tr><?php foreach (array_keys($result['columns']) as $key): ?><td class="px-4 py-3 text-slate-700"><?= h((string) ($row[$key] ?? '')) ?></td><?php endforeach; ?></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../../../app/includes/footer.php'; ?>
