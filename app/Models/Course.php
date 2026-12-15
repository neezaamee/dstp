<?php

namespace App\Models;

use App\Database;
use PDO;

class Course
{
    /**
     * Find a course by its ID.
     *
     * @param int $id
     * @return object|null
     */
    public static function find($id)
    {
        $stmt = Database::pdo()->prepare("SELECT * FROM courses WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => (int)$id]);
        $course = $stmt->fetch(PDO::FETCH_OBJ);
        return $course ?: null;
    }

    /**
     * Get all courses.
     *
     * @return array
     */
    public static function all()
    {
        $stmt = Database::pdo()->query("SELECT * FROM courses ORDER BY id ASC");
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }
}
