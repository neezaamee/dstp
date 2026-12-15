<?php

namespace App\Models;

use App\Database;
use PDO;

class Admission
{
    /**
     * Find an admission by its ID.
     *
     * @param int $id
     * @return object|null
     */
    public static function find($id)
    {
        $stmt = Database::pdo()->prepare("SELECT * FROM admissions WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $admission = $stmt->fetch(PDO::FETCH_OBJ);
        return $admission ?: null;
    }

    /**
     * Find an admission by its registration number.
     *
     * @param string $registration
     * @return object|null
     */
    public static function findByRegistration($registration)
    {
        $stmt = Database::pdo()->prepare("SELECT * FROM admissions WHERE registration = :registration");
        $stmt->execute([':registration' => $registration]);
        $admission = $stmt->fetch(PDO::FETCH_OBJ);
        return $admission ?: null;
    }

    /**
     * Find an admission by its student ID.
     *
     * @param int $studentID
     * @return object|null
     */
    public static function findByStudent($studentID)
    {
        $stmt = Database::pdo()->prepare("SELECT * FROM admissions WHERE idstudent = :studentID");
        $stmt->execute([':studentID' => $studentID]);
        $admission = $stmt->fetch(PDO::FETCH_OBJ);
        return $admission ?: null;
    }

    /**
     * Get the latest admissions with a limit.
     *
     * @param int $limit
     * @return array
     */
    public static function latest($limit = 10)
    {
        $stmt = Database::pdo()->prepare("SELECT * FROM admissions ORDER BY id DESC LIMIT :limit");
        $stmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }
}
