<?php
require_once __DIR__ . '/connection.php';
require_once __DIR__ . '/sessionSet.php';

date_default_timezone_set("Asia/Karachi");

// --- Security Helpers ---

/**
 * Escapes HTML characters for safe output (XSS Prevention)
 * @param string|null $string The input string
 * @return string The escaped string
 */
function e($string) {
    if (is_null($string)) return '';
    return htmlspecialchars((string)$string, ENT_QUOTES, 'UTF-8');
}

/**
 * Generates and stores a CSRF token in the session
 * @return string The generated CSRF token
 */
function generate_csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verifies a submitted CSRF token against the session token
 * @param string|null $submitted_token The token from the form/request
 * @return bool True if valid, false otherwise
 */
function verify_csrf_token($submitted_token) {
    if (empty($_SESSION['csrf_token']) || empty($submitted_token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $submitted_token);
}

/**
 * Logs important administrative actions to the database.
 * @param int $user_id The ID of the user performing the action
 * @param string $action The action verb (e.g., 'CREATE', 'UPDATE', 'DELETE')
 * @param string $target_table The table being affected
 * @param int|string $target_id The ID of the record being affected
 * @param array|string|null $details Additional context or JSON encoded changes
 */
function log_audit_event($user_id, $action, $target_table, $target_id, $details = null) {
    return \App\Models\AuditLog::log($user_id, $action, $target_table, $target_id, $details);
}

function userLog($userID, $sessionID, $action)
{
    $pdo = getPDO();
    $sql = "INSERT INTO userlog (idusers, session, action) VALUES (:userID, :sessionID, :action)";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':userID'    => (int)$userID,
        ':sessionID' => (string)$sessionID,
        ':action'    => (string)$action,
    ]);
}

// User Role & Permission Functions
function isSuperAdmin(): bool
{
    return isset($_SESSION['loginRole']) && (int)$_SESSION['loginRole'] === 1;
}

// Backward-compatible alias for Super Admin (Developer)
function isAdmin(): bool
{
    return isSuperAdmin();
}

function isCityAdmin(): bool
{
    return isset($_SESSION['loginRole']) && (int)$_SESSION['loginRole'] === 2;
}

function isIncharge(): bool
{
    return isset($_SESSION['loginRole']) && (int)$_SESSION['loginRole'] === 3;
}

function isDEO(): bool
{
    return isset($_SESSION['loginRole']) && (int)$_SESSION['loginRole'] === 4;
}

/**
 * Check if the current session is an active impersonation session.
 * @return bool
 */
function isImpersonating(): bool
{
    return !empty($_SESSION['is_impersonating']) && !empty($_SESSION['impersonator']);
}

/**
 * Get the original Super Admin info if currently impersonating.
 * @return array|null
 */
function getImpersonator(): ?array
{
    return isImpersonating() ? $_SESSION['impersonator'] : null;
}

/**
 * Check if the currently authenticated user has a specific permission.
 * Super Admin (Developer) bypasses all permission checks and returns true.
 *
 * @param string $permissionSlug e.g. 'student.delete', 'report.income.dates'
 * @return bool
 */
function can(string $permissionSlug): bool
{
    if (isSuperAdmin()) {
        return true;
    }

    if (!isset($_SESSION['loginRole'])) {
        return false;
    }

    // Lazy load permissions into session if not yet cached
    if (!isset($_SESSION['user_permissions']) || !is_array($_SESSION['user_permissions'])) {
        $roleId = (int)$_SESSION['loginRole'];
        $_SESSION['user_permissions'] = \App\Models\Role::getPermissionSlugs($roleId);
    }

    return in_array($permissionSlug, $_SESSION['user_permissions'], true);
}

/**
 * Check if the authenticated user has any of the given permissions.
 *
 * @param array $permissionSlugs
 * @return bool
 */
function canAny(array $permissionSlugs): bool
{
    if (isSuperAdmin()) {
        return true;
    }
    foreach ($permissionSlugs as $slug) {
        if (can($slug)) {
            return true;
        }
    }
    return false;
}

/**
 * Check if the authenticated user has a given role slug or role ID.
 *
 * @param string|int $role
 * @return bool
 */
function hasRole($role): bool
{
    if (!isset($_SESSION['loginRole'])) {
        return false;
    }
    if (is_numeric($role)) {
        return (int)$_SESSION['loginRole'] === (int)$role;
    }
    $roleSlug = $_SESSION['loginRoleSlug'] ?? null;
    if (!$roleSlug) {
        $roleObj = \App\Models\Role::find((int)$_SESSION['loginRole']);
        $roleSlug = $roleObj ? $roleObj->slug : '';
        $_SESSION['loginRoleSlug'] = $roleSlug;
    }
    return $roleSlug === $role;
}

/**
 * Guard a page by checking permission. Aborts with error if unauthorized.
 *
 * @param string $permissionSlug
 * @param string $redirectUrl Optional redirect
 */
function require_permission(string $permissionSlug, string $redirectUrl = 'index.php'): void
{
    if (!can($permissionSlug)) {
        if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(403);
            echo json_encode([
                'success' => false,
                'error' => 'Unauthorized: You do not have permission to perform this action.'
            ]);
            exit;
        }

        echo "<script>alert('Unauthorized: You do not have permission to access this page.'); window.location.href='{$redirectUrl}';</script>";
        exit;
    }
}

/**
 * Check if the user has access across all cities (Punjab-wide) or is restricted to own city.
 * Super Admin always has full access.
 *
 * @return bool
 */
function canAccessAllCities(): bool
{
    return isSuperAdmin() || can('system.all_cities.view');
}

function getUserID()
{
    return $_SESSION['loginUserID'] ?? null;
}

function getCurrentSchoolID(): int
{
    if (isset($_SESSION['loginSchoolID']) && (int)$_SESSION['loginSchoolID'] > 0) {
        return (int)$_SESSION['loginSchoolID'];
    }
    $user = userByID(getUserID());
    if ($user && isset($user->idschool)) {
        $_SESSION['loginSchoolID'] = (int)$user->idschool;
        return (int)$user->idschool;
    }
    return 0;
}

function getCurrentCityID(): int
{
    if (isset($_SESSION['loginCityID']) && (int)$_SESSION['loginCityID'] > 0) {
        return (int)$_SESSION['loginCityID'];
    }
    $schoolID = getCurrentSchoolID();
    $school = schoolByID($schoolID);
    if ($school && isset($school->idcity)) {
        $_SESSION['loginCityID'] = (int)$school->idcity;
        return (int)$school->idcity;
    }
    return 0;
}

function userByID($userID)
{
    return \App\Models\User::find($userID);
}

function userByStaffID($staffID)
{
    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM users WHERE idstaff = :staffID");
    $stmt->execute([':staffID' => (int)$staffID]);
    $row = $stmt->fetch();
    return $row ? (int)$row->total : 0;
}

// School Functions
function schoolByID($schoolID)
{
    return \App\Models\School::find($schoolID);
}

function cityByID($cityID)
{
    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT * FROM cities WHERE id = :id");
    $stmt->execute([':id' => (int)$cityID]);
    $city = $stmt->fetch();
    return $city ?: null;
}

function feeByVoucherID($voucherID)
{
    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT * FROM fee_payments WHERE idvoucher = :id");
    $stmt->execute([':id' => (int)$voucherID]);
    $fee = $stmt->fetch();
    return $fee ?: null;
}

function studentByID($studentID)
{
    if (class_exists('\App\Models\Student') && method_exists('\App\Models\Student', 'find')) {
        return \App\Models\Student::find($studentID);
    }
    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT * FROM students WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => (int)$studentID]);
    $student = $stmt->fetch();
    return $student ?: null;
}

function studentCategoryByID($studentCategoryID)
{
    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT * FROM studentcategories WHERE id = :id");
    $stmt->execute([':id' => (int)$studentCategoryID]);
    $cat = $stmt->fetch();
    return $cat ?: null;
}

// Student Functions
function studentsByCNIC($CNIC)
{
    if (class_exists('\App\Models\Student') && method_exists('\App\Models\Student', 'findByCnic')) {
        return \App\Models\Student::findByCnic($CNIC);
    }
    
    if (function_exists('getPDO')) {
        $pdo = getPDO();
        $stmt = $pdo->prepare("SELECT * FROM students WHERE cnic = :cnic LIMIT 1");
        $stmt->execute([':cnic' => (string)$CNIC]);
        $student = $stmt->fetch();
        return $student ?: null;
    }

    global $con;
    if ($con) {
        $sql = "SELECT * FROM students WHERE cnic = ? LIMIT 1";
        $stmt = mysqli_prepare($con, $sql);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "s", $CNIC);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            $student = mysqli_fetch_object($res);
            mysqli_stmt_close($stmt);
            return $student ?: null;
        }
    }

    return null;
}

function findStudentByCNIC($CNIC)
{
    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM students WHERE cnic = :cnic");
    $stmt->execute([':cnic' => (string)$CNIC]);
    $row = $stmt->fetch();
    return $row ? (int)$row->total : 0;
}

function findAdmissionByStudentID($studentID)
{
    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM admissions WHERE idstudent = :studentID");
    $stmt->execute([':studentID' => (int)$studentID]);
    $row = $stmt->fetch();
    return $row ? (int)$row->total : 0;
}

function admissionByStudentID($studentID)
{
    if (class_exists('\App\Models\Admission') && method_exists('\App\Models\Admission', 'findByStudent')) {
        return \App\Models\Admission::findByStudent($studentID);
    }
    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT * FROM admissions WHERE idstudent = :id LIMIT 1");
    $stmt->execute([':id' => (int)$studentID]);
    $adm = $stmt->fetch();
    return $adm ?: null;
}

function findAdmissionByVoucherID($voucherID)
{
    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT * FROM admissions WHERE idvoucher = :voucherID");
    $stmt->execute([':voucherID' => (int)$voucherID]);
    $data = $stmt->fetch();
    return $data ?: null;
}

function feePaymentByVoucherID($voucherID)
{
    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT * FROM fee_payments WHERE idvoucher = :voucherID");
    $stmt->execute([':voucherID' => (int)$voucherID]);
    $data = $stmt->fetch();
    return $data ?: null;
}

function admissionByRegistration($Registration)
{
    if (class_exists('\App\Models\Admission') && method_exists('\App\Models\Admission', 'findByRegistration')) {
        return \App\Models\Admission::findByRegistration($Registration);
    }
    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT * FROM admissions WHERE registration = :reg LIMIT 1");
    $stmt->execute([':reg' => (string)$Registration]);
    $adm = $stmt->fetch();
    return $adm ?: null;
}

function bloodByID($ID)
{
    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT * FROM blood WHERE id = :id");
    $stmt->execute([':id' => (int)$ID]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function bankByID($ID)
{
    if (class_exists('\App\Models\Bank') && method_exists('\App\Models\Bank', 'find')) {
        return \App\Models\Bank::find($ID);
    }
    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT * FROM banks WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => (int)$ID]);
    $b = $stmt->fetch();
    return $b ?: null;
}

function expenseByID($expenseID)
{
    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT * FROM expenses WHERE id = :id");
    $stmt->execute([':id' => (int)$expenseID]);
    $expense = $stmt->fetch();
    return $expense ?: null;
}

function expenseTypeByID($expenseTypeID)
{
    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT * FROM expensetypes WHERE id = :id");
    $stmt->execute([':id' => (int)$expenseTypeID]);
    $type = $stmt->fetch();
    return $type ?: null;
}

function instructorBySchoolID($schoolID)
{
    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT * FROM staff WHERE idschool = :schoolID");
    $stmt->execute([':schoolID' => (int)$schoolID]);
    $instructor = $stmt->fetch();
    return $instructor ?: null;
}

function admissionByID($admissionID)
{
    return \App\Models\Admission::find($admissionID);
}

function courseByID($courseID)
{
    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT * FROM courses WHERE id = :id");
    $stmt->execute([':id' => (int)$courseID]);
    $course = $stmt->fetch();
    return $course ?: null;
}

function getCityCourseFee($cityID, $courseID)
{
    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT course_fee FROM city_course_fees WHERE idcity = :cityID AND idcourse = :courseID AND status = 1 LIMIT 1");
    $stmt->execute([
        ':cityID'   => (int)$cityID,
        ':courseID' => (int)$courseID,
    ]);
    $row = $stmt->fetch();
    if ($row && isset($row->course_fee)) {
        return (int)$row->course_fee;
    }
    $course = courseByID($courseID);
    return $course ? (int)$course->fee : 0;
}

function getSchoolCourseFee($schoolID, $courseID)
{
    $school = schoolByID($schoolID);
    if (!$school) return 0;
    return getCityCourseFee($school->idcity, $courseID);
}

function userTypesByID($ID)
{
    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT * FROM usertypes WHERE id = :id");
    $stmt->execute([':id' => (int)$ID]);
    $type = $stmt->fetch();
    return $type ?: null;
}

function staffByID($staffID)
{
    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT * FROM staff WHERE id = :id");
    $stmt->execute([':id' => (int)$staffID]);
    $staff = $stmt->fetch();
    return $staff ?: null;
}

function typeStaffByID($typeStaffID)
{
    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT * FROM typestaff WHERE id = :id");
    $stmt->execute([':id' => (int)$typeStaffID]);
    $type = $stmt->fetch();
    return $type ?: null;
}

function voucherByID($voucherID)
{
    return \App\Models\Voucher::find($voucherID);
}

function voucherByNo($voucherNo)
{
    return \App\Models\Voucher::findByNo($voucherNo);
}

function voucherByStudentID($studentID)
{
    return \App\Models\Voucher::findByStudent($studentID);
}

function feePaymentByID($ID)
{
    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT * FROM fee_payments WHERE id = :id");
    $stmt->execute([':id' => (int)$ID]);
    $payment = $stmt->fetch();
    return $payment ?: null;
}

function genderByID($genderID)
{
    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT * FROM gender WHERE id = :id");
    $stmt->execute([':id' => (int)$genderID]);
    $gender = $stmt->fetch();
    return $gender ?: false;
}

function schoolsList($defaultId = null, $condition = "WHERE status = 1 AND id != 1")
{
    $pdo = getPDO();
    $query = "SELECT * FROM schools " . $condition;
    try {
        $stmt = $pdo->query($query);
        $options = "";
        while ($data = $stmt->fetch()) {
            $selected = ($data->id == $defaultId) ? "selected" : "";
            $options .= "<option value='" . e($data->id) . "' $selected>" . e($data->location) . "</option>";
        }
        return $options;
    } catch (\PDOException $e) {
        return "<option>Error fetching schools</option>";
    }
}

function studentCategoryList()
{
    $pdo = getPDO();
    $stmt = $pdo->query("SELECT * FROM studentcategories");
    return $stmt->fetchAll();
}

function expenseTypeList($defaultId = null, $condition = "WHERE status = 1")
{
    $pdo = getPDO();
    $query = "SELECT * FROM expensetypes " . $condition;
    try {
        $stmt = $pdo->query($query);
        $options = "";
        while ($data = $stmt->fetch()) {
            $selected = ($data->id == $defaultId) ? "selected" : "";
            $options .= "<option value='" . e($data->id) . "' $selected>" . e($data->type) . "</option>";
        }
        return $options;
    } catch (\PDOException $e) {
        return "<option>Error fetching Expense Types</option>";
    }
}

function staffList($defaultId = null, $condition = "WHERE idtypestaff != 1")
{
    $pdo = getPDO();
    $query = "SELECT * FROM staff " . $condition;
    try {
        $stmt = $pdo->query($query);
        $options = "";
        while ($data = $stmt->fetch()) {
            $selected = ($data->id == $defaultId) ? "selected" : "";
            $options .= "<option value='" . e($data->id) . "' $selected>" . e($data->fullname) . "</option>";
        }
        return $options;
    } catch (\PDOException $e) {
        return "<option>Error fetching Staff</option>";
    }
}

function vehicleList($defaultId = null, $condition = "WHERE status = 1")
{
    $pdo = getPDO();
    $query = "SELECT * FROM vehicles " . $condition;
    try {
        $stmt = $pdo->query($query);
        $options = "";
        while ($data = $stmt->fetch()) {
            $selected = ($data->id == $defaultId) ? "selected" : "";
            $options .= "<option value='" . e($data->id) . "' $selected>" . e($data->vehicleno) . " | " . e($data->vehicletype) . "</option>";
        }
        return $options;
    } catch (\PDOException $e) {
        return "<option>Error fetching Vehicles</option>";
    }
}

function password_generate($chars)
{
    $data = '1234567890ABCDEFGHIJKLMNOPQRSTUVWXYZabcefghijklmnopqrstuvwxyz';
    return substr(str_shuffle($data), 0, $chars);
}

function addStudent($Name, $Guardian, $DOB, $Gender, $CNIC, $Phone, $Email, $Address, $Blood, $Timegroup)
{
    $pdo = getPDO();
    $sql = "INSERT INTO students(fullname, fathername, dob, gender, cnic, phone, email, address, idblood, timegroup) 
            VALUES(:name, :guardian, :dob, :gender, :cnic, :phone, :email, :address, :blood, :timegroup)";
    $stmt = $pdo->prepare($sql);
    $result = $stmt->execute([
        ':name'      => $Name,
        ':guardian'  => $Guardian,
        ':dob'       => $DOB,
        ':gender'    => $Gender,
        ':cnic'      => $CNIC,
        ':phone'     => $Phone,
        ':email'     => $Email,
        ':address'   => $Address,
        ':blood'     => $Blood,
        ':timegroup' => $Timegroup,
    ]);
    return $result ? (int)$pdo->lastInsertId() : false;
}

function addStudentWithNull($Name, $Guardian, $Gender, $CNIC)
{
    $pdo = getPDO();
    $sql = "INSERT INTO students(fullname, fathername, gender, cnic) VALUES(:name, :guardian, :gender, :cnic)";
    $stmt = $pdo->prepare($sql);
    $result = $stmt->execute([
        ':name'     => $Name,
        ':guardian' => $Guardian,
        ':gender'   => $Gender,
        ':cnic'     => $CNIC,
    ]);
    return $result ? (int)$pdo->lastInsertId() : false;
}

function addVoucher($voucherNumber, $admissionFee, $prospectusFee, $pickndrop, $Total, $Discount, $discountBy, $Remarks, $grandTotal, $studentID, $studentCategoryID, $courseID, $schoolID, $userID, $Status)
{
    $pdo = getPDO();
    $sql = "INSERT INTO vouchers(vouchernumber, admission, prospectus, pickndrop, total, discount, discountby, remarks, grand_total, idstudent, idstudentcategory, idcourse, idschool, iduser, status) 
            VALUES(:vouchernumber, :admission, :prospectus, :pickndrop, :total, :discount, :discountby, :remarks, :grand_total, :idstudent, :idstudentcategory, :idcourse, :idschool, :iduser, :status)";
    $stmt = $pdo->prepare($sql);
    $result = $stmt->execute([
        ':vouchernumber'     => $voucherNumber,
        ':admission'         => (int)$admissionFee,
        ':prospectus'        => (int)$prospectusFee,
        ':pickndrop'         => (int)$pickndrop,
        ':total'             => (int)$Total,
        ':discount'          => (int)$Discount,
        ':discountby'        => $discountBy,
        ':remarks'           => $Remarks,
        ':grand_total'       => (int)$grandTotal,
        ':idstudent'         => (int)$studentID,
        ':idstudentcategory' => (int)$studentCategoryID,
        ':idcourse'          => (int)$courseID,
        ':idschool'          => (int)$schoolID,
        ':iduser'            => (int)$userID,
        ':status'            => (int)$Status,
    ]);
    return $result ? (int)$pdo->lastInsertId() : false;
}

function addDuplicateVoucher($voucherNumber, $admissionFee, $prospectusFee, $pickDropFee, $Total, $Discount, $grandTotal, $studentID)
{
    $pdo = getPDO();
    $sql = "INSERT INTO vouchers(vouchernumber, admission, prospectus, pickndrop, total, discount, grand_total, idstudents_copy) 
            VALUES(:vouchernumber, :admission, :prospectus, :pickndrop, :total, :discount, :grand_total, :idstudent)";
    $stmt = $pdo->prepare($sql);
    return $stmt->execute([
        ':vouchernumber' => $voucherNumber,
        ':admission'     => (int)$admissionFee,
        ':prospectus'    => (int)$prospectusFee,
        ':pickndrop'     => (int)$pickDropFee,
        ':total'         => (int)$Total,
        ':discount'      => (int)$Discount,
        ':grand_total'   => (int)$grandTotal,
        ':idstudent'     => (int)$studentID,
    ]);
}

function newAdmission($Registration, $PicknDrop, $studentID, $courseID, $voucherID, $feePaymentID, $schoolID, $userID, $admissionDate)
{
    $pdo = getPDO();
    $sql = "INSERT INTO admissions(registration, pickndrop, idstudent, idcourse, idvoucher, idfee_payment, idschool, iduser, admission_date) 
            VALUES(:registration, :pickndrop, :idstudent, :idcourse, :idvoucher, :idfee_payment, :idschool, :iduser, :admission_date)";
    $stmt = $pdo->prepare($sql);
    $result = $stmt->execute([
        ':registration'   => $Registration,
        ':pickndrop'      => $PicknDrop,
        ':idstudent'      => (int)$studentID,
        ':idcourse'       => (int)$courseID,
        ':idvoucher'      => (int)$voucherID,
        ':idfee_payment'  => (int)$feePaymentID,
        ':idschool'       => (int)$schoolID,
        ':iduser'         => (int)$userID,
        ':admission_date' => $admissionDate,
    ]);
    return $result ? (int)$pdo->lastInsertId() : false;
}

function newFeePayment($voucherID, $studentID, $schoolID, $bankID, $paidDate, $userID)
{
    $pdo = getPDO();
    $sql = "INSERT INTO fee_payments(idvoucher, idstudent, idschool, idbank, paid_date, iduser) 
            VALUES(:idvoucher, :idstudent, :idschool, :idbank, :paid_date, :iduser)";
    $stmt = $pdo->prepare($sql);
    $result = $stmt->execute([
        ':idvoucher'  => (int)$voucherID,
        ':idstudent'  => (int)$studentID,
        ':idschool'   => (int)$schoolID,
        ':idbank'     => (int)$bankID,
        ':paid_date'  => $paidDate,
        ':iduser'     => (int)$userID,
    ]);
    return $result ? (int)$pdo->lastInsertId() : false;
}

function updateStudentDetails($studentID, $Email, $DOB, $Address, $Phone, $Group, $Blood)
{
    $pdo = getPDO();
    $sql = "UPDATE students SET email = :email, dob = :dob, address = :address, phone = :phone, timegroup = :group, idblood = :blood WHERE id = :id";
    $stmt = $pdo->prepare($sql);
    return $stmt->execute([
        ':email'   => $Email,
        ':dob'     => $DOB,
        ':address' => $Address,
        ':phone'   => $Phone,
        ':group'   => $Group,
        ':blood'   => (int)$Blood,
        ':id'      => (int)$studentID,
    ]);
}

function updateVoucherStatusToPaid($voucherID)
{
    $pdo = getPDO();
    $sql = "UPDATE vouchers SET status = 1 WHERE id = :id";
    $stmt = $pdo->prepare($sql);
    return $stmt->execute([':id' => (int)$voucherID]);
}

function newAdmissionTest($idStudent, $idCourse, $startDate, $endDate, $totalFee, $paidFee, $pendingDues, $admissionDate, $Discount, $pickndrop, $idSchool, $Registration, $userID)
{
    $pdo = getPDO();
    $sql = "INSERT INTO admissions(idstudent, idcourse, startdate, enddate, totalfee, paidfee, pendingdues, admissiondate, discount, pickndrop, idschool, registration, admissionbyuserid) 
            VALUES(:idstudent, :idcourse, :startdate, :enddate, :totalfee, :paidfee, :pendingdues, :admissiondate, :discount, :pickndrop, :idschool, :registration, :userid)";
    $stmt = $pdo->prepare($sql);
    return $stmt->execute([
        ':idstudent'     => (int)$idStudent,
        ':idcourse'      => (int)$idCourse,
        ':startdate'     => $startDate,
        ':enddate'       => $endDate,
        ':totalfee'      => (int)$totalFee,
        ':paidfee'       => (int)$paidFee,
        ':pendingdues'   => (int)$pendingDues,
        ':admissiondate' => $admissionDate,
        ':discount'      => (int)$Discount,
        ':pickndrop'     => (int)$pickndrop,
        ':idschool'      => (int)$idSchool,
        ':registration'  => $Registration,
        ':userid'        => (int)$userID,
    ]);
}

function newExpense($idexpensetype, $idvehicle, $petrol_quantity, $idstaff, $amount, $description, $payment_method, $check_no, $issue_to, $status, $idschool, $idusers, $date)
{
    $pdo = getPDO();
    $sql = "INSERT INTO expenses(idexpensetype, idvehicle, petrol_quantity, idstaff, amount, description, payment_method, check_no, issue_to, status, idschool, idusers, date) 
            VALUES(:idexpensetype, :idvehicle, :petrol_quantity, :idstaff, :amount, :description, :payment_method, :check_no, :issue_to, :status, :idschool, :idusers, :date)";
    $stmt = $pdo->prepare($sql);
    return $stmt->execute([
        ':idexpensetype'   => (int)$idexpensetype,
        ':idvehicle'       => !empty($idvehicle) ? (int)$idvehicle : null,
        ':petrol_quantity' => !empty($petrol_quantity) ? (float)$petrol_quantity : null,
        ':idstaff'         => !empty($idstaff) ? (int)$idstaff : null,
        ':amount'          => (float)$amount,
        ':description'     => (string)$description,
        ':payment_method'  => (string)$payment_method,
        ':check_no'        => (string)$check_no,
        ':issue_to'        => (string)$issue_to,
        ':status'          => (int)$status,
        ':idschool'        => (int)$idschool,
        ':idusers'         => (int)$idusers,
        ':date'            => (string)$date,
    ]);
}

function insertData($tableName, $Data = array())
{
    $pdo = getPDO();
    if (empty($Data) || !preg_match('/^[a-zA-Z0-9_]+$/', $tableName)) return false;
    
    $columns = array_keys($Data);
    $sanitizedColumns = array_map(function($col) {
        return '`' . preg_replace('/[^a-zA-Z0-9_]/', '', $col) . '`';
    }, $columns);

    $columnString = implode(',', $sanitizedColumns);
    $placeholders = implode(',', array_map(function($col) {
        return ':' . preg_replace('/[^a-zA-Z0-9_]/', '', $col);
    }, $columns));

    $sql = "INSERT INTO `{$tableName}` ({$columnString}) VALUES ({$placeholders})";
    
    try {
        $stmt = $pdo->prepare($sql);
        $params = [];
        foreach ($Data as $col => $val) {
            $cleanKey = ':' . preg_replace('/[^a-zA-Z0-9_]/', '', $col);
            $params[$cleanKey] = $val;
        }
        return $stmt->execute($params);
    } catch (\PDOException $e) {
        error_log("insertData error: " . $e->getMessage());
        return false;
    }
}

function newPetrolExpense($Type, $slipNo, $Quantity, $salePrice, $Amount, $Date, $Description, $schoolID, $userID)
{
    $pdo = getPDO();
    $sql = "INSERT INTO expensepetrol(type, slipno, quantity, saleprice, amount, date, description, idschool, idusers) 
            VALUES(:type, :slipno, :quantity, :saleprice, :amount, :date, :description, :idschool, :idusers)";
    $stmt = $pdo->prepare($sql);
    return $stmt->execute([
        ':type'        => $Type,
        ':slipno'      => $slipNo,
        ':quantity'    => (float)$Quantity,
        ':saleprice'   => (float)$salePrice,
        ':amount'      => (float)$Amount,
        ':date'        => $Date,
        ':description' => $Description,
        ':idschool'    => (int)$schoolID,
        ':idusers'     => (int)$userID,
    ]);
}

function deleteUser($userID)
{
    $pdo = getPDO();
    $stmt = $pdo->prepare("DELETE FROM users WHERE id = :id");
    return $stmt->execute([':id' => (int)$userID]);
}

function currentMonthAdmissions($male = null, $female = null, $transgender = null)
{
    $pdo = getPDO();
    $userID = $_SESSION['loginUserID'] ?? 0;
    $User = userByID($userID);
    $userSchoolID = $User ? $User->idschool : 0;
    $currentMonth = date("m");
    $currentYear  = date('Y');

    $params = [
        ':month' => $currentMonth,
        ':year'  => $currentYear,
    ];

    if (isAdmin()) {
        $sql = "SELECT COUNT(admissions.id) as total
                FROM admissions
                INNER JOIN students ON admissions.idstudent = students.id
                WHERE MONTH(admissions.created_at) = :month
                AND YEAR(admissions.created_at) = :year";
    } else {
        $sql = "SELECT COUNT(admissions.id) as total
                FROM admissions
                INNER JOIN students ON admissions.idstudent = students.id
                WHERE MONTH(admissions.created_at) = :month
                AND YEAR(admissions.created_at) = :year
                AND admissions.idschool = :schoolID";
        $params[':schoolID'] = (int)$userSchoolID;
    }

    if ($male !== null || $female !== null || $transgender !== null) {
        $conditions = [];
        if ($male !== null) $conditions[] = "students.gender = 1";
        if ($female !== null) $conditions[] = "students.gender = 2";
        if ($transgender !== null) $conditions[] = "students.gender = 3";
        $sql .= " AND (" . implode(" OR ", $conditions) . ")";
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    return $row ? (int)$row->total : 0;
}

function totalAdmissions($active = null, $currentMonth = null, $currentYear = null, $schoolID = null, ?int $cityID = null)
{
    $pdo = getPDO();
    $userSchoolID = getCurrentSchoolID();
    $userCityID   = getCurrentCityID();

    $sql = "SELECT COUNT(admissions.id) as total
            FROM admissions
            INNER JOIN students ON admissions.idstudent = students.id";

    $conditions = [];
    $params = [];

    // Data Isolation Scoping
    if ($schoolID !== null && (int)$schoolID > 0) {
        $conditions[] = "admissions.idschool = :schoolID";
        $params[':schoolID'] = (int)$schoolID;
    } elseif ($cityID !== null && (int)$cityID > 0) {
        $sql .= " INNER JOIN schools sc ON admissions.idschool = sc.id";
        $conditions[] = "sc.idcity = :cityID";
        $params[':cityID'] = (int)$cityID;
    } elseif (canAccessAllCities()) {
        // Super Admin: Punjab-wide global access
    } elseif (isCityAdmin()) {
        // City Admin: All schools in assigned city
        $sql .= " INNER JOIN schools sc ON admissions.idschool = sc.id";
        $conditions[] = "sc.idcity = :cityID";
        $params[':cityID'] = (int)$userCityID;
    } else {
        // Incharge & DEO: Strictly assigned school
        $conditions[] = "admissions.idschool = :schoolID";
        $params[':schoolID'] = (int)$userSchoolID;
    }

    if ($active !== null) {
        $conditions[] = "admissions.status = :active";
        $params[':active'] = (int)$active;
    }

    if ($currentMonth !== null) {
        $conditions[] = "MONTH(admissions.admission_date) = :currentMonth";
        $params[':currentMonth'] = (int)$currentMonth;
    }

    if ($currentYear !== null) {
        $conditions[] = "YEAR(admissions.admission_date) = :currentYear";
        $params[':currentYear'] = (int)$currentYear;
    }

    if (!empty($conditions)) {
        $sql .= " WHERE " . implode(" AND ", $conditions);
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    return $row ? (int)$row->total : 0;
}

/**
 * Count total student enrollments (vouchers generated), with fallback to admissions.
 *
 * @param int|null $currentMonth
 * @param int|null $currentYear
 * @param int|null $schoolID
 * @param int|null $cityID
 * @return int
 */
function totalEnrollments(?int $currentMonth = null, ?int $currentYear = null, ?int $schoolID = null, ?int $cityID = null): int
{
    $pdo = getPDO();
    $userSchoolID = getCurrentSchoolID();
    $userCityID   = getCurrentCityID();

    $sql = "SELECT COUNT(v.id) as total FROM vouchers v";
    $conditions = [];
    $params = [];

    // Data Isolation Scoping
    if ($schoolID !== null && (int)$schoolID > 0) {
        $conditions[] = "v.idschool = :schoolID";
        $params[':schoolID'] = (int)$schoolID;
    } elseif ($cityID !== null && (int)$cityID > 0) {
        $sql .= " INNER JOIN schools sc ON v.idschool = sc.id";
        $conditions[] = "sc.idcity = :cityID";
        $params[':cityID'] = (int)$cityID;
    } elseif (canAccessAllCities()) {
        // Super Admin: Punjab-wide
    } elseif (isCityAdmin()) {
        // City Admin: All schools in assigned city
        $sql .= " INNER JOIN schools sc ON v.idschool = sc.id";
        $conditions[] = "sc.idcity = :cityID";
        $params[':cityID'] = (int)$userCityID;
    } else {
        // Incharge & DEO: Strictly assigned school
        $conditions[] = "v.idschool = :schoolID";
        $params[':schoolID'] = (int)$userSchoolID;
    }

    if ($currentMonth !== null) {
        $conditions[] = "MONTH(v.created_at) = :currentMonth";
        $params[':currentMonth'] = (int)$currentMonth;
    }

    if ($currentYear !== null) {
        $conditions[] = "YEAR(v.created_at) = :currentYear";
        $params[':currentYear'] = (int)$currentYear;
    }

    if (!empty($conditions)) {
        $sql .= " WHERE " . implode(" AND ", $conditions);
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $count = (int)($stmt->fetch()->total ?? 0);

    // Fallback to admissions if vouchers count is 0 (for legacy databases)
    if ($count === 0) {
        $count = totalAdmissions(null, $currentMonth, $currentYear, $schoolID, $cityID);
    }

    return $count;
}

function totalIncome($con = null, $studentCategory = null, $currentMonth = null, $currentYear = null, $schoolID = null, ?int $cityID = null)
{
    $pdo = getPDO();
    $userSchoolID = getCurrentSchoolID();
    $userCityID   = getCurrentCityID();

    $sql = "SELECT SUM(IFNULL(v.grand_total, 0)) AS totalIncome
            FROM vouchers v
            LEFT JOIN admissions ad ON ad.idvoucher = v.id";

    $conditions = ["v.status = 1"];
    $params = [];

    // Data Isolation Scoping
    if ($schoolID !== null && (int)$schoolID > 0) {
        $conditions[] = "v.idschool = :schoolID";
        $params[':schoolID'] = (int)$schoolID;
    } elseif ($cityID !== null && (int)$cityID > 0) {
        $sql .= " JOIN schools sc ON v.idschool = sc.id";
        $conditions[] = "sc.idcity = :cityID";
        $params[':cityID'] = (int)$cityID;
    } elseif (canAccessAllCities()) {
        // Super Admin: Punjab-wide
    } elseif (isCityAdmin()) {
        // City Admin: All schools in assigned city
        $sql .= " JOIN schools sc ON v.idschool = sc.id";
        $conditions[] = "sc.idcity = :cityID";
        $params[':cityID'] = (int)$userCityID;
    } else {
        // Incharge & DEO: Strictly assigned school
        $conditions[] = "v.idschool = :schoolID";
        $params[':schoolID'] = (int)$userSchoolID;
    }

    if ($studentCategory !== null && (int)$studentCategory > 0) {
        $conditions[] = "v.idstudentcategory = :studentCategory";
        $params[':studentCategory'] = (int)$studentCategory;
    }
    if ($currentMonth !== null) {
        $conditions[] = "MONTH(IF(ad.admission_date > '1970-01-01', ad.admission_date, v.created_at)) = :currentMonth";
        $params[':currentMonth'] = (int)$currentMonth;
    }
    if ($currentYear !== null) {
        $conditions[] = "YEAR(IF(ad.admission_date > '1970-01-01', ad.admission_date, v.created_at)) = :currentYear";
        $params[':currentYear'] = (int)$currentYear;
    }

    $sql .= " WHERE " . implode(" AND ", $conditions);

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    return $row ? (float)$row->totalIncome : 0;
}

function totalExpenses($con = null, $category = null, $currentMonth = null, $currentYear = null, $schoolID = null, ?int $cityID = null)
{
    $pdo = getPDO();
    $userSchoolID = getCurrentSchoolID();
    $userCityID   = getCurrentCityID();

    $sql = "SELECT SUM(ex.amount) AS totalExpenses FROM expenses ex";
    $conditions = ["ex.status = 1"];
    $params = [];

    // Data Isolation Scoping
    if ($schoolID !== null && (int)$schoolID > 0) {
        $conditions[] = "ex.idschool = :schoolID";
        $params[':schoolID'] = (int)$schoolID;
    } elseif ($cityID !== null && (int)$cityID > 0) {
        $sql .= " JOIN schools sc ON ex.idschool = sc.id";
        $conditions[] = "sc.idcity = :cityID";
        $params[':cityID'] = (int)$cityID;
    } elseif (canAccessAllCities()) {
        // Super Admin: Punjab-wide
    } elseif (isCityAdmin()) {
        // City Admin: All schools in assigned city
        $sql .= " JOIN schools sc ON ex.idschool = sc.id";
        $conditions[] = "sc.idcity = :cityID";
        $params[':cityID'] = (int)$userCityID;
    } else {
        // Incharge & DEO: Strictly assigned school
        $conditions[] = "ex.idschool = :schoolID";
        $params[':schoolID'] = (int)$userSchoolID;
    }

    if ($category !== null && (int)$category > 0) {
        $conditions[] = "ex.idexpensetype = :category";
        $params[':category'] = (int)$category;
    }

    if ($currentMonth !== null) {
        $conditions[] = "MONTH(ex.date) = :currentMonth";
        $params[':currentMonth'] = (int)$currentMonth;
    }

    if ($currentYear !== null) {
        $conditions[] = "YEAR(ex.date) = :currentYear";
        $params[':currentYear'] = (int)$currentYear;
    }

    $sql .= " WHERE " . implode(" AND ", $conditions);

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    return $row ? (float)$row->totalExpenses : 0;
}

/**
 * Fetch role-tailored high-level overview metrics in scope.
 *
 * @param int|null $cityID Optional city-level scope
 * @param int|null $schoolID Optional school-level scope
 * @return array
 */
function getDashboardOverviewStats(?int $cityID = null, ?int $schoolID = null): array
{
    $m = (int)date('m');
    $y = (int)date('Y');

    // Auto-resolve scope if not explicitly passed
    if ($cityID === null && $schoolID === null) {
        if (!canAccessAllCities()) {
            if (isCityAdmin()) {
                $cityID = getCurrentCityID();
            } else {
                $schoolID = getCurrentSchoolID();
            }
        }
    }

    $totalStudents   = totalAdmissions(null, null, null, $schoolID, $cityID);
    $activeStudents  = totalAdmissions(0, null, null, $schoolID, $cityID);
    $passedStudents  = totalAdmissions(1, null, null, $schoolID, $cityID);
    $monthAdmissions = totalAdmissions(null, $m, $y, $schoolID, $cityID);
    $monthIncome     = totalIncome(null, null, $m, $y, $schoolID, $cityID);
    $monthExpenses   = totalExpenses(null, null, $m, $y, $schoolID, $cityID);
    $monthNet        = $monthIncome - $monthExpenses;

    return [
        'total_students'   => $totalStudents,
        'active_students'  => $activeStudents,
        'passed_students'  => $passedStudents,
        'month_admissions' => $monthAdmissions,
        'month_income'     => $monthIncome,
        'month_expenses'   => $monthExpenses,
        'month_net'        => $monthNet,
    ];
}

/**
 * Fetch operational front-desk metrics for Data Entry Operators.
 *
 * @param int $schoolID
 * @return array
 */
function getDeskKPIs(int $schoolID): array
{
    $pdo = getPDO();

    // 1. Today's Enrollments (Vouchers generated today)
    $stmtToday = $pdo->prepare("SELECT COUNT(*) FROM vouchers WHERE idschool = :schoolID AND DATE(created_at) = CURRENT_DATE()");
    $stmtToday->execute([':schoolID' => $schoolID]);
    $todayEnrollments = (int)$stmtToday->fetchColumn();

    // 2. Pending / Unpaid Vouchers
    $stmtPending = $pdo->prepare("SELECT COUNT(*) FROM vouchers WHERE idschool = :schoolID AND status = 0");
    $stmtPending->execute([':schoolID' => $schoolID]);
    $pendingVouchers = (int)$stmtPending->fetchColumn();

    // 3. Admissions finalized this month
    $stmtMonth = $pdo->prepare("SELECT COUNT(*) FROM admissions WHERE idschool = :schoolID AND MONTH(admission_date) = MONTH(CURRENT_DATE()) AND YEAR(admission_date) = YEAR(CURRENT_DATE())");
    $stmtMonth->execute([':schoolID' => $schoolID]);
    $monthAdmissions = (int)$stmtMonth->fetchColumn();

    // 4. Missing Photo Queue: Active admissions at this school without physical image file
    $stmtStudents = $pdo->prepare("
        SELECT s.cnic 
        FROM admissions a 
        JOIN students s ON a.idstudent = s.id 
        WHERE a.idschool = :schoolID AND a.status = 0
        ORDER BY a.id DESC LIMIT 100
    ");
    $stmtStudents->execute([':schoolID' => $schoolID]);
    $activeCnics = $stmtStudents->fetchAll(PDO::FETCH_COLUMN);

    $missingPhotosCount = 0;
    foreach ($activeCnics as $cnic) {
        $photoPath = __DIR__ . "/StudentImages/{$cnic}.jpg";
        if (!file_exists($photoPath)) {
            $missingPhotosCount++;
        }
    }

    return [
        'today_enrollments' => $todayEnrollments,
        'pending_vouchers'  => $pendingVouchers,
        'month_admissions'  => $monthAdmissions,
        'missing_photos'    => $missingPhotosCount,
    ];
}

/**
 * Fetch branch performance analytics matrix in a single performant query (eliminates N+1).
 *
 * @param int|null $cityID Optional filter by city
 * @return array
 */
function getBranchPerformanceMatrix(?int $cityID = null): array
{
    $pdo = getPDO();
    $sql = "
        SELECT 
            s.id as school_id,
            s.location as school_name,
            s.schoolcode,
            s.idcity,
            c.name as city_name,
            c.shortcode as city_shortcode,
            COUNT(DISTINCT CASE WHEN st.id IS NOT NULL THEN a.id END) as total_enrollments,
            COUNT(DISTINCT CASE WHEN a.status = 1 AND st.id IS NOT NULL THEN a.id END) as passed_students,
            COUNT(DISTINCT CASE WHEN a.status = 0 AND st.id IS NOT NULL THEN a.id END) as active_students,
            COALESCE(inc.m_income, 0) as month_income,
            COALESCE(exp.m_expense, 0) as month_expense
        FROM schools s
        LEFT JOIN cities c ON s.idcity = c.id
        LEFT JOIN admissions a ON s.id = a.idschool
        LEFT JOIN students st ON a.idstudent = st.id
        LEFT JOIN (
            SELECT ad.idschool, SUM(v.grand_total) as m_income
            FROM admissions ad
            JOIN vouchers v ON ad.idvoucher = v.id
            WHERE v.status = 1 
              AND MONTH(ad.admission_date) = MONTH(CURRENT_DATE()) 
              AND YEAR(ad.admission_date) = YEAR(CURRENT_DATE())
            GROUP BY ad.idschool
        ) inc ON s.id = inc.idschool
        LEFT JOIN (
            SELECT idschool, SUM(amount) as m_expense
            FROM expenses
            WHERE status = 1 
              AND MONTH(date) = MONTH(CURRENT_DATE()) 
              AND YEAR(date) = YEAR(CURRENT_DATE())
            GROUP BY idschool
        ) exp ON s.id = exp.idschool
        WHERE s.status = 1
    ";

    $params = [];
    if ($cityID !== null && $cityID > 0) {
        $sql .= " AND s.idcity = :cityID";
        $params[':cityID'] = $cityID;
    }

    $sql .= " GROUP BY s.id, s.location, s.schoolcode, s.idcity, c.name, c.shortcode, inc.m_income, exp.m_expense ORDER BY s.location ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_OBJ);
}

/**
 * Fetch city-level performance comparison across Punjab for Super Admin.
 *
 * @return array
 */
function getCityPerformanceMatrix(): array
{
    $pdo = getPDO();
    $sql = "
        SELECT 
            c.id as city_id,
            c.name as city_name,
            c.shortcode as city_code,
            COUNT(DISTINCT s.id) as total_schools,
            COUNT(DISTINCT CASE WHEN st.id IS NOT NULL THEN a.id END) as total_admissions,
            COUNT(DISTINCT CASE WHEN a.status = 1 AND st.id IS NOT NULL THEN a.id END) as passed_admissions,
            COALESCE(SUM(DISTINCT inc.m_income), 0) as month_income,
            COALESCE(SUM(DISTINCT exp.m_expense), 0) as month_expenses
        FROM cities c
        LEFT JOIN schools s ON c.id = s.idcity AND s.status = 1
        LEFT JOIN admissions a ON s.id = a.idschool
        LEFT JOIN students st ON a.idstudent = st.id
        LEFT JOIN (
            SELECT s2.idcity, SUM(v.grand_total) as m_income
            FROM admissions ad
            JOIN vouchers v ON ad.idvoucher = v.id
            JOIN schools s2 ON ad.idschool = s2.id
            WHERE v.status = 1 
              AND MONTH(ad.admission_date) = MONTH(CURRENT_DATE()) 
              AND YEAR(ad.admission_date) = YEAR(CURRENT_DATE())
            GROUP BY s2.idcity
        ) inc ON c.id = inc.idcity
        LEFT JOIN (
            SELECT s3.idcity, SUM(amount) as m_expense
            FROM expenses ex
            JOIN schools s3 ON ex.idschool = s3.id
            WHERE ex.status = 1 
              AND MONTH(ex.date) = MONTH(CURRENT_DATE()) 
              AND YEAR(ex.date) = YEAR(CURRENT_DATE())
            GROUP BY s3.idcity
        ) exp ON c.id = exp.idcity
        WHERE c.status = '1'
        GROUP BY c.id, c.name, c.shortcode
        ORDER BY total_admissions DESC
    ";

    return $pdo->query($sql)->fetchAll(PDO::FETCH_OBJ);
}

/**
 * Fetch recent admissions strictly scoped to the user's city/school permissions.
 *
 * @param int $limit
 * @return array
 */
function getRecentAdmissionsScoped(int $limit = 7): array
{
    $pdo = getPDO();
    $userSchoolID = getCurrentSchoolID();
    $userCityID   = getCurrentCityID();

    $sql = "
        SELECT 
            a.id,
            a.registration,
            s.fullname,
            s.cnic,
            c.coursename,
            a.status,
            a.admission_date,
            sch.location as school_name,
            city.name as city_name
        FROM admissions a
        JOIN students s ON a.idstudent = s.id
        JOIN courses c ON a.idcourse = c.id
        JOIN schools sch ON a.idschool = sch.id
        LEFT JOIN cities city ON sch.idcity = city.id
    ";

    $conditions = [];
    $params = [];

    if (canAccessAllCities()) {
        // Super Admin: sees all
    } elseif (isCityAdmin()) {
        // City Admin: strictly their city
        $conditions[] = "sch.idcity = :cityID";
        $params[':cityID'] = $userCityID;
    } else {
        // Incharge / DEO: strictly their school
        $conditions[] = "a.idschool = :schoolID";
        $params[':schoolID'] = $userSchoolID;
    }

    if (!empty($conditions)) {
        $sql .= " WHERE " . implode(" AND ", $conditions);
    }

    $sql .= " ORDER BY a.id DESC LIMIT :limit";

    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_OBJ);
}

/**
 * Fetch monthly trend analytics for chart visualization scoped to user role.
 *
 * @param int $monthsCount
 * @return array
 */
function getMonthlyTrendData(?int $cityID = null, ?int $schoolID = null, int $monthsCount = 7): array
{
    $months = [];
    $enrollmentData = [];
    $incomeData = [];
    $expenseData = [];

    // Auto-resolve scope if not explicitly passed
    if ($cityID === null && $schoolID === null) {
        if (!canAccessAllCities()) {
            if (isCityAdmin()) {
                $cityID = getCurrentCityID();
            } else {
                $schoolID = getCurrentSchoolID();
            }
        }
    }

    for ($i = $monthsCount - 1; $i >= 0; $i--) {
        $d = date('Y-m-01', strtotime("-$i months"));
        $m = (int)date('n', strtotime($d));
        $y = (int)date('Y', strtotime($d));

        $months[] = strtoupper(date('M Y', strtotime($d)));
        $enrollmentData[] = totalAdmissions(null, $m, $y, $schoolID, $cityID);
        $incomeData[]     = totalIncome(null, null, $m, $y, $schoolID, $cityID);
        $expenseData[]    = totalExpenses(null, null, $m, $y, $schoolID, $cityID);
    }

    return [
        'labels'      => $months,
        'enrollments' => $enrollmentData,
        'income'      => $incomeData,
        'expenses'    => $expenseData,
    ];
}

/**
 * Fetch vehicle petrol/fuel consumption metrics for a specific school.
 *
 * @param int $schoolID
 * @param int|null $month
 * @param int|null $year
 * @return array
 */
function getVehicleFuelConsumption(int $schoolID, ?int $month = null, ?int $year = null): array
{
    $pdo = getPDO();
    $m = $month ?? (int)date('m');
    $y = $year ?? (int)date('Y');

    $sql = "
        SELECT 
            ex.idvehicle,
            SUM(ex.petrol_quantity) as total_liters,
            SUM(ex.amount) as total_cost,
            COUNT(ex.id) as total_receipts
        FROM expenses ex
        WHERE ex.idschool = :schoolID 
          AND ex.idexpensetype = 1 
          AND ex.status = 1
          AND MONTH(ex.date) = :m
          AND YEAR(ex.date) = :y
        GROUP BY ex.idvehicle
        ORDER BY total_cost DESC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':schoolID' => $schoolID,
        ':m'        => $m,
        ':y'        => $y
    ]);
    return $stmt->fetchAll(PDO::FETCH_OBJ);
}

/**
 * Fetch latest security and audit events for Super Admin.
 *
 * @param int $limit
 * @return array
 */
function getRecentAuditEvents(int $limit = 6): array
{
    $pdo = getPDO();
    $sql = "
        SELECT 
            al.*,
            u.username
        FROM audit_logs al
        LEFT JOIN users u ON al.user_id = u.id
        ORDER BY al.id DESC LIMIT :limit
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_OBJ);
}

function studentCategories($defaultId = null, $condition = "WHERE status = 1")
{
    $pdo = getPDO();
    $query = "SELECT * FROM studentcategories " . $condition;
    try {
        $stmt = $pdo->query($query);
        $options = "";
        while ($data = $stmt->fetch()) {
            $selected = ($data->id == $defaultId) ? "selected" : "";
            $options .= "<option value='" . e($data->id) . "' $selected>" . e($data->name) . "</option>";
        }
        return $options;
    } catch (\PDOException $e) {
        return "<option>Error fetching student categories</option>";
    }
}

function authoritiesList($defaultId = null, $condition = "WHERE status = 1")
{
    $pdo = getPDO();
    $query = "SELECT * FROM authorities " . $condition;
    try {
        $stmt = $pdo->query($query);
        $options = "";
        while ($data = $stmt->fetch()) {
            $selected = ($data->id == $defaultId) ? "selected" : "";
            $options .= "<option value='" . e($data->id) . "' $selected>" . e($data->name) . "</option>";
        }
        return $options;
    } catch (\PDOException $e) {
        return "<option>Error fetching authorities</option>";
    }
}

function coursesList($defaultId = null, $condition = "WHERE status = 1")
{
    $pdo = getPDO();
    $query = "SELECT * FROM courses " . $condition;
    try {
        $stmt = $pdo->query($query);
        $options = "";
        while ($data = $stmt->fetch()) {
            $selected = ($data->id == $defaultId) ? "selected" : "";
            $options .= "<option value='" . e($data->id) . "' $selected>" . e($data->coursename) . ' - ' . e($data->duration) . "</option>";
        }
        return $options;
    } catch (\PDOException $e) {
        return "<option>Error fetching courses</option>";
    }
}

function schoolCounter($schoolID = null, $Year = null)
{
    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT total_admissions FROM school_counters WHERE idschool = :schoolID AND year = :Year");
    $stmt->execute([
        ':schoolID' => (int)$schoolID,
        ':Year'     => (int)$Year,
    ]);
    $row = $stmt->fetch();
    return $row ? (int)$row->total_admissions : 0;
}

function getBanksForUser() {
    $pdo = getPDO();
    if (isAdmin()) {
        $stmt = $pdo->query("SELECT * FROM banks ORDER BY bankname ASC");
        return $stmt->fetchAll();
    } else {
        $userID = $_SESSION['loginUserID'] ?? 0;
        $User = userByID($userID);
        $schoolID = $User ? $User->idschool : 0;
        $School = schoolByID($schoolID);
        $cityID = $School ? $School->idcity : 0;
        $stmt = $pdo->prepare("SELECT * FROM banks WHERE idcity = :cityID ORDER BY bankname ASC");
        $stmt->execute([':cityID' => (int)$cityID]);
        return $stmt->fetchAll();
    }
}

/**
 * Helper to check if current user has permission to modify vouchers.
 *
 * @return bool
 */
function canModifyVoucher(): bool
{
    return can('desk.voucher.modify');
}

/**
 * Check if the current user is authorized to modify a specific voucher object.
 * Enforces City Multi-Tenant Data Isolation.
 *
 * @param object|null $voucher
 * @return bool
 */
function canUserModifyVoucherObject($voucher): bool
{
    if (!$voucher) {
        return false;
    }
    if (canAccessAllCities()) {
        return true;
    }
    $vSchool = schoolByID($voucher->idschool);
    if (!$vSchool) {
        return false;
    }
    $userCityID = getCurrentCityID();
    return ((int)$vSchool->idcity === (int)$userCityID);
}

/**
 * Backwards compatibility alias for students_copyByID.
 */
function students_copyByID($studentID)
{
    return studentByID($studentID);
}

/**
 * Insert a candidate and generate an initial fee voucher record using PDO prepared statements.
 */
function addStudentCreateVoucher($schoolID, $CNIC, $Name, $fatherName, $Gender, $courseID, $pickndrop, $voucherNumber, $admissionFee, $prospectusFee, $pickDropFee, $Total, $Discount, $grandTotal)
{
    $pdo = getPDO();
    $sql1 = "INSERT INTO students(idschool, cnic, fullname, fathername, gender, idcourse, pickndrop) VALUES(:schoolID, :cnic, :name, :fatherName, :gender, :courseID, :pickndrop)";
    $stmt1 = $pdo->prepare($sql1);
    $res1 = $stmt1->execute([
        ':schoolID'   => (int)$schoolID,
        ':cnic'       => $CNIC,
        ':name'       => $Name,
        ':fatherName' => $fatherName,
        ':gender'     => $Gender,
        ':courseID'   => (int)$courseID,
        ':pickndrop'  => (int)$pickndrop,
    ]);
    if (!$res1) {
        return false;
    }
    $last_id = (int)$pdo->lastInsertId();

    $sql2 = "INSERT INTO vouchers(vouchernumber, admission, prospectus, pickndrop, total, discount, grand_total, idstudents_copy, idschool, idstudent, idcourse) 
             VALUES(:voucherNumber, :admissionFee, :prospectusFee, :pickndrop, :total, :discount, :grandTotal, :studentCopyId, :schoolID, :studentID, :courseID)";
    $stmt2 = $pdo->prepare($sql2);
    return $stmt2->execute([
        ':voucherNumber'  => $voucherNumber,
        ':admissionFee'   => (int)$admissionFee,
        ':prospectusFee'  => (int)$prospectusFee,
        ':pickndrop'      => (int)$pickndrop,
        ':total'          => (int)$Total,
        ':discount'       => (int)$Discount,
        ':grandTotal'     => (int)$grandTotal,
        ':studentCopyId'  => $last_id,
        ':schoolID'       => (int)$schoolID,
        ':studentID'      => $last_id,
        ':courseID'       => (int)$courseID,
    ]);
}
