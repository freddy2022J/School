<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';

function get_dashboard_stats(mysqli $conn): array
{
    $stats = [
        'total_users' => 0,
        'logins_today' => 0,
        'failed_logins_today' => 0,
        'current_year' => null,
        'current_term' => null,
    ];

    $usersResult = mysqli_query($conn, 'SELECT COUNT(*) AS cnt FROM users WHERE is_deleted = 0');
    if ($usersResult) {
        $stats['total_users'] = (int) (mysqli_fetch_assoc($usersResult)['cnt'] ?? 0);
    }

    $loginsResult = mysqli_query($conn, "SELECT
            SUM(success = 1) AS success_count,
            SUM(success = 0) AS fail_count
        FROM login_logs
        WHERE DATE(created_at) = CURDATE()");
    if ($loginsResult) {
        $row = mysqli_fetch_assoc($loginsResult);
        $stats['logins_today'] = (int) ($row['success_count'] ?? 0);
        $stats['failed_logins_today'] = (int) ($row['fail_count'] ?? 0);
    }

    $stats['current_year'] = get_current_academic_year($conn);
    $stats['current_term'] = get_current_term($conn);

    return $stats;
}

function get_users_by_role(mysqli $conn): array
{
    $sql = "SELECT r.name AS role_name, COUNT(u.id) AS cnt
            FROM roles r
            LEFT JOIN users u ON u.role_id = r.id AND u.is_deleted = 0
            WHERE r.is_deleted = 0
            GROUP BY r.id, r.name
            ORDER BY cnt DESC, r.name ASC";
    $result = mysqli_query($conn, $sql);
    $rows = [];

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = ['role_name' => (string) $row['role_name'], 'count' => (int) $row['cnt']];
        }
    }

    return $rows;
}

function describe_audit_action(string $action): string
{
    $descriptions = [
        'LOGIN_SUCCESS' => 'logged in',
        'LOGIN_VIA_REMEMBER_ME' => 'logged in (remember me)',
        'REMEMBER_TOKEN_REUSE_DETECTED' => 'had a remember-me token reuse detected',
        'USER_CREATE' => 'created a user account',
        'USER_CREDENTIALS_RESET' => 'had their credentials reset',
        'PASSWORD_CHANGE' => 'changed their password',
        'PASSWORD_RESET' => 'reset their password',
        'PROFILE_UPDATE' => 'updated their profile',
        'ACADEMIC_YEAR_CREATE' => 'created an academic year',
        'ACADEMIC_YEAR_SET_CURRENT' => 'set the current academic year',
        'ACADEMIC_YEAR_DELETE' => 'deleted an academic year',
        'TERM_CREATE' => 'created a term',
        'TERM_SET_CURRENT' => 'set the current term',
        'TERM_DELETE' => 'deleted a term',
    ];

    return $descriptions[$action] ?? strtolower(str_replace('_', ' ', $action));
}

function audit_action_tone(string $action): string
{
    if (str_contains($action, 'DELETE') || str_contains($action, 'REUSE_DETECTED')) {
        return 'critical';
    }
    if (str_contains($action, 'PASSWORD') || str_contains($action, 'RESET') || str_contains($action, 'UPDATE')) {
        return 'warning';
    }

    return 'good';
}

function get_recent_activity(mysqli $conn, int $limit = 8): array
{
    $limit = max(1, min(50, $limit));

    $sql = "SELECT al.action, al.created_at, u.full_name
            FROM audit_logs al
            LEFT JOIN users u ON u.id = al.user_id
            ORDER BY al.id DESC
            LIMIT $limit";
    $result = mysqli_query($conn, $sql);
    $rows = [];

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = [
                'actor' => $row['full_name'] !== null ? (string) $row['full_name'] : 'System',
                'description' => describe_audit_action((string) $row['action']),
                'tone' => audit_action_tone((string) $row['action']),
                'created_at' => (string) $row['created_at'],
            ];
        }
    }

    return $rows;
}

function format_relative_time(string $datetime): string
{
    $diff = time() - strtotime($datetime);

    if ($diff < 60) {
        return 'just now';
    }
    if ($diff < 3600) {
        $mins = (int) floor($diff / 60);
        return $mins . ' minute' . ($mins === 1 ? '' : 's') . ' ago';
    }
    if ($diff < 86400) {
        $hours = (int) floor($diff / 3600);
        return $hours . ' hour' . ($hours === 1 ? '' : 's') . ' ago';
    }

    $days = (int) floor($diff / 86400);
    return $days . ' day' . ($days === 1 ? '' : 's') . ' ago';
}
