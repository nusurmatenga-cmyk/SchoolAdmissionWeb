<?php
// backend/api/waiting_list.php
// Waiting List management endpoint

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
                    SELECT w.*, a.first_name, a.last_name, a.application_no, c.class_name, c.school_level
                    FROM waiting_list w
                    JOIN applicants a ON w.applicant_id = a.applicant_id
                    JOIN classes c ON w.class_id = c.class_id
                    WHERE w.waiting_id = :id
                ");
                $stmt->execute([':id' => $id]);
                $item = $stmt->fetch();
                if (!$item) {
                    sendJsonResponse(false, "Waiting list entry not found.", null, 404);
                }
                sendJsonResponse(true, "Waiting list entry retrieved.", $item);
            } else {
                $classId = isset($_GET['class_id']) ? (int)$_GET['class_id'] : null;
                $applicantId = isset($_GET['applicant_id']) ? (int)$_GET['applicant_id'] : null;

                $where = [];
                $params = [];
                if ($classId) {
                    $where[] = "w.class_id = :class";
                    $params[':class'] = $classId;
                }
                if ($applicantId) {
                    $where[] = "w.applicant_id = :aid";
                    $params[':aid'] = $applicantId;
                }
                $whereClause = count($where) ? "WHERE " . implode(" AND ", $where) : "";

                $sql = "
                    SELECT w.*, a.first_name, a.last_name, a.application_no, a.gender,
                           c.class_name, c.school_level, c.stream
                    FROM waiting_list w
                    JOIN applicants a ON w.applicant_id = a.applicant_id
                    JOIN classes c ON w.class_id = c.class_id
                    {$whereClause}
                    ORDER BY c.class_name ASC, w.position ASC
                ";
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
                $list = $stmt->fetchAll();
                sendJsonResponse(true, "Waiting list retrieved.", $list);
            }
            break;

        case 'POST':
            $input = getJsonInput();
            $applicant_id = (int)($input['applicant_id'] ?? 0);
            $class_id = (int)($input['class_id'] ?? 0);
            $date_added = trim($input['date_added'] ?? date('Y-m-d'));
            $userId = (int)($input['user_id'] ?? $actorId);

            if (!$applicant_id) {
                sendJsonResponse(false, "Applicant ID is required.", null, 400);
            }

            // If class_id not provided, get from applicant's applied class
            if (!$class_id) {
                $appClassStmt = $pdo->prepare("SELECT class_applied_id FROM applicants WHERE applicant_id = :aid");
                $appClassStmt->execute([':aid' => $applicant_id]);
                $class_id = (int)$appClassStmt->fetchColumn();
            }

            if (!$class_id) {
                sendJsonResponse(false, "Class ID is required.", null, 400);
            }

            // Check if already on waiting list
            $chk = $pdo->prepare("SELECT waiting_id, position FROM waiting_list WHERE applicant_id = :aid AND class_id = :cid");
            $chk->execute([':aid' => $applicant_id, ':cid' => $class_id]);
            if ($existing = $chk->fetch()) {
                sendJsonResponse(false, "Applicant is already on the waiting list at position {$existing['position']}.", null, 409);
            }

            // Calculate next position
            $posStmt = $pdo->prepare("SELECT COALESCE(MAX(position), 0) + 1 FROM waiting_list WHERE class_id = :cid");
            $posStmt->execute([':cid' => $class_id]);
            $position = !empty($input['position']) ? (int)$input['position'] : (int)$posStmt->fetchColumn();

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                INSERT INTO waiting_list (applicant_id, class_id, position, date_added)
                VALUES (:aid, :cid, :pos, :dadded)
            ");
            $stmt->execute([
                ':aid' => $applicant_id,
                ':cid' => $class_id,
                ':pos' => $position,
                ':dadded' => $date_added
            ]);
            $newId = $pdo->lastInsertId();

            // Update applicant status to 'Waitlisted'
            $updApp = $pdo->prepare("UPDATE applicants SET status = 'Waitlisted', updated_at = NOW() WHERE applicant_id = :aid");
            $updApp->execute([':aid' => $applicant_id]);

            logAudit($pdo, $userId, 'INSERT', 'waiting_list', $newId, "Placed applicant {$applicant_id} on waiting list (Class {$class_id}, Pos {$position})");

            $pdo->commit();

            sendJsonResponse(true, "Applicant added to waiting list successfully.", [
                "waiting_id" => (int)$newId,
                "position" => $position
            ], 201);
            break;

        case 'PUT':
            if (!$id) {
                sendJsonResponse(false, "Waiting list ID is required for update.", null, 400);
            }
            $input = getJsonInput();
            $position = isset($input['position']) ? (int)$input['position'] : null;
            $class_id = isset($input['class_id']) ? (int)$input['class_id'] : null;
            $userId = (int)($input['user_id'] ?? $actorId);

            $stmt = $pdo->prepare("
                UPDATE waiting_list
                SET position = COALESCE(:pos, position),
                    class_id = COALESCE(:cid, class_id),
                    updated_at = NOW()
                WHERE waiting_id = :id
            ");
            $stmt->execute([
                ':pos' => $position,
                ':cid' => $class_id,
                ':id' => $id
            ]);

            logAudit($pdo, $userId, 'UPDATE', 'waiting_list', $id, "Updated waiting list entry ID {$id}");

            sendJsonResponse(true, "Waiting list entry updated.", ["waiting_id" => $id]);
            break;

        case 'DELETE':
            if (!$id) {
                sendJsonResponse(false, "Waiting list ID required for deletion.", null, 400);
            }
            $input = getJsonInput();
            $userId = (int)($input['user_id'] ?? $actorId);

            // Fetch applicant_id to revert status if appropriate
            $chk = $pdo->prepare("SELECT applicant_id FROM waiting_list WHERE waiting_id = :id");
            $chk->execute([':id' => $id]);
            $aid = $chk->fetchColumn();

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("DELETE FROM waiting_list WHERE waiting_id = :id");
            $stmt->execute([':id' => $id]);

            if ($aid) {
                // Check if applicant is still enrolled or offered
                $statChk = $pdo->prepare("SELECT status FROM applicants WHERE applicant_id = :aid");
                $statChk->execute([':aid' => $aid]);
                if ($statChk->fetchColumn() === 'Waitlisted') {
                    $upd = $pdo->prepare("UPDATE applicants SET status = 'Submitted', updated_at = NOW() WHERE applicant_id = :aid");
                    $upd->execute([':aid' => $aid]);
                }
            }

            logAudit($pdo, $userId, 'DELETE', 'waiting_list', $id, "Removed waiting list entry ID {$id}");

            $pdo->commit();

            sendJsonResponse(true, "Removed from waiting list successfully.");
            break;

        default:
            sendJsonResponse(false, "Method not allowed.", null, 405);
    }
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendJsonResponse(false, "Database error: " . $e->getMessage(), null, 500);
}
