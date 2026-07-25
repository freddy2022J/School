<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/announcement_service.php';
require_once __DIR__ . '/message_service.php';
require_once __DIR__ . '/chat_service.php';

function get_communication_dashboard_stats(mysqli $conn, int $userId): array
{
    $stats = [
        'total_announcements' => 0,
        'announcements_published_this_month' => 0,
        'unread_messages' => get_unread_message_count($conn, $userId),
        'unread_notifications' => get_unread_notification_count_for_user($conn, $userId),
        'active_chats' => 0,
        'todays_messages' => 0,
        'parent_conversations' => 0,
    ];

    $result = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM announcements WHERE is_deleted = 0 AND status = 'published'");
    $stats['total_announcements'] = (int) (mysqli_fetch_assoc($result)['cnt'] ?? 0);

    $result = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM announcements WHERE is_deleted = 0 AND status = 'published'
        AND YEAR(publish_date) = YEAR(CURDATE()) AND MONTH(publish_date) = MONTH(CURDATE())");
    $stats['announcements_published_this_month'] = (int) (mysqli_fetch_assoc($result)['cnt'] ?? 0);

    $result = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM messages WHERE status = 'sent' AND DATE(created_at) = CURDATE()");
    $stats['todays_messages'] = (int) (mysqli_fetch_assoc($result)['cnt'] ?? 0);

    $chats = get_chat_threads_for_user($conn, $userId);
    $stats['active_chats'] = count($chats);

    $stmt = mysqli_prepare($conn, "SELECT COUNT(DISTINCT thread_id) AS cnt FROM message_recipients mr
        JOIN messages m ON m.id = mr.message_id
        JOIN users u ON u.id = mr.recipient_user_id
        JOIN roles r ON r.id = u.role_id
        WHERE (m.sender_user_id = ? OR mr.recipient_user_id = ?) AND r.code = 'parent'");
    mysqli_stmt_bind_param($stmt, 'ii', $userId, $userId);
    mysqli_stmt_execute($stmt);
    $stats['parent_conversations'] = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['cnt'] ?? 0);
    mysqli_stmt_close($stmt);

    return $stats;
}

function get_communication_recent_activity(mysqli $conn, int $limit = 10): array
{
    $limit = max(1, min(50, $limit));
    $sql = "SELECT al.action, al.created_at, u.full_name
            FROM audit_logs al
            LEFT JOIN users u ON u.id = al.user_id
            WHERE al.action LIKE 'ANNOUNCEMENT_%' OR al.action LIKE 'MESSAGE_%' OR al.action LIKE 'CHAT_%' OR al.action LIKE 'NOTIFICATION_%'
            ORDER BY al.id DESC LIMIT $limit";
    $result = mysqli_query($conn, $sql);
    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = ['actor' => $row['full_name'] ?? 'System', 'action' => (string) $row['action'], 'created_at' => (string) $row['created_at']];
    }

    return $rows;
}

function get_announcement_report(mysqli $conn, array $filters = []): array
{
    return get_announcements($conn, $filters, 1, 5000)['items'];
}

function get_messaging_report(mysqli $conn): array
{
    $sql = "SELECT u.full_name AS sender_name,
                COUNT(DISTINCT m.id) AS total_sent,
                COUNT(mr.id) AS total_recipients,
                SUM(mr.status = 'read') AS total_read
            FROM messages m
            JOIN users u ON u.id = m.sender_user_id
            LEFT JOIN message_recipients mr ON mr.message_id = m.id
            WHERE m.status = 'sent'
            GROUP BY u.id, u.full_name
            ORDER BY total_sent DESC";
    $result = mysqli_query($conn, $sql);
    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = [
            'sender_name' => (string) $row['sender_name'],
            'total_sent' => (int) $row['total_sent'],
            'total_recipients' => (int) $row['total_recipients'],
            'total_read' => (int) $row['total_read'],
        ];
    }

    return $rows;
}

function get_parent_communication_report(mysqli $conn): array
{
    $sql = "SELECT p.full_name AS parent_name,
                COUNT(DISTINCT CASE WHEN m.sender_user_id = p.user_id THEN m.id END) AS sent_by_parent,
                COUNT(DISTINCT CASE WHEN mr.recipient_user_id = p.user_id THEN m.id END) AS received_by_parent
            FROM parents p
            LEFT JOIN messages m ON m.sender_user_id = p.user_id AND m.status = 'sent'
            LEFT JOIN message_recipients mr ON mr.recipient_user_id = p.user_id
            LEFT JOIN messages m2 ON m2.id = mr.message_id AND m2.status = 'sent'
            WHERE p.user_id IS NOT NULL AND p.is_deleted = 0
            GROUP BY p.id, p.full_name
            HAVING sent_by_parent > 0 OR received_by_parent > 0
            ORDER BY sent_by_parent DESC";
    $result = mysqli_query($conn, $sql);
    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = [
            'parent_name' => (string) $row['parent_name'],
            'sent_by_parent' => (int) $row['sent_by_parent'],
            'received_by_parent' => (int) $row['received_by_parent'],
        ];
    }

    return $rows;
}

function get_notification_report(mysqli $conn): array
{
    $sql = "SELECT n.source_module, COUNT(DISTINCT n.id) AS total_notifications,
                COUNT(nr.id) AS total_recipients, SUM(nr.status = 'read') AS total_read
            FROM notifications n
            LEFT JOIN notification_recipients nr ON nr.notification_id = n.id
            GROUP BY n.source_module
            ORDER BY total_notifications DESC";
    $result = mysqli_query($conn, $sql);
    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = [
            'source_module' => (string) $row['source_module'],
            'total_notifications' => (int) $row['total_notifications'],
            'total_recipients' => (int) $row['total_recipients'],
            'total_read' => (int) $row['total_read'],
        ];
    }

    return $rows;
}

function get_chat_activity_report(mysqli $conn): array
{
    $sql = "SELECT ct.id AS thread_id, u1.full_name AS user_one_name, u2.full_name AS user_two_name,
                COUNT(cm.id) AS message_count, MAX(cm.created_at) AS last_message_at
            FROM chat_threads ct
            JOIN users u1 ON u1.id = ct.user_one_id
            JOIN users u2 ON u2.id = ct.user_two_id
            LEFT JOIN chat_messages cm ON cm.thread_id = ct.id
            WHERE ct.status = 'active'
            GROUP BY ct.id, u1.full_name, u2.full_name
            HAVING message_count > 0
            ORDER BY last_message_at DESC";
    $result = mysqli_query($conn, $sql);
    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = [
            'thread_id' => (int) $row['thread_id'],
            'participants' => $row['user_one_name'] . ' ↔ ' . $row['user_two_name'],
            'message_count' => (int) $row['message_count'],
            'last_message_at' => $row['last_message_at'],
        ];
    }

    return $rows;
}

function get_staff_communication_report(mysqli $conn): array
{
    $sql = "SELECT u.full_name AS staff_name, r.name AS role_name,
                COUNT(DISTINCT m.id) AS messages_sent,
                COUNT(DISTINCT a.id) AS announcements_created
            FROM users u
            JOIN roles r ON r.id = u.role_id
            LEFT JOIN messages m ON m.sender_user_id = u.id AND m.status = 'sent'
            LEFT JOIN announcements a ON a.created_by = u.id AND a.is_deleted = 0
            WHERE r.code NOT IN ('student', 'parent') AND u.is_deleted = 0
            GROUP BY u.id, u.full_name, r.name
            HAVING messages_sent > 0 OR announcements_created > 0
            ORDER BY messages_sent DESC";
    $result = mysqli_query($conn, $sql);
    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = [
            'staff_name' => (string) $row['staff_name'],
            'role_name' => (string) $row['role_name'],
            'messages_sent' => (int) $row['messages_sent'],
            'announcements_created' => (int) $row['announcements_created'],
        ];
    }

    return $rows;
}

function get_communication_summary(mysqli $conn): array
{
    $result = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM announcements WHERE is_deleted = 0 AND status = 'published'");
    $totalAnnouncements = (int) (mysqli_fetch_assoc($result)['cnt'] ?? 0);

    $result = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM messages WHERE status = 'sent'");
    $totalMessages = (int) (mysqli_fetch_assoc($result)['cnt'] ?? 0);

    $result = mysqli_query($conn, 'SELECT COUNT(*) AS cnt FROM chat_messages');
    $totalChatMessages = (int) (mysqli_fetch_assoc($result)['cnt'] ?? 0);

    $result = mysqli_query($conn, 'SELECT COUNT(*) AS cnt FROM notifications');
    $totalNotifications = (int) (mysqli_fetch_assoc($result)['cnt'] ?? 0);

    return [
        'total_announcements' => $totalAnnouncements,
        'total_messages' => $totalMessages,
        'total_chat_messages' => $totalChatMessages,
        'total_notifications' => $totalNotifications,
    ];
}
