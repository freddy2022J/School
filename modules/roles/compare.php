<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'roles.view', false);

$roles = get_roles($conn);
$roleA = (int) ($_GET['a'] ?? 0);
$roleB = (int) ($_GET['b'] ?? 0);

$comparison = null;
$roleAInfo = null;
$roleBInfo = null;

if ($roleA > 0 && $roleB > 0) {
    $roleAInfo = get_role($conn, $roleA);
    $roleBInfo = get_role($conn, $roleB);
    if ($roleAInfo !== null && $roleBInfo !== null) {
        $comparison = compare_roles($conn, $roleA, $roleB);
    }
}

if ($comparison !== null && ($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="role_comparison.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Permission', 'Code', 'Status']);
    foreach ($comparison['common'] as $perm) {
        fputcsv($out, [$perm['name'], $perm['code'], 'Common']);
    }
    foreach ($comparison['only_a'] as $perm) {
        fputcsv($out, [$perm['name'], $perm['code'], 'Only ' . $roleAInfo['name']]);
    }
    foreach ($comparison['only_b'] as $perm) {
        fputcsv($out, [$perm['name'], $perm['code'], 'Only ' . $roleBInfo['name']]);
    }
    fclose($out);
    exit;
}

$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Compare Roles';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-4xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Compare Roles</h1>
                <a href="/School/modules/roles/index.php" class="text-blue-700 hover:underline text-sm">Back to Roles</a>
            </div>

            <form method="get" class="bg-white shadow rounded-xl p-4 mb-6 grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                <div>
                    <label class="block text-sm font-medium text-slate-700">Role A</label>
                    <select name="a" required class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="">Select role</option>
                        <?php foreach ($roles as $role): ?>
                            <option value="<?= (int) $role['id'] ?>" <?= $roleA === (int) $role['id'] ? 'selected' : '' ?>><?= h($role['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Role B</label>
                    <select name="b" required class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="">Select role</option>
                        <?php foreach ($roles as $role): ?>
                            <option value="<?= (int) $role['id'] ?>" <?= $roleB === (int) $role['id'] ? 'selected' : '' ?>><?= h($role['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2.5 text-sm font-medium">Compare</button>
            </form>

            <?php if ($comparison !== null): ?>
                <div class="mb-4">
                    <a href="?a=<?= $roleA ?>&b=<?= $roleB ?>&export=csv" class="text-sm text-blue-700 hover:underline">Export comparison as CSV</a>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div class="bg-white shadow rounded-xl overflow-hidden">
                        <div class="px-4 py-3 bg-slate-50 border-b border-slate-100">
                            <h2 class="text-sm font-semibold text-slate-700">Common (<?= count($comparison['common']) ?>)</h2>
                            <p class="text-xs text-slate-400">In both roles</p>
                        </div>
                        <ul class="divide-y divide-slate-100 max-h-96 overflow-y-auto">
                            <?php foreach ($comparison['common'] as $perm): ?>
                                <li class="px-4 py-2 text-sm text-slate-700"><?= h($perm['name']) ?><span class="block text-xs text-slate-400 font-mono"><?= h($perm['code']) ?></span></li>
                            <?php endforeach; ?>
                            <?php if (empty($comparison['common'])): ?><li class="px-4 py-4 text-sm text-slate-400 text-center">None</li><?php endif; ?>
                        </ul>
                    </div>

                    <div class="bg-white shadow rounded-xl overflow-hidden">
                        <div class="px-4 py-3 bg-blue-50 border-b border-blue-100">
                            <h2 class="text-sm font-semibold text-blue-700">Only <?= h($roleAInfo['name']) ?> (<?= count($comparison['only_a']) ?>)</h2>
                            <p class="text-xs text-blue-400">Missing from <?= h($roleBInfo['name']) ?></p>
                        </div>
                        <ul class="divide-y divide-slate-100 max-h-96 overflow-y-auto">
                            <?php foreach ($comparison['only_a'] as $perm): ?>
                                <li class="px-4 py-2 text-sm text-slate-700"><?= h($perm['name']) ?><span class="block text-xs text-slate-400 font-mono"><?= h($perm['code']) ?></span></li>
                            <?php endforeach; ?>
                            <?php if (empty($comparison['only_a'])): ?><li class="px-4 py-4 text-sm text-slate-400 text-center">None</li><?php endif; ?>
                        </ul>
                    </div>

                    <div class="bg-white shadow rounded-xl overflow-hidden">
                        <div class="px-4 py-3 bg-teal-50 border-b border-teal-100">
                            <h2 class="text-sm font-semibold text-teal-700">Only <?= h($roleBInfo['name']) ?> (<?= count($comparison['only_b']) ?>)</h2>
                            <p class="text-xs text-teal-500">Extra vs <?= h($roleAInfo['name']) ?></p>
                        </div>
                        <ul class="divide-y divide-slate-100 max-h-96 overflow-y-auto">
                            <?php foreach ($comparison['only_b'] as $perm): ?>
                                <li class="px-4 py-2 text-sm text-slate-700"><?= h($perm['name']) ?><span class="block text-xs text-slate-400 font-mono"><?= h($perm['code']) ?></span></li>
                            <?php endforeach; ?>
                            <?php if (empty($comparison['only_b'])): ?><li class="px-4 py-4 text-sm text-slate-400 text-center">None</li><?php endif; ?>
                        </ul>
                    </div>
                </div>
            <?php elseif ($roleA > 0 || $roleB > 0): ?>
                <p class="text-sm text-slate-400">Select two roles to compare.</p>
            <?php endif; ?>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
