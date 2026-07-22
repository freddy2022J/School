<?php
declare(strict_types=1);

// Environment
const APP_NAME = 'Rwandan School Management System';
const APP_ENV = 'development'; // change to production in live environments
const APP_URL = 'http://localhost/School';
const MAINTENANCE_MODE = false;

// Session + security
const SESSION_PERMISSION_TTL_SECONDS = 120;
const CSRF_TOKEN_KEY = 'csrf_token';

// Authentication hardening
const LOGIN_MAX_ATTEMPTS = 5;
const LOGIN_LOCKOUT_MINUTES = 15;
const PASSWORD_RESET_EXPIRY_MINUTES = 30;
const API_TOKEN_EXPIRY_HOURS = 24;
const REMEMBER_TOKEN_DAYS = 30;
const REMEMBER_COOKIE_NAME = 'sms_remember';

// CORS (adjust in production)
const API_ALLOWED_ORIGINS = [
    'http://localhost',
    'http://127.0.0.1',
    'http://localhost:5173',
];

// Upload constraints
const MAX_UPLOAD_BYTES = 5 * 1024 * 1024; // 5MB
const UPLOAD_STORAGE_PATH = __DIR__ . '/../../storage/documents';
// Logos are public-facing branding (shown in the UI), unlike everything else
// in storage/, which sits behind an access-controlled path.
const SCHOOL_LOGO_STORAGE_PATH = __DIR__ . '/../../assets/logos';
const SCHOOL_LOGO_PUBLIC_PATH = '/School/assets/logos';
// Staff/admin profile photos, same public-facing reasoning as school logos
// (shown as avatars throughout the UI). Student photos are more privacy
// sensitive and, when that module is built, should get their own
// access-controlled path under storage/ instead -- do not reuse this one.
const USER_PHOTO_STORAGE_PATH = __DIR__ . '/../../assets/photos';
const USER_PHOTO_PUBLIC_PATH = '/School/assets/photos';
// Student photos and documents are privacy-sensitive (minors' records), so
// unlike staff photos/school logos they live under storage/ (Apache-denied,
// .htaccess) and are only ever served through a permission-gated PHP
// endpoint that streams the bytes -- never a public path in an <img src>.
const STUDENT_PHOTO_STORAGE_PATH = __DIR__ . '/../../storage/student_photos';
const STUDENT_DOCUMENT_STORAGE_PATH = __DIR__ . '/../../storage/documents';

// Database
const DB_HOST = '127.0.0.1';
const DB_USER = 'root';
const DB_PASS = '';
const DB_NAME = 'sc';
const DB_PORT = 3306;
