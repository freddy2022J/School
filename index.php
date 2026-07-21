<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (current_user_id() > 0) {
    redirect_to('/School/modules/dashboard.php');
}

redirect_to('/School/modules/login.php');
