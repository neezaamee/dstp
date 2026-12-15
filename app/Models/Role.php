<?php

namespace App\Models;

use App\Database;
use PDO;

class Role
{
    /**
     * Get all roles ordered by ID.
     *
     * @return array
     */
    public static function all(): array
    {
        $stmt = Database::pdo()->query("SELECT * FROM roles ORDER BY id ASC");
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Find a role by ID.
     *
     * @param int $id
     * @return object|null
     */
    public static function find(int $id): ?object
    {
        $stmt = Database::pdo()->prepare("SELECT * FROM roles WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $role = $stmt->fetch(PDO::FETCH_OBJ);
        return $role ?: null;
    }

    /**
     * Find a role by its slug.
     *
     * @param string $slug
     * @return object|null
     */
    public static function findBySlug(string $slug): ?object
    {
        $stmt = Database::pdo()->prepare("SELECT * FROM roles WHERE slug = :slug LIMIT 1");
        $stmt->execute([':slug' => $slug]);
        $role = $stmt->fetch(PDO::FETCH_OBJ);
        return $role ?: null;
    }

    /**
     * Get list of permission slugs assigned to a specific role.
     *
     * @param int $roleId
     * @return array Array of permission slugs e.g. ['desk.enroll.create', ...]
     */
    public static function getPermissionSlugs(int $roleId): array
    {
        // Role 1 (Super Admin) automatically has all permissions
        if ($roleId === 1) {
            $stmt = Database::pdo()->query("SELECT slug FROM permissions");
            return $stmt->fetchAll(PDO::FETCH_COLUMN);
        }

        $stmt = Database::pdo()->prepare("
            SELECT p.slug 
            FROM permissions p
            INNER JOIN role_permissions rp ON p.id = rp.permission_id
            WHERE rp.role_id = :role_id
        ");
        $stmt->execute([':role_id' => $roleId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Get list of permission IDs assigned to a specific role.
     *
     * @param int $roleId
     * @return array
     */
    public static function getPermissionIds(int $roleId): array
    {
        if ($roleId === 1) {
            $stmt = Database::pdo()->query("SELECT id FROM permissions");
            return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        }

        $stmt = Database::pdo()->prepare("
            SELECT permission_id 
            FROM role_permissions 
            WHERE role_id = :role_id
        ");
        $stmt->execute([':role_id' => $roleId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Synchronize permissions for a role.
     *
     * @param int $roleId
     * @param array $permissionIds Array of integer permission IDs
     * @return bool
     */
    public static function syncPermissions(int $roleId, array $permissionIds): bool
    {
        $pdo = Database::pdo();
        try {
            $pdo->beginTransaction();

            // Delete existing role permissions
            $delStmt = $pdo->prepare("DELETE FROM role_permissions WHERE role_id = :role_id");
            $delStmt->execute([':role_id' => $roleId]);

            // Insert new selections
            if (!empty($permissionIds)) {
                $insStmt = $pdo->prepare("INSERT INTO role_permissions (role_id, permission_id) VALUES (:role_id, :permission_id)");
                foreach ($permissionIds as $permId) {
                    $permId = (int)$permId;
                    if ($permId > 0) {
                        $insStmt->execute([
                            ':role_id' => $roleId,
                            ':permission_id' => $permId
                        ]);
                    }
                }
            }

            $pdo->commit();
            return true;
        } catch (\Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Failed to sync permissions for role {$roleId}: " . $e->getMessage());
            return false;
        }
    }
}
