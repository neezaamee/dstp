<?php
session_start();
require_once('sessionSet.php');
require_once('connection.php');
include('Functions.php');
include('Head.php');

// Check student delete permission
if (!can('student.delete')) {
    header('Location: index.php');
    exit;
}

if (isset($_GET['admissionID'])) {
    if (!isset($_GET['csrf']) || !verify_csrf_token($_GET['csrf'])) {
        die("<h3 class='text-center text-danger'>Security Error: Invalid or missing CSRF token.</h3>");
    }

    $admissionID = (int)$_GET['admissionID'];
    $pdo = getPDO();

    try {
        $stmt = $pdo->prepare("DELETE FROM admissions WHERE id = :id");
        $stmt->execute([':id' => $admissionID]);

        log_audit_event($_SESSION['loginUserID'] ?? 0, 'DELETE', 'admissions', $admissionID, "Admin deleted student admission record");
        echo "<center><h3 class=\"text-center text-success\">Student Deleted Successfully</h3></center>";
        ?>
        <script>
            setTimeout(function() {
                window.location.href = 'tableStudentsAjax.php';
            }, 1000);
        </script>
        <?php
    } catch (\PDOException $e) {
        error_log("Error deleting student admission: " . $e->getMessage());
        echo "<h3 class=\"text-center text-danger\">Try Again. Database error occurred.</h3>";
    }
}
?>
