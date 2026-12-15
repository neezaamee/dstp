<?php
session_start();
$pageTitle = "School Income Report";
require_once('connection.php');
require_once('sessionSet.php');
require_once('Functions.php');

require_permission('report.income.school');

$pdo = getPDO();
$userSchoolID = getCurrentSchoolID();
$userCityID   = getCurrentCityID();

$show_report = false;
$schoolID = 0;
$schoolName = "";

if (isset($_POST['submit_report'])) {
    if (!isset($_POST['csrf']) || !verify_csrf_token($_POST['csrf'])) {
        die("<div class='alert alert-danger'>Security Error: Invalid or missing CSRF token.</div>");
    }

    $schoolID = (int)($_POST['schoolid'] ?? 0);
    $School = schoolByID($schoolID);
    if (!$School) {
        die("<div class='alert alert-danger'>Invalid School selected.</div>");
    }

    // Strict multi-tenant data isolation
    if (!canAccessAllCities()) {
        if (isCityAdmin()) {
            if ((int)$School->idcity !== (int)$userCityID) {
                die("<div class='alert alert-danger'>Security Error: You are not authorized to view reports for schools outside your assigned city.</div>");
            }
        } else {
            if ((int)$schoolID !== (int)$userSchoolID) {
                die("<div class='alert alert-danger'>Security Error: You are not authorized to view reports for other schools.</div>");
            }
        }
    }

    $schoolName = $School->location;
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
                    <div class="row mb-2"><div class="col-sm-6"><h1 class="m-0 text-dark">School Income Report</h1></div></div>
                </div>
            </div>

            <section class="content">
                <div class="container-fluid">
                    <?php if (!$show_report): ?>
                        <div class="card card-primary">
                            <div class="card-header"><h3 class="card-title">Select School</h3></div>
                            <form role="form" method="post" action="RPTincomeSchool.php">
                                <input type="hidden" name="csrf" value="<?php echo generate_csrf_token(); ?>">
                                <div class="card-body">
                                    <div class="form-group col-md-4">
                                        <label>School Location</label>
                                        <select class="form-control" name="schoolid" required>
                                            <option value="">Select School</option>
                                            <?php
                                            if (canAccessAllCities()) {
                                                $schools = $pdo->query("SELECT id, location FROM schools WHERE id != 1 ORDER BY location ASC")->fetchAll();
                                            } elseif (isCityAdmin()) {
                                                $stmtSc = $pdo->prepare("SELECT id, location FROM schools WHERE idcity = :cityID AND id != 1 ORDER BY location ASC");
                                                $stmtSc->execute([':cityID' => $userCityID]);
                                                $schools = $stmtSc->fetchAll();
                                            } else {
                                                $stmtSc = $pdo->prepare("SELECT id, location FROM schools WHERE id = :schoolID");
                                                $stmtSc->execute([':schoolID' => $userSchoolID]);
                                                $schools = $stmtSc->fetchAll();
                                            }
                                            foreach ($schools as $s) {
                                                $selected = ($userSchoolID == $s->id) ? 'selected' : '';
                                                echo "<option value='" . e($s->id) . "' $selected>" . e($s->location) . "</option>";
                                            }
                                            ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="card-footer"><button type="submit" name="submit_report" class="btn btn-primary">Generate Report</button></div>
                            </form>
                        </div>
                    <?php else: 
                        // Processing Logic
                        $stmtEnrolled = $pdo->prepare("SELECT COUNT(*) as total FROM admissions WHERE idschool = :schoolID");
                        $stmtEnrolled->execute([':schoolID' => $schoolID]);
                        $studentEnrolled = (int)($stmtEnrolled->fetch()->total ?? 0);

                        $stmtFees = $pdo->prepare("SELECT SUM(IFNULL(v.total, 0)) as total_fee, SUM(IFNULL(v.grand_total, 0)) as total_paid 
                                                   FROM vouchers v 
                                                   JOIN admissions ad ON ad.idvoucher = v.id 
                                                   WHERE v.status = 1 AND ad.idschool = :schoolID");
                        $stmtFees->execute([':schoolID' => $schoolID]);
                        $feeRow = $stmtFees->fetch();
                        $totalFee  = (float)($feeRow->total_fee ?? 0);
                        $totalPaid = (float)($feeRow->total_paid ?? 0);

                        $stmtPnd = $pdo->prepare("SELECT COUNT(*) as total FROM admissions WHERE pickndrop > 0 AND idschool = :schoolID");
                        $stmtPnd->execute([':schoolID' => $schoolID]);
                        $pickdrop = (int)($stmtPnd->fetch()->total ?? 0);
                    ?>
                        <div class="card card-info">
                            <div class="card-header">
                                <h3 class="card-title">Income Summary: <?php echo e($schoolName); ?></h3>
                                <div class="card-tools no-print">
                                    <button onclick="window.location.href='RPTincomeSchool.php'" class="btn btn-tool"><i class="fas fa-sync"></i> New Search</button>
                                </div>
                            </div>
                            <div class="card-body" style="overflow-x:auto;">
                                <table id="schoolTable" class="table text-center table-bordered table-striped display cell-border" style="width: 100%;">
                                    <thead class="bg-dark">
                                        <tr>
                                            <th>Total Students Enrolled</th>
                                            <th>Total Fee (PKR)</th>
                                            <th>Total Paid (PKR)</th>
                                            <th>Discount Granted (PKR)</th>
                                            <th>Pick and Drop Enrolled</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr>
                                            <td><?php echo number_format($studentEnrolled); ?></td>
                                            <td><?php echo number_format($totalFee); ?></td>
                                            <td><strong><?php echo number_format($totalPaid); ?></strong></td>
                                            <td><?php echo number_format($totalFee - $totalPaid); ?></td>
                                            <td><?php echo number_format($pickdrop); ?></td>
                                        </tr>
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
            if ($('#schoolTable').length) {
                $('#schoolTable').DataTable({
                    dom: 'Bfrtip',
                    buttons: [
                        'copy', 'csv', 'excel',
                        {
                            extend: 'pdf',
                            orientation: 'landscape',
                            pageSize: 'A4',
                            title: 'Income Summary - <?php echo e($schoolName); ?>'
                        },
                        {
                            extend: 'print',
                            title: 'Income Summary - <?php echo e($schoolName); ?>'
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
