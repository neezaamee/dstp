<?php
session_start();
require_once('connection.php');
require_once('sessionSet.php');
require_once('Functions.php');

require_permission('student.edit');

$userSchoolID = getCurrentSchoolID();
$userCityID   = getCurrentCityID();
$pdo = getPDO();
?>
<!DOCTYPE html>
<html>
<head>
    <?php include('Head.php'); ?>
</head>
<body class="hold-transition sidebar-mini layout-fixed">
    <div class="wrapper">
        <?php include('topNav.php') ?>
        <?php include('sidebar.php') ?>
        
        <div class="content-wrapper">
            <div class="content-header">
                <div class="container-fluid">
                    <div class="row mb-2">
                        <div class="col-sm-6"><h1 class="m-0 text-dark">Modify Student Details</h1></div>
                    </div>
                </div>
            </div>

            <section class="content">
                <div class="container-fluid">
                    <div class="row">
                        <div class="col-12">
                            <div class="card card-primary">
                                <div class="card-header"><h3 class="card-title">Student Modification Form</h3></div>
                                <div class="card-body">
                                <?php
                                if (isset($_POST['update_student'])) {
                                    if (!isset($_POST['csrf']) || !verify_csrf_token($_POST['csrf'])) {
                                        die("<div class='alert alert-danger'>Security Error: Invalid or missing CSRF token.</div>");
                                    }

                                    $studentID    = (int)($_POST['idstudent'] ?? 0);
                                    $fullName     = trim($_POST['fullname'] ?? '');
                                    $guardianName = trim($_POST['fathername'] ?? '');
                                    $DOB          = trim($_POST['dob'] ?? '');
                                    $CNIC         = trim($_POST['cnic'] ?? '');
                                    $Gender       = (int)($_POST['gender'] ?? 1);
                                    $Phone        = trim($_POST['phone'] ?? '');
                                    $Email        = trim($_POST['email'] ?? '');
                                    $Blood        = (int)($_POST['bloodgroup'] ?? 1);
                                    $Time         = trim($_POST['time'] ?? 'Morning');
                                    $Address      = trim($_POST['address'] ?? '');

                                    $sql = "UPDATE students SET fullname = :fullname, fathername = :fathername, dob = :dob, cnic = :cnic, gender = :gender, phone = :phone, email = :email, idblood = :idblood, timegroup = :timegroup, address = :address WHERE id = :id";
                                    $stmt = $pdo->prepare($sql);
                                    $res = $stmt->execute([
                                        ':fullname'   => $fullName,
                                        ':fathername' => $guardianName,
                                        ':dob'        => $DOB,
                                        ':cnic'       => $CNIC,
                                        ':gender'     => $Gender,
                                        ':phone'      => $Phone,
                                        ':email'      => $Email,
                                        ':idblood'    => $Blood,
                                        ':timegroup'  => $Time,
                                        ':address'    => $Address,
                                        ':id'         => $studentID,
                                    ]);
                                    
                                    if ($res) {
                                        log_audit_event($_SESSION['loginUserID'] ?? 0, 'UPDATE', 'students', $studentID, "Updated student details for $fullName ($CNIC)");
                                        echo "<div class='alert alert-success'>Student details updated successfully.</div>";
                                    } else {
                                        echo "<div class='alert alert-danger'>Error updating student details.</div>";
                                    }
                                    echo "<script>setTimeout(function(){ window.location.href='editStudent.php'; }, 2000);</script>";

                                } elseif (isset($_POST['fetch_student']) || isset($_GET['admissionID'])) {
                                    if (isset($_POST['fetch_student'])) {
                                        if (!isset($_POST['csrf']) || !verify_csrf_token($_POST['csrf'])) {
                                            die("<div class='alert alert-danger'>Security Error: Invalid or missing CSRF token.</div>");
                                        }
                                        $Registration = trim($_POST['registration'] ?? '');
                                        $Admission = admissionByRegistration($Registration);
                                    } else {
                                        $admID = (int)($_GET['admissionID'] ?? 0);
                                        $Admission = admissionByID($admID);
                                        $Registration = $Admission ? $Admission->registration : '';
                                    }
                                    
                                    if ($Admission) {
                                        $admSchool = schoolByID($Admission->idschool);
                                        $admCityID = $admSchool ? (int)($admSchool->idcity ?? 0) : 0;

                                        if (!isAdmin() && $admCityID !== $userCityID) {
                                            echo "<div class='alert alert-danger'>Access Denied: Student belongs to another city.</div>";
                                            echo "<a href='editStudent.php' class='btn btn-link'>Try Again</a>";
                                        } else {
                                            $studentID = (int)$Admission->idstudent;
                                            $Student = studentByID($studentID);
                                            ?>
                                            <form role="form" method="post" action="editStudent.php">
                                                <input type="hidden" name="csrf" value="<?php echo generate_csrf_token(); ?>">
                                                <input type="hidden" name="idstudent" value="<?php echo e($studentID); ?>">
                                                <div class="form-row">
                                                    <div class="form-group col-md-6"><label>Registration #</label><input type="text" class="form-control" name="registration" value="<?php echo e($Registration);?>" readonly></div>
                                                    <div class="form-group col-md-6"><label>Admission Date</label><input type="text" class="form-control" value="<?php echo e($Admission->created_at); ?>" readonly></div>
                                                </div>
                                                <div class="form-row">
                                                    <div class="form-group col-md-6"><label>Full Name</label><input type="text" class="form-control" name="fullname" value="<?php echo e($Student ? $Student->fullname : ''); ?>" required></div>
                                                    <div class="form-group col-md-6"><label>Guardian Name</label><input type="text" class="form-control" name="fathername" value="<?php echo e($Student ? $Student->fathername : ''); ?>" required></div>
                                                </div>
                                                <div class="form-row">
                                                    <div class="form-group col-md-6"><label>DOB (Current: <?php echo e($Student ? $Student->dob : ''); ?>)</label><input type="date" class="form-control" name="dob" value="<?php echo e($Student ? $Student->dob : ''); ?>" required></div>
                                                    <div class="form-group col-md-6"><label>CNIC</label><input type="text" class="form-control" name="cnic" value="<?php echo e($Student ? $Student->cnic : ''); ?>" required></div>
                                                </div>
                                                <div class="form-row">
                                                    <div class="form-group col-md-3">
                                                        <label>Gender</label>
                                                        <select class="form-control" name="gender" required>
                                                            <option value="1" <?php if($Student && $Student->gender == 1) echo 'selected'; ?>>Male</option>
                                                            <option value="2" <?php if($Student && $Student->gender == 2) echo 'selected'; ?>>Female</option>
                                                            <option value="3" <?php if($Student && $Student->gender == 3) echo 'selected'; ?>>Other</option>
                                                        </select>
                                                    </div>
                                                    <div class="form-group col-md-3"><label>Phone</label><input type="text" class="form-control" name="phone" value="<?php echo e($Student ? $Student->phone : ''); ?>"></div>
                                                    <div class="form-group col-md-3"><label>Email</label><input type="email" class="form-control" name="email" value="<?php echo e($Student ? $Student->email : ''); ?>"></div>
                                                    <div class="form-group col-md-3">
                                                        <label>Blood Group</label>
                                                        <select class="form-control" name="bloodgroup">
                                                            <?php
                                                            $bloods = $pdo->query("SELECT * FROM blood ORDER BY id ASC")->fetchAll();
                                                            foreach($bloods as $b) {
                                                                $sel = ($Student && (int)$b->id === (int)$Student->idblood) ? 'selected' : '';
                                                                echo "<option value='" . e($b->id) . "' $sel>" . e($b->name) . "</option>";
                                                            }
                                                            ?>
                                                        </select>
                                                    </div>
                                                </div>
                                                <div class="form-row">
                                                    <div class="form-group col-md-6">
                                                        <label>Time Group</label>
                                                        <select class="form-control" name="time">
                                                            <option value="Morning" <?php if($Student && $Student->timegroup == 'Morning') echo 'selected'; ?>>Morning</option>
                                                            <option value="Evening" <?php if($Student && $Student->timegroup == 'Evening') echo 'selected'; ?>>Evening</option>
                                                        </select>
                                                    </div>
                                                    <div class="form-group col-md-6"><label>Address</label><input type="text" class="form-control" name="address" value="<?php echo e($Student ? $Student->address : ''); ?>" required></div>
                                                </div>
                                                <button type="submit" name="update_student" class="btn btn-primary">Update Details</button>
                                            </form>
                                            <?php
                                        }
                                    } else {
                                        echo "<div class='alert alert-danger'>Registration # not found.</div>";
                                        echo "<a href='editStudent.php' class='btn btn-link'>Try Again</a>";
                                    }
                                } else {
                                    ?>
                                    <form role="form" method="post" action="editStudent.php">
                                        <input type="hidden" name="csrf" value="<?php echo generate_csrf_token(); ?>">
                                        <div class="form-group">
                                            <label>Enter Registration #</label>
                                            <input type="text" class="form-control" name="registration" placeholder="Year-School-CTP-Number" required autofocus>
                                        </div>
                                        <button type="submit" name="fetch_student" class="btn btn-primary">Fetch Details</button>
                                    </form>
                                    <?php
                                }
                                ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </div>
        <?php include('footer.php') ?>
    </div>
    <?php include('footerPlugins.php') ?>
</body>
</html>
