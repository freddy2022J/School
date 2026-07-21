<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

logout_user($conn);
redirect_to('/School/login.php');
