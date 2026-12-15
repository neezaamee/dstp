<?php
session_start();
$pageTitle = "Add Petrol Expense";
require_once('connection.php');
require_once('sessionSet.php');
require_once('Functions.php');

require_permission('expense.petrol.create');

$userID = (int)($_SESSION['loginUserID'] ?? 0);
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
                        <div class="col-sm-6"><h1 class="m-0 text-dark">Add Petrol Expense</h1></div>
                    </div>
                </div>
            </div>

            <section class="content">
                <div class="container-fluid">
                    <div class="row">
                        <div class="col-12">
                            <div class="card card-primary">
                                <div class="card-header"><h3 class="card-title">Petrol / Diesel Expense Form</h3></div>
                                <div class="card-body">
                                <?php
                                if (isset($_POST['submit_petrol'])) {
                                    if (!isset($_POST['csrf']) || !verify_csrf_token($_POST['csrf'])) {
                                        die("<div class='alert alert-danger'>Security Error: Invalid or missing CSRF token.</div>");
                                    }

                                    $Date = trim($_POST['date'] ?? date('Y-m-d'));
                                    $Type = trim($_POST['type'] ?? 'Petrol');
                                    $slipNo = trim($_POST['slipno'] ?? '');
                                    $Quantity = (float)($_POST['quantity'] ?? 0);
                                    $salePrice = (float)($_POST['saleprice'] ?? 0);
                                    $Amount = (float)($_POST['amount'] ?? 0);
                                    $Description = trim($_POST['description'] ?? '');
                                    $schoolID = isAdmin() ? (int)($_POST['schoolid'] ?? $userSchoolID) : $userSchoolID;

                                    if (newPetrolExpense($Type, $slipNo, $Quantity, $salePrice, $Amount, $Date, $Description, $schoolID, $userID)) {
                                        log_audit_event($userID, 'CREATE', 'expenses', 0, "Added petrol expense: {$Quantity}L ({$Amount} PKR)");
                                        echo "<div class='alert alert-success'>Petrol expense added successfully.</div>";
                                    } else {
                                        echo "<div class='alert alert-danger'>Error adding petrol expense. Please check input values.</div>";
                                    }
                                    echo "<script>setTimeout(function(){ window.location.href='newPetrolExpense.php'; }, 2000);</script>";

                                } else {
                                    ?>
                                    <form role="form" method="post" action="newPetrolExpense.php">
                                        <input type="hidden" name="csrf" value="<?php echo generate_csrf_token(); ?>">
                                        <div class="form-row">
                                            <div class="form-group col-md-3">
                                                <label>Date</label>
                                                <input type="date" class="form-control" name="date" value="<?php echo date('Y-m-d'); ?>" required autofocus>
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
                                            <div class="form-group col-md-6">
                                                <label>Fuel Type</label>
                                                <select class="form-control" name="type" required>
                                                    <option value="Petrol">Petrol</option>
                                                    <option value="Diesel">Diesel</option>
                                                </select>
                                            </div>
                                            <div class="form-group col-md-6">
                                                <label>Slip No</label>
                                                <input type="text" class="form-control" name="slipno" placeholder="Enter Slip #">
                                            </div>
                                        </div>

                                        <div class="form-row">
                                            <div class="form-group col-md-4">
                                                <label>Quantity (Liters)</label>
                                                <input type="number" step="0.01" class="form-control" name="quantity" id="fuel_qty" onkeyup="calcAmount()" required>
                                            </div>
                                            <div class="form-group col-md-4">
                                                <label>Price / Liter</label>
                                                <input type="number" step="0.01" class="form-control" name="saleprice" id="fuel_price" onkeyup="calcAmount()" required>
                                            </div>
                                            <div class="form-group col-md-4">
                                                <label>Total Amount</label>
                                                <input type="number" step="0.01" class="form-control" name="amount" id="fuel_amount" readonly>
                                            </div>
                                        </div>

                                        <div class="form-row">
                                            <div class="form-group col-md-12">
                                                <label>Description</label>
                                                <textarea class="form-control" name="description" rows="3" placeholder="Enter description / remarks"></textarea>
                                            </div>
                                        </div>

                                        <button type="submit" name="submit_petrol" class="btn btn-primary">Save Expense</button>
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
    <script>
        function calcAmount() {
            var qty = parseFloat(document.getElementById('fuel_qty').value) || 0;
            var price = parseFloat(document.getElementById('fuel_price').value) || 0;
            document.getElementById('fuel_amount').value = (qty * price).toFixed(2);
        }
    </script>
</body>
</html>