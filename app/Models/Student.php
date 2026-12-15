<?php

namespace App\Models;

use App\Database;
use PDO;

class Student
{
    /**
     * Find a student by their primary key ID.
     *
     * @param int $id
     * @return object|null
     */
    public static function find($id)
    {
        $stmt = Database::pdo()->prepare("SELECT * FROM students WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $student = $stmt->fetch(PDO::FETCH_OBJ);
        return $student ?: null;
    }

    /**
     * Find a student by CNIC.
     *
     * @param string $cnic
     * @return object|null
     */
    public static function findByCnic($cnic)
    {
        $stmt = Database::pdo()->prepare("SELECT * FROM students WHERE cnic = :cnic");
        $stmt->execute([':cnic' => $cnic]);
        $student = $stmt->fetch(PDO::FETCH_OBJ);
        return $student ?: null;
    }
}
