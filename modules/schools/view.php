<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'schools.view', false);
$canManage = user_has_permission($conn, $userId, 'schools.manage');

$schoolId = (int) ($_GET['id'] ?? ($_POST['school_id'] ?? 0));
$school = get_school($conn, $schoolId);
if ($school === null) {
    http_response_code(404);
    exit('School not found.');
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
        $result = set_school_status($conn, $userId, $schoolId, (string) ($_POST['status'] ?? ''));
        if (!empty($result['success'])) {
            $message = (string) $result['message'];
            $school = get_school($conn, $schoolId);
        } else {
            $error = (string) ($result['message'] ?? 'Unable to update status.');
        }
    }
}

$statusBadge = [
    'active' => 'bg-green-100 text-green-700',
    'pending' => 'bg-amber-100 text-amber-700',
    'suspended' => 'bg-red-100 text-red-700',
    'expired' => 'bg-slate-200 text-slate-600',
];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = $school['name'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-4xl mx-auto">
            <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
                <div class="flex items-center gap-3">
                    <?php if (!empty($school['logo_path'])): ?>
                        <img src="<?= h($school['logo_path']) ?>" alt="" class="h-12 w-12 rounded-lg object-cover border border-slate-200">
                    <?php else: ?>
                        <div class="h-12 w-12 rounded-lg bg-blue-100 text-blue-700 flex items-center justify-center font-bold">
                            <?= h(mb_strtoupper(mb_substr($school['name'], 0, 1))) ?>
                        </div>
                    <?php endif; ?>
                    <div>
                        <h1 class="text-2xl font-bold text-slate-800"><?= h($school['name']) ?></h1>
                        <div class="text-sm text-slate-500"><?= h($school['code']) ?></div>
                    </div>
                </div>
                <a href="/School/modules/schools/index.php" class="text-blue-700 hover:underline text-sm">Back to Schools</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <div class="bg-white shadow rounded-xl p-6 mb-4">
                <div class="flex items-center justify-between mb-4">
                    <span class="inline-block px-3 py-1 rounded-full text-sm font-medium <?= h($statusBadge[$school['status']] ?? 'bg-slate-100 text-slate-600') ?>">
                        <?= h(ucfirst($school['status'])) ?>
                    </span>

                    <?php if ($canManage): ?>
                    <div class="flex gap-2">
                        <?php foreach (['active' => 'Activate', 'suspended' => 'Suspend', 'expired' => 'Mark Expired'] as $statusValue => $label): ?>
                            <?php if ($school['status'] !== $statusValue): ?>
                            <form method="post" class="inline" onsubmit="return confirm('<?= h($label) ?> this school?');">
                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                <input type="hidden" name="status" value="<?= h($statusValue) ?>">
                                <button class="text-xs px-3 py-1.5 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-50"><?= h($label) ?></button>
                            </form>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <a href="/School/modules/schools/edit.php?id=<?= (int) $school['id'] ?>"
                           class="text-xs px-3 py-1.5 rounded-lg bg-blue-800 hover:bg-blue-700 text-white">Edit</a>
                    </div>
                    <?php endif; ?>
                </div>

                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-3 text-sm">
                    <div>
                        <dt class="text-slate-500">School Level</dt>
                        <dd class="text-slate-800 font-medium"><?= h(ucfirst($school['school_level'])) ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Ownership</dt>
                        <dd class="text-slate-800 font-medium"><?= h(ucfirst($school['ownership'])) ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Registration Number</dt>
                        <dd class="text-slate-800 font-medium"><?= h((string) ($school['registration_number'] ?? '—')) ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Created</dt>
                        <dd class="text-slate-800 font-medium"><?= h($school['created_at']) ?></dd>
                    </div>

                    <div class="sm:col-span-2 border-t border-slate-100 pt-3 mt-1">
                        <dt class="text-slate-500 mb-1">Address</dt>
                        <dd class="text-slate-800">
                            <?= h(implode(', ', array_filter([$school['village'], $school['cell'], $school['sector'], $school['district'], $school['province']]))) ?>
                        </dd>
                    </div>

                    <div>
                        <dt class="text-slate-500">Phone</dt>
                        <dd class="text-slate-800 font-medium"><?= h((string) ($school['phone'] ?? '—')) ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Email</dt>
                        <dd class="text-slate-800 font-medium"><?= h((string) ($school['email'] ?? '—')) ?></dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-slate-500">Website</dt>
                        <dd class="text-slate-800 font-medium"><?= h((string) ($school['website'] ?? '—')) ?></dd>
                    </div>

                    <div class="sm:col-span-2 border-t border-slate-100 pt-3 mt-1">
                        <dt class="text-slate-500 mb-1">Administration</dt>
                        <dd class="text-slate-800">
                            Director: <?= h((string) ($school['director_name'] ?? '—')) ?> &middot;
                            DOS: <?= h((string) ($school['dos_name'] ?? '—')) ?> &middot;
                            Accountant: <?= h((string) ($school['accountant_name'] ?? '—')) ?>
                        </dd>
                    </div>
                </dl>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
