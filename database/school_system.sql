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

-- ============================================================
-- Enterprise Role & Permission Management
-- ============================================================

CREATE TABLE IF NOT EXISTS permission_groups (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    code VARCHAR(50) NOT NULL,
    color VARCHAR(20) NOT NULL DEFAULT 'slate',
    icon VARCHAR(50) DEFAULT NULL,
    display_order INT NOT NULL DEFAULT 0,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_permission_groups_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permission_groups (name, code, color, display_order)
SELECT v.name, v.code, v.color, v.ord FROM (
    SELECT 'Dashboard' AS name, 'dashboard' AS code, 'blue' AS color, 1 AS ord
    UNION ALL SELECT 'Schools', 'schools', 'teal', 2
    UNION ALL SELECT 'Users', 'users', 'blue', 3
    UNION ALL SELECT 'Roles', 'roles', 'violet', 4
    UNION ALL SELECT 'Permissions', 'permissions', 'violet', 5
    UNION ALL SELECT 'Academic', 'academic', 'blue', 6
    UNION ALL SELECT 'Students', 'students', 'blue', 7
    UNION ALL SELECT 'Parents', 'parents', 'teal', 8
    UNION ALL SELECT 'Teachers', 'teachers', 'blue', 9
    UNION ALL SELECT 'Director', 'director', 'slate', 10
    UNION ALL SELECT 'Dean Of Studies', 'dean_of_studies', 'slate', 11
    UNION ALL SELECT 'Dean Of Discipline', 'dean_of_discipline', 'red', 12
    UNION ALL SELECT 'Secretary', 'secretary', 'slate', 13
    UNION ALL SELECT 'Finance', 'finance', 'green', 14
    UNION ALL SELECT 'Attendance', 'attendance', 'amber', 15
    UNION ALL SELECT 'Homework', 'homework', 'amber', 16
    UNION ALL SELECT 'Exams', 'exams', 'red', 17
    UNION ALL SELECT 'Timetable', 'timetable', 'amber', 18
    UNION ALL SELECT 'Marks', 'marks', 'red', 19
    UNION ALL SELECT 'Library', 'library', 'teal', 20
    UNION ALL SELECT 'Reports', 'reports', 'slate', 21
    UNION ALL SELECT 'Communication', 'communication', 'teal', 22
    UNION ALL SELECT 'Analytics', 'analytics', 'violet', 23
    UNION ALL SELECT 'Settings', 'settings', 'slate', 24
    UNION ALL SELECT 'System', 'system', 'slate', 25
    UNION ALL SELECT 'Profile', 'profile', 'blue', 26
) v
WHERE NOT EXISTS (SELECT 1 FROM permission_groups WHERE code = v.code);

ALTER TABLE permissions ADD COLUMN IF NOT EXISTS group_id INT UNSIGNED DEFAULT NULL AFTER module;
ALTER TABLE permissions ADD COLUMN IF NOT EXISTS display_order INT NOT NULL DEFAULT 0 AFTER group_id;

-- Backfill group_id from the existing free-text module column (module and
-- permission_groups.code use the same values by convention).
UPDATE permissions p
JOIN permission_groups g ON g.code = p.module
SET p.group_id = g.id
WHERE p.group_id IS NULL;

ALTER TABLE roles ADD COLUMN IF NOT EXISTS color VARCHAR(20) NOT NULL DEFAULT 'slate' AFTER description;
ALTER TABLE roles ADD COLUMN IF NOT EXISTS icon VARCHAR(50) DEFAULT NULL AFTER color;
ALTER TABLE roles ADD COLUMN IF NOT EXISTS priority INT NOT NULL DEFAULT 0 AFTER icon;
ALTER TABLE roles ADD COLUMN IF NOT EXISTS notes TEXT DEFAULT NULL AFTER priority;

-- Temporary / time-limited permission overrides. NULL = permanent.
ALTER TABLE user_permissions ADD COLUMN IF NOT EXISTS expires_at DATETIME DEFAULT NULL AFTER reason;
ALTER TABLE user_permissions ADD COLUMN IF NOT EXISTS approval_notes VARCHAR(255) DEFAULT NULL AFTER created_by;

-- Sensible defaults for the built-in roles' chrome (color/priority); admins
-- can restyle any role, including these, from the edit screen.
UPDATE roles SET color = 'red', priority = 100 WHERE code = 'super_admin';
UPDATE roles SET color = 'violet', priority = 90 WHERE code = 'director';
UPDATE roles SET color = 'blue', priority = 80 WHERE code = 'dos';
UPDATE roles SET color = 'teal', priority = 60 WHERE code = 'secretary';
UPDATE roles SET color = 'amber', priority = 50 WHERE code = 'teacher';
UPDATE roles SET color = 'green', priority = 20 WHERE code = 'parent';

-- ============================================================
-- School Management: School Profile enrichment
-- (additive only -- school_level and ownership are kept and widened
-- rather than renamed/narrowed, so this stays safe to re-run and never
-- risks data loss on the existing schools table)
-- ============================================================

-- New, separate taxonomy from education_level/ownership (spec keeps all three distinct).
ALTER TABLE schools ADD COLUMN IF NOT EXISTS school_type ENUM('public','government_aided','private','faith_based','tvet','international') NOT NULL DEFAULT 'private' AFTER code;

-- Superseded by education_level going forward but kept for backward
-- compatibility (renaming a live enum column is riskier than adding a new one).
ALTER TABLE schools ADD COLUMN IF NOT EXISTS education_level ENUM('nursery','primary','o_level','a_level','tvet','mixed') NOT NULL DEFAULT 'primary' AFTER school_level;
UPDATE schools SET education_level = CASE school_level
    WHEN 'secondary' THEN 'o_level'
    WHEN 'combined' THEN 'mixed'
    WHEN 'tvet' THEN 'tvet'
    ELSE 'primary'
END;

-- Widen ownership to the richer spec list; existing private/public rows stay valid.
ALTER TABLE schools MODIFY COLUMN ownership ENUM('private','public','government','private_individual','church','ngo','organization') NOT NULL DEFAULT 'private';

-- Add 'closed' (permanently ceased operating) alongside the existing statuses.
ALTER TABLE schools MODIFY COLUMN status ENUM('pending','active','suspended','expired','closed') NOT NULL DEFAULT 'pending';

-- General profile
ALTER TABLE schools ADD COLUMN IF NOT EXISTS short_name VARCHAR(50) DEFAULT NULL AFTER name;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS ministry_registration_number VARCHAR(100) DEFAULT NULL AFTER registration_number;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS tax_identification_number VARCHAR(50) DEFAULT NULL AFTER ministry_registration_number;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS motto VARCHAR(255) DEFAULT NULL AFTER tax_identification_number;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS vision TEXT DEFAULT NULL AFTER motto;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS mission TEXT DEFAULT NULL AFTER vision;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS description TEXT DEFAULT NULL AFTER mission;

-- Regional / locale settings
ALTER TABLE schools ADD COLUMN IF NOT EXISTS language ENUM('english','kinyarwanda','french') NOT NULL DEFAULT 'english' AFTER description;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS currency VARCHAR(10) NOT NULL DEFAULT 'RWF' AFTER language;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS timezone VARCHAR(50) NOT NULL DEFAULT 'Africa/Kigali' AFTER currency;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS date_format VARCHAR(20) NOT NULL DEFAULT 'd/m/Y' AFTER timezone;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS time_format ENUM('12h','24h') NOT NULL DEFAULT '24h' AFTER date_format;

-- Contact information (phone/email/website already existed as the "primary" set)
ALTER TABLE schools ADD COLUMN IF NOT EXISTS admissions_email VARCHAR(190) DEFAULT NULL AFTER website;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS finance_email VARCHAR(190) DEFAULT NULL AFTER admissions_email;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS support_email VARCHAR(190) DEFAULT NULL AFTER finance_email;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS phone2 VARCHAR(20) DEFAULT NULL AFTER support_email;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS whatsapp VARCHAR(20) DEFAULT NULL AFTER phone2;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS facebook VARCHAR(190) DEFAULT NULL AFTER whatsapp;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS instagram VARCHAR(190) DEFAULT NULL AFTER facebook;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS linkedin VARCHAR(190) DEFAULT NULL AFTER instagram;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS twitter_x VARCHAR(190) DEFAULT NULL AFTER linkedin;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS youtube VARCHAR(190) DEFAULT NULL AFTER twitter_x;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS emergency_contact VARCHAR(190) DEFAULT NULL AFTER youtube;

-- Address (province/district/sector/cell/village already existed)
ALTER TABLE schools ADD COLUMN IF NOT EXISTS country VARCHAR(100) NOT NULL DEFAULT 'Rwanda' AFTER emergency_contact;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS postal_address VARCHAR(100) DEFAULT NULL AFTER village;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS street VARCHAR(190) DEFAULT NULL AFTER postal_address;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS building_name VARCHAR(100) DEFAULT NULL AFTER street;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS campus_name VARCHAR(100) DEFAULT NULL AFTER building_name;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS latitude DECIMAL(10,7) DEFAULT NULL AFTER campus_name;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS longitude DECIMAL(10,7) DEFAULT NULL AFTER latitude;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS google_maps_link VARCHAR(255) DEFAULT NULL AFTER longitude;

-- ============================================================
-- User Management: Departments + Staff Profile + Employment History
-- (single-school install, confirmed -- users/departments are not
-- school-scoped; address + emergency contact are embedded directly on
-- staff_profiles rather than normalized into their own tables, the same
-- pragmatic call already made for the schools table's own address fields)
-- ============================================================

CREATE TABLE IF NOT EXISTS departments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    code VARCHAR(30) NOT NULL,
    head_user_id BIGINT UNSIGNED DEFAULT NULL,
    description VARCHAR(255) DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_departments_code (code),
    KEY idx_departments_head (head_user_id),
    CONSTRAINT fk_departments_head FOREIGN KEY (head_user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Profile photo lives directly on users (like schools.logo_path) rather than
-- a separate user_profile_photos table -- it's 1:1 current-state data, and
-- this mirrors an already-proven pattern instead of adding a table for it.
ALTER TABLE users ADD COLUMN IF NOT EXISTS photo_path VARCHAR(255) DEFAULT NULL AFTER phone;

CREATE TABLE IF NOT EXISTS staff_profiles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    employee_id VARCHAR(30) DEFAULT NULL,
    first_name VARCHAR(100) DEFAULT NULL,
    middle_name VARCHAR(100) DEFAULT NULL,
    last_name VARCHAR(100) DEFAULT NULL,
    gender ENUM('male','female','other') DEFAULT NULL,
    date_of_birth DATE DEFAULT NULL,
    nationality VARCHAR(100) DEFAULT NULL,
    national_id_or_passport VARCHAR(50) DEFAULT NULL,
    department_id INT UNSIGNED DEFAULT NULL,
    -- Address (embedded, see note above)
    country VARCHAR(100) DEFAULT 'Rwanda',
    province VARCHAR(100) DEFAULT NULL,
    district VARCHAR(100) DEFAULT NULL,
    sector VARCHAR(100) DEFAULT NULL,
    cell VARCHAR(100) DEFAULT NULL,
    village VARCHAR(100) DEFAULT NULL,
    street VARCHAR(190) DEFAULT NULL,
    postal_address VARCHAR(100) DEFAULT NULL,
    -- Emergency contact (embedded, see note above)
    emergency_contact_name VARCHAR(190) DEFAULT NULL,
    emergency_contact_relationship VARCHAR(50) DEFAULT NULL,
    emergency_contact_phone VARCHAR(20) DEFAULT NULL,
    emergency_contact_email VARCHAR(190) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_staff_profiles_user (user_id),
    UNIQUE KEY uq_staff_profiles_employee_id (employee_id),
    KEY idx_staff_profiles_department (department_id),
    CONSTRAINT fk_staff_profiles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_staff_profiles_department FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Multiple rows per user supported (employment history); is_current marks
-- the active record. Enforcing "only one current" happens in the service
-- layer (clear the flag on others in the same transaction), the same
-- pattern already used for academic_years/terms "only one current".
CREATE TABLE IF NOT EXISTS staff_employment (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    employment_type ENUM('permanent','contract','part_time','intern','volunteer') NOT NULL DEFAULT 'permanent',
    position VARCHAR(150) DEFAULT NULL,
    department_id INT UNSIGNED DEFAULT NULL,
    supervisor_user_id BIGINT UNSIGNED DEFAULT NULL,
    joining_date DATE DEFAULT NULL,
    confirmation_date DATE DEFAULT NULL,
    contract_start DATE DEFAULT NULL,
    contract_end DATE DEFAULT NULL,
    salary_grade VARCHAR(50) DEFAULT NULL,
    working_hours VARCHAR(100) DEFAULT NULL,
    office VARCHAR(100) DEFAULT NULL,
    status ENUM('active','ended','on_leave') NOT NULL DEFAULT 'active',
    notes TEXT DEFAULT NULL,
    is_current TINYINT(1) NOT NULL DEFAULT 1,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_staff_employment_user (user_id),
    KEY idx_staff_employment_department (department_id),
    KEY idx_staff_employment_current (user_id, is_current),
    CONSTRAINT fk_staff_employment_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_staff_employment_department FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_staff_employment_supervisor FOREIGN KEY (supervisor_user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permission_groups (name, code, color, display_order)
SELECT 'Departments', 'departments', 'teal', 27
WHERE NOT EXISTS (SELECT 1 FROM permission_groups WHERE code = 'departments');

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'departments', g.id, 'departments.view', 'View departments', 'View the department list'
FROM permission_groups g WHERE g.code = 'departments'
  AND NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'departments.view');

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'departments', g.id, 'departments.manage', 'Manage departments', 'Create/edit/delete departments'
FROM permission_groups g WHERE g.code = 'departments'
  AND NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'departments.manage');

INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN ('departments.view', 'departments.manage')
WHERE r.code = 'super_admin'
  AND NOT EXISTS (
      SELECT 1 FROM role_permissions rp
      WHERE rp.role_id = r.id AND rp.permission_id = p.id
  );

UPDATE permissions SET is_system = 1 WHERE code IN ('departments.view', 'departments.manage');

-- ============================================================
-- Student Management Phase 6a: Admission -> Registration -> Profile -> Parents
-- (single-school install, no school_id -- same call as every table so far.
-- Scope: the core lifecycle backbone. Deliberately NOT included here:
-- student_medical_records, student_previous_schools (folded into
-- student_admissions as embedded columns, same reasoning as staff_profiles'
-- embedded address/emergency contact), student_history/student_activity_logs
-- (reuse audit_logs, the same rule applied to every other module),
-- student_transfers/student_promotions/student_graduations/student_archive
-- (status column covers archive; the dedicated workflows are a future phase).
-- ============================================================

CREATE TABLE IF NOT EXISTS classes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL,
    education_level ENUM('nursery','primary','o_level','a_level','tvet','mixed') NOT NULL DEFAULT 'primary',
    capacity INT UNSIGNED DEFAULT NULL,
    display_order INT NOT NULL DEFAULT 0,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_classes_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS class_streams (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    class_id INT UNSIGNED NOT NULL,
    name VARCHAR(50) NOT NULL,
    capacity INT UNSIGNED DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_class_streams (class_id, name),
    CONSTRAINT fk_class_streams_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS student_admissions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    admission_number VARCHAR(30) NOT NULL,
    first_name VARCHAR(100) NOT NULL,
    middle_name VARCHAR(100) DEFAULT NULL,
    last_name VARCHAR(100) NOT NULL,
    gender ENUM('male','female','other') NOT NULL,
    date_of_birth DATE NOT NULL,
    birth_certificate_number VARCHAR(50) DEFAULT NULL,
    nationality VARCHAR(100) DEFAULT 'Rwandan',
    religion VARCHAR(100) DEFAULT NULL,
    photo_path VARCHAR(255) DEFAULT NULL,
    national_id VARCHAR(50) DEFAULT NULL,
    previous_school_name VARCHAR(190) DEFAULT NULL,
    previous_last_class VARCHAR(50) DEFAULT NULL,
    previous_year_completed SMALLINT UNSIGNED DEFAULT NULL,
    previous_academic_performance VARCHAR(100) DEFAULT NULL,
    previous_reason_for_leaving VARCHAR(255) DEFAULT NULL,
    father_name VARCHAR(190) DEFAULT NULL,
    mother_name VARCHAR(190) DEFAULT NULL,
    guardian_name VARCHAR(190) DEFAULT NULL,
    guardian_relationship VARCHAR(50) DEFAULT NULL,
    parent_phone VARCHAR(20) DEFAULT NULL,
    parent_email VARCHAR(190) DEFAULT NULL,
    parent_address VARCHAR(255) DEFAULT NULL,
    parent_occupation VARCHAR(100) DEFAULT NULL,
    admission_date DATE NOT NULL,
    academic_year_id INT UNSIGNED DEFAULT NULL,
    class_applying_id INT UNSIGNED DEFAULT NULL,
    education_level ENUM('nursery','primary','o_level','a_level','tvet','mixed') DEFAULT NULL,
    previous_results VARCHAR(255) DEFAULT NULL,
    admission_status ENUM('pending','approved','rejected','waiting_list') NOT NULL DEFAULT 'pending',
    reviewed_by BIGINT UNSIGNED DEFAULT NULL,
    reviewed_at TIMESTAMP NULL DEFAULT NULL,
    review_notes VARCHAR(500) DEFAULT NULL,
    converted_student_id INT UNSIGNED DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_admissions_number (admission_number),
    KEY idx_admissions_status (admission_status),
    KEY idx_admissions_name (last_name, first_name, date_of_birth),
    CONSTRAINT fk_admissions_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_admissions_class FOREIGN KEY (class_applying_id) REFERENCES classes(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_admissions_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_admissions_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS students (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    admission_id INT UNSIGNED DEFAULT NULL,
    student_code VARCHAR(30) NOT NULL,
    admission_number VARCHAR(30) DEFAULT NULL,
    first_name VARCHAR(100) NOT NULL,
    middle_name VARCHAR(100) DEFAULT NULL,
    last_name VARCHAR(100) NOT NULL,
    gender ENUM('male','female','other') NOT NULL,
    date_of_birth DATE NOT NULL,
    birth_certificate_number VARCHAR(50) DEFAULT NULL,
    national_id VARCHAR(50) DEFAULT NULL,
    nationality VARCHAR(100) DEFAULT 'Rwandan',
    religion VARCHAR(100) DEFAULT NULL,
    photo_path VARCHAR(255) DEFAULT NULL,
    country VARCHAR(100) DEFAULT 'Rwanda',
    province VARCHAR(100) DEFAULT NULL,
    district VARCHAR(100) DEFAULT NULL,
    sector VARCHAR(100) DEFAULT NULL,
    cell VARCHAR(100) DEFAULT NULL,
    village VARCHAR(100) DEFAULT NULL,
    street VARCHAR(190) DEFAULT NULL,
    emergency_contact_name VARCHAR(190) DEFAULT NULL,
    emergency_contact_relationship VARCHAR(50) DEFAULT NULL,
    emergency_contact_phone VARCHAR(20) DEFAULT NULL,
    emergency_contact_email VARCHAR(190) DEFAULT NULL,
    boarding_status ENUM('day','boarding') NOT NULL DEFAULT 'day',
    scholarship_status ENUM('none','partial','full') NOT NULL DEFAULT 'none',
    fee_category VARCHAR(50) DEFAULT NULL,
    status ENUM('active','transferred','graduated','withdrawn','archived') NOT NULL DEFAULT 'active',
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_students_code (student_code),
    KEY idx_students_status (status),
    KEY idx_students_name (last_name, first_name),
    CONSTRAINT fk_students_admission FOREIGN KEY (admission_id) REFERENCES student_admissions(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_students_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE student_admissions ADD CONSTRAINT fk_admissions_converted_student
    FOREIGN KEY (converted_student_id) REFERENCES students(id) ON DELETE SET NULL ON UPDATE RESTRICT;

CREATE TABLE IF NOT EXISTS student_enrollments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id INT UNSIGNED NOT NULL,
    academic_year_id INT UNSIGNED NOT NULL,
    class_id INT UNSIGNED NOT NULL,
    stream_id INT UNSIGNED DEFAULT NULL,
    enrollment_date DATE DEFAULT NULL,
    status ENUM('active','promoted','repeated','transferred','withdrawn') NOT NULL DEFAULT 'active',
    is_current TINYINT(1) NOT NULL DEFAULT 1,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_enrollments_student (student_id, is_current),
    KEY idx_enrollments_class (class_id, stream_id),
    CONSTRAINT fk_enrollments_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_enrollments_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_enrollments_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_enrollments_stream FOREIGN KEY (stream_id) REFERENCES class_streams(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_enrollments_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS parents (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(190) NOT NULL,
    phone VARCHAR(20) DEFAULT NULL,
    email VARCHAR(190) DEFAULT NULL,
    national_id VARCHAR(50) DEFAULT NULL,
    address VARCHAR(255) DEFAULT NULL,
    occupation VARCHAR(100) DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_parents_name (full_name),
    KEY idx_parents_phone (phone),
    CONSTRAINT fk_parents_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS student_parent_relationships (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id INT UNSIGNED NOT NULL,
    parent_id INT UNSIGNED NOT NULL,
    relationship_type ENUM('father','mother','guardian','sponsor','relative') NOT NULL,
    is_primary_contact TINYINT(1) NOT NULL DEFAULT 0,
    is_emergency_contact TINYINT(1) NOT NULL DEFAULT 0,
    receive_notifications TINYINT(1) NOT NULL DEFAULT 1,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_student_parent (student_id, parent_id),
    KEY idx_rel_parent (parent_id),
    CONSTRAINT fk_rel_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_rel_parent FOREIGN KEY (parent_id) REFERENCES parents(id) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS student_documents (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id INT UNSIGNED NOT NULL,
    document_type ENUM('birth_certificate','report_card','passport_photo','medical_certificate','national_id','transfer_letter','certificate','other') NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    original_name VARCHAR(255) DEFAULT NULL,
    notes VARCHAR(255) DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    uploaded_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_documents_student (student_id, document_type),
    CONSTRAINT fk_documents_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_documents_uploader FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Permissions: Students group (id=7) and Parents group (id=8) were already
-- seeded in permission_groups from the original foundational schema; Classes
-- rides on the existing Academic group (id=6) rather than a new one.

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'classes', g.id, 'classes.view', 'View classes', 'View classes and streams'
FROM permission_groups g WHERE g.code = 'academic'
  AND NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'classes.view');

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'classes', g.id, 'classes.manage', 'Manage classes', 'Create/edit/delete classes and streams'
FROM permission_groups g WHERE g.code = 'academic'
  AND NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'classes.manage');

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'students', g.id, 'students.view', 'View students', 'View the student directory and profiles'
FROM permission_groups g WHERE g.code = 'students'
  AND NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'students.view');

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'students', g.id, 'students.create', 'Create students', 'Create student records directly'
FROM permission_groups g WHERE g.code = 'students'
  AND NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'students.create');

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'students', g.id, 'students.edit', 'Edit students', 'Edit student profiles'
FROM permission_groups g WHERE g.code = 'students'
  AND NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'students.edit');

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'students', g.id, 'students.delete', 'Archive students', 'Archive/restore student records'
FROM permission_groups g WHERE g.code = 'students'
  AND NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'students.delete');

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'students', g.id, 'students.admit', 'Admit students', 'Create and edit admission applications'
FROM permission_groups g WHERE g.code = 'students'
  AND NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'students.admit');

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'students', g.id, 'students.approve_admission', 'Approve admissions', 'Approve, reject or waitlist admissions'
FROM permission_groups g WHERE g.code = 'students'
  AND NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'students.approve_admission');

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'students', g.id, 'students.register', 'Register students', 'Convert an approved admission into an active student'
FROM permission_groups g WHERE g.code = 'students'
  AND NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'students.register');

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'students', g.id, 'students.documents.manage', 'Manage student documents', 'Upload, download and archive student documents'
FROM permission_groups g WHERE g.code = 'students'
  AND NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'students.documents.manage');

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'students', g.id, 'students.parent.manage', 'Manage parent links', 'Link and unlink parents/guardians to students'
FROM permission_groups g WHERE g.code = 'students'
  AND NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'students.parent.manage');

INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN (
    'classes.view', 'classes.manage', 'students.view', 'students.create', 'students.edit',
    'students.delete', 'students.admit', 'students.approve_admission', 'students.register',
    'students.documents.manage', 'students.parent.manage'
)
WHERE r.code = 'super_admin'
  AND NOT EXISTS (
      SELECT 1 FROM role_permissions rp
      WHERE rp.role_id = r.id AND rp.permission_id = p.id
  );

-- Sensible defaults for existing roles, matching the spec's stated access
-- rules where the role already exists in this system. Deliberately NOT
-- granted: teacher (spec wants "assigned students" only -- no class-teacher
-- assignment concept exists yet, so granting broad students.view would be a
-- bigger scope expansion than a sidebar default should quietly make) and
-- parent (spec wants "linked children only" -- no parent-user-account
-- linkage exists yet, so granting students.view would let a parent see every
-- student). Both are left for the phase that builds real scoping.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN (
    'classes.view', 'students.view', 'students.admit', 'students.register',
    'students.documents.manage', 'students.parent.manage'
)
WHERE r.code = 'secretary'
  AND NOT EXISTS (
      SELECT 1 FROM role_permissions rp
      WHERE rp.role_id = r.id AND rp.permission_id = p.id
  );

INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN ('classes.view', 'classes.manage', 'students.view', 'students.edit')
WHERE r.code = 'dos'
  AND NOT EXISTS (
      SELECT 1 FROM role_permissions rp
      WHERE rp.role_id = r.id AND rp.permission_id = p.id
  );

INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN ('students.view', 'students.approve_admission')
WHERE r.code = 'director'
  AND NOT EXISTS (
      SELECT 1 FROM role_permissions rp
      WHERE rp.role_id = r.id AND rp.permission_id = p.id
  );

UPDATE permissions SET is_system = 1 WHERE code IN (
    'classes.view', 'classes.manage', 'students.view', 'students.create', 'students.edit',
    'students.delete', 'students.admit', 'students.approve_admission', 'students.register',
    'students.documents.manage', 'students.parent.manage'
);
