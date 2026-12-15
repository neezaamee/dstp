<?php

namespace App\Models;

use App\Database;
use App\Services\PsidGenerator;
use PDO;

class Voucher
{
    /**
     * Find a voucher by its ID.
     *
     * @param int $id
     * @return object|null
     */
    public static function find($id)
    {
        $stmt = Database::pdo()->prepare("SELECT * FROM vouchers WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => (int)$id]);
        $voucher = $stmt->fetch(PDO::FETCH_OBJ);
        return $voucher ?: null;
    }

    /**
     * Find a voucher by its number, optionally scoped by school ID.
     * Supports both formatted PSID (e.g., 100-24-001-00001) and raw numbers.
     *
     * @param string $voucherNo
     * @param int|null $schoolID
     * @return object|null
     */
    public static function findByNo($voucherNo, $schoolID = null)
    {
        $raw = trim((string)$voucherNo);
        $clean = class_exists(PsidGenerator::class) ? PsidGenerator::sanitize($raw) : $raw;

        if ($schoolID !== null && $schoolID !== '' && (int)$schoolID > 0) {
            $stmt = Database::pdo()->prepare("SELECT * FROM vouchers WHERE (vouchernumber = :clean OR vouchernumber = :raw) AND idschool = :schoolID LIMIT 1");
            $stmt->execute([
                ':clean'    => $clean,
                ':raw'      => $raw,
                ':schoolID' => (int)$schoolID,
            ]);
        } else {
            $stmt = Database::pdo()->prepare("SELECT * FROM vouchers WHERE (vouchernumber = :clean OR vouchernumber = :raw) LIMIT 1");
            $stmt->execute([
                ':clean' => $clean,
                ':raw'   => $raw,
            ]);
        }
        $voucher = $stmt->fetch(PDO::FETCH_OBJ);
        return $voucher ?: null;
    }

    /**
     * Find the latest paid voucher for a student.
     *
     * @param int $studentID
     * @return object|null
     */
    public static function findByStudent($studentID)
    {
        $stmt = Database::pdo()->prepare("SELECT * FROM vouchers WHERE idstudent = :studentID AND status = 1 ORDER BY id DESC LIMIT 1");
        $stmt->execute([':studentID' => (int)$studentID]);
        $voucher = $stmt->fetch(PDO::FETCH_OBJ);
        return $voucher ?: null;
    }
}
