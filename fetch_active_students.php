<?php
ob_start();
if (isset($_POST['PHPSESSID'])) {
    session_id($_POST['PHPSESSID']);
}
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . '/connection.php');
require_once(__DIR__ . '/Functions.php');

if (!isset($_SESSION['loginUserID'])) {
    if (ob_get_length()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(["draw" => 0, "recordsTotal" => 0, "recordsFiltered" => 0, "data" => [], "error" => "Not logged in"]);
    exit;
}

try {
    $pdo = getPDO();
    $request = $_POST;
    $canViewSchool = (canAccessAllCities() || isCityAdmin());
    $isAdmin = isAdmin();
    $userSchoolID = getCurrentSchoolID();
    $userCityID   = getCurrentCityID();

    // Dynamic column mapping strictly matching activeStudents.php <thead>
    $columns = [];
    $columns[] = 'a.id'; // 0: #
    if ($canViewSchool) {
        $columns[] = 'sc.location'; // 1: School (if admin / city admin)
    }
    $columns[] = 'a.registration';
    $columns[] = 'a.created_at';
    $columns[] = 's.fullname';
    $columns[] = 'g.name';
    $columns[] = 's.fathername';
    $columns[] = 's.dob';
    $columns[] = 's.cnic';
    $columns[] = 's.address';
    $columns[] = 's.phone';
    $columns[] = 'c.coursename';
    $columns[] = 'v.discount';
    $columns[] = 'v.grand_total';
    $columns[] = 'f.paid_date';
    $columns[] = 'a.pickndrop';
    $columns[] = 's.cnic'; // photo (not orderable)
    $columns[] = 'a.id';   // action (not orderable)

    $select = "SELECT 
                a.id as admissionID, a.registration, a.pickndrop, a.idstudent, a.idcourse, 
                a.idvoucher, a.idschool, a.created_at as admission_ts,
                s.fullname, s.fathername, s.dob, s.cnic, s.address, s.phone, s.gender,
                COALESCE(g.name, 'N/A') as gender_name,
                c.coursename,
                COALESCE(v.discount, 0) as discount, 
                COALESCE(v.grand_total, 0) as grand_total,
                f.paid_date,
                sc.location as schoolLocation";

    $from = " FROM admissions a
              INNER JOIN students s ON a.idstudent = s.id
              INNER JOIN courses c ON a.idcourse = c.id
              LEFT JOIN vouchers v ON a.idvoucher = v.id
              LEFT JOIN (
                  SELECT idvoucher, MAX(paid_date) as paid_date 
                  FROM fee_payments 
                  GROUP BY idvoucher
              ) f ON a.idvoucher = f.idvoucher
              INNER JOIN schools sc ON a.idschool = sc.id
              LEFT JOIN gender g ON s.gender = g.id";

    $whereClauses = ["a.status = 0"];
    $params = [];

    // Data isolation scoping
    if (canAccessAllCities()) {
        // Super Admin: sees all active admissions
    } elseif (isCityAdmin()) {
        // City Admin: all schools in city
        $whereClauses[] = "sc.idcity = :cityID";
        $params[':cityID'] = (int)$userCityID;
    } else {
        // Incharge & DEO: strictly assigned school
        $whereClauses[] = "a.idschool = :schoolID";
        $params[':schoolID'] = (int)$userSchoolID;
    }

    // Searching
    $searchVal = trim($request['search']['value'] ?? '');
    if ($searchVal !== '') {
        $searchParam = '%' . $searchVal . '%';
        $whereClauses[] = "(
            a.registration LIKE :s1 OR
            s.fullname LIKE :s2 OR
            s.fathername LIKE :s3 OR
            s.cnic LIKE :s4 OR
            s.address LIKE :s5 OR
            s.phone LIKE :s6 OR
            c.coursename LIKE :s7 OR
            sc.location LIKE :s8
        )";
        $params[':s1'] = $searchParam;
        $params[':s2'] = $searchParam;
        $params[':s3'] = $searchParam;
        $params[':s4'] = $searchParam;
        $params[':s5'] = $searchParam;
        $params[':s6'] = $searchParam;
        $params[':s7'] = $searchParam;
        $params[':s8'] = $searchParam;
    }

    $where = " WHERE " . implode(" AND ", $whereClauses);

    // Total counts without search
    $totalSql = "SELECT COUNT(*) as cnt " . $from . " WHERE a.status = 0";
    $totalParams = [];
    if (!canAccessAllCities()) {
        if (isCityAdmin()) {
            $totalSql .= " AND sc.idcity = :cityID";
            $totalParams[':cityID'] = (int)$userCityID;
        } else {
            $totalSql .= " AND a.idschool = :schoolID";
            $totalParams[':schoolID'] = (int)$userSchoolID;
        }
    }
    $stmtTotal = $pdo->prepare($totalSql);
    $stmtTotal->execute($totalParams);
    $totalData = (int)($stmtTotal->fetch()->cnt ?? 0);

    // Filtered count
    $stmtCount = $pdo->prepare("SELECT COUNT(*) as cnt " . $from . $where);
    $stmtCount->execute($params);
    $totalFiltered = (int)($stmtCount->fetch()->cnt ?? 0);

    // Ordering
    $orderColIndex = (int)($request['order'][0]['column'] ?? 0);
    $orderDir = strtolower($request['order'][0]['dir'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';
    $orderCol = $columns[$orderColIndex] ?? 'a.id';

    // Paging
    $start  = max(0, (int)($request['start'] ?? 0));
    $length = (int)($request['length'] ?? 25);
    if ($length <= 0) { $length = 25; }

    $dataSql = $select . $from . $where . " ORDER BY " . $orderCol . " " . $orderDir . " LIMIT :start, :length";
    $stmtData = $pdo->prepare($dataSql);
    foreach ($params as $k => $v) {
        $stmtData->bindValue($k, $v);
    }
    $stmtData->bindValue(':start', $start, PDO::PARAM_INT);
    $stmtData->bindValue(':length', $length, PDO::PARAM_INT);
    $stmtData->execute();
    $rows = $stmtData->fetchAll();

    $data = [];
    $serial = $start + 1;

    foreach ($rows as $row) {
        $nestedData = [];
        $nestedData[] = $serial++;
        if ($canViewSchool) {
            $nestedData[] = e($row->schoolLocation);
        }
        $nestedData[] = "<strong>" . e($row->registration) . "</strong>";
        $nestedData[] = !empty($row->admission_ts) ? e(date('d/m/Y', strtotime($row->admission_ts))) : 'N/A';
        $nestedData[] = strtoupper(e($row->fullname));
        $nestedData[] = e($row->gender_name);
        $nestedData[] = e($row->fathername);
        $nestedData[] = !empty($row->dob) ? e(date('d-M-Y', strtotime($row->dob))) : 'N/A';
        $nestedData[] = e($row->cnic);
        $nestedData[] = e($row->address);
        $nestedData[] = "0" . ltrim(e($row->phone), '0');
        $nestedData[] = '<span class="badge badge-info">' . e($row->coursename) . '</span>';
        $nestedData[] = number_format((float)$row->discount);
        $nestedData[] = number_format((float)$row->grand_total);
        $nestedData[] = !empty($row->paid_date) ? e(date('d-m-Y', strtotime($row->paid_date))) : 'N/A';
        $nestedData[] = ((int)$row->pickndrop > 0) ? '<span class="badge badge-success">Yes</span>' : '<span class="badge badge-light">No</span>';

        // Photo with resilient format checks and gender avatar fallback
        $cleanCnic = preg_replace('/[^0-9]/', '', (string)$row->cnic);
        $photoPath = "StudentImages/{$cleanCnic}.jpg";
        if (!file_exists($photoPath)) { $photoPath = "StudentImages/{$cleanCnic}.jpeg"; }
        if (!file_exists($photoPath)) { $photoPath = "StudentImages/{$cleanCnic}.JPG"; }

        $defaultAvatar = ((int)$row->gender == 2) ? 'dist/img/avatar2.png' : 'dist/img/avatar5.png';
        if (!file_exists($photoPath)) {
            $photoPath = $defaultAvatar;
        }
        $nestedData[] = '<img src="' . e($photoPath) . '" width="55" height="55" class="img-thumbnail rounded-circle" onerror="this.src=\'' . $defaultAvatar . '\'" />';

        // Actions
        $csrfToken = generate_csrf_token();
        $actions = '<div class="btn-group" role="group">';
        
        // 1. Mark Passed Out (Submits to updateStudentStatus.php)
        $actions .= '<form method="post" action="updateStudentStatus.php" style="display:inline-block;" onsubmit="return confirm(\'Are you sure you want to mark this student as Passed Out?\');">';
        $actions .= '<input type="hidden" name="studentID" value="' . (int)$row->idstudent . '">';
        $actions .= '<button type="submit" name="status" value="1" class="btn btn-success btn-xs" title="Mark as Passed Out"><i class="fas fa-check-circle"></i></button>';
        $actions .= '</form>';

        // 2. Edit Profile
        $actions .= '<a href="editStudent.php?admissionID=' . (int)$row->admissionID . '" class="btn btn-info btn-xs ml-1" title="Edit Student"><i class="fas fa-edit"></i></a>';

        // 3. Delete Student (Admin only, via confirm modal)
        if ($isAdmin) {
            $actions .= '<a href="#" class="btn btn-danger btn-xs ml-1" title="Delete" data-href="deleteStudent.php?admissionID=' . (int)$row->admissionID . '&csrf=' . $csrfToken . '" data-toggle="modal" data-target="#confirm-delete"><i class="fas fa-trash"></i></a>';
        }
        $actions .= '</div>';

        $nestedData[] = $actions;
        $data[] = $nestedData;
    }

    if (ob_get_length()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        "draw"            => (int)($request['draw'] ?? 0),
        "recordsTotal"    => $totalData,
        "recordsFiltered" => $totalFiltered,
        "data"            => $data
    ]);
} catch (Throwable $e) {
    error_log("fetch_active_students.php Error: " . $e->getMessage());
    if (ob_get_length()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        "draw"            => (int)($request['draw'] ?? 0),
        "recordsTotal"    => 0,
        "recordsFiltered" => 0,
        "data"            => [],
        "error"           => "Error fetching active students data."
    ]);
}
exit;
