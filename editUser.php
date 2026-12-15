<?php
session_start();
require_once('connection.php');
require_once('sessionSet.php');
require_once('Functions.php');

require_permission('user.edit');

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
                        <div class="col-sm-6"><h1 class="m-0 text-dark">User Management</h1></div>
                    </div>
                </div>
            </div>

            <section class="content">
                <div class="container-fluid">
                    <div class="row">
                        <div class="col-12">
                            <div class="card card-primary">
                                <div class="card-header"><h3 class="card-title">Modify User</h3></div>
                                <div class="card-body">
                                <?php
                                if (isset($_POST['update_user'])) {
                                    if (!isset($_POST['csrf']) || !verify_csrf_token($_POST['csrf'])) {
                                        die("<div class='alert alert-danger'>Security Error: Invalid or missing CSRF token.</div>");
                                    }
                                    
                                    $targetUserID = (int)($_POST['userid'] ?? 0);
                                    $userName     = trim($_POST['username'] ?? '');
                                    $Password     = trim($_POST['password'] ?? '');
                                    $Status       = (int)($_POST['status'] ?? 1);
                                    $userType     = (int)($_POST['idusertype'] ?? 3);

                                    // If password was entered, check if hashed or needs hashing
                                    $existingUser = userByID($targetUserID);
                                    if (!empty($Password)) {
                                        if (password_get_info($Password)['algo']) {
                                            $hashedPassword = $Password;
                                        } elseif ($existingUser && $Password === $existingUser->password) {
                                            $hashedPassword = $existingUser->password;
                                        } else {
                                            $hashedPassword = password_hash($Password, PASSWORD_DEFAULT);
                                        }
                                    } else {
                                        $hashedPassword = $existingUser ? $existingUser->password : '';
                                    }

                                    $sql = "UPDATE users SET username = :username, password = :password, idusertype = :idusertype, status = :status WHERE id = :id";
                                    $stmt = $pdo->prepare($sql);
                                    $res = $stmt->execute([
                                        ':username'   => $userName,
                                        ':password'   => $hashedPassword,
                                        ':idusertype' => $userType,
                                        ':status'     => $Status,
                                        ':id'         => $targetUserID,
                                    ]);
                                    
                                    if ($res) {
                                        log_audit_event($_SESSION['loginUserID'] ?? 0, 'UPDATE', 'users', $targetUserID, "Admin updated user: $userName");
                                        echo "<div class='alert alert-success'>User details updated successfully.</div>";
                                    } else {
                                        echo "<div class='alert alert-danger'>Error updating user details.</div>";
                                    }
                                    echo "<script>setTimeout(function(){ window.location.href='viewUsers.php'; }, 2000);</script>";

                                } elseif (isset($_GET['userID'])) {
                                    $targetUserID = (int)$_GET['userID'];
                                    $targetUser = userByID($targetUserID);
                                    if ($targetUser) {
                                        ?>
                                        <form role="form" method="post" action="editUser.php">
                                            <input type="hidden" name="csrf" value="<?php echo generate_csrf_token(); ?>">
                                            <input type="hidden" name="userid" value="<?php echo e($targetUserID); ?>">
                                            <div class="form-row">
                                                <div class="form-group col-md-6"><label>Username</label><input type="text" class="form-control" name="username" value="<?php echo e($targetUser->username); ?>" required></div>
                                                <div class="form-group col-md-6"><label>Password (leave as is to keep unchanged)</label><input type="password" class="form-control" name="password" value="<?php echo e($targetUser->password); ?>" required></div>
                                            </div>
                                            <div class="form-row">
                                                <div class="form-group col-md-6">
                                                    <label>User Role</label>
                                                    <select class="form-control" name="idusertype" required>
                                                        <?php
                                                        $roles = \App\Models\Role::all();
                                                        foreach($roles as $r) {
                                                            if ((int)$r->id === 1 && !isSuperAdmin()) continue;
                                                            $sel = ((int)$r->id === (int)$targetUser->idusertype) ? 'selected' : '';
                                                            echo "<option value='" . e($r->id) . "' $sel>" . e($r->name) . "</option>";
                                                        }
                                                        ?>
                                                    </select>
                                                </div>
                                                <div class="form-group col-md-6">
                                                    <label>Account Status</label>
                                                    <select class="form-control" name="status" required>
                                                        <option value="1" <?php if((int)$targetUser->status === 1) echo 'selected'; ?>>Active</option>
                                                        <option value="0" <?php if((int)$targetUser->status === 0) echo 'selected'; ?>>Inactive</option>
                                                    </select>
                                                </div>
                                            </div>
                                            <button type="submit" name="update_user" class="btn btn-primary">Update User</button>
                                            <a href="viewUsers.php" class="btn btn-secondary">Cancel</a>
                                        </form>
                                        <?php
                                    } else {
                                        echo "<div class='alert alert-danger'>User not found.</div>";
                                        echo "<a href='viewUsers.php' class='btn btn-link'>Back to Users List</a>";
                                    }
                                } else {
                                    echo "<div class='alert alert-warning'>No User ID specified.</div>";
                                    echo "<a href='viewUsers.php' class='btn btn-link'>Back to Users List</a>";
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
