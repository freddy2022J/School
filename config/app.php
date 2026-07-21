<?php
declare(strict_types=1);

// Environment
const APP_NAME = 'Rwandan School Management System';
const APP_ENV = 'development'; // change to production in live environments
const APP_URL = 'http://localhost/School';
const APP_TIMEZONE = 'Africa/Kigali';

// Session + security
const SESSION_PERMISSION_TTL_SECONDS = 120;
const CSRF_TOKEN_KEY = 'csrf_token';

// Authentication hardening
const LOGIN_MAX_ATTEMPTS = 5;
const LOGIN_LOCKOUT_MINUTES = 15;
const PASSWORD_RESET_EXPIRY_MINUTES = 30;
const API_TOKEN_EXPIRY_HOURS = 24;

// CORS (adjust in production)
const API_ALLOWED_ORIGINS = [
    'http://localhost',
    'http://127.0.0.1',
    'http://localhost:5173'
];

// Upload constraints
const MAX_UPLOAD_BYTES = 5 * 1024 * 1024; // 5MB
const UPLOAD_STORAGE_PATH = __DIR__ . '/../storage/uploads';

// Database
const DB_HOST = '127.0.0.1';
const DB_USER = 'root';
const DB_PASS = '';
const DB_NAME = 'sc';
const DB_PORT = 3306;

if (!date_default_timezone_set(APP_TIMEZONE)) {
    date_default_timezone_set('UTC');
}
