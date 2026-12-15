<?php
session_start();
$pageTitle = "Dashboard";
require_once('connection.php');
require_once('sessionSet.php');
require_once('Functions.php');

$pdo = getPDO();

// 1. User Context & Scope
$userID       = (int)($_SESSION['loginUserID'] ?? 0);
$userRole     = (int)($_SESSION['loginRole'] ?? 4);
$userSchoolID = getCurrentSchoolID();
$userCityID   = getCurrentCityID();

$currentUser   = userByID($userID);
$currentSchool = schoolByID($userSchoolID);
$schoolName    = $currentSchool ? $currentSchool->location : 'Branch Office';
$currentCity   = ($currentSchool && isset($currentSchool->idcity)) 
    ? cityByID($currentSchool->idcity) 
    : ($userCityID > 0 ? cityByID($userCityID) : null);
$cityName      = $currentCity ? $currentCity->name : 'Punjab';

$userStaff = ($currentUser && isset($currentUser->idstaff)) ? staffByID($currentUser->idstaff) : null;
$displayName = $userStaff ? $userStaff->fullname : ($_SESSION['loginUsername'] ?? 'Staff User');

// 2. Fetch Data Scoped to the User's Role
$isSuper = isSuperAdmin();
$isCity  = isCityAdmin();
$isInch  = isIncharge();
$isDeo   = isDEO();

// Trend & Overview stats for non-DEO roles
if (!$isDeo) {
    if ($isSuper) {
        $overviewStats = getDashboardOverviewStats();
        $trendData     = getMonthlyTrendData(null, null, 7);
    } elseif ($isCity) {
        $overviewStats = getDashboardOverviewStats($userCityID, null);
        $trendData     = getMonthlyTrendData($userCityID, null, 7);
    } else { // Incharge
        $overviewStats = getDashboardOverviewStats(null, $userSchoolID);
        $trendData     = getMonthlyTrendData(null, $userSchoolID, 7);
    }
}

// Scoped Recent Admissions for all roles (strictly isolated)
$recentAdmissions = getRecentAdmissionsScoped(7);

// Role-specific datasets
if ($isSuper) {
    $cityMatrix         = getCityPerformanceMatrix();
    $branchMatrix       = getBranchPerformanceMatrix();
    $recentAuditLogs    = getRecentAuditEvents(5);
    $courseDistribution = $pdo->query("
        SELECT c.coursename, COUNT(CASE WHEN st.id IS NOT NULL THEN a.id END) as count 
        FROM courses c 
        LEFT JOIN admissions a ON c.id = a.idcourse 
        LEFT JOIN students st ON a.idstudent = st.id
        WHERE c.status = 1
        GROUP BY c.coursename 
        ORDER BY count DESC LIMIT 5
    ")->fetchAll(PDO::FETCH_OBJ);
} elseif ($isCity) {
    $branchMatrix = getBranchPerformanceMatrix($userCityID);
} elseif ($isInch) {
    $fuelData = getVehicleFuelConsumption($userSchoolID);
    $expenseCategories = $pdo->query("SELECT * FROM expensetypes WHERE status = 1")->fetchAll(PDO::FETCH_OBJ);
} elseif ($isDeo) {
    $deskKPIs = getDeskKPIs($userSchoolID);
}
?>
<!DOCTYPE html>
<html>
<head>
    <?php include_once('Head.php'); ?>
    <style>
        .dashboard-hero {
            background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);
            color: #ffffff;
            border-radius: 8px;
            padding: 20px 24px;
            margin-bottom: 24px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
        }
        .hero-badge {
            background: rgba(255, 255, 255, 0.2);
            color: #fff;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            backdrop-filter: blur(4px);
        }
        .quick-action-card {
            border-radius: 8px;
            transition: all 0.25s cubic-bezier(0.165, 0.84, 0.44, 1);
            box-shadow: 0 2px 6px rgba(0,0,0,0.05);
            background: #ffffff;
            border: 1px solid #e9ecef;
            text-decoration: none !important;
            display: block;
        }
        .quick-action-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 20px rgba(0,0,0,0.12);
            text-decoration: none !important;
        }
        .quick-action-card i,
        .quick-action-card strong,
        .quick-action-card div,
        .quick-action-card span,
        .quick-action-card small {
            transition: color 0.2s ease, transform 0.2s ease;
        }
        .quick-action-card:hover i {
            transform: scale(1.08);
        }

        /* Primary hover */
        .btn-outline-primary.quick-action-card:hover,
        .btn-outline-primary.quick-action-card:focus {
            background-color: #007bff !important;
            border-color: #007bff !important;
            color: #ffffff !important;
        }
        .btn-outline-primary.quick-action-card:hover i,
        .btn-outline-primary.quick-action-card:hover strong,
        .btn-outline-primary.quick-action-card:hover span {
            color: #ffffff !important;
        }
        .btn-outline-primary.quick-action-card:hover .text-muted,
        .btn-outline-primary.quick-action-card:hover div {
            color: rgba(255, 255, 255, 0.9) !important;
        }

        /* Success hover */
        .btn-outline-success.quick-action-card:hover,
        .btn-outline-success.quick-action-card:focus {
            background-color: #28a745 !important;
            border-color: #28a745 !important;
            color: #ffffff !important;
        }
        .btn-outline-success.quick-action-card:hover i,
        .btn-outline-success.quick-action-card:hover strong,
        .btn-outline-success.quick-action-card:hover span {
            color: #ffffff !important;
        }
        .btn-outline-success.quick-action-card:hover .text-muted,
        .btn-outline-success.quick-action-card:hover div {
            color: rgba(255, 255, 255, 0.9) !important;
        }

        /* Danger hover */
        .btn-outline-danger.quick-action-card:hover,
        .btn-outline-danger.quick-action-card:focus {
            background-color: #dc3545 !important;
            border-color: #dc3545 !important;
            color: #ffffff !important;
        }
        .btn-outline-danger.quick-action-card:hover i,
        .btn-outline-danger.quick-action-card:hover strong,
        .btn-outline-danger.quick-action-card:hover span {
            color: #ffffff !important;
        }
        .btn-outline-danger.quick-action-card:hover .text-muted,
        .btn-outline-danger.quick-action-card:hover div {
            color: rgba(255, 255, 255, 0.9) !important;
        }

        /* Warning hover (Uses dark text for maximum contrast on yellow) */
        .btn-outline-warning.quick-action-card:hover,
        .btn-outline-warning.quick-action-card:focus {
            background-color: #ffc107 !important;
            border-color: #ffc107 !important;
            color: #212529 !important;
        }
        .btn-outline-warning.quick-action-card:hover i,
        .btn-outline-warning.quick-action-card:hover strong,
        .btn-outline-warning.quick-action-card:hover span {
            color: #212529 !important;
        }
        .btn-outline-warning.quick-action-card:hover .text-muted,
        .btn-outline-warning.quick-action-card:hover div {
            color: #343a40 !important;
        }

        /* Info hover */
        .btn-outline-info.quick-action-card:hover,
        .btn-outline-info.quick-action-card:focus {
            background-color: #17a2b8 !important;
            border-color: #17a2b8 !important;
            color: #ffffff !important;
        }
        .btn-outline-info.quick-action-card:hover i,
        .btn-outline-info.quick-action-card:hover strong,
        .btn-outline-info.quick-action-card:hover span {
            color: #ffffff !important;
        }
        .btn-outline-info.quick-action-card:hover .text-muted,
        .btn-outline-info.quick-action-card:hover div {
            color: rgba(255, 255, 255, 0.9) !important;
        }

        /* Dark hover */
        .btn-outline-dark.quick-action-card:hover,
        .btn-outline-dark.quick-action-card:focus {
            background-color: #343a40 !important;
            border-color: #343a40 !important;
            color: #ffffff !important;
        }
        .btn-outline-dark.quick-action-card:hover i,
        .btn-outline-dark.quick-action-card:hover strong,
        .btn-outline-dark.quick-action-card:hover span {
            color: #ffffff !important;
        }
        .btn-outline-dark.quick-action-card:hover .text-muted,
        .btn-outline-dark.quick-action-card:hover div {
            color: rgba(255, 255, 255, 0.9) !important;
        }
        .card-custom {
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            margin-bottom: 24px;
        }
        .table-custom th {
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #495057;
        }
        .kpi-mini-card {
            border-radius: 8px;
            padding: 16px;
            margin-bottom: 15px;
            background: #f8f9fa;
            border-left: 4px solid #007bff;
        }
    </style>
</head>
<body class="hold-transition sidebar-mini layout-fixed">
<div class="wrapper">
    <!-- Navbar -->
    <?php include('topNav.php'); ?>
    <!-- Sidebar -->
    <?php include('sidebar.php'); ?>

    <!-- Content Wrapper -->
    <div class="content-wrapper">
        <!-- Main content -->
        <section class="content pt-3">
            <div class="container-fluid">

                <!-- 1. Unified Greeting & Role Hero Banner -->
                <div class="dashboard-hero elevation-1">
                    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center">
                        <div>
                            <div class="d-flex align-items-center mb-1">
                                <h2 class="font-weight-bold mb-0">Welcome back, <?= e(ucwords($displayName)); ?>!</h2>
                            </div>
                            <p class="mb-0 opacity-90" style="color: #e0e8f5;">
                                <?php if ($isSuper): ?>
                                    <i class="fas fa-crown text-warning mr-1"></i> Developer & Provincial Headquarters &bull; Full Punjab-Wide Oversight
                                <?php elseif ($isCity): ?>
                                    <i class="fas fa-city mr-1 text-info"></i> City Administrator &bull; Managing Driving Schools in <strong><?= e($cityName); ?></strong>
                                <?php elseif ($isInch): ?>
                                    <i class="fas fa-school mr-1 text-warning"></i> Branch Incharge &bull; <strong><?= e($schoolName); ?> (<?= e($cityName); ?>)</strong>
                                <?php else: ?>
                                    <i class="fas fa-keyboard mr-1 text-light"></i> Front-Desk Operations &bull; <strong><?= e($schoolName); ?> (<?= e($cityName); ?>)</strong>
                                <?php endif; ?>
                            </p>
                        </div>
                        <div class="mt-3 mt-md-0 text-md-right">
                            <span class="hero-badge">
                                <i class="far fa-calendar-alt mr-1"></i> <?= date('l, d F Y'); ?>
                            </span>
                            <div class="small mt-1 text-light opacity-75">
                                <i class="fas fa-clock mr-1"></i> Timezone: Asia/Karachi (PKT)
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ============================================================== -->
                <!-- A. SUPER ADMIN (DEVELOPER) DASHBOARD                           -->
                <!-- ============================================================== -->
                <?php if ($isSuper): ?>
                    <!-- Top Provincial KPI Tiles -->
                    <div class="row">
                        <div class="col-lg-3 col-6">
                            <div class="small-box bg-gradient-primary elevation-2">
                                <div class="inner">
                                    <h3><?= number_format($overviewStats['total_students']); ?></h3>
                                    <p class="font-weight-bold">Total Students (Punjab)</p>
                                </div>
                                <div class="icon"><i class="fas fa-users"></i></div>
                                <a href="tableStudentsAjax.php" class="small-box-footer">Directory <i class="fas fa-arrow-circle-right"></i></a>
                            </div>
                        </div>
                        <div class="col-lg-3 col-6">
                            <div class="small-box bg-gradient-info elevation-2">
                                <div class="inner">
                                    <h3><?= number_format($overviewStats['month_admissions']); ?></h3>
                                    <p class="font-weight-bold">Admissions (<?= date('M Y'); ?>)</p>
                                </div>
                                <div class="icon"><i class="fas fa-user-plus"></i></div>
                                <a href="RPTstudentMonth.php" class="small-box-footer">View Admissions <i class="fas fa-arrow-circle-right"></i></a>
                            </div>
                        </div>
                        <div class="col-lg-3 col-6">
                            <div class="small-box bg-gradient-success elevation-2">
                                <div class="inner">
                                    <h3>Rs. <?= number_format($overviewStats['month_income']); ?></h3>
                                    <p class="font-weight-bold">Revenue (<?= date('M Y'); ?>)</p>
                                </div>
                                <div class="icon"><i class="fas fa-coins"></i></div>
                                <a href="RPTincomeMonth.php" class="small-box-footer">Income Breakdown <i class="fas fa-arrow-circle-right"></i></a>
                            </div>
                        </div>
                        <div class="col-lg-3 col-6">
                            <div class="small-box bg-gradient-danger elevation-2">
                                <div class="inner">
                                    <h3>Rs. <?= number_format($overviewStats['month_expenses']); ?></h3>
                                    <p class="font-weight-bold">Expenses (<?= date('M Y'); ?>)</p>
                                </div>
                                <div class="icon"><i class="fas fa-wallet"></i></div>
                                <a href="RPTexpenseMonth.php" class="small-box-footer">Expense Breakdown <i class="fas fa-arrow-circle-right"></i></a>
                            </div>
                        </div>
                    </div>

                    <!-- Super Admin Quick Shortcuts -->
                    <div class="row mb-4">
                        <div class="col-md-3 col-6 mb-2 mb-md-0">
                            <a href="rolesPermissions.php" class="btn btn-outline-primary btn-block p-3 quick-action-card">
                                <i class="fas fa-shield-alt fa-2x mb-2 text-primary d-block"></i>
                                <strong>Roles & Permissions</strong>
                            </a>
                        </div>
                        <div class="col-md-3 col-6 mb-2 mb-md-0">
                            <a href="viewUsers.php" class="btn btn-outline-dark btn-block p-3 quick-action-card">
                                <i class="fas fa-users-cog fa-2x mb-2 text-dark d-block"></i>
                                <strong>User Accounts</strong>
                            </a>
                        </div>
                        <div class="col-md-3 col-6">
                            <a href="Staff.php" class="btn btn-outline-info btn-block p-3 quick-action-card">
                                <i class="fas fa-user-tie fa-2x mb-2 text-info d-block"></i>
                                <strong>Staff Directory</strong>
                            </a>
                        </div>
                        <div class="col-md-3 col-6">
                            <a href="auditLogs.php" class="btn btn-outline-warning btn-block p-3 quick-action-card">
                                <i class="fas fa-clipboard-check fa-2x mb-2 text-warning d-block"></i>
                                <strong>Security Audit Logs</strong>
                            </a>
                        </div>
                    </div>

                    <!-- Provincial Chart & Course Popularity -->
                    <div class="row">
                        <div class="col-lg-8 col-12">
                            <div class="card card-custom elevation-1">
                                <div class="card-header border-0 bg-light d-flex justify-content-between align-items-center">
                                    <h3 class="card-title font-weight-bold mb-0">
                                        <i class="fas fa-chart-line text-primary mr-2"></i>Punjab 7-Month Performance Trend
                                    </h3>
                                    <a href="RPTincomeMonth.php" class="small font-weight-bold text-primary">Detailed Reports &rarr;</a>
                                </div>
                                <div class="card-body">
                                    <div class="position-relative" style="height: 310px;">
                                        <canvas id="analytics-chart"></canvas>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-4 col-12">
                            <div class="card card-custom elevation-1">
                                <div class="card-header border-0 bg-light">
                                    <h3 class="card-title font-weight-bold mb-0">
                                        <i class="fas fa-graduation-cap text-success mr-2"></i>Top Courses
                                    </h3>
                                </div>
                                <div class="card-body p-0">
                                    <ul class="list-group list-group-flush">
                                        <?php foreach ($courseDistribution as $c): ?>
                                            <li class="list-group-item d-flex justify-content-between align-items-center py-3">
                                                <span><i class="fas fa-car mr-2 text-muted"></i><?= e($c->coursename); ?></span>
                                                <span class="badge badge-primary badge-pill font-weight-bold px-3 py-1"><?= number_format($c->count); ?></span>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Inter-City Performance Comparison Table -->
                    <div class="card card-custom elevation-1">
                        <div class="card-header bg-dark">
                            <h3 class="card-title font-weight-bold mb-0">
                                <i class="fas fa-city mr-2"></i>Inter-City Performance Breakdown (Punjab)
                            </h3>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover table-striped mb-0 table-custom text-center">
                                    <thead class="bg-light">
                                        <tr>
                                            <th class="text-left">City Name</th>
                                            <th>Branches</th>
                                            <th>Total Students</th>
                                            <th>Passed Students</th>
                                            <th>MTD Income</th>
                                            <th>MTD Expenses</th>
                                            <th>Net Balance</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($cityMatrix as $c): 
                                            $net = $c->month_income - $c->month_expenses;
                                        ?>
                                            <tr>
                                                <td class="text-left font-weight-bold text-primary">
                                                    <i class="fas fa-map-marker-alt text-danger mr-2"></i><?= e($c->city_name); ?> (<?= e($c->city_code); ?>)
                                                </td>
                                                <td><span class="badge badge-secondary px-2 py-1"><?= $c->total_schools; ?></span></td>
                                                <td><span class="badge badge-info px-2 py-1"><?= number_format($c->total_admissions); ?></span></td>
                                                <td><span class="badge badge-success px-2 py-1"><?= number_format($c->passed_admissions); ?></span></td>
                                                <td class="font-weight-bold text-success">Rs. <?= number_format($c->month_income); ?></td>
                                                <td class="font-weight-bold text-danger">Rs. <?= number_format($c->month_expenses); ?></td>
                                                <td class="font-weight-bold <?= $net >= 0 ? 'text-success' : 'text-danger'; ?>">
                                                    Rs. <?= number_format($net); ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Recent Security Audit Events -->
                    <div class="card card-custom elevation-1">
                        <div class="card-header bg-light d-flex justify-content-between align-items-center">
                            <h3 class="card-title font-weight-bold mb-0">
                                <i class="fas fa-shield-alt text-warning mr-2"></i>Recent Security & Audit Logs
                            </h3>
                            <a href="auditLogs.php" class="small font-weight-bold text-primary">Full Audit Trail &rarr;</a>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover mb-0 text-center">
                                    <thead class="bg-light">
                                        <tr>
                                            <th>Timestamp</th>
                                            <th>User</th>
                                            <th>Action</th>
                                            <th>Target</th>
                                            <th class="text-left">Details</th>
                                            <th>IP Address</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recentAuditLogs as $log): ?>
                                            <tr>
                                                <td class="small text-muted"><?= date('d-M H:i', strtotime($log->created_at)); ?></td>
                                                <td class="font-weight-bold"><?= e($log->username ?? 'System'); ?></td>
                                                <td>
                                                    <span class="badge badge-<?= $log->action === 'DELETE' ? 'danger' : ($log->action === 'CREATE' ? 'success' : 'info'); ?>">
                                                        <?= e($log->action); ?>
                                                    </span>
                                                </td>
                                                <td><code><?= e($log->target_table); ?> #<?= e($log->target_id); ?></code></td>
                                                <td class="text-left small"><?= e($log->details ?? '-'); ?></td>
                                                <td class="small text-muted"><?= e($log->ip_address); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                <!-- ============================================================== -->
                <!-- B. ADMIN (CITY ADMIN) DASHBOARD                                -->
                <!-- ============================================================== -->
                <?php elseif ($isCity): ?>
                    <!-- City KPI Tiles -->
                    <div class="row">
                        <div class="col-lg-3 col-6">
                            <div class="small-box bg-primary elevation-2">
                                <div class="inner">
                                    <h3><?= number_format($overviewStats['total_students']); ?></h3>
                                    <p class="font-weight-bold">City Students (<?= e($cityName); ?>)</p>
                                </div>
                                <div class="icon"><i class="fas fa-users"></i></div>
                                <a href="tableStudentsAjax.php" class="small-box-footer">Directory <i class="fas fa-arrow-circle-right"></i></a>
                            </div>
                        </div>
                        <div class="col-lg-3 col-6">
                            <div class="small-box bg-info elevation-2">
                                <div class="inner">
                                    <h3><?= number_format($overviewStats['month_admissions']); ?></h3>
                                    <p class="font-weight-bold">City Admissions (<?= date('M Y'); ?>)</p>
                                </div>
                                <div class="icon"><i class="fas fa-user-plus"></i></div>
                                <a href="RPTstudentMonth.php" class="small-box-footer">View Admissions <i class="fas fa-arrow-circle-right"></i></a>
                            </div>
                        </div>
                        <div class="col-lg-3 col-6">
                            <div class="small-box bg-success elevation-2">
                                <div class="inner">
                                    <h3>Rs. <?= number_format($overviewStats['month_income']); ?></h3>
                                    <p class="font-weight-bold">City Income (<?= date('M Y'); ?>)</p>
                                </div>
                                <div class="icon"><i class="fas fa-coins"></i></div>
                                <a href="RPTincomeMonth.php" class="small-box-footer">View Income <i class="fas fa-arrow-circle-right"></i></a>
                            </div>
                        </div>
                        <div class="col-lg-3 col-6">
                            <div class="small-box bg-danger elevation-2">
                                <div class="inner">
                                    <h3>Rs. <?= number_format($overviewStats['month_expenses']); ?></h3>
                                    <p class="font-weight-bold">City Expenses (<?= date('M Y'); ?>)</p>
                                </div>
                                <div class="icon"><i class="fas fa-wallet"></i></div>
                                <a href="RPTexpenseMonth.php" class="small-box-footer">View Expenses <i class="fas fa-arrow-circle-right"></i></a>
                            </div>
                        </div>
                    </div>

                    <!-- City Admin Quick Actions -->
                    <div class="row mb-4">
                        <div class="col-md-3 col-6 mb-2 mb-md-0">
                            <a href="Staff.php" class="btn btn-outline-primary btn-block p-3 quick-action-card">
                                <i class="fas fa-user-tie fa-2x mb-2 text-primary d-block"></i>
                                <strong>Manage Staff</strong>
                            </a>
                        </div>
                        <div class="col-md-3 col-6 mb-2 mb-md-0">
                            <a href="viewUsers.php" class="btn btn-outline-dark btn-block p-3 quick-action-card">
                                <i class="fas fa-users-cog fa-2x mb-2 text-dark d-block"></i>
                                <strong>City Users</strong>
                            </a>
                        </div>
                        <div class="col-md-3 col-6">
                            <a href="RPTincomeSchool.php" class="btn btn-outline-success btn-block p-3 quick-action-card">
                                <i class="fas fa-chart-bar fa-2x mb-2 text-success d-block"></i>
                                <strong>Income by Branch</strong>
                            </a>
                        </div>
                        <div class="col-md-3 col-6">
                            <a href="RPTexpenseSchool.php" class="btn btn-outline-warning btn-block p-3 quick-action-card">
                                <i class="fas fa-file-invoice-dollar fa-2x mb-2 text-warning d-block"></i>
                                <strong>Expense by Branch</strong>
                            </a>
                        </div>
                    </div>

                    <!-- City Performance Trend Chart -->
                    <div class="card card-custom elevation-1">
                        <div class="card-header border-0 bg-light d-flex justify-content-between align-items-center">
                            <h3 class="card-title font-weight-bold mb-0">
                                <i class="fas fa-chart-line text-primary mr-2"></i><?= e($cityName); ?> 7-Month Financial Trend
                            </h3>
                            <a href="RPTincomeMonth.php" class="small font-weight-bold text-primary">Detailed Reports &rarr;</a>
                        </div>
                        <div class="card-body">
                            <div class="position-relative" style="height: 300px;">
                                <canvas id="analytics-chart"></canvas>
                            </div>
                        </div>
                    </div>

                    <!-- Branch Performance Matrix for This City -->
                    <div class="card card-custom elevation-1">
                        <div class="card-header bg-dark">
                            <h3 class="card-title font-weight-bold mb-0">
                                <i class="fas fa-school mr-2"></i>Driving School Branches in <?= e($cityName); ?>
                            </h3>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover table-striped mb-0 table-custom text-center">
                                    <thead class="bg-light">
                                        <tr>
                                            <th class="text-left">Branch Location</th>
                                            <th>Code</th>
                                            <th>Total Enrolled</th>
                                            <th>Passed Students</th>
                                            <th>MTD Income</th>
                                            <th>MTD Expenses</th>
                                            <th>Net Margin</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($branchMatrix as $b): 
                                            $net = $b->month_income - $b->month_expense;
                                        ?>
                                            <tr>
                                                <td class="text-left font-weight-bold"><?= e($b->school_name); ?></td>
                                                <td><span class="badge badge-secondary"><?= e($b->schoolcode); ?></span></td>
                                                <td><span class="badge badge-primary px-3"><?= number_format($b->total_enrollments); ?></span></td>
                                                <td><span class="badge badge-success px-3"><?= number_format($b->passed_students); ?></span></td>
                                                <td class="font-weight-bold text-success">Rs. <?= number_format($b->month_income); ?></td>
                                                <td class="font-weight-bold text-danger">Rs. <?= number_format($b->month_expense); ?></td>
                                                <td class="font-weight-bold <?= $net >= 0 ? 'text-success' : 'text-danger'; ?>">
                                                    Rs. <?= number_format($net); ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                <!-- ============================================================== -->
                <!-- C. SCHOOL INCHARGE DASHBOARD                                   -->
                <!-- ============================================================== -->
                <?php elseif ($isInch): ?>
                    <!-- School Incharge Operational Tiles -->
                    <div class="row">
                        <div class="col-lg-3 col-6">
                            <div class="small-box bg-primary elevation-2">
                                <div class="inner">
                                    <h3><?= number_format($overviewStats['active_students']); ?></h3>
                                    <p class="font-weight-bold">Active Students</p>
                                </div>
                                <div class="icon"><i class="fas fa-user-clock"></i></div>
                                <a href="activeStudents.php" class="small-box-footer">View Active <i class="fas fa-arrow-circle-right"></i></a>
                            </div>
                        </div>
                        <div class="col-lg-3 col-6">
                            <div class="small-box bg-info elevation-2">
                                <div class="inner">
                                    <h3><?= number_format($overviewStats['month_admissions']); ?></h3>
                                    <p class="font-weight-bold">Admissions (<?= date('M Y'); ?>)</p>
                                </div>
                                <div class="icon"><i class="fas fa-user-check"></i></div>
                                <a href="RPTstudentMonth.php" class="small-box-footer">Monthly Report <i class="fas fa-arrow-circle-right"></i></a>
                            </div>
                        </div>
                        <div class="col-lg-3 col-6">
                            <div class="small-box bg-success elevation-2">
                                <div class="inner">
                                    <h3>Rs. <?= number_format($overviewStats['month_income']); ?></h3>
                                    <p class="font-weight-bold">Branch Income (MTD)</p>
                                </div>
                                <div class="icon"><i class="fas fa-coins"></i></div>
                                <a href="RPTincomeMonth.php" class="small-box-footer">Income Records <i class="fas fa-arrow-circle-right"></i></a>
                            </div>
                        </div>
                        <div class="col-lg-3 col-6">
                            <div class="small-box bg-danger elevation-2">
                                <div class="inner">
                                    <h3>Rs. <?= number_format($overviewStats['month_expenses']); ?></h3>
                                    <p class="font-weight-bold">Branch Expenses (MTD)</p>
                                </div>
                                <div class="icon"><i class="fas fa-gas-pump"></i></div>
                                <a href="RPTexpenseMonth.php" class="small-box-footer">Expense Records <i class="fas fa-arrow-circle-right"></i></a>
                            </div>
                        </div>
                    </div>

                    <!-- Incharge Quick Actions -->
                    <div class="row mb-4">
                        <div class="col-md-3 col-6 mb-2 mb-md-0">
                            <a href="newExpense.php" class="btn btn-outline-danger btn-block p-3 quick-action-card">
                                <i class="fas fa-minus-circle fa-2x mb-2 text-danger d-block"></i>
                                <strong>Add General Expense</strong>
                            </a>
                        </div>
                        <div class="col-md-3 col-6 mb-2 mb-md-0">
                            <a href="newPetrolExpense.php" class="btn btn-outline-warning btn-block p-3 quick-action-card">
                                <i class="fas fa-gas-pump fa-2x mb-2 text-warning d-block"></i>
                                <strong>Add Petrol Expense</strong>
                            </a>
                        </div>
                        <div class="col-md-3 col-6">
                            <a href="licenseTestSheet.php" class="btn btn-outline-info btn-block p-3 quick-action-card">
                                <i class="fas fa-clipboard-list fa-2x mb-2 text-info d-block"></i>
                                <strong>License Test Sheet</strong>
                            </a>
                        </div>
                        <div class="col-md-3 col-6">
                            <a href="printCertificate.php" class="btn btn-outline-success btn-block p-3 quick-action-card">
                                <i class="fas fa-certificate fa-2x mb-2 text-success d-block"></i>
                                <strong>Print Certificate</strong>
                            </a>
                        </div>
                    </div>

                    <!-- Branch Analytics & Petrol Consumption -->
                    <div class="row">
                        <div class="col-lg-8 col-12">
                            <div class="card card-custom elevation-1">
                                <div class="card-header border-0 bg-light d-flex justify-content-between align-items-center">
                                    <h3 class="card-title font-weight-bold mb-0">
                                        <i class="fas fa-chart-line text-primary mr-2"></i>Branch Performance History
                                    </h3>
                                    <span class="text-muted small"><?= e($schoolName); ?></span>
                                </div>
                                <div class="card-body">
                                    <div class="position-relative" style="height: 290px;">
                                        <canvas id="analytics-chart"></canvas>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Petrol Fuel Tracker Widget -->
                        <div class="col-lg-4 col-12">
                            <div class="card card-custom elevation-1">
                                <div class="card-header border-0 bg-light">
                                    <h3 class="card-title font-weight-bold mb-0">
                                        <i class="fas fa-gas-pump text-danger mr-2"></i>Monthly Vehicle Fuel
                                    </h3>
                                </div>
                                <div class="card-body p-3">
                                    <?php if (!empty($fuelData)): ?>
                                        <?php foreach ($fuelData as $f): ?>
                                            <div class="kpi-mini-card mb-2" style="border-left-color: #dc3545;">
                                                <div class="d-flex justify-content-between align-items-center">
                                                    <span class="font-weight-bold">Vehicle #<?= e($f->idvehicle); ?></span>
                                                    <span class="badge badge-danger"><?= number_format($f->total_liters, 1); ?> Liters</span>
                                                </div>
                                                <div class="small text-muted mt-1 d-flex justify-content-between">
                                                    <span>Cost: Rs. <?= number_format($f->total_cost); ?></span>
                                                    <span><?= $f->total_receipts; ?> slips logged</span>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <div class="text-center py-4 text-muted">
                                            <i class="fas fa-gas-pump fa-2x mb-2 opacity-50"></i>
                                            <p class="small mb-0">No fuel entries logged this month.</p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="card-footer bg-light text-center">
                                    <a href="newPetrolExpense.php" class="btn btn-sm btn-outline-danger font-weight-bold">
                                        <i class="fas fa-plus mr-1"></i>Log Fuel Receipt
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>

                <!-- ============================================================== -->
                <!-- D. DATA ENTRY OPERATOR (DEO) DASHBOARD                         -->
                <!-- ============================================================== -->
                <?php else: ?>
                    <!-- DEO Operational Tiles (Strictly Non-Financial) -->
                    <div class="row">
                        <div class="col-lg-3 col-6">
                            <div class="small-box bg-gradient-primary elevation-2">
                                <div class="inner">
                                    <h3><?= number_format($deskKPIs['today_enrollments']); ?></h3>
                                    <p class="font-weight-bold">Today's Enrollments</p>
                                </div>
                                <div class="icon"><i class="fas fa-user-plus"></i></div>
                                <a href="newEnroll.php" class="small-box-footer">New Enrollment <i class="fas fa-arrow-circle-right"></i></a>
                            </div>
                        </div>
                        <div class="col-lg-3 col-6">
                            <div class="small-box bg-gradient-warning elevation-2">
                                <div class="inner text-white">
                                    <h3><?= number_format($deskKPIs['pending_vouchers']); ?></h3>
                                    <p class="font-weight-bold">Pending Vouchers</p>
                                </div>
                                <div class="icon"><i class="fas fa-file-invoice-dollar"></i></div>
                                <a href="viewVoucher.php" class="small-box-footer">Search Voucher <i class="fas fa-arrow-circle-right"></i></a>
                            </div>
                        </div>
                        <div class="col-lg-3 col-6">
                            <div class="small-box bg-gradient-success elevation-2">
                                <div class="inner">
                                    <h3><?= number_format($deskKPIs['month_admissions']); ?></h3>
                                    <p class="font-weight-bold">Registered (<?= date('M Y'); ?>)</p>
                                </div>
                                <div class="icon"><i class="fas fa-file-signature"></i></div>
                                <a href="activeStudents.php" class="small-box-footer">Active Students <i class="fas fa-arrow-circle-right"></i></a>
                            </div>
                        </div>
                        <div class="col-lg-3 col-6">
                            <div class="small-box bg-gradient-danger elevation-2">
                                <div class="inner">
                                    <h3><?= number_format($deskKPIs['missing_photos']); ?></h3>
                                    <p class="font-weight-bold">Missing Photos</p>
                                </div>
                                <div class="icon"><i class="fas fa-camera"></i></div>
                                <a href="addPhoto.php" class="small-box-footer">Capture Photo <i class="fas fa-arrow-circle-right"></i></a>
                            </div>
                        </div>
                    </div>

                    <!-- DEO Quick Workflow Action Cards -->
                    <div class="card card-custom elevation-1 mb-4">
                        <div class="card-header bg-light">
                            <h3 class="card-title font-weight-bold mb-0">
                                <i class="fas fa-desktop text-info mr-2"></i>Front-Desk Quick Workflows
                            </h3>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-3 col-6 mb-3">
                                    <a href="newEnroll.php" class="btn btn-outline-primary btn-block p-4 quick-action-card">
                                        <i class="fas fa-user-plus fa-3x mb-2 text-primary d-block"></i>
                                        <strong style="font-size: 1.1rem;">1. New Enrollment</strong>
                                        <div class="small text-muted mt-1">Generate Initial Fee Voucher</div>
                                    </a>
                                </div>
                                <div class="col-md-3 col-6 mb-3">
                                    <a href="viewVoucher.php" class="btn btn-outline-warning btn-block p-4 quick-action-card">
                                        <i class="fas fa-file-invoice-dollar fa-3x mb-2 text-warning d-block"></i>
                                        <strong style="font-size: 1.1rem;">2. Duplicate Voucher</strong>
                                        <div class="small text-muted mt-1">Search & Re-print Vouchers</div>
                                    </a>
                                </div>
                                <div class="col-md-3 col-6 mb-3">
                                    <a href="newAdmission.php" class="btn btn-outline-success btn-block p-4 quick-action-card">
                                        <i class="fas fa-file-signature fa-3x mb-2 text-success d-block"></i>
                                        <strong style="font-size: 1.1rem;">3. Register Student</strong>
                                        <div class="small text-muted mt-1">Finalize Admission via Voucher</div>
                                    </a>
                                </div>
                                <div class="col-md-3 col-6 mb-3">
                                    <a href="addPhoto.php" class="btn btn-outline-danger btn-block p-4 quick-action-card">
                                        <i class="fas fa-camera fa-3x mb-2 text-danger d-block"></i>
                                        <strong style="font-size: 1.1rem;">4. Capture Photo</strong>
                                        <div class="small text-muted mt-1">Webcam or File Upload</div>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- ============================================================== -->
                <!-- SHARED RECENT ADMISSIONS TABLE (STRICTLY SCOPED)               -->
                <!-- ============================================================== -->
                <div class="card card-custom elevation-1">
                    <div class="card-header bg-light d-flex justify-content-between align-items-center">
                        <h3 class="card-title font-weight-bold mb-0">
                            <i class="fas fa-history text-secondary mr-2"></i>Recent Admissions
                            <span class="badge badge-light border ml-2">
                                <?= $isSuper ? 'Punjab-Wide' : ($isCity ? e($cityName) : e($schoolName)); ?>
                            </span>
                        </h3>
                        <a href="tableStudentsAjax.php" class="small font-weight-bold text-primary">View Student Directory &rarr;</a>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover table-striped mb-0 text-center">
                                <thead class="bg-light">
                                    <tr>
                                        <th>Registration</th>
                                        <th class="text-left">Student Name</th>
                                        <th>CNIC</th>
                                        <th>Course</th>
                                        <?php if ($isSuper || $isCity): ?>
                                            <th>School Branch</th>
                                        <?php endif; ?>
                                        <th>Status</th>
                                        <th>Admission Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!empty($recentAdmissions)): ?>
                                        <?php foreach ($recentAdmissions as $row): 
                                            $statusBadge = ((int)$row->status === 0) 
                                                ? '<span class="badge badge-primary px-2 py-1">Active</span>' 
                                                : '<span class="badge badge-success px-2 py-1">Passed</span>';
                                        ?>
                                            <tr>
                                                <td class="font-weight-bold"><?= e($row->registration); ?></td>
                                                <td class="text-left font-weight-bold text-dark"><?= e(strtoupper($row->fullname)); ?></td>
                                                <td><?= e($row->cnic); ?></td>
                                                <td><span class="badge badge-info px-2 py-1"><?= e($row->coursename); ?></span></td>
                                                <?php if ($isSuper || $isCity): ?>
                                                    <td class="small font-weight-bold text-muted"><?= e($row->school_name); ?></td>
                                                <?php endif; ?>
                                                <td><?= $statusBadge; ?></td>
                                                <td class="text-muted small"><?= date('d-M-Y', strtotime($row->admission_date)); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="7" class="py-4 text-muted">No recent admissions found in this scope.</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            </div>
        </section>
    </div>

    <!-- Footer -->
    <?php include('footer.php'); ?>
</div>

<?php include('footerPlugins.php'); ?>

<?php if (!$isDeo && isset($trendData)): ?>
<script>
$(function() {
    'use strict';
    var canvas = document.getElementById('analytics-chart');
    if (!canvas) return;

    var ctx = canvas.getContext('2d');
    var chartLabels  = <?= json_encode($trendData['labels']); ?>;
    var enrollValues = <?= json_encode($trendData['enrollments']); ?>;
    var incomeValues = <?= json_encode($trendData['income']); ?>;
    var expenseValues= <?= json_encode($trendData['expenses']); ?>;

    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: chartLabels,
            datasets: [
                {
                    label: 'Admissions',
                    backgroundColor: '#007bff',
                    borderColor: '#007bff',
                    data: enrollValues,
                    yAxisID: 'y-enroll',
                    barPercentage: 0.6,
                },
                {
                    label: 'Income (Rs.)',
                    backgroundColor: '#28a745',
                    borderColor: '#28a745',
                    data: incomeValues,
                    yAxisID: 'y-income',
                    barPercentage: 0.6,
                },
                {
                    label: 'Expenses (Rs.)',
                    backgroundColor: '#dc3545',
                    borderColor: '#dc3545',
                    data: expenseValues,
                    yAxisID: 'y-income',
                    barPercentage: 0.6,
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            tooltips: {
                mode: 'index',
                intersect: false
            },
            legend: {
                display: true,
                position: 'top'
            },
            scales: {
                yAxes: [
                    {
                        id: 'y-enroll',
                        type: 'linear',
                        position: 'left',
                        ticks: {
                            beginAtZero: true,
                            suggestedMax: 10,
                            precision: 0,
                            fontColor: '#007bff'
                        },
                        gridLines: {
                            display: true,
                            color: 'rgba(0,0,0,0.05)'
                        }
                    },
                    {
                        id: 'y-income',
                        type: 'linear',
                        position: 'right',
                        ticks: {
                            beginAtZero: true,
                            suggestedMax: 1000,
                            fontColor: '#28a745',
                            callback: function(val) {
                                return 'Rs.' + (val >= 1000 ? (val / 1000) + 'k' : val);
                            }
                        },
                        gridLines: {
                            display: false
                        }
                    }
                ],
                xAxes: [{
                    gridLines: {
                        display: false
                    }
                }]
            }
        }
    });
});
</script>
<?php endif; ?>
</body>
</html>
