<?php
session_start();
require_once('sessionSet.php');
require_once('connection.php');
include('Functions.php');
include('Head.php');

// Check staff delete permission
if (!can('staff.delete')) {
    header('Location: index.php');
    exit;
}

if (isset($_GET['staffID'])) {
    if (!isset($_GET['csrf']) || !verify_csrf_token($_GET['csrf'])) {
        die("<h3 class='text-center text-danger'>Security Error: Invalid or missing CSRF token.</h3>");
    }

    $staffID = (int)$_GET['staffID'];
    $pdo = getPDO();

    try {
        $stmt = $pdo->prepare("DELETE FROM staff WHERE id = :id");
        $stmt->execute([':id' => $staffID]);

        $stmtUser = $pdo->prepare("DELETE FROM users WHERE idstaff = :staffID");
        $stmtUser->execute([':staffID' => $staffID]);

        log_audit_event($_SESSION['loginUserID'] ?? 0, 'DELETE', 'staff', $staffID, "Admin deleted staff member and associated user accounts");
        echo "<center><h3 class=\"text-center text-success\">Staff Deleted Successfully</h3></center>";
        ?>
        <script>
            setTimeout(function() {
                window.location.href = 'Staff.php';
            }, 1000);
        </script>
        <?php
    } catch (\PDOException $e) {
        error_log("Error deleting staff: " . $e->getMessage());
        echo "<h3 class=\"text-center text-danger\">Try Again. Database error occurred.</h3>";
    }
}
?>
