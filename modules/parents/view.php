<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/parent_service.php';
require_once __DIR__ . '/../../app/services/student_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'students.parent.manage', false);

$parentId = (int) ($_GET['id'] ?? ($_POST['id'] ?? 0));
$parent = get_parent($conn, $parentId);
if ($parent === null) {
    http_response_code(404);
    exit('Parent not found.');
}

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'link') {
            $result = link_parent_to_student(
                $conn, $userId,
                (int) ($_POST['student_id'] ?? 0),
                $parentId,
                (string) ($_POST['relationship_type'] ?? ''),
                !empty($_POST['is_primary_contact']),
                !empty($_POST['is_emergency_contact']),
                true
            );
        } elseif ($action === 'unlink') {
            $result = unlink_parent_from_student($conn, $userId, (int) ($_POST['student_id'] ?? 0), $parentId);
        } elseif ($action === 'set_primary') {
            $result = set_primary_guardian($conn, $userId, (int) ($_POST['student_id'] ?? 0), $parentId);
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$relationships = get_parent_students($conn, $parentId);
$allStudents = get_students($conn, [], 1, 1000)['items'];
$linkedIds = array_column($relationships, 'student_id');

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Parent — ' . $parent['full_name'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-3xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800"><?= h($parent['full_name']) ?></h1>
                <a href="/School/modules/parents/index.php" class="text-blue-700 hover:underline text-sm">Back to Parents</a>
            </div>

            <?php if ($error !== ''): ?><div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div><?php endif; ?>
            <?php if ($message !== ''): ?><div class="mb-4 rounded-lg bg-green-50 border border-green-200 text-green-700 px-4 py-3 text-sm"><?= h($message) ?></div><?php endif; ?>

            <div class="bg-white shadow rounded-xl p-6 mb-6">
                <dl class="grid grid-cols-2 md:grid-cols-3 gap-3 text-sm">
                    <div><dt class="text-slate-400">Phone</dt><dd class="text-slate-700"><?= h((string) ($parent['phone'] ?? '—')) ?></dd></div>
                    <div><dt class="text-slate-400">Email</dt><dd class="text-slate-700"><?= h((string) ($parent['email'] ?? '—')) ?></dd></div>
                    <div><dt class="text-slate-400">National ID</dt><dd class="text-slate-700"><?= h((string) ($parent['national_id'] ?? '—')) ?></dd></div>
                    <div><dt class="text-slate-400">Occupation</dt><dd class="text-slate-700"><?= h((string) ($parent['occupation'] ?? '—')) ?></dd></div>
                    <div class="col-span-2"><dt class="text-slate-400">Address</dt><dd class="text-slate-700"><?= h((string) ($parent['address'] ?? '—')) ?></dd></div>
                </dl>
            </div>

            <div class="bg-white shadow rounded-xl p-6 mb-6">
                <h2 class="text-sm font-semibold text-slate-700 mb-4">Link Another Student</h2>
                <form method="post" class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="id" value="<?= $parentId ?>">
                    <input type="hidden" name="action" value="link">
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-slate-700">Student</label>
                        <select name="student_id" required class="mt-1 w-full rounded-lg border-slate-300">
                            <option value="">Select</option>
                            <?php foreach ($allStudents as $s): ?>
                                <?php if (!in_array($s['id'], $linkedIds, true)): ?>
                                    <option value="<?= (int) $s['id'] ?>"><?= h($s['full_name']) ?> (<?= h($s['student_code']) ?>)</option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Relationship</label>
                        <select name="relationship_type" required class="mt-1 w-full rounded-lg border-slate-300">
                            <?php foreach (RELATIONSHIP_TYPES as $rel): ?>
                                <option value="<?= h($rel) ?>"><?= h(ucfirst($rel)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2.5 font-medium">Link</button>
                    </div>
                    <div class="md:col-span-4 flex items-center gap-3 text-sm text-slate-600">
                        <label class="flex items-center gap-1"><input type="checkbox" name="is_primary_contact" value="1" class="rounded border-slate-300"> Set as primary guardian</label>
                        <label class="flex items-center gap-1"><input type="checkbox" name="is_emergency_contact" value="1" class="rounded border-slate-300"> Emergency contact</label>
                    </div>
                </form>
            </div>

            <div class="bg-white shadow rounded-xl overflow-hidden">
                <div class="px-4 py-3 border-b border-slate-100">
                    <h2 class="text-sm font-semibold text-slate-700">Linked Students</h2>
                </div>
                <table class="w-full text-sm">
                    <thead class="bg-slate-50">
                        <tr class="text-left text-slate-600">
                            <th class="px-4 py-3">Student</th>
                            <th class="px-4 py-3">Relationship</th>
                            <th class="px-4 py-3">Primary</th>
                            <th class="px-4 py-3">Emergency</th>
                            <th class="px-4 py-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (empty($relationships)): ?>
                            <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">No students linked yet.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($relationships as $rel): ?>
                            <tr>
                                <td class="px-4 py-3 font-medium text-slate-800"><a href="/School/modules/students/view.php?id=<?= (int) $rel['student_id'] ?>" class="hover:underline"><?= h((string) $rel['student_name']) ?></a></td>
                                <td class="px-4 py-3 text-slate-600"><?= h(ucfirst($rel['relationship_type'])) ?></td>
                                <td class="px-4 py-3">
                                    <?php if ($rel['is_primary_contact']): ?>
                                        <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-700">Primary</span>
                                    <?php else: ?>
                                        <form method="post">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="id" value="<?= $parentId ?>">
                                            <input type="hidden" name="action" value="set_primary">
                                            <input type="hidden" name="student_id" value="<?= (int) $rel['student_id'] ?>">
                                            <button class="text-xs text-blue-700 hover:underline">Make primary</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3"><?= $rel['is_emergency_contact'] ? 'Yes' : 'No' ?></td>
                                <td class="px-4 py-3">
                                    <form method="post" onsubmit="return confirm('Unlink <?= h((string) $rel['student_name']) ?>?');">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="id" value="<?= $parentId ?>">
                                        <input type="hidden" name="action" value="unlink">
                                        <input type="hidden" name="student_id" value="<?= (int) $rel['student_id'] ?>">
                                        <button class="text-xs text-red-600 hover:underline">Unlink</button>
                                    </form>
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
