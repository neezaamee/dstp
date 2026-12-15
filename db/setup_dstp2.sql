-- =====================================================================
-- PUNJAB DRIVING SCHOOL MANAGEMENT SYSTEM (DSTP 2.0)
-- Complete Unified Database Setup & Synchronization Script
-- Includes: Core Schema, RBAC, 1Link/PSID, and Audit Logging
-- =====================================================================

SET FOREIGN_KEY_CHECKS = 0;

-- 1. Create `audit_logs` Table
CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT(11) DEFAULT NULL,
  `action` VARCHAR(50) NOT NULL,
  `target_table` VARCHAR(100) DEFAULT NULL,
  `target_id` VARCHAR(100) DEFAULT NULL,
  `details` TEXT DEFAULT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_action` (`action`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Create `roles` Table
CREATE TABLE IF NOT EXISTS `roles` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `slug` VARCHAR(50) NOT NULL UNIQUE,
  `description` VARCHAR(255) DEFAULT NULL,
  `is_system` TINYINT(1) DEFAULT 0,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed Standard Roles
INSERT INTO `roles` (`id`, `name`, `slug`, `description`, `is_system`) VALUES
(1, 'Super Admin (Developer)', 'super_admin', 'Full Punjab-wide developer access to all modules, settings, and cities', 1),
(2, 'Admin (City Admin)', 'city_admin', 'Administrative oversight over all driving schools within their assigned city', 1),
(3, 'School Incharge', 'incharge', 'Operational manager of an assigned driving school', 1),
(4, 'Data Entry Operator', 'deo', 'Desk operator handling student enrollments and vouchers at the school', 1)
ON DUPLICATE KEY UPDATE `name`=VALUES(`name`), `description`=VALUES(`description`);

-- 3. Create `permissions` Table
CREATE TABLE IF NOT EXISTS `permissions` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `module` VARCHAR(100) NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `slug` VARCHAR(100) NOT NULL UNIQUE,
  `description` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_module` (`module`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. Create `role_permissions` Table
CREATE TABLE IF NOT EXISTS `role_permissions` (
  `role_id` INT(11) NOT NULL,
  `permission_id` INT(11) NOT NULL,
  PRIMARY KEY (`role_id`, `permission_id`),
  KEY `idx_role_id` (`role_id`),
  KEY `idx_permission_id` (`permission_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5. Create `user_permissions` Table
CREATE TABLE IF NOT EXISTS `user_permissions` (
  `user_id` INT(11) NOT NULL,
  `permission_id` INT(11) NOT NULL,
  `granted_by` INT(11) DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`, `permission_id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_permission_id` (`permission_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 6. Create `voucher_counters` Table (1Link / PSID Sequence Engine)
CREATE TABLE IF NOT EXISTS `voucher_counters` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `idschool` INT NOT NULL,
    `year` INT NOT NULL,
    `last_sequence` INT NOT NULL DEFAULT 0,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `idx_school_year` (`idschool`, `year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 7. Seed Complete System Permissions List
INSERT INTO `permissions` (`module`, `name`, `slug`, `description`) VALUES
('Desk Operations', 'New Enrollment', 'desk.enroll.create', 'Access and submit new candidate enrollment'),
('Desk Operations', 'Duplicate Voucher', 'desk.voucher.view', 'Search and print duplicate fee vouchers'),
('Desk Operations', 'Modify Existing Voucher', 'desk.voucher.modify', 'Permission to modify issue dates and details of unpaid vouchers'),
('Desk Operations', 'New Registration', 'desk.admission.create', 'Register new student admission after fee clearance'),
('Desk Operations', 'Active Students View', 'desk.active_students.view', 'View list of active students and course progression'),
('Desk Operations', 'Add Student Photo', 'desk.photo.upload', 'Upload and update student profile photographs'),

('Students & Licensing', 'Student Directory', 'student.directory.view', 'Browse and search student records via DataTables'),
('Students & Licensing', 'Modify Student Details', 'student.edit', 'Edit registered student personal details and courses'),
('Students & Licensing', 'Delete Student Record', 'student.delete', 'Permanently remove a student registration record'),
('Students & Licensing', 'Duplicate Registration Form', 'student.duplicate_form', 'Generate and print duplicate admission application form'),
('Students & Licensing', 'Print Certificate', 'student.certificate.print', 'Generate and print completion driving certificate'),
('Students & Licensing', 'License Test Sheet', 'student.test_sheet.print', 'Generate official driving license test sheet'),
('Students & Licensing', 'Conduct Driving Exam', 'student.test.conduct', 'Access exam interface and record test marks/results'),

('Expenses', 'Add General Expense', 'expense.general.create', 'Record daily operational and petty cash expenses'),
('Expenses', 'Add Petrol Expense', 'expense.petrol.create', 'Record vehicle fuel and petrol consumption expenses'),
('Expenses', 'View Expenses Directory', 'expense.view', 'Browse school expenses and expenditure records'),
('Expenses', 'Update Expense Details', 'expense.edit', 'Modify existing expense entries and attachments'),
('Expenses', 'Delete Expense Record', 'expense.delete', 'Remove an expense entry'),

('Financial & Operational Reports', 'Income by Dates', 'report.income.dates', 'Generate revenue statement between selected date ranges'),
('Financial & Operational Reports', 'Monthly Income Report', 'report.income.month', 'Monthly income breakdown per category and school'),
('Financial & Operational Reports', 'School-Wise Income Breakdown', 'report.income.school', 'Aggregated income report across driving school locations'),
('Financial & Operational Reports', 'General Expenses by Dates', 'report.expense.dates', 'Expense logs filtered by custom date range'),
('Financial & Operational Reports', 'Monthly Expenses Summary', 'report.expense.month', 'Monthly expenditure report across operational heads'),
('Financial & Operational Reports', 'School-Wise Expenses', 'report.expense.school', 'Operational cost breakdown by individual driving school'),
('Financial & Operational Reports', 'Student Admissions by Dates', 'report.student.dates', 'Admission count reports between custom dates'),
('Financial & Operational Reports', 'Monthly Student Report', 'report.student.month', 'Total students registered per month summary'),

('Staff Management', 'View Staff Directory', 'staff.view', 'Browse school instructors and administrative staff'),
('Staff Management', 'Add New Staff Member', 'staff.create', 'Register instructors, drivers, and school personnel'),
('Staff Management', 'Edit Staff Details', 'staff.edit', 'Update employee designations, CNIC, and school assignments'),
('Staff Management', 'Delete Staff Record', 'staff.delete', 'Archive or delete employee records'),

('User Administration', 'View System Users', 'user.view', 'List portal login credentials and assigned roles'),
('User Administration', 'Create Incharge Account', 'user.create.incharge', 'Register school manager credentials'),
('User Administration', 'Create Operator (DEO) Account', 'user.create.deo', 'Create desk data entry operator account'),
('User Administration', 'Edit User Account', 'user.edit', 'Change username, reset password, and update role'),
('User Administration', 'Delete User Account', 'user.delete', 'Deactivate or delete portal credentials'),

('System & Security', 'Manage Roles & Permissions', 'role.manage', 'Configure granular access permissions per role'),
('System & Security', 'View Audit Security Logs', 'system.audit_logs.view', 'Inspect immutable audit trail of user activities')
ON DUPLICATE KEY UPDATE `name`=VALUES(`name`), `module`=VALUES(`module`), `description`=VALUES(`description`);

SET FOREIGN_KEY_CHECKS = 1;
