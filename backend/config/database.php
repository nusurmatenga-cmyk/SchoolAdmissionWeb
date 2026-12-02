<?php
// backend/config/database.php
// Database configuration and helper functions for AEMS

// CORS headers for React Native / Expo Go / Web testing
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");
header("Content-Type: application/json; charset=UTF-8");

// Handle OPTIONS preflight request immediately
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(200);
    exit();
}

$db_host = '127.0.0.1'; // localhost
$db_name = 'school_admission_db';
$db_user = 'root';
$db_pass = '';
$db_port = '3306';

function getDBConnection() {
    global $db_host, $db_name, $db_user, $db_pass, $db_port;
    try {
        $dsn = "mysql:host={$db_host};port={$db_port};dbname={$db_name};charset=utf8mb4";
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        return new PDO($dsn, $db_user, $db_pass, $options);
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode([
            "success" => false,
            "message" => "Database connection failed. Ensure MySQL is running in XAMPP."
        ]);
        exit();
    }
}

function sendJsonResponse($success, $message, $data = null, $statusCode = 200) {
    http_response_code($statusCode);
    $response = [
        "success" => (bool)$success,
        "message" => (string)$message
    ];
    if ($data !== null) {
        $response["data"] = $data;
    }
    echo json_encode($response);
    exit();
}

function getJsonInput() {
    $raw = file_get_contents('php://input');
    if (empty($raw)) {
        return $_POST;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? array_merge($_POST, $decoded) : $_POST;
}

function logAudit($pdo, $userId, $action, $tableAffected, $recordId = null, $details = null) {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO audit_log (user_id, action, table_affected, record_id, details, action_time)
            VALUES (:user_id, :action, :table_affected, :record_id, :details, NOW())
        ");
        $stmt->execute([
            ':user_id' => $userId ? (int)$userId : null,
            ':action' => substr($action, 0, 30),
            ':table_affected' => substr($tableAffected, 0, 60),
            ':record_id' => $recordId !== null ? (string)$recordId : null,
            ':details' => is_array($details) ? json_encode($details) : (string)$details
        ]);
    } catch (Exception $e) {
        // Silently continue or error log without blocking main transaction
        error_log("Audit log error: " . $e->getMessage());
    }
}
