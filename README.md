# Rwandan School Management System

Pure procedural PHP + MySQLi + TailwindCSS. No frameworks, no Composer, no OOP.

## Structure

- `app/config/` — bootstrap (`config.php`), DB connection, session hardening, constants
- `app/helpers/` — reusable function libraries (auth, permissions, CSRF, validation, uploads, audit, security)
- `app/middleware/` — page guards (`require_authentication`, `require_permission`, `require_role`, `require_guest`, `require_csrf`, `require_not_in_maintenance`)
- `app/services/` — per-module business logic, shared by both page controllers and `/api/` endpoints
- `app/includes/` — shared view partials (header, navbar, sidebar, footer, alerts)
- `modules/` — one folder per feature; page controllers with Tailwind UI
- `api/` — JSON-only endpoints for the same business logic, for AJAX and future external clients
- `database/school_system.sql` — full schema + seed data
- `storage/` — uploaded files, outside direct web access
- `logs/` — file-based logs (most operational logs live in DB tables: `audit_logs`, `login_attempts`)

## Setup

1. Create a MySQL/MariaDB database and import `database/school_system.sql`.
2. Set DB credentials in `app/config/constants.php`.
3. Visit `/modules/authentication/bootstrap_admin.php` once to create the first Super Admin account (development only).
4. Log in at `/login.php`.

## Status

Phase 1 (foundation: auth, RBAC, audit log) and Phase 2 Module 1 (academic years & terms) are built and live-tested.
