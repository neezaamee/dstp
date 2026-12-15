<?php
session_start();
$pageTitle = "Income Report (Date Range)";
require_once('connection.php');
require_once('sessionSet.php');
require_once('Functions.php');

require_permission('report.income.dates');

$userID       = $_SESSION['loginUserID'] ?? 0;
$userSchoolID = getCurrentSchoolID();
$userCityID   = getCurrentCityID();
$isAdmin      = canAccessAllCities();
$pdo          = getPDO();

$show_report = false;
$firstDate = "";
$secondDate = "";

if (isset($_POST['submit_report'])) {
    if (!isset($_POST['csrf']) || !verify_csrf_token($_POST['csrf'])) {
        die("<div class='alert alert-danger'>Security Error: Invalid or missing CSRF token.</div>");
    }

    $firstDate = trim($_POST['firstdate'] ?? '');
    $secondDate = trim($_POST['seconddate'] ?? '');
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
            body { text-align: center; }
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
                    <div class="row mb-2"><div class="col-sm-6"><h1 class="m-0 text-dark">Income Report (Date Range)</h1></div></div>
                </div>
            </div>

            <section class="content">
                <div class="container-fluid">
                    <?php if (!$show_report): ?>
                        <div class="card card-primary">
                            <div class="card-header"><h3 class="card-title">Select Date Range</h3></div>
                            <form role="form" method="post" action="RPTincome2dates.php">
                                <input type="hidden" name="csrf" value="<?php echo generate_csrf_token(); ?>">
                                <div class="card-body">
                                    <div class="form-row">
                                        <div class="form-group col-md-6">
                                            <label>From Date</label>
                                            <input type="date" class="form-control" name="firstdate" value="<?php echo date('Y-m-01'); ?>" required>
                                        </div>
                                        <div class="form-group col-md-6">
                                            <label>To Date</label>
                                            <input type="date" class="form-control" name="seconddate" value="<?php echo date('Y-m-d'); ?>" required>
                                        </div>
                                    </div>
                                </div>
                                <div class="card-footer"><button type="submit" name="submit_report" class="btn btn-primary">Generate Report</button></div>
                            </form>
                        </div>
                    <?php else: ?>
                        <div class="card card-info">
                            <div class="card-header">
                                <h3 class="card-title">Income Report: <?php echo e(date("d-M-Y", strtotime($firstDate))); ?> to <?php echo e(date("d-M-Y", strtotime($secondDate))); ?></h3>
                                <div class="card-tools no-print">
                                    <button onclick="window.location.href='RPTincome2dates.php'" class="btn btn-tool"><i class="fas fa-sync"></i> New Search</button>
                                </div>
                            </div>
                            <div class="card-body" style="overflow-x:auto;">
                                <table id="incomeTable" class="table text-center table-bordered table-striped display cell-border" style="width: 100%;">
                                    <thead class="bg-dark">
                                        <tr>
                                            <th>#</th>
                                            <th>Course Name</th>
                                            <?php
                                            $categories = $pdo->query("SELECT * FROM studentcategories WHERE status = 1 ORDER BY id ASC")->fetchAll();
                                            foreach ($categories as $cat) {
                                                echo "<th>" . e($cat->name) . " (PKR)</th>";
                                            }
                                            ?>
                                            <th>Total Revenue (PKR)</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $serial = 1;
                                        $grandTotal = 0;
                                        $catTotals = array_fill_keys(array_map(fn($c) => $c->id, $categories), 0);

                                        $courses = $pdo->query("SELECT id, coursename, duration FROM courses ORDER BY id ASC")->fetchAll();
                                        foreach ($courses as $course) {
                                            $courseTotal = 0;
                                            echo "<tr>";
                                            echo "<td>" . e($serial++) . "</td>";
                                            echo "<td class='text-left font-weight-bold'>" . e($course->coursename) . " <small class='text-muted'>(" . e($course->duration) . ")</small></td>";

                                            foreach ($categories as $cat) {
                                                $sql = "SELECT SUM(IFNULL(v.grand_total, 0)) as total 
                                                        FROM admissions ad 
                                                        JOIN vouchers v ON ad.idvoucher = v.id 
                                                        JOIN schools sc ON ad.idschool = sc.id
                                                        WHERE ad.idcourse = :courseID 
                                                        AND v.idstudentcategory = :catID 
                                                        AND v.status = 1 
                                                        AND DATE(ad.admission_date) BETWEEN :firstDate AND :secondDate";
                                                $params = [
                                                    ':courseID'   => (int)$course->id,
                                                    ':catID'      => (int)$cat->id,
                                                    ':firstDate'  => $firstDate,
                                                    ':secondDate' => $secondDate,
                                                ];

                                                if (canAccessAllCities()) {
                                                    // Super Admin: Punjab-wide
                                                } elseif (isCityAdmin()) {
                                                    // City Admin: all schools in assigned city
                                                    $sql .= " AND sc.idcity = :cityID";
                                                    $params[':cityID'] = $userCityID;
                                                } else {
                                                    // School Incharge & DEO: strictly assigned school
                                                    $sql .= " AND ad.idschool = :schoolID";
                                                    $params[':schoolID'] = $userSchoolID;
                                                }

                                                $stmt = $pdo->prepare($sql);
                                                $stmt->execute($params);
                                                $amount = (float)($stmt->fetch()->total ?? 0);

                                                echo "<td>" . number_format($amount) . "</td>";
                                                $courseTotal += $amount;
                                                $catTotals[$cat->id] += $amount;
                                            }

                                            echo "<td><strong>" . number_format($courseTotal) . "</strong></td>";
                                            echo "</tr>";
                                            $grandTotal += $courseTotal;
                                        }
                                        ?>
                                    </tbody>
                                    <tfoot>
                                        <tr style="background:#eee; font-weight: bold;">
                                            <td></td>
                                            <td>Grand Totals</td>
                                            <?php
                                            foreach ($categories as $cat) {
                                                echo "<td>" . number_format($catTotals[$cat->id]) . "</td>";
                                            }
                                            ?>
                                            <td><?php echo number_format($grandTotal); ?></td>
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
                            title: 'Income Report (<?php echo e($firstDate); ?> to <?php echo e($secondDate); ?>)'
                        },
                        {
                            extend: 'print',
                            title: 'Income Report (<?php echo e($firstDate); ?> to <?php echo e($secondDate); ?>)'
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
