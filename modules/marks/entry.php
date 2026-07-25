<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/marks_service.php';
require_once __DIR__ . '/../../app/services/grading_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'marks.enter', false);

$seesAll = marks_user_sees_all($conn, $userId);
$canEditMarks = user_has_permission($conn, $userId, 'marks.enter') || user_has_permission($conn, $userId, 'marks.edit');

$error = '';
$message = '';
$examSubjectId = (int) ($_GET['exam_subject_id'] ?? 0);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } elseif ($examSubjectId <= 0 || !marks_user_can_access_exam_subject($conn, $userId, $examSubjectId)) {
        $error = 'You do not have access to enter marks for this subject.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'save_marks' && $canEditMarks) {
            // Keyed by student_id (not positional index) -- an unchecked
            // HTML checkbox submits nothing at all, so a plain is_absent[]
            // array would desync from student_id[] the moment any student
            // is NOT absent (the common case). Keying every field by
            // student_id keeps each row self-describing regardless of
            // which checkboxes were checked.
            $marksObtained = $_POST['marks_obtained'] ?? [];
            $isAbsent = $_POST['is_absent'] ?? [];
            $remarks = $_POST['remarks'] ?? [];

            $rows = [];
            foreach ($marksObtained as $studentId => $marks) {
                $rows[] = [
                    'student_id' => (int) $studentId,
                    'marks_obtained' => $marks,
                    'is_absent' => !empty($isAbsent[$studentId]),
                    'remarks' => $remarks[$studentId] ?? '',
                ];
            }
            $result = save_mark_entries($conn, $userId, $examSubjectId, $rows);
        } elseif ($action === 'submit_for_review' && $canEditMarks) {
            $result = submit_marks_for_review($conn, $userId, $examSubjectId);
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);

$detail = null;
if ($examSubjectId > 0) {
    // ============================================================
    // Grid mode
    // ============================================================
    if (!marks_user_can_access_exam_subject($conn, $userId, $examSubjectId)) {
        $error = 'You do not have access to enter marks for this subject.';
        $examSubjectId = 0;
    } else {
        $detail = get_exam_subject_detail($conn, $examSubjectId);
        if ($detail === null) {
            $error = 'Exam subject not found.';
            $examSubjectId = 0;
        }
    }
}

if ($examSubjectId > 0 && $detail !== null) {
    $grid = get_mark_entry_grid($conn, $examSubjectId);
    $scale = get_default_grading_scale_for_level($conn, $detail['education_level']);
    $boundaries = $scale !== null ? get_grade_boundaries($conn, $scale['id']) : [];
    $isEditable = $canEditMarks && $detail['is_editable'];

    $historyForEntryId = (int) ($_GET['history_for'] ?? 0);
    $historyRows = $historyForEntryId > 0 ? get_mark_entry_history($conn, $historyForEntryId) : [];

    $statusBadges = [
        'draft' => ['label' => 'Draft', 'class' => 'bg-slate-100 text-slate-700'],
        'submitted' => ['label' => 'Submitted', 'class' => 'bg-blue-100 text-blue-700'],
        'hod_approved' => ['label' => 'HOD Approved', 'class' => 'bg-teal-100 text-teal-700'],
        'rejected' => ['label' => 'Rejected', 'class' => 'bg-red-100 text-red-700'],
        'correction_requested' => ['label' => 'Correction Requested', 'class' => 'bg-amber-100 text-amber-700'],
        'dos_approved' => ['label' => 'DOS Approved', 'class' => 'bg-green-100 text-green-700'],
        'locked' => ['label' => 'Locked', 'class' => 'bg-slate-800 text-white'],
    ];
    $badge = $statusBadges[$detail['submission_status']] ?? $statusBadges['draft'];

    $pageTitle = 'Enter Marks: ' . $detail['subject_name'] . ' - ' . $detail['class_name'];
    require __DIR__ . '/../../app/includes/header.php';
    require __DIR__ . '/../../app/includes/navbar.php';
    ?>
    <div class="flex min-h-screen">
        <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>
        <main class="flex-1 p-6">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h1 class="text-2xl font-bold text-slate-800"><?= h($detail['subject_name']) ?> &middot; <?= h($detail['class_name']) ?></h1>
                    <p class="text-sm text-slate-500"><?= h($detail['exam_name']) ?> (<?= h($detail['exam_type_name']) ?>) &middot; Max marks: <?= h((string) $detail['max_marks']) ?></p>
                </div>
                <div class="flex items-center gap-3">
                    <span class="inline-block px-3 py-1 rounded-full text-xs font-medium <?= h($badge['class']) ?>"><?= h($badge['label']) ?></span>
                    <a href="/School/modules/marks/entry.php" class="text-sm text-blue-700 hover:underline">Back to List</a>
                </div>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <?php if (in_array($detail['submission_status'], ['rejected', 'correction_requested'], true) && ($detail['hod_comments'] || $detail['dos_comments'])): ?>
                <div class="mb-4 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 text-sm">
                    <strong><?= $detail['submission_status'] === 'correction_requested' ? 'Correction requested:' : 'Rejected:' ?></strong>
                    <?= h((string) ($detail['dos_comments'] ?: $detail['hod_comments'])) ?>
                </div>
            <?php endif; ?>

            <?php if ($detail['is_locked']): ?>
                <div class="mb-4 rounded-lg bg-slate-100 border border-slate-300 text-slate-600 px-4 py-3 text-sm">
                    Marks are locked. Ask a Dean of Studies to unlock this subject before editing.
                </div>
            <?php endif; ?>

            <?php if ($historyForEntryId > 0): ?>
                <div class="bg-white shadow rounded-xl p-6 mb-6">
                    <div class="flex items-center justify-between mb-3">
                        <h2 class="text-sm font-semibold text-slate-700">Mark Change History</h2>
                        <a href="?exam_subject_id=<?= $examSubjectId ?>" class="text-xs text-slate-500 hover:underline">Close</a>
                    </div>
                    <?php if (empty($historyRows)): ?>
                        <p class="text-sm text-slate-400">No changes recorded.</p>
                    <?php else: ?>
                        <table class="w-full text-sm">
                            <thead><tr class="text-left text-slate-500"><th class="py-1">Old</th><th class="py-1">New</th><th class="py-1">Changed By</th><th class="py-1">Date</th></tr></thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach ($historyRows as $h): ?>
                                    <tr>
                                        <td class="py-1"><?= $h['old_is_absent'] ? 'ABS' : ($h['old_marks'] !== null ? h((string) $h['old_marks']) : '—') ?></td>
                                        <td class="py-1"><?= $h['new_is_absent'] ? 'ABS' : ($h['new_marks'] !== null ? h((string) $h['new_marks']) : '—') ?></td>
                                        <td class="py-1"><?= h((string) ($h['changed_by_name'] ?? 'Unknown')) ?></td>
                                        <td class="py-1 text-slate-400"><?= h($h['created_at']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="flex flex-wrap items-center gap-3 mb-4">
                <input id="studentSearch" type="text" placeholder="Search student..." class="rounded-lg border-slate-300 text-sm w-64">
                <label class="flex items-center gap-1 text-sm text-slate-600">
                    <input type="checkbox" id="absentOnly"> Absent only
                </label>
                <span id="progressLabel" class="text-xs text-slate-500 ml-auto"></span>
            </div>

            <form method="post" id="marksForm">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <div class="bg-white shadow rounded-xl overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50 sticky top-0">
                            <tr class="text-left text-slate-600">
                                <th class="px-3 py-3">Photo</th>
                                <th class="px-3 py-3">Adm. #</th>
                                <th class="px-3 py-3">Name</th>
                                <th class="px-3 py-3">Gender</th>
                                <th class="px-3 py-3">Marks</th>
                                <th class="px-3 py-3">Absent</th>
                                <th class="px-3 py-3">%</th>
                                <th class="px-3 py-3">Grade</th>
                                <th class="px-3 py-3">Remarks</th>
                                <th class="px-3 py-3">History</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if (empty($grid)): ?>
                                <tr><td colspan="10" class="px-4 py-6 text-center text-slate-400">No students enrolled in this class.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($grid as $row): ?>
                                <tr class="entry-row" data-name="<?= h(mb_strtolower($row['full_name'])) ?>" data-admission="<?= h(mb_strtolower((string) $row['admission_number'])) ?>">
                                    <td class="px-3 py-2">
                                        <img src="/School/modules/students/photo_view.php?id=<?= (int) $row['student_id'] ?>" alt=""
                                             class="w-8 h-8 rounded-full object-cover bg-slate-200"
                                             onerror="this.style.display='none'">
                                    </td>
                                    <td class="px-3 py-2 text-slate-500 font-mono text-xs"><?= h((string) $row['admission_number']) ?></td>
                                    <td class="px-3 py-2 font-medium text-slate-800"><?= h($row['full_name']) ?></td>
                                    <td class="px-3 py-2 text-slate-500 capitalize"><?= h((string) $row['gender']) ?></td>
                                    <td class="px-3 py-2">
                                        <input type="number" step="0.01" min="0" max="<?= h((string) $detail['max_marks']) ?>"
                                               name="marks_obtained[<?= (int) $row['student_id'] ?>]" inputmode="decimal"
                                               value="<?= $row['marks_obtained'] !== null && $row['marks_obtained'] !== '' ? h((string) $row['marks_obtained']) : '' ?>"
                                               class="marks-input w-20 rounded-lg border-slate-300 text-sm"
                                               data-student="<?= (int) $row['student_id'] ?>"
                                               <?= (!$isEditable || $row['is_absent']) ? 'disabled' : '' ?>>
                                    </td>
                                    <td class="px-3 py-2 text-center">
                                        <input type="checkbox" name="is_absent[<?= (int) $row['student_id'] ?>]" value="1" class="absent-checkbox" data-student="<?= (int) $row['student_id'] ?>"
                                               <?= $row['is_absent'] ? 'checked' : '' ?> <?= !$isEditable ? 'disabled' : '' ?>>
                                    </td>
                                    <td class="px-3 py-2 pct-cell text-slate-600" data-student="<?= (int) $row['student_id'] ?>">
                                        <?= ($row['marks_obtained'] !== null && $row['marks_obtained'] !== '') ? number_format(((float) $row['marks_obtained'] / max(0.01, $detail['max_marks'])) * 100, 1) . '%' : '—' ?>
                                    </td>
                                    <td class="px-3 py-2 grade-cell font-medium" data-student="<?= (int) $row['student_id'] ?>">—</td>
                                    <td class="px-3 py-2">
                                        <input type="text" name="remarks[<?= (int) $row['student_id'] ?>]" maxlength="255" value="<?= h((string) ($row['remarks'] ?? '')) ?>"
                                               class="w-32 rounded-lg border-slate-300 text-sm" <?= !$isEditable ? 'disabled' : '' ?>>
                                    </td>
                                    <td class="px-3 py-2">
                                        <?php if ($row['mark_entry_id']): ?>
                                            <a href="?exam_subject_id=<?= $examSubjectId ?>&history_for=<?= (int) $row['mark_entry_id'] ?>" class="text-xs text-blue-700 hover:underline">View</a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($isEditable): ?>
                <div class="flex gap-3 mt-4">
                    <button type="submit" name="action" value="save_marks" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2.5 px-6 font-medium text-sm">Save Draft</button>
                    <button type="submit" name="action" value="submit_for_review" onclick="return confirm('Submit these marks for HOD review? You will not be able to edit them until they are returned.');" class="bg-green-700 hover:bg-green-600 text-white rounded-lg py-2.5 px-6 font-medium text-sm">Submit for Review</button>
                </div>
                <?php endif; ?>
            </form>
        </main>
    </div>
    <?php require __DIR__ . '/../../app/includes/footer.php'; ?>
    <script>
    (function () {
        var maxMarks = <?= json_encode($detail['max_marks']) ?>;
        var boundaries = <?= json_encode($boundaries) ?>;

        function gradeFor(pct) {
            for (var i = 0; i < boundaries.length; i++) {
                var b = boundaries[i];
                if (pct >= parseFloat(b.min_score) && pct <= parseFloat(b.max_score)) {
                    return b.grade_letter;
                }
            }
            return 'N/A';
        }

        function computeRow(studentId) {
            var input = document.querySelector('.marks-input[data-student="' + studentId + '"]');
            var absentBox = document.querySelector('.absent-checkbox[data-student="' + studentId + '"]');
            var pctCell = document.querySelector('.pct-cell[data-student="' + studentId + '"]');
            var gradeCell = document.querySelector('.grade-cell[data-student="' + studentId + '"]');
            if (!input || !pctCell || !gradeCell) { return; }

            if (absentBox && absentBox.checked) {
                pctCell.textContent = '—';
                gradeCell.textContent = 'ABS';
                return;
            }
            var val = parseFloat(input.value);
            if (isNaN(val)) {
                pctCell.textContent = '—';
                gradeCell.textContent = '—';
                return;
            }
            var pct = (val / maxMarks) * 100;
            pctCell.textContent = pct.toFixed(1) + '%';
            gradeCell.textContent = gradeFor(pct);
            if (val > maxMarks || val < 0) {
                input.classList.add('border-red-500', 'bg-red-50');
            } else {
                input.classList.remove('border-red-500', 'bg-red-50');
            }
        }

        document.querySelectorAll('.marks-input').forEach(function (el) {
            computeRow(el.dataset.student);
            el.addEventListener('input', function () { computeRow(el.dataset.student); });
        });
        document.querySelectorAll('.absent-checkbox').forEach(function (el) {
            el.addEventListener('change', function () {
                var input = document.querySelector('.marks-input[data-student="' + el.dataset.student + '"]');
                if (input) {
                    input.disabled = el.checked;
                    if (el.checked) { input.value = ''; }
                }
                computeRow(el.dataset.student);
            });
        });

        // Keyboard navigation across marks inputs, respecting hidden (filtered) rows.
        document.querySelectorAll('.marks-input').forEach(function (el) {
            el.addEventListener('keydown', function (e) {
                if (e.key !== 'ArrowUp' && e.key !== 'ArrowDown' && e.key !== 'Enter') { return; }
                e.preventDefault();
                var visible = Array.from(document.querySelectorAll('.marks-input')).filter(function (i) {
                    return i.closest('.entry-row').style.display !== 'none' && !i.disabled;
                });
                var idx = visible.indexOf(el);
                if (idx === -1) { return; }
                var next = (e.key === 'ArrowUp') ? visible[idx - 1] : visible[idx + 1];
                if (next) { next.focus(); next.select(); }
            });
        });

        function applyFilters() {
            var q = (document.getElementById('studentSearch').value || '').toLowerCase();
            var absentOnly = document.getElementById('absentOnly').checked;
            var visibleCount = 0, filledCount = 0, total = 0;
            document.querySelectorAll('.entry-row').forEach(function (row) {
                var matchesSearch = row.dataset.name.indexOf(q) !== -1 || row.dataset.admission.indexOf(q) !== -1;
                var absentBox = row.querySelector('.absent-checkbox');
                var matchesAbsent = !absentOnly || (absentBox && absentBox.checked);
                var show = matchesSearch && matchesAbsent;
                row.style.display = show ? '' : 'none';
                if (show) { visibleCount++; }

                total++;
                var input = row.querySelector('.marks-input');
                if ((input && input.value !== '') || (absentBox && absentBox.checked)) { filledCount++; }
            });
            var label = document.getElementById('progressLabel');
            if (label) { label.textContent = filledCount + ' / ' + total + ' entered'; }
        }
        document.getElementById('studentSearch').addEventListener('input', applyFilters);
        document.getElementById('absentOnly').addEventListener('change', applyFilters);
        applyFilters();
    })();
    </script>
    <?php
    exit;
}

// ============================================================
// Picker mode
// ============================================================
$search = trim((string) ($_GET['search'] ?? ''));
$statusFilter = (string) ($_GET['status'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));

$filters = ['search' => $search, 'status' => $statusFilter];
if (!$seesAll) {
    $filters['class_subject_ids'] = get_teachable_exam_subjects_for_marks($conn, $userId);
}

$result = get_marks_entry_candidates($conn, $filters, $page, 20);

$statusOptions = [
    '' => 'All Statuses', 'draft' => 'Draft', 'submitted' => 'Submitted', 'hod_approved' => 'HOD Approved',
    'rejected' => 'Rejected', 'correction_requested' => 'Correction Requested', 'dos_approved' => 'DOS Approved', 'locked' => 'Locked',
];
$statusBadges = [
    'draft' => ['label' => 'Draft', 'class' => 'bg-slate-100 text-slate-700'],
    'submitted' => ['label' => 'Submitted', 'class' => 'bg-blue-100 text-blue-700'],
    'hod_approved' => ['label' => 'HOD Approved', 'class' => 'bg-teal-100 text-teal-700'],
    'rejected' => ['label' => 'Rejected', 'class' => 'bg-red-100 text-red-700'],
    'correction_requested' => ['label' => 'Correction Requested', 'class' => 'bg-amber-100 text-amber-700'],
    'dos_approved' => ['label' => 'DOS Approved', 'class' => 'bg-green-100 text-green-700'],
    'locked' => ['label' => 'Locked', 'class' => 'bg-slate-800 text-white'],
];

$pageTitle = 'Enter Marks';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>
    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Enter Marks</h1>
            <?php if (user_has_permission($conn, $userId, 'marks.assessment.create')): ?>
                <a href="/School/modules/marks/create_assessment.php" class="bg-green-700 hover:bg-green-600 text-white rounded-lg px-4 py-2 text-sm font-medium">+ New Assessment</a>
            <?php endif; ?>
        </div>
        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <form method="get" class="flex flex-wrap gap-3 mb-4">
            <input type="text" name="search" value="<?= h($search) ?>" placeholder="Search class, subject or exam..." class="rounded-lg border-slate-300 text-sm w-64">
            <select name="status" class="rounded-lg border-slate-300 text-sm">
                <?php foreach ($statusOptions as $val => $label): ?>
                    <option value="<?= h($val) ?>" <?= $statusFilter === $val ? 'selected' : '' ?>><?= h($label) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
        </form>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Exam</th>
                        <th class="px-4 py-3">Class</th>
                        <th class="px-4 py-3">Subject</th>
                        <th class="px-4 py-3">Progress</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($result['items'])): ?>
                        <tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">No assessments found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($result['items'] as $item): ?>
                        <?php $badge = $statusBadges[$item['submission_status']] ?? $statusBadges['draft']; ?>
                        <tr>
                            <td class="px-4 py-3 text-slate-700"><?= h($item['exam_name']) ?> <span class="text-xs text-slate-400">(<?= h($item['exam_type_name']) ?>)</span></td>
                            <td class="px-4 py-3 text-slate-600"><?= h($item['class_name']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h($item['subject_name']) ?></td>
                            <td class="px-4 py-3 text-slate-500"><?= (int) $item['entered_count'] ?> / <?= (int) $item['roster_count'] ?></td>
                            <td class="px-4 py-3"><span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($badge['class']) ?>"><?= h($badge['label']) ?></span></td>
                            <td class="px-4 py-3">
                                <a href="?exam_subject_id=<?= (int) $item['id'] ?>" class="text-xs text-blue-700 hover:underline font-medium">Enter Marks</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($result['total_pages'] > 1): ?>
            <div class="flex justify-center gap-2 mt-4 text-sm">
                <?php for ($p = 1; $p <= $result['total_pages']; $p++): ?>
                    <a href="?page=<?= $p ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($statusFilter) ?>"
                       class="px-3 py-1 rounded-lg <?= $p === $result['page'] ? 'bg-blue-800 text-white' : 'bg-white border border-slate-200 text-slate-600' ?>"><?= $p ?></a>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
