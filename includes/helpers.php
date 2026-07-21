<?php
declare(strict_types=1);

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function get_client_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
        return '0.0.0.0';
    }

    return $ip;
}

function log_app_error(string $message): void
{
    error_log('[SMS] ' . $message);
}

function redirect_to(string $path): void
{
    header('Location: ' . $path);
    exit;
}

function read_json_input(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }

    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function json_response(bool $success, $data = null, string $message = '', array $errors = [], int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');

    echo json_encode([
        'success' => $success,
        'data' => $data,
        'message' => $message,
        'errors' => $errors,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

function random_token(int $bytes = 32): string
{
    return bin2hex(random_bytes($bytes));
}

function csrf_token(): string
{
    if (empty($_SESSION[CSRF_TOKEN_KEY])) {
        $_SESSION[CSRF_TOKEN_KEY] = random_token(32);
    }

    return (string) $_SESSION[CSRF_TOKEN_KEY];
}

function csrf_validate(?string $token): bool
{
    if (!isset($_SESSION[CSRF_TOKEN_KEY]) || $token === null) {
        return false;
    }

    return hash_equals((string) $_SESSION[CSRF_TOKEN_KEY], $token);
}

function is_valid_email(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function normalize_string(?string $value, int $maxLen = 255): string
{
    $value = trim((string) $value);
    if (mb_strlen($value) > $maxLen) {
        $value = mb_substr($value, 0, $maxLen);
    }

    return $value;
}

function validate_password_strength(string $password): bool
{
    if (strlen($password) < 10) {
        return false;
    }

    $hasUpper = (bool) preg_match('/[A-Z]/', $password);
    $hasLower = (bool) preg_match('/[a-z]/', $password);
    $hasDigit = (bool) preg_match('/[0-9]/', $password);

    return $hasUpper && $hasLower && $hasDigit;
}

function current_user_id(): int
{
    return (int) ($_SESSION['user_id'] ?? 0);
}

function parse_pagination(int $defaultPerPage = 20, int $maxPerPage = 100): array
{
    $page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
    $perPage = isset($_GET['per_page']) ? (int) $_GET['per_page'] : $defaultPerPage;

    if ($page < 1) {
        $page = 1;
    }
    if ($perPage < 1) {
        $perPage = $defaultPerPage;
    }
    if ($perPage > $maxPerPage) {
        $perPage = $maxPerPage;
    }

    return [
        'page' => $page,
        'per_page' => $perPage,
        'offset' => ($page - 1) * $perPage,
    ];
}
