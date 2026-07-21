<?php
declare(strict_types=1);

function require_not_in_maintenance(): void
{
    if (!MAINTENANCE_MODE) {
        return;
    }

    http_response_code(503);
    header('Retry-After: 3600');
    echo 'This system is temporarily down for maintenance. Please check back soon.';
    exit;
}
