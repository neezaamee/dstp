<?php
session_start();
require_once('sessionSet.php');
require_once('connection.php');
include('Functions.php');
include('Head.php');

// Only Admin Can Delete User
if (!can('user.delete')) {
    header('Location: index.php');
    exit;
}

if (isset($_GET['userID'])) {
    if (!isset($_GET['csrf']) || !verify_csrf_token($_GET['csrf'])) {
        die("<h3 class='text-center text-danger'>Security Error: Invalid or missing CSRF token.</h3>");
    }

    $targetUserID = (int)$_GET['userID'];
    $currentUserID = (int)($_SESSION['loginUserID'] ?? 0);

    // Prevent deleting own logged in account
    if ($targetUserID === $currentUserID) {
        die("<h3 class='text-center text-danger'>Action denied: You cannot delete your own account.</h3>");
    }

    if (deleteUser($targetUserID)) {
        log_audit_event($currentUserID, 'DELETE', 'users', $targetUserID, "Admin deleted user account ID #{$targetUserID}");
        echo "<center><h3 class=\"text-center text-success\">User Deleted Successfully</h3></center>";
        ?>
        <script>
            setTimeout(function() {
                window.location.href = 'viewUsers.php';
            }, 1000);
        </script>
        <?php
    } else {
        echo "<h3 class=\"text-center text-danger\">Try Again. Database error occurred.</h3>";
    }
}
?>
