<?php
session_start();
require_once('connection.php');
require_once('sessionSet.php');
require_once('Functions.php');

if (isset($_POST['submit'])) {
    if (!isset($_POST['csrf']) || !verify_csrf_token($_POST['csrf'])) {
        $_SESSION['msg'] = "Security Error: Invalid or missing CSRF token.";
        $_SESSION['msg_type'] = "danger";
        header("Location: Profile.php");
        exit;
    }
    
    $currentUserID = (int)($_SESSION['loginUserID'] ?? 0);
    $targetUserID  = (int)($_POST['userid'] ?? 0);
    $staffID       = (int)($_POST['staffid'] ?? 0);
    $firstName     = trim($_POST['firstname'] ?? '');
    $Password      = trim($_POST['password'] ?? '');

    // Authorization: User can only update their own profile unless Super Admin
    if (!isAdmin() && $currentUserID !== $targetUserID) {
        $_SESSION['msg'] = "Unauthorized: You can only edit your own profile.";
        $_SESSION['msg_type'] = "danger";
        header("Location: Profile.php");
        exit;
    }

    $pdo = getPDO();

    try {
        $updatedFields = [];

        if (!empty($Password)) {
            $hashedPassword = password_hash($Password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE users SET password = :pwd WHERE id = :id");
            $stmt->execute([':pwd' => $hashedPassword, ':id' => $targetUserID]);
            $updatedFields[] = "Password";
        }

        if ($staffID > 0 && !empty($firstName)) {
            $stmt1 = $pdo->prepare("UPDATE staff SET fullname = :name WHERE id = :id");
            $stmt1->execute([':name' => $firstName, ':id' => $staffID]);
            $updatedFields[] = "Profile Details";
        }

        if (!empty($updatedFields)) {
            log_audit_event($currentUserID, 'UPDATE', 'users', $targetUserID, "User updated: " . implode(", ", $updatedFields));
            $_SESSION['msg'] = implode(" and ", $updatedFields) . " updated successfully!";
            $_SESSION['msg_type'] = "success";
        } else {
            $_SESSION['msg'] = "No changes were submitted.";
            $_SESSION['msg_type'] = "info";
        }

        header('Location: Profile.php');
        exit;
    } catch (\Throwable $e) {
        error_log("Error updating profile: " . $e->getMessage());
        $_SESSION['msg'] = "Database error occurred. Please try again.";
        $_SESSION['msg_type'] = "danger";
        header('Location: Profile.php');
        exit;
    }
} else {
    header('Location: Profile.php');
    exit;
}
