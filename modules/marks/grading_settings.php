<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/grading_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'marks.grading.manage', false);

$error = '';
$message = '';
$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'create_scale') {
            $result = create_grading_scale($conn, $userId, $_POST);
        } elseif ($action === 'set_default_scale') {
            $result = set_default_grading_scale($conn, $userId, (int) ($_POST['scale_id'] ?? 0));
        } elseif ($action === 'delete_scale') {
            $result = delete_grading_scale($conn, $userId, (int) ($_POST['scale_id'] ?? 0));
        } elseif ($action === 'save_boundary') {
            $result = upsert_grade_boundary($conn, $userId, $_POST);
        } elseif ($action === 'delete_boundary') {
            $result = delete_grade_boundary($conn, $userId, (int) ($_POST['boundary_id'] ?? 0));
        } elseif ($action === 'update_weight') {
            $result = update_exam_type_weight(
                $conn,
                $userId,
                (string) ($_POST['education_level'] ?? ''),
                (int) ($_POST['exam_type_id'] ?? 0),
                (float) ($_POST['weight_percent'] ?? 0)
            );
        } elseif ($action === 'save_promotion_rule') {
            $result = upsert_promotion_rule($conn, $userId, $_POST);
        } elseif ($action === 'delete_promotion_rule') {
            $result = delete_promotion_rule($conn, $userId, (int) ($_POST['rule_id'] ?? 0));
        } elseif ($action === 'create_remark') {
            $result = create_remarks_template($conn, $userId, $_POST);
        } elseif ($action === 'delete_remark') {
            $result = delete_remarks_template($conn, $userId, (int) ($_POST['remark_id'] ?? 0));
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
            $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
        }
    }
}

$tab = (string) ($_GET['tab'] ?? 'scales');
if (!in_array($tab, ['scales', 'weights', 'promotion', 'remarks'], true)) {
    $tab = 'scales';
}
$level = (string) ($_GET['level'] ?? 'o_level');
if (!in_array($level, EDUCATION_LEVELS, true)) {
    $level = 'o_level';
}

$scales = get_grading_scales($conn, $level);
$activeScaleId = (int) ($_GET['scale_id'] ?? ($scales[0]['id'] ?? 0));
$boundaries = $activeScaleId > 0 ? get_grade_boundaries($conn, $activeScaleId) : [];
$weights = get_exam_type_weights($conn, $level);
$weightTotal = get_exam_type_weight_total($conn, $level);
$promotionRules = get_promotion_rules($conn, $level);
$remarksTemplates = get_remarks_templates($conn);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Grading Configuration';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';

$levelLabels = [
    'nursery' => 'Nursery', 'primary' => 'Primary', 'o_level' => 'O-Level',
    'a_level' => 'A-Level', 'tvet' => 'TVET', 'mixed' => 'Mixed',
];
$tabs = ['scales' => 'Grading Scales', 'weights' => 'Exam Weights', 'promotion' => 'Promotion Rules', 'remarks' => 'Remarks Templates'];
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <h1 class="text-2xl font-bold text-slate-800 mb-4">Grading Configuration</h1>
        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <div class="flex flex-wrap gap-2 mb-6">
            <?php foreach ($tabs as $key => $label): ?>
                <a href="?tab=<?= h($key) ?>&level=<?= h($level) ?>"
                   class="px-4 py-2 rounded-lg text-sm font-medium <?= $tab === $key ? 'bg-blue-800 text-white' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50' ?>">
                    <?= h($label) ?>
                </a>
            <?php endforeach; ?>
        </div>

        <?php if (in_array($tab, ['scales', 'weights', 'promotion'], true)): ?>
        <div class="mb-6">
            <label class="block text-sm font-medium text-slate-700 mb-1">Education Level</label>
            <div class="flex flex-wrap gap-2">
                <?php foreach ($levelLabels as $lvl => $label): ?>
                    <a href="?tab=<?= h($tab) ?>&level=<?= h($lvl) ?>"
                       class="px-3 py-1.5 rounded-full text-xs font-medium <?= $level === $lvl ? 'bg-slate-800 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' ?>">
                        <?= h($label) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($tab === 'scales'): ?>
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <div class="lg:col-span-1">
                    <div class="bg-white shadow rounded-xl p-6 mb-6">
                        <h2 class="text-sm font-semibold text-slate-700 mb-4">Add Grading Scale</h2>
                        <form method="post" class="space-y-3">
                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                            <input type="hidden" name="action" value="create_scale">
                            <input type="hidden" name="education_level" value="<?= h($level) ?>">
                            <div>
                                <label class="block text-xs font-medium text-slate-600">Name</label>
                                <input name="name" required maxlength="100" class="mt-1 w-full rounded-lg border-slate-300">
                                <?php if (!empty($errors['name'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['name']) ?></p><?php endif; ?>
                            </div>
                            <label class="flex items-center gap-2 text-xs text-slate-600">
                                <input type="checkbox" name="is_default" value="1"> Make default for <?= h($levelLabels[$level]) ?>
                            </label>
                            <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2 text-sm font-medium">Add Scale</button>
                        </form>
                    </div>

                    <div class="bg-white shadow rounded-xl overflow-hidden">
                        <table class="w-full text-sm">
                            <thead class="bg-slate-50">
                                <tr class="text-left text-slate-600">
                                    <th class="px-4 py-2">Scale</th>
                                    <th class="px-4 py-2">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php if (empty($scales)): ?>
                                    <tr><td colspan="2" class="px-4 py-6 text-center text-slate-400">No scales for this level.</td></tr>
                                <?php endif; ?>
                                <?php foreach ($scales as $s): ?>
                                    <tr class="<?= $s['id'] === $activeScaleId ? 'bg-blue-50' : '' ?>">
                                        <td class="px-4 py-2">
                                            <a href="?tab=scales&level=<?= h($level) ?>&scale_id=<?= (int) $s['id'] ?>" class="font-medium text-blue-700 hover:underline"><?= h($s['name']) ?></a>
                                            <?php if ($s['is_default']): ?><span class="ml-1 inline-block px-2 py-0.5 rounded-full text-xs bg-green-100 text-green-700">Default</span><?php endif; ?>
                                        </td>
                                        <td class="px-4 py-2 whitespace-nowrap space-x-2">
                                            <?php if (!$s['is_default']): ?>
                                                <form method="post" class="inline">
                                                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                                    <input type="hidden" name="action" value="set_default_scale">
                                                    <input type="hidden" name="scale_id" value="<?= (int) $s['id'] ?>">
                                                    <button class="text-xs text-blue-700 hover:underline">Set Default</button>
                                                </form>
                                                <form method="post" class="inline" onsubmit="return confirm('Delete scale <?= h($s['name']) ?>?');">
                                                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                                    <input type="hidden" name="action" value="delete_scale">
                                                    <input type="hidden" name="scale_id" value="<?= (int) $s['id'] ?>">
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

                <div class="lg:col-span-2">
                    <?php if ($activeScaleId > 0): ?>
                    <div class="bg-white shadow rounded-xl p-6 mb-6">
                        <h2 class="text-sm font-semibold text-slate-700 mb-4">Add / Edit Grade Boundary</h2>
                        <form method="post" class="grid grid-cols-2 md:grid-cols-4 gap-3 items-end">
                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                            <input type="hidden" name="action" value="save_boundary">
                            <input type="hidden" name="scale_id" value="<?= $activeScaleId ?>">
                            <div>
                                <label class="block text-xs font-medium text-slate-600">Grade</label>
                                <input name="grade_letter" required maxlength="5" class="mt-1 w-full rounded-lg border-slate-300">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-600">Min %</label>
                                <input type="number" step="0.01" name="min_score" required class="mt-1 w-full rounded-lg border-slate-300">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-600">Max %</label>
                                <input type="number" step="0.01" name="max_score" required class="mt-1 w-full rounded-lg border-slate-300">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-600">Points</label>
                                <input type="number" step="0.01" name="grade_point" class="mt-1 w-full rounded-lg border-slate-300">
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-xs font-medium text-slate-600">Remark</label>
                                <input name="remark" maxlength="190" class="mt-1 w-full rounded-lg border-slate-300">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-600">Order</label>
                                <input type="number" name="display_order" value="<?= count($boundaries) + 1 ?>" class="mt-1 w-full rounded-lg border-slate-300">
                            </div>
                            <label class="flex items-center gap-2 text-xs text-slate-600">
                                <input type="checkbox" name="is_pass" value="1" checked> Pass grade
                            </label>
                            <div class="col-span-2 md:col-span-4">
                                <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2 px-4 text-sm font-medium">Save Boundary</button>
                            </div>
                        </form>
                    </div>

                    <div class="bg-white shadow rounded-xl overflow-hidden">
                        <table class="w-full text-sm">
                            <thead class="bg-slate-50">
                                <tr class="text-left text-slate-600">
                                    <th class="px-4 py-2">Grade</th>
                                    <th class="px-4 py-2">Range</th>
                                    <th class="px-4 py-2">Points</th>
                                    <th class="px-4 py-2">Remark</th>
                                    <th class="px-4 py-2">Pass?</th>
                                    <th class="px-4 py-2">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php if (empty($boundaries)): ?>
                                    <tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">No boundaries configured yet.</td></tr>
                                <?php endif; ?>
                                <?php foreach ($boundaries as $b): ?>
                                    <tr>
                                        <td class="px-4 py-2 font-medium text-slate-800"><?= h($b['grade_letter']) ?></td>
                                        <td class="px-4 py-2 text-slate-600"><?= number_format($b['min_score'], 2) ?> &ndash; <?= number_format($b['max_score'], 2) ?></td>
                                        <td class="px-4 py-2 text-slate-600"><?= $b['grade_point'] !== null ? number_format($b['grade_point'], 2) : '—' ?></td>
                                        <td class="px-4 py-2 text-slate-500"><?= h((string) ($b['remark'] ?? '—')) ?></td>
                                        <td class="px-4 py-2">
                                            <?php if ($b['is_pass']): ?>
                                                <span class="inline-block px-2 py-0.5 rounded-full text-xs bg-green-100 text-green-700">Pass</span>
                                            <?php else: ?>
                                                <span class="inline-block px-2 py-0.5 rounded-full text-xs bg-red-100 text-red-700">Fail</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-4 py-2">
                                            <form method="post" class="inline" onsubmit="return confirm('Delete grade <?= h($b['grade_letter']) ?>?');">
                                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                                <input type="hidden" name="action" value="delete_boundary">
                                                <input type="hidden" name="boundary_id" value="<?= (int) $b['id'] ?>">
                                                <button class="text-xs text-red-600 hover:underline">Delete</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                        <div class="bg-white shadow rounded-xl p-6 text-sm text-slate-400">Select or create a scale to manage its grade boundaries.</div>
                    <?php endif; ?>
                </div>
            </div>

        <?php elseif ($tab === 'weights'): ?>
            <div class="bg-white shadow rounded-xl overflow-hidden max-w-2xl">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50">
                        <tr class="text-left text-slate-600">
                            <th class="px-4 py-3">Exam Type</th>
                            <th class="px-4 py-3">Weight %</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($weights as $w): ?>
                            <tr>
                                <td class="px-4 py-3 font-medium text-slate-800"><?= h((string) $w['exam_type_name']) ?></td>
                                <td class="px-4 py-3">
                                    <form method="post" class="flex items-center gap-2">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="update_weight">
                                        <input type="hidden" name="education_level" value="<?= h($level) ?>">
                                        <input type="hidden" name="exam_type_id" value="<?= (int) $w['exam_type_id'] ?>">
                                        <input type="number" step="0.01" min="0" max="100" name="weight_percent" value="<?= h((string) $w['weight_percent']) ?>" class="w-24 rounded-lg border-slate-300">
                                        <button class="text-xs text-blue-700 hover:underline">Save</button>
                                    </form>
                                </td>
                                <td></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr class="<?= abs($weightTotal - 100.0) < 0.01 ? 'bg-green-50' : 'bg-amber-50' ?>">
                            <td class="px-4 py-3 font-semibold text-slate-700">Total</td>
                            <td class="px-4 py-3 font-semibold text-slate-700" colspan="2"><?= number_format($weightTotal, 2) ?>%
                                <?php if (abs($weightTotal - 100.0) >= 0.01): ?>
                                    <span class="text-xs text-amber-700 font-normal ml-2">Weights across exam types actually used this term do not need to sum to 100 in advance, but review before generating results.</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>

        <?php elseif ($tab === 'promotion'): ?>
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="bg-white shadow rounded-xl p-6">
                    <h2 class="text-sm font-semibold text-slate-700 mb-4">Add Promotion Rule</h2>
                    <form method="post" class="space-y-3">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="action" value="save_promotion_rule">
                        <input type="hidden" name="education_level" value="<?= h($level) ?>">
                        <div>
                            <label class="block text-xs font-medium text-slate-600">Rule Type</label>
                            <select name="rule_type" class="mt-1 w-full rounded-lg border-slate-300">
                                <option value="promote_min_average">Promote: minimum average</option>
                                <option value="conditional_min_average">Conditional: minimum average</option>
                                <option value="division_boundary">Division boundary (A-Level)</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-600">Division Label (division_boundary only)</label>
                            <input name="division_label" maxlength="20" placeholder="e.g. Division I" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-medium text-slate-600">Min Points</label>
                                <input type="number" step="0.01" name="min_points" class="mt-1 w-full rounded-lg border-slate-300">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-600">Min Average %</label>
                                <input type="number" step="0.01" name="min_average" class="mt-1 w-full rounded-lg border-slate-300">
                            </div>
                        </div>
                        <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2 text-sm font-medium">Save Rule</button>
                    </form>
                </div>

                <div class="bg-white shadow rounded-xl overflow-hidden">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50">
                            <tr class="text-left text-slate-600">
                                <th class="px-4 py-2">Rule</th>
                                <th class="px-4 py-2">Threshold</th>
                                <th class="px-4 py-2"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if (empty($promotionRules)): ?>
                                <tr><td colspan="3" class="px-4 py-6 text-center text-slate-400">No rules configured.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($promotionRules as $r): ?>
                                <tr>
                                    <td class="px-4 py-2 text-slate-700">
                                        <?= $r['rule_type'] === 'division_boundary' ? h((string) $r['division_label']) : ($r['rule_type'] === 'promote_min_average' ? 'Promote' : 'Conditional') ?>
                                    </td>
                                    <td class="px-4 py-2 text-slate-600">
                                        <?= $r['min_points'] !== null ? number_format($r['min_points'], 2) . ' pts' : number_format((float) $r['min_average'], 2) . '%' ?>
                                    </td>
                                    <td class="px-4 py-2">
                                        <form method="post" class="inline" onsubmit="return confirm('Delete this rule?');">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="action" value="delete_promotion_rule">
                                            <input type="hidden" name="rule_id" value="<?= (int) $r['id'] ?>">
                                            <button class="text-xs text-red-600 hover:underline">Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($tab === 'remarks'): ?>
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="bg-white shadow rounded-xl p-6">
                    <h2 class="text-sm font-semibold text-slate-700 mb-4">Add Remarks Template</h2>
                    <form method="post" class="space-y-3">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="action" value="create_remark">
                        <div>
                            <label class="block text-xs font-medium text-slate-600">Category</label>
                            <select name="category" class="mt-1 w-full rounded-lg border-slate-300">
                                <option value="teacher">Teacher</option>
                                <option value="dos">Dean of Studies</option>
                                <option value="principal">Principal</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-600">Grade Band (optional)</label>
                            <input name="grade_band" maxlength="10" placeholder="e.g. A" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-600">Remark Text</label>
                            <textarea name="remark_text" required maxlength="255" rows="3" class="mt-1 w-full rounded-lg border-slate-300"></textarea>
                        </div>
                        <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2 text-sm font-medium">Add Template</button>
                    </form>
                </div>

                <div class="bg-white shadow rounded-xl overflow-hidden">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50">
                            <tr class="text-left text-slate-600">
                                <th class="px-4 py-2">Category</th>
                                <th class="px-4 py-2">Band</th>
                                <th class="px-4 py-2">Remark</th>
                                <th class="px-4 py-2"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if (empty($remarksTemplates)): ?>
                                <tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">No templates yet.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($remarksTemplates as $t): ?>
                                <tr>
                                    <td class="px-4 py-2 text-slate-600 capitalize"><?= h($t['category']) ?></td>
                                    <td class="px-4 py-2 text-slate-500"><?= h((string) ($t['grade_band'] ?? '—')) ?></td>
                                    <td class="px-4 py-2 text-slate-700"><?= h($t['remark_text']) ?></td>
                                    <td class="px-4 py-2">
                                        <form method="post" class="inline" onsubmit="return confirm('Delete this template?');">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="action" value="delete_remark">
                                            <input type="hidden" name="remark_id" value="<?= (int) $t['id'] ?>">
                                            <button class="text-xs text-red-600 hover:underline">Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
