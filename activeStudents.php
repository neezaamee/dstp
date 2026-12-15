<?php
session_start();
$pageTitle = "Active Students";
require_once('connection.php');
require_once('sessionSet.php');
require_once('Functions.php');

require_permission('desk.active_students.view');
?>
<!DOCTYPE html>
<html>
<!--Head-->
<?php include('Head.php')?>
<!--/Head-->

<head>
    <title>Active Students</title>
    <link rel="stylesheet" type="text/css" href="https://cdn.datatables.net/v/dt/jq-3.3.1/jszip-2.5.0/dt-1.10.21/af-2.3.5/b-1.6.3/b-colvis-1.6.3/b-flash-1.6.3/b-html5-1.6.3/b-print-1.6.3/cr-1.5.2/fc-3.3.1/fh-3.1.7/kt-2.5.2/r-2.2.5/rg-1.1.2/rr-1.2.7/sc-2.0.2/sp-1.1.1/sl-1.3.1/datatables.min.css" />
    <script type="text/javascript" src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.36/pdfmake.min.js"></script>
    <script type="text/javascript" src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.36/vfs_fonts.js"></script>
    <script type="text/javascript" src="https://cdn.datatables.net/v/dt/jq-3.3.1/jszip-2.5.0/dt-1.10.21/af-2.3.5/b-1.6.3/b-colvis-1.6.3/b-flash-1.6.3/b-html5-1.6.3/b-print-1.6.3/cr-1.5.2/fc-3.3.1/fh-3.1.7/kt-2.5.2/r-2.2.5/rg-1.1.2/rr-1.2.7/sc-2.0.2/sp-1.1.1/sl-1.3.1/datatables.min.js"></script>
    <style>
        @media print {
            * {
                text-align: center;
            }
            img {
                display: block;
                margin: 0 auto;
            }
            @page {
                size: landscape;
            }
        }
    </style>
</head>
<script>
    var exportOptions = {
        columns: ':visible:not(.not-exported)'
    };
    $(document).ready(function() {
        var canViewSchool = <?php echo (canAccessAllCities() || isCityAdmin()) ? 'true' : 'false'; ?>;
        var photoCol = canViewSchool ? 16 : 15;
        var actionCol = canViewSchool ? 17 : 16;

        $('#myTable').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: "fetch_active_students.php",
                type: "POST",
                dataSrc: 'data',
                data: function (d) {
                    d.PHPSESSID = "<?php echo session_id(); ?>";
                }
            },
            fixedHeader: true,
            pagingType: 'full_numbers',
            lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
            dom: 'Bflrtip',
            columnDefs: [
                { orderable: false, targets: [photoCol, actionCol] }
            ],
            buttons: [
                {
                    extend: 'collection',
                    text: 'Options',
                    buttons: ['excel', 'copy', 'csv', 'pdf', 'print']
                },
                'colvis'
            ],
            responsive: true
        });
    });
</script>

<body class="hold-transition sidebar-mini layout-fixed">
    <div class="wrapper">
        <!-- Navbar -->
        <?php include('topNav.php') ?>
        <!-- /.navbar -->
        <!-- Main Sidebar Container -->
        <?php include('sidebar.php') ?>
        <!--/ Main Sidebar Container-->
        <!-- Content Wrapper. Contains page content -->
        <div class="content-wrapper">
            <!-- Content Header (Page header) -->
            <div class="content-header">
                <div class="container-fluid">
                    <div class="row mb-2">
                        <div class="col-sm-6">
                            <h1 class="m-0 text-dark">Active Students</h1>
                        </div>
                        <div class="col-sm-6 text-right">
                            <a href="newEnroll.php" class="btn btn-primary btn-sm"><i class="fas fa-user-plus"></i> New Enrollment</a>
                        </div>
                    </div>
                </div>
            </div>
            <!-- /.content-header -->

            <!-- Main content -->
            <section class="content">
                <div class="container-fluid">
                    <?php if (isset($_SESSION['success'])): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <?= e($_SESSION['success']); unset($_SESSION['success']); ?>
                            <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span>&times;</span></button>
                        </div>
                    <?php endif; ?>
                    <?php if (isset($_SESSION['error'])): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <?= e($_SESSION['error']); unset($_SESSION['error']); ?>
                            <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span>&times;</span></button>
                        </div>
                    <?php endif; ?>

                    <div class="row">
                        <div class="col-12">
                            <!-- general form elements -->
                            <div class="card card-primary">
                                <div class="card-header">
                                    <h3 class="card-title">Active Students Table</h3>
                                </div>
                                <div class="card-body">
                                    <div class="tab-content" id="custom-tabs-one-tabContent">
                                        <div class="tab-pane fade active show" id="custom-tabs-one-home" role="tabpanel">
                                            <div class="col-lg-12 col-md-12 col-sm-12">
                                                <div class="card-body" style="overflow-x:auto;">
                                                    <table id="myTable" class="display text-center" style="text-align: center; width:100%;">
                                                        <thead class="text-center">
                                                            <tr>
                                                                <th width="5%">#</th>
                                                                <?php if (canAccessAllCities() || isCityAdmin()) { ?>
                                                                    <th>School</th>
                                                                <?php } ?>
                                                                <th>Registration</th>
                                                                <th>Admission Date</th>
                                                                <th>Name</th>
                                                                <th>Gender</th>
                                                                <th>Guardian</th>
                                                                <th>DOB</th>
                                                                <th>CNIC</th>
                                                                <th>Address</th>
                                                                <th>Phone</th>
                                                                <th>Course</th>
                                                                <th>Discount</th>
                                                                <th>Fee Collected</th>
                                                                <th>Paid Date</th>
                                                                <th>Pick n Drop</th>
                                                                <th>Photo</th>
                                                                <th>Action</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                        </tbody>
                                                        <tfoot>
                                                        </tfoot>
                                                    </table>
                                                </div>
                                                <!-- /.card-body -->
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <!-- /.card-body -->
                            </div>
                            <!-- /.card -->
                        </div>
                    </div>
                </div>
            </section>
            <!-- /.content -->
        </div>
        <!-- /.content-wrapper -->

        <!-- Modal for Delete Confirmation -->
        <div class="modal fade" id="confirm-delete" tabindex="-1" role="dialog" aria-labelledby="myModalLabel" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title"><i class="fas fa-exclamation-triangle mr-2"></i>Confirm Delete</h5>
                        <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        Are you sure you want to delete this student admission record? This action cannot be undone.
                    </div>
                    <div class="modal-footer justify-content-between">
                        <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                        <a class="btn btn-danger btn-ok">Confirm Delete</a>
                    </div>
                </div>
            </div>
        </div>
        <!--/ Modal for Delete Confirmation -->

        <!--Footer Content-->
        <?php include ('footer.php')?>
        <!--/Footer Content-->
        <aside class="control-sidebar control-sidebar-dark">
        </aside>
    </div>
    <!-- ./wrapper -->
    <?php include ('footerPlugins.php')?>
</body>

<script>
    $('#confirm-delete').on('show.bs.modal', function(e) {
        $(this).find('.btn-ok').attr('href', $(e.relatedTarget).data('href'));
    });
</script>

</html>
