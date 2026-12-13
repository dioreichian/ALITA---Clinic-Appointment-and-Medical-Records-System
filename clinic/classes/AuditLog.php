<?php
declare(strict_types=1); 

class AuditLog
{
    public static function record(
        ?int $userId,
        string $action,
        ?string $recordType = null,
        ?int $recordId = null,
        ?string $details = null
    ): void {
        try {
            $db = Database::getInstance();
            $ip = $_SERVER['REMOTE_ADDR'] ?? null;
            $safeDetails = $details !== null ? mb_substr($details, 0, 500) : null;
            $db->insert(
                'INSERT INTO audit_log (user_id, action, record_type, record_id, details, ip_address)
                 VALUES (?, ?, ?, ?, ?, ?)',
                [$userId, $action, $recordType, $recordId, $safeDetails, $ip]
            );
        } catch (Throwable $e) {
            // Do not break user transaction if logging fails unexpectedly
            error_log('AuditLog error: ' . $e->getMessage());
        }
    }

    public static function findByFilter(string $search = '', string $action = '', string $date = '', int $limit = 150): array
    {
        $db = Database::getInstance();
        $sql = 'SELECT a.*, u.username, u.role, COALESCE(u.display_name, CONCAT("Dr. ", d.first_name, " ", d.last_name), u.username, "System/Unknown") AS actor_name
                FROM audit_log a
                LEFT JOIN users u ON u.user_id = a.user_id
                LEFT JOIN doctors d ON d.doctor_id = u.doctor_id
                WHERE 1=1';
        $params = [];

        if (trim($search) !== '') {
            $like = '%' . trim($search) . '%';
            $sql .= ' AND (a.details LIKE ? OR u.username LIKE ? OR a.action LIKE ? OR a.ip_address LIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        if (trim($action) !== '') {
            $sql .= ' AND a.action = ?';
            $params[] = trim($action);
        }

        if (trim($date) !== '') {
            $sql .= ' AND DATE(a.created_at) = ?';
            $params[] = trim($date);
        }

        $sql .= ' ORDER BY a.log_id DESC LIMIT ' . max(1, min(500, $limit));
        return $db->fetchAll($sql, $params);
    }

    public static function getDistinctActions(): array
    {
        $db = Database::getInstance();
        $rows = $db->fetchAll('SELECT DISTINCT action FROM audit_log ORDER BY action ASC');
        return array_column($rows, 'action');
    }
}
