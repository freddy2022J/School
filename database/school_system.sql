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

-- Guarded for idempotent re-runs: MariaDB has no ADD CONSTRAINT IF NOT EXISTS.
SET @fk_exists = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'student_admissions' AND CONSTRAINT_NAME = 'fk_admissions_converted_student');
SET @sql = IF(@fk_exists = 0,
    'ALTER TABLE student_admissions ADD CONSTRAINT fk_admissions_converted_student FOREIGN KEY (converted_student_id) REFERENCES students(id) ON DELETE SET NULL ON UPDATE RESTRICT',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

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

-- ============================================================
-- Academic Structure Phase 7: Departments/Classes extended,
-- Subjects, Class-Subject curriculum assignment, Teacher Allocation, HOD,
-- Class Teacher. No school_id (single-school), per earlier direction.
--
-- Deliberately NOT built here: academic_levels (EDUCATION_LEVELS constant
-- already serves this, established since Phase 4 and reused in Phase 6 --
-- a parallel table would fragment education-level modeling into two
-- systems), subject_groups/A-Level combinations (a real feature, but one
-- that intersects student registration -- picking a combination -- and
-- deserves its own focused turn), subject_levels junction (subjects keep a
-- single education_level column, same simplification classes already use),
-- class_history/allocation_history/academic_logs (reuse audit_logs, the
-- rule applied to every module so far), teacher_workloads as a stored
-- table (computed on the fly from class_subjects, same reasoning as every
-- other *_count column in this codebase -- a cached table would just drift).
-- ============================================================

ALTER TABLE departments ADD COLUMN IF NOT EXISTS short_name VARCHAR(20) DEFAULT NULL AFTER name;
ALTER TABLE departments ADD COLUMN IF NOT EXISTS color VARCHAR(20) DEFAULT 'slate' AFTER short_name;
ALTER TABLE departments ADD COLUMN IF NOT EXISTS icon VARCHAR(50) DEFAULT NULL AFTER color;
ALTER TABLE departments ADD COLUMN IF NOT EXISTS department_type ENUM('academic','administrative','technical','support') NOT NULL DEFAULT 'academic' AFTER icon;

CREATE TABLE IF NOT EXISTS department_heads (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    department_id INT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    qualification VARCHAR(190) DEFAULT NULL,
    experience_years SMALLINT UNSIGNED DEFAULT NULL,
    appointment_date DATE DEFAULT NULL,
    end_date DATE DEFAULT NULL,
    is_current TINYINT(1) NOT NULL DEFAULT 1,
    status ENUM('active','ended') NOT NULL DEFAULT 'active',
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_dept_heads_department (department_id, is_current),
    KEY idx_dept_heads_user (user_id),
    CONSTRAINT fk_dept_heads_department FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_dept_heads_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE classes ADD COLUMN IF NOT EXISTS class_code VARCHAR(30) DEFAULT NULL AFTER name;
ALTER TABLE classes ADD COLUMN IF NOT EXISTS department_id INT UNSIGNED DEFAULT NULL AFTER education_level;
ALTER TABLE classes ADD COLUMN IF NOT EXISTS default_classroom VARCHAR(100) DEFAULT NULL AFTER capacity;

-- MariaDB has no ADD CONSTRAINT IF NOT EXISTS; guard with the information_schema instead.
SET @fk_exists = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'classes' AND CONSTRAINT_NAME = 'fk_classes_department');
SET @sql = IF(@fk_exists = 0,
    'ALTER TABLE classes ADD CONSTRAINT fk_classes_department FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL ON UPDATE RESTRICT',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @uq_exists = (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'classes' AND INDEX_NAME = 'uq_classes_code');
SET @sql = IF(@uq_exists = 0,
    'ALTER TABLE classes ADD UNIQUE KEY uq_classes_code (class_code)',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS class_teachers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    class_id INT UNSIGNED NOT NULL,
    stream_id INT UNSIGNED DEFAULT NULL,
    academic_year_id INT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    appointment_date DATE DEFAULT NULL,
    end_date DATE DEFAULT NULL,
    is_current TINYINT(1) NOT NULL DEFAULT 1,
    status ENUM('active','ended') NOT NULL DEFAULT 'active',
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_class_teachers_class (class_id, academic_year_id, is_current),
    KEY idx_class_teachers_user (user_id),
    CONSTRAINT fk_class_teachers_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_class_teachers_stream FOREIGN KEY (stream_id) REFERENCES class_streams(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_class_teachers_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_class_teachers_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS subjects (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    short_name VARCHAR(20) DEFAULT NULL,
    code VARCHAR(30) NOT NULL,
    department_id INT UNSIGNED DEFAULT NULL,
    education_level ENUM('nursery','primary','o_level','a_level','tvet','mixed') NOT NULL DEFAULT 'primary',
    category ENUM('compulsory','optional','elective') NOT NULL DEFAULT 'compulsory',
    description VARCHAR(255) DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_subjects_name (name),
    UNIQUE KEY uq_subjects_code (code),
    KEY idx_subjects_department (department_id),
    CONSTRAINT fk_subjects_department FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS class_subjects (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    class_id INT UNSIGNED NOT NULL,
    subject_id INT UNSIGNED NOT NULL,
    academic_year_id INT UNSIGNED NOT NULL,
    teacher_user_id BIGINT UNSIGNED DEFAULT NULL,
    weekly_hours TINYINT UNSIGNED DEFAULT NULL,
    lessons_per_week TINYINT UNSIGNED DEFAULT NULL,
    lesson_duration_minutes SMALLINT UNSIGNED DEFAULT NULL,
    is_double_lesson TINYINT(1) NOT NULL DEFAULT 0,
    has_practical TINYINT(1) NOT NULL DEFAULT 0,
    has_lab TINYINT(1) NOT NULL DEFAULT 0,
    revision_sessions_per_week TINYINT UNSIGNED DEFAULT NULL,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_class_subject_year (class_id, subject_id, academic_year_id),
    KEY idx_class_subjects_teacher (teacher_user_id),
    KEY idx_class_subjects_subject (subject_id),
    CONSTRAINT fk_class_subjects_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_class_subjects_subject FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_class_subjects_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_class_subjects_teacher FOREIGN KEY (teacher_user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS teacher_allocations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    class_subject_id INT UNSIGNED NOT NULL,
    teacher_user_id BIGINT UNSIGNED NOT NULL,
    term_id INT UNSIGNED DEFAULT NULL,
    max_lessons TINYINT UNSIGNED DEFAULT NULL,
    appointment_date DATE DEFAULT NULL,
    end_date DATE DEFAULT NULL,
    is_current TINYINT(1) NOT NULL DEFAULT 1,
    status ENUM('active','ended') NOT NULL DEFAULT 'active',
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_teacher_alloc_class_subject (class_subject_id, is_current),
    KEY idx_teacher_alloc_teacher (teacher_user_id),
    CONSTRAINT fk_teacher_alloc_class_subject FOREIGN KEY (class_subject_id) REFERENCES class_subjects(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_teacher_alloc_teacher FOREIGN KEY (teacher_user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_teacher_alloc_term FOREIGN KEY (term_id) REFERENCES terms(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Permissions: reuse the existing Academic group (id via code lookup) for
-- every new code in this phase, rather than fragmenting Roles & Permissions
-- with a new group per feature.

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'departments', g.id, 'departments.assign_hod', 'Assign Head of Department', 'Appoint or end a department head'
FROM permission_groups g WHERE g.code = 'academic'
  AND NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'departments.assign_hod');

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'classes', g.id, 'classes.assign_teacher', 'Assign Class Teacher', 'Appoint or end a class teacher'
FROM permission_groups g WHERE g.code = 'academic'
  AND NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'classes.assign_teacher');

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'subjects', g.id, 'subjects.view', 'View subjects', 'View the subject catalog'
FROM permission_groups g WHERE g.code = 'academic'
  AND NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'subjects.view');

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'subjects', g.id, 'subjects.create', 'Create subjects', 'Add subjects to the catalog'
FROM permission_groups g WHERE g.code = 'academic'
  AND NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'subjects.create');

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'subjects', g.id, 'subjects.edit', 'Edit subjects', 'Edit or archive subjects'
FROM permission_groups g WHERE g.code = 'academic'
  AND NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'subjects.edit');

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'subjects', g.id, 'subjects.assign', 'Assign subjects to classes', 'Add or remove a class''s subjects and their teacher'
FROM permission_groups g WHERE g.code = 'academic'
  AND NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'subjects.assign');

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'subjects', g.id, 'subjects.manage_hours', 'Manage subject hours', 'Configure weekly hours/lessons for a class''s subject'
FROM permission_groups g WHERE g.code = 'academic'
  AND NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'subjects.manage_hours');

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'teacher_allocation', g.id, 'teacher_allocation.view', 'View teacher allocations', 'View which teacher is assigned where'
FROM permission_groups g WHERE g.code = 'academic'
  AND NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'teacher_allocation.view');

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'teacher_allocation', g.id, 'teacher_allocation.create', 'Create teacher allocations', 'Assign a teacher to a class''s subject'
FROM permission_groups g WHERE g.code = 'academic'
  AND NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'teacher_allocation.create');

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'teacher_allocation', g.id, 'teacher_allocation.edit', 'Edit teacher allocations', 'Reassign or end a teacher allocation'
FROM permission_groups g WHERE g.code = 'academic'
  AND NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'teacher_allocation.edit');

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'teacher_workload', g.id, 'teacher_workload.view', 'View teacher workload', 'View computed teaching workload'
FROM permission_groups g WHERE g.code = 'academic'
  AND NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'teacher_workload.view');

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'allocation_reports', g.id, 'allocation_reports.view', 'View allocation reports', 'View the academic structure dashboard and reports'
FROM permission_groups g WHERE g.code = 'academic'
  AND NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'allocation_reports.view');

INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN (
    'departments.assign_hod', 'classes.assign_teacher', 'subjects.view', 'subjects.create', 'subjects.edit',
    'subjects.assign', 'subjects.manage_hours', 'teacher_allocation.view', 'teacher_allocation.create',
    'teacher_allocation.edit', 'teacher_workload.view', 'allocation_reports.view'
)
WHERE r.code = 'super_admin'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Director: full academic oversight. Dean of Studies: manage departments,
-- classes, subjects, assign teachers, view workload/reports (per spec).
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN (
    'departments.manage', 'departments.assign_hod', 'classes.assign_teacher', 'subjects.view', 'subjects.create',
    'subjects.edit', 'subjects.assign', 'subjects.manage_hours', 'teacher_allocation.view', 'teacher_allocation.create',
    'teacher_allocation.edit', 'teacher_workload.view', 'allocation_reports.view'
)
WHERE r.code IN ('director', 'dos')
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Secretary: view-only, per spec ("View academic structure only, if permitted").
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN ('subjects.view', 'teacher_workload.view', 'allocation_reports.view')
WHERE r.code = 'secretary'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Teacher: subject catalog only. Deliberately NOT granted teacher_workload.view
-- or allocation_reports.view here -- without per-teacher row scoping (not
-- built yet), either would expose every teacher's workload/allocations to
-- every teacher, the same over-exposure concern already noted for
-- students.view on the teacher/parent roles in Phase 6.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code = 'subjects.view'
WHERE r.code = 'teacher'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

UPDATE permissions SET is_system = 1 WHERE code IN (
    'departments.assign_hod', 'classes.assign_teacher', 'subjects.view', 'subjects.create', 'subjects.edit',
    'subjects.assign', 'subjects.manage_hours', 'teacher_allocation.view', 'teacher_allocation.create',
    'teacher_allocation.edit', 'teacher_workload.view', 'allocation_reports.view'
);

-- ============================================================
-- Timetable Management Phase 8: Manual + rule-based automatic scheduling.
-- No school_id (single-school). Deliberately NOT built here:
-- teacher_availability/teacher_unavailability/teacher_preferences/
-- class_availability (conflict-checking is derived from actually-scheduled
-- timetable_entries plus the existing teacher_allocations data, rather than
-- a parallel constraint-config system); subject_requirements/
-- subject_period_requirements (class_subjects from Phase 7 already carries
-- weekly_hours/lessons_per_week/is_double_lesson/has_practical/has_lab per
-- class+subject+year -- reusing it, not duplicating it); timetable_conflicts
-- as a stored table (computed on demand, same reasoning as teacher workload
-- in Phase 7 -- a cached table would just drift); timetable_versions/
-- timetable_history/timetable_logs (reuse audit_logs plus a version int on
-- timetables, the rule applied since Phase 5); manual_adjustments as its own
-- table (reuse audit_logs -- undo/redo is explicitly deferred, this is a
-- read-only history trail, not an interactive stack).
-- ============================================================

CREATE TABLE IF NOT EXISTS timetable_periods (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    period_order INT NOT NULL,
    is_teaching_period TINYINT(1) NOT NULL DEFAULT 1,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_timetable_periods_order (period_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS timetable_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    working_days VARCHAR(20) NOT NULL DEFAULT '1,2,3,4,5',
    school_open_time TIME NOT NULL DEFAULT '07:30:00',
    school_close_time TIME NOT NULL DEFAULT '16:00:00',
    lesson_duration_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 40,
    max_lessons_per_teacher_per_day TINYINT UNSIGNED NOT NULL DEFAULT 6,
    max_lessons_per_teacher_per_week SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    max_lessons_per_student_per_day TINYINT UNSIGNED NOT NULL DEFAULT 8,
    max_double_lessons_per_week TINYINT UNSIGNED NOT NULL DEFAULT 4,
    updated_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO timetable_settings (id, working_days)
SELECT 1, '1,2,3,4,5' WHERE NOT EXISTS (SELECT 1 FROM timetable_settings WHERE id = 1);

INSERT INTO timetable_periods (name, start_time, end_time, period_order, is_teaching_period)
SELECT * FROM (SELECT 'Period 1' AS name, '07:30:00' AS start_time, '08:10:00' AS end_time, 1 AS period_order, 1 AS is_teaching_period) t
WHERE NOT EXISTS (SELECT 1 FROM timetable_periods WHERE period_order = 1);
INSERT INTO timetable_periods (name, start_time, end_time, period_order, is_teaching_period)
SELECT * FROM (SELECT 'Period 2', '08:10:00', '08:50:00', 2, 1) t
WHERE NOT EXISTS (SELECT 1 FROM timetable_periods WHERE period_order = 2);
INSERT INTO timetable_periods (name, start_time, end_time, period_order, is_teaching_period)
SELECT * FROM (SELECT 'Break', '08:50:00', '09:10:00', 3, 0) t
WHERE NOT EXISTS (SELECT 1 FROM timetable_periods WHERE period_order = 3);
INSERT INTO timetable_periods (name, start_time, end_time, period_order, is_teaching_period)
SELECT * FROM (SELECT 'Period 3', '09:10:00', '09:50:00', 4, 1) t
WHERE NOT EXISTS (SELECT 1 FROM timetable_periods WHERE period_order = 4);
INSERT INTO timetable_periods (name, start_time, end_time, period_order, is_teaching_period)
SELECT * FROM (SELECT 'Period 4', '09:50:00', '10:30:00', 5, 1) t
WHERE NOT EXISTS (SELECT 1 FROM timetable_periods WHERE period_order = 5);
INSERT INTO timetable_periods (name, start_time, end_time, period_order, is_teaching_period)
SELECT * FROM (SELECT 'Lunch', '10:30:00', '11:10:00', 6, 0) t
WHERE NOT EXISTS (SELECT 1 FROM timetable_periods WHERE period_order = 6);
INSERT INTO timetable_periods (name, start_time, end_time, period_order, is_teaching_period)
SELECT * FROM (SELECT 'Period 5', '11:10:00', '11:50:00', 7, 1) t
WHERE NOT EXISTS (SELECT 1 FROM timetable_periods WHERE period_order = 7);
INSERT INTO timetable_periods (name, start_time, end_time, period_order, is_teaching_period)
SELECT * FROM (SELECT 'Period 6', '11:50:00', '12:30:00', 8, 1) t
WHERE NOT EXISTS (SELECT 1 FROM timetable_periods WHERE period_order = 8);

CREATE TABLE IF NOT EXISTS timetables (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    academic_year_id INT UNSIGNED NOT NULL,
    term_id INT UNSIGNED NOT NULL,
    class_id INT UNSIGNED NOT NULL,
    stream_id INT UNSIGNED DEFAULT NULL,
    status ENUM('draft','published','archived') NOT NULL DEFAULT 'draft',
    version INT UNSIGNED NOT NULL DEFAULT 1,
    is_current TINYINT(1) NOT NULL DEFAULT 1,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_timetable_version (class_id, stream_id, term_id, version),
    KEY idx_timetables_current (class_id, term_id, is_current),
    KEY idx_timetables_term (term_id),
    CONSTRAINT fk_timetables_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_timetables_term FOREIGN KEY (term_id) REFERENCES terms(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_timetables_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_timetables_stream FOREIGN KEY (stream_id) REFERENCES class_streams(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_timetables_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS timetable_entries (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    timetable_id INT UNSIGNED NOT NULL,
    day_of_week TINYINT UNSIGNED NOT NULL,
    period_id INT UNSIGNED NOT NULL,
    class_subject_id INT UNSIGNED NOT NULL,
    teacher_user_id BIGINT UNSIGNED DEFAULT NULL,
    is_locked TINYINT(1) NOT NULL DEFAULT 0,
    notes VARCHAR(255) DEFAULT NULL,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_entry_slot (timetable_id, day_of_week, period_id),
    KEY idx_entries_teacher_slot (teacher_user_id, day_of_week, period_id),
    KEY idx_entries_class_subject (class_subject_id),
    CONSTRAINT fk_entries_timetable FOREIGN KEY (timetable_id) REFERENCES timetables(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_entries_period FOREIGN KEY (period_id) REFERENCES timetable_periods(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_entries_class_subject FOREIGN KEY (class_subject_id) REFERENCES class_subjects(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_entries_teacher FOREIGN KEY (teacher_user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permission_groups (name, code, color, display_order)
SELECT 'Timetable', 'timetable', 'violet', 28
WHERE NOT EXISTS (SELECT 1 FROM permission_groups WHERE code = 'timetable');

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'timetable', g.id, x.code, x.name, x.description
FROM permission_groups g
JOIN (
    SELECT 'timetable.view' AS code, 'View timetables' AS name, 'View own timetable and the timetable list' AS description
    UNION ALL SELECT 'timetable.create', 'Create timetables', 'Create a manual timetable'
    UNION ALL SELECT 'timetable.edit', 'Edit timetables', 'Edit timetable entries (move/swap/replace)'
    UNION ALL SELECT 'timetable.delete', 'Archive timetables', 'Archive/restore a timetable'
    UNION ALL SELECT 'timetable.generate', 'Generate timetables', 'Run the automatic timetable generator'
    UNION ALL SELECT 'timetable.publish', 'Publish timetables', 'Publish or unpublish a timetable'
    UNION ALL SELECT 'timetable.print', 'Print timetables', 'Print timetables'
    UNION ALL SELECT 'timetable.export', 'Export timetables', 'Export timetables to CSV'
    UNION ALL SELECT 'timetable.conflicts.view', 'View conflicts', 'View the conflict report'
    UNION ALL SELECT 'timetable.conflicts.resolve', 'Resolve conflicts', 'Resolve timetable conflicts'
    UNION ALL SELECT 'timetable.manual_adjust', 'Manual adjustments', 'Move/swap/lock/unlock lessons'
    UNION ALL SELECT 'timetable.teacher.view', 'View any teacher timetable', 'View any teacher''s timetable (not just your own)'
    UNION ALL SELECT 'timetable.class.view', 'View class timetables', 'View any class''s timetable'
    UNION ALL SELECT 'timetable.department.view', 'View department timetable', 'View a department''s aggregated timetable'
    UNION ALL SELECT 'timetable.school.view', 'View school timetable', 'View the whole-school timetable'
) x ON g.code = 'timetable'
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = x.code);

INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN (
    'timetable.view', 'timetable.create', 'timetable.edit', 'timetable.delete', 'timetable.generate',
    'timetable.publish', 'timetable.print', 'timetable.export', 'timetable.conflicts.view',
    'timetable.conflicts.resolve', 'timetable.manual_adjust', 'timetable.teacher.view', 'timetable.class.view',
    'timetable.department.view', 'timetable.school.view'
)
WHERE r.code = 'super_admin'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Director: view/approve/print per spec ("View all timetables, Approve
-- timetable, Print reports" -- approve maps to publish here).
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN (
    'timetable.view', 'timetable.publish', 'timetable.print', 'timetable.export', 'timetable.conflicts.view',
    'timetable.teacher.view', 'timetable.class.view', 'timetable.department.view', 'timetable.school.view'
)
WHERE r.code = 'director'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Dean of Studies: create/generate/resolve/publish, full operational control.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN (
    'timetable.view', 'timetable.create', 'timetable.edit', 'timetable.delete', 'timetable.generate',
    'timetable.publish', 'timetable.print', 'timetable.export', 'timetable.conflicts.view',
    'timetable.conflicts.resolve', 'timetable.manual_adjust', 'timetable.teacher.view', 'timetable.class.view',
    'timetable.department.view', 'timetable.school.view'
)
WHERE r.code = 'dos'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Secretary: view + print only, per spec ("View timetable, if permitted").
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN ('timetable.view', 'timetable.print')
WHERE r.code = 'secretary'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Teacher: their own timetable + print only. Deliberately NOT granted
-- timetable.teacher.view/class.view/department.view/school.view -- those
-- would let a teacher browse every other teacher's and every class's
-- schedule, the same over-exposure concern already applied to
-- students.view (Phase 6) and teacher_workload.view (Phase 7). The "My
-- Timetable" page uses timetable.view alone, scoped to the logged-in user.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN ('timetable.view', 'timetable.print')
WHERE r.code = 'teacher'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

UPDATE permissions SET is_system = 1 WHERE code IN (
    'timetable.view', 'timetable.create', 'timetable.edit', 'timetable.delete', 'timetable.generate',
    'timetable.publish', 'timetable.print', 'timetable.export', 'timetable.conflicts.view',
    'timetable.conflicts.resolve', 'timetable.manual_adjust', 'timetable.teacher.view', 'timetable.class.view',
    'timetable.department.view', 'timetable.school.view'
);

-- ============================================================
-- Fix: dashboard.view was only ever granted to super_admin. Every other
-- role (dos, secretary, teacher, parent, director, transport_manager,
-- senior_teacher) has been unable to reach the dashboard landing page since
-- it was first created -- caught while verifying the sidebar redesign
-- against the teacher role. Every real staff/user role needs a landing page.
-- ============================================================
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code = 'dashboard.view'
WHERE r.code != 'super_admin'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);
