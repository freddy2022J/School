-- Rwandan School Management System (SMS)
-- Phase 1 schema (foundation)
-- Engine: InnoDB
-- Charset: utf8mb4

SET NAMES utf8mb4;
SET time_zone = '+00:00';

CREATE TABLE IF NOT EXISTS roles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    code VARCHAR(50) NOT NULL,
    description VARCHAR(255) DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_roles_code (code),
    KEY idx_roles_is_deleted (is_deleted)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS permissions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    module VARCHAR(100) NOT NULL,
    code VARCHAR(100) NOT NULL,
    name VARCHAR(150) NOT NULL,
    description VARCHAR(255) DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_permissions_code (code),
    KEY idx_permissions_module (module),
    KEY idx_permissions_is_deleted (is_deleted)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    role_id INT UNSIGNED NOT NULL,
    username VARCHAR(100) NOT NULL,
    email VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    full_name VARCHAR(190) NOT NULL,
    phone VARCHAR(30) DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    force_password_change TINYINT(1) NOT NULL DEFAULT 0,
    last_login_at DATETIME DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_username (username),
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_role_id (role_id),
    KEY idx_users_active_deleted (is_active, is_deleted),
    CONSTRAINT fk_users_role FOREIGN KEY (role_id)
        REFERENCES roles(id)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS role_permissions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    role_id INT UNSIGNED NOT NULL,
    permission_id INT UNSIGNED NOT NULL,
    is_allowed TINYINT(1) NOT NULL DEFAULT 1,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_role_permissions (role_id, permission_id),
    KEY idx_role_permissions_permission_id (permission_id),
    KEY idx_role_permissions_role_deleted (role_id, is_deleted),
    CONSTRAINT fk_role_permissions_role FOREIGN KEY (role_id)
        REFERENCES roles(id)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT,
    CONSTRAINT fk_role_permissions_permission FOREIGN KEY (permission_id)
        REFERENCES permissions(id)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_permissions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    permission_id INT UNSIGNED NOT NULL,
    is_allowed TINYINT(1) NOT NULL,
    reason VARCHAR(255) DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_user_permissions (user_id, permission_id),
    KEY idx_user_permissions_permission_id (permission_id),
    KEY idx_user_permissions_user_deleted (user_id, is_deleted),
    CONSTRAINT fk_user_permissions_user FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT,
    CONSTRAINT fk_user_permissions_permission FOREIGN KEY (permission_id)
        REFERENCES permissions(id)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    attempt_count INT UNSIGNED NOT NULL DEFAULT 0,
    last_attempt_at DATETIME NOT NULL,
    locked_until DATETIME DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_login_attempts_username_ip (username, ip_address),
    KEY idx_login_attempts_locked_until (locked_until),
    KEY idx_login_attempts_last_attempt (last_attempt_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS password_resets (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_password_resets_token_hash (token_hash),
    KEY idx_password_resets_user_id (user_id),
    KEY idx_password_resets_expires_at (expires_at),
    CONSTRAINT fk_password_resets_user FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS api_tokens (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    last_used_at DATETIME DEFAULT NULL,
    revoked_at DATETIME DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_api_tokens_token_hash (token_hash),
    KEY idx_api_tokens_user_id (user_id),
    KEY idx_api_tokens_expires_at (expires_at),
    KEY idx_api_tokens_revoked_at (revoked_at),
    CONSTRAINT fk_api_tokens_user FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED DEFAULT NULL,
    action VARCHAR(100) NOT NULL,
    table_affected VARCHAR(100) NOT NULL,
    record_id BIGINT UNSIGNED DEFAULT NULL,
    old_value JSON DEFAULT NULL,
    new_value JSON DEFAULT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_audit_user_id (user_id),
    KEY idx_audit_table_record (table_affected, record_id),
    KEY idx_audit_created_at (created_at),
    CONSTRAINT fk_audit_user FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed roles
INSERT INTO roles (name, code, description)
SELECT 'Super Admin', 'super_admin', 'System-wide administrator'
WHERE NOT EXISTS (SELECT 1 FROM roles WHERE code = 'super_admin');

INSERT INTO roles (name, code, description)
SELECT 'Director of Studies', 'dos', 'Academic administration role'
WHERE NOT EXISTS (SELECT 1 FROM roles WHERE code = 'dos');

INSERT INTO roles (name, code, description)
SELECT 'Secretary', 'secretary', 'Admissions and records support'
WHERE NOT EXISTS (SELECT 1 FROM roles WHERE code = 'secretary');

INSERT INTO roles (name, code, description)
SELECT 'Teacher', 'teacher', 'Classroom and marks management role'
WHERE NOT EXISTS (SELECT 1 FROM roles WHERE code = 'teacher');

INSERT INTO roles (name, code, description)
SELECT 'Parent', 'parent', 'Parent/guardian portal role'
WHERE NOT EXISTS (SELECT 1 FROM roles WHERE code = 'parent');

-- Seed permissions for Phase 1
INSERT INTO permissions (module, code, name, description)
SELECT 'dashboard', 'dashboard.view', 'View dashboard', 'Access role dashboard'
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'dashboard.view');

INSERT INTO permissions (module, code, name, description)
SELECT 'users', 'users.create', 'Create users', 'Create new user accounts'
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'users.create');

INSERT INTO permissions (module, code, name, description)
SELECT 'users', 'users.manage_permissions', 'Manage permissions', 'Assign role/user permission overrides'
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'users.manage_permissions');

-- Give Super Admin full Phase 1 permissions
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON 1=1
WHERE r.code = 'super_admin'
  AND p.code IN ('dashboard.view', 'users.create', 'users.manage_permissions')
  AND NOT EXISTS (
      SELECT 1 FROM role_permissions rp
      WHERE rp.role_id = r.id
        AND rp.permission_id = p.id
  );

-- ============================================================
-- Phase 2, Module 1: Academic Years & Terms
-- ============================================================

-- "Director of Studies" is the same role the wider role list calls
-- "Dean of Studies" -- rename in place rather than creating a duplicate.
UPDATE roles SET name = 'Dean of Studies' WHERE code = 'dos' AND name = 'Director of Studies';

-- New top-level school role (oversight, no day-to-day academic admin).
INSERT INTO roles (name, code, description)
SELECT 'Director', 'director', 'School director/principal, school-wide oversight'
WHERE NOT EXISTS (SELECT 1 FROM roles WHERE code = 'director');

CREATE TABLE IF NOT EXISTS academic_years (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL COMMENT 'e.g. 2026',
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    is_current TINYINT(1) NOT NULL DEFAULT 0,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_academic_years_name (name),
    KEY idx_academic_years_current (is_current),
    KEY idx_academic_years_deleted (is_deleted)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS terms (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    academic_year_id INT UNSIGNED NOT NULL,
    name VARCHAR(50) NOT NULL COMMENT 'e.g. Term 1',
    term_order TINYINT UNSIGNED NOT NULL COMMENT '1, 2, 3 ... within the year',
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    is_current TINYINT(1) NOT NULL DEFAULT 0,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_terms_year_order (academic_year_id, term_order),
    KEY idx_terms_year (academic_year_id),
    KEY idx_terms_current (is_current),
    KEY idx_terms_deleted (is_deleted),
    CONSTRAINT fk_terms_academic_year FOREIGN KEY (academic_year_id)
        REFERENCES academic_years(id)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permissions (module, code, name, description)
SELECT 'academic', 'academic.manage', 'Manage academic years/terms', 'Create/edit academic years and terms, set current term'
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'academic.manage');

INSERT INTO permissions (module, code, name, description)
SELECT 'academic', 'academic.view', 'View academic years/terms', 'Read-only visibility of academic years and terms'
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'academic.view');

-- Super Admin + Dean of Studies manage; Director/Secretary/Teacher get read visibility.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code = 'academic.manage'
WHERE r.code IN ('super_admin', 'dos')
  AND NOT EXISTS (
      SELECT 1 FROM role_permissions rp
      WHERE rp.role_id = r.id AND rp.permission_id = p.id
  );

INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code = 'academic.view'
WHERE r.code IN ('super_admin', 'dos', 'director', 'secretary', 'teacher')
  AND NOT EXISTS (
      SELECT 1 FROM role_permissions rp
      WHERE rp.role_id = r.id AND rp.permission_id = p.id
  );

-- ============================================================
-- Authentication Module: login history + remember-me tokens
-- ============================================================

-- Full historical login trail (every attempt, success or failure). Distinct
-- from login_attempts, which is only a short-lived rate-limit counter.
CREATE TABLE IF NOT EXISTS login_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED DEFAULT NULL,
    username_attempted VARCHAR(190) NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    user_agent VARCHAR(255) DEFAULT NULL,
    success TINYINT(1) NOT NULL DEFAULT 0,
    failure_reason VARCHAR(50) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_login_logs_user (user_id),
    KEY idx_login_logs_created (created_at),
    KEY idx_login_logs_ip_created (ip_address, created_at),
    CONSTRAINT fk_login_logs_user FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE SET NULL
        ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- "Remember me" persistent login. Selector is looked up directly (safe,
-- not secret); validator is only ever compared as a hash via hash_equals,
-- and rotates on every use so a replayed stolen cookie is detectable.
CREATE TABLE IF NOT EXISTS remember_tokens (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    selector CHAR(24) NOT NULL,
    validator_hash CHAR(64) NOT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    user_agent VARCHAR(255) DEFAULT NULL,
    expires_at DATETIME NOT NULL,
    revoked_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_remember_tokens_selector (selector),
    KEY idx_remember_tokens_user (user_id),
    KEY idx_remember_tokens_expires (expires_at),
    CONSTRAINT fk_remember_tokens_user FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE CASCADE
        ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permissions (module, code, name, description)
SELECT 'profile', 'profile.manage', 'Manage own profile', 'Edit own profile details and change own password'
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'profile.manage');

-- Every account, of every role, can manage their own profile.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code = 'profile.manage'
WHERE NOT EXISTS (
    SELECT 1 FROM role_permissions rp
    WHERE rp.role_id = r.id AND rp.permission_id = p.id
);

-- ============================================================
-- Super Admin Module: School Management (registry, not live
-- multi-tenant data isolation -- this install remains single-school;
-- "schools" here is Super Admin's directory of schools on the platform)
-- ============================================================

CREATE TABLE IF NOT EXISTS schools (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(190) NOT NULL,
    code VARCHAR(30) NOT NULL,
    registration_number VARCHAR(100) DEFAULT NULL,
    school_level ENUM('primary','secondary','tvet','combined') NOT NULL,
    ownership ENUM('private','public') NOT NULL,
    province VARCHAR(100) NOT NULL,
    district VARCHAR(100) NOT NULL,
    sector VARCHAR(100) DEFAULT NULL,
    cell VARCHAR(100) DEFAULT NULL,
    village VARCHAR(100) DEFAULT NULL,
    phone VARCHAR(20) DEFAULT NULL,
    email VARCHAR(190) DEFAULT NULL,
    website VARCHAR(190) DEFAULT NULL,
    director_name VARCHAR(190) DEFAULT NULL,
    dos_name VARCHAR(190) DEFAULT NULL,
    accountant_name VARCHAR(190) DEFAULT NULL,
    logo_path VARCHAR(255) DEFAULT NULL,
    status ENUM('pending','active','suspended','expired') NOT NULL DEFAULT 'pending',
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_schools_code (code),
    UNIQUE KEY uq_schools_registration_number (registration_number),
    KEY idx_schools_name (name),
    KEY idx_schools_status (status),
    KEY idx_schools_deleted (is_deleted),
    KEY idx_schools_level_ownership (school_level, ownership)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permissions (module, code, name, description)
SELECT 'schools', 'schools.view', 'View schools', 'View the platform schools registry'
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'schools.view');

INSERT INTO permissions (module, code, name, description)
SELECT 'schools', 'schools.manage', 'Manage schools', 'Create/edit schools, change status, delete/restore'
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'schools.manage');

-- Super Admin only: schools are platform-owner territory, not a school-staff permission.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN ('schools.view', 'schools.manage')
WHERE r.code = 'super_admin'
  AND NOT EXISTS (
      SELECT 1 FROM role_permissions rp
      WHERE rp.role_id = r.id AND rp.permission_id = p.id
  );

-- ============================================================
-- Super Admin Module, part 2: User / Role / Permission Management
-- ============================================================

ALTER TABLE roles ADD COLUMN IF NOT EXISTS is_system TINYINT(1) NOT NULL DEFAULT 0 AFTER is_active;

-- Seeded roles are protected from deletion/rename by non-superadmin actions.
UPDATE roles SET is_system = 1 WHERE code IN ('super_admin', 'dos', 'secretary', 'teacher', 'parent', 'director');

INSERT INTO permissions (module, code, name, description)
SELECT 'users', 'users.view', 'View users', 'View the full user directory, profiles, and activity'
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'users.view');

INSERT INTO permissions (module, code, name, description)
SELECT 'users', 'users.manage', 'Manage users', 'Edit, deactivate, delete, reset password, unlock any account'
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'users.manage');

INSERT INTO permissions (module, code, name, description)
SELECT 'roles', 'roles.view', 'View roles', 'View the role list and their permissions'
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'roles.view');

INSERT INTO permissions (module, code, name, description)
SELECT 'roles', 'roles.manage', 'Manage roles', 'Create/edit/delete/duplicate roles'
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'roles.manage');

INSERT INTO permissions (module, code, name, description)
SELECT 'permissions', 'permissions.view', 'View permissions', 'View the permission catalog and assignments'
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'permissions.view');

INSERT INTO permissions (module, code, name, description)
SELECT 'permissions', 'permissions.manage', 'Manage permissions', 'Create/edit/delete permissions, assign to roles, grant/deny user overrides'
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'permissions.manage');

INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN ('users.view', 'users.manage', 'roles.view', 'roles.manage', 'permissions.view', 'permissions.manage')
WHERE r.code = 'super_admin'
  AND NOT EXISTS (
      SELECT 1 FROM role_permissions rp
      WHERE rp.role_id = r.id AND rp.permission_id = p.id
  );

-- Permissions the PHP code itself hardcodes a require_permission() check
-- against; deleting one would 500 a live page, so these can't be deleted
-- via the UI. Custom permissions Super Admin creates later stay deletable.
ALTER TABLE permissions ADD COLUMN IF NOT EXISTS is_system TINYINT(1) NOT NULL DEFAULT 0 AFTER description;

UPDATE permissions SET is_system = 1 WHERE code IN (
    'dashboard.view', 'users.create', 'users.manage_permissions', 'users.view', 'users.manage',
    'roles.view', 'roles.manage', 'permissions.view', 'permissions.manage',
    'academic.view', 'academic.manage', 'profile.manage', 'schools.view', 'schools.manage'
);

-- Who granted/denied this per-user override, for accountability. No FK: kept
-- as a plain reference (this install's MariaDB doesn't support a conditional
-- "ADD CONSTRAINT IF NOT EXISTS", and the audit_logs row on the same action
-- already gives a durable, queryable trail).
ALTER TABLE user_permissions ADD COLUMN IF NOT EXISTS created_by BIGINT UNSIGNED DEFAULT NULL AFTER reason;
