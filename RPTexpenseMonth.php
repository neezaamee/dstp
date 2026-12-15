<?php
session_start();
$pageTitle = "Monthly Expense Report";
require_once('connection.php');
require_once('sessionSet.php');
require_once('Functions.php');

require_permission('report.expense.month');

$userID       = $_SESSION['loginUserID'] ?? 0;
$userSchoolID = getCurrentSchoolID();
$userCityID   = getCurrentCityID();
$isAdmin      = canAccessAllCities();
$pdo          = getPDO();

$show_report = false;
$Month = (int)date('m');
$Year  = (int)date('Y');
$MonthName = "";

if (isset($_POST['submit'])) {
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
                    <div class="row mb-2"><div class="col-sm-6"><h1 class="m-0 text-dark">Monthly Expense Report</h1></div></div>
                </div>
            </div>

            <section class="content">
                <div class="container-fluid">
                    <?php if (!$show_report): ?>
                        <div class="card card-primary">
                            <div class="card-header"><h3 class="card-title">Select Month & Year</h3></div>
                            <form role="form" method="post" action="RPTexpenseMonth.php">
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
                                <div class="card-footer"><button type="submit" name="submit" class="btn btn-primary">Generate Report</button></div>
                            </form>
                        </div>
                    <?php else: ?>
                        <div class="card card-info">
                            <div class="card-header">
                                <h3 class="card-title">Expense Summary: <?php echo e($MonthName . " " . $Year); ?></h3>
                                <div class="card-tools no-print">
                                    <button onclick="window.location.href='RPTexpenseMonth.php'" class="btn btn-tool"><i class="fas fa-sync"></i> New Search</button>
                                </div>
                            </div>
                            <div class="card-body" style="overflow-x:auto;">
                                <table id="summaryTable" class="table text-center table-bordered table-striped display cell-border" style="width: 100%;">
                                    <thead class="bg-dark">
                                        <tr>
                                            <th>#</th>
                                            <th>Expense Category</th>
                                            <th>Total Amount (PKR)</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $serial = 1;
                                        $grandTotal = 0;
                                        
                                        $types = $pdo->query("SELECT id, type FROM expensetypes ORDER BY id ASC")->fetchAll();
                                        foreach ($types as $t) {
                                            $typeID = (int)$t->id;
                                            
                                            $sqlSum = "SELECT SUM(e.amount) as total 
                                                       FROM expenses e 
                                                       JOIN schools sc ON e.idschool = sc.id
                                                       WHERE e.idexpensetype = :typeID 
                                                       AND MONTH(e.date) = :month 
                                                       AND YEAR(e.date) = :year";
                                            $paramsSum = [
                                                ':typeID' => $typeID,
                                                ':month'  => $Month,
                                                ':year'   => $Year,
                                            ];

                                            if (canAccessAllCities()) {
                                                // Super Admin: Punjab-wide
                                            } elseif (isCityAdmin()) {
                                                // City Admin: all schools in assigned city
                                                $sqlSum .= " AND sc.idcity = :cityID";
                                                $paramsSum[':cityID'] = $userCityID;
                                            } else {
                                                // Incharge & DEO: strictly assigned school
                                                $sqlSum .= " AND e.idschool = :schoolID";
                                                $paramsSum[':schoolID'] = $userSchoolID;
                                            }

                                            $stmtSum = $pdo->prepare($sqlSum);
                                            $stmtSum->execute($paramsSum);
                                            $total = (float)($stmtSum->fetch()->total ?? 0);

                                            if ($total > 0) {
                                                echo "<tr>";
                                                echo "<td>" . e($serial++) . "</td>";
                                                echo "<td class='text-left font-weight-bold'>" . e($t->type) . "</td>";
                                                echo "<td>" . number_format($total) . "</td>";
                                                echo "</tr>";
                                                $grandTotal += $total;
                                            }
                                        }
                                        ?>
                                    </tbody>
                                    <tfoot>
                                        <tr style="background:#eee; font-weight:bold;">
                                            <td></td>
                                            <td>Grand Total</td>
                                            <td><?php echo number_format($grandTotal); ?> PKR</td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>

                        <div class="card card-danger mt-4">
                            <div class="card-header"><h3 class="card-title">Monthly Detailed Expenses</h3></div>
                            <div class="card-body" style="overflow-x:auto;">
                                <table id="detailedTable" class="table text-center table-bordered table-striped display cell-border table-sm" style="width: 100%;">
                                    <thead class="bg-danger">
                                        <tr>
                                            <th>#</th>
                                            <?php if ($isAdmin || isCityAdmin()) echo "<th>School</th>"; ?>
                                            <th>Date</th>
                                            <th>Category</th>
                                            <th>Description</th>
                                            <th>Amount (PKR)</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $sqlDet = "SELECT e.*, t.type as category_name, sc.location as school_name 
                                                   FROM expenses e 
                                                   JOIN expensetypes t ON e.idexpensetype = t.id 
                                                   JOIN schools sc ON e.idschool = sc.id
                                                   WHERE MONTH(e.date) = :month 
                                                   AND YEAR(e.date) = :year";
                                        $paramsDet = [':month' => $Month, ':year' => $Year];

                                        if (canAccessAllCities()) {
                                            // Super Admin: Punjab-wide
                                        } elseif (isCityAdmin()) {
                                            // City Admin: all schools in assigned city
                                            $sqlDet .= " AND sc.idcity = :cityID";
                                            $paramsDet[':cityID'] = $userCityID;
                                        } else {
                                            // Incharge & DEO: strictly assigned school
                                            $sqlDet .= " AND e.idschool = :schoolID";
                                            $paramsDet[':schoolID'] = $userSchoolID;
                                        }

                                        $sqlDet .= " ORDER BY e.date DESC, e.id DESC";
                                        $stmtDet = $pdo->prepare($sqlDet);
                                        $stmtDet->execute($paramsDet);
                                        $rows = $stmtDet->fetchAll();

                                        $serial = 1;
                                        foreach ($rows as $r) {
                                            echo "<tr>";
                                            echo "<td>" . e($serial++) . "</td>";
                                            if ($isAdmin || isCityAdmin()) echo "<td>" . e($r->school_name) . "</td>";
                                            echo "<td>" . e(date('d-M-Y', strtotime($r->date))) . "</td>";
                                            echo "<td><span class='badge badge-secondary'>" . e($r->category_name) . "</span></td>";
                                            echo "<td class='text-left'>" . e($r->description) . "</td>";
                                            echo "<td><strong>" . number_format((float)$r->amount) . "</strong></td>";
                                            echo "</tr>";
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
                            title: 'Expense Summary (<?php echo e($MonthName . " " . $Year); ?>)'
                        },
                        {
                            extend: 'print',
                            title: 'Expense Summary (<?php echo e($MonthName . " " . $Year); ?>)'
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
                            title: 'Monthly Detailed Expenses (<?php echo e($MonthName . " " . $Year); ?>)'
                        },
                        {
                            extend: 'print',
                            title: 'Monthly Detailed Expenses (<?php echo e($MonthName . " " . $Year); ?>)'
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
