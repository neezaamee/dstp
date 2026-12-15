<?php
session_start();
require_once('connection.php');
require_once('sessionSet.php');
require_once('Functions.php');

// Access Control: Super Admin or City Admin can create Incharge accounts
require_permission('user.create');
if (!isSuperAdmin() && !isCityAdmin()) {
    header("Location: index.php");
    exit;
}

$pageTitle = "Create Incharge User Account";
$pdo = getPDO();
$message = null;
$messageType = 'info';

if (isset($_GET['staffID'])) {
    $staffID = (int)$_GET['staffID'];
    $Staff = staffByID($staffID);

    if ($Staff) {
        $schoolID    = (int)$Staff->idschool;
        $School      = schoolByID($schoolID);
        $schoolCode  = $School ? $School->schoolcode : 'SCH';
        $city        = ($School && isset($School->idcity)) ? cityByID($School->idcity) : null;
        $cityCode    = $city ? $city->shortcode : 'CTY';

        // Multi-tenant City check: City Admin cannot create incharge for another city
        if (!isSuperAdmin()) {
            $userCityID = getCurrentCityID();
            $targetCityID = $School ? (int)$School->idcity : 0;
            if ($userCityID > 0 && $userCityID !== $targetCityID) {
                die("<script>alert('Unauthorized: You cannot manage schools outside your assigned city.'); window.location.href='Staff.php';</script>");
            }
        }

        // Username pattern: CityCode_SchoolCode_StaffID
        $userName = strtoupper("{$cityCode}_{$schoolCode}_{$staffID}");

        // Check if user account already exists for this staff member
        $chkStmt = $pdo->prepare("SELECT id FROM users WHERE idstaff = :staffID OR username = :username LIMIT 1");
        $chkStmt->execute([':staffID' => $staffID, ':username' => $userName]);
        $existing = $chkStmt->fetch();

        if ($existing) {
            $message = "A user account already exists for this staff member.";
            $messageType = 'warning';
        } else {
            $generatedPassword = password_generate(8);
            $hashedPassword = password_hash($generatedPassword, PASSWORD_DEFAULT);
            $inchargeRoleId = 3; // School Incharge

            $insStmt = $pdo->prepare("
                INSERT INTO users (username, password, idusertype, status, idschool, idstaff) 
                VALUES (:username, :password, :idusertype, 1, :idschool, :idstaff)
            ");
            $success = $insStmt->execute([
                ':username'   => $userName,
                ':password'   => $hashedPassword,
                ':idusertype' => $inchargeRoleId,
                ':idschool'   => $schoolID,
                ':idstaff'    => $staffID
            ]);

            if ($success) {
                $newUserId = (int)$pdo->lastInsertId();
                log_audit_event(
                    $_SESSION['loginUserID'] ?? 0,
                    'CREATE',
                    'users',
                    $newUserId,
                    "Created Incharge user account: {$userName} for staff ID: {$staffID}"
                );
                $message = "School Incharge account created successfully!<br><strong>Username:</strong> " . e($userName) . "<br><strong>Password:</strong> " . e($generatedPassword);
                $messageType = 'success';
            } else {
                $message = "Failed to create user account. Please try again.";
                $messageType = 'danger';
            }
        }
    } else {
        $message = "Staff member not found.";
        $messageType = 'danger';
    }
} else {
    header("Location: Staff.php");
    exit;
}
?>
<!DOCTYPE html>
<html>
<head>
    <?php include('Head.php'); ?>
</head>
<body class="hold-transition sidebar-mini layout-fixed">
<div class="wrapper">
    <!-- Navbar -->
    <?php include('topNav.php'); ?>
    <!-- Sidebar -->
    <?php include('sidebar.php'); ?>

    <div class="content-wrapper">
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h1 class="m-0 text-dark">Create School Incharge Account</h1>
                    </div>
                </div>
            </div>
        </div>

        <section class="content">
            <div class="container-fluid">
                <div class="row">
                    <div class="col-md-8 col-12">
                        <div class="card card-<?= $messageType === 'success' ? 'success' : 'primary'; ?>">
                            <div class="card-header">
                                <h3 class="card-title">Account Creation Result</h3>
                            </div>
                            <div class="card-body">
                                <div class="alert alert-<?= $messageType; ?>">
                                    <?= $message; ?>
                                </div>
                                <div class="mt-4">
                                    <a href="viewUsers.php" class="btn btn-primary"><i class="fas fa-users mr-1"></i>View All Users</a>
                                    <a href="Staff.php" class="btn btn-secondary ml-2"><i class="fas fa-arrow-left mr-1"></i>Back to Staff</a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>

    <?php include('footer.php'); ?>
</div>
<?php include('footerPlugins.php'); ?>
</body>
</html>
