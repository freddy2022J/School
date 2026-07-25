<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/discipline_report_service.php';
require_once __DIR__ . '/../../app/services/class_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'discipline.report.view', false);
$canExport = user_has_permission($conn, $userId, 'discipline.export');

const DISCIPLINE_REPORT_TYPES = [
    'case' => 'Discipline Case Report',
    'warning' => 'Warning Report',
    'suspension' => 'Suspension Report',
    'behavior' => 'Behavior Report',
    'student' => 'Student Discipline Report',
    'class' => 'Class Discipline Report',
    'department' => 'Department Discipline Report',
    'parent_notification' => 'Parent Notification Report',
    'followup' => 'Follow-up Report',
    'school_summary' => 'School Discipline Summary (Analytics)',
];

$reportType = (string) ($_GET['report'] ?? 'school_summary');
if (!array_key_exists($reportType, DISCIPLINE_REPORT_TYPES)) {
    $reportType = 'school_summary';
}

$classes = get_classes($conn);
$filters = [
    'class_id' => (string) ($_GET['class_id'] ?? ''),
    'status' => (string) ($_GET['status'] ?? ''),
    'date_from' => (string) ($_GET['date_from'] ?? ''),
    'date_to' => (string) ($_GET['date_to'] ?? ''),
];

$rows = [];
$summary = null;

switch ($reportType) {
    case 'case':
        $rows = get_case_report($conn, $filters);
        break;
    case 'warning':
        $rows = get_warning_report($conn, $filters);
        break;
    case 'suspension':
        $rows = get_suspension_report($conn, $filters);
        break;
    case 'behavior':
        $rows = get_behavior_report($conn, $filters);
        break;
    case 'student':
        $rows = get_student_discipline_report($conn, $filters);
        break;
    case 'class':
        $rows = get_class_discipline_report($conn);
        break;
    case 'department':
        $rows = get_department_discipline_report($conn);
        break;
    case 'parent_notification':
        $rows = get_parent_notification_report($conn, $filters);
        break;
    case 'followup':
        $rows = get_followup_report($conn, $filters);
        break;
    case 'school_summary':
        $summary = get_school_discipline_summary($conn);
        break;
}

if ($canExport && ($_GET['export'] ?? '') === 'csv' && !empty($rows) && isset($rows[0]) && is_array($rows[0])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $reportType . '_report.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, array_keys($rows[0]));
    foreach ($rows as $r) {
        fputcsv($out, array_map(fn ($v) => is_array($v) ? json_encode($v) : $v, $r));
    }
    fclose($out);
    exit;
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Discipline Reports';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Discipline Reports</h1>
            <?php if ($canExport && !empty($rows) && isset($rows[0]) && is_array($rows[0])): ?>
                <a href="?<?= h(http_build_query(array_merge($filters, ['report' => $reportType, 'export' => 'csv']))) ?>" class="text-sm text-blue-700 hover:underline">Export CSV</a>
            <?php endif; ?>
        </div>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            <select name="report" class="rounded-lg border-slate-300 text-sm lg:col-span-2">
                <?php foreach (DISCIPLINE_REPORT_TYPES as $key => $label): ?>
                    <option value="<?= h($key) ?>" <?= $reportType === $key ? 'selected' : '' ?>><?= h($label) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="class_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All classes</option>
                <?php foreach ($classes as $cls): ?>
                    <option value="<?= (int) $cls['id'] ?>" <?= $filters['class_id'] === (string) $cls['id'] ? 'selected' : '' ?>><?= h($cls['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="date" name="date_from" value="<?= h($filters['date_from']) ?>" class="rounded-lg border-slate-300 text-sm" title="From date">
            <input type="date" name="date_to" value="<?= h($filters['date_to']) ?>" class="rounded-lg border-slate-300 text-sm" title="To date">
            <div class="lg:col-span-5 flex justify-end">
                <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Run Report</button>
            </div>
        </form>

        <?php if ($reportType === 'school_summary' && $summary !== null): ?>
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-6">
                <div class="bg-white rounded-xl p-5 shadow-sm ring-1 ring-black/5">
                    <h2 class="text-sm font-semibold text-slate-700 mb-4">Cases by Category</h2>
                    <?php $max = empty($summary['by_category']) ? 1 : max($summary['by_category']); ?>
                    <div class="space-y-2">
                        <?php foreach ($summary['by_category'] as $label => $value): ?>
                            <div class="flex items-center gap-3">
                                <div class="w-36 flex-shrink-0 text-sm text-slate-600 truncate"><?= h($label) ?></div>
                                <div class="flex-1 h-5 bg-slate-100 rounded"><div class="h-5 bg-[#d03b3b] rounded-r" style="width: <?= (int) round(($value / $max) * 100) ?>%"></div></div>
                                <div class="w-8 flex-shrink-0 text-xs font-medium text-slate-800 text-right"><?= (int) $value ?></div>
                            </div>
                        <?php endforeach; ?>
                        <?php if (empty($summary['by_category'])): ?><p class="text-sm text-slate-400">No cases recorded yet.</p><?php endif; ?>
                    </div>
                </div>

                <div class="bg-white rounded-xl p-5 shadow-sm ring-1 ring-black/5">
                    <h2 class="text-sm font-semibold text-slate-700 mb-4">Cases by Severity</h2>
                    <?php $sevColors = ['low' => '#94a3b8', 'medium' => '#fab219', 'high' => '#f97316', 'critical' => '#d03b3b']; $maxSev = max(1, ...array_values($summary['by_severity'])); ?>
                    <div class="space-y-2">
                        <?php foreach ($summary['by_severity'] as $label => $value): ?>
                            <div class="flex items-center gap-3">
                                <div class="w-24 flex-shrink-0 text-sm text-slate-600 capitalize"><?= h($label) ?></div>
                                <div class="flex-1 h-5 bg-slate-100 rounded"><div class="h-5 rounded-r" style="width: <?= (int) round(($value / $maxSev) * 100) ?>%; background-color: <?= h($sevColors[$label]) ?>"></div></div>
                                <div class="w-8 flex-shrink-0 text-xs font-medium text-slate-800 text-right"><?= (int) $value ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="bg-white rounded-xl p-5 shadow-sm ring-1 ring-black/5">
                    <h2 class="text-sm font-semibold text-slate-700 mb-4">Monthly Trend</h2>
                    <?php $maxTrend = empty($summary['monthly_trend']) ? 1 : max($summary['monthly_trend']); ?>
                    <div class="space-y-2">
                        <?php foreach ($summary['monthly_trend'] as $month => $value): ?>
                            <div class="flex items-center gap-3">
                                <div class="w-16 flex-shrink-0 text-xs text-slate-500"><?= h($month) ?></div>
                                <div class="flex-1 h-4 bg-slate-100 rounded"><div class="h-4 bg-[#2a78d6] rounded-r" style="width: <?= (int) round(($value / $maxTrend) * 100) ?>%"></div></div>
                                <div class="w-8 flex-shrink-0 text-xs font-medium text-slate-800 text-right"><?= (int) $value ?></div>
                            </div>
                        <?php endforeach; ?>
                        <?php if (empty($summary['monthly_trend'])): ?><p class="text-sm text-slate-400">No cases in the last 6 months.</p><?php endif; ?>
                    </div>
                </div>

                <div class="bg-white rounded-xl p-5 shadow-sm ring-1 ring-black/5">
                    <h2 class="text-sm font-semibold text-slate-700 mb-4">Positive Behavior Statistics</h2>
                    <?php $maxBehavior = empty($summary['behavior_statistics']) ? 1 : max($summary['behavior_statistics']); ?>
                    <div class="space-y-2">
                        <?php foreach ($summary['behavior_statistics'] as $label => $value): ?>
                            <div class="flex items-center gap-3">
                                <div class="w-36 flex-shrink-0 text-sm text-slate-600 truncate"><?= h($label) ?></div>
                                <div class="flex-1 h-5 bg-slate-100 rounded"><div class="h-5 bg-[#0ca30c] rounded-r" style="width: <?= (int) round(($value / $maxBehavior) * 100) ?>%"></div></div>
                                <div class="w-8 flex-shrink-0 text-xs font-medium text-slate-800 text-right"><?= (int) $value ?></div>
                            </div>
                        <?php endforeach; ?>
                        <?php if (empty($summary['behavior_statistics'])): ?><p class="text-sm text-slate-400">No behavior records yet.</p><?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-xl p-5 shadow-sm ring-1 ring-black/5">
                <h2 class="text-sm font-semibold text-slate-700 mb-4">Repeat Offenders (3+ cases)</h2>
                <?php if (empty($summary['repeat_offenders'])): ?>
                    <p class="text-sm text-slate-400">No repeat offenders.</p>
                <?php else: ?>
                    <table class="w-full text-sm">
                        <thead><tr class="text-left text-slate-500"><th class="py-2">Student</th><th class="py-2">Admission No.</th><th class="py-2">Class</th><th class="py-2 text-right">Cases</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($summary['repeat_offenders'] as $r): ?>
                                <tr>
                                    <td class="py-2 font-medium text-slate-800"><?= h($r['full_name']) ?></td>
                                    <td class="py-2 text-slate-500"><?= h((string) ($r['admission_number'] ?? '')) ?></td>
                                    <td class="py-2 text-slate-600"><?= h((string) ($r['class_name'] ?? '—')) ?></td>
                                    <td class="py-2 text-right font-medium text-red-700"><?= (int) $r['case_count'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($reportType === 'class' || $reportType === 'department'): ?>
        <div class="bg-white shadow rounded-xl p-5">
            <?php $max = empty($rows) ? 1 : max($rows); ?>
            <?php if (empty($rows)): ?><p class="text-sm text-slate-400">No data found.</p><?php endif; ?>
            <div class="space-y-2">
                <?php foreach ($rows as $label => $value): ?>
                    <div class="flex items-center gap-3">
                        <div class="w-40 flex-shrink-0 text-sm text-slate-600 truncate"><?= h((string) $label) ?></div>
                        <div class="flex-1 h-5 bg-slate-100 rounded"><div class="h-5 bg-[#2a78d6] rounded-r" style="width: <?= (int) round(($value / $max) * 100) ?>%"></div></div>
                        <div class="w-8 flex-shrink-0 text-xs font-medium text-slate-800 text-right"><?= (int) $value ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if (in_array($reportType, ['case', 'warning', 'suspension', 'behavior', 'student', 'parent_notification', 'followup'], true)): ?>
        <div class="bg-white shadow rounded-xl overflow-x-auto">
            <?php if (empty($rows)): ?>
                <div class="px-4 py-8 text-center text-slate-400">No data found for this report/filter combination.</div>
            <?php elseif ($reportType === 'case'): ?>
                <table class="w-full text-sm">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Case No.</th><th class="px-4 py-3">Student</th><th class="px-4 py-3">Category</th><th class="px-4 py-3">Severity</th><th class="px-4 py-3">Date</th><th class="px-4 py-3">Status</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs text-slate-500"><?= h($r['case_number']) ?></td>
                                <td class="px-4 py-3 font-medium text-slate-800"><?= h($r['student_full_name']) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h($r['category_name']) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h(ucfirst($r['severity'])) ?></td>
                                <td class="px-4 py-3 text-slate-500"><?= h($r['incident_date']) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h(ucwords(str_replace('_', ' ', $r['status']))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php elseif ($reportType === 'warning'): ?>
                <table class="w-full text-sm">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Warning No.</th><th class="px-4 py-3">Student</th><th class="px-4 py-3">Type</th><th class="px-4 py-3">Date</th><th class="px-4 py-3">Status</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs text-slate-500"><?= h($r['warning_number']) ?></td>
                                <td class="px-4 py-3 font-medium text-slate-800"><?= h($r['student_full_name']) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h(ucfirst($r['warning_type'])) ?></td>
                                <td class="px-4 py-3 text-slate-500"><?= h($r['warning_date']) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h(ucfirst($r['status'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php elseif ($reportType === 'suspension'): ?>
                <table class="w-full text-sm">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Suspension No.</th><th class="px-4 py-3">Student</th><th class="px-4 py-3">Start</th><th class="px-4 py-3">End</th><th class="px-4 py-3">Days</th><th class="px-4 py-3">Status</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs text-slate-500"><?= h($r['suspension_number']) ?></td>
                                <td class="px-4 py-3 font-medium text-slate-800"><?= h($r['student_full_name']) ?></td>
                                <td class="px-4 py-3 text-slate-500"><?= h($r['start_date']) ?></td>
                                <td class="px-4 py-3 text-slate-500"><?= h($r['end_date']) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= (int) $r['days_suspended'] ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h(ucfirst($r['effective_status'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php elseif ($reportType === 'behavior'): ?>
                <table class="w-full text-sm">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Student</th><th class="px-4 py-3">Type</th><th class="px-4 py-3">Award</th><th class="px-4 py-3">Recorded By</th><th class="px-4 py-3">Date</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td class="px-4 py-3 font-medium text-slate-800"><?= h($r['student_full_name']) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h($r['category_name']) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h((string) ($r['reward_name'] ?? '—')) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h((string) ($r['recorded_by_name'] ?? '—')) ?></td>
                                <td class="px-4 py-3 text-slate-500"><?= h(date('Y-m-d', strtotime($r['created_at']))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php elseif ($reportType === 'student'): ?>
                <table class="w-full text-sm">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Student</th><th class="px-4 py-3">Class</th><th class="px-4 py-3">Cases</th><th class="px-4 py-3">Warnings</th><th class="px-4 py-3">Suspensions</th><th class="px-4 py-3">Behavior</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td class="px-4 py-3 font-medium text-slate-800"><?= h($r['full_name']) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h((string) ($r['class_name'] ?? '—')) ?></td>
                                <td class="px-4 py-3 text-red-700"><?= (int) $r['case_count'] ?></td>
                                <td class="px-4 py-3 text-amber-700"><?= (int) $r['warning_count'] ?></td>
                                <td class="px-4 py-3 text-red-700"><?= (int) $r['suspension_count'] ?></td>
                                <td class="px-4 py-3 text-green-700"><?= (int) $r['behavior_count'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php elseif ($reportType === 'parent_notification'): ?>
                <table class="w-full text-sm">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Student</th><th class="px-4 py-3">Subject</th><th class="px-4 py-3">Event</th><th class="px-4 py-3">Date</th><th class="px-4 py-3">Read</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td class="px-4 py-3 font-medium text-slate-800"><?= h((string) $r['student_full_name']) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h($r['subject']) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h(ucwords(str_replace('_', ' ', $r['event_type']))) ?></td>
                                <td class="px-4 py-3 text-slate-500"><?= h(date('Y-m-d', strtotime($r['created_at']))) ?></td>
                                <td class="px-4 py-3"><?= $r['is_read'] ? 'Yes' : 'No' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php elseif ($reportType === 'followup'): ?>
                <table class="w-full text-sm">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Student</th><th class="px-4 py-3">Case</th><th class="px-4 py-3">Responsible Staff</th><th class="px-4 py-3">Follow-up Date</th><th class="px-4 py-3">Status</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td class="px-4 py-3 font-medium text-slate-800"><?= h($r['student_full_name']) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h($r['case_number']) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h((string) ($r['responsible_staff_name'] ?? '—')) ?></td>
                                <td class="px-4 py-3 text-slate-500"><?= h((string) ($r['follow_up_date'] ?? '—')) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h(ucfirst($r['status'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
