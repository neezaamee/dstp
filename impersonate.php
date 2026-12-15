<?php
ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . '/connection.php');
require_once(__DIR__ . '/sessionSet.php');
require_once(__DIR__ . '/Functions.php');

// Security Check: Only a real Super Admin (or active Super Admin impersonator) may impersonate
$isRealSuperAdmin = isSuperAdmin() || (!empty($_SESSION['impersonator']) && (int)($_SESSION['impersonator']['role'] ?? 0) === 1);

if (!$isRealSuperAdmin) {
    if (ob_get_length()) { ob_end_clean(); }
    http_response_code(403);
    die("<div style='font-family:sans-serif; padding:20px; color:#721c24; background-color:#f8d7da; border:1px solid #f5c6cb; border-radius:5px;'>
            <h3>Access Denied</h3>
            <p>Only Super Administrators have permission to impersonate users.</p>
            <p><a href='index.php'>Return to Dashboard</a></p>
         </div>");
}

// CSRF Verification
$csrf = trim($_GET['csrf'] ?? ($_POST['csrf'] ?? ''));
if (!verify_csrf_token($csrf)) {
    if (ob_get_length()) { ob_end_clean(); }
    die("<script>alert('Security Error: Invalid or expired CSRF token.'); window.location.href='viewUsers.php';</script>");
}

$targetUserID = (int)($_GET['user_id'] ?? ($_POST['user_id'] ?? 0));
if ($targetUserID <= 0) {
    header("Location: viewUsers.php");
    exit;
}

$pdo = getPDO();
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id LIMIT 1");
$stmt->execute([':id' => $targetUserID]);
$targetUser = $stmt->fetch();

if (!$targetUser) {
    die("<script>alert('Target user not found.'); window.location.href='viewUsers.php';</script>");
}

// Target user must be active
$status = (string)$targetUser->status;
$isActive = ($status === "1" || strtolower($status) === "active");
if (!$isActive) {
    die("<script>alert('Cannot impersonate an inactive user.'); window.location.href='viewUsers.php';</script>");
}

// Prevent impersonating a Super Admin
if ((int)$targetUser->idusertype === 1) {
    die("<script>alert('Cannot impersonate another Super Administrator.'); window.location.href='viewUsers.php';</script>");
}

// Save the original Super Admin session state if starting a fresh impersonation
if (empty($_SESSION['impersonator'])) {
    $_SESSION['impersonator'] = [
        'id'          => (int)$_SESSION['loginUserID'],
        'username'    => (string)$_SESSION['loginUsername'],
        'role'        => (int)$_SESSION['loginRole'],
        'roleSlug'    => (string)($_SESSION['loginRoleSlug'] ?? ''),
        'roleName'    => (string)($_SESSION['loginRoleName'] ?? 'Super Administrator'),
        'schoolID'    => (int)($_SESSION['loginSchoolID'] ?? 0),
        'cityID'      => (int)($_SESSION['loginCityID'] ?? 0),
        'permissions' => $_SESSION['user_permissions'] ?? [],
    ];
}

$originalAdminID = (int)$_SESSION['impersonator']['id'];

// Resolve target user's school and city
$targetSchoolID = (int)($targetUser->idschool ?? 0);
$school = schoolByID($targetSchoolID);
$targetCityID = $school ? (int)($school->idcity ?? 0) : 0;

$targetRoleId = (int)$targetUser->idusertype;
$role = class_exists('\App\Models\Role') ? \App\Models\Role::find($targetRoleId) : null;
$roleSlug = $role ? $role->slug : '';
$roleName = $role ? $role->name : '';

if (!$roleName) {
    $stmtRole = $pdo->prepare("SELECT name FROM usertypes WHERE id = :id LIMIT 1");
    $stmtRole->execute([':id' => $targetRoleId]);
    $roleRow = $stmtRole->fetch();
    $roleName = $roleRow ? $roleRow->name : 'User';
}

$permissions = class_exists('\App\Models\Role') ? \App\Models\Role::getPermissionSlugs($targetRoleId) : [];

// Switch current session identity to the target user
$_SESSION['loginUsername']    = $targetUser->username;
$_SESSION['loginUserID']      = (int)$targetUser->id;
$_SESSION['loginRole']        = $targetRoleId;
$_SESSION['loginRoleSlug']    = $roleSlug;
$_SESSION['loginRoleName']    = $roleName;
$_SESSION['loginSchoolID']    = $targetSchoolID;
$_SESSION['loginCityID']      = $targetCityID;
$_SESSION['user_permissions'] = $permissions;
$_SESSION['is_impersonating'] = true;

// Audit log the impersonation event
log_audit_event(
    $originalAdminID,
    'IMPERSONATION_START',
    'users',
    $targetUser->id,
    "Super Admin ({$_SESSION['impersonator']['username']}) started impersonating user {$targetUser->username} (ID: {$targetUser->id}, Role: {$roleName})"
);

if (ob_get_length()) { ob_end_clean(); }
header("Location: index.php");
exit;
