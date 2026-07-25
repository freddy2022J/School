<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/discipline_suspension_service.php';
require_once __DIR__ . '/../../app/services/academic_service.php';
require_once __DIR__ . '/../../app/services/student_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'discipline.suspension.create', false);

$error = '';
$search = trim((string) ($_GET['search'] ?? ''));
$searchResults = $search !== '' ? get_students($conn, ['search' => $search], 1, 15)['items'] : [];

$selectedStudentId = (int) ($_GET['student_id'] ?? 0);
$selectedStudent = $selectedStudentId > 0 ? get_student($conn, $selectedStudentId) : null;
$caseId = (int) ($_GET['case_id'] ?? 0) ?: null;
$prefilledTermId = (int) ($_GET['term_id'] ?? 0);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = create_discipline_suspension($conn, $userId, $_POST);

        if (!empty($result['success'])) {
            redirect_to('/School/modules/discipline_suspensions/view.php?id=' . (int) $result['data']['id']);
        }

        $error = (string) ($result['message'] ?? 'Unable to create suspension.');
    }
}

$years = get_academic_years($conn);
$allTerms = [];
foreach ($years as $y) {
    foreach (get_terms_for_year($conn, (int) $y['id']) as $t) {
        $t['year_name'] = $y['name'];
        $allTerms[] = $t;
    }
}
$currentTerm = get_current_term($conn);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Create Suspension';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Create Suspension</h1>
                <a href="/School/modules/discipline_suspensions/index.php" class="text-blue-700 hover:underline text-sm">Back to Suspensions</a>
            </div>

            <?php if ($error !== ''): ?>
                <div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div>
            <?php endif; ?>

            <?php if ($selectedStudent === null): ?>
                <div class="bg-white shadow rounded-xl p-6">
                    <h2 class="text-sm font-semibold text-slate-700 mb-4">Find Student</h2>
                    <form method="get" class="flex gap-2 mb-4">
                        <input type="text" name="search" value="<?= h($search) ?>" placeholder="Search by admission number or name..." class="flex-1 rounded-lg border-slate-300 text-sm">
                        <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Search</button>
                    </form>
                    <?php if (!empty($searchResults)): ?>
                        <table class="w-full text-sm">
                            <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Admission No.</th><th class="px-4 py-3">Name</th><th class="px-4 py-3">Class</th><th class="px-4 py-3"></th></tr></thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach ($searchResults as $s): ?>
                                    <tr>
                                        <td class="px-4 py-3 font-mono text-xs text-slate-500"><?= h((string) ($s['admission_number'] ?? $s['student_code'])) ?></td>
                                        <td class="px-4 py-3 font-medium text-slate-800"><?= h($s['full_name']) ?></td>
                                        <td class="px-4 py-3 text-slate-600"><?= h((string) ($s['class_name'] ?? '—')) ?></td>
                                        <td class="px-4 py-3 text-right"><a href="?student_id=<?= (int) $s['id'] ?>" class="text-blue-700 hover:underline text-xs">Select</a></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php elseif ($search !== ''): ?>
                        <p class="text-sm text-slate-400">No matching students found.</p>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <form method="post" class="bg-white shadow rounded-xl p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="student_id" value="<?= (int) $selectedStudent['id'] ?>">
                    <?php if ($caseId): ?><input type="hidden" name="case_id" value="<?= (int) $caseId ?>"><?php endif; ?>

                    <div class="md:col-span-2 rounded-lg border border-slate-200 p-3 flex items-center justify-between">
                        <div>
                            <div class="font-semibold text-slate-800"><?= h($selectedStudent['full_name']) ?></div>
                            <div class="text-xs text-slate-500"><?= h((string) ($selectedStudent['admission_number'] ?? '—')) ?> &middot; <?= h((string) ($selectedStudent['class_name'] ?? '—')) ?></div>
                        </div>
                        <a href="/School/modules/discipline_suspensions/create.php" class="text-xs text-blue-700 hover:underline">Change</a>
                    </div>

                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-slate-700">Term *</label>
                        <select name="term_id" required class="mt-1 w-full rounded-lg border-slate-300">
                            <?php foreach ($allTerms as $term): ?>
                                <option value="<?= (int) $term['id'] ?>" <?= ($prefilledTermId ?: ($currentTerm['id'] ?? 0)) === (int) $term['id'] ? 'selected' : '' ?>><?= h($term['year_name']) ?> &middot; <?= h($term['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-slate-700">Reason *</label>
                        <input name="reason" required maxlength="255" class="mt-1 w-full rounded-lg border-slate-300">
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-slate-700">Description</label>
                        <textarea name="description" rows="3" class="mt-1 w-full rounded-lg border-slate-300"></textarea>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Start Date *</label>
                        <input type="date" name="start_date" id="startDate" required value="<?= h(date('Y-m-d')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">End Date *</label>
                        <input type="date" name="end_date" required class="mt-1 w-full rounded-lg border-slate-300">
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-slate-700">Conditions for Return</label>
                        <textarea name="conditions_for_return" rows="2" maxlength="500" class="mt-1 w-full rounded-lg border-slate-300"></textarea>
                    </div>
                    <div class="md:col-span-2">
                        <label class="flex items-center gap-2 text-sm text-slate-700">
                            <input type="checkbox" name="parent_meeting_required" value="1"> Parent meeting required
                        </label>
                    </div>
                    <p class="md:col-span-2 text-xs text-slate-400">This creates a suspension request pending Director/Super Admin approval.</p>

                    <div class="md:col-span-2 flex justify-end pt-2 border-t border-slate-100">
                        <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-5 py-2.5 font-medium">Submit Suspension Request</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
