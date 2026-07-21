<?php
declare(strict_types=1);

const APP_TIMEZONE = 'Africa/Kigali';

if (!date_default_timezone_set(APP_TIMEZONE)) {
    date_default_timezone_set('UTC');
}
