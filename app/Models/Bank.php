<?php

namespace App\Models;

use App\Database;
use PDO;

class Bank
{
    /**
     * Find a bank by its ID.
     *
     * @param int $id
     * @return object|null
     */
    public static function find($id)
    {
        $stmt = Database::pdo()->prepare("SELECT * FROM banks WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $bank = $stmt->fetch(PDO::FETCH_OBJ);
        return $bank ?: null;
    }

    /**
     * Get all banks.
     *
     * @return array
     */
    public static function all()
    {
        $stmt = Database::pdo()->query("SELECT * FROM banks ORDER BY id ASC");
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }
}
