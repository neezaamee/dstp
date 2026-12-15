<?php
session_start();
$pageTitle = "Student Report (Date Range)";
require_once('connection.php');
require_once('sessionSet.php');
require_once('Functions.php');

require_permission('report.student.dates');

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
                    <div class="row mb-2"><div class="col-sm-6"><h1 class="m-0 text-dark">Student Report (Date Range)</h1></div></div>
                </div>
            </div>

            <section class="content">
                <div class="container-fluid">
                    <?php if (!$show_report): ?>
                        <div class="card card-primary">
                            <div class="card-header"><h3 class="card-title">Filter by Admission Date</h3></div>
                            <form role="form" method="post" action="RPTstudent2dates.php">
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
                                <h3 class="card-title">Student Summary: <?php echo e(date("d-M-Y", strtotime($firstDate))); ?> to <?php echo e(date("d-M-Y", strtotime($secondDate))); ?></h3>
                                <div class="card-tools no-print">
                                    <button onclick="window.location.href='RPTstudent2dates.php'" class="btn btn-tool"><i class="fas fa-sync"></i> New Search</button>
                                </div>
                            </div>
                            <div class="card-body" style="overflow-x:auto;">
                                <table id="summaryTable" class="table text-center table-bordered table-striped display cell-border" style="width: 100%;">
                                    <thead class="bg-dark">
                                        <tr>
                                            <th>#</th>
                                            <th>Course</th>
                                            <th>Male</th>
                                            <th>Female</th>
                                            <th>Transgender</th>
                                            <th>Total</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $serial = 1;
                                        $grandM = 0; $grandF = 0; $grandT = 0; $grandTotal = 0;
                                        
                                        $courses = $pdo->query("SELECT id, coursename, duration FROM courses ORDER BY id ASC")->fetchAll();
                                        foreach ($courses as $course) {
                                            $courseID = (int)$course->id;
                                            
                                            $sqlG = "SELECT s.gender, COUNT(*) as count 
                                                     FROM admissions ad 
                                                     JOIN students s ON ad.idstudent = s.id 
                                                     JOIN schools sc ON ad.idschool = sc.id
                                                     WHERE ad.idcourse = :courseID 
                                                     AND DATE(ad.admission_date) BETWEEN :firstDate AND :secondDate";
                                            $paramsG = [
                                                ':courseID'   => $courseID,
                                                ':firstDate'  => $firstDate,
                                                ':secondDate' => $secondDate,
                                            ];

                                            if (canAccessAllCities()) {
                                                // Super Admin: Punjab-wide
                                            } elseif (isCityAdmin()) {
                                                // City Admin: all schools in assigned city
                                                $sqlG .= " AND sc.idcity = :cityID";
                                                $paramsG[':cityID'] = $userCityID;
                                            } else {
                                                // Incharge & DEO: strictly assigned school
                                                $sqlG .= " AND ad.idschool = :schoolID";
                                                $paramsG[':schoolID'] = $userSchoolID;
                                            }

                                            $sqlG .= " GROUP BY s.gender";
                                            $stmtG = $pdo->prepare($sqlG);
                                            $stmtG->execute($paramsG);
                                            $resG = $stmtG->fetchAll();

                                            $counts = [1 => 0, 2 => 0, 3 => 0];
                                            foreach ($resG as $gRow) {
                                                $counts[(int)$gRow->gender] = (int)$gRow->count;
                                            }
                                            
                                            $rowTotal = array_sum($counts);
                                            if ($rowTotal > 0) {
                                                echo "<tr>";
                                                echo "<td>" . e($serial) . "</td>";
                                                echo "<td>" . e($course->coursename) . "<br><small>" . e($course->duration) . "</small></td>";
                                                echo "<td>" . e($counts[1]) . "</td>";
                                                echo "<td>" . e($counts[2]) . "</td>";
                                                echo "<td>" . e($counts[3]) . "</td>";
                                                echo "<td><strong>" . e($rowTotal) . "</strong></td>";
                                                echo "</tr>";
                                                $grandM += $counts[1]; $grandF += $counts[2]; $grandT += $counts[3]; $grandTotal += $rowTotal;
                                                $serial++;
                                            }
                                        }
                                        ?>
                                    </tbody>
                                    <tfoot>
                                        <tr style="background: #eee; font-weight: bold;">
                                            <td></td>
                                            <td>Grand Totals</td>
                                            <td><?php echo e($grandM); ?></td>
                                            <td><?php echo e($grandF); ?></td>
                                            <td><?php echo e($grandT); ?></td>
                                            <td><?php echo e($grandTotal); ?></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>

                        <div class="card card-success mt-4">
                            <div class="card-header"><h3 class="card-title">Detailed Student List</h3></div>
                            <div class="card-body" style="overflow-x:auto;">
                                <table id="detailedTable" class="table text-center table-bordered table-striped display cell-border table-sm" style="width: 100%;">
                                    <thead class="bg-success">
                                        <tr>
                                            <th>#</th>
                                            <?php if ($isAdmin || isCityAdmin()) echo "<th>School</th>"; ?>
                                            <th>Reg #</th>
                                            <th>Date</th>
                                            <th>Name</th>
                                            <th>CNIC</th>
                                            <th>Course</th>
                                            <th>Paid Amt</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $sqlDet = "SELECT ad.*, s.fullname, s.cnic, c.coursename, v.grand_total as paid_amt, sc.location as school_name
                                                   FROM admissions ad 
                                                   JOIN students s ON ad.idstudent = s.id 
                                                   JOIN courses c ON ad.idcourse = c.id 
                                                   JOIN vouchers v ON ad.idvoucher = v.id 
                                                   JOIN schools sc ON ad.idschool = sc.id
                                                   WHERE DATE(ad.admission_date) BETWEEN :firstDate AND :secondDate";
                                        $paramsDet = [
                                            ':firstDate'  => $firstDate,
                                            ':secondDate' => $secondDate,
                                        ];

                                        if (canAccessAllCities()) {
                                            // Super Admin: Punjab-wide
                                        } elseif (isCityAdmin()) {
                                            // City Admin: all schools in assigned city
                                            $sqlDet .= " AND sc.idcity = :cityID";
                                            $paramsDet[':cityID'] = $userCityID;
                                        } else {
                                            // Incharge & DEO: strictly assigned school
                                            $sqlDet .= " AND ad.idschool = :schoolID";
                                            $paramsDet[':schoolID'] = $userSchoolID;
                                        }

                                        $sqlDet .= " ORDER BY ad.admission_date DESC";
                                        $stmtDet = $pdo->prepare($sqlDet);
                                        $stmtDet->execute($paramsDet);
                                        $detRows = $stmtDet->fetchAll();

                                        $serial = 1;
                                        foreach ($detRows as $row) {
                                            echo "<tr>";
                                            echo "<td>" . e($serial) . "</td>";
                                            if ($isAdmin || isCityAdmin()) echo "<td>" . e($row->school_name) . "</td>";
                                            echo "<td>" . e($row->registration) . "</td>";
                                            echo "<td>" . e(date("d-M-Y", strtotime($row->admission_date))) . "</td>";
                                            echo "<td>" . e($row->fullname) . "</td>";
                                            echo "<td>" . e($row->cnic) . "</td>";
                                            echo "<td>" . e($row->coursename) . "</td>";
                                            echo "<td>" . e(number_format((float)$row->paid_amt)) . "</td>";
                                            echo "<td><span class='badge badge-success'>Admitted</span></td>";
                                            echo "</tr>";
                                            $serial++;
                                        }
                                        ?>
                                    </tbody>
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
            if ($('#summaryTable').length) {
                $('#summaryTable').DataTable({
                    dom: 'Bfrtip',
                    buttons: [
                        'copy', 'csv', 'excel',
                        {
                            extend: 'pdf',
                            orientation: 'landscape',
                            pageSize: 'A4',
                            title: 'Student Summary (<?php echo e($firstDate); ?> to <?php echo e($secondDate); ?>)'
                        },
                        {
                            extend: 'print',
                            title: 'Student Summary (<?php echo e($firstDate); ?> to <?php echo e($secondDate); ?>)'
                        }
                    ],
                    paging: false,
                    ordering: false,
                    info: false,
                    searching: false
                });
            }

            if ($('#detailedTable').length) {
                $('#detailedTable').DataTable({
                    dom: 'Bfrtip',
                    buttons: [
                        'copy', 'csv', 'excel',
                        {
                            extend: 'pdf',
                            orientation: 'landscape',
                            pageSize: 'A4',
                            title: 'Detailed Student List (<?php echo e($firstDate); ?> to <?php echo e($secondDate); ?>)'
                        },
                        {
                            extend: 'print',
                            title: 'Detailed Student List (<?php echo e($firstDate); ?> to <?php echo e($secondDate); ?>)'
                        }
                    ],
                    pageLength: 25,
                    ordering: true,
                    info: true,
                    searching: true
                });
            }
        });
    </script>
</body>
</html>