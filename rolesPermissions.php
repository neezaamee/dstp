<?php
session_start();
require_once('connection.php');
require_once('sessionSet.php');
require_once('Functions.php');

// Access Control: Only Super Admin (Developer) can manage roles & permissions
if (!isSuperAdmin()) {
    header("Location: index.php");
    exit;
}

$pageTitle = "Roles & Permissions Matrix";
$pdo = getPDO();

$feedback = null;
$feedbackType = 'success';

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_permissions'])) {
    if (!isset($_POST['csrf']) || !verify_csrf_token($_POST['csrf'])) {
        $feedback = "Security Error: Invalid or missing CSRF token.";
        $feedbackType = 'danger';
    } else {
        $targetRoleId = (int)($_POST['role_id'] ?? 0);
        $selectedPermIds = isset($_POST['permissions']) && is_array($_POST['permissions']) 
            ? array_map('intval', $_POST['permissions']) 
            : [];

        if ($targetRoleId === 1) {
            $feedback = "Super Admin (Developer) role has permanent, unrestricted access to all permissions and cannot be modified.";
            $feedbackType = 'warning';
        } elseif ($targetRoleId > 1) {
            $role = \App\Models\Role::find($targetRoleId);
            if ($role) {
                $saved = \App\Models\Role::syncPermissions($targetRoleId, $selectedPermIds);
                if ($saved) {
                    // If the logged-in user belongs to this role, refresh session permissions immediately
                    if ((int)$_SESSION['loginRole'] === $targetRoleId) {
                        $_SESSION['user_permissions'] = \App\Models\Role::getPermissionSlugs($targetRoleId);
                    }

                    log_audit_event(
                        $_SESSION['loginUserID'] ?? 0,
                        'UPDATE',
                        'role_permissions',
                        $targetRoleId,
                        "Updated permissions for role: {$role->name} (" . count($selectedPermIds) . " permissions assigned)"
                    );

                    $feedback = "Permissions for <strong>" . e($role->name) . "</strong> updated successfully! Total permissions active: <strong>" . count($selectedPermIds) . "</strong>.";
                    $feedbackType = 'success';
                } else {
                    $feedback = "Database error while updating role permissions. Please try again.";
                    $feedbackType = 'danger';
                }
            } else {
                $feedback = "Selected role does not exist.";
                $feedbackType = 'danger';
            }
        }
    }
}

// Fetch Roles and Permissions Data
$roles = \App\Models\Role::all();
$groupedPermissions = \App\Models\Permission::groupedByModule();
$allPermissions = \App\Models\Permission::all();
$totalPermissionsCount = count($allPermissions);

// Fetch user counts assigned to each role
$userCounts = $pdo->query("SELECT idusertype, COUNT(*) as cnt FROM users GROUP BY idusertype")->fetchAll(PDO::FETCH_KEY_PAIR);

// Active selected role (default to City Admin role_id = 2 if not selected)
$selectedRoleId = (int)($_POST['role_id'] ?? $_GET['role_id'] ?? 2);
if ($selectedRoleId < 1 || !array_filter($roles, fn($r) => (int)$r->id === $selectedRoleId)) {
    $selectedRoleId = 2;
}

$activeRole = \App\Models\Role::find($selectedRoleId);
$activeRolePermIds = \App\Models\Role::getPermissionIds($selectedRoleId);
$activeCount = ($selectedRoleId === 1) ? $totalPermissionsCount : count($activeRolePermIds);
$coveragePercent = $totalPermissionsCount > 0 ? round(($activeCount / $totalPermissionsCount) * 100) : 0;

// Role metadata (Icons, Scopes, Colors)
$roleMeta = [
    1 => [
        'icon' => 'fas fa-crown text-warning',
        'badge' => 'badge-warning',
        'scope' => 'Punjab-Wide (All Cities)',
        'scope_badge' => 'badge-danger',
        'desc' => 'Developer & Super Administrator with unrestricted access across all cities and features.'
    ],
    2 => [
        'icon' => 'fas fa-city text-primary',
        'badge' => 'badge-primary',
        'scope' => 'City-Level Scope',
        'scope_badge' => 'badge-primary',
        'desc' => 'Administrative oversight across all driving schools in their assigned city.'
    ],
    3 => [
        'icon' => 'fas fa-school text-info',
        'badge' => 'badge-info',
        'scope' => 'School-Level Scope',
        'scope_badge' => 'badge-info',
        'desc' => 'Operational incharge of day-to-day staff, admissions, and expenses at an assigned school.'
    ],
    4 => [
        'icon' => 'fas fa-keyboard text-secondary',
        'badge' => 'badge-secondary',
        'scope' => 'Desk Operator',
        'scope_badge' => 'badge-secondary',
        'desc' => 'Front-desk operator assisting with new student enrollments, fee vouchers, and photo capture.'
    ],
];
$currentMeta = $roleMeta[$selectedRoleId] ?? [
    'icon' => 'fas fa-user-shield text-dark',
    'badge' => 'badge-dark',
    'scope' => 'Custom Role',
    'scope_badge' => 'badge-dark',
    'desc' => $activeRole->description ?? ''
];
?>
<!DOCTYPE html>
<html>
<head>
    <?php include('Head.php'); ?>
    <style>
        .role-nav-tabs .nav-link {
            font-size: 0.95rem;
            font-weight: 600;
            color: #495057;
            padding: 12px 20px;
            border-top: 3px solid transparent;
            transition: all 0.2s ease;
        }
        .role-nav-tabs .nav-link.active {
            border-top: 3px solid #007bff;
            background-color: #ffffff;
            color: #007bff;
        }
        .role-nav-tabs .nav-link:hover {
            border-top: 3px solid #6c757d;
        }
        .role-banner {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-left: 5px solid #007bff;
            border-radius: 6px;
        }
        .perm-card {
            border-radius: 6px;
            box-shadow: 0 0 1px rgba(0,0,0,.125), 0 1px 3px rgba(0,0,0,.2);
            transition: transform 0.15s ease, box-shadow 0.15s ease;
        }
        .perm-card:hover {
            box-shadow: 0 4px 10px rgba(0,0,0,.08);
        }
        .perm-card .card-header {
            border-bottom: 1px solid rgba(0,0,0,.08);
            background-color: #fafbfc;
        }
        .perm-row {
            padding: 10px 14px;
            border-bottom: 1px solid #f1f3f5;
            transition: background-color 0.15s ease;
        }
        .perm-row:last-child {
            border-bottom: none;
        }
        .perm-row:hover {
            background-color: #f8fafd;
        }
        .perm-slug-code {
            font-family: SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", monospace;
            font-size: 0.74rem;
            color: #555;
            background: #eef2f7;
            padding: 2px 6px;
            border-radius: 3px;
        }
        .custom-switch .custom-control-label::before {
            cursor: pointer;
        }
        .custom-switch .custom-control-label::after {
            cursor: pointer;
        }
        /* Sticky Action Toolbar */
        .sticky-action-bar {
            position: sticky;
            bottom: 0;
            z-index: 1020;
            background: #ffffff;
            border-top: 2px solid #dee2e6;
            box-shadow: 0 -3px 12px rgba(0,0,0,0.08);
            padding: 12px 24px;
            margin-top: 25px;
            border-radius: 6px;
        }
        .search-clear-btn {
            cursor: pointer;
        }
        .filter-btn.active {
            font-weight: 700;
            box-shadow: inset 0 2px 4px rgba(0,0,0,0.15);
        }
        .perm-highlight {
            background-color: #fff3cd !important;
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
        <!-- Content Header -->
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h1 class="m-0 text-dark font-weight-bold">
                            <i class="fas fa-shield-alt text-primary mr-2"></i>Roles & Permissions Matrix
                        </h1>
                        <small class="text-muted">Define granular capabilities and access scopes for Punjab Driving School CMS roles</small>
                    </div>
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="index.php"><i class="fas fa-home mr-1"></i>Home</a></li>
                            <li class="breadcrumb-item"><a href="viewUsers.php">User Management</a></li>
                            <li class="breadcrumb-item active">Roles & Permissions</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main content -->
        <section class="content">
            <div class="container-fluid">

                <?php if ($feedback): ?>
                <div class="alert alert-<?= $feedbackType; ?> alert-dismissible fade show elevation-1" role="alert">
                    <div class="d-flex align-items-center">
                        <i class="fas <?= $feedbackType === 'success' ? 'fa-check-circle' : 'fa-exclamation-triangle'; ?> fa-2x mr-3"></i>
                        <div><?= $feedback; ?></div>
                    </div>
                    <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <?php endif; ?>

                <!-- Role Selection Tabs -->
                <div class="card card-primary card-outline card-outline-tabs elevation-1 mb-3">
                    <div class="card-header p-0 border-bottom-0">
                        <ul class="nav nav-tabs role-nav-tabs" role="tablist">
                            <?php foreach ($roles as $r): 
                                $rId = (int)$r->id;
                                $isActive = ($rId === $selectedRoleId);
                                $rUsers = $userCounts[$rId] ?? 0;
                            ?>
                                <li class="nav-item">
                                    <a class="nav-link <?= $isActive ? 'active' : ''; ?>" href="rolesPermissions.php?role_id=<?= $rId; ?>">
                                        <i class="<?= $roleMeta[$rId]['icon'] ?? 'fas fa-user-shield'; ?> mr-2"></i>
                                        <?= e($r->name); ?>
                                        <span class="badge badge-pill badge-light border ml-2"><?= $rUsers; ?> users</span>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>

                <!-- Active Role Overview Banner -->
                <div class="card elevation-1 role-banner p-3 mb-3">
                    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center">
                        <div>
                            <div class="d-flex align-items-center mb-1">
                                <h3 class="font-weight-bold mb-0 text-dark mr-2">
                                    <i class="<?= $currentMeta['icon']; ?> mr-1"></i>
                                    <?= e($activeRole->name); ?>
                                </h3>
                                <span class="badge <?= $currentMeta['scope_badge']; ?> px-2 py-1 mr-2">
                                    <i class="fas fa-map-marker-alt mr-1"></i><?= e($currentMeta['scope']); ?>
                                </span>
                                <code class="perm-slug-code">slug: <?= e($activeRole->slug); ?></code>
                            </div>
                            <p class="text-muted mb-0 small"><?= e($currentMeta['desc']); ?></p>
                        </div>
                        <div class="mt-3 mt-md-0 text-md-right" style="min-width: 250px;">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="small font-weight-bold text-muted text-uppercase">Permission Coverage</span>
                                <span class="badge badge-primary font-weight-bold" id="coverageBadge">
                                    <?= $activeCount; ?> / <?= $totalPermissionsCount; ?> (<?= $coveragePercent; ?>%)
                                </span>
                            </div>
                            <div class="progress progress-xs" style="height: 8px;">
                                <div class="progress-bar <?= $coveragePercent > 50 ? 'bg-success' : 'bg-primary'; ?>" 
                                     id="coverageProgressBar" 
                                     style="width: <?= $coveragePercent; ?>%"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Form for Matrix Configuration -->
                <form method="POST" action="rolesPermissions.php" id="rolePermissionsForm">
                    <input type="hidden" name="csrf" value="<?= generate_csrf_token(); ?>">
                    <input type="hidden" name="role_id" value="<?= $selectedRoleId; ?>">

                    <!-- Interactive Filter & Action Bar -->
                    <div class="card elevation-1 mb-3">
                        <div class="card-body py-2 px-3">
                            <div class="row align-items-center">
                                <!-- Search Box -->
                                <div class="col-md-5 col-12 mb-2 mb-md-0">
                                    <div class="input-group input-group-sm">
                                        <div class="input-group-prepend">
                                            <span class="input-group-text bg-white"><i class="fas fa-search text-muted"></i></span>
                                        </div>
                                        <input type="text" 
                                               id="permSearchInput" 
                                               class="form-control" 
                                               placeholder="Filter permissions by keyword (e.g. 'delete', 'voucher', 'report', 'student')...">
                                        <div class="input-group-append">
                                            <button class="btn btn-outline-secondary" type="button" id="clearSearchBtn" title="Clear Search">
                                                <i class="fas fa-times"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                <!-- Filter Buttons -->
                                <div class="col-md-4 col-12 mb-2 mb-md-0 text-md-center">
                                    <div class="btn-group btn-group-sm" role="group">
                                        <button type="button" class="btn btn-outline-secondary filter-btn active" data-filter="all">
                                            All (<span id="totalVisibleCount"><?= $totalPermissionsCount; ?></span>)
                                        </button>
                                        <button type="button" class="btn btn-outline-success filter-btn" data-filter="granted">
                                            Granted (<span id="filterGrantedCount"><?= $activeCount; ?></span>)
                                        </button>
                                        <button type="button" class="btn btn-outline-danger filter-btn" data-filter="denied">
                                            Denied (<span id="filterDeniedCount"><?= ($totalPermissionsCount - $activeCount); ?></span>)
                                        </button>
                                    </div>
                                </div>

                                <!-- Quick Bulk Action Buttons -->
                                <div class="col-md-3 col-12 text-md-right">
                                    <?php if ($selectedRoleId !== 1): ?>
                                        <button type="button" class="btn btn-sm btn-outline-success mr-1" id="btnSelectAll" title="Grant All Permissions">
                                            <i class="fas fa-check-double mr-1"></i>Select All
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-danger mr-1" id="btnUnselectAll" title="Revoke All Permissions">
                                            <i class="fas fa-undo mr-1"></i>Clear All
                                        </button>
                                    <?php endif; ?>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnToggleAllCards" title="Expand/Collapse Modules">
                                        <i class="fas fa-compress-arrows-alt"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <?php if ($selectedRoleId === 1): ?>
                    <!-- Super Admin Permanent System Warning -->
                    <div class="callout callout-info elevation-1 mb-3">
                        <h5><i class="fas fa-info-circle text-info mr-2"></i>Super Admin (Developer) Role Locked</h5>
                        <p class="mb-0 text-muted">
                            The <strong>Super Admin</strong> role is the root system principal. It permanently bypasses all permission gates and has unrestricted access across all cities in Punjab. Switches are enabled and locked for security.
                        </p>
                    </div>
                    <?php endif; ?>

                    <!-- Grouped Permission Modules Grid -->
                    <div class="row">
                        <?php 
                        $moduleVisuals = [
                            'Desk Operations'     => ['icon' => 'fa-desktop', 'color' => 'info', 'border' => '#17a2b8'],
                            'Students & Licensing'=> ['icon' => 'fa-user-graduate', 'color' => 'primary', 'border' => '#007bff'],
                            'Expenses'            => ['icon' => 'fa-wallet', 'color' => 'danger', 'border' => '#dc3545'],
                            'Analytics & Reports' => ['icon' => 'fa-chart-pie', 'color' => 'success', 'border' => '#28a745'],
                            'Staff Management'    => ['icon' => 'fa-user-tie', 'color' => 'secondary', 'border' => '#6c757d'],
                            'User Management'     => ['icon' => 'fa-users-cog', 'color' => 'dark', 'border' => '#343a40'],
                            'System & Security'   => ['icon' => 'fa-lock', 'color' => 'warning', 'border' => '#ffc107'],
                        ];

                        foreach ($groupedPermissions as $moduleName => $modulePerms): 
                            $vis = $moduleVisuals[$moduleName] ?? ['icon' => 'fa-cube', 'color' => 'primary', 'border' => '#007bff'];
                            $moduleId = preg_replace('/[^a-z0-9]/i', '_', strtolower($moduleName));
                            $modTotal = count($modulePerms);
                            
                            // Calculate module active count
                            $modActive = 0;
                            foreach ($modulePerms as $mp) {
                                if (in_array((int)$mp->id, $activeRolePermIds, true) || $selectedRoleId === 1) {
                                    $modActive++;
                                }
                            }
                        ?>
                            <div class="col-lg-6 col-12 module-column" data-module="<?= e(strtolower($moduleName)); ?>">
                                <div class="card perm-card card-outline card-<?= $vis['color']; ?>" style="border-top-width: 3px;" id="card_<?= $moduleId; ?>">
                                    <div class="card-header d-flex justify-content-between align-items-center py-2 px-3">
                                        <div class="d-flex align-items-center">
                                            <i class="fas <?= $vis['icon']; ?> text-<?= $vis['color']; ?> mr-2" style="font-size: 1.1rem;"></i>
                                            <span class="font-weight-bold text-dark" style="font-size: 1rem;"><?= e($moduleName); ?></span>
                                            <span class="badge badge-pill badge-<?= ($modActive === $modTotal) ? 'success' : ($modActive > 0 ? 'primary' : 'light border'); ?> ml-2 module-badge-counter" 
                                                  id="badge_<?= $moduleId; ?>">
                                                <?= $modActive; ?> / <?= $modTotal; ?> Active
                                            </span>
                                        </div>
                                        <div class="card-tools">
                                            <?php if ($selectedRoleId !== 1): ?>
                                                <button type="button" class="btn btn-xs btn-outline-primary btn-mod-all mr-1" data-target="module_<?= $moduleId; ?>">
                                                    All
                                                </button>
                                                <button type="button" class="btn btn-xs btn-outline-secondary btn-mod-none mr-2" data-target="module_<?= $moduleId; ?>">
                                                    None
                                                </button>
                                            <?php endif; ?>
                                            <button type="button" class="btn btn-tool" data-card-widget="collapse">
                                                <i class="fas fa-minus"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="card-body p-0" id="module_<?= $moduleId; ?>">
                                        <?php foreach ($modulePerms as $perm): 
                                            $pId = (int)$perm->id;
                                            $isChecked = in_array($pId, $activeRolePermIds, true) || $selectedRoleId === 1;
                                            $disabledAttr = ($selectedRoleId === 1) ? 'disabled' : '';
                                            $searchableText = strtolower($perm->name . ' ' . $perm->slug . ' ' . ($perm->description ?? '') . ' ' . $moduleName);
                                        ?>
                                            <div class="perm-row d-flex align-items-start" data-search="<?= e($searchableText); ?>" data-granted="<?= $isChecked ? '1' : '0'; ?>">
                                                <div class="custom-control custom-switch mt-1 mr-3">
                                                    <input type="checkbox" 
                                                           class="custom-control-input perm-switch" 
                                                           id="perm_<?= $pId; ?>" 
                                                           name="permissions[]" 
                                                           value="<?= $pId; ?>" 
                                                           data-module-id="<?= $moduleId; ?>"
                                                           <?= $isChecked ? 'checked' : ''; ?> 
                                                           <?= $disabledAttr; ?>>
                                                    <label class="custom-control-label" for="perm_<?= $pId; ?>"></label>
                                                </div>
                                                <div class="flex-grow-1">
                                                    <div class="d-flex flex-wrap justify-content-between align-items-center">
                                                        <label for="perm_<?= $pId; ?>" class="font-weight-bold text-dark mb-0 perm-title" style="cursor: pointer; font-size: 0.92rem;">
                                                            <?= e($perm->name); ?>
                                                        </label>
                                                        <code class="perm-slug-code"><?= e($perm->slug); ?></code>
                                                    </div>
                                                    <?php if (!empty($perm->description)): ?>
                                                        <div class="text-muted small mt-1 perm-desc"><?= e($perm->description); ?></div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Empty Search Alert -->
                    <div id="noMatchAlert" class="alert alert-warning text-center py-4 elevation-1" style="display: none;">
                        <i class="fas fa-search fa-2x mb-2 text-warning"></i>
                        <h5>No permissions match your filter criteria</h5>
                        <p class="text-muted mb-2">Try clearing your search keyword or switching the status filter.</p>
                        <button type="button" class="btn btn-sm btn-primary" id="btnResetFilters">Reset Filters</button>
                    </div>

                    <!-- Sticky Bottom Action Toolbar -->
                    <?php if ($selectedRoleId !== 1): ?>
                    <div class="sticky-action-bar d-flex flex-column flex-md-row justify-content-between align-items-center elevation-2">
                        <div class="d-flex align-items-center mb-2 mb-md-0">
                            <i class="<?= $currentMeta['icon']; ?> fa-2x mr-3"></i>
                            <div>
                                <h6 class="font-weight-bold mb-0 text-dark">
                                    Updating: <span class="text-primary"><?= e($activeRole->name); ?></span>
                                </h6>
                                <span class="text-muted small">
                                    <span id="selectedCountText"><?= $activeCount; ?></span> of <?= $totalPermissionsCount; ?> permissions selected
                                </span>
                                <span class="badge badge-warning ml-2 font-weight-normal d-none" id="unsavedBadge">
                                    <i class="fas fa-exclamation-circle mr-1"></i>Unsaved Changes
                                </span>
                            </div>
                        </div>
                        <div class="d-flex">
                            <a href="rolesPermissions.php?role_id=<?= $selectedRoleId; ?>" class="btn btn-outline-secondary mr-2">
                                <i class="fas fa-undo mr-1"></i>Reset
                            </a>
                            <button type="submit" name="save_permissions" class="btn btn-primary font-weight-bold px-4">
                                <i class="fas fa-save mr-1"></i>Save Role Permissions
                            </button>
                        </div>
                    </div>
                    <?php endif; ?>

                </form>

            </div>
        </section>
    </div>

    <!-- Footer -->
    <?php include('footer.php'); ?>
</div>

<?php include('footerPlugins.php'); ?>

<script>
$(document).ready(function() {
    var totalPermissions = <?= $totalPermissionsCount; ?>;
    var currentFilter = 'all';

    // 1. Recalculate Coverage Gauge and Counters
    function updateCounters() {
        var checkedSwitches = $('.perm-switch:checked');
        var count = checkedSwitches.length;
        var percent = totalPermissions > 0 ? Math.round((count / totalPermissions) * 100) : 0;

        $('#selectedCountText').text(count);
        $('#coverageBadge').text(count + ' / ' + totalPermissions + ' (' + percent + '%)');
        $('#coverageProgressBar').css('width', percent + '%');
        $('#filterGrantedCount').text(count);
        $('#filterDeniedCount').text(totalPermissions - count);

        // Update module-level badges
        $('.perm-card').each(function() {
            var card = $(this);
            var modTotal = card.find('.perm-switch').length;
            var modActive = card.find('.perm-switch:checked').length;
            var badge = card.find('.module-badge-counter');

            badge.text(modActive + ' / ' + modTotal + ' Active');
            badge.removeClass('badge-success badge-primary badge-light border');
            if (modActive === modTotal && modTotal > 0) {
                badge.addClass('badge-success');
            } else if (modActive > 0) {
                badge.addClass('badge-primary');
            } else {
                badge.addClass('badge-light border');
            }
        });
    }

    // 2. Mark Unsaved Changes Indicator
    $('.perm-switch').on('change', function() {
        $('#unsavedBadge').removeClass('d-none');
        // Update data-granted attribute on row
        var row = $(this).closest('.perm-row');
        row.attr('data-granted', $(this).is(':checked') ? '1' : '0');
        updateCounters();
        applyFilters();
    });

    // 3. Quick Select All / Unselect All
    $('#btnSelectAll').on('click', function() {
        $('.perm-switch').prop('checked', true).trigger('change');
    });

    $('#btnUnselectAll').on('click', function() {
        $('.perm-switch').prop('checked', false).trigger('change');
    });

    // 4. Module Select All / None
    $(document).on('click', '.btn-mod-all', function() {
        var targetId = $(this).data('target');
        $('#' + targetId).find('.perm-switch').prop('checked', true).trigger('change');
    });

    $(document).on('click', '.btn-mod-none', function() {
        var targetId = $(this).data('target');
        $('#' + targetId).find('.perm-switch').prop('checked', false).trigger('change');
    });

    // 5. Expand / Collapse All Cards
    var allCollapsed = false;
    $('#btnToggleAllCards').on('click', function() {
        if (!allCollapsed) {
            $('.perm-card').CardWidget('collapse');
            $(this).find('i').removeClass('fa-compress-arrows-alt').addClass('fa-expand-arrows-alt');
            allCollapsed = true;
        } else {
            $('.perm-card').CardWidget('expand');
            $(this).find('i').removeClass('fa-expand-arrows-alt').addClass('fa-compress-arrows-alt');
            allCollapsed = false;
        }
    });

    // 6. Real-time Search & Status Filter Logic
    function applyFilters() {
        var searchVal = $.trim($('#permSearchInput').val()).toLowerCase();
        var visibleCount = 0;

        $('.module-column').each(function() {
            var col = $(this);
            var card = col.find('.perm-card');
            var rows = card.find('.perm-row');
            var colVisibleRows = 0;

            rows.each(function() {
                var row = $(this);
                var searchData = row.data('search') || '';
                var isGranted = row.attr('data-granted') === '1';

                var matchesSearch = searchVal === '' || searchData.indexOf(searchVal) !== -1;
                var matchesStatus = (currentFilter === 'all') ||
                                    (currentFilter === 'granted' && isGranted) ||
                                    (currentFilter === 'denied' && !isGranted);

                if (matchesSearch && matchesStatus) {
                    row.show();
                    colVisibleRows++;
                    visibleCount++;
                    if (searchVal !== '') {
                        row.addClass('perm-highlight');
                    } else {
                        row.removeClass('perm-highlight');
                    }
                } else {
                    row.hide();
                    row.removeClass('perm-highlight');
                }
            });

            // If module has matching rows, show the card; otherwise hide it
            if (colVisibleRows > 0) {
                col.show();
            } else {
                col.hide();
            }
        });

        $('#totalVisibleCount').text(visibleCount);

        // Show/hide no match placeholder
        if (visibleCount === 0) {
            $('#noMatchAlert').fadeIn(150);
        } else {
            $('#noMatchAlert').hide();
        }
    }

    $('#permSearchInput').on('input', function() {
        applyFilters();
    });

    $('#clearSearchBtn').on('click', function() {
        $('#permSearchInput').val('');
        applyFilters();
    });

    // Filter pills (All, Granted, Denied)
    $('.filter-btn').on('click', function() {
        $('.filter-btn').removeClass('active');
        $(this).addClass('active');
        currentFilter = $(this).data('filter');
        applyFilters();
    });

    $('#btnResetFilters').on('click', function() {
        $('#permSearchInput').val('');
        $('.filter-btn[data-filter="all"]').trigger('click');
    });

    // Warn before navigating away if unsaved changes exist
    window.addEventListener('beforeunload', function(e) {
        if (!$('#unsavedBadge').hasClass('d-none')) {
            e.preventDefault();
            e.returnValue = 'You have unsaved changes in role permissions. Are you sure you want to leave?';
        }
    });

    $('#rolePermissionsForm').on('submit', function() {
        $('#unsavedBadge').addClass('d-none');
    });
});
</script>
</body>
</html>
