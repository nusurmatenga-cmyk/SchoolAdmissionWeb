<?php
// backend/api/intakes.php
// Intakes management endpoint

require_once __DIR__ . '/../config/database.php';

$pdo = getDBConnection();
$method = $_SERVER['REQUEST_METHOD'];
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;
$actorId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : null;

try {
    switch ($method) {
        case 'GET':
            if ($id) {
                $stmt = $pdo->prepare("
                    SELECT i.*, t.academic_year, t.term_name
                    FROM intakes i
                    JOIN terms t ON i.term_id = t.term_id
                    WHERE i.intake_id = :id
                ");
                $stmt->execute([':id' => $id]);
                $intake = $stmt->fetch();
                if (!$intake) {
                    sendJsonResponse(false, "Intake not found.", null, 404);
                }
                sendJsonResponse(true, "Intake retrieved.", $intake);
            } else {
                $statusFilter = $_GET['status'] ?? null;
                $sql = "
                    SELECT i.*, t.academic_year, t.term_name,
                           (SELECT COUNT(*) FROM intake_vacancies iv WHERE iv.intake_id = i.intake_id) AS total_classes,
                           (SELECT COALESCE(SUM(iv.places_available), 0) FROM intake_vacancies iv WHERE iv.intake_id = i.intake_id) AS total_places,
                           (SELECT COALESCE(SUM(iv.places_filled), 0) FROM intake_vacancies iv WHERE iv.intake_id = i.intake_id) AS total_filled,
                           (SELECT COUNT(*) FROM applicants a WHERE a.intake_id = i.intake_id) AS total_applicants
                    FROM intakes i
                    JOIN terms t ON i.term_id = t.term_id
                ";
                if ($statusFilter) {
                    $sql .= " WHERE i.status = :status";
                }
                $sql .= " ORDER BY i.opening_date DESC";

                $stmt = $pdo->prepare($sql);
                if ($statusFilter) {
                    $stmt->execute([':status' => $statusFilter]);
                } else {
                    $stmt->execute();
                }
                $intakes = $stmt->fetchAll();
                sendJsonResponse(true, "Intakes retrieved.", $intakes);
            }
            break;

        case 'POST':
            $input = getJsonInput();
            $intake_name = trim($input['intake_name'] ?? '');
            $term_id = (int)($input['term_id'] ?? 0);
            $opening_date = trim($input['opening_date'] ?? '');
            $closing_date = trim($input['closing_date'] ?? '');
            $status = trim($input['status'] ?? 'Planned');
            $userId = (int)($input['user_id'] ?? $actorId);

            if (!$intake_name || !$term_id || !$opening_date || !$closing_date) {
                sendJsonResponse(false, "Intake name, term, opening date, and closing date are required.", null, 400);
            }

            $stmt = $pdo->prepare("
                INSERT INTO intakes (intake_name, term_id, opening_date, closing_date, status)
                VALUES (:name, :term, :open, :close, :status)
            ");
            $stmt->execute([
                ':name' => $intake_name,
                ':term' => $term_id,
                ':open' => $opening_date,
                ':close' => $closing_date,
                ':status' => $status
            ]);
            $newId = $pdo->lastInsertId();

            // Automatically create vacancy slots for all active classes if not existing
            $classesStmt = $pdo->query("SELECT class_id, capacity FROM classes");
            $classes = $classesStmt->fetchAll();
            $insVac = $pdo->prepare("INSERT INTO intake_vacancies (intake_id, class_id, places_available, places_filled) VALUES (:intake, :class, :places, 0)");
            foreach ($classes as $c) {
                $insVac->execute([
                    ':intake' => $newId,
                    ':class' => $c['class_id'],
                    ':places' => $c['capacity'] ?: 30
                ]);
            }

            logAudit($pdo, $userId, 'INSERT', 'intakes', $newId, "Created intake '{$intake_name}' with status '{$status}'");

            sendJsonResponse(true, "Intake created successfully with class vacancies.", ["intake_id" => (int)$newId], 201);
            break;

        case 'PUT':
            if (!$id) {
                sendJsonResponse(false, "Intake ID is required for update.", null, 400);
            }
            $input = getJsonInput();
            $intake_name = trim($input['intake_name'] ?? '');
            $term_id = (int)($input['term_id'] ?? 0);
            $opening_date = trim($input['opening_date'] ?? '');
            $closing_date = trim($input['closing_date'] ?? '');
            $status = trim($input['status'] ?? 'Planned');
            $userId = (int)($input['user_id'] ?? $actorId);

            if (!$intake_name || !$term_id || !$opening_date || !$closing_date) {
                sendJsonResponse(false, "Intake name, term, opening date, and closing date are required.", null, 400);
            }

            $stmt = $pdo->prepare("
                UPDATE intakes
                SET intake_name = :name, term_id = :term, opening_date = :open, closing_date = :close, status = :status, updated_at = NOW()
                WHERE intake_id = :id
            ");
            $stmt->execute([
                ':name' => $intake_name,
                ':term' => $term_id,
                ':open' => $opening_date,
                ':close' => $closing_date,
                ':status' => $status,
                ':id' => $id
            ]);

            logAudit($pdo, $userId, 'UPDATE', 'intakes', $id, "Updated intake '{$intake_name}' status to '{$status}'");

            sendJsonResponse(true, "Intake updated successfully.", ["intake_id" => $id]);
            break;

        case 'DELETE':
            if (!$id) {
                sendJsonResponse(false, "Intake ID is required for deletion.", null, 400);
            }
            $input = getJsonInput();
            $userId = (int)($input['user_id'] ?? $actorId);

            // Check if applicants reference this intake
            $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM applicants WHERE intake_id = :id");
            $checkStmt->execute([':id' => $id]);
            if ($checkStmt->fetchColumn() > 0) {
                sendJsonResponse(false, "Cannot delete intake with existing applicant records.", null, 409);
            }

            $stmt = $pdo->prepare("DELETE FROM intakes WHERE intake_id = :id");
            $stmt->execute([':id' => $id]);

            logAudit($pdo, $userId, 'DELETE', 'intakes', $id, "Deleted intake ID {$id}");

            sendJsonResponse(true, "Intake deleted successfully.");
            break;

        default:
            sendJsonResponse(false, "Method not allowed.", null, 405);
    }
} catch (PDOException $e) {
    sendJsonResponse(false, "Database error: " . $e->getMessage(), null, 500);
}
