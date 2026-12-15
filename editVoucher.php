<?php
session_start();
require_once('connection.php');
require_once('sessionSet.php');
require_once('Functions.php');

use App\Database;
use App\Models\User;
use App\Models\School;
use App\Models\Student;
use App\Models\Course;
use App\Models\Voucher;
use App\Services\PsidGenerator;

// 1. Authorization Check: Governed strictly by dynamic RBAC permission 'desk.voucher.modify'
require_permission('desk.voucher.modify');

$userID = $_SESSION['loginUserID'] ?? 0;
$userSchoolID = getCurrentSchoolID();
$userCityID   = getCurrentCityID();
$currentSchool = schoolByID($userSchoolID);
$schoolName = $currentSchool->location ?? 'Headquarters';

$error_msg = "";
$success_msg = "";
$voucher = null;
$student = null;
$school = null;
$course = null;

// Determine voucher number from GET or POST
$vouchernoInput = $_POST['voucherno'] ?? $_GET['voucherno'] ?? '';
$vouchernoInput = trim(CleanData($vouchernoInput));

// 2. Handle Modification Form Submission
if (isset($_POST['update_voucher'])) {
    if (!isset($_POST['csrf']) || !verify_csrf_token($_POST['csrf'])) {
        $error_msg = "Security Error: Invalid or missing CSRF token.";
    } else {
        $voucherID = (int) CleanData($_POST['voucher_id']);
        $voucher = Voucher::find($voucherID);

        if (!$voucher) {
            $error_msg = "Voucher not found.";
        } elseif (!canUserModifyVoucherObject($voucher)) {
            $error_msg = "Access Denied: This voucher belongs to a branch outside your authorized jurisdiction.";
        } elseif ((int)$voucher->status === 1) {
            $error_msg = "Action Forbidden: This voucher is already marked as PAID. Paid vouchers cannot be modified.";
        } else {
            $newIssueDate = CleanData($_POST['issue_date']);
            $remarks = CleanData($_POST['remarks'] ?? '');

            if (empty($newIssueDate) || !strtotime($newIssueDate)) {
                $error_msg = "Please provide a valid issue date.";
            } else {
                $oldCreatedAt = $voucher->created_at;
                $oldIssueDate = date('Y-m-d', strtotime($oldCreatedAt));
                $newTimestamp = $newIssueDate . ' ' . date('H:i:s');
                $finalRemarks = (isset($remarks) && trim($remarks) !== '') ? trim($remarks) : ($voucher->remarks ?? null);
                
                // Update database using PDO Prepared Statements
                $pdo = Database::pdo();
                $stmt = $pdo->prepare("UPDATE vouchers SET created_at = :created_at, remarks = :remarks WHERE id = :id");
                $res = $stmt->execute([
                    ':created_at' => $newTimestamp,
                    ':remarks'    => $finalRemarks,
                    ':id'         => $voucher->id
                ]);

                if ($res) {
                    $newDueDate = PsidGenerator::getDueDate($newTimestamp);
                    log_audit_event($userID, 'UPDATE', 'vouchers', $voucher->vouchernumber, "Issue date modified from {$oldIssueDate} to {$newIssueDate}. New calculated due date: {$newDueDate}. Remarks: {$remarks}");
                    
                    // Re-fetch updated voucher
                    $voucher = Voucher::find($voucher->id);
                    $success_msg = "Voucher issue date updated successfully! The due date is now dynamically set to <strong>{$newDueDate}</strong>.";
                } else {
                    $error_msg = "Database update error while saving voucher.";
                }
            }
        }
    }
}

// 3. Load Voucher details if voucherno is present
if (!empty($vouchernoInput)) {
    $voucher = Voucher::findByNo($vouchernoInput);

    if (!$voucher) {
        $error_msg = "No voucher found matching '<strong>" . e($vouchernoInput) . "</strong>'.";
    } elseif (!canUserModifyVoucherObject($voucher)) {
        $error_msg = "Access Denied: Voucher '<strong>" . e($vouchernoInput) . "</strong>' belongs to a school outside your city/jurisdiction.";
        $voucher = null;
    } else {
        $student = Student::find($voucher->idstudent);
        $school = School::find($voucher->idschool);
        $course = Course::find($voucher->idcourse);
    }
}

$dueDaysConfig = (int) (PsidGenerator::getConfig()['due_date_days'] ?? 4);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php include('Head.php'); ?>
    <title>Modify Voucher - <?= e($schoolName); ?></title>
    <style>
        .voucher-header-card {
            background: linear-gradient(135deg, #1f2937, #111827);
            color: #ffffff;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 20px;
        }
        .psid-badge {
            font-size: 1.15rem;
            letter-spacing: 1.5px;
            background: #f59e0b;
            color: #000;
            padding: 5px 12px;
            border-radius: 4px;
            font-weight: bold;
        }
        .preview-box {
            background-color: #f8fafc;
            border: 1px dashed #cbd5e1;
            border-radius: 6px;
            padding: 15px;
            margin-top: 15px;
        }
    </style>
</head>
<body class="hold-transition sidebar-mini layout-fixed">
<div class="wrapper">
    <?php include('topNav.php'); ?>
    <?php include('sidebar.php'); ?>

    <div class="content-wrapper">
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h1 class="m-0 text-dark">Modify Fee Voucher</h1>
                    </div>
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                            <li class="breadcrumb-item active">Modify Voucher</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>

        <section class="content">
            <div class="container-fluid">

                <?php if (!empty($error_msg)): ?>
                    <div class="alert alert-danger alert-dismissible">
                        <button type="button" class="close" data-dismiss="alert" aria-hidden="true">&times;</button>
                        <h5><i class="icon fas fa-ban"></i> Error</h5>
                        <?= $error_msg; ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($success_msg)): ?>
                    <div class="alert alert-success alert-dismissible">
                        <button type="button" class="close" data-dismiss="alert" aria-hidden="true">&times;</button>
                        <h5><i class="icon fas fa-check"></i> Success</h5>
                        <?= $success_msg; ?>
                        <div class="mt-2">
                            <a href="viewVoucher.php?voucherno=<?= urlencode($voucher->vouchernumber); ?>" class="btn btn-sm btn-dark mr-2" target="_blank">
                                <i class="fas fa-print mr-1"></i> View / Print Updated Challan
                            </a>
                            <a href="editVoucher.php" class="btn btn-sm btn-outline-dark">
                                <i class="fas fa-search mr-1"></i> Modify Another Voucher
                            </a>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Step 1: Voucher Search -->
                <div class="card card-primary card-outline">
                    <div class="card-header">
                        <h3 class="card-title"><i class="fas fa-search mr-2"></i>Find Voucher / PSID to Modify</h3>
                    </div>
                    <form method="GET" action="editVoucher.php">
                        <div class="card-body">
                            <div class="form-row align-items-center">
                                <div class="col-md-8 col-sm-12">
                                    <label for="voucherno_input">Enter 12-Digit PSID or Voucher Number:</label>
                                    <div class="input-group">
                                        <div class="input-group-prepend">
                                            <span class="input-group-text"><i class="fas fa-barcode"></i></span>
                                        </div>
                                        <input type="text" class="form-control form-control-lg" name="voucherno" id="voucherno_input" 
                                               placeholder="e.g. 2600 2000 0014 or 230127-22-711707" 
                                               value="<?= e($vouchernoInput); ?>" required autofocus>
                                    </div>
                                    <small class="form-text text-muted">Supports raw numbers, spaced formats, and legacy hyphenated voucher numbers.</small>
                                </div>
                                <div class="col-md-4 col-sm-12 mt-md-3">
                                    <button type="submit" class="btn btn-primary btn-lg btn-block mt-2">
                                        <i class="fas fa-arrow-right mr-1"></i> Load Voucher
                                    </button>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>

                <!-- Step 2: Voucher Details & Modification Form -->
                <?php if ($voucher): ?>
                    <?php 
                    $isPaid = ((int)$voucher->status === 1); 
                    $currentIssueDate = date('Y-m-d', strtotime($voucher->created_at));
                    $currentDueDate = PsidGenerator::getDueDate($voucher->created_at, 'd-M-Y');
                    ?>

                    <div class="card card-<?= $isPaid ? 'danger' : 'warning'; ?> card-outline">
                        <div class="card-header">
                            <h3 class="card-title font-weight-bold">
                                <i class="fas fa-edit mr-2"></i>Edit Voucher Details
                            </h3>
                            <div class="card-tools">
                                <?php if ($isPaid): ?>
                                    <span class="badge badge-success px-3 py-2" style="font-size: 0.95rem;">PAID VOUCHER</span>
                                <?php else: ?>
                                    <span class="badge badge-warning px-3 py-2" style="font-size: 0.95rem;">UNPAID / ACTIVE</span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="card-body">

                            <?php if ($isPaid): ?>
                                <div class="alert alert-danger">
                                    <h5><i class="icon fas fa-lock"></i> Modification Locked</h5>
                                    This voucher has already been marked as <strong>PAID</strong>. As per financial policy, already paid vouchers cannot be edited.
                                    <div class="mt-2">
                                        <a href="viewVoucher.php?voucherno=<?= urlencode($voucher->vouchernumber); ?>" class="btn btn-sm btn-dark" target="_blank">
                                            <i class="fas fa-eye mr-1"></i> View Challan
                                        </a>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <!-- Voucher Info Summary Table -->
                            <div class="row">
                                <div class="col-md-6">
                                    <table class="table table-sm table-bordered">
                                        <tr>
                                            <th style="width: 35%; background: #f8f9fa;">PSID / Voucher #</th>
                                            <td><span class="psid-badge"><?= e(PsidGenerator::formatForPrint($voucher->vouchernumber)); ?></span></td>
                                        </tr>
                                        <tr>
                                            <th style="background: #f8f9fa;">Candidate Name</th>
                                            <td><strong><?= e($student->fullname ?? 'N/A'); ?></strong></td>
                                        </tr>
                                        <tr>
                                            <th style="background: #f8f9fa;">Guardian Name</th>
                                            <td><?= e($student->fathername ?? 'N/A'); ?></td>
                                        </tr>
                                        <tr>
                                            <th style="background: #f8f9fa;">CNIC</th>
                                            <td><?= e($student->cnic ?? 'N/A'); ?></td>
                                        </tr>
                                    </table>
                                </div>

                                <div class="col-md-6">
                                    <table class="table table-sm table-bordered">
                                        <tr>
                                            <th style="width: 35%; background: #f8f9fa;">Branch / School</th>
                                            <td><?= e($school->location ?? 'N/A'); ?></td>
                                        </tr>
                                        <tr>
                                            <th style="background: #f8f9fa;">Course</th>
                                            <td><?= e($course ? ($course->coursename . ' - ' . $course->duration) : 'N/A'); ?></td>
                                        </tr>
                                        <tr>
                                            <th style="background: #f8f9fa;">Total Payable</th>
                                            <td><strong>Rs. <?= number_format($voucher->grand_total); ?>/-</strong></td>
                                        </tr>
                                        <tr>
                                            <th style="background: #f8f9fa;">Current Due Date</th>
                                            <td><span class="text-danger font-weight-bold"><?= $currentDueDate; ?></span></td>
                                        </tr>
                                    </table>
                                </div>
                            </div>

                            <!-- Editable Section (Allowed for Unpaid only) -->
                            <?php if (!$isPaid): ?>
                                <hr>
                                <form method="POST" action="editVoucher.php" id="editVoucherForm">
                                    <input type="hidden" name="csrf" value="<?= generate_csrf_token(); ?>">
                                    <input type="hidden" name="voucher_id" value="<?= (int)$voucher->id; ?>">
                                    <input type="hidden" name="voucherno" value="<?= e($voucher->vouchernumber); ?>">

                                    <h5 class="font-weight-bold text-primary mb-3">
                                        <i class="far fa-calendar-alt mr-1"></i> Update Issue & Due Dates
                                    </h5>

                                    <div class="row">
                                        <div class="col-md-6 col-sm-12">
                                            <div class="form-group">
                                                <label for="issue_date" class="font-weight-bold">
                                                    New Issue Date: <span class="text-danger">*</span>
                                                </label>
                                                <input type="date" class="form-control form-control-lg" name="issue_date" id="issue_date" 
                                                       value="<?= $currentIssueDate; ?>" required>
                                                <small class="form-text text-muted">Select the new issue date. The due date will recalculate automatically.</small>
                                            </div>
                                        </div>

                                        <div class="col-md-6 col-sm-12">
                                            <div class="preview-box">
                                                <label class="text-muted text-uppercase" style="font-size: 0.8rem; letter-spacing: 1px;">
                                                    <i class="fas fa-calculator mr-1"></i> Dynamically Calculated Due Date
                                                </label>
                                                <div id="dynamic_due_preview" class="font-weight-bold text-success" style="font-size: 1.35rem;">
                                                    <?= $currentDueDate; ?>
                                                </div>
                                                <small class="text-muted">Formula: Issue Date + <?= $dueDaysConfig; ?> days (configured parameter)</small>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="form-group mt-2">
                                        <label for="remarks">Modification Remarks / Authority Notes:</label>
                                        <input type="text" class="form-control" name="remarks" id="remarks" 
                                               placeholder="e.g. Extension requested by candidate / approved by Incharge"
                                               value="<?= e($voucher->remarks ?? ''); ?>">
                                    </div>

                                    <div class="mt-4 d-flex justify-content-between">
                                        <a href="editVoucher.php" class="btn btn-secondary">
                                            <i class="fas fa-times mr-1"></i> Cancel
                                        </a>
                                        <button type="submit" name="update_voucher" class="btn btn-warning font-weight-bold px-4">
                                            <i class="fas fa-save mr-1"></i> Save Updated Issue Date
                                        </button>
                                    </div>
                                </form>
                            <?php endif; ?>

                        </div>
                    </div>
                <?php endif; ?>

            </div>
        </section>
    </div>

    <?php include('footer.php'); ?>
</div>
<?php include('footerPlugins.php'); ?>

<script>
$(document).ready(function() {
    const dueDays = <?= $dueDaysConfig; ?>;
    const monthNames = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];

    function updateDueDatePreview() {
        const issueVal = $('#issue_date').val();
        if (!issueVal) return;

        // Parse YYYY-MM-DD
        const parts = issueVal.split('-');
        if (parts.length === 3) {
            const year = parseInt(parts[0], 10);
            const month = parseInt(parts[1], 10) - 1;
            const day = parseInt(parts[2], 10);

            const targetDate = new Date(year, month, day);
            targetDate.setDate(targetDate.getDate() + dueDays);

            const targetDay = String(targetDate.getDate()).padStart(2, '0');
            const targetMonthName = monthNames[targetDate.getMonth()];
            const targetYear = targetDate.getFullYear();

            $('#dynamic_due_preview').html(`${targetDay}-${targetMonthName}-${targetYear} <small class="text-muted">(+${dueDays} days)</small>`);
        }
    }

    $('#issue_date').on('change input', updateDueDatePreview);
});
</script>
</body>
</html>
