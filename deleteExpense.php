<?php
session_start();
require_once('sessionSet.php');
require_once('connection.php');
include('Functions.php');
include('Head.php');

// Check expense delete permission
if (!can('expense.delete')) {
    header('Location: index.php');
    exit;
}

if (isset($_GET['expenseID'])) {
    if (!isset($_GET['csrf']) || !verify_csrf_token($_GET['csrf'])) {
        die("<h3 class='text-center text-danger'>Security Error: Invalid or missing CSRF token.</h3>");
    }

    $expenseID = (int)$_GET['expenseID'];
    $pdo = getPDO();

    try {
        $stmt = $pdo->prepare("DELETE FROM expenses WHERE id = :id");
        $stmt->execute([':id' => $expenseID]);

        log_audit_event($_SESSION['loginUserID'] ?? 0, 'DELETE', 'expenses', $expenseID, "Admin deleted expense record ID #{$expenseID}");
        echo "<center><h3 class=\"text-center text-success\">Expense Deleted Successfully</h3></center>";
        ?>
        <script>
            setTimeout(function() {
                window.location.href = 'tableExpenses.php';
            }, 1000);
        </script>
        <?php
    } catch (\PDOException $e) {
        error_log("Error deleting expense: " . $e->getMessage());
        echo "<h3 class=\"text-center text-danger\">Try Again. Database error occurred.</h3>";
    }
}
?>
