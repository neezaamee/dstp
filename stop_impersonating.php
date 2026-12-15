<?php
ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . '/connection.php');
require_once(__DIR__ . '/sessionSet.php');
require_once(__DIR__ . '/Functions.php');

if (empty($_SESSION['impersonator'])) {
    if (ob_get_length()) { ob_end_clean(); }
    header("Location: index.php");
    exit;
}

$admin = $_SESSION['impersonator'];
$impersonatedUsername = (string)($_SESSION['loginUsername'] ?? 'User');
$impersonatedUserID   = (int)($_SESSION['loginUserID'] ?? 0);
$originalAdminID      = (int)$admin['id'];

// Restore original Super Admin session state
$_SESSION['loginUserID']      = (int)$admin['id'];
$_SESSION['loginUsername']    = (string)$admin['username'];
$_SESSION['loginRole']        = (int)$admin['role'];
$_SESSION['loginRoleSlug']    = (string)$admin['roleSlug'];
$_SESSION['loginRoleName']    = (string)$admin['roleName'];
$_SESSION['loginSchoolID']    = (int)$admin['schoolID'];
$_SESSION['loginCityID']      = (int)$admin['cityID'];
$_SESSION['user_permissions'] = $admin['permissions'];

// Clear impersonation markers
unset($_SESSION['impersonator'], $_SESSION['is_impersonating']);

// Audit log the restoration
log_audit_event(
    $originalAdminID,
    'IMPERSONATION_STOP',
    'users',
    $originalAdminID,
    "Super Admin ({$admin['username']}) exited impersonation of user {$impersonatedUsername} (ID: {$impersonatedUserID})"
);

if (ob_get_length()) { ob_end_clean(); }
header("Location: viewUsers.php?impersonation_ended=1");
exit;
