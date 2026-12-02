<?php
// backend/api/audit_log.php
// Audit Log inquiry and entry endpoint

require_once __DIR__ . '/../config/database.php';

$pdo = getDBConnection();
$method = $_SERVER['REQUEST_METHOD'];

try {
    switch ($method) {
        case 'GET':
            $action = $_GET['action'] ?? null;
            $table = $_GET['table_affected'] ?? $_GET['table'] ?? null;
            $search = trim($_GET['search'] ?? '');
            $limit = isset($_GET['limit']) ? min((int)$_GET['limit'], 200) : 100;

            $where = [];
            $params = [];
            if ($action) {
                $where[] = "l.action = :action";
                $params[':action'] = $action;
            }
            if ($table) {
                $where[] = "l.table_affected = :table";
                $params[':table'] = $table;
            }
            if ($search !== '') {
                $where[] = "(l.details LIKE :search OR u.username LIKE :search OR u.full_name LIKE :search)";
                $params[':search'] = "%{$search}%";
            }
            $whereClause = count($where) ? "WHERE " . implode(" AND ", $where) : "";

            $sql = "
                SELECT l.*, u.username, u.full_name, u.role
                FROM audit_log l
                LEFT JOIN users u ON l.user_id = u.user_id
                {$whereClause}
                ORDER BY l.action_time DESC, l.log_id DESC
                LIMIT {$limit}
            ";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $logs = $stmt->fetchAll();

            sendJsonResponse(true, "Audit log entries retrieved.", $logs);
            break;

        case 'POST':
            $input = getJsonInput();
            $userId = !empty($input['user_id']) ? (int)$input['user_id'] : null;
            $action = trim($input['action'] ?? 'CUSTOM');
            $table = trim($input['table_affected'] ?? 'system');
            $recordId = isset($input['record_id']) ? (string)$input['record_id'] : null;
            $details = trim($input['details'] ?? '');

            logAudit($pdo, $userId, $action, $table, $recordId, $details);

            sendJsonResponse(true, "Audit entry recorded.", null, 201);
            break;

        default:
            sendJsonResponse(false, "Method not allowed.", null, 405);
    }
} catch (PDOException $e) {
    sendJsonResponse(false, "Database error: " . $e->getMessage(), null, 500);
}
