<?php
// backend/api/vacancies.php
// Intake Vacancies management endpoint

require_once __DIR__ . '/../config/database.php';

$pdo = getDBConnection();
$method = $_SERVER['REQUEST_METHOD'];
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;
$actorId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : null;

try {
    switch ($method) {
        case 'GET':
            $intakeId = isset($_GET['intake_id']) ? (int)$_GET['intake_id'] : null;
            $classId = isset($_GET['class_id']) ? (int)$_GET['class_id'] : null;

            if ($id) {
                $stmt = $pdo->prepare("
                    SELECT v.*, c.class_name, c.stream, c.school_level, i.intake_name,
                           (v.places_available - v.places_filled) AS places_remaining
                    FROM intake_vacancies v
                    JOIN classes c ON v.class_id = c.class_id
                    JOIN intakes i ON v.intake_id = i.intake_id
                    WHERE v.vacancy_id = :id
                ");
                $stmt->execute([':id' => $id]);
                $vac = $stmt->fetch();
                if (!$vac) {
                    sendJsonResponse(false, "Vacancy record not found.", null, 404);
                }
                sendJsonResponse(true, "Vacancy retrieved.", $vac);
            } else {
                $where = [];
                $params = [];
                if ($intakeId) {
                    $where[] = "v.intake_id = :intake";
                    $params[':intake'] = $intakeId;
                }
                if ($classId) {
                    $where[] = "v.class_id = :class";
                    $params[':class'] = $classId;
                }
                $whereClause = count($where) ? "WHERE " . implode(" AND ", $where) : "";

                $stmt = $pdo->prepare("
                    SELECT v.*, c.class_name, c.stream, c.school_level, i.intake_name,
                           (v.places_available - v.places_filled) AS places_remaining
                    FROM intake_vacancies v
                    JOIN classes c ON v.class_id = c.class_id
                    JOIN intakes i ON v.intake_id = i.intake_id
                    {$whereClause}
                    ORDER BY c.school_level ASC, c.class_name ASC
                ");
                $stmt->execute($params);
                $vacancies = $stmt->fetchAll();
                sendJsonResponse(true, "Vacancies retrieved.", $vacancies);
            }
            break;

        case 'POST':
            $input = getJsonInput();
            $intake_id = (int)($input['intake_id'] ?? 0);
            $class_id = (int)($input['class_id'] ?? 0);
            $places_available = (int)($input['places_available'] ?? 0);
            $places_filled = (int)($input['places_filled'] ?? 0);
            $userId = (int)($input['user_id'] ?? $actorId);

            if (!$intake_id || !$class_id || $places_available <= 0) {
                sendJsonResponse(false, "Intake, Class, and positive places available are required.", null, 400);
            }

            // Check if existing record exists for this intake and class
            $chk = $pdo->prepare("SELECT vacancy_id FROM intake_vacancies WHERE intake_id = :i AND class_id = :c");
            $chk->execute([':i' => $intake_id, ':c' => $class_id]);
            if ($existing = $chk->fetch()) {
                // Update instead
                $upd = $pdo->prepare("UPDATE intake_vacancies SET places_available = :p, updated_at = NOW() WHERE vacancy_id = :v");
                $upd->execute([':p' => $places_available, ':v' => $existing['vacancy_id']]);
                sendJsonResponse(true, "Vacancy places updated.", ["vacancy_id" => (int)$existing['vacancy_id']]);
            }

            $stmt = $pdo->prepare("
                INSERT INTO intake_vacancies (intake_id, class_id, places_available, places_filled)
                VALUES (:i, :c, :pa, :pf)
            ");
            $stmt->execute([
                ':i' => $intake_id,
                ':c' => $class_id,
                ':pa' => $places_available,
                ':pf' => $places_filled
            ]);
            $newId = $pdo->lastInsertId();

            logAudit($pdo, $userId, 'INSERT', 'intake_vacancies', $newId, "Added vacancy for intake {$intake_id}, class {$class_id}: {$places_available} places");

            sendJsonResponse(true, "Vacancy created successfully.", ["vacancy_id" => (int)$newId], 201);
            break;

        case 'PUT':
            if (!$id) {
                sendJsonResponse(false, "Vacancy ID required for update.", null, 400);
            }
            $input = getJsonInput();
            $places_available = isset($input['places_available']) ? (int)$input['places_available'] : null;
            $userId = (int)($input['user_id'] ?? $actorId);

            if ($places_available === null || $places_available < 0) {
                sendJsonResponse(false, "Valid places available number required.", null, 400);
            }

            $stmt = $pdo->prepare("
                UPDATE intake_vacancies
                SET places_available = :pa, updated_at = NOW()
                WHERE vacancy_id = :id
            ");
            $stmt->execute([':pa' => $places_available, ':id' => $id]);

            logAudit($pdo, $userId, 'UPDATE', 'intake_vacancies', $id, "Updated vacancy ID {$id} places to {$places_available}");

            sendJsonResponse(true, "Vacancy updated successfully.", ["vacancy_id" => $id]);
            break;

        default:
            sendJsonResponse(false, "Method not allowed.", null, 405);
    }
} catch (PDOException $e) {
    sendJsonResponse(false, "Database error: " . $e->getMessage(), null, 500);
}
