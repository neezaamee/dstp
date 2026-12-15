<?php
/**
 * Migration Script: Initialize Roles & Permissions
 * Run via CLI: php db/migrate_roles_permissions.php
 */

require_once __DIR__ . '/../connection.php';

try {
    $pdo = getPDO();
    echo "Starting Roles & Permissions migration...\n";

    // 1. Read and execute the SQL file
    $sqlFile = __DIR__ . '/create_roles_and_permissions.sql';
    $sql = file_get_contents($sqlFile);
    if (!$sql) {
        throw new Exception("Could not read create_roles_and_permissions.sql");
    }

    $statements = array_filter(array_map('trim', explode(';', $sql)));
    foreach ($statements as $stmt) {
        if (!empty($stmt)) {
            $pdo->exec($stmt);
        }
    }
    echo "[✓] Tables created & base permissions seeded.\n";

    // 2. Map default permissions to roles
    $permissions = $pdo->query("SELECT id, slug FROM permissions")->fetchAll(PDO::FETCH_KEY_PAIR);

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
            'user.create',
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

    // Invert permissions array to map slug => id
    $slugToId = array_flip($permissions);

    foreach ($roleDefaults as $roleId => $permList) {
        foreach ($permList as $perm) {
            $permId = is_numeric($perm) ? (int)$perm : ($slugToId[$perm] ?? null);
            if ($permId) {
                $insertStmt->execute([
                    ':role_id' => $roleId,
                    ':permission_id' => $permId
                ]);
            }
        }
        echo "[✓] Default permissions assigned to Role ID {$roleId}.\n";
    }

    echo "Migration completed successfully!\n";

} catch (Exception $e) {
    echo "Migration Error: " . $e->getMessage() . "\n";
    exit(1);
}
