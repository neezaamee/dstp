<?php

namespace App\Models;

use App\Database;
use PDO;

class AuditLog
{
    /**
     * Get the latest audit logs with user and staff information.
     *
     * @param int $limit
     * @return array
     */
    public static function latestWithUsers($limit = 500)
    {
        $sql = "SELECT a.*, u.username, s.fullname as staff_name 
                FROM audit_logs a 
                LEFT JOIN users u ON a.user_id = u.id 
                LEFT JOIN staff s ON u.idstaff = s.id 
                ORDER BY a.created_at DESC LIMIT :limit";
        
        try {
            $stmt = Database::pdo()->prepare($sql);
            $stmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_OBJ);
        } catch (\Throwable $e) {
            error_log("AuditLog Fetch Error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Create a new audit log entry.
     *
     * @param int $userId
     * @param string $action
     * @param string $table
     * @param string|int $targetId
     * @param string|array|null $details
     * @return bool
     */
    public static function log($userId, $action, $table, $targetId, $details = '')
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        if (is_array($details)) {
            $details = json_encode($details, JSON_UNESCAPED_UNICODE);
        }
        
        $sql = "INSERT INTO audit_logs (user_id, action, target_table, target_id, details, ip_address) 
                VALUES (:user_id, :action, :target_table, :target_id, :details, :ip_address)";
        
        try {
            $stmt = Database::pdo()->prepare($sql);
            return $stmt->execute([
                ':user_id'      => (int)$userId,
                ':action'       => (string)$action,
                ':target_table' => (string)$table,
                ':target_id'    => (string)$targetId,
                ':details'      => (string)$details,
                ':ip_address'   => (string)$ip,
            ]);
        } catch (\Throwable $e) {
            error_log("AuditLog Error: " . $e->getMessage());
            return false;
        }
    }
}
