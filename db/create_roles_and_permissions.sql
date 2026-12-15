-- Migration: Roles and Permissions (RBAC) System
-- Punjab Driving School CMS

-- 1. Create `roles` table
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

-- 2. Populate Standard Roles
INSERT INTO `roles` (`id`, `name`, `slug`, `description`, `is_system`) VALUES
(1, 'Super Admin (Developer)', 'super_admin', 'Full Punjab-wide developer access to all modules, settings, and cities', 1),
(2, 'Admin (City Admin)', 'city_admin', 'Administrative oversight over all driving schools within their assigned city', 1),
(3, 'School Incharge', 'incharge', 'Operational manager of an assigned driving school', 1),
(4, 'Data Entry Operator', 'deo', 'Desk operator handling student enrollments and vouchers at the school', 1)
ON DUPLICATE KEY UPDATE 
  `name` = VALUES(`name`), 
  `description` = VALUES(`description`), 
  `is_system` = VALUES(`is_system`);

-- 3. Create `permissions` table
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

-- 4. Create `role_permissions` junction table
CREATE TABLE IF NOT EXISTS `role_permissions` (
  `role_id` INT(11) NOT NULL,
  `permission_id` INT(11) NOT NULL,
  PRIMARY KEY (`role_id`, `permission_id`),
  KEY `idx_role_id` (`role_id`),
  KEY `idx_permission_id` (`permission_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5. Seed Permissions List
INSERT INTO `permissions` (`module`, `name`, `slug`, `description`) VALUES
-- Desk Operations
('Desk Operations', 'New Enrollment', 'desk.enroll.create', 'Access and submit new candidate enrollment'),
('Desk Operations', 'Duplicate Voucher', 'desk.voucher.view', 'Search and print duplicate fee vouchers'),
('Desk Operations', 'New Registration', 'desk.admission.create', 'Register new student admission after fee clearance'),
('Desk Operations', 'Active Students View', 'desk.active_students.view', 'View list of active students and course progression'),
('Desk Operations', 'Add Student Photo', 'desk.photo.upload', 'Upload and update student profile photographs'),

-- Students & Licensing
('Students & Licensing', 'Student Directory', 'student.directory.view', 'Browse and search student records via DataTables'),
('Students & Licensing', 'Modify Student Details', 'student.edit', 'Edit registered student personal details and courses'),
('Students & Licensing', 'Delete Student Record', 'student.delete', 'Permanently remove a student registration record'),
('Students & Licensing', 'Duplicate Registration Form', 'student.duplicate_form', 'Generate and print duplicate admission application form'),
('Students & Licensing', 'Print Certificate', 'student.certificate.print', 'Generate and print completion driving certificate'),
('Students & Licensing', 'License Test Sheet', 'student.test_sheet.print', 'Generate official driving license test sheet'),
('Students & Licensing', 'Conduct Driving Exam', 'student.test.conduct', 'Access exam interface and record test marks/results'),

-- Expenses
('Expenses', 'Add General Expense', 'expense.general.create', 'Record daily operational and petty cash expenses'),
('Expenses', 'Add Petrol Expense', 'expense.petrol.create', 'Record vehicle fuel and petrol consumption expenses'),
('Expenses', 'View Expenses Directory', 'expense.view', 'Browse school expenses and expenditure records'),
('Expenses', 'Update Expense Details', 'expense.edit', 'Modify existing expense entries and attachments'),
('Expenses', 'Delete Expense Record', 'expense.delete', 'Permanently delete an expense record'),

-- Analytics & Reports
('Analytics & Reports', 'Income Report by Dates', 'report.income.dates', 'Generate date-range financial income reports'),
('Analytics & Reports', 'Monthly Income Report', 'report.income.month', 'Generate month-by-month financial income breakdowns'),
('Analytics & Reports', 'Income Report by School', 'report.income.school', 'Compare income across multiple schools in the city or province'),
('Analytics & Reports', 'Expense Report by Dates', 'report.expense.dates', 'Generate date-range expenditure reports'),
('Analytics & Reports', 'Monthly Expense Report', 'report.expense.month', 'Generate month-by-month expense breakdowns'),
('Analytics & Reports', 'Expense Report by School', 'report.expense.school', 'Compare expenses across multiple schools in the city or province'),
('Analytics & Reports', 'Student Report by Dates', 'report.student.dates', 'Generate date-range student enrollment reports'),
('Analytics & Reports', 'Monthly Student Report', 'report.student.month', 'Generate monthly student admission reports'),

-- Staff Management
('Staff Management', 'View Staff Directory', 'staff.view', 'Browse list of driving instructors and school staff'),
('Staff Management', 'Add New Staff', 'staff.create', 'Register new instructor or employee profile'),
('Staff Management', 'Modify Staff Profile', 'staff.edit', 'Update employee designations, rank, and details'),
('Staff Management', 'Delete Staff Record', 'staff.delete', 'Remove staff profile from the system'),

-- User Management
('User Management', 'View System Users', 'user.view', 'View registered user accounts and login statuses'),
('User Management', 'Create User Accounts', 'user.create', 'Create login accounts for Incharges or DEOs'),
('User Management', 'Edit User Accounts', 'user.edit', 'Change user roles, reset passwords, activate/deactivate accounts'),
('User Management', 'Delete User Accounts', 'user.delete', 'Permanently delete user login credentials'),
('User Management', 'Manage Roles & Permissions', 'role.manage', 'Configure role permission matrix and access rights'),

-- System & Security
('System & Security', 'View Audit Logs', 'system.audit_logs.view', 'Inspect security audit logs and user activity tracking'),
('System & Security', 'Cross-City Province Access', 'system.all_cities.view', 'Bypass single-city restrictions to access all Punjab driving schools')
ON DUPLICATE KEY UPDATE 
  `module` = VALUES(`module`), 
  `name` = VALUES(`name`), 
  `description` = VALUES(`description`);
