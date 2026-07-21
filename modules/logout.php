<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

logout_user();
redirect_to('/School/modules/login.php');
