<?php
session_start();
$pageTitle = "School Expense Report";
require_once('connection.php');
require_once('sessionSet.php');
require_once('Functions.php');

require_permission('report.expense.school');

$pdo          = getPDO();
$userSchoolID = getCurrentSchoolID();
$userCityID   = getCurrentCityID();
$isAdmin      = canAccessAllCities();

$show_report  = false;
$schoolID     = 0;
$schoolName   = "";
$allDates     = false;
$firstDate    = date('Y-m-01');
$secondDate   = date('Y-m-d');

if (isset($_POST['submit_report'])) {
    if (!isset($_POST['csrf']) || !verify_csrf_token($_POST['csrf'])) {
        die("<div class='alert alert-danger'>Security Error: Invalid or missing CSRF token.</div>");
    }

    $schoolID = (int)($_POST['schoolid'] ?? 0);
    $allDates = isset($_POST['all_dates']);
    $firstDate = trim($_POST['firstdate'] ?? date('Y-m-01'));
    $secondDate = trim($_POST['seconddate'] ?? date('Y-m-d'));

    $School = schoolByID($schoolID);
    if (!$School) {
        die("<div class='alert alert-danger'>Invalid School selected.</div>");
    }

    // Strict multi-tenant data isolation: City Admin cannot access schools outside their city, Incharge cannot access other schools
    if (!canAccessAllCities()) {
        if (isCityAdmin()) {
            if ((int)$School->idcity !== (int)$userCityID) {
                die("<div class='alert alert-danger'>Security Error: You are not authorized to view expenses for branches outside your assigned city.</div>");
            }
        } else {
            if ((int)$schoolID !== (int)$userSchoolID) {
                die("<div class='alert alert-danger'>Security Error: You are not authorized to view expenses for other branches.</div>");
            }
        }
    }

    $schoolName = $School->location;
    $show_report = true;
}

function formatExpensePaymentMethod($method, $checkNo = '') {
    if ($method == 1 || strtolower((string)$method) === 'cash') return 'Cash';
    if ($method == 2 || strtolower((string)$method) === 'cheque' || strtolower((string)$method) === 'check') {
        return 'Cheque' . (!empty($checkNo) ? " (" . e($checkNo) . ")" : '');
    }
    if ($method == 3 || strtolower((string)$method) === 'online' || strtolower((string)$method) === 'bank') {
        return 'Online Transfer';
    }
    return !empty($method) ? e($method) : 'Cash';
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
                    <div class="row mb-2">
                        <div class="col-sm-6">
                            <h1 class="m-0 text-dark"><i class="fas fa-file-invoice-dollar text-warning mr-2"></i>Expense by Branch</h1>
                        </div>
                    </div>
                </div>
            </div>

            <section class="content">
                <div class="container-fluid">
                    <?php if (!$show_report): ?>
                        <div class="card card-primary card-outline shadow-sm">
                            <div class="card-header">
                                <h3 class="card-title font-weight-bold"><i class="fas fa-filter mr-2"></i>Select School & Date Range</h3>
                            </div>
                            <form role="form" method="post" action="RPTexpenseSchool.php">
                                <input type="hidden" name="csrf" value="<?php echo generate_csrf_token(); ?>">
                                <div class="card-body">
                                    <div class="form-row">
                                        <div class="form-group col-md-4">
                                            <label class="font-weight-bold">School Branch <span class="text-danger">*</span></label>
                                            <select class="form-control" name="schoolid" required>
                                                <option value="">-- Select Branch --</option>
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
                                        <div class="form-group col-md-3">
                                            <label class="font-weight-bold">From Date</label>
                                            <input type="date" class="form-control" name="firstdate" id="firstdate" value="<?php echo date('Y-m-01'); ?>">
                                        </div>
                                        <div class="form-group col-md-3">
                                            <label class="font-weight-bold">To Date</label>
                                            <input type="date" class="form-control" name="seconddate" id="seconddate" value="<?php echo date('Y-m-d'); ?>">
                                        </div>
                                        <div class="form-group col-md-2 d-flex align-items-end">
                                            <div class="form-check mb-2">
                                                <input type="checkbox" class="form-check-input" id="all_dates" name="all_dates" value="1">
                                                <label class="form-check-label font-weight-bold" for="all_dates">All Dates (Lifetime)</label>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="card-footer bg-light">
                                    <button type="submit" name="submit_report" class="btn btn-primary px-4">
                                        <i class="fas fa-search mr-1"></i> Generate Report
                                    </button>
                                </div>
                            </form>
                        </div>
                    <?php else: 
                        // Fetch Summary Data by Expense Type
                        $types = $pdo->query("SELECT id, type FROM expensetypes ORDER BY id ASC")->fetchAll();
                        
                        $summaryRows = [];
                        $grandTotal = 0;
                        
                        foreach ($types as $t) {
                            $typeID = (int)$t->id;
                            $sqlSum = "SELECT SUM(e.amount) as total 
                                       FROM expenses e 
                                       WHERE e.idschool = :schoolID 
                                         AND e.idexpensetype = :typeID 
                                         AND e.status = 1";
                            $paramsSum = [
                                ':schoolID' => $schoolID,
                                ':typeID'   => $typeID,
                            ];

                            if (!$allDates) {
                                $sqlSum .= " AND DATE(e.date) BETWEEN :firstDate AND :secondDate";
                                $paramsSum[':firstDate'] = $firstDate;
                                $paramsSum[':secondDate'] = $secondDate;
                            }

                            $stmtSum = $pdo->prepare($sqlSum);
                            $stmtSum->execute($paramsSum);
                            $catTotal = (float)($stmtSum->fetch()->total ?? 0);

                            if ($catTotal > 0) {
                                $summaryRows[] = [
                                    'type' => $t->type,
                                    'total' => $catTotal
                                ];
                                $grandTotal += $catTotal;
                            }
                        }

                        // Fetch Detailed Transaction Rows
                        $sqlDet = "SELECT 
                                       e.*, 
                                       t.type as category_name, 
                                       v.vehicleno,
                                       st.fullname as staff_name,
                                       u.username
                                   FROM expenses e 
                                   JOIN expensetypes t ON e.idexpensetype = t.id 
                                   LEFT JOIN vehicles v ON e.idvehicle = v.id
                                   LEFT JOIN staff st ON e.idstaff = st.id
                                   LEFT JOIN users u ON e.idusers = u.id
                                   WHERE e.idschool = :schoolID 
                                     AND e.status = 1";
                        $paramsDet = [':schoolID' => $schoolID];

                        if (!$allDates) {
                            $sqlDet .= " AND DATE(e.date) BETWEEN :firstDate AND :secondDate";
                            $paramsDet[':firstDate'] = $firstDate;
                            $paramsDet[':secondDate'] = $secondDate;
                        }

                        $sqlDet .= " ORDER BY e.date DESC, e.id DESC";
                        $stmtDet = $pdo->prepare($sqlDet);
                        $stmtDet->execute($paramsDet);
                        $detailedRows = $stmtDet->fetchAll();

                        $dateRangeLabel = $allDates 
                            ? "All Dates (Lifetime)" 
                            : date("d-M-Y", strtotime($firstDate)) . " to " . date("d-M-Y", strtotime($secondDate));
                    ?>
                        <!-- Summary Card -->
                        <div class="card card-info card-outline shadow-sm mb-4">
                            <div class="card-header">
                                <h3 class="card-title font-weight-bold">
                                    <i class="fas fa-chart-pie mr-2"></i>Expense Summary: <?= e($schoolName); ?> 
                                    <span class="badge badge-light border ml-2"><?= e($dateRangeLabel); ?></span>
                                </h3>
                                <div class="card-tools no-print">
                                    <button onclick="window.location.href='RPTexpenseSchool.php'" class="btn btn-sm btn-outline-secondary">
                                        <i class="fas fa-sync mr-1"></i> New Search
                                    </button>
                                </div>
                            </div>
                            <div class="card-body" style="overflow-x:auto;">
                                <?php if (!empty($summaryRows)): ?>
                                    <table id="summaryTable" class="table text-center table-bordered table-striped display cell-border" style="width: 100%;">
                                        <thead class="bg-dark">
                                            <tr>
                                                <th style="width: 10%;">#</th>
                                                <th class="text-left">Expense Category</th>
                                                <th style="width: 30%;">Total Amount (PKR)</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php $serial = 1; foreach ($summaryRows as $row): ?>
                                                <tr>
                                                    <td><?= $serial++; ?></td>
                                                    <td class="text-left font-weight-bold"><?= e($row['type']); ?></td>
                                                    <td class="font-weight-bold">Rs. <?= number_format($row['total']); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                        <tfoot>
                                            <tr style="background:#f4f6f9; font-weight:bold; font-size:1.05rem;">
                                                <td></td>
                                                <td class="text-left">Grand Total</td>
                                                <td class="text-danger">Rs. <?= number_format($grandTotal); ?></td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                <?php else: ?>
                                    <div class="alert alert-info mb-0">
                                        <i class="fas fa-info-circle mr-2"></i>No expense records found for <strong><?= e($schoolName); ?></strong> within the selected timeframe (<?= e($dateRangeLabel); ?>).
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Detailed Breakdown Card -->
                        <?php if (!empty($detailedRows)): ?>
                            <div class="card card-danger card-outline shadow-sm">
                                <div class="card-header">
                                    <h3 class="card-title font-weight-bold">
                                        <i class="fas fa-list-ul mr-2"></i>Detailed Expense Transactions (<?= count($detailedRows); ?> records)
                                    </h3>
                                </div>
                                <div class="card-body" style="overflow-x:auto;">
                                    <table id="detailedTable" class="table text-center table-bordered table-striped display cell-border table-sm" style="width: 100%;">
                                        <thead class="bg-danger">
                                            <tr>
                                                <th>#</th>
                                                <th>Date</th>
                                                <th>Category</th>
                                                <th>Vehicle / Liters</th>
                                                <th>Issued To</th>
                                                <th>Payment Method</th>
                                                <th class="text-left">Description</th>
                                                <th>Amount (PKR)</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php $serialDet = 1; foreach ($detailedRows as $r): ?>
                                                <tr>
                                                    <td><?= $serialDet++; ?></td>
                                                    <td><?= !empty($r->date) ? date('d-M-Y', strtotime($r->date)) : 'N/A'; ?></td>
                                                    <td><span class="badge badge-secondary"><?= e($r->category_name); ?></span></td>
                                                    <td>
                                                        <?php 
                                                        if (!empty($r->vehicleno)) {
                                                            echo e($r->vehicleno);
                                                            if (!empty($r->petrol_quantity)) {
                                                                echo " (" . e($r->petrol_quantity) . " L)";
                                                            }
                                                        } else {
                                                            echo "-";
                                                        }
                                                        ?>
                                                    </td>
                                                    <td><?= e($r->issue_to ?: ($r->staff_name ?: '-')); ?></td>
                                                    <td><?= formatExpensePaymentMethod($r->payment_method, $r->check_no); ?></td>
                                                    <td class="text-left"><?= e($r->description ?: '-'); ?></td>
                                                    <td class="font-weight-bold">Rs. <?= number_format((float)$r->amount); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                        <tfoot>
                                            <tr style="background:#f4f6f9; font-weight:bold;">
                                                <td colspan="7" class="text-right">Total:</td>
                                                <td class="text-danger font-weight-bold">Rs. <?= number_format($grandTotal); ?></td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            </div>
                        <?php endif; ?>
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
                            orientation: 'portrait',
                            pageSize: 'A4',
                            title: 'Expense Summary - <?= e($schoolName); ?> (<?= e($dateRangeLabel ?? ""); ?>)'
                        },
                        {
                            extend: 'print',
                            title: 'Expense Summary - <?= e($schoolName); ?> (<?= e($dateRangeLabel ?? ""); ?>)'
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
                            title: 'Detailed Expenses - <?= e($schoolName); ?> (<?= e($dateRangeLabel ?? ""); ?>)'
                        },
                        {
                            extend: 'print',
                            title: 'Detailed Expenses - <?= e($schoolName); ?> (<?= e($dateRangeLabel ?? ""); ?>)'
                        }
                    ],
                    pageLength: 25,
                    ordering: true,
                    info: true,
                    searching: true,
                    responsive: true
                });
            }

            // Disable date inputs when All Dates is checked
            $('#all_dates').on('change', function() {
                var checked = $(this).is(':checked');
                $('#firstdate').prop('disabled', checked);
                $('#seconddate').prop('disabled', checked);
            });
        });
    </script>
</body>
</html>
