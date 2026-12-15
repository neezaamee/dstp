<?php
// --- Session Handling ---
if (isset($_POST['PHPSESSID'])) {
    session_id($_POST['PHPSESSID']);
}
session_start();
error_log("SESSION in fetch_students.php: " . print_r($_SESSION, true));

header('Content-Type: application/json; charset=utf-8');
// clear accidental output
if (ob_get_length()) { ob_end_clean(); }

require_once('connection.php');   // defines $con
require_once('Functions.php');    // should include isAdmin()

// --- Check login ---
if (!isset($_SESSION['loginUserID'])) {
    echo json_encode([
        "draw" => 0,
        "recordsTotal" => 0,
        "recordsFiltered" => 0,
        "data" => [],
        "error" => "Not logged in"
    ]);
    exit;
}

// --- Debug session data ---
error_log("User School ID: " . ($_SESSION['school_id'] ?? 'NOT SET'));
error_log("User ID: " . ($_SESSION['loginUserID'] ?? 'NOT SET'));

// --- DataTables request ---
$request = $_POST + [];

// --- Role & Isolation Checks ---
$isSuperAdmin  = canAccessAllCities();
$isCityAdmin   = isCityAdmin();
$canViewSchool = ($isSuperAdmin || $isCityAdmin);
$userSchoolID  = getCurrentSchoolID();
$userCityID    = getCurrentCityID();

// --- Column map (must match <thead>) ---
$orderColumns = [];
$orderColumns[] = 'a.id';                   // #
if ($canViewSchool) { 
    $orderColumns[] = 's.location'; // School (admin / city admin)
}
$orderColumns[] = 'a.registration';
$orderColumns[] = 'a.created_at';
$orderColumns[] = 'st.fullname';
$orderColumns[] = 'g.name'; // gender
$orderColumns[] = 'st.fathername';
$orderColumns[] = 'st.dob';
$orderColumns[] = 'st.cnic';
$orderColumns[] = 'st.address';
$orderColumns[] = 'st.phone';
$orderColumns[] = 'c.coursename';
$orderColumns[] = 'v.grand_total';
$orderColumns[] = 'v.discount';
$orderColumns[] = 'v.prospectus';
$orderColumns[] = 'a.pickndrop';
$orderColumns[] = 'st.cnic'; // for photo
$orderColumns[] = 'a.id';    // action button

// --- SELECT ---
$select = "SELECT a.id, a.registration, a.created_at, a.pickndrop,
                  st.fullname, st.fathername, st.dob, st.cnic, st.address, st.phone, st.gender,
                  g.name AS gender_name,
                  c.coursename, v.grand_total, v.discount, v.prospectus";
if ($canViewSchool) {
    $select .= ", s.location AS school_location";
}

// --- FROM + JOINS ---
$from = " FROM admissions a
          JOIN students st ON a.idstudent = st.id
          JOIN courses c ON a.idcourse = c.id
          JOIN vouchers v ON a.idvoucher = v.id
          JOIN gender g ON st.gender = g.id
          JOIN schools s ON a.idschool = s.id";

// --- WHERE (Data Isolation) ---
$where = " WHERE 1=1 ";
if ($isSuperAdmin) {
    // Super admin: no filter
} elseif ($isCityAdmin) {
    // City admin: all schools in city
    $where .= " AND s.idcity = '" . intval($userCityID) . "' ";
} else {
    // Incharge & DEO: strictly assigned school
    $where .= " AND a.idschool = '" . intval($userSchoolID) . "' ";
}

// --- Searching ---
$searchVal = trim($request['search']['value'] ?? '');
if ($searchVal !== '') {
    $s = mysqli_real_escape_string($con, $searchVal);
    $where .= " AND (
        a.registration LIKE '%$s%' OR
        st.fullname LIKE '%$s%' OR
        st.fathername LIKE '%$s%' OR
        st.cnic LIKE '%$s%' OR
        st.address LIKE '%$s%' OR
        st.phone LIKE '%$s%' OR
        c.coursename LIKE '%$s%'";
    if ($canViewSchool) { 
        $where .= " OR s.location LIKE '%$s%'";
    }
    $where .= " ) ";
}

// --- Record counts ---
if ($isSuperAdmin) {
    $totalSql = "SELECT COUNT(*) AS cnt FROM admissions a";
} elseif ($isCityAdmin) {
    $totalSql = "SELECT COUNT(*) AS cnt FROM admissions a JOIN schools s ON a.idschool = s.id WHERE s.idcity = '" . intval($userCityID) . "'";
} else {
    $totalSql = "SELECT COUNT(*) AS cnt FROM admissions a WHERE a.idschool = '" . intval($userSchoolID) . "'";
}

$totalRes = mysqli_query($con, $totalSql);
$totalData = ($totalRes && $r = mysqli_fetch_assoc($totalRes)) ? intval($r['cnt']) : 0;
error_log("Total records: " . $totalData);

$countSql = "SELECT COUNT(*) AS cnt " . $from . $where;
error_log("Filtered count SQL: " . $countSql);
$countRes = mysqli_query($con, $countSql);
$totalFiltered = ($countRes && $r = mysqli_fetch_assoc($countRes)) ? intval($r['cnt']) : 0;
error_log("Filtered records: " . $totalFiltered);

// --- Ordering ---
$orderColIndex = intval($request['order'][0]['column'] ?? 0);
$orderDir = ($request['order'][0]['dir'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';
$orderCol = $orderColumns[$orderColIndex] ?? 'a.id';
error_log("Order by: " . $orderCol . " " . $orderDir);

// --- Paging ---
$start  = max(0, intval($request['start'] ?? 0));
$length = intval($request['length'] ?? 10);
if ($length <= 0) { $length = 10; }
error_log("Paging: start=" . $start . ", length=" . $length);

// --- Final query ---
$dataSql = $select . $from . $where . " ORDER BY $orderCol $orderDir LIMIT $start, $length";
error_log("Final data SQL: " . $dataSql);
$dataRes = mysqli_query($con, $dataSql);

if (!$dataRes) {
    error_log("SQL Error: " . mysqli_error($con));
    echo json_encode([
        "draw" => intval($request['draw'] ?? 0),
        "recordsTotal" => 0,
        "recordsFiltered" => 0,
        "data" => [],
        "error" => "Database error: " . mysqli_error($con)
    ]);
    exit;
}

// --- Build data rows ---
$data = [];
$serial = $start + 1;
while ($r = mysqli_fetch_assoc($dataRes)) {
    $row = [];
    $row[] = $serial++; // serial #
    if ($canViewSchool) {
        $row[] = $r['school_location'] ?? '';
    }
    $row[] = $r['registration'] ?? '';
    $row[] = !empty($r['created_at']) ? date('d/m/Y', strtotime($r['created_at'])) : '';
    $row[] = $r['fullname'] ?? '';
    $row[] = $r['gender_name'] ?? '';
    $row[] = $r['fathername'] ?? '';
    $row[] = $r['dob'] ?? '';
    $row[] = $r['cnic'] ?? '';
    $row[] = $r['address'] ?? '';
    $row[] = "0" . ($r['phone'] ?? '');
    $row[] = $r['coursename'] ?? '';
    $row[] = $r['grand_total'] ?? '';
    $row[] = $r['discount'] ?? '';
    $row[] = $r['prospectus'] ?? '';
    $row[] = ($r['pickndrop'] == '1000') ? 'Yes' : 'No';

    // Photo
    $cnic_for_img = $r['cnic'] ?? 'no-photo';
    $basePath = "StudentImages/{$cnic_for_img}";
    $imgPath = "";

    // Try jpg first, then jpeg
    if (file_exists("{$basePath}.jpg")) {
        $imgPath = "{$basePath}.jpg";
    } elseif (file_exists("{$basePath}.jpeg")) {
        $imgPath = "{$basePath}.jpeg";
    } elseif (file_exists("{$basePath}.JPG")) {
        $imgPath = "{$basePath}.JPG";
    }

    // Gender-based fallback
    $defaultAvatar = ($r['gender'] == 2) ? 'dist/img/avatar2.png' : 'dist/img/avatar5.png';
    
    if (empty($imgPath)) {
        $imgPath = $defaultAvatar;
    }

    $row[] = '<img src="'.$imgPath.'" width="60" class="img-thumbnail" alt="photo" onerror="this.src=\''.$defaultAvatar.'\'">';

    // action
    $row[] = '<button class="btn btn-outline-danger btn-sm" data-href="deleteStudent.php?admissionID='.$r['id'].'&csrf='.generate_csrf_token().'" data-toggle="modal" data-target="#confirm-delete">Delete</button>';

    $data[] = $row;
}

error_log("Returning " . count($data) . " records");
// --- Final JSON output ---
echo json_encode([
    "draw"            => intval($request['draw'] ?? 0),
    "recordsTotal"    => $totalData,
    "recordsFiltered" => $totalFiltered,
    "data"            => $data
]);
exit;
