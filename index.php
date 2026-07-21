<?php
declare(strict_types=1);

require_once __DIR__ . '/app/config/config.php';

if (current_user_id() > 0) {
    redirect_to('/School/dashboard.php');
}

redirect_to('/School/login.php');
