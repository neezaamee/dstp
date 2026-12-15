<?php
/**
 * DSTP 2.0 Unified Migration Runner
 * Can be executed via CLI: php db/migrate.php
 * Or opened in browser: http://localhost/DSTP%202.0/db/migrate.php
 */

require_once __DIR__ . '/../connection.php';

$isCli = (php_sapi_name() === 'cli');

function out($msg) {
    global $isCli;
    echo $isCli ? $msg . PHP_EOL : "<p style='font-family:sans-serif; margin:4px 0;'>" . htmlspecialchars($msg) . "</p>";
}

try {
    $pdo = getPDO();
    $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
    out("=== DSTP 2.0 Database Migration Starting ===");

    // 1. Run setup_dstp2.sql
    $sqlFile = __DIR__ . '/setup_dstp2.sql';
    if (!file_exists($sqlFile)) {
        throw new Exception("setup_dstp2.sql not found!");
    }

    $sql = file_get_contents($sqlFile);
    $statements = array_filter(array_map('trim', explode(';', $sql)));
    foreach ($statements as $stmt) {
        if (!empty($stmt)) {
            $pdo->exec($stmt);
        }
    }
    out("[✓] Base tables, audit logs, and permissions verified.");

    // 2. Deduplicate vouchernumber (preserving all entries) & enforce UNIQUE index
    $uniqStmt = $pdo->query("SHOW INDEX FROM `vouchers` WHERE `Key_name` = 'uniq_vouchers_vouchernumber'");
    $hasUniqIdx = $uniqStmt->fetch();
    $uniqStmt->closeCursor();

    if (!$hasUniqIdx) {
        // 2a. Re-issue fresh PSIDs for any duplicate 12-digit numeric PSIDs (keeping paid/earliest row intact)
        $psidDupNos = $pdo->query(
            "SELECT `vouchernumber`
             FROM `vouchers`
             WHERE LENGTH(`vouchernumber`) = 12 AND `vouchernumber` REGEXP '^[0-9]+$'
             GROUP BY `vouchernumber`
             HAVING COUNT(*) > 1"
        )->fetchAll(PDO::FETCH_COLUMN);

        $psidReissued = 0;
        if (!empty($psidDupNos)) {
            $fetchRowsStmt = $pdo->prepare(
                "SELECT `id`, `idschool`, `vouchernumber`, `status`
                 FROM `vouchers`
                 WHERE `vouchernumber` = :vno
                 ORDER BY `status` DESC, `id` ASC"
            );
            $updatePsidStmt = $pdo->prepare(
                "UPDATE `vouchers` SET `vouchernumber` = :new_no WHERE `id` = :id"
            );
            $auditStmt = $pdo->prepare(
                "INSERT INTO `audit_logs` (`user_id`, `action`, `target_table`, `target_id`, `details`, `ip_address`)
                 VALUES (NULL, 'FIX_DUPLICATE_PSID', 'vouchers', :target_id, :details, '127.0.0.1')"
            );

            foreach ($psidDupNos as $dupNo) {
                $fetchRowsStmt->execute([':vno' => $dupNo]);
                $rows = $fetchRowsStmt->fetchAll(PDO::FETCH_ASSOC);
                $fetchRowsStmt->closeCursor();

                // Index 0 (paid or earliest) keeps the original PSID; re-issue for duplicates
                for ($i = 1; $i < count($rows); $i++) {
                    $row = $rows[$i];
                    $newPsid = \App\Services\PsidGenerator::generate((int)$row['idschool']);
                    $updatePsidStmt->execute([
                        ':new_no' => $newPsid,
                        ':id'     => (int)$row['id'],
                    ]);
                    $auditStmt->execute([
                        ':target_id' => (string)$row['id'],
                        ':details'   => "Re-issued duplicate PSID on voucher #{$row['id']} (school {$row['idschool']}): {$dupNo} -> {$newPsid}",
                    ]);
                    $psidReissued++;
                    out("  [i] Re-issued PSID for voucher #{$row['id']}: {$dupNo} -> {$newPsid}");
                }
            }
        }
        out("[✓] Duplicate 12-digit PSIDs resolved ({$psidReissued} re-issued, 0 deleted).");

        // 2b. Preserve all legacy/non-PSID duplicate rows by suffixing secondary rows with -DUP-<id>
        $legacyUpdated = $pdo->exec(
            "UPDATE `vouchers` v
             INNER JOIN (
                 SELECT `vouchernumber`,
                        MIN(CASE WHEN `status` = 1 THEN `id` ELSE NULL END) AS `paid_id`,
                        MIN(`id`) AS `min_id`
                 FROM `vouchers`
                 GROUP BY `vouchernumber`
                 HAVING COUNT(*) > 1
             ) d ON v.`vouchernumber` = d.`vouchernumber`
                AND v.`id` <> COALESCE(d.`paid_id`, d.`min_id`)
             SET v.`vouchernumber` = CONCAT(LEFT(v.`vouchernumber`, 80), '-DUP-', v.`id`)"
        );
        out("[✓] Legacy duplicate voucher numbers suffixed ({$legacyUpdated} rows updated, 0 deleted).");

        // 2c. Drop legacy non-unique index if present and add UNIQUE index
        $oldIdxStmt = $pdo->query("SHOW INDEX FROM `vouchers` WHERE `Key_name` = 'idx_vouchers_vouchernumber'");
        $hasOldIdx = $oldIdxStmt->fetch();
        $oldIdxStmt->closeCursor();
        if ($hasOldIdx) {
            $pdo->exec("DROP INDEX `idx_vouchers_vouchernumber` ON `vouchers`");
        }

        $pdo->exec("ALTER TABLE `vouchers` ADD UNIQUE KEY `uniq_vouchers_vouchernumber` (`vouchernumber`)");
        out("[✓] Created UNIQUE index `uniq_vouchers_vouchernumber` on vouchers.");
    } else {
        out("[✓] Unique index `uniq_vouchers_vouchernumber` already exists.");
    }

    // 3. Ensure remarks column
    $colStmt = $pdo->query("SHOW COLUMNS FROM `vouchers` LIKE 'remarks'");
    $hasCol = $colStmt->fetch();
    $colStmt->closeCursor();
    if (!$hasCol) {
        $pdo->exec("ALTER TABLE `vouchers` ADD COLUMN `remarks` TEXT NULL AFTER `grand_total`");
        out("[✓] Added `remarks` column to vouchers.");
    }

    // 4. Fetch permissions map
    $permQuery = $pdo->query("SELECT id, slug FROM permissions");
    $permissions = $permQuery->fetchAll(PDO::FETCH_KEY_PAIR);
    $permQuery->closeCursor();

    // 5. Role Default Assignments
    $roleDefaults = [
        // Role 1: Super Admin (ALL permissions)
        1 => array_keys($permissions),

        // Role 2: City Admin
        2 => [
            'desk.active_students.view',
            'student.directory.view',
            'student.duplicate_form',
            'student.certificate.print',
            'student.test_sheet.print',
            'expense.view',
            'report.income.dates',
            'report.income.month',
            'report.income.school',
            'report.expense.dates',
            'report.expense.month',
            'report.expense.school',
            'report.student.dates',
            'report.student.month',
            'staff.view',
            'staff.create',
            'staff.edit',
            'staff.delete',
            'user.view',
            'user.create.incharge',
            'user.create.deo',
            'user.edit',
        ],

        // Role 3: School Incharge
        3 => [
            'desk.enroll.create',
            'desk.voucher.view',
            'desk.admission.create',
            'desk.active_students.view',
            'desk.photo.upload',
            'student.directory.view',
            'student.edit',
            'student.duplicate_form',
            'student.certificate.print',
            'student.test_sheet.print',
            'student.test.conduct',
            'expense.general.create',
            'expense.petrol.create',
            'expense.view',
            'expense.edit',
            'report.income.dates',
            'report.income.month',
            'report.expense.dates',
            'report.expense.month',
            'report.student.dates',
            'report.student.month',
            'staff.view',
        ],

        // Role 4: Data Entry Operator (DEO)
        4 => [
            'desk.enroll.create',
            'desk.voucher.view',
            'desk.admission.create',
            'desk.active_students.view',
            'desk.photo.upload',
            'student.directory.view',
            'student.duplicate_form',
            'student.certificate.print',
            'student.test_sheet.print',
        ],
    ];

    $insertStmt = $pdo->prepare("INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (:role_id, :permission_id)");

    foreach ($roleDefaults as $roleId => $permList) {
        $assigned = 0;
        foreach ($permList as $permItem) {
            $permId = is_numeric($permItem) ? (int)$permItem : (int)array_search($permItem, $permissions);
            if ($permId > 0) {
                $insertStmt->execute([':role_id' => $roleId, ':permission_id' => $permId]);
                $assigned++;
            }
        }
        out("[✓] Default permissions assigned to Role ID $roleId ($assigned permissions active).");
    }

    out("=== DSTP 2.0 Migration Completed Successfully! ===");

} catch (Exception $e) {
    out("ERROR: " . $e->getMessage());
}
