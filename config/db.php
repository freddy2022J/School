<?php
declare(strict_types=1);

require_once __DIR__ . '/app.php';

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Strict');

    $isHttps = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
        (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
    );

    ini_set('session.cookie_secure', $isHttps ? '1' : '0');
    session_name('SMSSESSID');
    session_start();
}

mysqli_report(MYSQLI_REPORT_OFF);

function db_connection(): mysqli
{
    static $conn = null;

    if ($conn instanceof mysqli) {
        return $conn;
    }

    $conn = mysqli_init();
    if (!$conn) {
        error_log('Database init failed.');
        http_response_code(500);
        exit('Application initialization error.');
    }

    mysqli_options($conn, MYSQLI_OPT_CONNECT_TIMEOUT, 5);

    $connected = mysqli_real_connect(
        $conn,
        DB_HOST,
        DB_USER,
        DB_PASS,
        DB_NAME,
        DB_PORT
    );

    if (!$connected) {
        error_log('Database connection failed: ' . mysqli_connect_error());
        http_response_code(500);
        exit('Database connection error.');
    }

    if (!mysqli_set_charset($conn, 'utf8mb4')) {
        error_log('Failed setting utf8mb4 charset: ' . mysqli_error($conn));
        http_response_code(500);
        exit('Database charset configuration error.');
    }

    return $conn;
}
