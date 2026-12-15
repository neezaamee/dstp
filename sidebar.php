<?php
require_once('connection.php');
require_once('sessionSet.php');
require_once('Functions.php');

$userID = $_SESSION['loginUserID'];
$userName = $_SESSION['loginUsername'];

$User = userByID(getUserID());
$userSchoolID = $User ? (int)$User->idschool : 0;
$School = schoolByID($userSchoolID);
$schoolName = $School ? $School->location : 'Branch';
$City = ($School && isset($School->idcity)) ? cityByID($School->idcity) : null;
$cityName = $City ? $City->name : '';
$Staff = ($User && isset($User->idstaff)) ? staffByID($User->idstaff) : null;
$TypeStaff = ($Staff && isset($Staff->idtypestaff)) ? typeStaffByID($Staff->idtypestaff) : null;
$staffTypeStaff = $TypeStaff ? $TypeStaff->name : ($_SESSION['loginRoleName'] ?? 'Staff');
$userFirstname = $Staff ? $Staff->fullname : $userName;
$userDetail = ucwords($userFirstname) . "<br /><span style='font-size: 0.8em'>" . e($staffTypeStaff) . "</span>";

// Active page helper
$currentPage = basename($_SERVER['PHP_SELF']);
function isPageActive($page) {
    global $currentPage;
    return ($currentPage == $page) ? 'active' : '';
}
function isTreeOpen($pages) {
    global $currentPage;
    return in_array($currentPage, $pages) ? 'menu-open' : '';
}
function isTreeActive($pages) {
    global $currentPage;
    return in_array($currentPage, $pages) ? 'active' : '';
}
?>

<aside class="main-sidebar sidebar-light-primary elevation-4">
  <div class="brand-link bg-primary text-center py-3">
    <i class="fas fa-car-side fa-2x mb-2 d-block"></i>
    <span class="brand-text font-weight-bold">
      <?= canAccessAllCities() ? "Super Admin" : e("$schoolName $cityName"); ?>
    </span>
  </div>

  <div class="sidebar">
    <div class="user-panel mt-3 pb-3 mb-3 d-flex">
      <div class="image"><i class="fas fa-user-circle fa-2x text-primary"></i></div>
      <div class="info">
        <a href="Profile.php" class="d-block font-weight-bold"><?= $userDetail; ?></a>
      </div>
    </div>

    <?php if (isImpersonating()): ?>
    <div class="px-3 mb-3">
      <div class="card bg-warning text-dark p-2 mb-0 shadow-sm border border-danger">
        <div class="d-flex align-items-center mb-1">
          <i class="fas fa-user-secret text-danger mr-2"></i>
          <span class="font-weight-bold text-xs text-uppercase">Testing Mode</span>
        </div>
        <p class="text-xs mb-2">Impersonating <strong><?= e($_SESSION['loginUsername'] ?? 'User') ?></strong></p>
        <a href="stop_impersonating.php" class="btn btn-xs btn-danger btn-block font-weight-bold shadow-sm">
          <i class="fas fa-undo mr-1"></i> Exit Impersonation
        </a>
      </div>
    </div>
    <?php endif; ?>

    <nav class="mt-2">
      <ul class="nav nav-pills nav-sidebar flex-column nav-child-indent" data-widget="treeview" role="menu" data-accordion="false">
        
        <li class="nav-item">
          <a href="index.php" class="nav-link <?= isPageActive('index.php'); ?>">
            <i class="nav-icon fas fa-tachometer-alt"></i>
            <p>Dashboard</p>
          </a>
        </li>

        <?php 
        $deskOps = ['newEnroll.php', 'viewVoucher.php', 'editVoucher.php', 'newAdmission.php', 'activeStudents.php', 'addPhoto.php'];
        $hasDeskOps = canAny(['desk.enroll.create', 'desk.voucher.view', 'desk.voucher.modify', 'desk.admission.create', 'desk.active_students.view', 'desk.photo.upload']);
        if ($hasDeskOps): ?>
        <li class="nav-item has-treeview <?= isTreeOpen($deskOps); ?>">
          <a href="#" class="nav-link <?= isTreeActive($deskOps); ?>">
            <i class="nav-icon fas fa-desktop text-info"></i>
            <p>Desk Operations <i class="right fas fa-angle-left"></i></p>
          </a>
          <ul class="nav nav-treeview">
            <?php if (can('desk.enroll.create')): ?>
            <li class="nav-item">
              <a href="newEnroll.php" class="nav-link <?= isPageActive('newEnroll.php'); ?>">
                <i class="fas fa-user-plus nav-icon"></i><p>New Enrollment</p>
              </a>
            </li>
            <?php endif; ?>
            <?php if (can('desk.voucher.view')): ?>
            <li class="nav-item">
              <a href="viewVoucher.php" class="nav-link <?= isPageActive('viewVoucher.php'); ?>">
                <i class="fas fa-file-invoice-dollar nav-icon text-warning"></i><p>Duplicate Voucher</p>
              </a>
            </li>
            <?php endif; ?>
            <?php if (can('desk.voucher.modify')): ?>
            <li class="nav-item">
              <a href="editVoucher.php" class="nav-link <?= isPageActive('editVoucher.php'); ?>">
                <i class="fas fa-calendar-alt nav-icon text-warning"></i><p>Modify Voucher</p>
              </a>
            </li>
            <?php endif; ?>
            <?php if (can('desk.admission.create')): ?>
            <li class="nav-item">
              <a href="newAdmission.php" class="nav-link <?= isPageActive('newAdmission.php'); ?>">
                <i class="fas fa-file-signature nav-icon"></i><p>New Registration</p>
              </a>
            </li>
            <?php endif; ?>
            <?php if (can('desk.active_students.view')): ?>
            <li class="nav-item">
              <a href="activeStudents.php" class="nav-link <?= isPageActive('activeStudents.php'); ?>">
                <i class="fas fa-users nav-icon"></i><p>Active Students</p>
              </a>
            </li>
            <?php endif; ?>
            <?php if (can('desk.photo.upload')): ?>
            <li class="nav-item">
              <a href="addPhoto.php" class="nav-link <?= isPageActive('addPhoto.php'); ?>">
                <i class="fas fa-camera nav-icon"></i><p>Add Student Photo</p>
              </a>
            </li>
            <?php endif; ?>
          </ul>
        </li>
        <?php endif; ?>

        <?php 
        $expenses = ['newExpense.php', 'newPetrolExpense.php'];
        $hasExpenses = canAny(['expense.general.create', 'expense.petrol.create']);
        if ($hasExpenses): ?>
        <li class="nav-item has-treeview <?= isTreeOpen($expenses); ?>">
          <a href="#" class="nav-link <?= isTreeActive($expenses); ?>">
            <i class="nav-icon fas fa-wallet text-danger"></i>
            <p>Expenses <i class="right fas fa-angle-left"></i></p>
          </a>
          <ul class="nav nav-treeview">
            <?php if (can('expense.general.create')): ?>
            <li class="nav-item">
              <a href="newExpense.php" class="nav-link <?= isPageActive('newExpense.php'); ?>">
                <i class="fas fa-minus-circle nav-icon"></i><p>Add General Expense</p>
              </a>
            </li>
            <?php endif; ?>
            <?php if (can('expense.petrol.create')): ?>
            <li class="nav-item">
              <a href="newPetrolExpense.php" class="nav-link <?= isPageActive('newPetrolExpense.php'); ?>">
                <i class="fas fa-gas-pump nav-icon"></i><p>Add Petrol Expense</p>
              </a>
            </li>
            <?php endif; ?>
          </ul>
        </li>
        <?php endif; ?>

        <?php 
        $hasIncomeReports  = canAny(['report.income.dates', 'report.income.month', 'report.income.school']);
        $hasExpenseReports = canAny(['report.expense.dates', 'report.expense.month', 'report.expense.school']);
        $hasStudentReports = canAny(['report.student.dates', 'report.student.month']);
        if ($hasIncomeReports || $hasExpenseReports || $hasStudentReports): ?>
        <li class="nav-header">ANALYTICS</li>
        <?php endif; ?>

        <?php if ($hasIncomeReports): 
          $incPages = ['RPTincome2dates.php', 'RPTincomeMonth.php', 'RPTincomeSchool.php'];
        ?>
        <li class="nav-item has-treeview <?= isTreeOpen($incPages); ?>">
          <a href="#" class="nav-link <?= isTreeActive($incPages); ?>">
            <i class="nav-icon fas fa-chart-bar text-success"></i>
            <p>Income Reports <i class="right fas fa-angle-left"></i></p>
          </a>
          <ul class="nav nav-treeview">
            <?php if (can('report.income.dates')): ?>
            <li class="nav-item">
              <a href="RPTincome2dates.php" class="nav-link <?= isPageActive('RPTincome2dates.php'); ?>"><i class="far fa-circle nav-icon"></i><p>By Dates</p></a>
            </li>
            <?php endif; ?>
            <?php if (can('report.income.month')): ?>
            <li class="nav-item">
              <a href="RPTincomeMonth.php" class="nav-link <?= isPageActive('RPTincomeMonth.php'); ?>"><i class="far fa-circle nav-icon"></i><p>Monthly</p></a>
            </li>
            <?php endif; ?>
            <?php if (can('report.income.school')): ?>
            <li class="nav-item">
              <a href="RPTincomeSchool.php" class="nav-link <?= isPageActive('RPTincomeSchool.php'); ?>"><i class="far fa-circle nav-icon"></i><p>By School</p></a>
            </li>
            <?php endif; ?>
          </ul>
        </li>
        <?php endif; ?>

        <?php if ($hasExpenseReports): 
          $expPages = ['RPTexpense2dates.php', 'RPTexpenseMonth.php', 'RPTexpenseSchool.php'];
        ?>
        <li class="nav-item has-treeview <?= isTreeOpen($expPages); ?>">
          <a href="#" class="nav-link <?= isTreeActive($expPages); ?>">
            <i class="nav-icon fas fa-file-invoice-dollar text-warning"></i>
            <p>Expense Reports <i class="right fas fa-angle-left"></i></p>
          </a>
          <ul class="nav nav-treeview">
            <?php if (can('report.expense.dates')): ?>
            <li class="nav-item">
              <a href="RPTexpense2dates.php" class="nav-link <?= isPageActive('RPTexpense2dates.php'); ?>"><i class="far fa-circle nav-icon"></i><p>By Dates</p></a>
            </li>
            <?php endif; ?>
            <?php if (can('report.expense.month')): ?>
            <li class="nav-item">
              <a href="RPTexpenseMonth.php" class="nav-link <?= isPageActive('RPTexpenseMonth.php'); ?>"><i class="far fa-circle nav-icon"></i><p>Monthly</p></a>
            </li>
            <?php endif; ?>
            <?php if (can('report.expense.school')): ?>
            <li class="nav-item">
              <a href="RPTexpenseSchool.php" class="nav-link <?= isPageActive('RPTexpenseSchool.php'); ?>"><i class="far fa-circle nav-icon"></i><p>By School</p></a>
            </li>
            <?php endif; ?>
          </ul>
        </li>
        <?php endif; ?>

        <?php if ($hasStudentReports): 
          $stdPages = ['RPTstudent2dates.php', 'RPTstudentMonth.php'];
        ?>
        <li class="nav-item has-treeview <?= isTreeOpen($stdPages); ?>">
          <a href="#" class="nav-link <?= isTreeActive($stdPages); ?>">
            <i class="nav-icon fas fa-user-graduate text-primary"></i>
            <p>Student Reports <i class="right fas fa-angle-left"></i></p>
          </a>
          <ul class="nav nav-treeview">
            <?php if (can('report.student.dates')): ?>
            <li class="nav-item">
              <a href="RPTstudent2dates.php" class="nav-link <?= isPageActive('RPTstudent2dates.php'); ?>"><i class="far fa-circle nav-icon"></i><p>By Dates</p></a>
            </li>
            <?php endif; ?>
            <?php if (can('report.student.month')): ?>
            <li class="nav-item">
              <a href="RPTstudentMonth.php" class="nav-link <?= isPageActive('RPTstudentMonth.php'); ?>"><i class="far fa-circle nav-icon"></i><p>Monthly</p></a>
            </li>
            <?php endif; ?>
          </ul>
        </li>
        <?php endif; ?>

        <?php 
        $utilities = ['tableStudentsAjax.php', 'editStudent.php', 'duplicateRegistrationForm.php', 'printCertificate.php', 'licenseTestSheet.php'];
        $hasUtilities = canAny(['student.directory.view', 'student.edit', 'student.duplicate_form', 'student.certificate.print', 'student.test_sheet.print']);
        if ($hasUtilities): ?>
        <li class="nav-item has-treeview <?= isTreeOpen($utilities); ?>">
          <a href="#" class="nav-link <?= isTreeActive($utilities); ?>">
            <i class="nav-icon fas fa-tools text-secondary"></i>
            <p>Utilities <i class="right fas fa-angle-left"></i></p>
          </a>
          <ul class="nav nav-treeview">
            <?php if (can('student.directory.view')): ?>
            <li class="nav-item">
              <a href="tableStudentsAjax.php" class="nav-link <?= isPageActive('tableStudentsAjax.php'); ?>">
                <i class="fas fa-table nav-icon"></i><p>Student Directory</p>
              </a>
            </li>
            <?php endif; ?>
            <?php if (can('student.edit')): ?>
            <li class="nav-item">
              <a href="editStudent.php" class="nav-link <?= isPageActive('editStudent.php'); ?>">
                <i class="fas fa-user-edit nav-icon"></i><p>Modify Student</p>
              </a>
            </li>
            <?php endif; ?>
            <?php if (can('student.duplicate_form')): ?>
            <li class="nav-item">
              <a href="duplicateRegistrationForm.php" class="nav-link <?= isPageActive('duplicateRegistrationForm.php'); ?>">
                <i class="fas fa-copy nav-icon"></i><p>Duplicate Form</p>
              </a>
            </li>
            <?php endif; ?>
            <?php if (can('student.certificate.print')): ?>
            <li class="nav-item">
              <a href="printCertificate.php" class="nav-link <?= isPageActive('printCertificate.php'); ?>">
                <i class="fas fa-certificate nav-icon"></i><p>Print Certificate</p>
              </a>
            </li>
            <?php endif; ?>
            <?php if (can('student.test_sheet.print')): ?>
            <li class="nav-item">
              <a href="licenseTestSheet.php" class="nav-link <?= isPageActive('licenseTestSheet.php'); ?>">
                <i class="fas fa-clipboard-list nav-icon"></i><p>License Test Sheet</p>
              </a>
            </li>
            <?php endif; ?>
          </ul>
        </li>
        <?php endif; ?>

        <?php 
        $admin = ['Staff.php', 'viewUsers.php', 'addStaff.php', 'rolesPermissions.php', 'auditLogs.php'];
        $hasAdmin = canAny(['staff.view', 'staff.create', 'user.view', 'role.manage', 'system.audit_logs.view']);
        if ($hasAdmin): ?>
        <li class="nav-item has-treeview <?= isTreeOpen($admin); ?>">
          <a href="#" class="nav-link <?= isTreeActive($admin); ?>">
            <i class="nav-icon fas fa-user-shield text-dark"></i>
            <p>Administration <i class="right fas fa-angle-left"></i></p>
          </a>
          <ul class="nav nav-treeview">
            <?php if (can('staff.view')): ?>
            <li class="nav-item">
              <a href="Staff.php" class="nav-link <?= isPageActive('Staff.php'); ?>">
                <i class="fas fa-user-tie nav-icon"></i><p>Staff Management</p>
              </a>
            </li>
            <?php endif; ?>
            <?php if (can('user.view')): ?>
            <li class="nav-item">
              <a href="viewUsers.php" class="nav-link <?= isPageActive('viewUsers.php'); ?>">
                <i class="fas fa-users-cog nav-icon"></i><p>View Users</p>
              </a>
            </li>
            <?php endif; ?>
            <?php if (can('staff.create')): ?>
            <li class="nav-item">
              <a href="addStaff.php" class="nav-link <?= isPageActive('addStaff.php'); ?>">
                <i class="fas fa-user-plus nav-icon"></i><p>Add New Staff</p>
              </a>
            </li>
            <?php endif; ?>
            <?php if (can('role.manage')): ?>
            <li class="nav-item">
              <a href="rolesPermissions.php" class="nav-link <?= isPageActive('rolesPermissions.php'); ?>">
                <i class="fas fa-user-tag nav-icon text-info"></i><p>Roles & Permissions</p>
              </a>
            </li>
            <?php endif; ?>
            <?php if (can('system.audit_logs.view')): ?>
            <li class="nav-item">
              <a href="auditLogs.php" class="nav-link <?= isPageActive('auditLogs.php'); ?>">
                <i class="fas fa-clipboard-check nav-icon text-warning"></i><p>Audit Logs</p>
              </a>
            </li>
            <?php endif; ?>
          </ul>
        </li>
        <?php endif; ?>

        <li class="nav-item mt-4 pt-4 border-top">
          <a href="Logout.php" class="nav-link text-danger bg-light">
            <i class="nav-icon fas fa-sign-out-alt"></i>
            <p class="font-weight-bold">Logout System</p>
          </a>
        </li>

      </ul>
    </nav>
  </div>
</aside>
