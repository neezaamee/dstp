<?php
session_start();
$pageTitle = "Monthly Income Report";
require_once('connection.php');
require_once('sessionSet.php');
require_once('Functions.php');

require_permission('report.income.month');

$userID       = $_SESSION['loginUserID'] ?? 0;
$userSchoolID = getCurrentSchoolID();
$userCityID   = getCurrentCityID();
$isAdmin      = canAccessAllCities();
$pdo          = getPDO();

$show_report = false;
$Month = (int)date('m');
$Year  = (int)date('Y');
$MonthName = "";

if (isset($_POST['submit_report'])) {
    if (!isset($_POST['csrf']) || !verify_csrf_token($_POST['csrf'])) {
        die("<div class='alert alert-danger'>Security Error: Invalid or missing CSRF token.</div>");
    }

    $Month = (int)($_POST['month'] ?? date('m'));
    $Year  = (int)($_POST['year'] ?? date('Y'));
    $MonthName = date("F", mktime(0, 0, 0, $Month, 10));
    $show_report = true;
}
?>
<!DOCTYPE html>
<html>
<head>
    <title><?php echo e($pageTitle); ?></title>
    <?php include('Head.php'); ?>
    <link rel="stylesheet" type="text/css" href="https://cdn.datatables.net/v/dt/jq-3.3.1/jszip-2.5.0/dt-1.10.21/af-2.3.5/b-1.6.3/b-colvis-1.6.3/b-flash-1.6.3/b-html5-1.6.3/b-print-1.6.3/cr-1.5.2/fc-3.3.1/fh-3.1.7/kt-2.5.2/r-2.2.5/rg-1.1.2/rr-1.2.7/sc-2.0.2/sp-1.1.1/sl-1.3.1/datatables.min.css" />
    <script type="text/javascript" src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.36/pdfmake.min.js"></script>
    <script type="text/javascript" src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.36/vfs_fonts.js"></script>
    <script type="text/javascript" src="https://cdn.datatables.net/v/dt/jq-3.3.1/jszip-2.5.0/dt-1.10.21/af-2.3.5/b-1.6.3/b-colvis-1.6.3/b-flash-1.6.3/b-html5-1.6.3/b-print-1.6.3/cr-1.5.2/fc-3.3.1/fh-3.1.7/kt-2.5.2/r-2.2.5/rg-1.1.2/rr-1.2.7/sc-2.0.2/sp-1.1.1/sl-1.3.1/datatables.min.js"></script>
    <style>
        @media print {
            .no-print { display: none !important; }
            .print-only { display: block !important; }
            @page { size: landscape; }
        }
    </style>
</head>
<body class="hold-transition sidebar-mini layout-fixed">
    <div class="wrapper">
        <div class="no-print">
            <?php include('topNav.php'); ?>
            <?php include('sidebar.php'); ?>
        </div>

        <div class="content-wrapper">
            <div class="content-header no-print">
                <div class="container-fluid">
                    <div class="row mb-2"><div class="col-sm-6"><h1 class="m-0 text-dark">Monthly Income Report</h1></div></div>
                </div>
            </div>

            <section class="content">
                <div class="container-fluid">
                    <?php if (!$show_report): ?>
                        <div class="card card-primary">
                            <div class="card-header"><h3 class="card-title">Select Month & Year</h3></div>
                            <form role="form" method="post" action="RPTincomeMonth.php">
                                <input type="hidden" name="csrf" value="<?php echo generate_csrf_token(); ?>">
                                <div class="card-body">
                                    <div class="form-row">
                                        <div class="form-group col-md-6">
                                            <label>Month</label>
                                            <select class="form-control" name="month" required>
                                                <?php for($m=1; $m<=12; $m++): ?>
                                                    <option value="<?php echo $m; ?>" <?php if($m == date('n')) echo 'selected'; ?>><?php echo date('F', mktime(0,0,0,$m, 10)); ?></option>
                                                <?php endfor; ?>
                                            </select>
                                        </div>
                                        <div class="form-group col-md-6">
                                            <label>Year</label>
                                            <select class="form-control" name="year" required>
                                                <?php for($y=date('Y'); $y>=2020; $y--): ?>
                                                    <option value="<?php echo $y; ?>"><?php echo $y; ?></option>
                                                <?php endfor; ?>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                                <div class="card-footer"><button type="submit" name="submit_report" class="btn btn-primary">Generate Report</button></div>
                            </form>
                        </div>
                    <?php else: 
                        // Base Query Conditions
                        $whereSql = " WHERE MONTH(ad.admission_date) = :month AND YEAR(ad.admission_date) = :year";
                        $params = [':month' => $Month, ':year' => $Year];

                        if (canAccessAllCities()) {
                            // Super Admin: Punjab-wide
                        } elseif (isCityAdmin()) {
                            // City Admin: all schools in assigned city
                            $whereSql .= " AND sc.idcity = :cityID";
                            $params[':cityID'] = $userCityID;
                        } else {
                            // Incharge & DEO: strictly assigned school
                            $whereSql .= " AND ad.idschool = :schoolID";
                            $params[':schoolID'] = $userSchoolID;
                        }

                        // Total Enrolled
                        $stmtEnrolled = $pdo->prepare("SELECT COUNT(*) as total FROM admissions ad JOIN schools sc ON ad.idschool = sc.id " . $whereSql);
                        $stmtEnrolled->execute($params);
                        $studentEnrolled = (int)($stmtEnrolled->fetch()->total ?? 0);

                        // Total fees from Vouchers joined with Admissions
                        $stmtFees = $pdo->prepare("SELECT SUM(IFNULL(v.total, 0)) as total_fee, SUM(IFNULL(v.grand_total, 0)) as total_paid 
                                                   FROM vouchers v 
                                                   JOIN admissions ad ON ad.idvoucher = v.id 
                                                   JOIN schools sc ON ad.idschool = sc.id 
                                                   " . $whereSql . " AND v.status = 1");
                        $stmtFees->execute($params);
                        $feeRow = $stmtFees->fetch();
                        $totalFee  = (float)($feeRow->total_fee ?? 0);
                        $totalPaid = (float)($feeRow->total_paid ?? 0);

                        // Pick and drop count
                        $stmtPnd = $pdo->prepare("SELECT COUNT(*) as total FROM admissions ad JOIN schools sc ON ad.idschool = sc.id " . $whereSql . " AND ad.pickndrop > 0");
                        $stmtPnd->execute($params);
                        $pickndropCount = (int)($stmtPnd->fetch()->total ?? 0);

                        // Expenses
                        $expWhere = " WHERE MONTH(e.date) = :month AND YEAR(e.date) = :year";
                        $expParams = [':month' => $Month, ':year' => $Year];
                        if (canAccessAllCities()) {
                            // Super Admin: Punjab-wide
                        } elseif (isCityAdmin()) {
                            // City Admin: all schools in assigned city
                            $expWhere .= " AND sc.idcity = :cityID";
                            $expParams[':cityID'] = $userCityID;
                        } else {
                            // Incharge & DEO: strictly assigned school
                            $expWhere .= " AND e.idschool = :schoolID";
                            $expParams[':schoolID'] = $userSchoolID;
                        }
                        $stmtExp = $pdo->prepare("SELECT SUM(IFNULL(e.amount, 0)) as total FROM expenses e JOIN schools sc ON e.idschool = sc.id " . $expWhere);
                        $stmtExp->execute($expParams);
                        $totalExpense = (float)($stmtExp->fetch()->total ?? 0);
                        $netProfit = $totalPaid - $totalExpense;
                        ?>
                        <div class="row">
                            <?php if ($studentEnrolled === 0 && $totalPaid == 0): ?>
                                <div class="col-12">
                                    <div class="alert alert-info mb-3">
                                        <i class="fas fa-info-circle mr-1"></i> No student admissions or fee collections were recorded for <strong><?php echo e($MonthName . " " . $Year); ?></strong> in your assigned scope.
                                    </div>
                                </div>
                            <?php endif; ?>
                            <div class="col-lg-3 col-6">
                                <div class="small-box bg-info">
                                    <div class="inner"><h3><?php echo number_format($studentEnrolled); ?></h3><p>Total Admissions</p></div>
                                    <div class="icon"><i class="fas fa-user-graduate"></i></div>
                                </div>
                            </div>
                            <div class="col-lg-3 col-6">
                                <div class="small-box bg-success">
                                    <div class="inner"><h3><?php echo number_format($totalPaid); ?><small> PKR</small></h3><p>Total Revenue</p></div>
                                    <div class="icon"><i class="fas fa-hand-holding-usd"></i></div>
                                </div>
                            </div>
                            <div class="col-lg-3 col-6">
                                <div class="small-box bg-danger">
                                    <div class="inner"><h3><?php echo number_format($totalExpense); ?><small> PKR</small></h3><p>Total Expenses</p></div>
                                    <div class="icon"><i class="fas fa-file-invoice-dollar"></i></div>
                                </div>
                            </div>
                            <div class="col-lg-3 col-6">
                                <div class="small-box bg-warning">
                                    <div class="inner"><h3><?php echo number_format($netProfit); ?><small> PKR</small></h3><p>Net Income</p></div>
                                    <div class="icon"><i class="fas fa-chart-line"></i></div>
                                </div>
                            </div>
                        </div>

                        <div class="card card-primary card-outline mt-3">
                            <div class="card-header">
                                <h3 class="card-title">Course-wise Revenue Breakdown: <?php echo e($MonthName . " " . $Year); ?></h3>
                                <div class="card-tools no-print">
                                    <button onclick="window.location.href='RPTincomeMonth.php'" class="btn btn-tool"><i class="fas fa-sync"></i> New Search</button>
                                </div>
                            </div>
                            <div class="card-body" style="overflow-x:auto;">
                                <table id="incomeTable" class="table text-center table-bordered table-striped display cell-border" style="width: 100%;">
                                    <thead class="bg-dark">
                                        <tr>
                                            <th>#</th>
                                            <th>Course Program</th>
                                            <th>Duration</th>
                                            <th>Admissions</th>
                                            <th>Total Billed (PKR)</th>
                                            <th>Discounts (PKR)</th>
                                            <th>Net Collected (PKR)</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $scopeJoin = "";
                                        $courseParams = [':month' => $Month, ':year' => $Year];
                                        if (canAccessAllCities()) {
                                            // Super Admin: Punjab-wide
                                        } elseif (isCityAdmin()) {
                                            $scopeJoin = " AND sc.idcity = :cityID";
                                            $courseParams[':cityID'] = $userCityID;
                                        } else {
                                            $scopeJoin = " AND ad.idschool = :schoolID";
                                            $courseParams[':schoolID'] = $userSchoolID;
                                        }

                                        $stmtCourses = $pdo->prepare("SELECT c.id, c.coursename, c.duration,
                                                                             COUNT(ad.id) as total_students,
                                                                             SUM(IFNULL(v.total, 0)) as total_billed,
                                                                             SUM(IFNULL(v.discount, 0)) as total_discount,
                                                                             SUM(IFNULL(v.grand_total, 0)) as total_collected
                                                                      FROM courses c
                                                                      LEFT JOIN admissions ad ON ad.idcourse = c.id AND MONTH(ad.admission_date) = :month AND YEAR(ad.admission_date) = :year
                                                                      LEFT JOIN vouchers v ON ad.idvoucher = v.id AND v.status = 1
                                                                      LEFT JOIN schools sc ON ad.idschool = sc.id
                                                                      WHERE 1=1 " . $scopeJoin . "
                                                                      GROUP BY c.id, c.coursename, c.duration
                                                                      ORDER BY c.id ASC");
                                        $stmtCourses->execute($courseParams);
                                        $courseRows = $stmtCourses->fetchAll();

                                        $serial = 1;
                                        $grandStudents = 0;
                                        $grandBilled = 0;
                                        $grandDiscount = 0;
                                        $grandCollected = 0;

                                        foreach ($courseRows as $cr) {
                                            $students = (int)$cr->total_students;
                                            $billed = (float)$cr->total_billed;
                                            $discount = (float)$cr->total_discount;
                                            $collected = (float)$cr->total_collected;

                                            $grandStudents += $students;
                                            $grandBilled += $billed;
                                            $grandDiscount += $discount;
                                            $grandCollected += $collected;
                                            ?>
                                            <tr>
                                                <td><?php echo e($serial++); ?></td>
                                                <td class="font-weight-bold text-left"><?php echo e($cr->coursename); ?></td>
                                                <td><?php echo e($cr->duration); ?></td>
                                                <td><?php echo e($students); ?></td>
                                                <td><?php echo number_format($billed); ?></td>
                                                <td><?php echo number_format($discount); ?></td>
                                                <td><strong><?php echo number_format($collected); ?></strong></td>
                                            </tr>
                                            <?php
                                        }
                                        ?>
                                    </tbody>
                                    <tfoot>
                                        <tr style="background:#eee; font-weight:bold;">
                                            <td></td>
                                            <td>Grand Totals</td>
                                            <td></td>
                                            <td><?php echo number_format($grandStudents); ?></td>
                                            <td><?php echo number_format($grandBilled); ?></td>
                                            <td><?php echo number_format($grandDiscount); ?></td>
                                            <td><?php echo number_format($grandCollected); ?></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        </div>
        <div class="no-print"><?php include('footer.php'); ?></div>
    </div>
    <?php include('footerPlugins.php'); ?>
    <script>
        $(document).ready(function() {
            if ($('#incomeTable').length) {
                $('#incomeTable').DataTable({
                    dom: 'Bfrtip',
                    buttons: [
                        'copy', 'csv', 'excel',
                        {
                            extend: 'pdf',
                            orientation: 'landscape',
                            pageSize: 'A4',
                            title: 'Course-wise Revenue Breakdown (<?php echo e($MonthName . " " . $Year); ?>)'
                        },
                        {
                            extend: 'print',
                            title: 'Course-wise Revenue Breakdown (<?php echo e($MonthName . " " . $Year); ?>)'
                        }
                    ],
                    paging: false,
                    ordering: false,
                    info: false,
                    searching: false
                });
            }
        });
    </script>
</body>
</html>
