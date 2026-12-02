<?php
// backend/api/assessments.php
// Entrance Assessments management endpoint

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
                    SELECT ea.*, a.first_name, a.last_name, a.application_no
                    FROM entrance_assessments ea
                    JOIN applicants a ON ea.applicant_id = a.applicant_id
                    WHERE ea.assessment_id = :id
                ");
                $stmt->execute([':id' => $id]);
                $item = $stmt->fetch();
                if (!$item) {
                    sendJsonResponse(false, "Assessment not found.", null, 404);
                }
                sendJsonResponse(true, "Assessment retrieved.", $item);
            } else {
                $applicantId = isset($_GET['applicant_id']) ? (int)$_GET['applicant_id'] : null;
                if ($applicantId) {
                    $stmt = $pdo->prepare("
                        SELECT ea.*, a.first_name, a.last_name, a.application_no
                        FROM entrance_assessments ea
                        JOIN applicants a ON ea.applicant_id = a.applicant_id
                        WHERE ea.applicant_id = :aid
                        ORDER BY ea.assessment_date DESC
                    ");
                    $stmt->execute([':aid' => $applicantId]);
                } else {
                    $stmt = $pdo->query("
                        SELECT ea.*, a.first_name, a.last_name, a.application_no, c.class_name
                        FROM entrance_assessments ea
                        JOIN applicants a ON ea.applicant_id = a.applicant_id
                        JOIN classes c ON a.class_applied_id = c.class_id
                        ORDER BY ea.assessment_date DESC
                    ");
                }
                $assessments = $stmt->fetchAll();
                sendJsonResponse(true, "Assessments retrieved.", $assessments);
            }
            break;

        case 'POST':
            $input = getJsonInput();
            $applicant_id = (int)($input['applicant_id'] ?? 0);
            $assessment_type = trim($input['assessment_type'] ?? 'Written Test');
            $assessment_date = trim($input['assessment_date'] ?? date('Y-m-d'));
            $subject_or_area = trim($input['subject_or_area'] ?? '');
            $score = isset($input['score']) && $input['score'] !== '' ? (float)$input['score'] : null;
            $max_score = isset($input['max_score']) && $input['max_score'] !== '' ? (float)$input['max_score'] : null;
            $assessor = trim($input['assessor'] ?? '');
            $comments = trim($input['comments'] ?? '');
            $userId = (int)($input['user_id'] ?? $actorId);

            if (!$applicant_id || !$assessment_type || !$assessment_date) {
                sendJsonResponse(false, "Applicant ID, assessment type, and date are required.", null, 400);
            }

            $allowed = ['Written Test', 'Oral Interview', 'Practical', 'Readiness Screening'];
            if (!in_array($assessment_type, $allowed)) {
                $assessment_type = 'Written Test';
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                INSERT INTO entrance_assessments (
                    applicant_id, assessment_type, assessment_date, subject_or_area,
                    score, max_score, assessor, comments
                ) VALUES (
                    :aid, :type, :date, :sub,
                    :score, :max, :assessor, :com
                )
            ");
            $stmt->execute([
                ':aid' => $applicant_id,
                ':type' => $assessment_type,
                ':date' => $assessment_date,
                ':sub' => $subject_or_area ?: null,
                ':score' => $score,
                ':max' => $max_score,
                ':assessor' => $assessor ?: null,
                ':com' => $comments ?: null
            ]);
            $newId = $pdo->lastInsertId();

            // Automatically advance applicant status to 'Assessed' if still in Submitted or Shortlisted
            $updApp = $pdo->prepare("
                UPDATE applicants
                SET status = 'Assessed', updated_at = NOW()
                WHERE applicant_id = :aid AND status IN ('Submitted', 'Shortlisted')
            ");
            $updApp->execute([':aid' => $applicant_id]);

            logAudit($pdo, $userId, 'INSERT', 'entrance_assessments', $newId, "Added {$assessment_type} for applicant {$applicant_id} (Score: {$score}/{$max_score})");

            $pdo->commit();

            sendJsonResponse(true, "Assessment created successfully.", ["assessment_id" => (int)$newId], 201);
            break;

        case 'PUT':
            if (!$id) {
                sendJsonResponse(false, "Assessment ID is required for update.", null, 400);
            }
            $input = getJsonInput();
            $assessment_type = trim($input['assessment_type'] ?? 'Written Test');
            $assessment_date = trim($input['assessment_date'] ?? date('Y-m-d'));
            $subject_or_area = trim($input['subject_or_area'] ?? '');
            $score = isset($input['score']) && $input['score'] !== '' ? (float)$input['score'] : null;
            $max_score = isset($input['max_score']) && $input['max_score'] !== '' ? (float)$input['max_score'] : null;
            $assessor = trim($input['assessor'] ?? '');
            $comments = trim($input['comments'] ?? '');
            $userId = (int)($input['user_id'] ?? $actorId);

            $stmt = $pdo->prepare("
                UPDATE entrance_assessments
                SET assessment_type = :type, assessment_date = :date, subject_or_area = :sub,
                    score = :score, max_score = :max, assessor = :assessor, comments = :com, updated_at = NOW()
                WHERE assessment_id = :id
            ");
            $stmt->execute([
                ':type' => $assessment_type,
                ':date' => $assessment_date,
                ':sub' => $subject_or_area ?: null,
                ':score' => $score,
                ':max' => $max_score,
                ':assessor' => $assessor ?: null,
                ':com' => $comments ?: null,
                ':id' => $id
            ]);

            logAudit($pdo, $userId, 'UPDATE', 'entrance_assessments', $id, "Updated assessment ID {$id}");

            sendJsonResponse(true, "Assessment updated successfully.", ["assessment_id" => $id]);
            break;

        case 'DELETE':
            if (!$id) {
                sendJsonResponse(false, "Assessment ID is required for deletion.", null, 400);
            }
            $input = getJsonInput();
            $userId = (int)($input['user_id'] ?? $actorId);

            $stmt = $pdo->prepare("DELETE FROM entrance_assessments WHERE assessment_id = :id");
            $stmt->execute([':id' => $id]);

            logAudit($pdo, $userId, 'DELETE', 'entrance_assessments', $id, "Deleted assessment ID {$id}");

            sendJsonResponse(true, "Assessment deleted successfully.");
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
