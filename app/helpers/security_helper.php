<?php
declare(strict_types=1);

require_once __DIR__ . '/validation_helper.php';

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

function get_user_agent(): string
{
    return normalize_string($_SERVER['HTTP_USER_AGENT'] ?? '', 255);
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

function is_safe_local_redirect_path(?string $path): bool
{
    if ($path === null || $path === '') {
        return false;
    }

    // Must be an absolute in-app path (e.g. /School/modules/x.php), never a
    // scheme, a protocol-relative "//host" URL, or a backslash trick.
    if (!str_starts_with($path, '/School/') || str_starts_with($path, '//')) {
        return false;
    }

    if (str_contains($path, '://') || str_contains($path, '\\')) {
        return false;
    }

    return true;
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

function is_https_request(): bool
{
    return (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
        (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
    );
}

function enforce_https_if_production(): void
{
    if (APP_ENV !== 'production') {
        return;
    }

    if (!is_https_request()) {
        $host = $_SERVER['HTTP_HOST'] ?? '';
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        header('Location: https://' . $host . $uri, true, 301);
        exit;
    }
}

function set_security_headers(): void
{
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');

    // Tailwind CDN and minimal inline scripts/styles for procedural templates.
    $csp = "default-src 'self'; "
        . "script-src 'self' https://cdn.tailwindcss.com 'unsafe-inline'; "
        . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; "
        . "font-src 'self' https://fonts.gstatic.com data:; "
        . "img-src 'self' data:; "
        . "connect-src 'self'; "
        . "frame-ancestors 'none'; "
        . "base-uri 'self'; form-action 'self'";

    header('Content-Security-Policy: ' . $csp);
}

function set_api_cors_headers(): void
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';

    if ($origin !== '' && in_array($origin, API_ALLOWED_ORIGINS, true)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
        header('Access-Control-Allow-Credentials: true');
    }

    header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-CSRF-Token');
}

function handle_api_preflight(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}
