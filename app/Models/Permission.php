<?php

namespace App\Models;

use App\Database;
use PDO;

class Permission
{
    /**
     * Get all permissions ordered by module and ID.
     *
     * @return array
     */
    public static function all(): array
    {
        $stmt = Database::pdo()->query("SELECT * FROM permissions ORDER BY module ASC, id ASC");
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Get all permissions grouped by their module name.
     *
     * @return array<string, array>
     */
    public static function groupedByModule(): array
    {
        $all = self::all();
        $grouped = [];
        foreach ($all as $perm) {
            $grouped[$perm->module][] = $perm;
        }
        return $grouped;
    }

    /**
     * Find permission by its slug.
     *
     * @param string $slug
     * @return object|null
     */
    public static function findBySlug(string $slug): ?object
    {
        $stmt = Database::pdo()->prepare("SELECT * FROM permissions WHERE slug = :slug LIMIT 1");
        $stmt->execute([':slug' => $slug]);
        $perm = $stmt->fetch(PDO::FETCH_OBJ);
        return $perm ?: null;
    }
}
