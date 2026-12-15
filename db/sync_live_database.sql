-- =====================================================================
-- COMPLETE DATABASE SYNC SCRIPT FOR LIVE PRODUCTION
-- Project: Punjab Driving School Management System (DSTP)
-- Module: Roles, Permissions (RBAC) & Security Audit Logs
-- =====================================================================

SET FOREIGN_KEY_CHECKS = 0;

-- 1. Create `audit_logs` table (if not already existing)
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

-- 2. Create `roles` table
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

-- 3. Populate Standard System Roles
INSERT INTO `roles` (`id`, `name`, `slug`, `description`, `is_system`) VALUES
(1, 'Super Admin (Developer)', 'super_admin', 'Full Punjab-wide developer access to all modules, settings, and cities', 1),
(2, 'Admin (City Admin)', 'city_admin', 'Administrative oversight over all driving schools within their assigned city', 1),
(3, 'School Incharge', 'incharge', 'Operational manager of an assigned driving school', 1),
(4, 'Data Entry Operator', 'deo', 'Desk operator handling student enrollments and vouchers at the school', 1)
ON DUPLICATE KEY UPDATE 
  `name` = VALUES(`name`), 
  `description` = VALUES(`description`), 
  `is_system` = VALUES(`is_system`);

-- 4. Create `permissions` table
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

-- 5. Populate All Permissions (29 Granular System Capabilities)
INSERT INTO `permissions` (`id`, `module`, `name`, `slug`, `description`) VALUES
-- Desk Operations
(1, 'Desk Operations', 'New Enrollment', 'desk.enroll.create', 'Access and submit new candidate enrollment'),
(2, 'Desk Operations', 'Duplicate Voucher', 'desk.voucher.view', 'Search and print duplicate fee vouchers'),
(3, 'Desk Operations', 'New Registration', 'desk.admission.create', 'Register new student admission after fee clearance'),
(4, 'Desk Operations', 'Active Students View', 'desk.active_students.view', 'View list of active students and course progression'),
(5, 'Desk Operations', 'Add Student Photo', 'desk.photo.upload', 'Upload and update student profile photographs'),

-- Students & Licensing
(6, 'Students & Licensing', 'Student Directory', 'student.directory.view', 'Browse and search student records via DataTables'),
(7, 'Students & Licensing', 'Modify Student Details', 'student.edit', 'Edit registered student personal details and courses'),
(8, 'Students & Licensing', 'Delete Student Record', 'student.delete', 'Permanently remove a student registration record'),
(9, 'Students & Licensing', 'Duplicate Registration Form', 'student.duplicate_form', 'Generate and print duplicate admission application form'),
(10, 'Students & Licensing', 'Print Certificate', 'student.certificate.print', 'Generate and print completion driving certificate'),
(11, 'Students & Licensing', 'License Test Sheet', 'student.test_sheet.print', 'Generate official driving license test sheet'),
(12, 'Students & Licensing', 'Conduct Driving Exam', 'student.test.conduct', 'Access exam interface and record test marks/results'),

-- Expenses
(13, 'Expenses', 'Add General Expense', 'expense.general.create', 'Record daily operational and petty cash expenses'),
(14, 'Expenses', 'Add Petrol Expense', 'expense.petrol.create', 'Record vehicle fuel and petrol consumption expenses'),
(15, 'Expenses', 'View Expenses Directory', 'expense.view', 'Browse school expenses and expenditure records'),
(16, 'Expenses', 'Update Expense Details', 'expense.edit', 'Modify existing expense entries and attachments'),
(17, 'Expenses', 'Delete Expense Record', 'expense.delete', 'Permanently delete an expense record'),

-- Analytics & Reports
(18, 'Analytics & Reports', 'Income Report by Dates', 'report.income.dates', 'Generate date-range financial income reports'),
(19, 'Analytics & Reports', 'Monthly Income Report', 'report.income.month', 'Generate month-by-month financial income breakdowns'),
(20, 'Analytics & Reports', 'Income Report by School', 'report.income.school', 'Compare income across multiple schools in the city or province'),
(21, 'Analytics & Reports', 'Expense Report by Dates', 'report.expense.dates', 'Generate date-range expenditure reports'),
(22, 'Analytics & Reports', 'Monthly Expense Report', 'report.expense.month', 'Generate month-by-month expense breakdowns'),
(23, 'Analytics & Reports', 'Expense Report by School', 'report.expense.school', 'Compare expenses across multiple schools in the city or province'),
(24, 'Analytics & Reports', 'Student Report by Dates', 'report.student.dates', 'Generate date-range student enrollment reports'),
(25, 'Analytics & Reports', 'Monthly Student Report', 'report.student.month', 'Generate monthly student admission reports'),

-- Staff Management
(26, 'Staff Management', 'View Staff Directory', 'staff.view', 'Browse list of driving instructors and school staff'),
(27, 'Staff Management', 'Add New Staff', 'staff.create', 'Register new instructor or employee profile'),
(28, 'Staff Management', 'Modify Staff Profile', 'staff.edit', 'Update employee designations, rank, and details'),
(29, 'Staff Management', 'Delete Staff Record', 'staff.delete', 'Remove staff profile from the system'),

-- User Management
(30, 'User Management', 'View System Users', 'user.view', 'View registered user accounts and login statuses'),
(31, 'User Management', 'Create User Accounts', 'user.create', 'Create login accounts for Incharges or DEOs'),
(32, 'User Management', 'Edit User Accounts', 'user.edit', 'Change user roles, reset passwords, activate/deactivate accounts'),
(33, 'User Management', 'Delete User Accounts', 'user.delete', 'Permanently delete user login credentials'),
(34, 'User Management', 'Manage Roles & Permissions', 'role.manage', 'Configure role permission matrix and access rights'),

-- System & Security
(35, 'System & Security', 'View Audit Logs', 'system.audit_logs.view', 'Inspect security audit logs and user activity tracking'),
(36, 'System & Security', 'Cross-City Province Access', 'system.all_cities.view', 'Bypass single-city restrictions to access all Punjab driving schools')
ON DUPLICATE KEY UPDATE 
  `module` = VALUES(`module`), 
  `name` = VALUES(`name`), 
  `description` = VALUES(`description`);

-- 6. Create `role_permissions` junction table
CREATE TABLE IF NOT EXISTS `role_permissions` (
  `role_id` INT(11) NOT NULL,
  `permission_id` INT(11) NOT NULL,
  PRIMARY KEY (`role_id`, `permission_id`),
  KEY `idx_role_id` (`role_id`),
  KEY `idx_permission_id` (`permission_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 7. Populate Default Role Permissions

-- Role 1: Super Admin (ALL permissions 1 through 36)
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 1, id FROM `permissions`;

-- Role 2: Admin (City Admin - City-wide reports, staff, users, view directory)
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`) VALUES
(2, 4),  -- desk.active_students.view
(2, 6),  -- student.directory.view
(2, 9),  -- student.duplicate_form
(2, 10), -- student.certificate.print
(2, 11), -- student.test_sheet.print
(2, 15), -- expense.view
(2, 18), -- report.income.dates
(2, 19), -- report.income.month
(2, 20), -- report.income.school
(2, 21), -- report.expense.dates
(2, 22), -- report.expense.month
(2, 23), -- report.expense.school
(2, 24), -- report.student.dates
(2, 25), -- report.student.month
(2, 26), -- staff.view
(2, 27), -- staff.create
(2, 28), -- staff.edit
(2, 29), -- staff.delete
(2, 30), -- user.view
(2, 31), -- user.create
(2, 32); -- user.edit

-- Role 3: School Incharge (Operations, admissions, expenses, student reports for their school)
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`) VALUES
(3, 1),  -- desk.enroll.create
(3, 2),  -- desk.voucher.view
(3, 3),  -- desk.admission.create
(3, 4),  -- desk.active_students.view
(3, 5),  -- desk.photo.upload
(3, 6),  -- student.directory.view
(3, 7),  -- student.edit
(3, 9),  -- student.duplicate_form
(3, 10), -- student.certificate.print
(3, 11), -- student.test_sheet.print
(3, 12), -- student.test.conduct
(3, 13), -- expense.general.create
(3, 14), -- expense.petrol.create
(3, 15), -- expense.view
(3, 16), -- expense.edit
(3, 18), -- report.income.dates
(3, 19), -- report.income.month
(3, 21), -- report.expense.dates
(3, 22), -- report.expense.month
(3, 24), -- report.student.dates
(3, 25), -- report.student.month
(3, 26); -- staff.view

-- Role 4: Data Entry Operator (Front desk operations only - NO financial data)
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`) VALUES
(4, 1),  -- desk.enroll.create
(4, 2),  -- desk.voucher.view
(4, 3),  -- desk.admission.create
(4, 4),  -- desk.active_students.view
(4, 5),  -- desk.photo.upload
(4, 6),  -- student.directory.view
(4, 9),  -- student.duplicate_form
(4, 10), -- student.certificate.print
(4, 11); -- student.test_sheet.print

-- 8. Synchronize legacy `usertypes` table for backward compatibility
INSERT INTO `usertypes` (`id`, `name`) VALUES
(1, 'ADMINISTRATOR'),
(2, 'Admin'),
(3, 'Incharge'),
(4, 'Deo')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

SET FOREIGN_KEY_CHECKS = 1;

-- =====================================================================
-- END OF SCRIPT - MIGRATION COMPLETE
-- =====================================================================
