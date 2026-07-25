<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/library_borrowing_service.php';
require_once __DIR__ . '/library_return_service.php';
require_once __DIR__ . '/library_fine_service.php';
require_once __DIR__ . '/library_inventory_service.php';

function get_library_dashboard_stats(mysqli $conn): array
{
    refresh_overdue_borrowings($conn);

    $stats = [
        'total_books' => 0,
        'available_books' => 0,
        'borrowed_books' => 0,
        'overdue_books' => 0,
        'returned_today' => 0,
        'pending_fines_count' => 0,
        'pending_fines_total' => 0.0,
        'collected_fines_total' => 0.0,
        'low_stock_books' => 0,
        'lost_books' => 0,
        'damaged_books' => 0,
    ];

    $result = mysqli_query($conn, "SELECT
            COUNT(*) AS total,
            SUM(status = 'available') AS available,
            SUM(status = 'borrowed') AS borrowed,
            SUM(status = 'lost') AS lost,
            SUM(status = 'damaged') AS damaged
        FROM book_copies WHERE is_deleted = 0");
    if ($row = mysqli_fetch_assoc($result)) {
        $stats['total_books'] = (int) $row['total'];
        $stats['available_books'] = (int) $row['available'];
        $stats['borrowed_books'] = (int) $row['borrowed'];
        $stats['lost_books'] = (int) $row['lost'];
        $stats['damaged_books'] = (int) $row['damaged'];
    }

    $result = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM book_borrowings WHERE status = 'overdue' AND is_deleted = 0");
    $stats['overdue_books'] = (int) (mysqli_fetch_assoc($result)['cnt'] ?? 0);

    $result = mysqli_query($conn, 'SELECT COUNT(*) AS cnt FROM book_returns WHERE return_date = CURDATE()');
    $stats['returned_today'] = (int) (mysqli_fetch_assoc($result)['cnt'] ?? 0);

    $result = mysqli_query($conn, "SELECT COUNT(*) AS cnt, COALESCE(SUM(amount), 0) AS total FROM library_fines WHERE status = 'pending' AND is_deleted = 0");
    $row = mysqli_fetch_assoc($result);
    $stats['pending_fines_count'] = (int) ($row['cnt'] ?? 0);
    $stats['pending_fines_total'] = (float) ($row['total'] ?? 0);

    $result = mysqli_query($conn, "SELECT COALESCE(SUM(amount), 0) AS total FROM library_fines WHERE status = 'paid' AND is_deleted = 0");
    $stats['collected_fines_total'] = (float) (mysqli_fetch_assoc($result)['total'] ?? 0);

    // Low stock: distinct books whose available-copy count is at/below threshold but not zero.
    $result = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM (
            SELECT bk.id, SUM(bc.status = 'available') AS available
            FROM books bk JOIN book_copies bc ON bc.book_id = bk.id AND bc.is_deleted = 0
            WHERE bk.is_deleted = 0
            GROUP BY bk.id
            HAVING available > 0 AND available <= " . LOW_STOCK_THRESHOLD . '
        ) t');
    $stats['low_stock_books'] = (int) (mysqli_fetch_assoc($result)['cnt'] ?? 0);

    return $stats;
}

function get_library_recent_activity(mysqli $conn, int $limit = 8): array
{
    $limit = max(1, min(50, $limit));
    $sql = "SELECT al.action, al.created_at, u.full_name
            FROM audit_logs al
            LEFT JOIN users u ON u.id = al.user_id
            WHERE al.action LIKE 'LIBRARY_%' OR al.action LIKE 'BOOK_%'
            ORDER BY al.id DESC LIMIT $limit";
    $result = mysqli_query($conn, $sql);
    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = ['actor' => $row['full_name'] ?? 'System', 'action' => (string) $row['action'], 'created_at' => (string) $row['created_at']];
        }
    }

    return $rows;
}

function get_book_inventory_report(mysqli $conn, array $filters): array
{
    return get_library_inventory_overview($conn, $filters, 1, 5000)['items'];
}

function get_borrowing_report(mysqli $conn, array $filters): array
{
    return get_book_borrowings($conn, $filters, 1, 5000)['items'];
}

function get_return_report(mysqli $conn, array $filters): array
{
    $sql = "SELECT br.*, bb.borrow_number, bb.student_id, bk.title AS book_title, bk.book_code,
                s.admission_number, s.first_name, s.middle_name, s.last_name, u.full_name AS staff_name, rec.full_name AS received_by_name
            FROM book_returns br
            JOIN book_borrowings bb ON bb.id = br.borrowing_id
            JOIN books bk ON bk.id = bb.book_id
            LEFT JOIN students s ON s.id = bb.student_id
            LEFT JOIN users u ON u.id = bb.staff_user_id
            LEFT JOIN users rec ON rec.id = br.received_by_user_id
            ORDER BY br.return_date DESC LIMIT 5000";
    $result = mysqli_query($conn, $sql);
    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $borrowerName = $row['student_id'] !== null
                ? trim(($row['first_name'] ?? '') . ' ' . ($row['middle_name'] ?? '') . ' ' . ($row['last_name'] ?? ''))
                : (string) ($row['staff_name'] ?? '');
            $rows[] = [
                'borrow_number' => $row['borrow_number'],
                'book_title' => $row['book_title'],
                'book_code' => $row['book_code'],
                'borrower_name' => $borrowerName,
                'return_date' => $row['return_date'],
                'late_days' => (int) $row['late_days'],
                'condition_status' => $row['condition_status'],
                'received_by_name' => $row['received_by_name'],
            ];
        }
    }

    return $rows;
}

function get_overdue_report(mysqli $conn): array
{
    return get_book_borrowings($conn, ['status' => 'overdue'], 1, 5000)['items'];
}

function get_fine_report(mysqli $conn, array $filters): array
{
    return get_library_fines($conn, $filters, 1, 5000)['items'];
}

function get_student_borrowing_report(mysqli $conn): array
{
    $sql = "SELECT s.id, s.admission_number, s.first_name, s.middle_name, s.last_name, c.name AS class_name,
                COUNT(bb.id) AS total_borrowed,
                SUM(bb.status IN ('borrowed','overdue')) AS active_borrowed,
                SUM(bb.status = 'overdue') AS overdue_count
            FROM book_borrowings bb
            JOIN students s ON s.id = bb.student_id
            LEFT JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
            LEFT JOIN classes c ON c.id = e.class_id
            WHERE bb.borrower_type = 'student' AND bb.is_deleted = 0
            GROUP BY s.id
            ORDER BY total_borrowed DESC";
    $result = mysqli_query($conn, $sql);
    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = [
                'student_id' => (int) $row['id'],
                'admission_number' => $row['admission_number'],
                'full_name' => trim($row['first_name'] . ' ' . ($row['middle_name'] ?? '') . ' ' . $row['last_name']),
                'class_name' => $row['class_name'],
                'total_borrowed' => (int) $row['total_borrowed'],
                'active_borrowed' => (int) $row['active_borrowed'],
                'overdue_count' => (int) $row['overdue_count'],
            ];
        }
    }

    return $rows;
}

function get_teacher_borrowing_report(mysqli $conn): array
{
    $sql = "SELECT u.id, u.full_name,
                COUNT(bb.id) AS total_borrowed,
                SUM(bb.status IN ('borrowed','overdue')) AS active_borrowed,
                SUM(bb.status = 'overdue') AS overdue_count
            FROM book_borrowings bb
            JOIN users u ON u.id = bb.staff_user_id
            WHERE bb.borrower_type = 'staff' AND bb.is_deleted = 0
            GROUP BY u.id
            ORDER BY total_borrowed DESC";
    $result = mysqli_query($conn, $sql);
    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = [
                'staff_user_id' => (int) $row['id'],
                'full_name' => (string) $row['full_name'],
                'total_borrowed' => (int) $row['total_borrowed'],
                'active_borrowed' => (int) $row['active_borrowed'],
                'overdue_count' => (int) $row['overdue_count'],
            ];
        }
    }

    return $rows;
}

function get_category_report(mysqli $conn): array
{
    $sql = "SELECT bc.name, COUNT(DISTINCT bk.id) AS book_titles, COUNT(cp.id) AS total_copies
            FROM book_categories bc
            LEFT JOIN books bk ON bk.category_id = bc.id AND bk.is_deleted = 0
            LEFT JOIN book_copies cp ON cp.book_id = bk.id AND cp.is_deleted = 0
            WHERE bc.is_deleted = 0
            GROUP BY bc.id, bc.name
            ORDER BY book_titles DESC";
    $result = mysqli_query($conn, $sql);
    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[$row['name']] = (int) $row['book_titles'];
        }
    }

    return $rows;
}

function get_author_report(mysqli $conn): array
{
    $sql = "SELECT a.name, COUNT(bk.id) AS book_titles
            FROM authors a
            LEFT JOIN books bk ON bk.author_id = a.id AND bk.is_deleted = 0
            WHERE a.is_deleted = 0
            GROUP BY a.id, a.name
            HAVING book_titles > 0
            ORDER BY book_titles DESC";
    $result = mysqli_query($conn, $sql);
    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[$row['name']] = (int) $row['book_titles'];
        }
    }

    return $rows;
}

function get_library_summary(mysqli $conn): array
{
    $dashboard = get_library_dashboard_stats($conn);

    return [
        'total_books' => $dashboard['total_books'],
        'available_books' => $dashboard['available_books'],
        'borrowed_books' => $dashboard['borrowed_books'],
        'overdue_books' => $dashboard['overdue_books'],
        'pending_fines_total' => $dashboard['pending_fines_total'],
        'collected_fines_total' => $dashboard['collected_fines_total'],
        'by_category' => get_category_report($conn),
        'by_author' => get_author_report($conn),
    ];
}
