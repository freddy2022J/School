<?php
declare(strict_types=1);

// A wider, unscoped version of the per-module "Recent Activity" query
// pattern already used throughout (e.g. modules/departments/view.php,
// modules/homework/view.php) -- same audit_logs table, just filterable
// and paginated instead of hardcoded to one table_affected/record_id.

function build_audit_log_where(array $filters): array
{
    $where = ['1 = 1'];
    $params = [];
    $types = '';

    $userId = (int) ($filters['user_id'] ?? 0);
    if ($userId > 0) {
        $where[] = 'al.user_id = ?';
        $params[] = $userId;
        $types .= 'i';
    }

    $action = trim((string) ($filters['action'] ?? ''));
    if ($action !== '') {
        $where[] = 'al.action = ?';
        $params[] = $action;
        $types .= 's';
    }

    $tableAffected = trim((string) ($filters['table_affected'] ?? ''));
    if ($tableAffected !== '') {
        $where[] = 'al.table_affected = ?';
        $params[] = $tableAffected;
        $types .= 's';
    }

    $search = trim((string) ($filters['search'] ?? ''));
    if ($search !== '') {
        $where[] = '(al.action LIKE ? OR al.table_affected LIKE ?)';
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $types .= 'ss';
    }

    $dateFrom = (string) ($filters['date_from'] ?? '');
    if (is_valid_date($dateFrom)) {
        $where[] = 'al.created_at >= ?';
        $params[] = $dateFrom . ' 00:00:00';
        $types .= 's';
    }

    $dateTo = (string) ($filters['date_to'] ?? '');
    if (is_valid_date($dateTo)) {
        $where[] = 'al.created_at <= ?';
        $params[] = $dateTo . ' 23:59:59';
        $types .= 's';
    }

    return [implode(' AND ', $where), $params, $types];
}

function audit_log_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'user_id' => isset($row['user_id']) ? (int) $row['user_id'] : null,
        'actor_name' => $row['actor_name'] ?? null,
        'action' => (string) $row['action'],
        'table_affected' => (string) $row['table_affected'],
        'record_id' => isset($row['record_id']) ? (int) $row['record_id'] : null,
        'old_value' => $row['old_value'] ?? null,
        'new_value' => $row['new_value'] ?? null,
        'ip_address' => $row['ip_address'] ?? null,
        'created_at' => (string) $row['created_at'],
    ];
}

function get_audit_logs(mysqli $conn, array $filters, int $page = 1, int $perPage = 25): array
{
    $page = max(1, $page);
    $perPage = max(1, min(200, $perPage));
    $offset = ($page - 1) * $perPage;

    [$whereSql, $params, $types] = build_audit_log_where($filters);

    $countSql = "SELECT COUNT(*) AS cnt FROM audit_logs al WHERE $whereSql";
    $countStmt = mysqli_prepare($conn, $countSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $listSql = "SELECT al.*, u.full_name AS actor_name
                FROM audit_logs al
                LEFT JOIN users u ON u.id = al.user_id
                WHERE $whereSql
                ORDER BY al.id DESC
                LIMIT $perPage OFFSET $offset";
    $listStmt = mysqli_prepare($conn, $listSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($listStmt, $types, ...$params);
    }
    mysqli_stmt_execute($listStmt);
    $result = mysqli_stmt_get_result($listStmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = audit_log_row_to_array($row);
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

function export_audit_logs_rows(mysqli $conn, array $filters): array
{
    [$whereSql, $params, $types] = build_audit_log_where($filters);

    $sql = "SELECT al.*, u.full_name AS actor_name
            FROM audit_logs al
            LEFT JOIN users u ON u.id = al.user_id
            WHERE $whereSql
            ORDER BY al.id DESC";
    $stmt = mysqli_prepare($conn, $sql);
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = audit_log_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_distinct_audit_actions(mysqli $conn): array
{
    $result = mysqli_query($conn, 'SELECT DISTINCT action FROM audit_logs ORDER BY action ASC');
    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = (string) $row['action'];
        }
    }

    return $rows;
}

function get_distinct_audit_tables(mysqli $conn): array
{
    $result = mysqli_query($conn, 'SELECT DISTINCT table_affected FROM audit_logs ORDER BY table_affected ASC');
    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = (string) $row['table_affected'];
        }
    }

    return $rows;
}
