<?php
// backend/api/documents.php
// Application Documents management endpoint

require_once __DIR__ . '/../config/database.php';

$pdo = getDBConnection();
$method = $_SERVER['REQUEST_METHOD'];
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;
$actorId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : null;

$uploadDir = __DIR__ . '/../uploads/';
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0777, true);
}

try {
    switch ($method) {
        case 'GET':
            if ($id) {
                $stmt = $pdo->prepare("SELECT * FROM application_documents WHERE document_id = :id");
                $stmt->execute([':id' => $id]);
                $doc = $stmt->fetch();
                if (!$doc) {
                    sendJsonResponse(false, "Document not found.", null, 404);
                }
                sendJsonResponse(true, "Document retrieved.", $doc);
            } else {
                $applicantId = isset($_GET['applicant_id']) ? (int)$_GET['applicant_id'] : null;
                if ($applicantId) {
                    $stmt = $pdo->prepare("
                        SELECT d.*, a.first_name, a.last_name, a.application_no
                        FROM application_documents d
                        JOIN applicants a ON d.applicant_id = a.applicant_id
                        WHERE d.applicant_id = :aid
                        ORDER BY d.created_at DESC
                    ");
                    $stmt->execute([':aid' => $applicantId]);
                } else {
                    $stmt = $pdo->query("
                        SELECT d.*, a.first_name, a.last_name, a.application_no
                        FROM application_documents d
                        JOIN applicants a ON d.applicant_id = a.applicant_id
                        ORDER BY d.created_at DESC
                    ");
                }
                $docs = $stmt->fetchAll();
                sendJsonResponse(true, "Documents retrieved.", $docs);
            }
            break;

        case 'POST':
            $input = getJsonInput();
            $applicant_id = (int)($input['applicant_id'] ?? 0);
            $document_type = trim($input['document_type'] ?? 'Other');
            $file_path = trim($input['file_path'] ?? '');
            $is_verified = !empty($input['is_verified']) ? 1 : 0;
            $userId = (int)($input['user_id'] ?? $actorId);

            // Handle base64 upload if provided
            if (!empty($input['base64_data'])) {
                $filename = 'doc_' . time() . '_' . uniqid() . '.' . ($input['extension'] ?? 'jpg');
                $targetFile = $uploadDir . $filename;
                $decoded = base64_decode(preg_replace('#^data:image/\w+;base64,#i', '', $input['base64_data']));
                if ($decoded && file_put_contents($targetFile, $decoded)) {
                    $file_path = 'uploads/' . $filename;
                }
            }

            if (!$applicant_id || !$document_type) {
                sendJsonResponse(false, "Applicant ID and document type are required.", null, 400);
            }

            if (empty($file_path)) {
                $file_path = 'uploads/' . strtolower(str_replace(' ', '_', $document_type)) . '_' . $applicant_id . '.pdf';
            }

            $allowedTypes = ['Birth Certificate','Report Card','Passport Photo','Medical Report','Recommendation','Other'];
            if (!in_array($document_type, $allowedTypes)) {
                $document_type = 'Other';
            }

            $stmt = $pdo->prepare("
                INSERT INTO application_documents (applicant_id, document_type, file_path, is_verified)
                VALUES (:aid, :dt, :fp, :iv)
            ");
            $stmt->execute([
                ':aid' => $applicant_id,
                ':dt' => $document_type,
                ':fp' => $file_path,
                ':iv' => $is_verified
            ]);
            $newId = $pdo->lastInsertId();

            logAudit($pdo, $userId, 'INSERT', 'application_documents', $newId, "Added document '{$document_type}' for applicant {$applicant_id}");

            sendJsonResponse(true, "Document recorded successfully.", [
                "document_id" => (int)$newId,
                "file_path" => $file_path
            ], 201);
            break;

        case 'PUT':
            if (!$id) {
                sendJsonResponse(false, "Document ID is required for update.", null, 400);
            }
            $input = getJsonInput();
            $userId = (int)($input['user_id'] ?? $actorId);

            $curStmt = $pdo->prepare("SELECT * FROM application_documents WHERE document_id = :id");
            $curStmt->execute([':id' => $id]);
            $current = $curStmt->fetch();
            if (!$current) {
                sendJsonResponse(false, "Document not found.", null, 404);
            }

            $is_verified = isset($input['is_verified']) ? ((int)$input['is_verified'] ? 1 : 0) : $current['is_verified'];
            $document_type = trim($input['document_type'] ?? $current['document_type']);
            $file_path = trim($input['file_path'] ?? $current['file_path']);

            $stmt = $pdo->prepare("
                UPDATE application_documents
                SET is_verified = :iv, document_type = :dt, file_path = :fp, updated_at = NOW()
                WHERE document_id = :id
            ");
            $stmt->execute([
                ':iv' => $is_verified,
                ':dt' => $document_type,
                ':fp' => $file_path,
                ':id' => $id
            ]);

            logAudit($pdo, $userId, 'UPDATE', 'application_documents', $id, "Updated document ID {$id} (verified: {$is_verified})");

            sendJsonResponse(true, "Document updated successfully.", ["document_id" => $id]);
            break;

        case 'DELETE':
            if (!$id) {
                sendJsonResponse(false, "Document ID is required for deletion.", null, 400);
            }
            $input = getJsonInput();
            $userId = (int)($input['user_id'] ?? $actorId);

            $stmt = $pdo->prepare("DELETE FROM application_documents WHERE document_id = :id");
            $stmt->execute([':id' => $id]);

            logAudit($pdo, $userId, 'DELETE', 'application_documents', $id, "Deleted document ID {$id}");

            sendJsonResponse(true, "Document deleted successfully.");
            break;

        default:
            sendJsonResponse(false, "Method not allowed.", null, 405);
    }
} catch (PDOException $e) {
    sendJsonResponse(false, "Database error: " . $e->getMessage(), null, 500);
}
