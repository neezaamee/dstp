<?php

namespace App\Services;

use App\Database;
use PDO;
use Exception;

class PsidGenerator
{
    private static ?array $config = null;

    /**
     * Get or load PSID configuration.
     *
     * @return array
     */
    public static function getConfig(): array
    {
        if (self::$config === null) {
            $configFile = __DIR__ . '/../../config/psid.php';
            if (file_exists($configFile)) {
                self::$config = require $configFile;
            } else {
                self::$config = [
                    'use_check_digit' => true,
                    'biller_prefix' => '',
                    'due_date_days' => 4,
                    'enforce_expiry' => false,
                ];
            }
        }
        return self::$config;
    }

    /**
     * Generate a new unique 12-digit PSID / Voucher # for a given school/branch.
     *
     * Structure:
     * - Year: 2 digits (YY)
     * - Branch: 3 digits (BBB, padded 001-999)
     * - Sequence: 6 digits (NNNNNN) if check digit is enabled; 7 digits if disabled
     * - Check Digit: 1 digit (Luhn algorithm) if enabled
     * Total: Exactly 12 numeric digits.
     *
     * @param int $schoolId
     * @param int|null $courseId Optional, preserved for backward compatibility
     * @return string
     * @throws Exception
     */
    public static function generate(int $schoolId, ?int $courseId = null): string
    {
        $pdo = Database::pdo();
        $config = self::getConfig();
        $useCheckDigit = (bool) ($config['use_check_digit'] ?? true);

        $currentYear = (int) date('Y');
        $yearPrefix = date('y'); // 2 digits (e.g., '26')

        // 3 digits for Branch ID (001 to 999)
        $branchCode = str_pad((string) $schoolId, 3, '0', STR_PAD_LEFT);
        if (strlen($branchCode) > 3) {
            // In the extreme event a branch ID exceeds 999, take last 3 digits
            $branchCode = substr($branchCode, -3);
        }

        $existsStmt = $pdo->prepare("SELECT 1 FROM `vouchers` WHERE `vouchernumber` = :psid LIMIT 1");

        // Guard against collisions with any pre-existing PSIDs in vouchers
        for ($attempt = 0; $attempt < 1000; $attempt++) {
            $nextSeq = self::getNextSequence($pdo, $schoolId, $currentYear);

            if ($useCheckDigit) {
                // 6 digits sequence (000001 to 999999)
                $seqFormatted = str_pad((string) $nextSeq, 6, '0', STR_PAD_LEFT);
                $base11 = $yearPrefix . $branchCode . $seqFormatted; // Exactly 11 digits
                $checkDigit = self::calculateLuhn($base11);
                $psid = $base11 . $checkDigit; // Exactly 12 digits
            } else {
                // 7 digits sequence (0000001 to 9999999)
                $seqFormatted = str_pad((string) $nextSeq, 7, '0', STR_PAD_LEFT);
                $psid = $yearPrefix . $branchCode . $seqFormatted; // Exactly 12 digits
            }

            $existsStmt->execute([':psid' => $psid]);
            if ($existsStmt->fetchColumn() === false) {
                return $psid;
            }
        }

        throw new Exception("Unable to generate a unique PSID for school {$schoolId} after 1000 attempts.");
    }

    /**
     * Atomically obtain the next sequence number for a school and year.
     *
     * Uses an explicit row-locked transaction (SELECT ... FOR UPDATE) instead of
     * INSERT ... ON DUPLICATE KEY UPDATE + LAST_INSERT_ID() so that first-time
     * inserts for a (school, year) return 1 rather than the table's AUTO_INCREMENT id.
     *
     * @param PDO $pdo
     * @param int $schoolId
     * @param int $year
     * @return int
     * @throws Exception
     */
    private static function getNextSequence(PDO $pdo, int $schoolId, int $year): int
    {
        $ownTx = !$pdo->inTransaction();
        if ($ownTx) {
            $pdo->beginTransaction();
        }

        try {
            $initStmt = $pdo->prepare(
                "INSERT IGNORE INTO `voucher_counters` (`idschool`, `year`, `last_sequence`)
                 VALUES (:school, :year, 0)"
            );
            $initStmt->execute([
                ':school' => $schoolId,
                ':year'   => $year,
            ]);

            $lockStmt = $pdo->prepare(
                "SELECT `last_sequence`
                 FROM `voucher_counters`
                 WHERE `idschool` = :school AND `year` = :year
                 FOR UPDATE"
            );
            $lockStmt->execute([
                ':school' => $schoolId,
                ':year'   => $year,
            ]);
            $nextSeq = ((int) $lockStmt->fetchColumn()) + 1;

            $updateStmt = $pdo->prepare(
                "UPDATE `voucher_counters`
                 SET `last_sequence` = :seq
                 WHERE `idschool` = :school AND `year` = :year"
            );
            $updateStmt->execute([
                ':seq'    => $nextSeq,
                ':school' => $schoolId,
                ':year'   => $year,
            ]);

            if ($ownTx) {
                $pdo->commit();
            }

            return $nextSeq;
        } catch (\Throwable $e) {
            if ($ownTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Calculate Modulo-10 Luhn check digit for a numeric string.
     *
     * @param string $digits
     * @return int
     */
    public static function calculateLuhn(string $digits): int
    {
        $sum = 0;
        $len = strlen($digits);
        for ($i = 0; $i < $len; $i++) {
            $digit = (int) $digits[$len - 1 - $i];
            // Double every second digit from the right
            if ($i % 2 === 0) {
                $digit *= 2;
                if ($digit > 9) {
                    $digit -= 9;
                }
            }
            $sum += $digit;
        }

        $remainder = $sum % 10;
        return ($remainder === 0) ? 0 : (10 - $remainder);
    }

    /**
     * Validate whether a 12-digit PSID satisfies the Luhn check digit.
     *
     * @param string $psid
     * @return bool
     */
    public static function validateLuhn(string $psid): bool
    {
        $clean = self::sanitize($psid);
        if (strlen($clean) !== 12 || !ctype_digit($clean)) {
            return false;
        }

        $base11 = substr($clean, 0, 11);
        $expectedCheck = self::calculateLuhn($base11);
        $actualCheck = (int) substr($clean, 11, 1);

        return $expectedCheck === $actualCheck;
    }

    /**
     * Format a PSID for clean human readability on challan prints and UIs.
     * Formats 12 digits as 'XXXX XXXX XXXX' (4-4-4).
     * Returns legacy hyphenated vouchers untouched.
     *
     * @param string|null $psid
     * @return string
     */
    public static function formatForPrint(?string $psid): string
    {
        if ($psid === null || $psid === '') {
            return '';
        }

        $clean = self::sanitize($psid);
        if (strlen($clean) === 12 && ctype_digit($clean)) {
            // Group into 4-4-4 for readability: e.g. 2600 2000 0014
            return substr($clean, 0, 4) . ' ' . substr($clean, 4, 4) . ' ' . substr($clean, 8, 4);
        }

        // Return legacy string as-is
        return $psid;
    }

    /**
     * Sanitize input PSID / voucher number by trimming and stripping whitespace/hyphens.
     *
     * @param string|null $input
     * @return string
     */
    public static function sanitize(?string $input): string
    {
        if ($input === null) {
            return '';
        }
        return trim(str_replace([' ', '-', '/'], '', $input));
    }

    /**
     * Calculate the due date based on configurable duration.
     *
     * @param string|null $issueDate
     * @param string $format
     * @return string
     */
    public static function getDueDate(?string $issueDate = null, string $format = 'd-m-Y'): string
    {
        $config = self::getConfig();
        $days = (int) ($config['due_date_days'] ?? 4);

        $baseTime = $issueDate ? strtotime($issueDate) : time();
        return date($format, strtotime("+{$days} days", $baseTime));
    }

    /**
     * Check if a voucher is expired based on its creation date and configuration.
     *
     * @param string $createdDate
     * @return bool
     */
    public static function isExpired(string $createdDate): bool
    {
        $config = self::getConfig();
        if (!($config['enforce_expiry'] ?? false)) {
            return false;
        }

        $days = (int) ($config['due_date_days'] ?? 4);
        $dueTimestamp = strtotime("+{$days} days 23:59:59", strtotime($createdDate));
        return time() > $dueTimestamp;
    }
}
