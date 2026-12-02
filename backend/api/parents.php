<?php
// backend/api/parents.php
// Applicant Parents management endpoint

require_once __DIR__ . '/../config/database.php';

$pdo = getDBConnection();
$method = $_SERVER['REQUEST_METHOD'];
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;
$actorId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : null;

try {
    switch ($method) {
        case 'GET':
            if ($id) {
                $stmt = $pdo->prepare("SELECT * FROM applicant_parents WHERE parent_id = :id");
                $stmt->execute([':id' => $id]);
                $parent = $stmt->fetch();
                if (!$parent) {
                    sendJsonResponse(false, "Parent record not found.", null, 404);
                }
                sendJsonResponse(true, "Parent retrieved.", $parent);
            } else {
                $applicantId = isset($_GET['applicant_id']) ? (int)$_GET['applicant_id'] : null;
                if ($applicantId) {
                    $stmt = $pdo->prepare("SELECT * FROM applicant_parents WHERE applicant_id = :aid ORDER BY parent_id ASC");
                    $stmt->execute([':aid' => $applicantId]);
                } else {
                    $stmt = $pdo->query("SELECT p.*, a.first_name, a.last_name, a.application_no FROM applicant_parents p JOIN applicants a ON p.applicant_id = a.applicant_id ORDER BY p.created_at DESC");
                }
                $parents = $stmt->fetchAll();
                sendJsonResponse(true, "Parents retrieved.", $parents);
            }
            break;

        case 'POST':
            $input = getJsonInput();
            $applicant_id = (int)($input['applicant_id'] ?? 0);
            $full_name = trim($input['full_name'] ?? '');
            $relationship = trim($input['relationship'] ?? 'Father');
            $phone = trim($input['phone'] ?? '');
            $email = trim($input['email'] ?? '');
            $occupation = trim($input['occupation'] ?? '');
            $userId = (int)($input['user_id'] ?? $actorId);

            if (!$applicant_id || !$full_name || !$phone) {
                sendJsonResponse(false, "Applicant ID, full name, and phone number are required.", null, 400);
            }

            $allowed = ['Father', 'Mother', 'Guardian', 'Sponsor'];
            if (!in_array($relationship, $allowed)) {
                $relationship = 'Guardian';
            }

            $stmt = $pdo->prepare("
                INSERT INTO applicant_parents (applicant_id, full_name, relationship, phone, email, occupation)
                VALUES (:aid, :fn, :rel, :ph, :em, :occ)
            ");
            $stmt->execute([
                ':aid' => $applicant_id,
                ':fn' => $full_name,
                ':rel' => $relationship,
                ':ph' => $phone,
                ':em' => $email ?: null,
                ':occ' => $occupation ?: null
            ]);
            $newId = $pdo->lastInsertId();

            logAudit($pdo, $userId, 'INSERT', 'applicant_parents', $newId, "Added parent {$full_name} ({$relationship}) for applicant {$applicant_id}");

            sendJsonResponse(true, "Parent record created successfully.", ["parent_id" => (int)$newId], 201);
            break;

        case 'PUT':
            if (!$id) {
                sendJsonResponse(false, "Parent ID is required for update.", null, 400);
            }
            $input = getJsonInput();
            $full_name = trim($input['full_name'] ?? '');
            $relationship = trim($input['relationship'] ?? 'Father');
            $phone = trim($input['phone'] ?? '');
            $email = trim($input['email'] ?? '');
            $occupation = trim($input['occupation'] ?? '');
            $userId = (int)($input['user_id'] ?? $actorId);

            if (!$full_name || !$phone) {
                sendJsonResponse(false, "Full name and phone number are required.", null, 400);
            }

            $stmt = $pdo->prepare("
                UPDATE applicant_parents
                SET full_name = :fn, relationship = :rel, phone = :ph, email = :em, occupation = :occ, updated_at = NOW()
                WHERE parent_id = :id
            ");
            $stmt->execute([
                ':fn' => $full_name,
                ':rel' => $relationship,
                ':ph' => $phone,
                ':em' => $email ?: null,
                ':occ' => $occupation ?: null,
                ':id' => $id
            ]);

            logAudit($pdo, $userId, 'UPDATE', 'applicant_parents', $id, "Updated parent {$full_name}");

            sendJsonResponse(true, "Parent record updated successfully.", ["parent_id" => $id]);
            break;

        case 'DELETE':
            if (!$id) {
                sendJsonResponse(false, "Parent ID is required for deletion.", null, 400);
            }
            $input = getJsonInput();
            $userId = (int)($input['user_id'] ?? $actorId);

            $stmt = $pdo->prepare("DELETE FROM applicant_parents WHERE parent_id = :id");
            $stmt->execute([':id' => $id]);

            logAudit($pdo, $userId, 'DELETE', 'applicant_parents', $id, "Deleted parent ID {$id}");

            sendJsonResponse(true, "Parent record deleted successfully.");
            break;

        default:
            sendJsonResponse(false, "Method not allowed.", null, 405);
    }
} catch (PDOException $e) {
    sendJsonResponse(false, "Database error: " . $e->getMessage(), null, 500);
}
