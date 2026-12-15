<?php
require_once('connection.php');
require_once('sessionSet.php');
require_once('Functions.php');
?>

<!-- Impersonation Notice Banner if active -->
<?php if (isImpersonating()): 
    $impersonator = getImpersonator();
    $currUser = $_SESSION['loginUsername'] ?? 'User';
    $currRole = $_SESSION['loginRoleName'] ?? 'Role';
    $adminName = $impersonator['username'] ?? 'Super Admin';
?>
<div class="main-header bg-warning text-dark px-3 py-2 border-bottom border-danger d-flex flex-wrap justify-content-between align-items-center" style="font-size: 0.95rem; z-index: 1035;">
    <div class="d-flex align-items-center">
        <i class="fas fa-user-secret text-danger fa-lg mr-2"></i>
        <span>
            <strong>TESTING MODE ACTIVE:</strong> Impersonating <strong><?= e($currUser) ?></strong> (Role: <span class="badge badge-dark"><?= e($currRole) ?></span>)
            <span class="d-none d-lg-inline text-muted ml-2">&bull; Super Admin: <strong><?= e($adminName) ?></strong></span>
        </span>
    </div>
    <div>
        <a href="stop_impersonating.php" class="btn btn-sm btn-danger font-weight-bold shadow-sm">
            <i class="fas fa-sign-out-alt mr-1"></i> Exit Impersonation
        </a>
    </div>
</div>
<?php endif; ?>

<!-- Navbar -->
<nav class="main-header navbar navbar-expand navbar-white navbar-light">
    <!-- Left navbar links -->
    <ul class="navbar-nav">
        <li class="nav-item"> <a class="nav-link" data-widget="pushmenu" href="#"><i class="fas fa-bars"></i></a> </li>
        <li class="nav-item d-none d-sm-inline-block"> <a href="index.php" class="nav-link">Home</a> </li>
    </ul>
    <!-- Right navbar links -->
    <ul class="navbar-nav ml-auto">
        <li class="nav-item dropdown">
            <a class="nav-link" data-toggle="dropdown" href="#"> <i class="fas fa-align-justify"></i> </a>
            <div class="dropdown-menu dropdown-menu-sm dropdown-menu-right">
                <a href="Profile.php" class="dropdown-item">
                    <!-- Message Start -->
                    <div class="media">
                        <div class="media-body">
                            <h3 class="dropdown-item-title">
                                Profile
                                <span class="float-right text-sm text-muted"><i class="fas fa-address-card"></i></span>
                            </h3>
                        </div>
                    </div>
                    <!-- Message End -->
                </a>
                <div class="dropdown-divider"></div>
                <a href="dbbackup.php" class="dropdown-item">
                    <!-- Message Start -->
                    <div class="media">
                        <div class="media-body">
                            <h3 class="dropdown-item-title">
                                DB Backup
                                <span class="float-right text-sm text-muted"><i class="fas fa-address-card"></i></span>
                            </h3>
                        </div>
                    </div>
                    <!-- Message End -->
                </a>
                <?php if (isImpersonating()): ?>
                <div class="dropdown-divider"></div>
                <a href="stop_impersonating.php" class="dropdown-item bg-danger text-white">
                    <div class="media">
                        <div class="media-body">
                            <h3 class="dropdown-item-title font-weight-bold">
                                Switch Back to Admin
                                <span class="float-right text-sm"><i class="fas fa-user-shield"></i></span>
                            </h3>
                        </div>
                    </div>
                </a>
                <?php endif; ?>
                <div class="dropdown-divider"></div>
                <a href="Logout.php" class="dropdown-item">
                    <!-- Message Start -->
                    <div class="media">
                        <div class="media-body">
                            <h3 class="dropdown-item-title">
                                Logout
                                <span class="float-right text-sm text-muted"><i class="fas fa-address-card"></i></span>
                            </h3>
                        </div>
                    </div>
                    <!-- Message End -->
                </a>
            </div>
        </li>
        <!--hide theme menu-->
        <!--li class="nav-item">
            <a class="nav-link" data-widget="control-sidebar" data-slide="true" href="#"> <i class="fas fa-th-large"></i> </a>
        </li-->
    </ul>
</nav>
<!-- /.navbar -->
