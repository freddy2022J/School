<?php
declare(strict_types=1);

function is_valid_email(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function is_valid_date(string $value): bool
{
    $parsed = DateTime::createFromFormat('Y-m-d', $value);
    return $parsed !== false && $parsed->format('Y-m-d') === $value;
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

function validate_required_fields(array $input, array $required): array
{
    $errors = [];

    foreach ($required as $field) {
        $value = $input[$field] ?? null;
        if ($value === null || trim((string) $value) === '') {
            $errors[$field] = 'This field is required.';
        }
    }

    return $errors;
}

function validate_username(string $username): bool
{
    if (strlen($username) < 4 || strlen($username) > 100) {
        return false;
    }

    return (bool) preg_match('/^[A-Za-z0-9._-]+$/', $username);
}

function validate_role_id($roleId): bool
{
    return filter_var($roleId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false;
}
