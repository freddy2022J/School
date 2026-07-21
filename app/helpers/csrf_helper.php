<?php
declare(strict_types=1);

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
