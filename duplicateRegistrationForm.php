<?php session_start();
$pageTitle = "Duplicate Registration Form";
require_once('connection.php');
require_once('sessionSet.php');
require_once('Functions.php');

require_permission('student.duplicate_form');

$userName = $_SESSION['loginUsername'] ?? '';
$userID = $_SESSION['loginUserID'] ?? 0;

$userSchoolID = getCurrentSchoolID();
$userCityID   = getCurrentCityID();
$School = schoolByID($userSchoolID);
$schoolName = $School ? $School->location : '';

$pdo = getPDO();
$Row = null;
$Registration = '';
$errorMsg = '';

if (isset($_POST['submit'])) {
    if (isset($_POST['csrf']) && !verify_csrf_token($_POST['csrf'])) {
        $errorMsg = "Security Error: Invalid or expired CSRF token. Please try again.";
    } else {
        $Registration = trim($_POST['registration'] ?? '');

        $sql = "SELECT 
                    a.*, 
                    s.fullname as studentName, s.fathername, s.cnic, s.dob, s.gender as genderID, s.phone, s.email, s.address, s.timegroup, s.idblood,
                    c.coursename, c.duration,
                    v.vouchernumber, v.grand_total, v.discount, v.remarks, v.idstudentcategory,
                    COALESCE(f1.paid_date, f2.paid_date) as paid_date,
                    COALESCE(f1.idbank, f2.idbank) as idbank,
                    sch.location as schoolLoc, sch.schoolcode, sch.idcity as schoolCityID,
                    city.name as cityName, city.shortcode as cityShort,
                    g.name as genderName,
                    b.name as bloodName,
                    sc.name as categoryName,
                    bank.name as bankName
                FROM admissions a
                INNER JOIN students s ON a.idstudent = s.id
                LEFT JOIN courses c ON a.idcourse = c.id
                LEFT JOIN vouchers v ON a.idvoucher = v.id
                LEFT JOIN fee_payments f1 ON a.idfee_payment = f1.id
                LEFT JOIN fee_payments f2 ON a.idvoucher = f2.idvoucher
                LEFT JOIN schools sch ON a.idschool = sch.id
                LEFT JOIN cities city ON sch.idcity = city.id
                LEFT JOIN gender g ON s.gender = g.id
                LEFT JOIN blood b ON s.idblood = b.id
                LEFT JOIN studentcategories sc ON v.idstudentcategory = sc.id
                LEFT JOIN banks bank ON COALESCE(f1.idbank, f2.idbank) = bank.id
                WHERE a.registration = :registration
                ORDER BY a.id DESC
                LIMIT 1";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([':registration' => $Registration]);
        $fetchedRow = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($fetchedRow) {
            $admSchoolID = (int)($fetchedRow['idschool'] ?? 0);
            $admCityID   = (int)($fetchedRow['schoolCityID'] ?? 0);

            if (!canAccessAllCities()) {
                if (isCityAdmin()) {
                    if ($admCityID !== $userCityID) {
                        $errorMsg = "Access Denied: Registration Number <strong>" . e($Registration) . "</strong> belongs to another city.";
                    }
                } else {
                    if ($admSchoolID !== $userSchoolID) {
                        $errorMsg = "Access Denied: Registration Number <strong>" . e($Registration) . "</strong> belongs to another school branch.";
                    }
                }
            }

            if (empty($errorMsg)) {
                $Row = $fetchedRow;
            }
        } else {
            $errorMsg = "Registration Number <strong>" . e($Registration) . "</strong> not found!";
        }
    }
}
?>
<!DOCTYPE html>
<html>
<!--Head-->
<?php include('Head.php'); ?>
<!--/Head-->
<style>
    #profiletbl td, #profiletbl th {
        padding: 10px !important;
    }
</style>
<!--Body-->

<body class="hold-transition sidebar-mini layout-fixed">
    <div class="wrapper">
        <!-- Navbar -->
        <?php include('topNav.php') ?>
        <!-- /.navbar -->
        <!-- Main Sidebar Container -->
        <?php include 'sidebar.php'; ?>
        <!--/ Main Sidebar Container-->
        <!-- Content Wrapper. Contains page content -->
        <div class="content-wrapper">
            <!-- Content Header (Page header) -->
            <div class="content-header">
                <div class="container-fluid">
                    <div class="row mb-2">
                        <div class="col-sm-6">
                            <h1 class="m-0 text-dark">Duplicate Registration Form</h1>
                        </div>
                        <!-- /.col -->
                    </div>
                    <!-- /.row -->
                </div>
                <!-- /.container-fluid -->
            </div>
            <!-- /.content-header -->
            <!-- Main content -->
            <section class="content">
                <div class="container-fluid">
                    <!-- Small boxes (Stat box) -->
                    <div class="row">
                        <div class="col-12">
                            <!-- general form elements -->
                            <div class="card card-primary">
                                <div class="card-header">
                                    <h3 class="card-title">Duplicate Admission Form</h3>
                                </div>
                                <!-- /.card-header -->
                                <!-- form start -->
                                <?php
                                if (isset($_POST['submit'])) {
                                    if ($Row) {
                                        $studentCNIC = $Row['cnic'] ?? '';
                                        $basePath = 'StudentImages/' . $studentCNIC;
                                        $photoPath = '';
                                        if (file_exists($basePath . '.jpg')) {
                                            $photoPath = $basePath . '.jpg';
                                        } elseif (file_exists($basePath . '.jpeg')) {
                                            $photoPath = $basePath . '.jpeg';
                                        } elseif (file_exists($basePath . '.JPG')) {
                                            $photoPath = $basePath . '.JPG';
                                        }
                                        if (empty($photoPath)) {
                                            $photoPath = ($Row['genderID'] == '2') ? 'dist/img/avatar2.png' : 'dist/img/avatar5.png';
                                        }

                                        $admDateFormatted = (!empty($Row['admission_date']) && $Row['admission_date'] > '1970-01-01')
                                            ? date('d-M-Y', strtotime($Row['admission_date']))
                                            : ((!empty($Row['created_at']) && $Row['created_at'] > '1970-01-01') ? date('d-M-Y', strtotime($Row['created_at'])) : 'N/A');

                                        $paidDateFormatted = (!empty($Row['paid_date']) && $Row['paid_date'] > '1970-01-01')
                                            ? date('d-M-Y', strtotime($Row['paid_date']))
                                            : 'N/A';

                                        $dobFormatted = (!empty($Row['dob']) && $Row['dob'] > '1970-01-01')
                                            ? date('d-m-Y', strtotime($Row['dob']))
                                            : 'N/A';
                                ?>
                                        <div id="printArea" class="p-3">
                                            <div class="text-center mb-4">
                                                <h2 class="font-weight-bold">REGISTRATION FORM</h2>
                                                <strong style="font-size: medium">Driving School - Traffic Police Punjab</strong><br>
                                                <strong style="font-size: medium"><?php echo e(($Row['schoolLoc'] ?? '') . " " . ($Row['cityName'] ?? '')); ?></strong>
                                            </div>

                                            <table class="table table-bordered table-sm table-striped" id="profiletbl">
                                                <tbody>
                                                    <tr>
                                                        <th>Admission Date</th>
                                                        <td colspan="2"><?php echo e($admDateFormatted); ?></td>
                                                        <th class="text-center" rowspan="5">
                                                            <img width="180px" height="180px" src="<?php echo e($photoPath); ?>" class="img-thumbnail elevation-2" alt="Student Photo">
                                                        </th>
                                                    </tr>
                                                    <tr>
                                                        <th>Registration No</th>
                                                        <td colspan="2"><span class="badge badge-primary" style="font-size: 1rem;"><?php echo e($Registration); ?></span></td>
                                                    </tr>
                                                    <tr>
                                                        <th>Voucher Number / PSID</th>
                                                        <td colspan="2"><?php echo e($Row['vouchernumber'] ?: 'N/A'); ?></td>
                                                    </tr>
                                                    <tr>
                                                        <th>Voucher Paid Date</th>
                                                        <td colspan="2"><?php echo e($paidDateFormatted . " - " . ($Row['bankName'] ?: 'N/A')); ?></td>
                                                    </tr>
                                                    <tr>
                                                        <th>CNIC</th>
                                                        <td colspan="2"><strong><?php echo e($studentCNIC); ?></strong></td>
                                                    </tr>
                                                    <tr>
                                                        <th>Name of Student</th>
                                                        <td colspan="3"><?php echo e(strtoupper($Row['studentName'] ?? '')); ?></td>
                                                    </tr>
                                                    <tr>
                                                        <th>Guardian</th>
                                                        <td colspan="3"><?php echo e($Row['fathername'] ?? ''); ?></td>
                                                    </tr>
                                                    <tr>
                                                        <th>DOB / Gender</th>
                                                        <td colspan="3">
                                                            <?php echo e($dobFormatted); ?> / 
                                                            <span class="badge badge-info"><?php echo e($Row['genderName'] ?: 'N/A'); ?></span>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <th>Student Category</th>
                                                        <td><span class="badge badge-secondary"><?php echo e($Row['categoryName'] ?: 'General'); ?></span></td>
                                                        <th>Blood Group</th>
                                                        <td><span class="badge badge-danger"><?php echo e($Row['bloodName'] ?: 'N/A'); ?></span></td>
                                                    </tr>
                                                    <tr>
                                                        <th>Phone</th>
                                                        <td><?php echo e($Row['phone'] ?? ''); ?></td>
                                                        <th>Email</th>
                                                        <td><?php echo e($Row['email'] ?: '-'); ?></td>
                                                    </tr>
                                                    <tr>
                                                        <th>Course Details</th>
                                                        <td><strong><?php echo e($Row['coursename'] ?? ''); ?></strong> <small>(<?php echo e($Row['duration'] ?? ''); ?>)</small></td>
                                                        <th>Time Group</th>
                                                        <td><?php echo e($Row['timegroup'] ?? ''); ?></td>
                                                    </tr>
                                                    <tr>
                                                        <th>Fee Concession</th>
                                                        <td>Rs. <?php echo number_format((float)($Row['discount'] ?? 0)); ?></td>
                                                        <th>Grand Total Fee</th>
                                                        <td>Rs. <?php echo number_format((float)($Row['grand_total'] ?? 0)); ?></td>
                                                    </tr>
                                                    <tr>
                                                        <th>Address</th>
                                                        <td colspan="3"><?php echo e($Row['address'] ?? ''); ?></td>
                                                    </tr>
                                                    <tr>
                                                        <th>Remarks</th>
                                                        <td colspan="3"><?php echo e($Row['remarks'] ?: '-'); ?></td>
                                                    </tr>
                                                </tbody>
                                            </table>

                                            <div class="row mt-5 pt-4">
                                                <div class="col-4 text-center border-top">
                                                    <p class="mt-2 font-weight-bold">Signature Applicant</p>
                                                </div>
                                                <div class="col-4"></div>
                                                <div class="col-4 text-center border-top">
                                                    <p class="mt-2 font-weight-bold">Signature Admin</p>
                                                </div>
                                            </div>

                                            <div style="border-top: 3px dashed #000; margin: 50px 0;"></div>

                                            <!-- Student Card Section -->
                                            <div class="student-card-wrapper d-flex justify-content-center">
                                                <div class="card card-outline card-danger" style="width: 100%; max-width: 600px;">
                                                    <div class="card-header text-center">
                                                        <h4 class="m-0">STUDENT CARD</h4>
                                                        <small>Car Driving School <?php echo e(($Row['schoolLoc'] ?? '') . " " . ($Row['cityName'] ?? '')); ?></small>
                                                    </div>
                                                    <div class="card-body p-0">
                                                        <div class="row no-gutters">
                                                            <div class="col-8 p-3">
                                                                <table class="table table-sm table-borderless m-0">
                                                                    <tr>
                                                                        <th style="width: 40%;">Registration:</th>
                                                                        <td><?php echo e($Registration); ?></td>
                                                                    </tr>
                                                                    <tr>
                                                                        <th>Student:</th>
                                                                        <td><strong><?php echo e(strtoupper($Row['studentName'] ?? '')); ?></strong></td>
                                                                    </tr>
                                                                    <tr>
                                                                        <th>CNIC:</th>
                                                                        <td><?php echo e($studentCNIC); ?></td>
                                                                    </tr>
                                                                    <tr>
                                                                        <th>Course:</th>
                                                                        <td><?php echo e(($Row['coursename'] ?? '') . " (" . ($Row['duration'] ?? '') . ")"); ?></td>
                                                                    </tr>
                                                                    <tr>
                                                                        <th>Time Group:</th>
                                                                        <td><?php echo e($Row['timegroup'] ?? ''); ?></td>
                                                                    </tr>
                                                                </table>
                                                            </div>
                                                            <div class="col-4 text-center p-3 align-self-center">
                                                                <img width="120px" height="120px" src="<?php echo e($photoPath); ?>" class="img-circle elevation-2 shadow-sm" alt="Student Card Photo">
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <div class="text-center mt-4 mb-3">
                                                <button class="btn btn-success d-print-none" onclick="window.print()">
                                                    <i class="fas fa-print"></i> Print Form
                                                </button>
                                                <a href="duplicateRegistrationForm.php" class="btn btn-secondary d-print-none">
                                                    <i class="fas fa-arrow-left"></i> Back
                                                </a>
                                            </div>
                                        </div>
                                <?php
                                    } else {
                                        echo "<div class='card-body'><div class='alert alert-danger mb-3'>{$errorMsg}</div>";
                                        echo "<a href='duplicateRegistrationForm.php' class='btn btn-primary'>Try Again</a></div>";
                                    }
                                } else {
                                    //Showing Registration Form
                                ?>
                                    <form role="form" method="post" action="duplicateRegistrationForm.php" id="newEnrollmentForm">
                                        <input type="hidden" name="csrf" value="<?php echo e(generate_csrf_token()); ?>">
                                        <div class="card-body">

                                            <div class="form-row">
                                                <div class="form-group col-md-6">
                                                    <label for="registration">Enter Registration No</label>
                                                    <input type="text" class="form-control" id="registration" placeholder="Enter Registration No" name="registration" required autofocus>
                                                </div>
                                            </div>

                                        </div>
                                        <!-- /.card-body -->
                                        <div class="card-footer">
                                            <button type="submit" id="submit" class="btn btn-primary" name="submit">Submit</button>
                                        </div>
                                        <!--/.card-footer-->
                                    </form>
                                    <!-- form ends -->
                                <?php
                                }
                                ?>
                            </div>
                            <!-- /.card -->
                        </div>
                    </div>
                    <!-- /.row -->
                </div>
                <!-- /.container-fluid -->
            </section>
            <!-- /.content -->
        </div>
        <!-- /.content-wrapper -->
        <!--Footer Content-->
        <div class="d-print-none">
            <?php include('footer.php') ?>
        </div>
        <!--/Footer Content-->
        <!-- Control Sidebar -->
        <aside class="control-sidebar control-sidebar-dark">
            <!-- Control sidebar content goes here -->

        </aside>
        <!-- /.control-sidebar -->
    </div>
    <!-- ./wrapper -->
    <?php include('footerPlugins.php') ?>
    <script>
        $.validator.addMethod("lettersonly", function(value, element) {
            return this.optional(element) || /^[a-z\s]+$/i.test(value);
        }, "Letters only please");
    </script>
</body>
<!--/Body-->

</html>
