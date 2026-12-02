<?php
// backend/api/terms.php
// Terms management endpoint

require_once __DIR__ . '/../config/database.php';

$pdo = getDBConnection();
$method = $_SERVER['REQUEST_METHOD'];
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;
$actorId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : null;

try {
    switch ($method) {
        case 'GET':
            if ($id) {
                $stmt = $pdo->prepare("SELECT * FROM terms WHERE term_id = :id");
                $stmt->execute([':id' => $id]);
                $term = $stmt->fetch();
                if (!$term) {
                    sendJsonResponse(false, "Term not found.", null, 404);
                }
                sendJsonResponse(true, "Term retrieved.", $term);
            } else if (isset($_GET['current']) && $_GET['current'] == '1') {
                $stmt = $pdo->query("SELECT * FROM terms WHERE is_current = 1 LIMIT 1");
                $term = $stmt->fetch();
                sendJsonResponse(true, "Current term retrieved.", $term);
            } else {
                $stmt = $pdo->query("SELECT * FROM terms ORDER BY start_date DESC");
                $terms = $stmt->fetchAll();
                sendJsonResponse(true, "Terms retrieved.", $terms);
            }
            break;

        case 'POST':
            $input = getJsonInput();
            $academic_year = trim($input['academic_year'] ?? '');
            $term_name = trim($input['term_name'] ?? '');
            $start_date = trim($input['start_date'] ?? '');
            $end_date = trim($input['end_date'] ?? '');
            $is_current = !empty($input['is_current']) ? 1 : 0;
            $userId = (int)($input['user_id'] ?? $actorId);

            if (!$academic_year || !$term_name || !$start_date || !$end_date) {
                sendJsonResponse(false, "Academic year, term name, start date, and end date are required.", null, 400);
            }

            if ($is_current) {
                $pdo->exec("UPDATE terms SET is_current = 0");
            }

            $stmt = $pdo->prepare("
                INSERT INTO terms (academic_year, term_name, start_date, end_date, is_current)
                VALUES (:ay, :tn, :sd, :ed, :ic)
            ");
            $stmt->execute([
                ':ay' => $academic_year,
                ':tn' => $term_name,
                ':sd' => $start_date,
                ':ed' => $end_date,
                ':ic' => $is_current
            ]);
            $newId = $pdo->lastInsertId();

            logAudit($pdo, $userId, 'INSERT', 'terms', $newId, "Created term {$academic_year} {$term_name}");

            sendJsonResponse(true, "Term created successfully.", ["term_id" => (int)$newId], 201);
            break;

        case 'PUT':
            if (!$id) {
                sendJsonResponse(false, "Term ID is required for update.", null, 400);
            }
            $input = getJsonInput();
            $academic_year = trim($input['academic_year'] ?? '');
            $term_name = trim($input['term_name'] ?? '');
            $start_date = trim($input['start_date'] ?? '');
            $end_date = trim($input['end_date'] ?? '');
            $is_current = isset($input['is_current']) ? (int)$input['is_current'] : null;
            $userId = (int)($input['user_id'] ?? $actorId);

            if (!$academic_year || !$term_name || !$start_date || !$end_date) {
                sendJsonResponse(false, "Academic year, term name, start date, and end date are required.", null, 400);
            }

            if ($is_current === 1) {
                $pdo->exec("UPDATE terms SET is_current = 0");
            }

            $stmt = $pdo->prepare("
                UPDATE terms
                SET academic_year = :ay, term_name = :tn, start_date = :sd, end_date = :ed, is_current = :ic, updated_at = NOW()
                WHERE term_id = :id
            ");
            $stmt->execute([
                ':ay' => $academic_year,
                ':tn' => $term_name,
                ':sd' => $start_date,
                ':ed' => $end_date,
                ':ic' => $is_current !== null ? $is_current : 0,
                ':id' => $id
            ]);

            logAudit($pdo, $userId, 'UPDATE', 'terms', $id, "Updated term {$academic_year} {$term_name}");

            sendJsonResponse(true, "Term updated successfully.", ["term_id" => $id]);
            break;

        case 'DELETE':
            if (!$id) {
                sendJsonResponse(false, "Term ID is required for deletion.", null, 400);
            }
            $userId = (int)($input['user_id'] ?? $actorId);

            // Check if intakes reference this term
            $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM intakes WHERE term_id = :id");
            $checkStmt->execute([':id' => $id]);
            if ($checkStmt->fetchColumn() > 0) {
                sendJsonResponse(false, "Cannot delete term because it has associated intakes.", null, 409);
            }

            $stmt = $pdo->prepare("DELETE FROM terms WHERE term_id = :id");
            $stmt->execute([':id' => $id]);

            logAudit($pdo, $userId, 'DELETE', 'terms', $id, "Deleted term ID {$id}");

            sendJsonResponse(true, "Term deleted successfully.");
            break;

        default:
            sendJsonResponse(false, "Method not allowed.", null, 405);
    }
} catch (PDOException $e) {
    sendJsonResponse(false, "Database error: " . $e->getMessage(), null, 500);
}
