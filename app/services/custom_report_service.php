<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';

// Custom Reports use a fixed whitelist of sources/columns/filters, never a
// freeform table/column picker -- letting a user choose arbitrary tables or
// columns to build a raw query is a SQL-injection surface this codebase
// never opens anywhere else, and the spec's own security requirements
// (prepared statements, server-side validation) rule it out. Every SELECT
// expression and filter clause below is a fixed string from this file, never
// concatenated from user input -- only which of them to include is
// user-chosen.

const CUSTOM_REPORT_SOURCES = [
    'students' => [
        'label' => 'Students',
        'base_sql' => "FROM students s
            LEFT JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
            LEFT JOIN classes c ON c.id = e.class_id
            WHERE s.is_deleted = 0",
        'columns' => [
            'admission_number' => ['label' => 'Admission No.', 'expr' => 's.admission_number'],
            'full_name' => ['label' => 'Full Name', 'expr' => "CONCAT_WS(' ', s.first_name, s.last_name)"],
            'gender' => ['label' => 'Gender', 'expr' => 's.gender'],
            'status' => ['label' => 'Status', 'expr' => 's.status'],
            'class_name' => ['label' => 'Class', 'expr' => 'c.name'],
            'date_of_birth' => ['label' => 'Date of Birth', 'expr' => 's.date_of_birth'],
        ],
        'filters' => [
            'gender' => ['label' => 'Gender', 'column' => 's.gender', 'type' => 'select', 'options' => ['male', 'female', 'other']],
            'status' => ['label' => 'Status', 'column' => 's.status', 'type' => 'select', 'options' => ['active', 'transferred', 'graduated', 'withdrawn', 'archived']],
            'class_id' => ['label' => 'Class', 'column' => 'e.class_id', 'type' => 'class'],
        ],
    ],
    'attendance' => [
        'label' => 'Attendance',
        'base_sql' => "FROM student_attendance sa
            JOIN students s ON s.id = sa.student_id
            JOIN attendance_sessions ses ON ses.id = sa.session_id
            JOIN classes c ON c.id = ses.class_id
            JOIN attendance_statuses st ON st.id = sa.status_id
            WHERE sa.is_deleted = 0 AND ses.is_deleted = 0",
        'columns' => [
            'admission_number' => ['label' => 'Admission No.', 'expr' => 's.admission_number'],
            'full_name' => ['label' => 'Student', 'expr' => "CONCAT_WS(' ', s.first_name, s.last_name)"],
            'class_name' => ['label' => 'Class', 'expr' => 'c.name'],
            'session_date' => ['label' => 'Date', 'expr' => 'ses.session_date'],
            'status_name' => ['label' => 'Status', 'expr' => 'st.name'],
        ],
        'filters' => [
            'date_from' => ['label' => 'From Date', 'column' => 'ses.session_date', 'type' => 'date_from'],
            'date_to' => ['label' => 'To Date', 'column' => 'ses.session_date', 'type' => 'date_to'],
            'class_id' => ['label' => 'Class', 'column' => 'ses.class_id', 'type' => 'class'],
        ],
    ],
    'payments' => [
        'label' => 'Finance / Payments',
        'base_sql' => "FROM payments p
            JOIN students s ON s.id = p.student_id
            LEFT JOIN payment_methods pm ON pm.id = p.payment_method_id
            WHERE p.is_deleted = 0",
        'columns' => [
            'receipt_number' => ['label' => 'Receipt No.', 'expr' => 'p.receipt_number'],
            'full_name' => ['label' => 'Student', 'expr' => "CONCAT_WS(' ', s.first_name, s.last_name)"],
            'amount' => ['label' => 'Amount', 'expr' => 'p.amount'],
            'payment_date' => ['label' => 'Payment Date', 'expr' => 'p.payment_date'],
            'method_name' => ['label' => 'Method', 'expr' => 'pm.name'],
        ],
        'filters' => [
            'date_from' => ['label' => 'From Date', 'column' => 'p.payment_date', 'type' => 'date_from'],
            'date_to' => ['label' => 'To Date', 'column' => 'p.payment_date', 'type' => 'date_to'],
        ],
    ],
    'discipline_cases' => [
        'label' => 'Discipline Cases',
        'base_sql' => "FROM discipline_cases dc
            JOIN students s ON s.id = dc.student_id
            LEFT JOIN discipline_categories cat ON cat.id = dc.category_id
            WHERE dc.is_deleted = 0",
        'columns' => [
            'case_number' => ['label' => 'Case No.', 'expr' => 'dc.case_number'],
            'full_name' => ['label' => 'Student', 'expr' => "CONCAT_WS(' ', s.first_name, s.last_name)"],
            'category_name' => ['label' => 'Category', 'expr' => 'cat.name'],
            'severity' => ['label' => 'Severity', 'expr' => 'dc.severity'],
            'status' => ['label' => 'Status', 'expr' => 'dc.status'],
            'created_at' => ['label' => 'Reported', 'expr' => 'dc.created_at'],
        ],
        'filters' => [
            'date_from' => ['label' => 'From Date', 'column' => 'dc.created_at', 'type' => 'date_from'],
            'date_to' => ['label' => 'To Date', 'column' => 'dc.created_at', 'type' => 'date_to'],
            'status' => ['label' => 'Status', 'column' => 'dc.status', 'type' => 'select', 'options' => ['open', 'under_review', 'action_taken', 'closed', 'archived']],
        ],
    ],
    'library_borrowings' => [
        'label' => 'Library Borrowings',
        'base_sql' => "FROM book_borrowings bb
            JOIN books bk ON bk.id = bb.book_id
            LEFT JOIN students s ON s.id = bb.student_id
            LEFT JOIN users u ON u.id = bb.staff_user_id
            WHERE bb.is_deleted = 0",
        'columns' => [
            'borrow_number' => ['label' => 'Borrow No.', 'expr' => 'bb.borrow_number'],
            'book_title' => ['label' => 'Book', 'expr' => 'bk.title'],
            'borrower_name' => ['label' => 'Borrower', 'expr' => "COALESCE(CONCAT_WS(' ', s.first_name, s.last_name), u.full_name)"],
            'borrow_date' => ['label' => 'Borrow Date', 'expr' => 'bb.borrow_date'],
            'status' => ['label' => 'Status', 'expr' => 'bb.status'],
        ],
        'filters' => [
            'date_from' => ['label' => 'From Date', 'column' => 'bb.borrow_date', 'type' => 'date_from'],
            'date_to' => ['label' => 'To Date', 'column' => 'bb.borrow_date', 'type' => 'date_to'],
            'status' => ['label' => 'Status', 'column' => 'bb.status', 'type' => 'select', 'options' => ['borrowed', 'returned', 'overdue', 'lost']],
        ],
    ],
    'exam_results' => [
        'label' => 'Exam Results (Term)',
        'base_sql' => "FROM term_results tr
            JOIN students s ON s.id = tr.student_id
            LEFT JOIN student_enrollments e ON e.student_id = tr.student_id AND e.is_current = 1 AND e.is_deleted = 0
            LEFT JOIN classes c ON c.id = e.class_id
            WHERE tr.status = 'published'",
        'columns' => [
            'admission_number' => ['label' => 'Admission No.', 'expr' => 's.admission_number'],
            'full_name' => ['label' => 'Student', 'expr' => "CONCAT_WS(' ', s.first_name, s.last_name)"],
            'class_name' => ['label' => 'Class', 'expr' => 'c.name'],
            'average_percentage' => ['label' => 'Average %', 'expr' => 'tr.average_percentage'],
            'overall_grade' => ['label' => 'Grade', 'expr' => 'tr.overall_grade'],
            'promotion_status' => ['label' => 'Promotion Status', 'expr' => 'tr.promotion_status'],
        ],
        'filters' => [
            'term_id' => ['label' => 'Term', 'column' => 'tr.term_id', 'type' => 'term'],
        ],
    ],
];

function get_custom_report_sources(): array
{
    return CUSTOM_REPORT_SOURCES;
}

function run_custom_report(mysqli $conn, string $source, array $selectedColumns, array $filters): array
{
    if (!isset(CUSTOM_REPORT_SOURCES[$source])) {
        return ['columns' => [], 'rows' => []];
    }
    $def = CUSTOM_REPORT_SOURCES[$source];

    $selectedColumns = array_values(array_intersect($selectedColumns, array_keys($def['columns'])));
    if (empty($selectedColumns)) {
        $selectedColumns = array_keys($def['columns']);
    }

    $selectParts = [];
    foreach ($selectedColumns as $key) {
        $selectParts[] = $def['columns'][$key]['expr'] . ' AS ' . $key;
    }

    $whereExtra = [];
    $params = [];
    $types = '';
    foreach ($def['filters'] as $key => $filterDef) {
        $value = trim((string) ($filters[$key] ?? ''));
        if ($value === '') {
            continue;
        }
        if ($filterDef['type'] === 'date_from') {
            $whereExtra[] = $filterDef['column'] . ' >= ?';
            $params[] = $value;
            $types .= 's';
        } elseif ($filterDef['type'] === 'date_to') {
            $whereExtra[] = $filterDef['column'] . ' <= ?';
            $params[] = $value;
            $types .= 's';
        } elseif ($filterDef['type'] === 'select' && in_array($value, $filterDef['options'], true)) {
            $whereExtra[] = $filterDef['column'] . ' = ?';
            $params[] = $value;
            $types .= 's';
        } elseif (in_array($filterDef['type'], ['class', 'term'], true)) {
            $whereExtra[] = $filterDef['column'] . ' = ?';
            $params[] = (int) $value;
            $types .= 'i';
        }
    }

    $sql = 'SELECT ' . implode(', ', $selectParts) . ' ' . $def['base_sql'];
    if (!empty($whereExtra)) {
        $sql .= ' AND ' . implode(' AND ', $whereExtra);
    }
    $sql .= ' LIMIT 2000';

    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Custom report prepare failed: ' . mysqli_error($conn));
        return ['columns' => $selectedColumns, 'rows' => []];
    }
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = $row;
    }
    mysqli_stmt_close($stmt);

    $columnLabels = [];
    foreach ($selectedColumns as $key) {
        $columnLabels[$key] = $def['columns'][$key]['label'];
    }

    return ['columns' => $columnLabels, 'rows' => $rows];
}

function save_custom_report_template(mysqli $conn, int $actorUserId, string $name, string $source, array $selectedColumns, array $filters): array
{
    if (!isset(CUSTOM_REPORT_SOURCES[$source])) {
        return ['success' => false, 'message' => 'Invalid report source.'];
    }
    $name = trim($name);
    if ($name === '') {
        return ['success' => false, 'message' => 'Template name is required.'];
    }

    $selectedColumns = array_values(array_intersect($selectedColumns, array_keys(CUSTOM_REPORT_SOURCES[$source]['columns'])));
    $columnsJson = json_encode($selectedColumns);
    $filtersJson = json_encode($filters);

    $stmt = mysqli_prepare($conn, 'INSERT INTO custom_report_templates (name, source, selected_columns, filters, created_by) VALUES (?, ?, ?, ?, ?)');
    mysqli_stmt_bind_param($stmt, 'ssssi', $name, $source, $columnsJson, $filtersJson, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $id = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to save template.'];
    }

    insert_audit_log($conn, $actorUserId, 'CUSTOM_REPORT_TEMPLATE_SAVE', 'custom_report_templates', $id, null, ['name' => $name, 'source' => $source]);

    return ['success' => true, 'message' => 'Template saved.', 'data' => ['id' => $id]];
}

function get_custom_report_templates(mysqli $conn): array
{
    $result = mysqli_query($conn, "SELECT crt.*, u.full_name AS created_by_name FROM custom_report_templates crt
        LEFT JOIN users u ON u.id = crt.created_by
        WHERE crt.is_deleted = 0 ORDER BY crt.created_at DESC");
    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = [
            'id' => (int) $row['id'], 'name' => $row['name'], 'source' => $row['source'],
            'selected_columns' => json_decode((string) $row['selected_columns'], true) ?: [],
            'filters' => json_decode((string) $row['filters'], true) ?: [],
            'created_by_name' => $row['created_by_name'] ?? 'System',
            'created_at' => $row['created_at'],
        ];
    }

    return $rows;
}

function get_custom_report_template(mysqli $conn, int $id): ?array
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM custom_report_templates WHERE id = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$row) {
        return null;
    }

    return [
        'id' => (int) $row['id'], 'name' => $row['name'], 'source' => $row['source'],
        'selected_columns' => json_decode((string) $row['selected_columns'], true) ?: [],
        'filters' => json_decode((string) $row['filters'], true) ?: [],
    ];
}

function delete_custom_report_template(mysqli $conn, int $actorUserId, int $id): array
{
    $stmt = mysqli_prepare($conn, 'UPDATE custom_report_templates SET is_deleted = 1 WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to delete template.'];
    }

    insert_audit_log($conn, $actorUserId, 'CUSTOM_REPORT_TEMPLATE_DELETE', 'custom_report_templates', $id, null, null);

    return ['success' => true, 'message' => 'Template deleted.'];
}
