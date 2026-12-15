<?php

namespace App\Models;

use App\Database;
use PDO;

class School
{
    /**
     * Find a school by its ID.
     *
     * @param int $id
     * @return object|null
     */
    public static function find($id)
    {
        $stmt = Database::pdo()->prepare("SELECT * FROM schools WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $school = $stmt->fetch(PDO::FETCH_OBJ);
        return $school ?: null;
    }

    /**
     * Get all schools, optionally filtered by city.
     *
     * @param int|null $cityID
     * @return array
     */
    public static function all($cityID = null)
    {
        if ($cityID !== null && $cityID > 0) {
            $stmt = Database::pdo()->prepare("SELECT * FROM schools WHERE city_id = :city_id ORDER BY id ASC");
            $stmt->execute([':city_id' => $cityID]);
            return $stmt->fetchAll(PDO::FETCH_OBJ);
        }

        $stmt = Database::pdo()->query("SELECT * FROM schools ORDER BY id ASC");
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }
}
