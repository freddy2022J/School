<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/library_settings_service.php';
require_once __DIR__ . '/library_fine_service.php';
require_once __DIR__ . '/book_copy_service.php';
require_once __DIR__ . '/student_service.php';
require_once __DIR__ . '/user_management_service.php';

const BOOK_BORROWING_STATUSES = ['borrowed', 'returned', 'overdue', 'lost'];
const BORROWER_TYPES = ['student', 'staff'];

function generate_unique_borrow_number(mysqli $conn): string
{
    do {
        $candidate = 'BR-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $stmt = mysqli_prepare($conn, 'SELECT id FROM book_borrowings WHERE borrow_number = ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 's', $candidate);
        mysqli_stmt_execute($stmt);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
    } while ($exists);

    return $candidate;
}

const BOOK_BORROWING_SELECT = "SELECT bb.*, bk.title AS book_title, bk.book_code,
        s.admission_number, s.first_name, s.middle_name, s.last_name, c.name AS class_name,
        u.full_name AS staff_name, lib.full_name AS librarian_name
    FROM book_borrowings bb
    JOIN books bk ON bk.id = bb.book_id
    LEFT JOIN students s ON s.id = bb.student_id
    LEFT JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
    LEFT JOIN classes c ON c.id = e.class_id
    LEFT JOIN users u ON u.id = bb.staff_user_id
    LEFT JOIN users lib ON lib.id = bb.librarian_user_id";

function book_borrowing_row_to_array(array $row): array
{
    $borrowerName = $row['borrower_type'] === 'student'
        ? trim(($row['first_name'] ?? '') . ' ' . ($row['middle_name'] ?? '') . ' ' . ($row['last_name'] ?? ''))
        : (string) ($row['staff_name'] ?? '');

    $dueDate = (string) $row['due_date'];
    $today = date('Y-m-d');
    $isOverdue = in_array($row['status'], ['borrowed', 'overdue'], true) && $dueDate < $today;
    $daysOverdue = $isOverdue ? (int) ((strtotime($today) - strtotime($dueDate)) / 86400) : 0;

    return [
        'id' => (int) $row['id'],
        'borrow_number' => (string) $row['borrow_number'],
        'book_id' => (int) $row['book_id'],
        'book_title' => (string) $row['book_title'],
        'book_code' => (string) $row['book_code'],
        'copy_id' => (int) $row['copy_id'],
        'borrower_type' => (string) $row['borrower_type'],
        'student_id' => isset($row['student_id']) ? (int) $row['student_id'] : null,
        'staff_user_id' => isset($row['staff_user_id']) ? (int) $row['staff_user_id'] : null,
        'borrower_name' => $borrowerName,
        'admission_number' => $row['admission_number'] ?? null,
        'class_name' => $row['class_name'] ?? null,
        'borrow_date' => (string) $row['borrow_date'],
        'due_date' => $dueDate,
        'status' => (string) $row['status'],
        'is_overdue_now' => $isOverdue,
        'days_overdue_now' => $daysOverdue,
        'librarian_name' => $row['librarian_name'] ?? null,
        'notes' => $row['notes'],
        'created_at' => (string) $row['created_at'],
    ];
}

function get_book_borrowing(mysqli $conn, int $id): ?array
{
    $sql = BOOK_BORROWING_SELECT . ' WHERE bb.id = ? AND bb.is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? book_borrowing_row_to_array($row) : null;
}

// Lazily flips status 'borrowed' -> 'overdue' for anything past due_date --
// same "refresh on read" pattern Finance uses for invoice status, no cron needed.
function refresh_overdue_borrowings(mysqli $conn): void
{
    mysqli_query($conn, 'UPDATE book_borrowings SET status = "overdue" WHERE status = "borrowed" AND due_date < CURDATE() AND is_deleted = 0');
}

function get_book_borrowings(mysqli $conn, array $filters = [], int $page = 1, int $perPage = 20): array
{
    refresh_overdue_borrowings($conn);

    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = ['bb.is_deleted = 0'];
    $params = [];
    $types = '';

    $search = trim((string) ($filters['search'] ?? ''));
    if ($search !== '') {
        $where[] = '(bb.borrow_number LIKE ? OR bk.book_code LIKE ? OR bk.title LIKE ? OR s.admission_number LIKE ? OR CONCAT(s.first_name, " ", s.last_name) LIKE ? OR u.full_name LIKE ?)';
        $like = '%' . $search . '%';
        $params = array_merge($params, [$like, $like, $like, $like, $like, $like]);
        $types .= 'ssssss';
    }

    $status = (string) ($filters['status'] ?? '');
    if (in_array($status, BOOK_BORROWING_STATUSES, true)) {
        $where[] = 'bb.status = ?';
        $params[] = $status;
        $types .= 's';
    }

    $studentId = (int) ($filters['student_id'] ?? 0);
    if ($studentId > 0) {
        $where[] = 'bb.student_id = ?';
        $params[] = $studentId;
        $types .= 'i';
    }

    $bookId = (int) ($filters['book_id'] ?? 0);
    if ($bookId > 0) {
        $where[] = 'bb.book_id = ?';
        $params[] = $bookId;
        $types .= 'i';
    }

    $staffUserId = (int) ($filters['staff_user_id'] ?? 0);
    if ($staffUserId > 0) {
        $where[] = 'bb.staff_user_id = ?';
        $params[] = $staffUserId;
        $types .= 'i';
    }

    $dateFrom = (string) ($filters['date_from'] ?? '');
    if ($dateFrom !== '' && is_valid_date($dateFrom)) {
        $where[] = 'bb.borrow_date >= ?';
        $params[] = $dateFrom;
        $types .= 's';
    }

    $dateTo = (string) ($filters['date_to'] ?? '');
    if ($dateTo !== '' && is_valid_date($dateTo)) {
        $where[] = 'bb.borrow_date <= ?';
        $params[] = $dateTo;
        $types .= 's';
    }

    $whereSql = implode(' AND ', $where);
    $joinBase = 'FROM book_borrowings bb
        JOIN books bk ON bk.id = bb.book_id
        LEFT JOIN students s ON s.id = bb.student_id
        LEFT JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
        LEFT JOIN classes c ON c.id = e.class_id
        LEFT JOIN users u ON u.id = bb.staff_user_id
        LEFT JOIN users lib ON lib.id = bb.librarian_user_id';

    $countStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS cnt $joinBase WHERE $whereSql");
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $listSql = "SELECT bb.*, bk.title AS book_title, bk.book_code,
                s.admission_number, s.first_name, s.middle_name, s.last_name, c.name AS class_name,
                u.full_name AS staff_name, lib.full_name AS librarian_name
                $joinBase WHERE $whereSql ORDER BY bb.created_at DESC LIMIT $perPage OFFSET $offset";
    $listStmt = mysqli_prepare($conn, $listSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($listStmt, $types, ...$params);
    }
    mysqli_stmt_execute($listStmt);
    $result = mysqli_stmt_get_result($listStmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = book_borrowing_row_to_array($row);
        }
    }
    mysqli_stmt_close($listStmt);

    return [
        'items' => $items,
        'total' => $total,
        'page' => $page,
        'per_page' => $perPage,
        'total_pages' => (int) ceil($total / $perPage),
    ];
}

function get_borrowings_for_student(mysqli $conn, int $studentId, int $limit = 50): array
{
    return get_book_borrowings($conn, ['student_id' => $studentId], 1, $limit)['items'];
}

function get_borrowings_for_staff(mysqli $conn, int $staffUserId, int $limit = 50): array
{
    return get_book_borrowings($conn, ['staff_user_id' => $staffUserId], 1, $limit)['items'];
}

function get_active_borrowing_count(mysqli $conn, ?int $studentId, ?int $staffUserId): int
{
    if ($studentId !== null) {
        $stmt = mysqli_prepare($conn, 'SELECT COUNT(*) AS cnt FROM book_borrowings WHERE student_id = ? AND status IN ("borrowed","overdue") AND is_deleted = 0');
        mysqli_stmt_bind_param($stmt, 'i', $studentId);
    } elseif ($staffUserId !== null) {
        $stmt = mysqli_prepare($conn, 'SELECT COUNT(*) AS cnt FROM book_borrowings WHERE staff_user_id = ? AND status IN ("borrowed","overdue") AND is_deleted = 0');
        mysqli_stmt_bind_param($stmt, 'i', $staffUserId);
    } else {
        return 0;
    }

    mysqli_stmt_execute($stmt);
    $count = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['cnt'] ?? 0);
    mysqli_stmt_close($stmt);

    return $count;
}

// Search borrowers by admission number / employee ID / name -- students and
// active staff, tagged with borrower_type so the Borrow Book page can render
// one combined result list.
function search_borrowers(mysqli $conn, string $query, int $limit = 15): array
{
    $query = trim($query);
    if ($query === '') {
        return [];
    }

    $like = '%' . $query . '%';
    $limit = max(1, min(50, $limit));
    $results = [];

    $sql = "SELECT s.id, s.admission_number, s.first_name, s.middle_name, s.last_name, s.status, c.name AS class_name
            FROM students s
            LEFT JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
            LEFT JOIN classes c ON c.id = e.class_id
            WHERE s.is_deleted = 0
              AND (s.admission_number LIKE ? OR s.student_code LIKE ? OR CONCAT(s.first_name, ' ', COALESCE(s.middle_name, ''), ' ', s.last_name) LIKE ?)
            ORDER BY s.first_name ASC LIMIT $limit";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'sss', $like, $like, $like);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $results[] = [
                'borrower_type' => 'student',
                'id' => (int) $row['id'],
                'identifier' => $row['admission_number'],
                'full_name' => trim($row['first_name'] . ' ' . ($row['middle_name'] ?? '') . ' ' . $row['last_name']),
                'detail' => $row['class_name'],
                'is_active' => $row['status'] === 'active',
            ];
        }
    }
    mysqli_stmt_close($stmt);

    $sql = "SELECT u.id, u.full_name, u.is_active, sp.employee_id, d.name AS department_name
            FROM users u
            JOIN roles r ON r.id = u.role_id
            LEFT JOIN staff_profiles sp ON sp.user_id = u.id
            LEFT JOIN departments d ON d.id = sp.department_id
            WHERE u.is_deleted = 0 AND r.code NOT IN ('student', 'parent')
              AND (u.full_name LIKE ? OR sp.employee_id LIKE ?)
            ORDER BY u.full_name ASC LIMIT $limit";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ss', $like, $like);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $results[] = [
                'borrower_type' => 'staff',
                'id' => (int) $row['id'],
                'identifier' => $row['employee_id'],
                'full_name' => (string) $row['full_name'],
                'detail' => $row['department_name'],
                'is_active' => ((int) $row['is_active']) === 1,
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return $results;
}

function validate_borrowing_input(mysqli $conn, array $input): array
{
    $errors = [];
    $settings = get_library_settings($conn);

    $borrowerType = (string) ($input['borrower_type'] ?? '');
    $borrowerId = (int) ($input['borrower_id'] ?? 0);
    $bookId = (int) ($input['book_id'] ?? 0);

    if (!in_array($borrowerType, BORROWER_TYPES, true) || $borrowerId <= 0) {
        $errors['borrower_id'] = 'Select a valid borrower.';
        return $errors;
    }
    if ($bookId <= 0) {
        $errors['book_id'] = 'Select a book.';
        return $errors;
    }

    $studentId = $borrowerType === 'student' ? $borrowerId : null;
    $staffUserId = $borrowerType === 'staff' ? $borrowerId : null;

    if ($studentId !== null) {
        $student = get_student($conn, $studentId);
        if ($student === null || $student['status'] !== 'active') {
            $errors['borrower_id'] = 'This student is not active and cannot borrow books.';
        }
    } else {
        $staff = get_user_full($conn, $staffUserId);
        if ($staff === null || (int) $staff['is_active'] !== 1) {
            $errors['borrower_id'] = 'This staff member is not active and cannot borrow books.';
        }
    }

    if (get_available_copy_for_book($conn, $bookId) === null) {
        $errors['book_id'] = 'No available copies of this book right now.';
    }

    $maxBooks = $borrowerType === 'student' ? $settings['max_books_student'] : $settings['max_books_teacher'];
    if (get_active_borrowing_count($conn, $studentId, $staffUserId) >= $maxBooks) {
        $errors['borrower_id'] = 'This borrower already has the maximum of ' . $maxBooks . ' book(s) on loan.';
    }

    if ($settings['block_borrow_on_unpaid_fine'] && get_outstanding_fine_total($conn, $studentId, $staffUserId) > 0) {
        $errors['borrower_id'] = 'This borrower has unpaid library fines and cannot borrow until they are settled.';
    }

    return $errors;
}

function collect_book_borrowing(mysqli $conn, int $actorUserId, array $input): array
{
    $errors = validate_borrowing_input($conn, $input);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $settings = get_library_settings($conn);
    $borrowerType = (string) $input['borrower_type'];
    $borrowerId = (int) $input['borrower_id'];
    $studentId = $borrowerType === 'student' ? $borrowerId : null;
    $staffUserId = $borrowerType === 'staff' ? $borrowerId : null;
    $bookId = (int) $input['book_id'];
    $copy = get_available_copy_for_book($conn, $bookId);
    $borrowPeriodDays = (int) ($input['borrow_period_days'] ?? $settings['borrow_period_days']) ?: $settings['borrow_period_days'];
    $borrowDate = date('Y-m-d');
    $dueDate = date('Y-m-d', strtotime($borrowDate . " +$borrowPeriodDays days"));
    $notes = normalize_string((string) ($input['notes'] ?? ''), 500) ?: null;
    $borrowNumber = generate_unique_borrow_number($conn);

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO book_borrowings (borrow_number, book_id, copy_id, borrower_type, student_id, staff_user_id, borrow_date, due_date, borrow_period_days, librarian_user_id, notes, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        mysqli_rollback($conn);
        log_app_error('Collect borrowing prepare failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to record borrowing.'];
    }

    mysqli_stmt_bind_param(
        $stmt,
        'siisiissiisi',
        $borrowNumber, $bookId, $copy['id'], $borrowerType, $studentId, $staffUserId, $borrowDate, $dueDate,
        $borrowPeriodDays, $actorUserId, $notes, $actorUserId
    );
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Collect borrowing failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to record borrowing.'];
    }

    $copyStmt = mysqli_prepare($conn, 'UPDATE book_copies SET status = "borrowed", updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($copyStmt, 'i', $copy['id']);
    mysqli_stmt_execute($copyStmt);
    mysqli_stmt_close($copyStmt);

    $auditOk = insert_audit_log($conn, $actorUserId, 'LIBRARY_BORROW_CREATE', 'book_borrowings', $newId, null, [
        'borrow_number' => $borrowNumber, 'book_id' => $bookId, 'borrower_type' => $borrowerType, 'due_date' => $dueDate,
    ]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to record borrowing.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Borrowing ' . $borrowNumber . ' recorded. Due ' . $dueDate . '.', 'data' => ['id' => $newId]];
}
