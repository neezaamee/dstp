<?php
session_start();
$pageTitle = "Add New Expense";
require_once 'connection.php';
require_once 'sessionSet.php';
require_once 'Functions.php';

require_permission('expense.general.create');

$userID = (int)($_SESSION['loginUserID'] ?? 0);
$userSchoolID = getCurrentSchoolID();
$userCityID   = getCurrentCityID();
$pdo = getPDO();
?>
<!DOCTYPE html>
<html>
<head>
    <?php include 'Head.php'; ?>
    <script>
      function toggleExpenseFields() {
        var category = document.getElementById("expensetype").value;
        var empName = document.getElementById("empCol");
        var vehicleCol = document.getElementById("vehicleCol");
        var petrolQuantityCol = document.getElementById("petrolQuantityCol");

        // RESET
        if (empName) empName.style.display = "none";
        if (vehicleCol) vehicleCol.style.display = "none";
        if (petrolQuantityCol) petrolQuantityCol.style.display = "none";

        if (category == "1") { // Petrol
          if (vehicleCol) vehicleCol.style.display = "block";
          if (petrolQuantityCol) petrolQuantityCol.style.display = "block";
        } else if (category == "2" || category == "4") { // Maintenance or Repair
          if (vehicleCol) vehicleCol.style.display = "block";
        } else if (category == "3") { // Salary
          if (empName) empName.style.display = "block";
        }
      }

      function togglePaymentFields() {
        var paymentMethod = document.getElementById("paymentmethod").value;
        var checkNoCol = document.getElementById("checkNoCol");
        var checkIssueCol = document.getElementById("checkIssueCol");

        if (paymentMethod == "1") {
          if (checkNoCol) checkNoCol.style.display = "none";
          if (checkIssueCol) checkIssueCol.style.display = "none";
        } else {
          if (checkNoCol) checkNoCol.style.display = "block";
          if (checkIssueCol) checkIssueCol.style.display = "block";
        }
      }

      window.onload = function() {
        toggleExpenseFields();
        togglePaymentFields();
      };
    </script>
</head>
<body class="hold-transition sidebar-mini layout-fixed">
  <div class="wrapper">
    <?php include('topNav.php') ?>
    <?php include('sidebar.php') ?>
    
    <div class="content-wrapper">
      <div class="content-header">
        <div class="container-fluid">
          <div class="row mb-2">
            <div class="col-sm-6"><h1 class="m-0 text-dark">Add New Expense</h1></div>
          </div>
        </div>
      </div>

      <section class="content">
        <div class="container-fluid">
          <div class="row">
            <div class="col-12">
              <div class="card card-primary">
                <div class="card-header"><h3 class="card-title">Add New Expense</h3></div>
                <div class="card-body">
                <?php
                if (isset($_POST['submit_expense'])) {
                    if (!isset($_POST['csrf']) || !verify_csrf_token($_POST['csrf'])) {
                        die("<div class='alert alert-danger'>Security Error: Invalid or missing CSRF token.</div>");
                    }

                    $Date = trim($_POST['date'] ?? date('Y-m-d'));
                    $idexpensetype = (int)($_POST['expensetype'] ?? 0);
                    $idvehicle = !empty($_POST['vehicleno']) ? (int)$_POST['vehicleno'] : null;
                    $petrol_quantity = !empty($_POST['petrolquantity']) ? (float)$_POST['petrolquantity'] : null;
                    $idstaff = !empty($_POST['empname']) ? (int)$_POST['empname'] : null;
                    $amount = (float)($_POST['amount'] ?? 0);
                    $description = trim($_POST['description'] ?? '');
                    $payment_method = (int)($_POST['paymentmethod'] ?? 1);
                    $check_no = !empty($_POST['checkno']) ? trim($_POST['checkno']) : null;
                    $issue_to = !empty($_POST['checkissueto']) ? trim($_POST['checkissueto']) : null;
                    $schoolID = isAdmin() ? (int)($_POST['schoolid'] ?? $userSchoolID) : $userSchoolID;

                    $data = [
                        'idexpensetype' => $idexpensetype,
                        'amount' => $amount,
                        'description' => $description,
                        'payment_method' => $payment_method,
                        'idschool' => $schoolID,
                        'idusers' => $userID,
                        'date' => $Date,
                        'status' => 'active'
                    ];

                    if ($idvehicle) $data['idvehicle'] = $idvehicle;
                    if ($petrol_quantity) $data['petrol_quantity'] = $petrol_quantity;
                    if ($idstaff) $data['idstaff'] = $idstaff;
                    if ($check_no) $data['check_no'] = $check_no;
                    if ($issue_to) $data['issue_to'] = $issue_to;

                    $expenseID = insertData('expenses', $data);
                    if ($expenseID) {
                        log_audit_event($userID, 'CREATE', 'expenses', $expenseID, "Added new expense: {$amount} PKR");
                        echo "<div class='alert alert-success'>Expense added successfully.</div>";
                    } else {
                        echo "<div class='alert alert-danger'>Error adding expense. Please check all fields.</div>";
                    }
                    echo "<script>setTimeout(function(){ window.location.href='newExpense.php'; }, 2000);</script>";

                } else {
                    ?>
                    <form role="form" method="post" action="newExpense.php">
                      <input type="hidden" name="csrf" value="<?php echo generate_csrf_token(); ?>">
                      <div class="form-row">
                        <div class="form-group col-md-3">
                          <label>Date</label>
                          <input type="date" class="form-control" name="date" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        <?php if (isAdmin()) { ?>
                        <div class="form-group col-md-3">
                          <label>School</label>
                          <select class="form-control" name="schoolid">
                            <?php
                            $stmtSchools = $pdo->query("SELECT id, location FROM schools WHERE id != 1 ORDER BY location ASC");
                            while($s = $stmtSchools->fetch()) {
                                echo "<option value='" . e($s->id) . "'>" . e($s->location) . "</option>";
                            }
                            ?>
                          </select>
                        </div>
                        <?php } else { ?>
                        <input type="hidden" name="schoolid" value="<?php echo e($userSchoolID); ?>">
                        <?php } ?>
                      </div>

                      <div class="form-row">
                        <div class="form-group col-md-12">
                          <label>Expense Type</label>
                          <select class="form-control" id="expensetype" name="expensetype" onchange="toggleExpenseFields();" required>
                            <?php echo expenseTypeList(); ?>
                          </select>
                        </div>
                      </div>

                      <div class="form-row">
                        <div class="form-group col-md-6" id="empCol" style="display:none;">
                          <label>Employee Name</label>
                          <select class="form-control" name="empname">
                            <option value="">Select Employee</option>
                            <?php
                            $stmtStaff = $pdo->prepare("SELECT id, fullname FROM staff WHERE idschool = :schoolID ORDER BY fullname ASC");
                            $stmtStaff->execute([':schoolID' => $userSchoolID]);
                            while($st = $stmtStaff->fetch()) {
                                echo "<option value='" . e($st->id) . "'>" . e($st->fullname) . "</option>";
                            }
                            ?>
                          </select>
                        </div>

                        <div class="form-group col-md-6" id="vehicleCol" style="display:none;">
                          <label>Vehicle No</label>
                          <select class="form-control" name="vehicleno">
                            <option value="">Select Vehicle</option>
                            <?php
                            $stmtVeh = $pdo->prepare("SELECT id, vehicleno, make FROM vehicles WHERE idschool = :schoolID ORDER BY vehicleno ASC");
                            $stmtVeh->execute([':schoolID' => $userSchoolID]);
                            while($v = $stmtVeh->fetch()) {
                                echo "<option value='" . e($v->id) . "'>" . e($v->vehicleno) . " - " . e($v->make) . "</option>";
                            }
                            ?>
                          </select>
                        </div>

                        <div class="form-group col-md-6" id="petrolQuantityCol" style="display:none;">
                          <label>Petrol Quantity (Liters)</label>
                          <input type="number" step="0.01" class="form-control" name="petrolquantity" placeholder="Quantity">
                        </div>
                      </div>

                      <div class="form-row">
                        <div class="form-group col-md-6" id="amountCol">
                          <label>Amount</label>
                          <input type="number" step="0.01" class="form-control" name="amount" placeholder="Amount" required>
                        </div>

                        <div class="form-group col-md-6">
                          <label>Payment Method</label>
                          <select class="form-control" id="paymentmethod" name="paymentmethod" onchange="togglePaymentFields();" required>
                            <option value="1">Cash</option>
                            <option value="2">Cheque</option>
                          </select>
                        </div>
                      </div>

                      <div class="form-row">
                        <div class="form-group col-md-6" id="checkNoCol" style="display:none;">
                          <label>Cheque No</label>
                          <input type="text" class="form-control" name="checkno" placeholder="Cheque Number">
                        </div>

                        <div class="form-group col-md-6" id="checkIssueCol" style="display:none;">
                          <label>Cheque Issued To</label>
                          <input type="text" class="form-control" name="checkissueto" placeholder="Name">
                        </div>
                      </div>

                      <div class="form-row">
                        <div class="form-group col-md-12" id="descriptionCol">
                          <label>Description</label>
                          <textarea class="form-control" name="description" rows="3" placeholder="Enter Description"></textarea>
                        </div>
                      </div>

                      <button type="submit" name="submit_expense" class="btn btn-primary">Save Expense</button>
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
