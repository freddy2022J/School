<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';

const LIBRARY_NOTIFICATION_EVENT_TYPES = ['due_soon', 'overdue', 'fine_issued'];

function library_notification_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'student_id' => isset($row['student_id']) ? (int) $row['student_id'] : null,
        'staff_user_id' => isset($row['staff_user_id']) ? (int) $row['staff_user_id'] : null,
        'recipient_user_id' => (int) $row['recipient_user_id'],
        'borrowing_id' => isset($row['borrowing_id']) ? (int) $row['borrowing_id'] : null,
        'event_type' => (string) $row['event_type'],
        'subject' => (string) $row['subject'],
        'message' => (string) $row['message'],
        'is_read' => ((int) $row['is_read']) === 1,
        'created_at' => (string) $row['created_at'],
    ];
}

// For a student borrower, notifies every linked parent who opted in and has
// a portal login (same resolution as parent_notification_service.php). For
// a staff borrower, the staff member IS the recipient -- no indirection
// needed since teachers/staff already log in as themselves. In-app log
// only -- no email/SMS/WhatsApp transport exists in this codebase yet.
function create_library_notification(
    mysqli $conn,
    string $borrowerType,
    ?int $studentId,
    ?int $staffUserId,
    ?int $borrowingId,
    string $eventType,
    string $subject,
    string $message
): int {
    if (!in_array($eventType, LIBRARY_NOTIFICATION_EVENT_TYPES, true)) {
        return 0;
    }

    $recipientIds = [];

    if ($borrowerType === 'staff' && $staffUserId !== null) {
        $recipientIds[] = $staffUserId;
    } elseif ($borrowerType === 'student' && $studentId !== null) {
        $sql = "SELECT pa.user_id
                FROM student_parent_relationships spr
                JOIN parents pa ON pa.id = spr.parent_id AND pa.is_deleted = 0
                WHERE spr.student_id = ? AND spr.is_deleted = 0 AND spr.receive_notifications = 1 AND pa.user_id IS NOT NULL";
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, 'i', $studentId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $recipientIds = $result ? array_map(fn ($r) => (int) $r['user_id'], mysqli_fetch_all($result, MYSQLI_ASSOC)) : [];
        mysqli_stmt_close($stmt);

        // Also notify the student's own portal account, if one exists.
        $stmt = mysqli_prepare($conn, 'SELECT user_id FROM students WHERE id = ? AND is_deleted = 0 LIMIT 1');
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $studentId);
            mysqli_stmt_execute($stmt);
            $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);
            if (!empty($row['user_id'])) {
                $recipientIds[] = (int) $row['user_id'];
            }
        }
    }

    $sent = 0;
    foreach (array_unique($recipientIds) as $recipientId) {
        $insertStmt = mysqli_prepare($conn, 'INSERT INTO library_notifications
            (student_id, staff_user_id, recipient_user_id, borrowing_id, event_type, subject, message)
            VALUES (?, ?, ?, ?, ?, ?, ?)');
        mysqli_stmt_bind_param($insertStmt, 'iiiisss', $studentId, $staffUserId, $recipientId, $borrowingId, $eventType, $subject, $message);
        if (mysqli_stmt_execute($insertStmt)) {
            $sent++;
        }
        mysqli_stmt_close($insertStmt);
    }

    return $sent;
}

function get_library_notifications(mysqli $conn, array $filters = [], int $page = 1, int $perPage = 20): array
{
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = ['is_deleted = 0'];
    $params = [];
    $types = '';

    $recipientUserId = (int) ($filters['recipient_user_id'] ?? 0);
    if ($recipientUserId > 0) {
        $where[] = 'recipient_user_id = ?';
        $params[] = $recipientUserId;
        $types .= 'i';
    }

    $whereSql = implode(' AND ', $where);

    $countStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS cnt FROM library_notifications WHERE $whereSql");
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $listStmt = mysqli_prepare($conn, "SELECT * FROM library_notifications WHERE $whereSql ORDER BY created_at DESC LIMIT $perPage OFFSET $offset");
    if ($types !== '') {
        mysqli_stmt_bind_param($listStmt, $types, ...$params);
    }
    mysqli_stmt_execute($listStmt);
    $result = mysqli_stmt_get_result($listStmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = library_notification_row_to_array($row);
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
