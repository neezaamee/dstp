<?php
ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . '/connection.php');
require_once(__DIR__ . '/Functions.php');

if (!isset($_SESSION['loginUserID'])) {
    if (ob_get_length()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        "draw" => 0,
        "recordsTotal" => 0,
        "recordsFiltered" => 0,
        "data" => [],
        "error" => "Not logged in"
    ]);
    exit;
}

try {
    $pdo = getPDO();
    $request = $_POST;
    $isAdmin = isAdmin();
    $userSchoolID = getCurrentSchoolID();
    $userCityID   = getCurrentCityID();

    $orderColumns = [
        'u.id',
        's.location',
        'st.fullname',
        'u.username',
        'u.password',
        'ut.name',
        'u.creationdate',
        'u.status',
        'u.id',
    ];

    $select = "SELECT u.*, s.location as school_name, st.fullname as staff_name, COALESCE(r.name, ut.name) as role_name ";
    $from = " FROM users u 
              LEFT JOIN schools s ON u.idschool = s.id 
              LEFT JOIN staff st ON u.idstaff = st.id 
              LEFT JOIN roles r ON u.idusertype = r.id 
              LEFT JOIN usertypes ut ON u.idusertype = ut.id ";

    $whereClauses = [];
    $params = [];

    if ($isAdmin) {
        $whereClauses[] = "u.idusertype <> '1'";
    } else {
        $whereClauses[] = "u.idusertype <> '1' AND u.idusertype <> '2'";
        if ($userCityID > 0) {
            $whereClauses[] = "s.idcity = :cityID";
            $params[':cityID'] = $userCityID;
        } elseif ($userSchoolID > 0) {
            $whereClauses[] = "u.idschool = :schoolID";
            $params[':schoolID'] = $userSchoolID;
        }
    }

    $searchVal = trim($request['search']['value'] ?? '');
    if ($searchVal !== '') {
        $searchParam = '%' . $searchVal . '%';
        $whereClauses[] = "(
            u.username LIKE :s1 OR 
            st.fullname LIKE :s2 OR 
            s.location LIKE :s3 OR 
            ut.name LIKE :s4
        )";
        $params[':s1'] = $searchParam;
        $params[':s2'] = $searchParam;
        $params[':s3'] = $searchParam;
        $params[':s4'] = $searchParam;
    }

    $where = !empty($whereClauses) ? " WHERE " . implode(" AND ", $whereClauses) : "";

    // Count Total
    $totalSql = "SELECT COUNT(*) AS cnt FROM users u LEFT JOIN schools s ON u.idschool = s.id ";
    $totalClauses = $isAdmin ? ["u.idusertype <> '1'"] : ["u.idusertype <> '1'", "u.idusertype <> '2'"];
    $totalParams = [];
    if (!$isAdmin) {
        if ($userCityID > 0) {
            $totalClauses[] = "s.idcity = :cityID";
            $totalParams[':cityID'] = $userCityID;
        } elseif ($userSchoolID > 0) {
            $totalClauses[] = "u.idschool = :schoolID";
            $totalParams[':schoolID'] = $userSchoolID;
        }
    }
    $totalSql .= " WHERE " . implode(" AND ", $totalClauses);
    $stmtTotal = $pdo->prepare($totalSql);
    $stmtTotal->execute($totalParams);
    $totalData = (int)($stmtTotal->fetch()->cnt ?? 0);

    // Count Filtered
    $stmtCount = $pdo->prepare("SELECT COUNT(*) AS cnt " . $from . $where);
    $stmtCount->execute($params);
    $totalFiltered = (int)($stmtCount->fetch()->cnt ?? 0);

    // Ordering
    $orderColIndex = (int)($request['order'][0]['column'] ?? 0);
    $orderDir = strtolower($request['order'][0]['dir'] ?? 'desc') === 'asc' ? 'ASC' : 'DESC';
    $orderCol = $orderColumns[$orderColIndex] ?? 'u.id';

    // Paging
    $start  = max(0, (int)($request['start'] ?? 0));
    $length = (int)($request['length'] ?? 10);
    if ($length <= 0) { $length = 10; }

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
    $csrfToken = generate_csrf_token();

    foreach ($rows as $r) {
        $row = [];
        $row[] = $serial++;
        $row[] = e($r->school_name ?? 'N/A');
        $row[] = e($r->staff_name ?? 'N/A');
        $row[] = e($r->username);
        $row[] = '<span class="text-muted"><i class="fas fa-lock"></i> Encrypted</span>';
        
        // Role Badges
        $roleName = strtoupper($r->role_name ?? 'USER');
        $roleBadge = 'secondary';
        $userTypeId = (int)$r->idusertype;
        if ($userTypeId === 1) $roleBadge = 'danger';
        elseif ($userTypeId === 2) $roleBadge = 'warning';
        elseif ($userTypeId === 3) $roleBadge = 'primary';
        elseif ($userTypeId === 4) $roleBadge = 'info';
        $row[] = '<span class="badge badge-' . $roleBadge . '">' . e($roleName) . '</span>';
        
        $row[] = date('d-M-Y', strtotime($r->creationdate));
        
        // Status Pills
        $status = (string)$r->status;
        $statusBadge = ($status === "1" || strtolower($status) === "active") ? "success" : "danger";
        $statusText = ($status === "1" || strtolower($status) === "active") ? "ACTIVE" : "INACTIVE";
        $row[] = '<span class="badge badge-pill badge-' . $statusBadge . '">' . $statusText . '</span>';
        
        // Combined Actions Column
        $actions = '<div class="btn-group">';
        if (can('user.edit')) {
            $actions .= '<a class="btn btn-sm btn-info" href="editUser.php?userID=' . (int)$r->id . '" title="Edit User"><i class="fas fa-edit"></i></a>';
        }
        if (can('user.delete')) {
            $actions .= '<button class="btn btn-sm btn-danger ml-1" data-href="deleteUser.php?userID=' . (int)$r->id . '&csrf=' . $csrfToken . '" data-toggle="modal" data-target="#confirm-delete" title="Delete User"><i class="fas fa-trash"></i></button>';
        }

        // Impersonation for Super Admin
        $isViewerSuperAdmin = isSuperAdmin() || (!empty($_SESSION['impersonator']) && (int)($_SESSION['impersonator']['role'] ?? 0) === 1);
        $canImpersonate = $isViewerSuperAdmin
            && ((int)$r->idusertype !== 1)
            && ((int)$r->id !== (int)($_SESSION['loginUserID'] ?? 0))
            && ($status === "1" || strtolower($status) === "active");

        if ($canImpersonate) {
            $escapedUsername = htmlspecialchars(addslashes($r->username), ENT_QUOTES, 'UTF-8');
            $actions .= '<a class="btn btn-sm btn-warning ml-1 text-dark" href="impersonate.php?user_id=' . (int)$r->id . '&csrf=' . $csrfToken . '" title="Impersonate User for Testing" onclick="return confirm(\'Switch session to impersonate ' . $escapedUsername . ' for testing?\');"><i class="fas fa-user-secret"></i></a>';
        }

        $actions .= '</div>';
        $row[] = $actions;
        
        $data[] = $row;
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
    error_log("fetch_users.php Error: " . $e->getMessage());
    if (ob_get_length()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        "draw"            => (int)($request['draw'] ?? 0),
        "recordsTotal"    => 0,
        "recordsFiltered" => 0,
        "data"            => [],
        "error"           => "Error fetching users data."
    ]);
}
exit;
