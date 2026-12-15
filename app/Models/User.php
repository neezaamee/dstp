<?php

namespace App\Models;

use App\Database;
use PDO;

class User
{
    /**
     * Find a user by their ID.
     *
     * @param int $id
     * @return object|null
     */
    public static function find($id)
    {
        $stmt = Database::pdo()->prepare("SELECT * FROM users WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $user = $stmt->fetch(PDO::FETCH_OBJ);
        return $user ?: null;
    }

    /**
     * Find a user by username.
     *
     * @param string $username
     * @return object|null
     */
    public static function findByUsername($username)
    {
        $stmt = Database::pdo()->prepare("SELECT * FROM users WHERE username = :username");
        $stmt->execute([':username' => $username]);
        $user = $stmt->fetch(PDO::FETCH_OBJ);
        return $user ?: null;
    }

    /**
     * Get all users.
     *
     * @return array
     */
    public static function all()
    {
        $stmt = Database::pdo()->query("SELECT * FROM users ORDER BY id ASC");
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Check if the user is a Super Admin (Developer).
     *
     * @param object|null $user
     * @return bool
     */
    public static function isSuperAdmin($user): bool
    {
        return isset($user->idusertype) && (int)$user->idusertype === 1;
    }

    /**
     * Check if the user is a City Admin (Admin of all driving schools in city).
     *
     * @param object|null $user
     * @return bool
     */
    public static function isCityAdmin($user): bool
    {
        return isset($user->idusertype) && (int)$user->idusertype === 2;
    }

    /**
     * Check if the user is a School Incharge.
     *
     * @param object|null $user
     * @return bool
     */
    public static function isIncharge($user): bool
    {
        return isset($user->idusertype) && (int)$user->idusertype === 3;
    }

    /**
     * Check if the user is a Data Entry Operator (DEO).
     *
     * @param object|null $user
     * @return bool
     */
    public static function isDEO($user): bool
    {
        return isset($user->idusertype) && (int)$user->idusertype === 4;
    }

    /**
     * Get the assigned Role model for this user.
     *
     * @param object $user
     * @return object|null
     */
    public static function getRole($user): ?object
    {
        if (!isset($user->idusertype)) {
            return null;
        }
        return Role::find((int)$user->idusertype);
    }
}
