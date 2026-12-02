<?php
// backend/api/classes.php
// Classes management endpoint

require_once __DIR__ . '/../config/database.php';

$pdo = getDBConnection();
$method = $_SERVER['REQUEST_METHOD'];
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;
$actorId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : null;

try {
    switch ($method) {
        case 'GET':
            if ($id) {
                $stmt = $pdo->prepare("SELECT * FROM classes WHERE class_id = :id");
                $stmt->execute([':id' => $id]);
                $class = $stmt->fetch();
                if (!$class) {
                    sendJsonResponse(false, "Class not found.", null, 404);
                }
                sendJsonResponse(true, "Class retrieved.", $class);
            } else {
                $level = $_GET['school_level'] ?? null;
                if ($level) {
                    $stmt = $pdo->prepare("SELECT * FROM classes WHERE school_level = :level ORDER BY class_name ASC");
                    $stmt->execute([':level' => $level]);
                } else {
                    $stmt = $pdo->query("SELECT * FROM classes ORDER BY school_level ASC, class_name ASC");
                }
                $classes = $stmt->fetchAll();
                sendJsonResponse(true, "Classes retrieved.", $classes);
            }
            break;

        case 'POST':
            $input = getJsonInput();
            $class_name = trim($input['class_name'] ?? '');
            $stream = trim($input['stream'] ?? '');
            $school_level = trim($input['school_level'] ?? '');
            $class_teacher = trim($input['class_teacher'] ?? '');
            $capacity = !empty($input['capacity']) ? (int)$input['capacity'] : null;
            $userId = (int)($input['user_id'] ?? $actorId);

            if (!$class_name || !$school_level) {
                sendJsonResponse(false, "Class name and school level are required.", null, 400);
            }

            $stmt = $pdo->prepare("
                INSERT INTO classes (class_name, stream, school_level, class_teacher, capacity)
                VALUES (:cn, :str, :sl, :ct, :cap)
            ");
            $stmt->execute([
                ':cn' => $class_name,
                ':str' => $stream ?: null,
                ':sl' => $school_level,
                ':ct' => $class_teacher ?: null,
                ':cap' => $capacity
            ]);
            $newId = $pdo->lastInsertId();

            logAudit($pdo, $userId, 'INSERT', 'classes', $newId, "Created class {$class_name} ({$school_level})");

            sendJsonResponse(true, "Class created successfully.", ["class_id" => (int)$newId], 201);
            break;

        case 'PUT':
            if (!$id) {
                sendJsonResponse(false, "Class ID is required for update.", null, 400);
            }
            $input = getJsonInput();
            $class_name = trim($input['class_name'] ?? '');
            $stream = trim($input['stream'] ?? '');
            $school_level = trim($input['school_level'] ?? '');
            $class_teacher = trim($input['class_teacher'] ?? '');
            $capacity = !empty($input['capacity']) ? (int)$input['capacity'] : null;
            $userId = (int)($input['user_id'] ?? $actorId);

            if (!$class_name || !$school_level) {
                sendJsonResponse(false, "Class name and school level are required.", null, 400);
            }

            $stmt = $pdo->prepare("
                UPDATE classes
                SET class_name = :cn, stream = :str, school_level = :sl, class_teacher = :ct, capacity = :cap, updated_at = NOW()
                WHERE class_id = :id
            ");
            $stmt->execute([
                ':cn' => $class_name,
                ':str' => $stream ?: null,
                ':sl' => $school_level,
                ':ct' => $class_teacher ?: null,
                ':cap' => $capacity,
                ':id' => $id
            ]);

            logAudit($pdo, $userId, 'UPDATE', 'classes', $id, "Updated class {$class_name}");

            sendJsonResponse(true, "Class updated successfully.", ["class_id" => $id]);
            break;

        case 'DELETE':
            if (!$id) {
                sendJsonResponse(false, "Class ID is required for deletion.", null, 400);
            }
            $input = getJsonInput();
            $userId = (int)($input['user_id'] ?? $actorId);

            $stmt = $pdo->prepare("DELETE FROM classes WHERE class_id = :id");
            $stmt->execute([':id' => $id]);

            logAudit($pdo, $userId, 'DELETE', 'classes', $id, "Deleted class ID {$id}");

            sendJsonResponse(true, "Class deleted successfully.");
            break;

        default:
            sendJsonResponse(false, "Method not allowed.", null, 405);
    }
} catch (PDOException $e) {
    sendJsonResponse(false, "Database error: " . $e->getMessage(), null, 500);
}
