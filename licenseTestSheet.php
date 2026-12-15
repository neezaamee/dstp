<?php
session_start();
$pageTitle = "License Test Sheet";
require_once('connection.php');
require_once('sessionSet.php');
require_once('Functions.php');

require_permission('student.test_sheet.print');

$pdo = getPDO();
$userSchoolID = getCurrentSchoolID();
$userCityID   = getCurrentCityID();
$isAdmin      = isAdmin();

// AJAX Handler
if (isset($_GET['registration_number'])) {
    header('Content-Type: application/json');
    $registration_number = trim($_GET['registration_number']);
    
    if (!empty($registration_number)) {
        $sql = "SELECT s.id, s.fullname, s.fathername, s.cnic, ad.registration 
                FROM students s 
                INNER JOIN admissions ad ON s.id = ad.idstudent 
                INNER JOIN schools sc ON ad.idschool = sc.id
                WHERE s.cnic = :cnic";
        $params = [':cnic' => $registration_number];

        if (!$isAdmin) {
            if ($userCityID > 0) {
                $sql .= " AND sc.idcity = :cityID";
                $params[':cityID'] = $userCityID;
            } else {
                $sql .= " AND ad.idschool = :schoolID";
                $params[':schoolID'] = $userSchoolID;
            }
        }

        $sql .= " ORDER BY ad.id DESC LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $student = $stmt->fetch();

        if ($student) {
            echo json_encode(['success' => true, 'data' => $student]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Student admission record not found for this CNIC.']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid CNIC provided.']);
    }
    exit();
}


?>
<!DOCTYPE html>
<html>
<head>
    <?php include('Head.php'); ?>
    <?php include('dataTablesHead.php'); ?>
    <style>
        @media print {
            .no-print { display: none !important; }
            .print-only { display: block !important; }
            @page { size: landscape; margin: 10px; }
            body { font-size: 11px; }
        }
    </style>
</head>
<body class="hold-transition sidebar-mini layout-fixed">
    <div class="wrapper">
        <div class="no-print">
            <?php include('topNav.php'); ?>
            <?php include('sidebar.php'); ?>
        </div>

        <div class="content-wrapper">
            <div class="content-header no-print">
                <div class="container-fluid">
                    <div class="row mb-2"><div class="col-sm-6"><h1 class="m-0 text-dark">License Test Sheet</h1></div></div>
                </div>
            </div>

            <section class="content">
                <div class="container-fluid">
                    <div class="card card-primary no-print">
                        <div class="card-header"><h3 class="card-title">Add Students to Test Sheet</h3></div>
                        <div class="card-body">
                            <div class="form-row align-items-end">
                                <div class="form-group col-md-5 mb-0">
                                    <label>Student CNIC (without dashes)</label>
                                    <input type="text" id="regNumber" class="form-control" placeholder="e.g. 3310012345671" autofocus>
                                </div>
                                <div class="form-group col-md-5 mb-0">
                                    <button id="addStudentBtn" class="btn btn-primary"><i class="fas fa-plus"></i> Add to Sheet</button>
                                    <button onclick="window.print()" class="btn btn-success ml-2"><i class="fas fa-print"></i> Print Sheet</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div id="testSheet" class="card card-outline card-info">
                        <div class="card-header">
                            <h3 class="card-title">Daily Driving License Test Sheet - <?php echo date('d-M-Y'); ?></h3>
                        </div>
                        <div class="card-body">
                            <table id="studentTable" class="table table-bordered table-striped text-center">
                                <thead class="bg-dark">
                                    <tr>
                                        <th>Reg #</th>
                                        <th>Full Name</th>
                                        <th>Father / Guardian</th>
                                        <th>CNIC</th>
                                        <th>Photo</th>
                                        <th class="no-print">Action</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </section>
        </div>
        <div class="no-print"><?php include('footer.php'); ?></div>
    </div>
    <?php include('footerPlugins.php'); ?>
    <?php include('dataTablesPlugins.php'); ?>
    <script>
        $(document).ready(function() {
            var table = $('#studentTable').DataTable({
                "paging": false,
                "info": false,
                "searching": false,
                "responsive": true,
                "autoWidth": false
            });

            $('#addStudentBtn').click(function() {
                var regNumber = $('#regNumber').val().trim();
                if (regNumber) {
                    $.ajax({
                        url: 'licenseTestSheet.php',
                        method: 'GET',
                        data: { registration_number: regNumber },
                        success: function(response) {
                            if (response.success) {
                                var s = response.data;
                                var photoPath = 'StudentImages/' + s.cnic + '.JPG';
                                var imgHtml = `<img src="${photoPath}" width="60" height="60" class="img-thumbnail" onerror="this.src='dist/img/avatar5.png'">`;
                                var actionHtml = `<button class="btn btn-danger btn-xs removeStudentBtn"><i class="fas fa-trash"></i></button>`;

                                table.row.add([
                                    s.registration,
                                    s.fullname,
                                    s.fathername,
                                    s.cnic,
                                    imgHtml,
                                    actionHtml
                                ]).draw(false);

                                $('#regNumber').val('').focus();
                            } else {
                                alert(response.message);
                            }
                        }
                    });
                }
            });

            $('#studentTable').on('click', '.removeStudentBtn', function() {
                table.row($(this).parents('tr')).remove().draw();
            });

            $('#regNumber').keypress(function(e) {
                if (e.which == 13) {
                    $('#addStudentBtn').click();
                }
            });
        });
    </script>
</body>
</html>
