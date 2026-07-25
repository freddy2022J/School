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
    UNION ALL SELECT 'timetable.daily.view', 'View daily timetable (all)', 'View the today-focused timetable for any class/teacher/department, not just your own day'
    UNION ALL SELECT 'timetable.settings.manage', 'Manage timetable settings', 'Configure periods, working days, lesson limits'
) x ON g.code = 'timetable'
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = x.code);

INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN (
    'timetable.view', 'timetable.create', 'timetable.edit', 'timetable.delete', 'timetable.generate',
    'timetable.publish', 'timetable.print', 'timetable.export', 'timetable.conflicts.view',
    'timetable.conflicts.resolve', 'timetable.manual_adjust', 'timetable.teacher.view', 'timetable.class.view',
    'timetable.department.view', 'timetable.school.view', 'timetable.daily.view', 'timetable.settings.manage'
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
    'timetable.teacher.view', 'timetable.class.view', 'timetable.department.view', 'timetable.school.view',
    'timetable.daily.view'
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
    'timetable.department.view', 'timetable.school.view', 'timetable.daily.view', 'timetable.settings.manage'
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
    'timetable.department.view', 'timetable.school.view', 'timetable.daily.view', 'timetable.settings.manage'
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

-- ============================================================
-- Attendance Management Phase 9a: Student attendance core (roster marking,
-- daily register, per-student history, configurable statuses, an in-app
-- notification log). Single-school (no school_id). No separate history/log
-- table -- reuses audit_logs via insert_audit_log() like every other module.
-- Deliberately NOT built here: teacher/staff attendance (Phase 9b, different
-- roster shape/audience entirely); correction-request/DOS/Director-approval
-- workflow (Phase 9c); real email/SMS/WhatsApp sending (no transport is
-- wired up anywhere in this codebase yet -- attendance_notifications is a
-- reviewable in-app log only); parent portal visibility (no parent-user-to-
-- student link exists yet, per the Phase 6 schema comment); biometric/QR/
-- RFID/GPS check-in; PDF export (no PDF library anywhere in this project --
-- CSV export + browser print, the same substitute every other module uses).
-- ============================================================

CREATE TABLE IF NOT EXISTS attendance_statuses (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL,
    short_code VARCHAR(10) NOT NULL,
    color VARCHAR(20) NOT NULL DEFAULT 'slate',
    counts_towards_percentage DECIMAL(5,2) DEFAULT NULL COMMENT 'Weight 0-100 applied when averaging attendance %; NULL excludes the day from both the numerator and denominator (Holiday/Weekend/Unknown)',
    send_notification TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Reserved for a future real transport; today only queues a row in attendance_notifications',
    display_order INT NOT NULL DEFAULT 0,
    is_system TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Seeded status, protected from deletion via the UI',
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_attendance_statuses_short_code (short_code),
    UNIQUE KEY uq_attendance_statuses_name (name),
    KEY idx_attendance_statuses_order (display_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO attendance_statuses (name, short_code, color, counts_towards_percentage, send_notification, display_order, is_system)
SELECT v.name, v.short_code, v.color, v.pct, v.notify, v.ord, v.is_system FROM (
    SELECT 'Present' AS name, 'P' AS short_code, 'green' AS color, 100.00 AS pct, 0 AS notify, 1 AS ord, 1 AS is_system
    UNION ALL SELECT 'Absent', 'A', 'red', 0.00, 1, 2, 1
    UNION ALL SELECT 'Late', 'L', 'amber', 100.00, 1, 3, 1
    UNION ALL SELECT 'Excused', 'EX', 'blue', 100.00, 0, 4, 0
    UNION ALL SELECT 'Medical Leave', 'ML', 'teal', 100.00, 0, 5, 0
    UNION ALL SELECT 'Permission', 'PM', 'violet', 100.00, 0, 6, 0
    UNION ALL SELECT 'School Activity', 'SA', 'teal', 100.00, 0, 7, 0
    UNION ALL SELECT 'Suspended', 'SU', 'red', 0.00, 1, 8, 0
    UNION ALL SELECT 'Holiday', 'H', 'slate', NULL, 0, 9, 1
    UNION ALL SELECT 'Weekend', 'WE', 'slate', NULL, 0, 10, 1
    UNION ALL SELECT 'Unknown', 'U', 'slate', NULL, 0, 11, 1
) v
WHERE NOT EXISTS (SELECT 1 FROM attendance_statuses WHERE short_code = v.short_code);

CREATE TABLE IF NOT EXISTS attendance_sessions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    academic_year_id INT UNSIGNED NOT NULL,
    term_id INT UNSIGNED NOT NULL,
    class_id INT UNSIGNED NOT NULL,
    stream_id INT UNSIGNED DEFAULT NULL,
    stream_key INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'COALESCE(stream_id, 0), maintained by the service layer -- exists only so the unique key below cannot silently allow duplicate whole-class sessions (InnoDB treats every NULL as distinct in a unique index, which stream_id alone would not guard against)',
    session_date DATE NOT NULL,
    session_type ENUM('full_day','morning','afternoon','subject') NOT NULL DEFAULT 'full_day',
    class_subject_id INT UNSIGNED DEFAULT NULL,
    class_subject_key INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'COALESCE(class_subject_id, 0) -- same reasoning as stream_key',
    timetable_entry_id INT UNSIGNED DEFAULT NULL COMMENT 'Optional provenance link to the scheduled lesson this session was raised from; not part of the identity/uniqueness',
    status ENUM('draft','submitted','locked') NOT NULL DEFAULT 'draft',
    notes VARCHAR(255) DEFAULT NULL,
    submitted_by BIGINT UNSIGNED DEFAULT NULL,
    submitted_at TIMESTAMP NULL DEFAULT NULL,
    locked_by BIGINT UNSIGNED DEFAULT NULL,
    locked_at TIMESTAMP NULL DEFAULT NULL,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_attendance_session (class_id, stream_key, session_date, session_type, class_subject_key),
    KEY idx_attendance_sessions_date (session_date),
    KEY idx_attendance_sessions_class_date (class_id, stream_id, session_date),
    KEY idx_attendance_sessions_status (status),
    KEY idx_attendance_sessions_class_subject (class_subject_id),
    KEY idx_attendance_sessions_year_term (academic_year_id, term_id),
    CONSTRAINT fk_attendance_sessions_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_attendance_sessions_term FOREIGN KEY (term_id) REFERENCES terms(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_attendance_sessions_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_attendance_sessions_stream FOREIGN KEY (stream_id) REFERENCES class_streams(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_attendance_sessions_class_subject FOREIGN KEY (class_subject_id) REFERENCES class_subjects(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_attendance_sessions_timetable_entry FOREIGN KEY (timetable_entry_id) REFERENCES timetable_entries(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_attendance_sessions_submitted_by FOREIGN KEY (submitted_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_attendance_sessions_locked_by FOREIGN KEY (locked_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_attendance_sessions_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS student_attendance (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    session_id INT UNSIGNED NOT NULL,
    student_id INT UNSIGNED NOT NULL,
    enrollment_id INT UNSIGNED NOT NULL,
    status_id INT UNSIGNED NOT NULL,
    remarks VARCHAR(255) DEFAULT NULL,
    arrival_time TIME DEFAULT NULL,
    departure_time TIME DEFAULT NULL,
    marked_by BIGINT UNSIGNED DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_student_attendance_session_student (session_id, student_id),
    KEY idx_student_attendance_student (student_id, session_id),
    KEY idx_student_attendance_status (status_id),
    KEY idx_student_attendance_enrollment (enrollment_id),
    CONSTRAINT fk_student_attendance_session FOREIGN KEY (session_id) REFERENCES attendance_sessions(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_student_attendance_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_student_attendance_enrollment FOREIGN KEY (enrollment_id) REFERENCES student_enrollments(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_student_attendance_status FOREIGN KEY (status_id) REFERENCES attendance_statuses(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_student_attendance_marked_by FOREIGN KEY (marked_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS attendance_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    late_after_time TIME NOT NULL DEFAULT '08:00:00',
    min_attendance_percent_for_exams DECIMAL(5,2) NOT NULL DEFAULT 75.00,
    warning_absence_threshold TINYINT UNSIGNED NOT NULL DEFAULT 3 COMMENT 'Consecutive absences that flag a warning in the register/history views',
    auto_lock_after_days TINYINT UNSIGNED NOT NULL DEFAULT 3 COMMENT 'Days after submission a session is treated as soft-locked for editing (see attendance_session_is_editable()); the stored locked status only ever flips via an explicit manual action -- there is no scheduler anywhere in this codebase to flip it automatically',
    default_session_type ENUM('full_day','morning','afternoon','subject') NOT NULL DEFAULT 'full_day',
    updated_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_attendance_settings_updated_by FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO attendance_settings (id)
SELECT 1 WHERE NOT EXISTS (SELECT 1 FROM attendance_settings WHERE id = 1);

CREATE TABLE IF NOT EXISTS attendance_holidays (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    holiday_date DATE NOT NULL,
    name VARCHAR(150) NOT NULL,
    is_recurring TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'If set, the month/day of holiday_date repeats every year regardless of the stored year',
    created_by BIGINT UNSIGNED DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_attendance_holidays_date_name (holiday_date, name),
    KEY idx_attendance_holidays_date (holiday_date),
    CONSTRAINT fk_attendance_holidays_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS attendance_notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_attendance_id BIGINT UNSIGNED DEFAULT NULL,
    student_id INT UNSIGNED NOT NULL,
    event_type ENUM('absent','late','warning_threshold') NOT NULL,
    message VARCHAR(255) NOT NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_attendance_notifications_student (student_id, created_at),
    KEY idx_attendance_notifications_unread (is_read),
    CONSTRAINT fk_attendance_notifications_record FOREIGN KEY (student_attendance_id) REFERENCES student_attendance(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_attendance_notifications_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='In-app log only -- no email/SMS/WhatsApp transport exists in this codebase yet, this is reviewable in-app and ready to wire up once one does.';

-- Permissions: reuse the existing 'attendance' permission_group (id=15,
-- seeded in an earlier phase in anticipation of this work), not a new group.

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'attendance', g.id, x.code, x.name, x.description
FROM permission_groups g
JOIN (
    SELECT 'attendance.view' AS code, 'View attendance' AS name, 'View the daily attendance register' AS description
    UNION ALL SELECT 'attendance.take', 'Take attendance', 'Mark a class roster present/absent/late/etc for a session'
    UNION ALL SELECT 'attendance.edit', 'Edit attendance', 'Edit an already-submitted attendance session'
    UNION ALL SELECT 'attendance.delete', 'Delete attendance', 'Void/delete a submitted attendance session, or unlock one'
    UNION ALL SELECT 'attendance.history.view', 'View attendance history', 'View a student''s attendance timeline and percentage summary'
    UNION ALL SELECT 'attendance.report.view', 'View attendance reports', 'View aggregated attendance reports and the notification log'
    UNION ALL SELECT 'attendance.export', 'Export attendance', 'Export the attendance register to CSV'
    UNION ALL SELECT 'attendance.settings.manage', 'Manage attendance settings', 'Configure attendance statuses, settings and holidays'
) x ON g.code = 'attendance'
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = x.code);

-- Super Admin: full access, per spec.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN (
    'attendance.view', 'attendance.take', 'attendance.edit', 'attendance.delete',
    'attendance.history.view', 'attendance.report.view', 'attendance.export', 'attendance.settings.manage'
)
WHERE r.code = 'super_admin'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Director + Dean of Studies: oversight per spec ("View all attendance,
-- Reports" / "Reports") -- NOT settings.manage, which the spec reserves
-- implicitly to Super Admin's "Full access" alone.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN ('attendance.view', 'attendance.report.view')
WHERE r.code IN ('director', 'dos')
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Teacher: take + edit + history, per spec ("Take attendance for assigned
-- classes only", "View attendance history of assigned students") --
-- ownership is enforced in attendance_service.php via class_teachers/
-- teacher_allocations, the same "same permission code, ownership enforced
-- in the service layer" pattern already used for timetable.edit.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN ('attendance.take', 'attendance.edit', 'attendance.history.view')
WHERE r.code = 'teacher'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Secretary: view-only, per spec.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code = 'attendance.view'
WHERE r.code = 'secretary'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

UPDATE permissions SET is_system = 1 WHERE code IN (
    'attendance.view', 'attendance.take', 'attendance.edit', 'attendance.delete',
    'attendance.history.view', 'attendance.report.view', 'attendance.export', 'attendance.settings.manage'
);

-- ============================================================
-- Homework, Assignments & Digital Learning Phase 10a: teacher/staff-facing
-- homework creation + management and a learning-materials library only.
-- Single-school (no school_id). Consolidated from a 17-table wishlist down
-- to 4 tables by reusing class_subjects (Phase 7) as the class+subject+
-- teacher anchor and audit_logs for history, the same ratio as Attendance
-- 9a. Deliberately NOT built here (all deferred to a future Phase 10b, once
-- student accounts/parent-account linkage exist -- still absent, confirmed
-- again this phase): student_submissions and any submission-lifecycle
-- status values (in_progress/submitted/late_submission/under_review/
-- graded/returned/completed -- those describe a *submission's* state, not
-- a homework's); grading/rubrics/feedback (no grading_scale/letter_grade
-- table exists anywhere yet); late-penalty/max-attempts/allow-late-
-- submission settings (submission-behavior, not homework-behavior);
-- homework-triggered notifications (no recipient to notify without a
-- student/parent account, and no transport is wired up anywhere in this
-- codebase yet); the full group_assignment workflow (leader, shared
-- submission, individual contribution notes) -- the type value is
-- selectable now, the workflow is not; HOD-gated access tiers (no hod role
-- exists, matching how the Attendance phase already skipped this).
-- ============================================================

CREATE TABLE IF NOT EXISTS homeworks (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    class_subject_id INT UNSIGNED NOT NULL,
    term_id INT UNSIGNED NOT NULL,
    homework_code VARCHAR(30) NOT NULL,
    title VARCHAR(190) NOT NULL,
    homework_type ENUM('homework','assignment','project','research','practical','group_assignment','revision_exercise','quiz_preparation') NOT NULL DEFAULT 'homework',
    description TEXT DEFAULT NULL,
    objectives TEXT DEFAULT NULL,
    expected_outcome TEXT DEFAULT NULL,
    submission_guidelines TEXT DEFAULT NULL,
    estimated_completion_minutes SMALLINT UNSIGNED DEFAULT NULL,
    max_score DECIMAL(6,2) NOT NULL DEFAULT 100.00,
    passing_score DECIMAL(6,2) DEFAULT NULL,
    difficulty_level ENUM('easy','medium','hard') NOT NULL DEFAULT 'medium',
    assigned_date DATE NOT NULL,
    due_date DATE NOT NULL,
    due_time TIME DEFAULT NULL,
    is_visible_to_students TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Forward-compatible with a future student portal (Phase 10b) -- nothing reads this flag yet',
    status ENUM('draft','published','archived','cancelled') NOT NULL DEFAULT 'draft' COMMENT 'Homework lifecycle only. Submission-lifecycle values (submitted/graded/etc) belong on a future student_submissions.status in Phase 10b, not here.',
    created_by BIGINT UNSIGNED DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_homeworks_code (homework_code),
    KEY idx_homeworks_class_subject (class_subject_id),
    KEY idx_homeworks_term (term_id),
    KEY idx_homeworks_status (status),
    KEY idx_homeworks_due_date (due_date),
    CONSTRAINT fk_homeworks_class_subject FOREIGN KEY (class_subject_id) REFERENCES class_subjects(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_homeworks_term FOREIGN KEY (term_id) REFERENCES terms(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_homeworks_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS homework_attachments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    homework_id INT UNSIGNED NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    original_name VARCHAR(255) DEFAULT NULL,
    mime_type VARCHAR(100) DEFAULT NULL,
    file_size INT UNSIGNED DEFAULT NULL,
    uploaded_by BIGINT UNSIGNED DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_homework_attachments_homework (homework_id),
    CONSTRAINT fk_homework_attachments_homework FOREIGN KEY (homework_id) REFERENCES homeworks(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_homework_attachments_uploader FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS learning_materials (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    class_subject_id INT UNSIGNED DEFAULT NULL COMMENT 'NULL = general material, not tied to one class/subject',
    title VARCHAR(190) NOT NULL,
    description TEXT DEFAULT NULL,
    material_type ENUM('lesson_notes','reference_book','worksheet','video','audio','external_link','presentation') NOT NULL,
    file_path VARCHAR(255) DEFAULT NULL,
    original_name VARCHAR(255) DEFAULT NULL,
    mime_type VARCHAR(100) DEFAULT NULL,
    file_size INT UNSIGNED DEFAULT NULL,
    external_url VARCHAR(500) DEFAULT NULL COMMENT 'Exactly one of file_path/external_url is set -- enforced in homework_service.php, not a DB CHECK constraint (this codebase avoids those)',
    uploaded_by BIGINT UNSIGNED DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_learning_materials_class_subject (class_subject_id),
    KEY idx_learning_materials_type (material_type),
    CONSTRAINT fk_learning_materials_class_subject FOREIGN KEY (class_subject_id) REFERENCES class_subjects(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_learning_materials_uploader FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS homework_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    default_max_score DECIMAL(6,2) NOT NULL DEFAULT 100.00,
    default_passing_score DECIMAL(6,2) NOT NULL DEFAULT 50.00,
    updated_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_homework_settings_updated_by FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO homework_settings (id)
SELECT 1 WHERE NOT EXISTS (SELECT 1 FROM homework_settings WHERE id = 1);

-- Permissions: reuse the existing 'homework' permission_group (color amber,
-- seeded in an earlier phase in anticipation of this work), not a new group.
-- Deliberately NOT seeded here (Phase 10b, once real pages enforce them):
-- homework.student.submit, homework.teacher.grade, homework.feedback.manage,
-- homework.analytics.view.

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'homework', g.id, x.code, x.name, x.description
FROM permission_groups g
JOIN (
    SELECT 'homework.view' AS code, 'View homework' AS name, 'View homework and learning materials' AS description
    UNION ALL SELECT 'homework.create', 'Create homework', 'Create new homework/assignments'
    UNION ALL SELECT 'homework.edit', 'Edit homework', 'Edit an existing homework/assignment'
    UNION ALL SELECT 'homework.delete', 'Delete homework', 'Soft-delete a homework/assignment'
    UNION ALL SELECT 'homework.publish', 'Publish homework', 'Publish a draft homework'
    UNION ALL SELECT 'homework.archive', 'Archive homework', 'Archive, restore or cancel a homework'
    UNION ALL SELECT 'homework.resources.manage', 'Manage learning materials', 'Upload/delete learning materials and homework attachments'
    UNION ALL SELECT 'homework.export', 'Export homework', 'Export the homework list to CSV'
    UNION ALL SELECT 'homework.settings.manage', 'Manage homework settings', 'Configure default scoring settings'
) x ON g.code = 'homework'
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = x.code);

-- Super Admin: full access.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN (
    'homework.view', 'homework.create', 'homework.edit', 'homework.delete', 'homework.publish',
    'homework.archive', 'homework.resources.manage', 'homework.export', 'homework.settings.manage'
)
WHERE r.code = 'super_admin'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Director: oversight only, no content control.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN ('homework.view', 'homework.export')
WHERE r.code = 'director'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Dean of Studies: operational oversight (view/export/settings), mirroring
-- the broad-but-not-content-creation access DOS got in the Timetable phase.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN ('homework.view', 'homework.export', 'homework.settings.manage')
WHERE r.code = 'dos'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Teacher: full content control, ownership-scoped in homework_service.php
-- via teacher_teaches_class_subject() -- same "same permission code,
-- ownership enforced in the service/page layer" pattern already used for
-- attendance.take/edit and timetable.edit.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN (
    'homework.view', 'homework.create', 'homework.edit', 'homework.publish',
    'homework.archive', 'homework.resources.manage'
)
WHERE r.code = 'teacher'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Secretary: view-only.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code = 'homework.view'
WHERE r.code = 'secretary'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

UPDATE permissions SET is_system = 1 WHERE code IN (
    'homework.view', 'homework.create', 'homework.edit', 'homework.delete', 'homework.publish',
    'homework.archive', 'homework.resources.manage', 'homework.export', 'homework.settings.manage'
);

-- ============================================================
-- System Settings Module Phase 11: consolidates the multi-school
-- `modules/schools/*` + `api/schools/*` CRUD (deleted this phase -- this
-- install is single-school, and that module let a second school row be
-- created with zero guard) into a permission-scoped Settings area built on
-- the SAME `schools` table and the same get_primary_school() read path
-- already used by header/sidebar/login. Branding fields join the schools
-- table directly (it only ever has one row, so a separate table would only
-- earn its keep in a real multi-tenant system). Security/notification
-- settings follow the single-row `id=1` idiom already used by
-- timetable_settings/attendance_settings/homework_settings. Deliberately
-- NOT built here: a new academic_settings table (would duplicate fields
-- that already live in timetable_settings/attendance_settings/
-- homework_settings -- Academic Settings is a links hub, not a form), real
-- i18n/translation (Language stores a preference field only), and
-- email/SMS/WhatsApp notification delivery (no transport exists; one real
-- in-app toggle for attendance notifications, matching the Phase 9a
-- precedent, plus visibly-disabled placeholder rows for the rest).
-- ============================================================

-- Branding: logo already existed; stamp/signature/letterhead are new
-- upload targets (own access-controlled storage/branding/ path, unlike the
-- public assets/logos/ -- a stamp/signature being publicly guessable is a
-- mild forgery risk a logo isn't). accent_color is a whitelist string
-- against a small fixed palette, never a freeform hex/color-picker value,
-- since Tailwind is CDN-loaded here and can't compile arbitrary DB-driven
-- utility classes at runtime.
ALTER TABLE schools ADD COLUMN IF NOT EXISTS stamp_path VARCHAR(255) DEFAULT NULL AFTER logo_path;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS signature_path VARCHAR(255) DEFAULT NULL AFTER stamp_path;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS letterhead_path VARCHAR(255) DEFAULT NULL AFTER signature_path;
ALTER TABLE schools ADD COLUMN IF NOT EXISTS accent_color VARCHAR(20) NOT NULL DEFAULT 'blue' AFTER letterhead_path;

-- Security settings: single-row idiom, mirrors homework_settings. Narrow on
-- purpose -- only the two fields actually wired into live auth code this
-- phase (app/helpers/auth_helper.php's lockout accounting). Session TTL /
-- password-reset expiry / remember-me days stay as constants.php values,
-- shown read-only for reference on the settings page.
CREATE TABLE IF NOT EXISTS security_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    login_max_attempts TINYINT UNSIGNED NOT NULL DEFAULT 5,
    login_lockout_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 15,
    updated_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_security_settings_updated_by FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO security_settings (id)
SELECT 1 WHERE NOT EXISTS (SELECT 1 FROM security_settings WHERE id = 1);

-- Notification settings: single-row idiom. One real column -- everything
-- else the spec lists (email/SMS/WhatsApp/fee/exam/result/discipline) has
-- no backing delivery mechanism yet, so the UI shows those as visibly-
-- disabled placeholder rows rather than fake-functional toggles.
CREATE TABLE IF NOT EXISTS notification_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    attendance_notifications_enabled TINYINT(1) NOT NULL DEFAULT 1,
    updated_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_notification_settings_updated_by FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO notification_settings (id)
SELECT 1 WHERE NOT EXISTS (SELECT 1 FROM notification_settings WHERE id = 1);

-- 'settings' (order 24) and 'system' (order 25) permission_groups already
-- exist, pre-seeded in anticipation of this phase and unused until now --
-- reuse them. Only 'security' and 'backup' are genuinely new groups.
INSERT INTO permission_groups (name, code, color, display_order)
SELECT 'Security', 'security', 'red', 29
WHERE NOT EXISTS (SELECT 1 FROM permission_groups WHERE code = 'security');

INSERT INTO permission_groups (name, code, color, display_order)
SELECT 'Backup', 'backup', 'slate', 30
WHERE NOT EXISTS (SELECT 1 FROM permission_groups WHERE code = 'backup');

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'settings', g.id, x.code, x.name, x.description
FROM permission_groups g
JOIN (
    SELECT 'settings.view' AS code, 'View settings' AS name, 'View the System Settings area' AS description
    UNION ALL SELECT 'settings.edit', 'Edit settings', 'Edit general/notification/language preferences'
    UNION ALL SELECT 'school_profile.view', 'View school profile', 'View the single School Profile record'
    UNION ALL SELECT 'school_profile.edit', 'Edit school profile', 'Edit the single School Profile record'
    UNION ALL SELECT 'branding.manage', 'Manage branding', 'Manage logo, stamp, signature, letterhead and accent color'
    UNION ALL SELECT 'contacts.manage', 'Manage contacts', 'Manage the school''s contact information'
    UNION ALL SELECT 'address.manage', 'Manage address', 'Manage the school''s address information'
    UNION ALL SELECT 'academic_settings.manage', 'Manage academic settings', 'Access the academic settings hub'
) x ON g.code = 'settings'
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = x.code);

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'security', g.id, 'security_settings.manage', 'Manage security settings', 'Configure login lockout policy'
FROM permission_groups g WHERE g.code = 'security'
  AND NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'security_settings.manage');

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'backup', g.id, x.code, x.name, x.description
FROM permission_groups g
JOIN (
    SELECT 'backup.manage' AS code, 'Manage backups' AS name, 'Create, download and delete database backups' AS description
    UNION ALL SELECT 'restore.manage', 'Restore backups', 'Restore the database from a backup file'
) x ON g.code = 'backup'
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = x.code);

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'system', g.id, x.code, x.name, x.description
FROM permission_groups g
JOIN (
    SELECT 'system_logs.view' AS code, 'View system logs' AS name, 'Browse the system-wide audit log' AS description
    UNION ALL SELECT 'system_logs.export', 'Export system logs', 'Export the audit log to CSV'
) x ON g.code = 'system'
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = x.code);

-- Super Admin: full access to all 13 codes.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN (
    'settings.view', 'settings.edit', 'school_profile.view', 'school_profile.edit', 'branding.manage',
    'contacts.manage', 'address.manage', 'academic_settings.manage', 'security_settings.manage',
    'backup.manage', 'restore.manage', 'system_logs.view', 'system_logs.export'
)
WHERE r.code = 'super_admin'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Director: oversight only. Deliberately narrower than the usual
-- director view+export -- School Profile/Branding are read on every single
-- page site-wide (login, header, sidebar), a much larger blast radius than
-- one homework/timetable record, so no branding/contacts/address edit here.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN ('school_profile.view', 'system_logs.view', 'settings.view')
WHERE r.code = 'director'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Dean of Studies: their own academic-settings hub only, consistent with
-- dos already holding the three underlying *.settings.manage grants this
-- hub links to (timetable/attendance/homework). No precedent for dos
-- touching org-wide identity/security/backup config.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN ('academic_settings.manage', 'settings.view')
WHERE r.code = 'dos'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

UPDATE permissions SET is_system = 1 WHERE code IN (
    'settings.view', 'settings.edit', 'school_profile.view', 'school_profile.edit', 'branding.manage',
    'contacts.manage', 'address.manage', 'academic_settings.manage', 'security_settings.manage',
    'backup.manage', 'restore.manage', 'system_logs.view', 'system_logs.export'
);

-- ============================================================
-- Examination Management Phase 12: exam types, exam definition
-- (basic info + subjects/classes/teachers/duration/marks via the
-- class_subjects anchor, same reuse Homework already established),
-- an exam-timetable generator/conflict-detector/publish workflow closely
-- mirroring the Timetable module's proven architecture, invigilator
-- assignment, and an eligibility engine. Consolidated from the source
-- spec's 19 tables to 10 real ones:
--   - exam_classes/exam_sessions/exam_schedules/exam_timetable folded into
--     exam_subjects + exam_timetable_entries (class_subjects is the anchor,
--     exactly like Homework did instead of duplicating class+subject+
--     teacher columns).
--   - exam_versions folded into a single exams.status column -- an exam's
--     schedule is a one-shot bounded-window artifact, regenerating behaves
--     like generate_timetable_for_class() (clear unlocked, keep locked),
--     never like create_timetable()'s version-bump path.
--   - exam_rooms/exam_room_allocations NOT built -- the spec itself calls
--     rooms "future-ready"; exam_timetable_entries.room_name is a free-text
--     placeholder only, no capacity/allocation system exists.
--   - exam_calendar NOT built -- computed at render time from
--     exam_timetable_entries/exams, matching Timetable's own
--     get_daily_timetable()-style "derive, do not cache" philosophy.
--   - exam_days NOT built -- folded into exams.include_saturdays, reusing
--     the existing is_holiday_date() for holiday exclusion.
--   - exam_candidates NOT built -- a class's candidates are always derived
--     live via get_class_roster(), never stored, so they can never drift
--     from real enrollment.
--   - exam_logs NOT built -- reuses the existing audit_logs table like
--     every other module.
-- Deliberately NOT built this phase (all deferred, no backing module or
-- data exists yet): recording per-student marks/scores (modules/marks/ is
-- a separate still-empty phase -- exam_subjects.max_marks/passing_marks are
-- forward-compatible anchors for it, the same role homeworks.max_score
-- plays for a still-unbuilt submissions phase); report card generation
-- (modules/report_cards/, empty); real room capacity management; undo/redo
-- (Timetable itself explicitly deferred this -- audit log is a read-only
-- history trail, not an interactive stack); student/parent visibility or
-- notifications (no student/parent login exists anywhere in this system);
-- a hod role or HOD-specific views (same accepted gap as Attendance/
-- Homework); real Fee Clearance/Discipline eligibility checks (no
-- fee/invoice ledger or discipline case table exists anywhere -- these
-- become manual DOS/Director-recorded overrides instead of fabricated
-- computed checks).
-- ============================================================

CREATE TABLE IF NOT EXISTS exam_types (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    code VARCHAR(30) NOT NULL,
    description VARCHAR(255) DEFAULT NULL,
    display_order INT NOT NULL DEFAULT 0,
    is_system TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Seeded type, protected from deletion via the UI',
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_exam_types_code (code),
    UNIQUE KEY uq_exam_types_name (name),
    KEY idx_exam_types_order (display_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO exam_types (name, code, display_order, is_system)
SELECT v.name, v.code, v.ord, 1 FROM (
    SELECT 'Continuous Assessment Test' AS name, 'CAT' AS code, 1 AS ord
    UNION ALL SELECT 'Mid-Term Examination', 'MIDTERM', 2
    UNION ALL SELECT 'End of Term Examination', 'ENDTERM', 3
    UNION ALL SELECT 'Mock Examination', 'MOCK', 4
    UNION ALL SELECT 'National Examination', 'NATIONAL', 5
) v
WHERE NOT EXISTS (SELECT 1 FROM exam_types WHERE code = v.code);

CREATE TABLE IF NOT EXISTS exams (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    exam_type_id INT UNSIGNED NOT NULL,
    name VARCHAR(190) NOT NULL,
    exam_code VARCHAR(30) NOT NULL,
    academic_year_id INT UNSIGNED NOT NULL,
    term_id INT UNSIGNED NOT NULL,
    description TEXT DEFAULT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    include_saturdays TINYINT(1) NOT NULL DEFAULT 0,
    status ENUM('draft','published','archived') NOT NULL DEFAULT 'draft' COMMENT 'Doubles as both exam-finalized and generated-schedule-visibility, same one-status-gates-one-publishable-unit model Timetable already uses',
    created_by BIGINT UNSIGNED DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_exams_code (exam_code),
    KEY idx_exams_type (exam_type_id),
    KEY idx_exams_year_term (academic_year_id, term_id),
    KEY idx_exams_status (status),
    CONSTRAINT fk_exams_type FOREIGN KEY (exam_type_id) REFERENCES exam_types(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_exams_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_exams_term FOREIGN KEY (term_id) REFERENCES terms(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_exams_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_subjects (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    exam_id INT UNSIGNED NOT NULL,
    class_subject_id INT UNSIGNED NOT NULL COMMENT 'Anchors class+subject+teacher+academic_year in one FK, same reuse Homework already established instead of duplicating those columns',
    duration_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 60,
    max_marks DECIMAL(6,2) NOT NULL DEFAULT 100.00 COMMENT 'Forward-compatible anchor for a still-unbuilt Marks phase, same role homeworks.max_score plays today',
    passing_marks DECIMAL(6,2) DEFAULT NULL,
    instructions TEXT DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_exam_subjects (exam_id, class_subject_id),
    KEY idx_exam_subjects_class_subject (class_subject_id),
    CONSTRAINT fk_exam_subjects_exam FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_exam_subjects_class_subject FOREIGN KEY (class_subject_id) REFERENCES class_subjects(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_periods (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    period_order INT NOT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_exam_periods_order (period_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Date-agnostic named session blocks sized to real exam-sitting lengths (hours), unlike timetable_periods 40-minute lesson blocks -- no double-lesson-style spanning here.';

INSERT INTO exam_periods (name, start_time, end_time, period_order)
SELECT v.name, v.start_time, v.end_time, v.ord FROM (
    SELECT 'Morning Session' AS name, '08:00:00' AS start_time, '11:00:00' AS end_time, 1 AS ord
    UNION ALL SELECT 'Afternoon Session', '13:00:00', '16:00:00', 2
) v
WHERE NOT EXISTS (SELECT 1 FROM exam_periods WHERE period_order = v.ord);

CREATE TABLE IF NOT EXISTS exam_timetable_entries (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    exam_id INT UNSIGNED NOT NULL,
    exam_subject_id INT UNSIGNED NOT NULL,
    class_id INT UNSIGNED NOT NULL COMMENT 'Denormalized copy of exam_subjects->class_subjects.class_id, maintained by the service layer -- exists only so the unique key below can guard a class against double-booking without an extra join, same trick attendance_sessions.stream_key already uses',
    teacher_user_id BIGINT UNSIGNED DEFAULT NULL COMMENT 'Denormalized copy of exam_subjects->class_subjects.teacher_user_id, maintained by the service layer',
    exam_date DATE NOT NULL,
    exam_period_id INT UNSIGNED NOT NULL,
    room_name VARCHAR(100) DEFAULT NULL COMMENT 'Free-text only -- no room/capacity management table exists, per the source specs own future-ready framing',
    is_locked TINYINT(1) NOT NULL DEFAULT 0,
    notes VARCHAR(255) DEFAULT NULL,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_exam_entry_subject (exam_subject_id),
    UNIQUE KEY uq_exam_entry_slot (class_id, exam_date, exam_period_id),
    KEY idx_exam_entries_teacher_slot (teacher_user_id, exam_date, exam_period_id),
    KEY idx_exam_entries_exam (exam_id),
    CONSTRAINT fk_exam_entries_exam FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_exam_entries_subject FOREIGN KEY (exam_subject_id) REFERENCES exam_subjects(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_exam_entries_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_exam_entries_period FOREIGN KEY (exam_period_id) REFERENCES exam_periods(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_exam_entries_teacher FOREIGN KEY (teacher_user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_exam_entries_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_conflicts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    exam_id INT UNSIGNED NOT NULL,
    conflict_type VARCHAR(50) NOT NULL,
    severity ENUM('critical','warning') NOT NULL DEFAULT 'warning',
    description VARCHAR(500) NOT NULL,
    related_entry_id_1 INT UNSIGNED DEFAULT NULL,
    related_entry_id_2 INT UNSIGNED DEFAULT NULL,
    related_exam_subject_id INT UNSIGNED DEFAULT NULL,
    status ENUM('open','resolved','ignored') NOT NULL DEFAULT 'open',
    resolution_notes VARCHAR(500) DEFAULT NULL,
    resolved_by BIGINT UNSIGNED DEFAULT NULL,
    resolved_at TIMESTAMP NULL DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_exam_conflicts_exam (exam_id),
    KEY idx_exam_conflicts_status (status),
    KEY idx_exam_conflicts_type (conflict_type),
    CONSTRAINT fk_exam_conflicts_exam FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_exam_conflicts_entry1 FOREIGN KEY (related_entry_id_1) REFERENCES exam_timetable_entries(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_exam_conflicts_entry2 FOREIGN KEY (related_entry_id_2) REFERENCES exam_timetable_entries(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_exam_conflicts_subject FOREIGN KEY (related_exam_subject_id) REFERENCES exam_subjects(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_exam_conflicts_resolver FOREIGN KEY (resolved_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Persisted rows, not a computed-on-the-fly array like Timetable detect_conflicts() -- Resolve/Ignore needs state that survives across requests.';

CREATE TABLE IF NOT EXISTS exam_invigilators (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    exam_timetable_entry_id INT UNSIGNED NOT NULL,
    teacher_user_id BIGINT UNSIGNED NOT NULL,
    assigned_by BIGINT UNSIGNED DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_exam_invigilators (exam_timetable_entry_id, teacher_user_id),
    KEY idx_exam_invigilators_teacher (teacher_user_id),
    CONSTRAINT fk_exam_invigilators_entry FOREIGN KEY (exam_timetable_entry_id) REFERENCES exam_timetable_entries(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_exam_invigilators_teacher FOREIGN KEY (teacher_user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_exam_invigilators_assigner FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_eligibility_exceptions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    exam_id INT UNSIGNED NOT NULL,
    student_id INT UNSIGNED NOT NULL,
    override_status ENUM('approved','denied') NOT NULL,
    reason_category ENUM('fee_not_cleared','disciplinary_case','attendance_waiver','other') NOT NULL DEFAULT 'other' COMMENT 'A human judgment call recorded by DOS/Director, never a computed check -- no real fee ledger or discipline case table exists anywhere in this codebase',
    reason_notes VARCHAR(500) DEFAULT NULL,
    decided_by BIGINT UNSIGNED DEFAULT NULL,
    decided_at TIMESTAMP NULL DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_exam_eligibility_exceptions (exam_id, student_id),
    KEY idx_exam_eligibility_student (student_id),
    CONSTRAINT fk_exam_eligibility_exam FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_exam_eligibility_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_exam_eligibility_decider FOREIGN KEY (decided_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    max_exams_per_day_per_class TINYINT UNSIGNED NOT NULL DEFAULT 2,
    default_duration_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 60,
    include_saturdays_default TINYINT(1) NOT NULL DEFAULT 0,
    notifications_enabled TINYINT(1) NOT NULL DEFAULT 1,
    updated_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_exam_settings_updated_by FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Deliberately does not duplicate a minimum-attendance field -- attendance_settings.min_attendance_percent_for_exams already exists and becomes its first real consumer here.';

INSERT INTO exam_settings (id) SELECT 1 WHERE NOT EXISTS (SELECT 1 FROM exam_settings WHERE id = 1);

CREATE TABLE IF NOT EXISTS exam_notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    exam_id INT UNSIGNED NOT NULL,
    exam_timetable_entry_id INT UNSIGNED DEFAULT NULL,
    recipient_user_id BIGINT UNSIGNED NOT NULL,
    event_type ENUM('exam_published','schedule_changed','invigilation_assigned','conflict_detected') NOT NULL,
    message VARCHAR(255) NOT NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_exam_notifications_recipient (recipient_user_id, is_read),
    KEY idx_exam_notifications_exam (exam_id),
    CONSTRAINT fk_exam_notifications_exam FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_exam_notifications_entry FOREIGN KEY (exam_timetable_entry_id) REFERENCES exam_timetable_entries(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_exam_notifications_recipient FOREIGN KEY (recipient_user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='In-app log only -- no email/SMS/WhatsApp transport exists in this codebase yet. recipient_user_id (not student_id) since no student/parent login exists to notify.';

-- Permissions: reuse the existing 'exams' permission_group (red,
-- display_order 17), pre-seeded in an earlier phase in anticipation of
-- this work, not a new group. The 'marks' group (order 19) stays untouched,
-- reserved for a future Marks phase.

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'exams', g.id, x.code, x.name, x.description
FROM permission_groups g
JOIN (
    SELECT 'exam_types.view' AS code, 'View exam types' AS name, 'View the exam type catalog' AS description
    UNION ALL SELECT 'exam_types.create', 'Create exam types', 'Add new exam types'
    UNION ALL SELECT 'exam_types.edit', 'Edit exam types', 'Edit existing exam types'
    UNION ALL SELECT 'exam_types.delete', 'Archive exam types', 'Archive/restore exam types'
    UNION ALL SELECT 'exams.view', 'View exams', 'View exams and their subjects'
    UNION ALL SELECT 'exams.create', 'Create exams', 'Create new exams via the wizard'
    UNION ALL SELECT 'exams.edit', 'Edit exams', 'Edit exam details and subjects'
    UNION ALL SELECT 'exams.delete', 'Archive exams', 'Archive/restore exams'
    UNION ALL SELECT 'exam_schedule.view', 'View exam schedule', 'View the generated exam timetable entries'
    UNION ALL SELECT 'exam_schedule.edit', 'Edit exam schedule', 'Manually move/swap/replace/lock exam timetable entries'
    UNION ALL SELECT 'exam_calendar.view', 'View exam calendar', 'View the exam calendar'
    UNION ALL SELECT 'exam_timetable.generate', 'Generate exam timetable', 'Run the automatic exam timetable generator'
    UNION ALL SELECT 'exam_timetable.view', 'View exam timetable', 'View generated exam timetables'
    UNION ALL SELECT 'exam_timetable.publish', 'Publish exam timetable', 'Publish or archive an exam timetable'
    UNION ALL SELECT 'exam_conflicts.view', 'View exam conflicts', 'View the exam conflict report'
    UNION ALL SELECT 'exam_conflicts.resolve', 'Resolve exam conflicts', 'Resolve or ignore exam conflicts'
    UNION ALL SELECT 'exam_invigilator.manage', 'Manage invigilators', 'Assign/unassign exam invigilators'
    UNION ALL SELECT 'exam_reports.view', 'View exam reports', 'View exam reports and statistics'
    UNION ALL SELECT 'exam_reports.export', 'Export exam reports', 'Export exam reports to CSV'
    UNION ALL SELECT 'exam_eligibility.manage', 'Manage exam eligibility', 'View eligibility and record DOS/Director overrides'
    UNION ALL SELECT 'exam_settings.manage', 'Manage exam settings', 'Configure exam periods and default settings'
) x ON g.code = 'exams'
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = x.code);

-- Super Admin: full access.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN (
    'exam_types.view', 'exam_types.create', 'exam_types.edit', 'exam_types.delete',
    'exams.view', 'exams.create', 'exams.edit', 'exams.delete',
    'exam_schedule.view', 'exam_schedule.edit', 'exam_calendar.view',
    'exam_timetable.generate', 'exam_timetable.view', 'exam_timetable.publish',
    'exam_conflicts.view', 'exam_conflicts.resolve', 'exam_invigilator.manage',
    'exam_reports.view', 'exam_reports.export', 'exam_eligibility.manage', 'exam_settings.manage'
)
WHERE r.code = 'super_admin'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Dean of Studies: full operational owner, matching dos's full Timetable grant.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN (
    'exam_types.view', 'exam_types.create', 'exam_types.edit', 'exam_types.delete',
    'exams.view', 'exams.create', 'exams.edit', 'exams.delete',
    'exam_schedule.view', 'exam_schedule.edit', 'exam_calendar.view',
    'exam_timetable.generate', 'exam_timetable.view', 'exam_timetable.publish',
    'exam_conflicts.view', 'exam_conflicts.resolve', 'exam_invigilator.manage',
    'exam_reports.view', 'exam_reports.export', 'exam_eligibility.manage', 'exam_settings.manage'
)
WHERE r.code = 'dos'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Director: oversight + approve (publish) + reports + eligibility override
-- authority, matching the spec's explicit "View all, Approve, Publish,
-- Reports" plus its "Director override" language -- no create/edit/delete/
-- generate/resolve.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN (
    'exams.view', 'exam_calendar.view', 'exam_timetable.view', 'exam_timetable.publish',
    'exam_conflicts.view', 'exam_reports.view', 'exam_reports.export', 'exam_eligibility.manage'
)
WHERE r.code = 'director'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Secretary: view-only, matching secretary's Timetable grant.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN ('exams.view', 'exam_calendar.view', 'exam_timetable.view')
WHERE r.code = 'secretary'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Teacher: view own assigned exams/schedule/invigilation duties only,
-- ownership-scoped in the service layer -- matching teacher's narrow
-- Timetable grant (no generate/conflicts/settings).
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1
FROM roles r
JOIN permissions p ON p.code IN ('exams.view', 'exam_timetable.view')
WHERE r.code = 'teacher'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

UPDATE permissions SET is_system = 1 WHERE code IN (
    'exam_types.view', 'exam_types.create', 'exam_types.edit', 'exam_types.delete',
    'exams.view', 'exams.create', 'exams.edit', 'exams.delete',
    'exam_schedule.view', 'exam_schedule.edit', 'exam_calendar.view',
    'exam_timetable.generate', 'exam_timetable.view', 'exam_timetable.publish',
    'exam_conflicts.view', 'exam_conflicts.resolve', 'exam_invigilator.manage',
    'exam_reports.view', 'exam_reports.export', 'exam_eligibility.manage', 'exam_settings.manage'
);

-- ============================================================
-- Phase 12 & 13: Marks Management, Result Processing & Report Cards
--
-- Anchors on exam_subjects (already carries class+subject+teacher+exam via
-- class_subjects), the same reuse the Examination phase itself established
-- for Homework -- no separate assessment_types/exam_sessions tables are
-- built here; "select/create an assessment type" is already satisfied by
-- the existing Examination module (exam_types + exams + exam_subjects),
-- which stays untouched and out of scope for this phase.
--
-- Table consolidation vs. the original spec (documented once here rather
-- than at each table): exam_marks + mark_entries -> one mark_entries table;
-- mark_reviews + mark_approvals + mark_rejections -> one mark_approvals log
-- (stage + decision columns); student_results/class_results/ranking_results
-- -> folded into subject_results/term_results/annual_results, with rank
-- stored as a column on the row it belongs to and class/subject analysis
-- computed live in PHP rather than a stored, driftable class_results table;
-- result_logs -> reuses audit_logs, same as every other module.
--
-- academic_year_id/term_id/status are added to every transactional table
-- below. They are deliberately omitted from pure configuration/lookup
-- tables (grading_scales, grade_boundaries, exam_type_weights,
-- promotion_rules, remarks_templates), the same way exam_settings/
-- exam_periods/homework_settings already omit them -- a standing config row
-- isn't scoped to one year/term.
--
-- mark_submissions.status carries a distinct 'correction_requested' value
-- (separate from 'rejected') -- an HOD/DOS sending marks back for a minor
-- fix is a different signal to the teacher than a full rejection, and
-- mark_approvals.decision already needs to log it, so the live status
-- should actually reflect it rather than collapsing both into 'rejected'.
--
-- report_cards snapshots class_id/stream_id at generation time (ON DELETE
-- SET NULL, not CASCADE -- a report card is a historical record that
-- should outlive a later class reorg) so a student promoted/transferred
-- after a report card is generated doesn't vanish from that historical
-- class's report card list or mis-render its class name/size on reprint.
-- ============================================================

-- Portal login foundation: student_parent_relationships already fully
-- models the parent<->student link; the only missing piece is
-- authentication. This reuses the existing login system (auth_helper.php)
-- entirely rather than inventing a second one. No 'student' role existed
-- before this phase.
ALTER TABLE students ADD COLUMN IF NOT EXISTS user_id BIGINT UNSIGNED DEFAULT NULL AFTER admission_id;
ALTER TABLE parents ADD COLUMN IF NOT EXISTS user_id BIGINT UNSIGNED DEFAULT NULL AFTER id;

SET @fk_exists = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'students' AND CONSTRAINT_NAME = 'fk_students_user');
SET @sql = IF(@fk_exists = 0,
    'ALTER TABLE students ADD CONSTRAINT fk_students_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @uq_exists = (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'students' AND INDEX_NAME = 'uq_students_user');
SET @sql = IF(@uq_exists = 0,
    'ALTER TABLE students ADD UNIQUE KEY uq_students_user (user_id)',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @fk_exists = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'parents' AND CONSTRAINT_NAME = 'fk_parents_user');
SET @sql = IF(@fk_exists = 0,
    'ALTER TABLE parents ADD CONSTRAINT fk_parents_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @uq_exists = (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'parents' AND INDEX_NAME = 'uq_parents_user');
SET @sql = IF(@uq_exists = 0,
    'ALTER TABLE parents ADD UNIQUE KEY uq_parents_user (user_id)',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

INSERT INTO roles (name, code, description, color, priority, is_system)
SELECT 'Student', 'student', 'Student portal role, published-results view only', 'teal', 10, 1
WHERE NOT EXISTS (SELECT 1 FROM roles WHERE code = 'student');

-- ============================================================
-- Grading Configuration
-- ============================================================

CREATE TABLE IF NOT EXISTS grading_scales (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    education_level ENUM('nursery','primary','o_level','a_level','tvet','mixed') NOT NULL,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_grading_scales_level (education_level, is_default),
    CONSTRAINT fk_grading_scales_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS grade_boundaries (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    scale_id INT UNSIGNED NOT NULL,
    grade_letter VARCHAR(5) NOT NULL,
    min_score DECIMAL(5,2) NOT NULL,
    max_score DECIMAL(5,2) NOT NULL,
    grade_point DECIMAL(4,2) DEFAULT NULL COMMENT 'Used for points-based scales (A-Level); NULL for pure percentage/competency scales',
    remark VARCHAR(190) DEFAULT NULL,
    is_pass TINYINT(1) NOT NULL DEFAULT 1,
    display_order INT NOT NULL DEFAULT 0,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_grade_boundaries_scale (scale_id, display_order),
    CONSTRAINT fk_grade_boundaries_scale FOREIGN KEY (scale_id) REFERENCES grading_scales(id) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_type_weights (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    education_level ENUM('nursery','primary','o_level','a_level','tvet','mixed') NOT NULL,
    exam_type_id INT UNSIGNED NOT NULL,
    weight_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_exam_type_weights (education_level, exam_type_id),
    CONSTRAINT fk_exam_type_weights_type FOREIGN KEY (exam_type_id) REFERENCES exam_types(id) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='How much each exam type (CAT/Midterm/Endterm/...) contributes to a term subject result, per education level.';

CREATE TABLE IF NOT EXISTS promotion_rules (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    education_level ENUM('nursery','primary','o_level','a_level','tvet','mixed') NOT NULL,
    rule_type ENUM('promote_min_average','conditional_min_average','division_boundary') NOT NULL,
    division_label VARCHAR(20) DEFAULT NULL COMMENT 'e.g. "Division I" -- only used when rule_type = division_boundary',
    min_points DECIMAL(6,2) DEFAULT NULL,
    min_average DECIMAL(5,2) DEFAULT NULL,
    display_order INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_promotion_rules_level (education_level, rule_type),
    CONSTRAINT fk_promotion_rules_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS remarks_templates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category ENUM('teacher','dos','principal') NOT NULL,
    grade_band VARCHAR(10) DEFAULT NULL COMMENT 'Matches a grade_letter (e.g. "A"); NULL = general-purpose, usable for any grade',
    remark_text VARCHAR(255) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_remarks_templates_category (category, grade_band),
    CONSTRAINT fk_remarks_templates_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO grading_scales (name, education_level, is_default, is_active)
SELECT v.name, v.level, 1, 1 FROM (
    SELECT 'Standard Percentage Scale' AS name, 'nursery' AS level
    UNION ALL SELECT 'Standard Percentage Scale', 'primary'
    UNION ALL SELECT 'Standard Percentage Scale', 'o_level'
    UNION ALL SELECT 'A-Level Points Scale', 'a_level'
    UNION ALL SELECT 'TVET Competency Scale', 'tvet'
    UNION ALL SELECT 'Standard Percentage Scale', 'mixed'
) v
WHERE NOT EXISTS (SELECT 1 FROM grading_scales WHERE name = v.name AND education_level = v.level);

INSERT INTO grade_boundaries (scale_id, grade_letter, min_score, max_score, grade_point, remark, is_pass, display_order)
SELECT gs.id, b.letter, b.min_score, b.max_score, NULL, b.remark, b.is_pass, b.ord
FROM grading_scales gs
JOIN (
    SELECT 'A' AS letter, 80.00 AS min_score, 100.00 AS max_score, 'Excellent' AS remark, 1 AS is_pass, 1 AS ord
    UNION ALL SELECT 'B', 70.00, 79.99, 'Very Good', 1, 2
    UNION ALL SELECT 'C', 60.00, 69.99, 'Good', 1, 3
    UNION ALL SELECT 'D', 50.00, 59.99, 'Satisfactory', 1, 4
    UNION ALL SELECT 'E', 40.00, 49.99, 'Weak', 0, 5
    UNION ALL SELECT 'F', 0.00, 39.99, 'Fail', 0, 6
) b ON 1 = 1
WHERE gs.name = 'Standard Percentage Scale'
  AND NOT EXISTS (SELECT 1 FROM grade_boundaries gb WHERE gb.scale_id = gs.id);

INSERT INTO grade_boundaries (scale_id, grade_letter, min_score, max_score, grade_point, remark, is_pass, display_order)
SELECT gs.id, b.letter, b.min_score, b.max_score, b.points, b.remark, b.is_pass, b.ord
FROM grading_scales gs
JOIN (
    SELECT 'A' AS letter, 80.00 AS min_score, 100.00 AS max_score, 6.00 AS points, 'Excellent' AS remark, 1 AS is_pass, 1 AS ord
    UNION ALL SELECT 'B', 70.00, 79.99, 5.00, 'Very Good', 1, 2
    UNION ALL SELECT 'C', 60.00, 69.99, 4.00, 'Good', 1, 3
    UNION ALL SELECT 'D', 50.00, 59.99, 3.00, 'Credit', 1, 4
    UNION ALL SELECT 'E', 40.00, 49.99, 2.00, 'Pass', 1, 5
    UNION ALL SELECT 'S', 35.00, 39.99, 1.00, 'Subsidiary Pass', 1, 6
    UNION ALL SELECT 'F', 0.00, 34.99, 0.00, 'Fail', 0, 7
) b ON 1 = 1
WHERE gs.name = 'A-Level Points Scale'
  AND NOT EXISTS (SELECT 1 FROM grade_boundaries gb WHERE gb.scale_id = gs.id);

INSERT INTO grade_boundaries (scale_id, grade_letter, min_score, max_score, grade_point, remark, is_pass, display_order)
SELECT gs.id, b.letter, b.min_score, b.max_score, NULL, b.remark, b.is_pass, b.ord
FROM grading_scales gs
JOIN (
    SELECT 'C' AS letter, 50.00 AS min_score, 100.00 AS max_score, 'Competent' AS remark, 1 AS is_pass, 1 AS ord
    UNION ALL SELECT 'NYC', 0.00, 49.99, 'Not Yet Competent', 0, 2
) b ON 1 = 1
WHERE gs.name = 'TVET Competency Scale'
  AND NOT EXISTS (SELECT 1 FROM grade_boundaries gb WHERE gb.scale_id = gs.id);

INSERT INTO exam_type_weights (education_level, exam_type_id, weight_percent)
SELECT lvl.level, et.id, w.weight
FROM (
    SELECT 'nursery' AS level UNION ALL SELECT 'primary' UNION ALL SELECT 'o_level'
    UNION ALL SELECT 'a_level' UNION ALL SELECT 'tvet' UNION ALL SELECT 'mixed'
) lvl
JOIN (
    SELECT 'CAT' AS code, 10.00 AS weight
    UNION ALL SELECT 'MIDTERM', 20.00
    UNION ALL SELECT 'ENDTERM', 70.00
    UNION ALL SELECT 'MOCK', 0.00
    UNION ALL SELECT 'NATIONAL', 0.00
) w ON 1 = 1
JOIN exam_types et ON et.code = w.code
WHERE NOT EXISTS (SELECT 1 FROM exam_type_weights x WHERE x.education_level = lvl.level AND x.exam_type_id = et.id);

INSERT INTO promotion_rules (education_level, rule_type, division_label, min_points, min_average, display_order)
SELECT v.level, v.rule_type, v.division_label, v.min_points, v.min_average, v.ord FROM (
    SELECT 'a_level' AS level, 'division_boundary' AS rule_type, 'Division I' AS division_label, 28.00 AS min_points, NULL AS min_average, 1 AS ord
    UNION ALL SELECT 'a_level', 'division_boundary', 'Division II', 22.00, NULL, 2
    UNION ALL SELECT 'a_level', 'division_boundary', 'Division III', 16.00, NULL, 3
    UNION ALL SELECT 'primary', 'promote_min_average', NULL, NULL, 50.00, 1
    UNION ALL SELECT 'primary', 'conditional_min_average', NULL, NULL, 40.00, 2
    UNION ALL SELECT 'o_level', 'promote_min_average', NULL, NULL, 50.00, 1
    UNION ALL SELECT 'o_level', 'conditional_min_average', NULL, NULL, 40.00, 2
    UNION ALL SELECT 'tvet', 'promote_min_average', NULL, NULL, 50.00, 1
    UNION ALL SELECT 'tvet', 'conditional_min_average', NULL, NULL, 40.00, 2
    UNION ALL SELECT 'nursery', 'promote_min_average', NULL, NULL, 50.00, 1
    UNION ALL SELECT 'mixed', 'promote_min_average', NULL, NULL, 50.00, 1
    UNION ALL SELECT 'mixed', 'conditional_min_average', NULL, NULL, 40.00, 2
) v
WHERE NOT EXISTS (SELECT 1 FROM promotion_rules pr WHERE pr.education_level = v.level AND pr.rule_type = v.rule_type AND pr.display_order = v.ord);

INSERT INTO remarks_templates (category, grade_band, remark_text)
SELECT v.category, v.grade_band, v.text FROM (
    SELECT 'teacher' AS category, 'A' AS grade_band, 'Excellent performance, keep up the great work.' AS text
    UNION ALL SELECT 'teacher', 'B', 'Very good work this term.'
    UNION ALL SELECT 'teacher', 'C', 'Good effort, aim higher next term.'
    UNION ALL SELECT 'teacher', 'D', 'Satisfactory, more effort needed.'
    UNION ALL SELECT 'teacher', 'E', 'Below average, needs significant improvement.'
    UNION ALL SELECT 'teacher', 'F', 'Weak performance, requires close attention.'
    UNION ALL SELECT 'dos', NULL, 'A pleasing overall result this term.'
    UNION ALL SELECT 'dos', NULL, 'Please put in more effort next term.'
    UNION ALL SELECT 'principal', NULL, 'Keep up the good work.'
    UNION ALL SELECT 'principal', NULL, 'Determination and hard work will improve this result.'
) v
WHERE NOT EXISTS (SELECT 1 FROM remarks_templates rt WHERE rt.category = v.category AND rt.remark_text = v.text);

-- ============================================================
-- Marks Entry
-- ============================================================

CREATE TABLE IF NOT EXISTS mark_entries (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    exam_subject_id INT UNSIGNED NOT NULL,
    student_id INT UNSIGNED NOT NULL,
    marks_obtained DECIMAL(6,2) DEFAULT NULL COMMENT 'NULL = not yet entered',
    is_absent TINYINT(1) NOT NULL DEFAULT 0,
    remarks VARCHAR(255) DEFAULT NULL,
    is_locked TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Set true once the parent mark_submissions row reaches dos_approved',
    academic_year_id INT UNSIGNED NOT NULL,
    term_id INT UNSIGNED NOT NULL,
    status ENUM('draft','submitted','approved') NOT NULL DEFAULT 'draft' COMMENT 'Row-level mirror only -- the authoritative state machine lives on mark_submissions',
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_mark_entries (exam_subject_id, student_id),
    KEY idx_mark_entries_student (student_id),
    KEY idx_mark_entries_year_term (academic_year_id, term_id),
    CONSTRAINT fk_mark_entries_exam_subject FOREIGN KEY (exam_subject_id) REFERENCES exam_subjects(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_mark_entries_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_mark_entries_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_mark_entries_term FOREIGN KEY (term_id) REFERENCES terms(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_mark_entries_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='One row per student per exam_subject -- exam_marks/mark_entries consolidated into one table since exam_subjects already anchors class+subject+teacher+exam.';

CREATE TABLE IF NOT EXISTS mark_entry_history (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    mark_entry_id BIGINT UNSIGNED NOT NULL,
    old_marks DECIMAL(6,2) DEFAULT NULL,
    new_marks DECIMAL(6,2) DEFAULT NULL,
    old_is_absent TINYINT(1) NOT NULL DEFAULT 0,
    new_is_absent TINYINT(1) NOT NULL DEFAULT 0,
    reason VARCHAR(255) DEFAULT NULL,
    changed_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_mark_entry_history_entry (mark_entry_id),
    CONSTRAINT fk_mark_entry_history_entry FOREIGN KEY (mark_entry_id) REFERENCES mark_entries(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_mark_entry_history_changer FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Insert-only version trail, written whenever marks_obtained/is_absent changes on an existing mark_entries row.';

CREATE TABLE IF NOT EXISTS mark_submissions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    exam_subject_id INT UNSIGNED NOT NULL,
    status ENUM('draft','submitted','hod_approved','rejected','correction_requested','dos_approved','locked') NOT NULL DEFAULT 'draft' COMMENT 'correction_requested is distinct from rejected -- a lighter-weight "please fix a small thing" signal to the teacher, separate from a full rejection',
    submitted_by BIGINT UNSIGNED DEFAULT NULL,
    submitted_at TIMESTAMP NULL DEFAULT NULL,
    hod_reviewed_by BIGINT UNSIGNED DEFAULT NULL,
    hod_reviewed_at TIMESTAMP NULL DEFAULT NULL,
    hod_comments VARCHAR(500) DEFAULT NULL,
    dos_reviewed_by BIGINT UNSIGNED DEFAULT NULL,
    dos_reviewed_at TIMESTAMP NULL DEFAULT NULL,
    dos_comments VARCHAR(500) DEFAULT NULL,
    locked_by BIGINT UNSIGNED DEFAULT NULL,
    locked_at TIMESTAMP NULL DEFAULT NULL,
    academic_year_id INT UNSIGNED NOT NULL,
    term_id INT UNSIGNED NOT NULL,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_mark_submissions_exam_subject (exam_subject_id),
    KEY idx_mark_submissions_status (status),
    KEY idx_mark_submissions_year_term (academic_year_id, term_id),
    CONSTRAINT fk_mark_submissions_exam_subject FOREIGN KEY (exam_subject_id) REFERENCES exam_subjects(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_mark_submissions_submitter FOREIGN KEY (submitted_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_mark_submissions_hod FOREIGN KEY (hod_reviewed_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_mark_submissions_dos FOREIGN KEY (dos_reviewed_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_mark_submissions_locker FOREIGN KEY (locked_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_mark_submissions_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_mark_submissions_term FOREIGN KEY (term_id) REFERENCES terms(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_mark_submissions_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='One row per exam_subject -- a class''s marks for that exam+subject move through review/approval together, not per student.';

CREATE TABLE IF NOT EXISTS mark_approvals (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    mark_submission_id INT UNSIGNED NOT NULL,
    stage ENUM('hod','dos') NOT NULL,
    decision ENUM('approved','rejected','correction_requested') NOT NULL,
    comments VARCHAR(500) DEFAULT NULL,
    actor_user_id BIGINT UNSIGNED DEFAULT NULL,
    academic_year_id INT UNSIGNED NOT NULL,
    term_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_mark_approvals_submission (mark_submission_id),
    KEY idx_mark_approvals_year_term (academic_year_id, term_id),
    CONSTRAINT fk_mark_approvals_submission FOREIGN KEY (mark_submission_id) REFERENCES mark_submissions(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_mark_approvals_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_mark_approvals_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_mark_approvals_term FOREIGN KEY (term_id) REFERENCES terms(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Unified HOD+DOS decision log -- consolidates the spec''s mark_reviews/mark_approvals/mark_rejections into one append-only table.';

CREATE TABLE IF NOT EXISTS mark_imports (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    exam_subject_id INT UNSIGNED NOT NULL,
    original_name VARCHAR(255) DEFAULT NULL,
    total_rows INT UNSIGNED NOT NULL DEFAULT 0,
    success_rows INT UNSIGNED NOT NULL DEFAULT 0,
    failed_rows INT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('previewed','partial','completed','rolled_back') NOT NULL DEFAULT 'previewed',
    imported_by BIGINT UNSIGNED DEFAULT NULL,
    academic_year_id INT UNSIGNED NOT NULL,
    term_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_mark_imports_exam_subject (exam_subject_id),
    KEY idx_mark_imports_status (status),
    CONSTRAINT fk_mark_imports_exam_subject FOREIGN KEY (exam_subject_id) REFERENCES exam_subjects(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_mark_imports_importer FOREIGN KEY (imported_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_mark_imports_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_mark_imports_term FOREIGN KEY (term_id) REFERENCES terms(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mark_import_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    mark_import_id INT UNSIGNED NOT NULL,
    row_number INT UNSIGNED NOT NULL,
    admission_number VARCHAR(30) DEFAULT NULL,
    status ENUM('success','error','duplicate') NOT NULL,
    error_message VARCHAR(255) DEFAULT NULL,
    mark_entry_id BIGINT UNSIGNED DEFAULT NULL,
    previous_marks_obtained DECIMAL(6,2) DEFAULT NULL COMMENT 'Pre-import snapshot for rollback',
    previous_is_absent TINYINT(1) DEFAULT NULL COMMENT 'NULL = the mark_entries row did not exist before this import (a pure create); rollback deletes those rows instead of restoring them',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_mark_import_logs_import (mark_import_id),
    CONSTRAINT fk_mark_import_logs_import FOREIGN KEY (mark_import_id) REFERENCES mark_imports(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_mark_import_logs_entry FOREIGN KEY (mark_entry_id) REFERENCES mark_entries(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Results Engine
-- ============================================================

CREATE TABLE IF NOT EXISTS subject_results (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id INT UNSIGNED NOT NULL,
    class_subject_id INT UNSIGNED NOT NULL,
    weighted_percentage DECIMAL(5,2) DEFAULT NULL,
    grade_letter VARCHAR(5) DEFAULT NULL,
    grade_point DECIMAL(4,2) DEFAULT NULL,
    is_pass TINYINT(1) NOT NULL DEFAULT 0,
    subject_rank_class INT UNSIGNED DEFAULT NULL,
    subject_rank_stream INT UNSIGNED DEFAULT NULL,
    teacher_remark VARCHAR(255) DEFAULT NULL,
    academic_year_id INT UNSIGNED NOT NULL,
    term_id INT UNSIGNED NOT NULL,
    status ENUM('draft','final','published') NOT NULL DEFAULT 'draft',
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_subject_results (student_id, class_subject_id, term_id),
    KEY idx_subject_results_class_subject (class_subject_id, term_id),
    KEY idx_subject_results_year_term (academic_year_id, term_id),
    CONSTRAINT fk_subject_results_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_subject_results_class_subject FOREIGN KEY (class_subject_id) REFERENCES class_subjects(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_subject_results_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_subject_results_term FOREIGN KEY (term_id) REFERENCES terms(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_subject_results_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Per-student per-subject term result: the weighted composite of that subject''s mark_entries across the term''s exams, via exam_type_weights. Rank stored here rather than a separate ranking_results table.';

CREATE TABLE IF NOT EXISTS term_results (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id INT UNSIGNED NOT NULL,
    total_marks DECIMAL(8,2) DEFAULT NULL,
    average_percentage DECIMAL(5,2) DEFAULT NULL,
    total_points DECIMAL(7,2) DEFAULT NULL,
    overall_grade VARCHAR(20) DEFAULT NULL COMMENT 'Division/grade label, resolved via promotion_rules for the student''s education level',
    class_position INT UNSIGNED DEFAULT NULL,
    stream_position INT UNSIGNED DEFAULT NULL,
    promotion_status ENUM('promoted','conditional','repeat','graduated','transferred') DEFAULT NULL,
    promotion_override_reason VARCHAR(255) DEFAULT NULL,
    teacher_comment VARCHAR(255) DEFAULT NULL,
    dos_comment VARCHAR(255) DEFAULT NULL,
    principal_comment VARCHAR(255) DEFAULT NULL,
    academic_year_id INT UNSIGNED NOT NULL,
    term_id INT UNSIGNED NOT NULL,
    status ENUM('draft','final','published') NOT NULL DEFAULT 'draft',
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_term_results (student_id, term_id),
    KEY idx_term_results_year_term (academic_year_id, term_id),
    KEY idx_term_results_status (status),
    CONSTRAINT fk_term_results_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_term_results_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_term_results_term FOREIGN KEY (term_id) REFERENCES terms(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_term_results_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Per-student per-term aggregate across subject_results. class_position/stream_position computed in PHP (sorted-array competition ranking) and stored here -- no separate ranking_results/class_results table.';

CREATE TABLE IF NOT EXISTS annual_results (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id INT UNSIGNED NOT NULL,
    average_percentage DECIMAL(5,2) DEFAULT NULL,
    total_points DECIMAL(7,2) DEFAULT NULL,
    final_grade VARCHAR(20) DEFAULT NULL,
    promotion_status ENUM('promoted','conditional','repeat','graduated','transferred') DEFAULT NULL,
    promotion_override_reason VARCHAR(255) DEFAULT NULL,
    academic_year_id INT UNSIGNED NOT NULL COMMENT 'No term_id here by design -- an annual result spans the whole year, so a per-term column would only ever be NULL',
    status ENUM('draft','final','published') NOT NULL DEFAULT 'draft',
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_annual_results (student_id, academic_year_id),
    KEY idx_annual_results_year (academic_year_id),
    CONSTRAINT fk_annual_results_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_annual_results_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_annual_results_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Report Cards
-- ============================================================

CREATE TABLE IF NOT EXISTS report_card_templates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    education_level ENUM('nursery','primary','o_level','a_level','tvet','mixed') NOT NULL,
    layout_config JSON DEFAULT NULL COMMENT 'Optional section/branding toggles -- watermark text, show-attendance, show-comments, etc.',
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_report_card_templates_level (education_level, is_default),
    CONSTRAINT fk_report_card_templates_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO report_card_templates (name, education_level, layout_config, is_default, is_active)
SELECT v.name, v.level, v.layout, 1, 1 FROM (
    SELECT 'Primary School' AS name, 'primary' AS level, '{"show_attendance":true,"show_teacher_comment":true,"show_dos_comment":true,"show_principal_comment":true,"watermark_text":""}' AS layout
    UNION ALL SELECT 'Nursery', 'nursery', '{"show_attendance":true,"show_teacher_comment":true,"show_dos_comment":false,"show_principal_comment":false,"watermark_text":""}'
    UNION ALL SELECT 'Secondary School', 'o_level', '{"show_attendance":true,"show_teacher_comment":true,"show_dos_comment":true,"show_principal_comment":true,"watermark_text":""}'
    UNION ALL SELECT 'A-Level', 'a_level', '{"show_attendance":true,"show_teacher_comment":true,"show_dos_comment":true,"show_principal_comment":true,"watermark_text":""}'
    UNION ALL SELECT 'TVET', 'tvet', '{"show_attendance":true,"show_teacher_comment":true,"show_dos_comment":true,"show_principal_comment":true,"watermark_text":""}'
    UNION ALL SELECT 'Standard', 'mixed', '{"show_attendance":true,"show_teacher_comment":true,"show_dos_comment":true,"show_principal_comment":true,"watermark_text":""}'
) v
WHERE NOT EXISTS (SELECT 1 FROM report_card_templates WHERE name = v.name AND education_level = v.level);

CREATE TABLE IF NOT EXISTS report_cards (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id INT UNSIGNED NOT NULL,
    template_id INT UNSIGNED DEFAULT NULL,
    card_type ENUM('term','annual') NOT NULL DEFAULT 'term',
    class_id INT UNSIGNED DEFAULT NULL COMMENT 'Snapshot of the student''s class at generation time -- so a later promotion/transfer does not change how this historical card is filtered or rendered',
    stream_id INT UNSIGNED DEFAULT NULL COMMENT 'Snapshot of the student''s stream at generation time, same reasoning as class_id',
    status ENUM('draft','pending_approval','published','archived') NOT NULL DEFAULT 'draft',
    generated_by BIGINT UNSIGNED DEFAULT NULL,
    generated_at TIMESTAMP NULL DEFAULT NULL,
    academic_year_id INT UNSIGNED NOT NULL,
    term_id INT UNSIGNED DEFAULT NULL COMMENT 'NULL when card_type = annual',
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_report_cards (student_id, academic_year_id, term_id, card_type),
    KEY idx_report_cards_status (status),
    KEY idx_report_cards_year_term (academic_year_id, term_id),
    KEY idx_report_cards_class (class_id, stream_id),
    CONSTRAINT fk_report_cards_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_report_cards_template FOREIGN KEY (template_id) REFERENCES report_card_templates(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_report_cards_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_report_cards_stream FOREIGN KEY (stream_id) REFERENCES class_streams(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_report_cards_generator FOREIGN KEY (generated_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_report_cards_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_report_cards_term FOREIGN KEY (term_id) REFERENCES terms(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_report_cards_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='A generated report card instance is a pointer + status -- the displayed data is always assembled live from term_results/subject_results at render/print time, never duplicated here, so it can never go stale against a later result correction. class_id/stream_id are snapshotted (ON DELETE SET NULL, not CASCADE -- this is a historical record) so the card survives a later promotion/transfer/class reorg unchanged.';

CREATE TABLE IF NOT EXISTS result_publications (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    scope ENUM('class','stream','school') NOT NULL,
    class_id INT UNSIGNED DEFAULT NULL,
    stream_id INT UNSIGNED DEFAULT NULL,
    published_by BIGINT UNSIGNED DEFAULT NULL,
    published_at TIMESTAMP NULL DEFAULT NULL,
    academic_year_id INT UNSIGNED NOT NULL,
    term_id INT UNSIGNED DEFAULT NULL,
    status ENUM('published','archived') NOT NULL DEFAULT 'published',
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_result_publications_scope (scope, class_id, stream_id),
    KEY idx_result_publications_year_term (academic_year_id, term_id),
    CONSTRAINT fk_result_publications_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_result_publications_stream FOREIGN KEY (stream_id) REFERENCES class_streams(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_result_publications_publisher FOREIGN KEY (published_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_result_publications_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_result_publications_term FOREIGN KEY (term_id) REFERENCES terms(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_result_publications_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='One row per publish action -- a batch marker. Publishing flips the matching term_results/subject_results/report_cards rows to status=published in the same transaction.';

CREATE TABLE IF NOT EXISTS result_notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    recipient_user_id BIGINT UNSIGNED NOT NULL,
    event_type ENUM('marks_submitted','hod_reviewed','dos_approved','rejected','correction_requested','results_published') NOT NULL,
    message VARCHAR(255) NOT NULL,
    related_id BIGINT UNSIGNED DEFAULT NULL COMMENT 'Points at the mark_submissions/result_publications row this event is about, depending on event_type',
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    academic_year_id INT UNSIGNED DEFAULT NULL,
    term_id INT UNSIGNED DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_result_notifications_recipient (recipient_user_id, is_read),
    CONSTRAINT fk_result_notifications_recipient FOREIGN KEY (recipient_user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='In-app log only, same reasoning as exam_notifications -- no email/SMS/WhatsApp transport exists in this codebase yet.';

-- ============================================================
-- Permissions: reuse the existing 'marks' permission_group (red,
-- display_order 19), pre-seeded during the enterprise permission-group
-- rollout in anticipation of this phase.
-- ============================================================

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'marks', g.id, x.code, x.name, x.description
FROM permission_groups g
JOIN (
    SELECT 'marks.view' AS code, 'View marks' AS name, 'View entered marks for assigned or all classes' AS description
    UNION ALL SELECT 'marks.enter', 'Enter marks', 'Enter marks for assigned classes/subjects/exams'
    UNION ALL SELECT 'marks.edit', 'Edit marks', 'Edit marks before approval, with version history'
    UNION ALL SELECT 'marks.bulk_import', 'Bulk import marks', 'Import marks via CSV template'
    UNION ALL SELECT 'marks.review', 'Review marks (HOD)', 'Review submitted marks as Head of Department'
    UNION ALL SELECT 'marks.approve', 'Approve marks (DOS)', 'Give final DOS approval to reviewed marks'
    UNION ALL SELECT 'marks.reject', 'Reject marks', 'Reject marks and return for correction'
    UNION ALL SELECT 'marks.lock', 'Lock marks', 'Lock approved marks from further editing'
    UNION ALL SELECT 'marks.unlock', 'Unlock marks', 'Unlock previously locked marks'
    UNION ALL SELECT 'marks.grading.manage', 'Manage grading configuration', 'Configure grading scales, boundaries, exam-type weights, promotion rules and remarks templates'
    UNION ALL SELECT 'results.generate', 'Generate results', 'Run the result calculation and ranking engine'
    UNION ALL SELECT 'results.view', 'View results', 'View student/class/subject results and analysis'
    UNION ALL SELECT 'results.publish', 'Publish results', 'Publish results to staff/parents/students'
    UNION ALL SELECT 'results.export', 'Export results', 'Export result reports to CSV'
    UNION ALL SELECT 'report_cards.generate', 'Generate report cards', 'Generate report cards individually or in bulk'
    UNION ALL SELECT 'report_cards.preview', 'Preview report cards', 'Preview report cards before publishing'
    UNION ALL SELECT 'report_cards.print', 'Print report cards', 'Print report cards'
    UNION ALL SELECT 'report_cards.publish', 'Publish report cards', 'Publish or archive report cards'
    UNION ALL SELECT 'report_cards.template.manage', 'Manage report card templates', 'Create/edit/activate report card templates'
    UNION ALL SELECT 'marks.portal.view', 'View own/linked published results', 'Student/Parent portal: view own or linked children''s published results and report cards'
) x ON g.code = 'marks'
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = x.code);

-- Super Admin: full access.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN (
    'marks.view','marks.enter','marks.edit','marks.bulk_import','marks.review','marks.approve','marks.reject',
    'marks.lock','marks.unlock','marks.grading.manage','results.generate','results.view','results.publish','results.export',
    'report_cards.generate','report_cards.preview','report_cards.print','report_cards.publish','report_cards.template.manage','marks.portal.view'
)
WHERE r.code = 'super_admin'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Teacher: enter/edit own classes, bulk import, view own results. HOD
-- review is granted here too -- it's narrowed to the teacher's own HOD
-- department at the service layer via department_heads (no separate 'hod'
-- role exists in this codebase, matching the accepted gap in every earlier
-- phase).
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN (
    'marks.view','marks.enter','marks.edit','marks.bulk_import','marks.review','results.view'
)
WHERE r.code = 'teacher'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Dean of Studies: full operational approval + results + report card owner.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN (
    'marks.view','marks.review','marks.approve','marks.reject','marks.lock','marks.unlock','marks.grading.manage',
    'results.generate','results.view','results.publish','results.export',
    'report_cards.generate','report_cards.preview','report_cards.print','report_cards.publish','report_cards.template.manage'
)
WHERE r.code = 'dos'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Director: oversight + publish override, matching the spec's "View all,
-- Override approvals, Publish results" -- no enter/edit/review/approve/
-- reject/generate.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN (
    'marks.view','results.view','results.publish','results.export',
    'report_cards.preview','report_cards.print','report_cards.publish'
)
WHERE r.code = 'director'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Secretary: no default grant -- spec says "view reports only if permission
-- granted"; left for a super_admin to switch on via the existing per-user
-- override mechanism (user_permissions), not a blanket role grant.

-- Student / Parent: portal view only.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code = 'marks.portal.view'
WHERE r.code IN ('student', 'parent')
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- The 'student' role is new this phase -- the blanket grants of
-- dashboard.view/profile.manage to "every role" already ran, historically,
-- before it existed, so back-fill them here.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN ('dashboard.view', 'profile.manage')
WHERE r.code = 'student'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

UPDATE permissions SET is_system = 1 WHERE code IN (
    'marks.view','marks.enter','marks.edit','marks.bulk_import','marks.review','marks.approve','marks.reject',
    'marks.lock','marks.unlock','marks.grading.manage','results.generate','results.view','results.publish','results.export',
    'report_cards.generate','report_cards.preview','report_cards.print','report_cards.publish','report_cards.template.manage','marks.portal.view'
);

-- ============================================================
-- Teacher self-service assessments: lets a teacher create their own
-- lightweight quiz/assignment/test for a class+subject they teach,
-- without needing the DOS-controlled Examination module's create-exam
-- wizard (modules/exams/*, exam_service.php -- left entirely untouched).
-- Reuses the same exam_types/exams/exam_subjects tables (a teacher-created
-- assessment is a perfectly normal exams row, so DOS/Director retain full
-- visibility of it in the Examination module automatically); only NEW
-- exam_type catalog rows and a new scoped permission are added here.
-- ============================================================

INSERT INTO exam_types (name, code, display_order, is_system)
SELECT v.name, v.code, v.ord, 0 FROM (
    SELECT 'Quiz' AS name, 'QUIZ' AS code, 6 AS ord
    UNION ALL SELECT 'Assignment', 'ASSIGNMENT', 7
    UNION ALL SELECT 'Weekly Test', 'WEEKLY_TEST', 8
    UNION ALL SELECT 'Project', 'PROJECT', 9
    UNION ALL SELECT 'Practical', 'PRACTICAL', 10
) v
WHERE NOT EXISTS (SELECT 1 FROM exam_types WHERE code = v.code);

INSERT INTO exam_type_weights (education_level, exam_type_id, weight_percent)
SELECT lvl.level, et.id, 0.00
FROM (
    SELECT 'nursery' AS level UNION ALL SELECT 'primary' UNION ALL SELECT 'o_level'
    UNION ALL SELECT 'a_level' UNION ALL SELECT 'tvet' UNION ALL SELECT 'mixed'
) lvl
JOIN exam_types et ON et.code IN ('QUIZ', 'ASSIGNMENT', 'WEEKLY_TEST', 'PROJECT', 'PRACTICAL')
WHERE NOT EXISTS (SELECT 1 FROM exam_type_weights x WHERE x.education_level = lvl.level AND x.exam_type_id = et.id);

INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'marks', g.id, 'marks.assessment.create', 'Create own assessments', 'Create a lightweight quiz/assignment/test for a class and subject the teacher is assigned to teach'
FROM permission_groups g WHERE g.code = 'marks'
  AND NOT EXISTS (SELECT 1 FROM permissions WHERE code = 'marks.assessment.create');

INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code = 'marks.assessment.create'
WHERE r.code IN ('teacher', 'dos', 'super_admin')
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

UPDATE permissions SET is_system = 1 WHERE code = 'marks.assessment.create';

-- ============================================================
-- Phase 14: Finance Management Module
-- (single-school install, no school_id -- same call as every table so far.
-- Financial audit trail reuses the existing audit_logs table via
-- insert_audit_log() rather than a parallel financial_logs table -- it
-- already captures user/action/old value/new value/ip/timestamp for every
-- other module. academic_year_id is deliberately NOT duplicated onto
-- fee_structures/student_fees/invoices -- like homeworks/mark_entries, the
-- year is always derived via term_id -> terms.academic_year_id.)
-- ============================================================

INSERT INTO roles (name, code, description, color, priority)
SELECT 'Accountant', 'accountant', 'Finance and accounts management role', 'green', 70
WHERE NOT EXISTS (SELECT 1 FROM roles WHERE code = 'accountant');

CREATE TABLE IF NOT EXISTS payment_methods (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_payment_methods_name (name),
    CONSTRAINT fk_payment_methods_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO payment_methods (name)
SELECT v.name FROM (
    SELECT 'Cash' AS name UNION ALL SELECT 'Bank' UNION ALL SELECT 'Mobile Money' UNION ALL SELECT 'Other'
) v
WHERE NOT EXISTS (SELECT 1 FROM payment_methods WHERE name = v.name);

CREATE TABLE IF NOT EXISTS fee_categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description VARCHAR(255) DEFAULT NULL,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_fee_categories_name (name),
    CONSTRAINT fk_fee_categories_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO fee_categories (name, description)
SELECT v.name, v.description FROM (
    SELECT 'Tuition Fees' AS name, 'Monthly/termly school learning fee' AS description
    UNION ALL SELECT 'Transport Fees', 'School transport service fee'
    UNION ALL SELECT 'Boarding Fees', 'Boarding/dormitory accommodation fee'
    UNION ALL SELECT 'Uniform Fees', 'School uniform fee'
    UNION ALL SELECT 'Examination Fees', 'Examination and assessment fee'
    UNION ALL SELECT 'Library Fees', 'Library access and materials fee'
    UNION ALL SELECT 'Activity Fees', 'Co-curricular and activity fee'
    UNION ALL SELECT 'Computer Fees', 'ICT/computer lab fee'
    UNION ALL SELECT 'Medical Fees', 'School medical/health service fee'
) v
WHERE NOT EXISTS (SELECT 1 FROM fee_categories WHERE name = v.name);

CREATE TABLE IF NOT EXISTS fee_structures (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    term_id INT UNSIGNED NOT NULL,
    class_id INT UNSIGNED NOT NULL,
    fee_category_id INT UNSIGNED NOT NULL,
    student_category ENUM('all','day','boarding') NOT NULL DEFAULT 'all',
    amount DECIMAL(12,2) NOT NULL,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_fee_structures (term_id, class_id, fee_category_id, student_category),
    KEY idx_fee_structures_class (class_id),
    CONSTRAINT fk_fee_structures_term FOREIGN KEY (term_id) REFERENCES terms(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_fee_structures_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_fee_structures_category FOREIGN KEY (fee_category_id) REFERENCES fee_categories(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_fee_structures_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS student_fees (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id INT UNSIGNED NOT NULL,
    term_id INT UNSIGNED NOT NULL,
    fee_category_id INT UNSIGNED NOT NULL,
    fee_structure_id INT UNSIGNED DEFAULT NULL,
    amount DECIMAL(12,2) NOT NULL,
    due_date DATE DEFAULT NULL,
    status ENUM('pending','partial','paid','waived') NOT NULL DEFAULT 'pending',
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_student_fees (student_id, term_id, fee_category_id),
    KEY idx_student_fees_student (student_id, status),
    KEY idx_student_fees_term (term_id),
    CONSTRAINT fk_student_fees_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_student_fees_term FOREIGN KEY (term_id) REFERENCES terms(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_student_fees_category FOREIGN KEY (fee_category_id) REFERENCES fee_categories(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_student_fees_structure FOREIGN KEY (fee_structure_id) REFERENCES fee_structures(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_student_fees_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id INT UNSIGNED NOT NULL,
    student_fee_id INT UNSIGNED DEFAULT NULL,
    fee_category_id INT UNSIGNED NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    payment_date DATE NOT NULL,
    payment_method_id INT UNSIGNED NOT NULL,
    reference_number VARCHAR(100) DEFAULT NULL,
    notes VARCHAR(255) DEFAULT NULL,
    receipt_number VARCHAR(30) NOT NULL,
    status ENUM('completed','cancelled','reversed') NOT NULL DEFAULT 'completed',
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_payments_receipt_number (receipt_number),
    KEY idx_payments_student (student_id),
    KEY idx_payments_fee (student_fee_id),
    KEY idx_payments_date (payment_date),
    KEY idx_payments_status (status),
    CONSTRAINT fk_payments_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_payments_student_fee FOREIGN KEY (student_fee_id) REFERENCES student_fees(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_payments_category FOREIGN KEY (fee_category_id) REFERENCES fee_categories(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_payments_method FOREIGN KEY (payment_method_id) REFERENCES payment_methods(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_payments_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payment_receipts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    payment_id BIGINT UNSIGNED NOT NULL,
    action ENUM('view','print','download') NOT NULL DEFAULT 'view',
    performed_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_payment_receipts_payment (payment_id),
    CONSTRAINT fk_payment_receipts_payment FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_payment_receipts_user FOREIGN KEY (performed_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS invoices (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_number VARCHAR(30) NOT NULL,
    student_id INT UNSIGNED NOT NULL,
    term_id INT UNSIGNED NOT NULL,
    due_date DATE DEFAULT NULL,
    notes VARCHAR(255) DEFAULT NULL,
    status ENUM('pending','partial','paid','overdue','cancelled') NOT NULL DEFAULT 'pending',
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_invoices_number (invoice_number),
    KEY idx_invoices_student (student_id),
    KEY idx_invoices_term (term_id),
    KEY idx_invoices_status (status),
    CONSTRAINT fk_invoices_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_invoices_term FOREIGN KEY (term_id) REFERENCES terms(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_invoices_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS invoice_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_id INT UNSIGNED NOT NULL,
    fee_category_id INT UNSIGNED NOT NULL,
    student_fee_id INT UNSIGNED DEFAULT NULL,
    description VARCHAR(190) DEFAULT NULL,
    amount DECIMAL(12,2) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_invoice_items_invoice (invoice_id),
    CONSTRAINT fk_invoice_items_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_invoice_items_category FOREIGN KEY (fee_category_id) REFERENCES fee_categories(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_invoice_items_student_fee FOREIGN KEY (student_fee_id) REFERENCES student_fees(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS expense_categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description VARCHAR(255) DEFAULT NULL,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_expense_categories_name (name),
    CONSTRAINT fk_expense_categories_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO expense_categories (name, description)
SELECT v.name, v.description FROM (
    SELECT 'Salaries' AS name, 'Staff salaries and wages' AS description
    UNION ALL SELECT 'Electricity', 'Electricity utility bills'
    UNION ALL SELECT 'Water', 'Water utility bills'
    UNION ALL SELECT 'Internet', 'Internet and connectivity services'
    UNION ALL SELECT 'Teaching Materials', 'Books, stationery and teaching supplies'
    UNION ALL SELECT 'Maintenance', 'Repairs and facility maintenance'
    UNION ALL SELECT 'Transport', 'Fuel and vehicle-related expenses'
    UNION ALL SELECT 'Food', 'Meals and catering'
    UNION ALL SELECT 'Equipment', 'Equipment and furniture purchases'
) v
WHERE NOT EXISTS (SELECT 1 FROM expense_categories WHERE name = v.name);

CREATE TABLE IF NOT EXISTS expenses (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(190) NOT NULL,
    category_id INT UNSIGNED NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    expense_date DATE NOT NULL,
    payment_method_id INT UNSIGNED DEFAULT NULL,
    description VARCHAR(500) DEFAULT NULL,
    paid_by_user_id BIGINT UNSIGNED DEFAULT NULL,
    status ENUM('active','cancelled') NOT NULL DEFAULT 'active',
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_expenses_category (category_id),
    KEY idx_expenses_date (expense_date),
    KEY idx_expenses_status (status),
    CONSTRAINT fk_expenses_category FOREIGN KEY (category_id) REFERENCES expense_categories(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_expenses_method FOREIGN KEY (payment_method_id) REFERENCES payment_methods(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_expenses_paid_by FOREIGN KEY (paid_by_user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_expenses_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS expense_attachments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    expense_id INT UNSIGNED NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    original_name VARCHAR(255) DEFAULT NULL,
    mime_type VARCHAR(100) DEFAULT NULL,
    file_size INT UNSIGNED DEFAULT NULL,
    uploaded_by BIGINT UNSIGNED DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_expense_attachments_expense (expense_id),
    CONSTRAINT fk_expense_attachments_expense FOREIGN KEY (expense_id) REFERENCES expenses(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_expense_attachments_uploader FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS requisitions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    requisition_number VARCHAR(30) NOT NULL,
    requester_user_id BIGINT UNSIGNED NOT NULL,
    department_id INT UNSIGNED DEFAULT NULL,
    reason VARCHAR(500) DEFAULT NULL,
    status ENUM('pending','approved','rejected','purchased','completed','cancelled') NOT NULL DEFAULT 'pending',
    current_stage ENUM('hod','accountant','director','purchase','completed') NOT NULL DEFAULT 'hod',
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_requisitions_number (requisition_number),
    KEY idx_requisitions_requester (requester_user_id),
    KEY idx_requisitions_department (department_id),
    KEY idx_requisitions_status (status),
    CONSTRAINT fk_requisitions_requester FOREIGN KEY (requester_user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_requisitions_department FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_requisitions_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS requisition_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    requisition_id INT UNSIGNED NOT NULL,
    item_name VARCHAR(190) NOT NULL,
    quantity INT UNSIGNED NOT NULL DEFAULT 1,
    estimated_cost DECIMAL(12,2) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_requisition_items_requisition (requisition_id),
    CONSTRAINT fk_requisition_items_requisition FOREIGN KEY (requisition_id) REFERENCES requisitions(id) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS requisition_approvals (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    requisition_id INT UNSIGNED NOT NULL,
    stage ENUM('hod','accountant','director') NOT NULL,
    approver_user_id BIGINT UNSIGNED NOT NULL,
    decision ENUM('approved','rejected','forwarded','commented') NOT NULL,
    comment VARCHAR(500) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_requisition_approvals_requisition (requisition_id),
    CONSTRAINT fk_requisition_approvals_requisition FOREIGN KEY (requisition_id) REFERENCES requisitions(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_requisition_approvals_approver FOREIGN KEY (approver_user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS requisition_attachments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    requisition_id INT UNSIGNED NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    original_name VARCHAR(255) DEFAULT NULL,
    mime_type VARCHAR(100) DEFAULT NULL,
    file_size INT UNSIGNED DEFAULT NULL,
    uploaded_by BIGINT UNSIGNED DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_requisition_attachments_requisition (requisition_id),
    CONSTRAINT fk_requisition_attachments_requisition FOREIGN KEY (requisition_id) REFERENCES requisitions(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_requisition_attachments_uploader FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS purchase_records (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    requisition_id INT UNSIGNED NOT NULL,
    supplier_name VARCHAR(190) DEFAULT NULL,
    purchase_date DATE DEFAULT NULL,
    amount_paid DECIMAL(12,2) NOT NULL,
    payment_method_id INT UNSIGNED DEFAULT NULL,
    receipt_number VARCHAR(60) DEFAULT NULL,
    items_received VARCHAR(500) DEFAULT NULL,
    completed_by_user_id BIGINT UNSIGNED DEFAULT NULL,
    notes VARCHAR(255) DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_purchase_records_requisition (requisition_id),
    CONSTRAINT fk_purchase_records_requisition FOREIGN KEY (requisition_id) REFERENCES requisitions(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_purchase_records_method FOREIGN KEY (payment_method_id) REFERENCES payment_methods(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_purchase_records_completed_by FOREIGN KEY (completed_by_user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_purchase_records_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Permissions: reuse the existing 'finance' permission_group (green, display_order 14),
-- pre-seeded during the enterprise permission-group rollout in anticipation of this phase.
-- expense.view, requisition.view and finance.portal.view are added beyond the original
-- spec list, matching the .view/.portal.view gating convention every other module uses.
INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'finance', g.id, x.code, x.name, x.description
FROM permission_groups g
JOIN (
    SELECT 'finance.view' AS code, 'View finance module' AS name, 'General finance dashboard/module visibility' AS description
    UNION ALL SELECT 'fee_category.manage', 'Manage fee categories', 'Create/edit/deactivate fee categories'
    UNION ALL SELECT 'fee_structure.manage', 'Manage fee structures', 'Create/edit fee structures per class/term'
    UNION ALL SELECT 'payment.create', 'Collect payments', 'Record student fee payments'
    UNION ALL SELECT 'payment.edit', 'Edit/cancel payments', 'Cancel or reverse a recorded payment'
    UNION ALL SELECT 'payment.view', 'View payments', 'View payment history and details'
    UNION ALL SELECT 'payment.delete', 'Delete payments', 'Archive a payment record (correction use only -- payments are never hard-deleted)'
    UNION ALL SELECT 'receipt.generate', 'Generate receipts', 'Print/download payment receipts'
    UNION ALL SELECT 'invoice.create', 'Create invoices', 'Generate student invoices'
    UNION ALL SELECT 'invoice.view', 'View invoices', 'View invoice list and details'
    UNION ALL SELECT 'expense.view', 'View expenses', 'View the expense list and expense reports'
    UNION ALL SELECT 'expense.create', 'Record expenses', 'Add new school expenses'
    UNION ALL SELECT 'expense.edit', 'Edit expenses', 'Edit or cancel an expense'
    UNION ALL SELECT 'expense.approve', 'Approve expenses', 'Approve high-value or flagged expenses'
    UNION ALL SELECT 'requisition.view', 'View requisitions', 'View requisitions and their approval status'
    UNION ALL SELECT 'requisition.create', 'Create requisitions', 'Submit a purchase requisition'
    UNION ALL SELECT 'requisition.approve', 'Approve requisitions', 'Approve/reject/forward a requisition at your approval stage'
    UNION ALL SELECT 'purchase.manage', 'Manage purchases', 'Record supplier purchase details after a requisition is approved'
    UNION ALL SELECT 'finance.report.view', 'View finance reports', 'View financial reports'
    UNION ALL SELECT 'finance.export', 'Export finance data', 'Export finance reports/lists to CSV'
    UNION ALL SELECT 'finance.portal.view', 'View own children''s fees', 'Parent portal: view linked children''s fees, invoices and receipts'
) x ON g.code = 'finance'
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = x.code);

-- Super Admin: full access.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN (
    'finance.view','fee_category.manage','fee_structure.manage','payment.create','payment.edit','payment.view','payment.delete',
    'receipt.generate','invoice.create','invoice.view','expense.view','expense.create','expense.edit','expense.approve',
    'requisition.view','requisition.create','requisition.approve','purchase.manage','finance.report.view','finance.export','finance.portal.view'
)
WHERE r.code = 'super_admin'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Accountant: full day-to-day operational set (create fees, collect payments,
-- receipts, invoices, expenses, reports). Not expense.approve/payment.delete --
-- those are oversight/correction actions reserved for Director/Super Admin.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN (
    'finance.view','fee_category.manage','fee_structure.manage','payment.create','payment.edit','payment.view',
    'receipt.generate','invoice.create','invoice.view','expense.view','expense.create','expense.edit',
    'requisition.view','requisition.create','requisition.approve','purchase.manage','finance.report.view','finance.export'
)
WHERE r.code = 'accountant'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Director: reports, monitoring, and the two approval gates the spec gives
-- the director (expense + requisition), not day-to-day payment entry.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN (
    'finance.view','finance.report.view','finance.export','expense.view','expense.approve',
    'requisition.view','requisition.approve','payment.view','invoice.view'
)
WHERE r.code = 'director'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Secretary: view payments, view/create invoices, and (like any staff
-- member) submit requisitions.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN (
    'payment.view','invoice.view','invoice.create','requisition.view','requisition.create'
)
WHERE r.code = 'secretary'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Teacher: submit and track their own requisitions (the spec's example role
-- for this). Approval, if they happen to be a department head, is granted
-- per-user via the existing user_permissions override -- same mechanism
-- already used for "Dean of Studies: view only if permission granted".
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN ('requisition.view', 'requisition.create')
WHERE r.code = 'teacher'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Dean of Studies: no default grant -- spec says finance visibility is
-- "only if permission granted"; left for a super_admin to switch on via the
-- existing per-user override mechanism, same as the Secretary marks-reports gap.

-- Parent: portal view only, scoped to their own linked children at the service layer.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code = 'finance.portal.view'
WHERE r.code = 'parent'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

UPDATE permissions SET is_system = 1 WHERE code IN (
    'finance.view','fee_category.manage','fee_structure.manage','payment.create','payment.edit','payment.view','payment.delete',
    'receipt.generate','invoice.create','invoice.view','expense.view','expense.create','expense.edit','expense.approve',
    'requisition.view','requisition.create','requisition.approve','purchase.manage','finance.report.view','finance.export','finance.portal.view'
);

-- ============================================================
-- Phase 15: Discipline & Student Behavior Management Module
-- (single-school install, no school_id -- same as every table so far.
-- No discipline_logs table -- reuses the existing audit_logs table via
-- insert_audit_log(), same call as financial_logs in Phase 14; that also
-- covers the spec's "Version History" requirement (old/new value per change).
-- parent_notifications is in-app log only, same reasoning as
-- exam_notifications/result_notifications -- no email/SMS/WhatsApp
-- transport exists in this codebase yet.)
-- ============================================================

INSERT INTO roles (name, code, description, color, priority)
SELECT 'Dean of Discipline', 'dean_of_discipline', 'Student discipline and behavior management role', 'red', 65
WHERE NOT EXISTS (SELECT 1 FROM roles WHERE code = 'dean_of_discipline');

CREATE TABLE IF NOT EXISTS discipline_categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description VARCHAR(255) DEFAULT NULL,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_discipline_categories_name (name),
    CONSTRAINT fk_discipline_categories_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO discipline_categories (name, description)
SELECT v.name, v.description FROM (
    SELECT 'Late Coming' AS name, 'Arriving late to school or class' AS description
    UNION ALL SELECT 'Absenteeism', 'Unexplained or repeated absence'
    UNION ALL SELECT 'Fighting', 'Physical altercation with another student'
    UNION ALL SELECT 'Bullying', 'Bullying or intimidation of another student'
    UNION ALL SELECT 'Disrespect', 'Disrespect towards staff or peers'
    UNION ALL SELECT 'Cheating', 'Academic dishonesty or exam malpractice'
    UNION ALL SELECT 'Theft', 'Theft of school or personal property'
    UNION ALL SELECT 'Property Damage', 'Damage to school or others'' property'
    UNION ALL SELECT 'Uniform Violation', 'Not wearing the correct school uniform'
    UNION ALL SELECT 'Phone Misuse', 'Unauthorized use of a mobile phone'
    UNION ALL SELECT 'Class Disruption', 'Disrupting the learning environment'
    UNION ALL SELECT 'Drug or Alcohol Related', 'Possession or use of drugs/alcohol'
    UNION ALL SELECT 'Other', 'Any other discipline matter'
) v
WHERE NOT EXISTS (SELECT 1 FROM discipline_categories WHERE name = v.name);

CREATE TABLE IF NOT EXISTS discipline_cases (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    case_number VARCHAR(30) NOT NULL,
    student_id INT UNSIGNED NOT NULL,
    academic_year_id INT UNSIGNED NOT NULL,
    term_id INT UNSIGNED NOT NULL,
    category_id INT UNSIGNED NOT NULL,
    severity ENUM('low','medium','high','critical') NOT NULL DEFAULT 'low',
    incident_date DATE NOT NULL,
    incident_time TIME DEFAULT NULL,
    incident_location VARCHAR(190) DEFAULT NULL,
    reported_by_user_id BIGINT UNSIGNED DEFAULT NULL,
    witnesses VARCHAR(500) DEFAULT NULL,
    description TEXT DEFAULT NULL,
    status ENUM('open','under_review','action_taken','closed','archived') NOT NULL DEFAULT 'open',
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_discipline_cases_number (case_number),
    KEY idx_discipline_cases_student (student_id),
    KEY idx_discipline_cases_status (status),
    KEY idx_discipline_cases_severity (severity),
    KEY idx_discipline_cases_date (incident_date),
    CONSTRAINT fk_discipline_cases_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_discipline_cases_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_discipline_cases_term FOREIGN KEY (term_id) REFERENCES terms(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_discipline_cases_category FOREIGN KEY (category_id) REFERENCES discipline_categories(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_discipline_cases_reporter FOREIGN KEY (reported_by_user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_discipline_cases_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS discipline_actions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    case_id INT UNSIGNED NOT NULL,
    action_type ENUM('counselling','community_service','parent_meeting','detention','referral_to_director','other') NOT NULL,
    notes VARCHAR(500) DEFAULT NULL,
    action_date DATE NOT NULL,
    recorded_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_discipline_actions_case (case_id),
    CONSTRAINT fk_discipline_actions_case FOREIGN KEY (case_id) REFERENCES discipline_cases(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_discipline_actions_recorder FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS discipline_warnings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    warning_number VARCHAR(30) NOT NULL,
    student_id INT UNSIGNED NOT NULL,
    case_id INT UNSIGNED DEFAULT NULL,
    academic_year_id INT UNSIGNED NOT NULL,
    term_id INT UNSIGNED NOT NULL,
    warning_type ENUM('verbal','written','final') NOT NULL DEFAULT 'verbal',
    reason VARCHAR(255) NOT NULL,
    description TEXT DEFAULT NULL,
    issued_by_user_id BIGINT UNSIGNED DEFAULT NULL,
    warning_date DATE NOT NULL,
    parent_notified TINYINT(1) NOT NULL DEFAULT 0,
    follow_up_date DATE DEFAULT NULL,
    status ENUM('active','resolved','escalated') NOT NULL DEFAULT 'active',
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_discipline_warnings_number (warning_number),
    KEY idx_discipline_warnings_student (student_id),
    KEY idx_discipline_warnings_case (case_id),
    CONSTRAINT fk_discipline_warnings_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_discipline_warnings_case FOREIGN KEY (case_id) REFERENCES discipline_cases(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_discipline_warnings_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_discipline_warnings_term FOREIGN KEY (term_id) REFERENCES terms(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_discipline_warnings_issuer FOREIGN KEY (issued_by_user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_discipline_warnings_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS discipline_suspensions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    suspension_number VARCHAR(30) NOT NULL,
    student_id INT UNSIGNED NOT NULL,
    case_id INT UNSIGNED DEFAULT NULL,
    academic_year_id INT UNSIGNED NOT NULL,
    term_id INT UNSIGNED NOT NULL,
    reason VARCHAR(255) NOT NULL,
    description TEXT DEFAULT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    return_date DATE DEFAULT NULL,
    approved_by_user_id BIGINT UNSIGNED DEFAULT NULL,
    conditions_for_return VARCHAR(500) DEFAULT NULL,
    parent_meeting_required TINYINT(1) NOT NULL DEFAULT 0,
    status ENUM('pending','approved','active','completed','cancelled') NOT NULL DEFAULT 'pending',
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_discipline_suspensions_number (suspension_number),
    KEY idx_discipline_suspensions_student (student_id),
    KEY idx_discipline_suspensions_status (status),
    CONSTRAINT fk_discipline_suspensions_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_discipline_suspensions_case FOREIGN KEY (case_id) REFERENCES discipline_cases(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_discipline_suspensions_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_discipline_suspensions_term FOREIGN KEY (term_id) REFERENCES terms(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_discipline_suspensions_approver FOREIGN KEY (approved_by_user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_discipline_suspensions_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS behavior_categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description VARCHAR(255) DEFAULT NULL,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_behavior_categories_name (name),
    CONSTRAINT fk_behavior_categories_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO behavior_categories (name, description)
SELECT v.name, v.description FROM (
    SELECT 'Excellent Discipline' AS name, 'Consistently excellent conduct' AS description
    UNION ALL SELECT 'Leadership', 'Demonstrated leadership qualities'
    UNION ALL SELECT 'Helping Others', 'Helping fellow students or staff'
    UNION ALL SELECT 'Academic Improvement', 'Notable improvement in academic performance'
    UNION ALL SELECT 'Community Service', 'Participation in community service'
    UNION ALL SELECT 'Cleanliness', 'Maintaining cleanliness and hygiene'
    UNION ALL SELECT 'Attendance Award', 'Excellent attendance record'
    UNION ALL SELECT 'Good Conduct', 'General good conduct recognition'
) v
WHERE NOT EXISTS (SELECT 1 FROM behavior_categories WHERE name = v.name);

CREATE TABLE IF NOT EXISTS behavior_rewards (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description VARCHAR(255) DEFAULT NULL,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_behavior_rewards_name (name),
    CONSTRAINT fk_behavior_rewards_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO behavior_rewards (name, description)
SELECT v.name, v.description FROM (
    SELECT 'Certificate' AS name, 'Certificate of recognition' AS description
    UNION ALL SELECT 'Badge', 'Merit badge'
    UNION ALL SELECT 'Prize', 'Physical prize or gift'
    UNION ALL SELECT 'Recognition Letter', 'Formal letter of recognition'
    UNION ALL SELECT 'Verbal Praise', 'Public or private verbal recognition'
) v
WHERE NOT EXISTS (SELECT 1 FROM behavior_rewards WHERE name = v.name);

CREATE TABLE IF NOT EXISTS behavior_records (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id INT UNSIGNED NOT NULL,
    academic_year_id INT UNSIGNED NOT NULL,
    term_id INT UNSIGNED NOT NULL,
    category_id INT UNSIGNED NOT NULL,
    reward_id INT UNSIGNED DEFAULT NULL,
    description TEXT DEFAULT NULL,
    show_on_report_card TINYINT(1) NOT NULL DEFAULT 0,
    status ENUM('active','revoked') NOT NULL DEFAULT 'active',
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_behavior_records_student (student_id),
    KEY idx_behavior_records_term (term_id),
    CONSTRAINT fk_behavior_records_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_behavior_records_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_behavior_records_term FOREIGN KEY (term_id) REFERENCES terms(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_behavior_records_category FOREIGN KEY (category_id) REFERENCES behavior_categories(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_behavior_records_reward FOREIGN KEY (reward_id) REFERENCES behavior_rewards(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_behavior_records_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS discipline_followups (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    case_id INT UNSIGNED NOT NULL,
    student_id INT UNSIGNED NOT NULL,
    academic_year_id INT UNSIGNED NOT NULL,
    term_id INT UNSIGNED NOT NULL,
    responsible_staff_user_id BIGINT UNSIGNED DEFAULT NULL,
    follow_up_date DATE DEFAULT NULL,
    comments VARCHAR(500) DEFAULT NULL,
    outcome VARCHAR(500) DEFAULT NULL,
    next_action VARCHAR(255) DEFAULT NULL,
    review_date DATE DEFAULT NULL,
    status ENUM('open','closed','reopened') NOT NULL DEFAULT 'open',
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_discipline_followups_case (case_id),
    KEY idx_discipline_followups_student (student_id),
    KEY idx_discipline_followups_status (status),
    CONSTRAINT fk_discipline_followups_case FOREIGN KEY (case_id) REFERENCES discipline_cases(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_discipline_followups_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_discipline_followups_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_discipline_followups_term FOREIGN KEY (term_id) REFERENCES terms(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_discipline_followups_staff FOREIGN KEY (responsible_staff_user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_discipline_followups_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS discipline_documents (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    case_id INT UNSIGNED NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    original_name VARCHAR(255) DEFAULT NULL,
    mime_type VARCHAR(100) DEFAULT NULL,
    file_size INT UNSIGNED DEFAULT NULL,
    uploaded_by BIGINT UNSIGNED DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_discipline_documents_case (case_id),
    CONSTRAINT fk_discipline_documents_case FOREIGN KEY (case_id) REFERENCES discipline_cases(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_discipline_documents_uploader FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS parent_notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id INT UNSIGNED NOT NULL,
    recipient_user_id BIGINT UNSIGNED NOT NULL,
    academic_year_id INT UNSIGNED DEFAULT NULL,
    term_id INT UNSIGNED DEFAULT NULL,
    event_type ENUM('discipline_case','warning','suspension','parent_meeting_request','followup_reminder','behavior_improvement') NOT NULL,
    related_table VARCHAR(50) DEFAULT NULL,
    related_id BIGINT UNSIGNED DEFAULT NULL,
    subject VARCHAR(190) NOT NULL,
    message VARCHAR(500) NOT NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    acknowledged_at DATETIME DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_parent_notifications_recipient (recipient_user_id, is_read),
    KEY idx_parent_notifications_student (student_id),
    CONSTRAINT fk_parent_notifications_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_parent_notifications_recipient FOREIGN KEY (recipient_user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='In-app log only -- no email/SMS/WhatsApp transport exists in this codebase yet.';

-- Permissions: reuse the existing 'dean_of_discipline' permission_group (red, display_order 12),
-- pre-seeded during the enterprise permission-group rollout in anticipation of this phase.
-- discipline.portal.view is added beyond the spec's literal list, matching the .portal.view
-- gating convention every other module uses (marks.portal.view, finance.portal.view).
INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'discipline', g.id, x.code, x.name, x.description
FROM permission_groups g
JOIN (
    SELECT 'discipline.view' AS code, 'View discipline cases' AS name, 'View discipline case list and details' AS description
    UNION ALL SELECT 'discipline.create', 'Create discipline cases', 'Report and create discipline cases'
    UNION ALL SELECT 'discipline.edit', 'Edit discipline cases', 'Edit discipline cases and override decisions'
    UNION ALL SELECT 'discipline.delete', 'Delete discipline cases', 'Archive/soft-delete a discipline case'
    UNION ALL SELECT 'discipline.warning.issue', 'Issue warnings', 'Issue verbal/written/final warnings'
    UNION ALL SELECT 'discipline.suspension.create', 'Create suspensions', 'Create a student suspension request'
    UNION ALL SELECT 'discipline.suspension.approve', 'Approve suspensions', 'Approve or reject a suspension request'
    UNION ALL SELECT 'discipline.followup.manage', 'Manage follow-ups', 'Create/update/close/reopen discipline follow-ups'
    UNION ALL SELECT 'behavior.create', 'Record positive behavior', 'Record positive behavior and rewards'
    UNION ALL SELECT 'behavior.view', 'View behavior records', 'View positive behavior records'
    UNION ALL SELECT 'parent_notification.send', 'Send parent notifications', 'Send discipline-related parent notifications'
    UNION ALL SELECT 'discipline.report.view', 'View discipline reports', 'View discipline reports and analytics'
    UNION ALL SELECT 'discipline.export', 'Export discipline data', 'Export discipline reports/lists to CSV'
    UNION ALL SELECT 'discipline.portal.view', 'View own/linked discipline records', 'Parent/Student portal: view own or linked children''s discipline records'
) x ON g.code = 'dean_of_discipline'
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = x.code);

-- Super Admin: full access.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN (
    'discipline.view','discipline.create','discipline.edit','discipline.delete','discipline.warning.issue',
    'discipline.suspension.create','discipline.suspension.approve','discipline.followup.manage',
    'behavior.create','behavior.view','parent_notification.send','discipline.report.view','discipline.export','discipline.portal.view'
)
WHERE r.code = 'super_admin'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Dean of Discipline: full day-to-day operational set. Not discipline.delete/
-- discipline.suspension.approve -- those are oversight/correction actions
-- reserved for Director/Super Admin, matching the spec's create-vs-approve split.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN (
    'discipline.view','discipline.create','discipline.edit','discipline.warning.issue','discipline.suspension.create',
    'discipline.followup.manage','behavior.create','behavior.view','parent_notification.send','discipline.report.view','discipline.export'
)
WHERE r.code = 'dean_of_discipline'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Director: view all, approve suspensions, override decisions (edit), reports.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN (
    'discipline.view','discipline.edit','discipline.suspension.approve','discipline.report.view','discipline.export'
)
WHERE r.code = 'director'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Teacher: report cases (view narrowed to assigned/own students at the
-- service layer, same pattern as homework/marks teacher-scoping), record
-- positive behavior. No suspension permission unless granted per-user.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN ('discipline.view', 'discipline.create', 'behavior.create', 'behavior.view')
WHERE r.code = 'teacher'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Dean of Studies: no default grant -- spec says "view if permission
-- granted"; left for a super_admin to switch on via the existing per-user
-- override mechanism, same as the Finance/Marks gaps for this role.

-- Parent + Student: portal view only, scoped to own/linked children at the service layer.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code = 'discipline.portal.view'
WHERE r.code IN ('parent', 'student')
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

UPDATE permissions SET is_system = 1 WHERE code IN (
    'discipline.view','discipline.create','discipline.edit','discipline.delete','discipline.warning.issue',
    'discipline.suspension.create','discipline.suspension.approve','discipline.followup.manage',
    'behavior.create','behavior.view','parent_notification.send','discipline.report.view','discipline.export','discipline.portal.view'
);

-- ============================================================
-- Phase 16: Library Management Module
-- (single-school install, no school_id -- same as every table so far.
-- No library_logs table -- reuses audit_logs via insert_audit_log(), same
-- call as financial_logs/discipline_logs in Phases 14-15. library_inventory
-- is a stock-ADJUSTMENT ledger, not a cache of live counts -- available/
-- borrowed/lost copy counts are always computed live from book_copies.status.)
-- ============================================================

INSERT INTO roles (name, code, description, color, priority)
SELECT 'Librarian', 'librarian', 'Library management role', 'teal', 55
WHERE NOT EXISTS (SELECT 1 FROM roles WHERE code = 'librarian');

CREATE TABLE IF NOT EXISTS book_categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description VARCHAR(255) DEFAULT NULL,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_book_categories_name (name),
    CONSTRAINT fk_book_categories_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO book_categories (name)
SELECT v.name FROM (
    SELECT 'Mathematics' AS name UNION ALL SELECT 'English' UNION ALL SELECT 'Kinyarwanda'
    UNION ALL SELECT 'French' UNION ALL SELECT 'Biology' UNION ALL SELECT 'Chemistry'
    UNION ALL SELECT 'Physics' UNION ALL SELECT 'Geography' UNION ALL SELECT 'History'
    UNION ALL SELECT 'ICT' UNION ALL SELECT 'Economics' UNION ALL SELECT 'Literature'
    UNION ALL SELECT 'Religion' UNION ALL SELECT 'Reference Books' UNION ALL SELECT 'Novels'
    UNION ALL SELECT 'Magazines' UNION ALL SELECT 'Newspapers' UNION ALL SELECT 'Past Papers'
    UNION ALL SELECT 'Teacher Resources'
) v
WHERE NOT EXISTS (SELECT 1 FROM book_categories WHERE name = v.name);

CREATE TABLE IF NOT EXISTS authors (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(190) NOT NULL,
    bio VARCHAR(500) DEFAULT NULL,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_authors_name (name),
    CONSTRAINT fk_authors_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS publishers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(190) NOT NULL,
    address VARCHAR(255) DEFAULT NULL,
    contact VARCHAR(100) DEFAULT NULL,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_publishers_name (name),
    CONSTRAINT fk_publishers_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS books (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    book_code VARCHAR(30) NOT NULL,
    isbn VARCHAR(30) DEFAULT NULL,
    title VARCHAR(255) NOT NULL,
    category_id INT UNSIGNED NOT NULL,
    author_id INT UNSIGNED DEFAULT NULL,
    publisher_id INT UNSIGNED DEFAULT NULL,
    edition VARCHAR(50) DEFAULT NULL,
    language VARCHAR(50) NOT NULL DEFAULT 'english',
    publication_year SMALLINT UNSIGNED DEFAULT NULL,
    shelf_number VARCHAR(30) DEFAULT NULL,
    shelf_position VARCHAR(30) DEFAULT NULL,
    keywords VARCHAR(255) DEFAULT NULL,
    description TEXT DEFAULT NULL,
    cover_image_path VARCHAR(255) DEFAULT NULL,
    status ENUM('active','inactive','archived') NOT NULL DEFAULT 'active',
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_books_code (book_code),
    KEY idx_books_category (category_id),
    KEY idx_books_title (title),
    KEY idx_books_status (status),
    CONSTRAINT fk_books_category FOREIGN KEY (category_id) REFERENCES book_categories(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_books_author FOREIGN KEY (author_id) REFERENCES authors(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_books_publisher FOREIGN KEY (publisher_id) REFERENCES publishers(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_books_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS book_copies (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    book_id INT UNSIGNED NOT NULL,
    copy_number VARCHAR(30) NOT NULL,
    barcode VARCHAR(60) DEFAULT NULL,
    qr_code VARCHAR(60) DEFAULT NULL,
    status ENUM('available','borrowed','lost','damaged','reserved','archived') NOT NULL DEFAULT 'available',
    acquisition_date DATE DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_book_copies_book_number (book_id, copy_number),
    UNIQUE KEY uq_book_copies_barcode (barcode),
    UNIQUE KEY uq_book_copies_qr (qr_code),
    KEY idx_book_copies_status (status),
    CONSTRAINT fk_book_copies_book FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_book_copies_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS book_borrowings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    borrow_number VARCHAR(30) NOT NULL,
    book_id INT UNSIGNED NOT NULL,
    copy_id INT UNSIGNED NOT NULL,
    borrower_type ENUM('student','staff') NOT NULL,
    student_id INT UNSIGNED DEFAULT NULL,
    staff_user_id BIGINT UNSIGNED DEFAULT NULL,
    borrow_date DATE NOT NULL,
    due_date DATE NOT NULL,
    borrow_period_days SMALLINT UNSIGNED NOT NULL DEFAULT 14,
    status ENUM('borrowed','returned','overdue','lost') NOT NULL DEFAULT 'borrowed',
    librarian_user_id BIGINT UNSIGNED DEFAULT NULL,
    notes VARCHAR(500) DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_book_borrowings_number (borrow_number),
    KEY idx_book_borrowings_book (book_id),
    KEY idx_book_borrowings_copy (copy_id),
    KEY idx_book_borrowings_student (student_id),
    KEY idx_book_borrowings_staff (staff_user_id),
    KEY idx_book_borrowings_status (status),
    CONSTRAINT fk_book_borrowings_book FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_book_borrowings_copy FOREIGN KEY (copy_id) REFERENCES book_copies(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_book_borrowings_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_book_borrowings_staff FOREIGN KEY (staff_user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_book_borrowings_librarian FOREIGN KEY (librarian_user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_book_borrowings_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS book_returns (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    borrowing_id INT UNSIGNED NOT NULL,
    return_date DATE NOT NULL,
    days_borrowed SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    late_days SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    condition_status ENUM('excellent','good','fair','damaged','lost') NOT NULL DEFAULT 'good',
    notes VARCHAR(500) DEFAULT NULL,
    received_by_user_id BIGINT UNSIGNED DEFAULT NULL,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_book_returns_borrowing (borrowing_id),
    CONSTRAINT fk_book_returns_borrowing FOREIGN KEY (borrowing_id) REFERENCES book_borrowings(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_book_returns_receiver FOREIGN KEY (received_by_user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_book_returns_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS library_fines (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    fine_number VARCHAR(30) NOT NULL,
    borrowing_id INT UNSIGNED NOT NULL,
    return_id INT UNSIGNED DEFAULT NULL,
    student_id INT UNSIGNED DEFAULT NULL,
    staff_user_id BIGINT UNSIGNED DEFAULT NULL,
    reason ENUM('late_return','lost_book','damaged_book','other') NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    status ENUM('pending','paid','waived','cancelled') NOT NULL DEFAULT 'pending',
    paid_at DATETIME DEFAULT NULL,
    waived_by_user_id BIGINT UNSIGNED DEFAULT NULL,
    waived_reason VARCHAR(255) DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_library_fines_number (fine_number),
    KEY idx_library_fines_borrowing (borrowing_id),
    KEY idx_library_fines_student (student_id),
    KEY idx_library_fines_staff (staff_user_id),
    KEY idx_library_fines_status (status),
    CONSTRAINT fk_library_fines_borrowing FOREIGN KEY (borrowing_id) REFERENCES book_borrowings(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_library_fines_return FOREIGN KEY (return_id) REFERENCES book_returns(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_library_fines_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_library_fines_staff FOREIGN KEY (staff_user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_library_fines_waiver FOREIGN KEY (waived_by_user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_library_fines_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS library_inventory (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    book_id INT UNSIGNED NOT NULL,
    adjustment_type ENUM('initial','add','remove','lost_replacement','damaged','donated') NOT NULL,
    quantity INT NOT NULL,
    notes VARCHAR(500) DEFAULT NULL,
    performed_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_library_inventory_book (book_id),
    CONSTRAINT fk_library_inventory_book FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_library_inventory_performer FOREIGN KEY (performed_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Stock-adjustment ledger, not a duplicate of live counts -- those are computed live from book_copies.status.';

CREATE TABLE IF NOT EXISTS library_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    max_books_student SMALLINT UNSIGNED NOT NULL DEFAULT 2,
    max_books_teacher SMALLINT UNSIGNED NOT NULL DEFAULT 5,
    borrow_period_days SMALLINT UNSIGNED NOT NULL DEFAULT 14,
    fine_per_late_day DECIMAL(10,2) NOT NULL DEFAULT 100.00,
    lost_book_default_cost DECIMAL(10,2) NOT NULL DEFAULT 5000.00,
    damaged_book_default_cost DECIMAL(10,2) NOT NULL DEFAULT 2000.00,
    block_borrow_on_unpaid_fine TINYINT(1) NOT NULL DEFAULT 1,
    allow_renewals TINYINT(1) NOT NULL DEFAULT 1,
    reminder_days_before_due SMALLINT UNSIGNED NOT NULL DEFAULT 2,
    working_days VARCHAR(100) NOT NULL DEFAULT 'mon,tue,wed,thu,fri',
    opening_time TIME NOT NULL DEFAULT '08:00:00',
    closing_time TIME NOT NULL DEFAULT '16:00:00',
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_library_settings_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO library_settings (id)
SELECT 1 WHERE NOT EXISTS (SELECT 1 FROM library_settings WHERE id = 1);

CREATE TABLE IF NOT EXISTS library_notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id INT UNSIGNED DEFAULT NULL,
    staff_user_id BIGINT UNSIGNED DEFAULT NULL,
    recipient_user_id BIGINT UNSIGNED NOT NULL,
    borrowing_id INT UNSIGNED DEFAULT NULL,
    event_type ENUM('due_soon','overdue','fine_issued') NOT NULL,
    subject VARCHAR(190) NOT NULL,
    message VARCHAR(500) NOT NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_library_notifications_recipient (recipient_user_id, is_read),
    CONSTRAINT fk_library_notifications_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_library_notifications_staff FOREIGN KEY (staff_user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_library_notifications_recipient FOREIGN KEY (recipient_user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_library_notifications_borrowing FOREIGN KEY (borrowing_id) REFERENCES book_borrowings(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='In-app log only -- no email/SMS/WhatsApp transport exists in this codebase yet.';

-- Permissions: reuse the existing 'library' permission_group (teal, display_order 20),
-- pre-seeded during the enterprise permission-group rollout in anticipation of this phase.
-- library.portal.view is added beyond the spec's literal list, matching the .portal.view
-- gating convention every other module uses.
INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'library', g.id, x.code, x.name, x.description
FROM permission_groups g
JOIN (
    SELECT 'library.view' AS code, 'View library' AS name, 'Browse the book catalog and availability' AS description
    UNION ALL SELECT 'library.book.create', 'Add books', 'Add new books and copies to the catalog'
    UNION ALL SELECT 'library.book.edit', 'Edit books', 'Edit book details'
    UNION ALL SELECT 'library.book.delete', 'Delete books', 'Archive/soft-delete a book'
    UNION ALL SELECT 'library.category.manage', 'Manage categories', 'Create/edit/deactivate book categories, authors and publishers'
    UNION ALL SELECT 'library.borrow.create', 'Borrow books', 'Record a book borrowing'
    UNION ALL SELECT 'library.return.create', 'Return books', 'Process a book return'
    UNION ALL SELECT 'library.fine.manage', 'Manage fines', 'Create and collect library fines (waiving requires Director/Super Admin)'
    UNION ALL SELECT 'library.inventory.manage', 'Manage inventory', 'Record stock adjustments (add/remove/replace/damaged/donated)'
    UNION ALL SELECT 'library.report.view', 'View library reports', 'View library reports and analytics'
    UNION ALL SELECT 'library.export', 'Export library data', 'Export library reports/lists to CSV'
    UNION ALL SELECT 'library.settings.manage', 'Manage library settings', 'Configure borrowing limits, fines and policies'
    UNION ALL SELECT 'library.portal.view', 'View own/linked library records', 'Parent/Student/Teacher portal: view own or linked children''s borrowing history and fines'
) x ON g.code = 'library'
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = x.code);

-- Super Admin: full access.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN (
    'library.view','library.book.create','library.book.edit','library.book.delete','library.category.manage',
    'library.borrow.create','library.return.create','library.fine.manage','library.inventory.manage',
    'library.report.view','library.export','library.settings.manage','library.portal.view'
)
WHERE r.code = 'super_admin'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Librarian: full day-to-day operational set. Not library.settings.manage --
-- policy configuration is an admin-level concern, same split already used for
-- Finance's accountant and Discipline's dean_of_discipline.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN (
    'library.view','library.book.create','library.book.edit','library.book.delete','library.category.manage',
    'library.borrow.create','library.return.create','library.fine.manage','library.inventory.manage',
    'library.report.view','library.export'
)
WHERE r.code = 'librarian'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Director: view/monitor/analytics only, plus the fine-waive authority
-- enforced by role check inside library_fine_service.php (not a separate permission).
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN ('library.view', 'library.report.view', 'library.export')
WHERE r.code = 'director'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Teacher: browse catalog, borrow, view own history.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN ('library.view', 'library.borrow.create', 'library.portal.view')
WHERE r.code = 'teacher'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Student: browse catalog + own history/fines. Cannot borrow themselves in
-- this build (a staff member records the borrowing at the desk) -- matches
-- the spec's student access list, which stops at "view", not "borrow".
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN ('library.view', 'library.portal.view')
WHERE r.code = 'student'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Parent: portal view only (linked children's borrowed books/fines), cannot borrow.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code = 'library.portal.view'
WHERE r.code = 'parent'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

UPDATE permissions SET is_system = 1 WHERE code IN (
    'library.view','library.book.create','library.book.edit','library.book.delete','library.category.manage',
    'library.borrow.create','library.return.create','library.fine.manage','library.inventory.manage',
    'library.report.view','library.export','library.settings.manage','library.portal.view'
);

-- ============================================================
-- Communication & Messaging Phase 17: Announcements, Internal/Parent
-- Messaging, centralized Notification Center, and 1:1 Chat.
-- (single-school install, no school_id -- same call as every table so far.
-- No 'security' role exists anywhere in this system, so the spec's
-- "Security" announcement-audience option is dropped -- every other named
-- audience maps onto an already-seeded role code. No message_logs/chat_logs
-- table -- version history/audit reuses audit_logs + insert_audit_log(),
-- same as every prior phase. The centralized notifications table is wired
-- to the events THIS phase owns (announcement publish, manual system
-- notice) -- it deliberately does not retrofit already-shipped modules'
-- own notification logs (parent_notifications, library_notifications).)
-- ============================================================

CREATE TABLE IF NOT EXISTS announcements (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(190) NOT NULL,
    category ENUM('academic','finance','examinations','attendance','discipline','library','meetings','sports','events','general','emergency','holiday','other') NOT NULL DEFAULT 'general',
    description TEXT NOT NULL,
    priority ENUM('low','normal','high','urgent','emergency') NOT NULL DEFAULT 'normal',
    publish_date DATE NOT NULL,
    expiry_date DATE NOT NULL,
    attachment_path VARCHAR(255) DEFAULT NULL,
    is_featured TINYINT(1) NOT NULL DEFAULT 0,
    require_read_confirmation TINYINT(1) NOT NULL DEFAULT 0,
    allow_comments TINYINT(1) NOT NULL DEFAULT 0,
    notification_id BIGINT UNSIGNED DEFAULT NULL,
    status ENUM('draft','published','archived') NOT NULL DEFAULT 'draft',
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_announcements_status (status, publish_date),
    KEY idx_announcements_category (category),
    CONSTRAINT fk_announcements_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='notification_id links to the notifications row created at publish time, for read-count aggregation via notification_recipients.';

CREATE TABLE IF NOT EXISTS announcement_targets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    announcement_id INT UNSIGNED NOT NULL,
    target_type ENUM('everyone','role','class','department','user') NOT NULL,
    role_id INT UNSIGNED DEFAULT NULL,
    class_id INT UNSIGNED DEFAULT NULL,
    department_id INT UNSIGNED DEFAULT NULL,
    target_user_id BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_announcement_targets_announcement (announcement_id),
    CONSTRAINT fk_announcement_targets_announcement FOREIGN KEY (announcement_id) REFERENCES announcements(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_announcement_targets_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_announcement_targets_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_announcement_targets_department FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_announcement_targets_user FOREIGN KEY (target_user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS announcement_comments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    announcement_id INT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    comment VARCHAR(1000) NOT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_announcement_comments_announcement (announcement_id, is_deleted),
    CONSTRAINT fk_announcement_comments_announcement FOREIGN KEY (announcement_id) REFERENCES announcements(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_announcement_comments_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS message_threads (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    subject VARCHAR(190) NOT NULL,
    in_reply_to_thread_id BIGINT UNSIGNED DEFAULT NULL,
    priority ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
    status ENUM('active','archived') NOT NULL DEFAULT 'active',
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_message_threads_creator (created_by),
    CONSTRAINT fk_message_threads_reply FOREIGN KEY (in_reply_to_thread_id) REFERENCES message_threads(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_message_threads_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='A thread is one compose action. Replies never widen a broadcast thread -- they open a NEW thread back to the original sender, linked via in_reply_to_thread_id, to avoid reply-all chaos on class/department/staff-wide sends.';

CREATE TABLE IF NOT EXISTS messages (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    thread_id BIGINT UNSIGNED NOT NULL,
    sender_user_id BIGINT UNSIGNED NOT NULL,
    body TEXT NOT NULL,
    status ENUM('draft','sent','archived','deleted') NOT NULL DEFAULT 'sent',
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_messages_thread (thread_id, created_at),
    KEY idx_messages_sender (sender_user_id, status),
    CONSTRAINT fk_messages_thread FOREIGN KEY (thread_id) REFERENCES message_threads(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_messages_sender FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='status is the senders own lifecycle for their sent copy (draft/sent/archived/deleted) -- each recipients copy has its own independent lifecycle in message_recipients.';

CREATE TABLE IF NOT EXISTS message_recipients (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    message_id BIGINT UNSIGNED NOT NULL,
    recipient_user_id BIGINT UNSIGNED NOT NULL,
    status ENUM('delivered','read','archived','deleted') NOT NULL DEFAULT 'delivered',
    read_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_message_recipients_recipient (recipient_user_id, status),
    KEY idx_message_recipients_message (message_id),
    CONSTRAINT fk_message_recipients_message FOREIGN KEY (message_id) REFERENCES messages(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_message_recipients_user FOREIGN KEY (recipient_user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='In-app-only delivery is instantaneous, so created_at doubles as delivered_at -- no separate delivered_at column.';

CREATE TABLE IF NOT EXISTS message_attachments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    message_id BIGINT UNSIGNED NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    mime_type VARCHAR(100) DEFAULT NULL,
    file_size INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_message_attachments_message (message_id),
    CONSTRAINT fk_message_attachments_message FOREIGN KEY (message_id) REFERENCES messages(id) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source_module VARCHAR(50) NOT NULL,
    source_id INT UNSIGNED DEFAULT NULL,
    title VARCHAR(190) NOT NULL,
    description VARCHAR(500) DEFAULT NULL,
    priority ENUM('low','normal','high','critical') NOT NULL DEFAULT 'normal',
    status ENUM('active','archived') NOT NULL DEFAULT 'active',
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_notifications_source (source_module, source_id),
    CONSTRAINT fk_notifications_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Central notification-center feed for events this phase owns (announcements, manual system notices). Existing per-module logs (parent_notifications, library_notifications) are intentionally not retrofitted into this table.';

CREATE TABLE IF NOT EXISTS notification_recipients (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    notification_id BIGINT UNSIGNED NOT NULL,
    recipient_user_id BIGINT UNSIGNED NOT NULL,
    status ENUM('unread','read','archived') NOT NULL DEFAULT 'unread',
    read_at TIMESTAMP NULL DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_notification_recipients_recipient (recipient_user_id, status, is_deleted),
    KEY idx_notification_recipients_notification (notification_id),
    CONSTRAINT fk_notification_recipients_notification FOREIGN KEY (notification_id) REFERENCES notifications(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_notification_recipients_user FOREIGN KEY (recipient_user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='is_deleted hides the notification from this one recipients own center only -- it never affects other recipients or the underlying notifications row.';

CREATE TABLE IF NOT EXISTS chat_threads (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_one_id BIGINT UNSIGNED NOT NULL,
    user_two_id BIGINT UNSIGNED NOT NULL,
    type ENUM('direct','department','class') NOT NULL DEFAULT 'direct',
    department_id INT UNSIGNED DEFAULT NULL,
    class_id INT UNSIGNED DEFAULT NULL,
    last_message_at TIMESTAMP NULL DEFAULT NULL,
    user_one_last_read_at TIMESTAMP NULL DEFAULT NULL,
    user_two_last_read_at TIMESTAMP NULL DEFAULT NULL,
    status ENUM('active','archived') NOT NULL DEFAULT 'active',
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_chat_threads_pair (user_one_id, user_two_id),
    KEY idx_chat_threads_user_two (user_two_id),
    CONSTRAINT fk_chat_threads_user_one FOREIGN KEY (user_one_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_chat_threads_user_two FOREIGN KEY (user_two_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_chat_threads_department FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL ON UPDATE RESTRICT,
    CONSTRAINT fk_chat_threads_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='user_one_id is always the smaller users.id (app-enforced canonical ordering) so a pair can never get two reversed duplicate threads. type/department_id/class_id are future-ready for group chat -- only direct is built this phase. Unread/read-receipt state is derived by comparing chat_messages.created_at against the other participants last_read_at column, no per-message recipient rows needed for a 1:1 thread.';

CREATE TABLE IF NOT EXISTS chat_messages (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    thread_id INT UNSIGNED NOT NULL,
    sender_user_id BIGINT UNSIGNED NOT NULL,
    body VARCHAR(2000) DEFAULT NULL,
    status ENUM('sent','edited','deleted') NOT NULL DEFAULT 'sent',
    edited_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_chat_messages_thread (thread_id, created_at),
    CONSTRAINT fk_chat_messages_thread FOREIGN KEY (thread_id) REFERENCES chat_threads(id) ON DELETE CASCADE ON UPDATE RESTRICT,
    CONSTRAINT fk_chat_messages_sender FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_attachments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    chat_message_id BIGINT UNSIGNED NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    mime_type VARCHAR(100) DEFAULT NULL,
    file_size INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_chat_attachments_message (chat_message_id),
    CONSTRAINT fk_chat_attachments_message FOREIGN KEY (chat_message_id) REFERENCES chat_messages(id) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS communication_settings (
    id TINYINT UNSIGNED PRIMARY KEY DEFAULT 1,
    max_attachment_size_kb INT UNSIGNED NOT NULL DEFAULT 5120,
    allowed_file_types VARCHAR(255) NOT NULL DEFAULT 'pdf,doc,docx,xls,xlsx,jpg,jpeg,png,zip,txt',
    read_receipts_enabled TINYINT(1) NOT NULL DEFAULT 1,
    chat_enabled TINYINT(1) NOT NULL DEFAULT 1,
    parent_messaging_enabled TINYINT(1) NOT NULL DEFAULT 1,
    student_messaging_enabled TINYINT(1) NOT NULL DEFAULT 0,
    parent_can_message_director TINYINT(1) NOT NULL DEFAULT 0,
    announcement_comments_enabled TINYINT(1) NOT NULL DEFAULT 1,
    message_retention_days INT UNSIGNED NOT NULL DEFAULT 365,
    auto_delete_old_messages TINYINT(1) NOT NULL DEFAULT 0,
    chat_edit_window_minutes INT UNSIGNED NOT NULL DEFAULT 15,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_communication_settings_single_row CHECK (id = 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO communication_settings (id)
SELECT 1 WHERE NOT EXISTS (SELECT 1 FROM communication_settings WHERE id = 1);

-- Permissions: reuse the existing 'communication' permission_group (teal,
-- display_order 22), pre-seeded during the enterprise permission-group
-- rollout in anticipation of this phase.
INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'communication', g.id, x.code, x.name, x.description
FROM permission_groups g
JOIN (
    SELECT 'announcement.view' AS code, 'View announcements' AS name, 'View published school announcements' AS description
    UNION ALL SELECT 'announcement.create', 'Create announcements', 'Publish new school announcements'
    UNION ALL SELECT 'announcement.edit', 'Edit announcements', 'Edit an existing announcement'
    UNION ALL SELECT 'announcement.delete', 'Delete announcements', 'Archive/soft-delete an announcement'
    UNION ALL SELECT 'message.send', 'Send messages', 'Compose and send internal messages'
    UNION ALL SELECT 'message.view', 'View messages', 'View own inbox, sent items and drafts'
    UNION ALL SELECT 'message.reply', 'Reply to messages', 'Reply to a received message'
    UNION ALL SELECT 'message.archive', 'Archive messages', 'Archive or delete own message copies'
    UNION ALL SELECT 'parent_message.send', 'Send parent messages', 'Parent-initiated message to authorized school staff'
    UNION ALL SELECT 'notification.view', 'View notifications', 'View own Notification Center'
    UNION ALL SELECT 'notification.manage', 'Manage notifications', 'Push manual system notifications'
    UNION ALL SELECT 'chat.view', 'View chat', 'View own chat conversations'
    UNION ALL SELECT 'chat.send', 'Send chat messages', 'Start/send messages in a chat conversation'
    UNION ALL SELECT 'chat.delete', 'Delete any chat message', 'Moderate/delete any users chat message'
    UNION ALL SELECT 'communication.report.view', 'View communication reports', 'View communication reports and analytics'
    UNION ALL SELECT 'communication.settings.manage', 'Manage communication settings', 'Configure attachment limits, retention and messaging policy'
) x ON g.code = 'communication'
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = x.code);

-- Super Admin: full access.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN (
    'announcement.view','announcement.create','announcement.edit','announcement.delete',
    'message.send','message.view','message.reply','message.archive','parent_message.send',
    'notification.view','notification.manage','chat.view','chat.send','chat.delete',
    'communication.report.view','communication.settings.manage'
)
WHERE r.code = 'super_admin'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Director: publish announcements, communicate with everyone, view reports,
-- push manual system notices -- not settings.manage or chat.delete (moderation).
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN (
    'announcement.view','announcement.create','announcement.edit','announcement.delete',
    'message.send','message.view','message.reply','message.archive',
    'notification.view','notification.manage','chat.view','chat.send','communication.report.view'
)
WHERE r.code = 'director'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Dean of Studies: publish academic announcements, communicate with teachers/parents/students.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN (
    'announcement.view','announcement.create','announcement.edit','announcement.delete',
    'message.send','message.view','message.reply','message.archive',
    'notification.view','chat.view','chat.send'
)
WHERE r.code = 'dos'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Dean of Discipline: discipline announcements/notices, message parents/staff.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN (
    'announcement.view','announcement.create','announcement.edit','announcement.delete',
    'message.send','message.view','message.reply','message.archive',
    'notification.view','chat.view','chat.send'
)
WHERE r.code = 'dean_of_discipline'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Secretary: publish general notices, respond to parents.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN (
    'announcement.view','announcement.create','announcement.edit','announcement.delete',
    'message.send','message.view','message.reply','message.archive',
    'notification.view','chat.view','chat.send'
)
WHERE r.code = 'secretary'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Accountant: finance messages/payment reminders -- no announcement authoring.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN (
    'announcement.view','message.send','message.view','message.reply','message.archive',
    'notification.view','chat.view','chat.send'
)
WHERE r.code = 'accountant'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Librarian: library reminders, answer library-related parent messages -- no announcement authoring.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN (
    'announcement.view','message.send','message.view','message.reply','message.archive',
    'notification.view','chat.view','chat.send'
)
WHERE r.code = 'librarian'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Teacher: view announcements, message assigned students/parents/other teachers/HOD/DOS/Director
-- (eligibility enforced in message_recipient_resolver_service.php, not by permission alone).
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN (
    'announcement.view','message.send','message.view','message.reply','message.archive',
    'notification.view','chat.view','chat.send'
)
WHERE r.code = 'teacher'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Parent: view announcements/notifications, message only authorized staff (parent_message.send),
-- reply/archive own inbox, chat with eligible staff.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN (
    'announcement.view','message.view','message.reply','message.archive','parent_message.send',
    'notification.view','chat.view','chat.send'
)
WHERE r.code = 'parent'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Student: view announcements/notifications; message/chat only if
-- communication_settings.student_messaging_enabled/chat_enabled allow it
-- (permission is granted, the on/off switch is enforced in the service layer).
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN (
    'announcement.view','message.view','message.reply','message.send','message.archive',
    'notification.view','chat.view','chat.send'
)
WHERE r.code = 'student'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

UPDATE permissions SET is_system = 1 WHERE code IN (
    'announcement.view','announcement.create','announcement.edit','announcement.delete',
    'message.send','message.view','message.reply','message.archive','parent_message.send',
    'notification.view','notification.manage','chat.view','chat.send','chat.delete',
    'communication.report.view','communication.settings.manage'
);

-- ============================================================
-- Reports & Analytics Phase 18: a central hub over every module's existing
-- data. No school_id (single-school install). No new report_logs table --
-- reuses audit_logs/insert_audit_log(), which gains a real user_agent
-- column here (additive, nullable, every existing INSERT statement names
-- its columns explicitly so this cannot break any prior phase's calls).
-- The only genuinely new persisted data is custom_report_templates --
-- everything else in this phase is live aggregation over tables that
-- already exist, per the spec's explicit "avoid duplicating data" rule.
-- ============================================================

ALTER TABLE audit_logs ADD COLUMN IF NOT EXISTS user_agent VARCHAR(255) DEFAULT NULL AFTER ip_address;

CREATE TABLE IF NOT EXISTS custom_report_templates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(190) NOT NULL,
    source VARCHAR(50) NOT NULL COMMENT 'One of the whitelisted sources defined in custom_report_service.php -- never a raw table name from user input.',
    selected_columns JSON NOT NULL COMMENT 'Array of whitelisted column keys for this source.',
    filters JSON DEFAULT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_custom_report_templates_creator (created_by),
    CONSTRAINT fk_custom_report_templates_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Permissions: reuse the existing 'reports' permission_group (slate,
-- display_order 21), pre-seeded during the enterprise permission-group
-- rollout in anticipation of this phase and currently empty.
INSERT INTO permissions (module, group_id, code, name, description)
SELECT 'reports', g.id, x.code, x.name, x.description
FROM permission_groups g
JOIN (
    SELECT 'reports.view' AS code, 'View reports hub' AS name, 'Access the Reports & Analytics hub' AS description
    UNION ALL SELECT 'reports.export', 'Export reports', 'Export any report the user can view to CSV'
    UNION ALL SELECT 'student_reports.view', 'View student reports', 'View student demographic/lifecycle reports'
    UNION ALL SELECT 'academic_reports.view', 'View academic reports', 'View academic/results performance reports'
    UNION ALL SELECT 'attendance_reports.view', 'View attendance reports', 'View attendance reports and analytics'
    UNION ALL SELECT 'finance_reports.view', 'View finance reports', 'View finance reports and analytics'
    UNION ALL SELECT 'discipline_reports.view', 'View discipline reports', 'View discipline reports and analytics'
    UNION ALL SELECT 'library_reports.view', 'View library reports', 'View library reports and analytics'
    UNION ALL SELECT 'staff_reports.view', 'View staff reports', 'View staff/department reports'
    UNION ALL SELECT 'exam_reports.view', 'View examination reports', 'View exam schedule/eligibility/statistics reports'
    UNION ALL SELECT 'homework_reports.view', 'View homework reports', 'View homework reports'
    UNION ALL SELECT 'communication_reports.view', 'View communication reports', 'View communication reports and analytics'
    UNION ALL SELECT 'dashboard_analytics.view', 'View dashboard analytics', 'View the unified Dashboard Analytics page'
    UNION ALL SELECT 'custom_reports.create', 'Create custom reports', 'Build and run a custom report'
    UNION ALL SELECT 'custom_reports.manage', 'Manage custom report templates', 'Save/delete saved custom report templates'
) x ON g.code = 'reports'
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code = x.code);

-- Super Admin & Director: full access.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN (
    'reports.view','reports.export','student_reports.view','academic_reports.view','attendance_reports.view',
    'finance_reports.view','discipline_reports.view','library_reports.view','staff_reports.view','exam_reports.view',
    'homework_reports.view','communication_reports.view','dashboard_analytics.view','custom_reports.create','custom_reports.manage'
)
WHERE r.code IN ('super_admin', 'director')
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Dean of Studies: academic/attendance/exam reports + dashboard.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN (
    'reports.view','reports.export','academic_reports.view','attendance_reports.view','exam_reports.view','dashboard_analytics.view'
)
WHERE r.code = 'dos'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Dean of Discipline: discipline reports + dashboard.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN (
    'reports.view','reports.export','discipline_reports.view','dashboard_analytics.view'
)
WHERE r.code = 'dean_of_discipline'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Accountant: finance reports + dashboard.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN (
    'reports.view','reports.export','finance_reports.view','dashboard_analytics.view'
)
WHERE r.code = 'accountant'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Librarian: library reports.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN (
    'reports.view','reports.export','library_reports.view'
)
WHERE r.code = 'librarian'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Secretary: student reports (admissions/registration front-desk concern).
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN (
    'reports.view','reports.export','student_reports.view'
)
WHERE r.code = 'secretary'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

-- Teacher: reports for assigned classes/subjects only -- scoping is
-- enforced in each new report service (same as Homework/Exams already do),
-- not by a separate permission tier. staff_reports.view is included so a
-- teacher who is currently a department head can see that one department's
-- staff report (checked via department_heads, same pattern as
-- marks_workflow_service.php's is_hod_for_class_subject()) -- a teacher who
-- is not a HOD simply sees nothing there.
INSERT INTO role_permissions (role_id, permission_id, is_allowed)
SELECT r.id, p.id, 1 FROM roles r JOIN permissions p ON p.code IN (
    'reports.view','reports.export','student_reports.view','academic_reports.view','attendance_reports.view',
    'homework_reports.view','exam_reports.view','staff_reports.view'
)
WHERE r.code = 'teacher'
  AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id);

UPDATE permissions SET is_system = 1 WHERE code IN (
    'reports.view','reports.export','student_reports.view','academic_reports.view','attendance_reports.view',
    'finance_reports.view','discipline_reports.view','library_reports.view','staff_reports.view','exam_reports.view',
    'homework_reports.view','communication_reports.view','dashboard_analytics.view','custom_reports.create','custom_reports.manage'
);
