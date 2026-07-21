<?php
declare(strict_types=1);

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
