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
    'closed' => 'bg-slate-300 text-slate-700',
];
$enumLabel = fn (string $v) => ucwords(str_replace('_', ' ', $v));

$currentYear = get_current_academic_year($conn);
$currentTerm = get_current_term($conn);
$activity = get_school_activity($conn, $schoolId, 15);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = $school['name'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-5xl mx-auto">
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
                        <div class="text-sm text-slate-500"><?= h($school['code']) ?><?= !empty($school['motto']) ? ' · "' . h($school['motto']) . '"' : '' ?></div>
                    </div>
                </div>
                <div class="flex items-center gap-3 text-sm">
                    <a href="/School/modules/schools/logo.php?id=<?= $schoolId ?>" class="text-blue-700 hover:underline">Logo</a>
                    <a href="/School/modules/schools/index.php" class="text-blue-700 hover:underline">Back to Schools</a>
                </div>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <div class="bg-white shadow rounded-xl p-6 mb-4">
                <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
                    <span class="inline-block px-3 py-1 rounded-full text-sm font-medium <?= h($statusBadge[$school['status']] ?? 'bg-slate-100 text-slate-600') ?>">
                        <?= h($enumLabel($school['status'])) ?>
                    </span>

                    <?php if ($canManage): ?>
                    <div class="flex gap-2 flex-wrap">
                        <?php foreach (['active' => 'Activate', 'suspended' => 'Suspend', 'closed' => 'Close', 'expired' => 'Mark Expired'] as $statusValue => $label): ?>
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
                        <dt class="text-slate-500">School Type</dt>
                        <dd class="text-slate-800 font-medium"><?= h($enumLabel($school['school_type'])) ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Education Level</dt>
                        <dd class="text-slate-800 font-medium"><?= h($enumLabel($school['education_level'])) ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Ownership</dt>
                        <dd class="text-slate-800 font-medium"><?= h($enumLabel($school['ownership'])) ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Registration Number</dt>
                        <dd class="text-slate-800 font-medium"><?= h((string) ($school['registration_number'] ?? '—')) ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Ministry Reg. Number</dt>
                        <dd class="text-slate-800 font-medium"><?= h((string) ($school['ministry_registration_number'] ?? '—')) ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Created</dt>
                        <dd class="text-slate-800 font-medium"><?= h($school['created_at']) ?></dd>
                    </div>

                    <?php if (!empty($school['vision']) || !empty($school['mission']) || !empty($school['description'])): ?>
                    <div class="sm:col-span-2 border-t border-slate-100 pt-3 mt-1 space-y-2">
                        <?php if (!empty($school['description'])): ?><dd class="text-slate-700"><?= h($school['description']) ?></dd><?php endif; ?>
                        <?php if (!empty($school['vision'])): ?><dd class="text-slate-500"><span class="font-medium text-slate-600">Vision:</span> <?= h($school['vision']) ?></dd><?php endif; ?>
                        <?php if (!empty($school['mission'])): ?><dd class="text-slate-500"><span class="font-medium text-slate-600">Mission:</span> <?= h($school['mission']) ?></dd><?php endif; ?>
                    </div>
                    <?php endif; ?>

                    <div class="sm:col-span-2 border-t border-slate-100 pt-3 mt-1">
                        <dt class="text-slate-500 mb-1">Address</dt>
                        <dd class="text-slate-800">
                            <?= h(implode(', ', array_filter([$school['building_name'], $school['street'], $school['village'], $school['cell'], $school['sector'], $school['district'], $school['province'], $school['country']]))) ?>
                            <?php if (!empty($school['google_maps_link'])): ?>
                                &middot; <a href="<?= h($school['google_maps_link']) ?>" target="_blank" rel="noopener" class="text-blue-700 hover:underline">Map</a>
                            <?php endif; ?>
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
                    <div>
                        <dt class="text-slate-500">Website</dt>
                        <dd class="text-slate-800 font-medium"><?= h((string) ($school['website'] ?? '—')) ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Emergency Contact</dt>
                        <dd class="text-slate-800 font-medium"><?= h((string) ($school['emergency_contact'] ?? '—')) ?></dd>
                    </div>

                    <div class="sm:col-span-2 border-t border-slate-100 pt-3 mt-1">
                        <dt class="text-slate-500 mb-1">Regional Settings</dt>
                        <dd class="text-slate-800">
                            <?= h($enumLabel($school['language'])) ?> &middot; <?= h($school['currency']) ?> &middot; <?= h($school['timezone']) ?> &middot; <?= h($school['date_format']) ?>, <?= h($school['time_format']) ?>
                        </dd>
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

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <div class="bg-white shadow rounded-xl p-5">
                    <h2 class="text-sm font-semibold text-slate-700 mb-3">Academic Snapshot</h2>
                    <?php if ($currentYear !== null): ?>
                        <p class="text-sm text-slate-600">Academic Year: <span class="font-medium text-slate-800"><?= h($currentYear['name']) ?></span></p>
                    <?php else: ?>
                        <p class="text-sm text-slate-400">No current academic year set.</p>
                    <?php endif; ?>
                    <?php if ($currentTerm !== null): ?>
                        <p class="text-sm text-slate-600 mt-1">Current Term: <span class="font-medium text-slate-800"><?= h($currentTerm['name']) ?></span> (<?= h($currentTerm['start_date']) ?> – <?= h($currentTerm['end_date']) ?>)</p>
                    <?php else: ?>
                        <p class="text-sm text-slate-400 mt-1">No current term set.</p>
                    <?php endif; ?>
                    <a href="/School/modules/academic_years/index.php" class="inline-block mt-3 text-sm text-blue-700 hover:underline">Manage Academic Years &rarr;</a>
                </div>

                <div class="bg-white shadow rounded-xl overflow-hidden">
                    <div class="px-4 py-3 bg-slate-50 border-b border-slate-100">
                        <h2 class="text-sm font-semibold text-slate-700">Recent Activity</h2>
                    </div>
                    <ul class="divide-y divide-slate-100 max-h-56 overflow-y-auto">
                        <?php if (empty($activity)): ?>
                            <li class="px-4 py-4 text-sm text-slate-400 text-center">No activity recorded.</li>
                        <?php endif; ?>
                        <?php foreach ($activity as $entry): ?>
                            <li class="px-4 py-2.5 text-sm">
                                <span class="font-medium text-slate-800"><?= h($entry['actor']) ?></span>
                                <span class="text-slate-500"><?= h(strtolower(str_replace('_', ' ', $entry['action']))) ?></span>
                                <span class="block text-xs text-slate-400"><?= h($entry['created_at']) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
