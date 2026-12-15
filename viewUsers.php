<?php
session_start();
$pageTitle = "User Management";
require_once('connection.php');
require_once('sessionSet.php');
require_once('Functions.php');

require_permission('user.view');
?>
<!DOCTYPE html>
<html>
<head>
    <?php include('Head.php')?>
    <?php include('dataTablesHead.php')?>
</head>
<body class="hold-transition sidebar-mini layout-fixed">
    <div class="wrapper">
        <!-- Navbar -->
        <?php include('topNav.php') ?>
        <!-- /.navbar -->
        <!-- Main Sidebar Container -->
        <?php include('sidebar.php') ?>
        <!--/ Main Sidebar Container-->

        <div class="content-wrapper">
            <div class="content-header">
                <div class="container-fluid">
                    <div class="row mb-2">
                        <div class="col-sm-6">
                            <h1 class="m-0 text-dark">User Management</h1>
                        </div>
                    </div>
                </div>
            </div>

            <section class="content">
                <div class="container-fluid">
                    <?php if (!empty($_GET['impersonation_ended'])): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle mr-2"></i> Impersonation session ended. You have successfully returned to your Super Administrator account.
                        <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <?php endif; ?>

                    <?php if (isImpersonating()): ?>
                    <div class="alert alert-warning border border-danger d-flex flex-wrap justify-content-between align-items-center mb-3" role="alert">
                        <div class="mb-2 mb-md-0">
                            <i class="fas fa-user-secret fa-lg text-danger mr-2"></i>
                            You are currently impersonating <strong><?= e($_SESSION['loginUsername']) ?></strong> (<span class="badge badge-dark"><?= e($_SESSION['loginRoleName']) ?></span>). You can switch to another user directly from the table below, or exit testing mode.
                        </div>
                        <a href="stop_impersonating.php" class="btn btn-sm btn-danger font-weight-bold shadow-sm">
                            <i class="fas fa-undo mr-1"></i> Exit Impersonation
                        </a>
                    </div>
                    <?php endif; ?>

                    <div class="row">
                        <div class="col-12">
                            <div class="card card-primary card-outline">
                                <div class="card-header d-flex justify-content-between align-items-center">
                                    <h3 class="card-title font-weight-bold mb-0">Registered System Users</h3>
                                    <?php if (can('role.manage')): ?>
                                        <a href="rolesPermissions.php" class="btn btn-sm btn-outline-primary ml-auto">
                                            <i class="fas fa-user-tag mr-1"></i>Roles & Permissions Matrix
                                        </a>
                                    <?php endif; ?>
                                </div>
                                <div class="card-body">
                                    <table class="table table-bordered table-striped text-center" id="usersTable" style="width: 100%;">
                                        <thead class="bg-dark">
                                            <tr>
                                                <th>#</th>
                                                <th>School Location</th>
                                                <th>Staff Name</th>
                                                <th>Username</th>
                                                <th>Password</th>
                                                <th>Role</th>
                                                <th>Date Created</th>
                                                <th>Status</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <!-- Data will be loaded via AJAX -->
                                        </tbody>
                                        <tfoot>
                                            <tr>
                                                <th>#</th>
                                                <th>School Location</th>
                                                <th>Staff Name</th>
                                                <th>Username</th>
                                                <th>Password</th>
                                                <th>Role</th>
                                                <th>Date Created</th>
                                                <th>Status</th>
                                                <th>Actions</th>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <div class="modal fade" id="confirm-delete" tabindex="-1" role="dialog" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header bg-danger">
                        <h5 class="modal-title text-white"><i class="fas fa-exclamation-triangle mr-2"></i>Confirm User Account Deletion</h5>
                        <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
                    </div>
                    <div class="modal-body">
                        Are you sure you want to permanently delete this user login account?
                    </div>
                    <div class="modal-footer justify-content-between">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                        <a class="btn btn-danger btn-ok">Delete</a>
                    </div>
                </div>
            </div>
        </div>

        <?php include('footer.php') ?>
    </div>

    <?php include('footerPlugins.php') ?>
    <?php include('dataTablesPlugins.php') ?>
    <script>
        $(document).ready(function() {
            $('#usersTable').DataTable({
                processing: true,
                serverSide: true,
                ajax: {
                    url: "fetch_users.php",
                    type: "POST"
                },
                responsive: true,
                autoWidth: false,
                pageLength: 25,
                dom: "<'row'<'col-sm-12 col-md-4'l><'col-sm-12 col-md-4'B><'col-sm-12 col-md-4'f>>" +
                     "<'row'<'col-sm-12'tr>>" +
                     "<'row'<'col-sm-12 col-md-5'i><'col-sm-12 col-md-7'p>>",
                buttons: ['copy', 'excel', 'pdf', 'print'],
                columnDefs: [
                    { orderable: false, targets: [8] }
                ]
            });

            $('#confirm-delete').on('show.bs.modal', function(e) {
                $(this).find('.btn-ok').attr('href', $(e.relatedTarget).data('href'));
            });
        });
    </script>
</body>
</html>
