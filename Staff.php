<?php
session_start();
require_once('connection.php');
require_once('sessionSet.php');
require_once('Functions.php');

$pageTitle = "Staff Directory";
$userID = $_SESSION['loginUserID'] ?? 0;
$userSchoolID = getCurrentSchoolID();
$userCityID   = getCurrentCityID();
$pdo = getPDO();
?>
<!DOCTYPE html>
<html>
<head>
    <?php include('Head.php'); ?>
    <?php include('dataTablesHead.php'); ?>
</head>
<body class="hold-transition sidebar-mini layout-fixed">
  <div class="wrapper">
    <?php include('topNav.php') ?>
    <?php include('sidebar.php') ?>

    <div class="content-wrapper">
      <div class="content-header">
        <div class="container-fluid">
          <div class="row mb-2">
            <div class="col-sm-6">
              <h1 class="m-0 text-dark">Staff Directory</h1>
            </div>
            <div class="col-sm-6 text-right">
              <?php if (can('staff.create')): ?>
                <a href="addStaff.php" class="btn btn-primary btn-sm"><i class="fas fa-user-plus"></i> Add New Staff</a>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>

      <section class="content">
        <div class="container-fluid">
          <div class="row">
            <div class="col-12">
              <div class="card card-primary card-outline">
                <div class="card-header">
                  <h3 class="card-title">Staff Members List</h3>
                </div>
                <div class="card-body">
                  <table id="staffTable" class="table table-bordered table-striped text-center">
                    <thead class="bg-dark">
                      <tr>
                        <th>#</th>
                        <th>School / City</th>
                        <th>Full Name</th>
                        <th>Rank</th>
                        <th>Belt</th>
                        <th>Designation</th>
                        <th>Date Added</th>
                        <th>Actions</th>
                        <th>User Account</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php
                      $Serial = 0;
                      $sql = "SELECT 
                                s.*, 
                                sc.schoolcode, sc.location as schoolLocation, sc.idcity,
                                c.shortcode as cityShortcode,
                                ts.name as designation,
                                (SELECT COUNT(*) FROM users u WHERE u.idstaff = s.id) as userExists
                              FROM staff s
                              INNER JOIN schools sc ON s.idschool = sc.id
                              INNER JOIN cities c ON sc.idcity = c.id
                              INNER JOIN typestaff ts ON s.idtypestaff = ts.id";

                      $params = [];
                      if (!isAdmin()) {
                          if ($userCityID > 0) {
                              $sql .= " WHERE sc.idcity = :cityID AND s.idtypestaff NOT IN ('1', '10')";
                              $params[':cityID'] = $userCityID;
                          } else {
                              $sql .= " WHERE s.idschool = :schoolID AND s.idtypestaff NOT IN ('1', '10')";
                              $params[':schoolID'] = $userSchoolID;
                          }
                      }
                      $sql .= " ORDER BY s.id DESC";

                      $stmt = $pdo->prepare($sql);
                      $stmt->execute($params);
                      $staffRows = $stmt->fetchAll();
                      $csrfToken = generate_csrf_token();

                      foreach ($staffRows as $Row) {
                        $Serial++;
                        $staffID = (int)$Row->id;
                        $isUserCreated = (int)$Row->userExists > 0;
                        ?>
                        <tr>
                          <td><?php echo e($Serial); ?></td>
                          <td>
                            <span class="badge badge-secondary"><?php echo e($Row->schoolcode . '-' . $Row->cityShortcode); ?></span><br>
                            <small><?php echo e($Row->schoolLocation); ?></small>
                          </td>
                          <td class="text-left font-weight-bold"><?php echo e(strtoupper($Row->fullname)); ?></td>
                          <td><?php echo $Row->rank ? e($Row->rank) : '-'; ?></td>
                          <td><?php echo $Row->belt ? e($Row->belt) : '-'; ?></td>
                          <td><span class="badge badge-info"><?php echo e($Row->designation); ?></span></td>
                          <td><?php echo e(date('d-M-Y', strtotime($Row->added))); ?></td>
                          <td>
                            <div class="btn-group">
                              <a class="btn btn-primary btn-sm" href="editStaff.php?staffID=<?php echo $staffID; ?>" title="Edit Staff">
                                <i class="fas fa-edit"></i>
                              </a>
                              <?php if (can('staff.delete')): ?>
                              <button class="btn btn-danger btn-sm ml-1" data-href="deleteStaff.php?staffID=<?php echo $staffID; ?>&csrf=<?php echo $csrfToken; ?>" data-toggle="modal" data-target="#confirm-delete" title="Delete Staff">
                                <i class="fas fa-trash"></i>
                              </button>
                              <?php endif; ?>
                            </div>
                          </td>
                          <td>
                            <?php if ($isUserCreated): ?>
                              <span class="badge badge-success"><i class="fas fa-check-circle"></i> User Exists</span>
                            <?php elseif (can('user.create') && in_array((string)$Row->idtypestaff, ['10', '2', '11'])): ?>
                              <?php if (isSuperAdmin() || isCityAdmin()): ?>
                                <a class="btn btn-outline-success btn-xs" href="createInchargeUser.php?staffID=<?php echo $staffID; ?>">
                                  <i class="fas fa-user-shield"></i> Incharge
                                </a>
                              <?php endif; ?>
                              <a class="btn btn-outline-info btn-xs" href="createDEOuser.php?staffID=<?php echo $staffID; ?>">
                                <i class="fas fa-user-plus"></i> DEO
                              </a>
                            <?php else: ?>
                              <span class="badge badge-light text-muted">N/A</span>
                            <?php endif; ?>
                          </td>
                        </tr>
                        <?php
                      }
                      ?>
                    </tbody>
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
            <h5 class="modal-title text-white">Confirm Staff Deletion</h5>
            <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
          </div>
          <div class="modal-body">
            Are you sure you want to delete this staff member? This will also remove any linked user login accounts.
          </div>
          <div class="modal-footer">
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
      $('#staffTable').DataTable({
        "responsive": true,
        "pageLength": 25,
        "autoWidth": false,
        "dom": "<'row'<'col-sm-12 col-md-6'l><'col-sm-12 col-md-6'f>>" +
               "<'row'<'col-sm-12'tr>>" +
               "<'row'<'col-sm-12 col-md-5'i><'col-sm-12 col-md-7'p>>"
      });

      $('#confirm-delete').on('show.bs.modal', function(e) {
        $(this).find('.btn-ok').attr('href', $(e.relatedTarget).data('href'));
      });
    });
  </script>
</body>
</html>
