<?php
session_start();
require_once('connection.php');
require_once('sessionSet.php');
require_once('Functions.php');

require_permission('desk.active_students.view');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $studentID = (int)($_POST['studentID'] ?? 0);
    $status    = (int)($_POST['status'] ?? 1);

    if ($studentID > 0) {
        $pdo = getPDO();
        $userSchoolID = getCurrentSchoolID();
        $userCityID   = getCurrentCityID();

        // Scope check: ensure student belongs to permitted school/city
        $scopeSql = "
            SELECT a.id, a.idschool, sc.idcity 
            FROM admissions a 
            INNER JOIN schools sc ON a.idschool = sc.id 
            WHERE a.idstudent = :studentID AND a.status = 0
            LIMIT 1
        ";
        $scopeStmt = $pdo->prepare($scopeSql);
        $scopeStmt->execute([':studentID' => $studentID]);
        $adm = $scopeStmt->fetch();

        if ($adm) {
            $allowed = false;
            if (canAccessAllCities()) {
                $allowed = true;
            } elseif (isCityAdmin()) {
                $allowed = ((int)$adm->idcity === (int)$userCityID);
            } else {
                $allowed = ((int)$adm->idschool === (int)$userSchoolID);
            }

            if ($allowed) {
                $stmt = $pdo->prepare("UPDATE admissions SET status = :status WHERE idstudent = :studentID");
                $success = $stmt->execute([
                    ':status'    => $status,
                    ':studentID' => $studentID
                ]);

                if ($success) {
                    log_audit_event($_SESSION['loginUserID'] ?? 0, 'UPDATE', 'admissions', (int)$adm->id, "Marked student ID $studentID as status $status (Passed Out)");
                    $_SESSION['success'] = "Student status updated to Passed Out successfully.";
                } else {
                    $_SESSION['error'] = "Failed to update student status.";
                }
            } else {
                $_SESSION['error'] = "Access Denied: You do not have permission to modify students from this school/city.";
            }
        } else {
            $_SESSION['error'] = "Student record not found or already processed.";
        }
    } else {
        $_SESSION['error'] = "Invalid student ID.";
    }

    header('Location: activeStudents.php');
    exit();
}

header('Location: activeStudents.php');
exit();
