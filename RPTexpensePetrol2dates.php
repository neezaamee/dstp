<?php
session_start();
$pageTitle = "Gasoline Expense Report";
require_once('connection.php');
require_once('sessionSet.php');
require_once('Functions.php');

if (isDEO()) {
    echo "<script>alert('You are not authorized to view this page'); window.location.href = 'index.php';</script>";
    exit();
}

$userID       = $_SESSION['loginUserID'] ?? 0;
$userSchoolID = getCurrentSchoolID();
$userCityID   = getCurrentCityID();
$isAdmin      = canAccessAllCities();
$pdo          = getPDO();

$show_report = false;
$firstDate = date('Y-m-d');
$secondDate = date('Y-m-d');

if (isset($_POST['submit'])) {
    if (!isset($_POST['csrf']) || !verify_csrf_token($_POST['csrf'])) {
        die("<div class='alert alert-danger'>Security Error: Invalid or missing CSRF token.</div>");
    }

    $firstDate = trim($_POST['firstdate'] ?? date('Y-m-01'));
    $secondDate = trim($_POST['seconddate'] ?? date('Y-m-d'));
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
                    <div class="row mb-2"><div class="col-sm-6"><h1 class="m-0 text-dark">Gasoline / Fuel Expense Report</h1></div></div>
                </div>
            </div>

            <section class="content">
                <div class="container-fluid">
                    <?php if (!$show_report): ?>
                        <div class="card card-primary">
                            <div class="card-header"><h3 class="card-title">Select Date Range</h3></div>
                            <form role="form" method="post" action="RPTexpensePetrol2dates.php">
                                <input type="hidden" name="csrf" value="<?php echo generate_csrf_token(); ?>">
                                <div class="card-body">
                                    <div class="form-row">
                                        <div class="form-group col-md-6">
                                            <label>From Date</label>
                                            <input type="date" class="form-control" name="firstdate" required value="<?php echo date('Y-m-01'); ?>">
                                        </div>
                                        <div class="form-group col-md-6">
                                            <label>To Date</label>
                                            <input type="date" class="form-control" name="seconddate" required value="<?php echo date('Y-m-d'); ?>">
                                        </div>
                                    </div>
                                </div>
                                <div class="card-footer"><button type="submit" name="submit" class="btn btn-primary">Generate Report</button></div>
                            </form>
                        </div>
                    <?php else: ?>
                        <div class="card card-info">
                            <div class="card-header">
                                <h3 class="card-title">Gasoline Expenses: <?php echo e(date("d-M-Y", strtotime($firstDate)) . " to " . date("d-M-Y", strtotime($secondDate))); ?></h3>
                                <div class="card-tools no-print">
                                    <button onclick="window.location.href='RPTexpensePetrol2dates.php'" class="btn btn-tool"><i class="fas fa-sync"></i> New Search</button>
                                </div>
                            </div>
                            <div class="card-body" style="overflow-x:auto;">
                                <table id="gasolineTable" class="table text-center table-bordered table-striped display cell-border" style="width: 100%;">
                                    <thead class="bg-dark">
                                        <tr>
                                            <th>#</th>
                                            <?php if ($isAdmin || isCityAdmin()) echo "<th>School</th>"; ?>
                                            <th>Date</th>
                                            <th>Type</th>
                                            <th>Slip #</th>
                                            <th>Quantity (L)</th>
                                            <th>Price/L (PKR)</th>
                                            <th>Total (PKR)</th>
                                            <th>Description</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $serial = 1;
                                        $grandTotal = 0;
                                        
                                        $sql = "SELECT ep.*, s.location as school_name 
                                                FROM expensepetrol ep
                                                JOIN schools s ON ep.idschool = s.id
                                                WHERE DATE(ep.date) BETWEEN :firstDate AND :secondDate";
                                        $params = [
                                            ':firstDate'  => $firstDate,
                                            ':secondDate' => $secondDate,
                                        ];

                                        if (canAccessAllCities()) {
                                            // Super Admin: Punjab-wide
                                        } elseif (isCityAdmin()) {
                                            // City Admin: all schools in assigned city
                                            $sql .= " AND s.idcity = :cityID";
                                            $params[':cityID'] = $userCityID;
                                        } else {
                                            // Incharge & DEO: strictly assigned school
                                            $sql .= " AND ep.idschool = :schoolID";
                                            $params[':schoolID'] = $userSchoolID;
                                        }

                                        $sql .= " ORDER BY ep.date DESC";
                                        $stmt = $pdo->prepare($sql);
                                        $stmt->execute($params);
                                        $rows = $stmt->fetchAll();

                                        foreach ($rows as $row) {
                                            $amt = (float)$row->amount;
                                            $grandTotal += $amt;
                                            ?>
                                            <tr>
                                                <td><?php echo e($serial++); ?></td>
                                                <?php if ($isAdmin || isCityAdmin()) echo "<td>" . e($row->school_name) . "</td>"; ?>
                                                <td><?php echo e(date("d-M-Y", strtotime($row->date))); ?></td>
                                                <td><span class="badge badge-info"><?php echo e($row->type); ?></span></td>
                                                <td><?php echo e($row->slipno); ?></td>
                                                <td><?php echo e($row->quantity); ?></td>
                                                <td><?php echo e(number_format((float)$row->saleprice, 2)); ?></td>
                                                <td><strong><?php echo number_format($amt); ?></strong></td>
                                                <td class="text-left"><?php echo e($row->description); ?></td>
                                            </tr>
                                            <?php
                                        }
                                        ?>
                                    </tbody>
                                    <tfoot>
                                        <tr style="background: #eee; font-weight: bold;">
                                            <td></td>
                                            <?php if ($isAdmin || isCityAdmin()) echo "<td></td>"; ?>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td class="text-right">Grand Total:</td>
                                            <td><strong><?php echo number_format($grandTotal); ?> PKR</strong></td>
                                            <td></td>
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
            if ($('#gasolineTable').length) {
                $('#gasolineTable').DataTable({
                    dom: 'Bfrtip',
                    buttons: [
                        'copy', 'csv', 'excel',
                        {
                            extend: 'pdf',
                            orientation: 'landscape',
                            pageSize: 'A4',
                            title: 'Gasoline Expenses (<?php echo e(date("d-M-Y", strtotime($firstDate)) . " to " . date("d-M-Y", strtotime($secondDate))); ?>)'
                        },
                        {
                            extend: 'print',
                            title: 'Gasoline Expenses (<?php echo e(date("d-M-Y", strtotime($firstDate)) . " to " . date("d-M-Y", strtotime($secondDate))); ?>)'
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
