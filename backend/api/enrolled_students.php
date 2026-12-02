<?php
// backend/api/enrolled_students.php
// Enrolled Students management endpoint with strict business rule validation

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
                    SELECT e.*, a.first_name, a.last_name, a.gender, a.date_of_birth, a.application_no,
                           c.class_name, c.school_level, c.stream, t.academic_year, t.term_name,
                           u.full_name AS enrolled_by_name
                    FROM enrolled_students e
                    JOIN applicants a ON e.applicant_id = a.applicant_id
                    JOIN classes c ON e.class_id = c.class_id
                    JOIN terms t ON e.term_id = t.term_id
                    LEFT JOIN users u ON e.enrolled_by = u.user_id
                    WHERE e.enrolment_id = :id
                ");
                $stmt->execute([':id' => $id]);
                $student = $stmt->fetch();
                if (!$student) {
                    sendJsonResponse(false, "Enrolled student record not found.", null, 404);
                }
                sendJsonResponse(true, "Enrolled student retrieved.", $student);
            } else {
                $classId = isset($_GET['class_id']) ? (int)$_GET['class_id'] : null;
                $termId = isset($_GET['term_id']) ? (int)$_GET['term_id'] : null;
                $search = trim($_GET['search'] ?? '');

                $where = [];
                $params = [];
                if ($classId) {
                    $where[] = "e.class_id = :class";
                    $params[':class'] = $classId;
                }
                if ($termId) {
                    $where[] = "e.term_id = :term";
                    $params[':term'] = $termId;
                }
                if ($search !== '') {
                    $where[] = "(e.admission_no LIKE :search OR a.first_name LIKE :search OR a.last_name LIKE :search OR a.application_no LIKE :search)";
                    $params[':search'] = "%{$search}%";
                }
                $whereClause = count($where) ? "WHERE " . implode(" AND ", $where) : "";

                $sql = "
                    SELECT e.*, a.first_name, a.last_name, a.gender, a.date_of_birth, a.application_no,
                           c.class_name, c.school_level, c.stream, t.academic_year, t.term_name,
                           u.full_name AS enrolled_by_name
                    FROM enrolled_students e
                    JOIN applicants a ON e.applicant_id = a.applicant_id
                    JOIN classes c ON e.class_id = c.class_id
                    JOIN terms t ON e.term_id = t.term_id
                    LEFT JOIN users u ON e.enrolled_by = u.user_id
                    {$whereClause}
                    ORDER BY e.enrolment_date DESC, e.enrolment_id DESC
                ";
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
                $students = $stmt->fetchAll();
                sendJsonResponse(true, "Enrolled students retrieved.", $students);
            }
            break;

        case 'POST':
            $input = getJsonInput();
            $applicant_id = (int)($input['applicant_id'] ?? 0);
            $class_id = isset($input['class_id']) ? (int)$input['class_id'] : null;
            $term_id = isset($input['term_id']) ? (int)$input['term_id'] : null;
            $enrolment_date = trim($input['enrolment_date'] ?? date('Y-m-d'));
            $admission_no = trim($input['admission_no'] ?? '');
            $enrolled_by = !empty($input['enrolled_by']) ? (int)$input['enrolled_by'] : ($actorId ?: null);
            $userId = (int)($input['user_id'] ?? $actorId);

            if (!$applicant_id) {
                sendJsonResponse(false, "Applicant ID is required for enrollment.", null, 400);
            }

            // Check if already enrolled
            $already = $pdo->prepare("SELECT enrolment_id, admission_no FROM enrolled_students WHERE applicant_id = :aid");
            $already->execute([':aid' => $applicant_id]);
            if ($existing = $already->fetch()) {
                sendJsonResponse(false, "Applicant is already enrolled with Admission Number {$existing['admission_no']}.", null, 409);
            }

            // Get applicant info
            $appStmt = $pdo->prepare("
                SELECT a.*, i.term_id AS intake_term_id
                FROM applicants a
                JOIN intakes i ON a.intake_id = i.intake_id
                WHERE a.applicant_id = :aid
            ");
            $appStmt->execute([':aid' => $applicant_id]);
            $applicant = $appStmt->fetch();

            if (!$applicant) {
                sendJsonResponse(false, "Applicant not found.", null, 404);
            }

            // BUSINESS RULE 5a: Applicant has an accepted offer.
            $offerStmt = $pdo->prepare("
                SELECT offer_id, class_offered_id
                FROM admission_offers
                WHERE applicant_id = :aid AND response = 'Accepted'
                ORDER BY offer_id DESC
                LIMIT 1
            ");
            $offerStmt->execute([':aid' => $applicant_id]);
            $acceptedOffer = $offerStmt->fetch();

            if (!$acceptedOffer) {
                sendJsonResponse(false, "Cannot enroll applicant: An ACCEPTED admission offer is required before enrollment can proceed.", null, 422);
            }

            // Default class to offered class if not provided
            if (!$class_id) {
                $class_id = (int)$acceptedOffer['class_offered_id'];
            }

            // Default term to intake term or active term if not provided
            if (!$term_id) {
                $term_id = (int)$applicant['intake_term_id'];
                if (!$term_id) {
                    $curTerm = $pdo->query("SELECT term_id FROM terms WHERE is_current = 1 LIMIT 1")->fetchColumn();
                    $term_id = (int)$curTerm;
                }
            }

            // BUSINESS RULE 5b: Admission fee has been paid.
            $payStmt = $pdo->prepare("
                SELECT payment_id, amount, receipt_no
                FROM admission_payments
                WHERE applicant_id = :aid AND payment_type = 'Admission Fee'
                ORDER BY payment_id DESC
                LIMIT 1
            ");
            $payStmt->execute([':aid' => $applicant_id]);
            $admissionPayment = $payStmt->fetch();

            if (!$admissionPayment) {
                sendJsonResponse(false, "Cannot enroll applicant: The Admission Fee has not been paid yet. Please record the Admission Fee payment first.", null, 422);
            }

            // BUSINESS RULE 6: Admission numbers must be unique.
            if (empty($admission_no)) {
                $year = date('Y');
                $count = (int)$pdo->query("SELECT COUNT(*) FROM enrolled_students")->fetchColumn() + 1;
                $admission_no = sprintf("ADM-%s-%04d", $year, $count);
                $chkAdm = $pdo->prepare("SELECT enrolment_id FROM enrolled_students WHERE admission_no = :a");
                while (true) {
                    $chkAdm->execute([':a' => $admission_no]);
                    if (!$chkAdm->fetch()) {
                        break;
                    }
                    $count++;
                    $admission_no = sprintf("ADM-%s-%04d", $year, $count);
                }
            } else {
                $chkAdm = $pdo->prepare("SELECT enrolment_id FROM enrolled_students WHERE admission_no = :a");
                $chkAdm->execute([':a' => $admission_no]);
                if ($chkAdm->fetch()) {
                    sendJsonResponse(false, "Admission number '{$admission_no}' is already assigned to another student.", null, 409);
                }
            }

            $pdo->beginTransaction();

            $insStmt = $pdo->prepare("
                INSERT INTO enrolled_students (
                    applicant_id, admission_no, class_id, term_id, enrolment_date, enrolled_by
                ) VALUES (
                    :aid, :adm, :cid, :tid, :edate, :eby
                )
            ");
            $insStmt->execute([
                ':aid' => $applicant_id,
                ':adm' => $admission_no,
                ':cid' => $class_id,
                ':tid' => $term_id,
                ':edate' => $enrolment_date,
                ':eby' => $enrolled_by
            ]);
            $newId = $pdo->lastInsertId();

            // Update applicant status to 'Enrolled'
            $updApp = $pdo->prepare("UPDATE applicants SET status = 'Enrolled', updated_at = NOW() WHERE applicant_id = :aid");
            $updApp->execute([':aid' => $applicant_id]);

            // If applicant was on waiting list, remove them from waiting list
            $delWait = $pdo->prepare("DELETE FROM waiting_list WHERE applicant_id = :aid");
            $delWait->execute([':aid' => $applicant_id]);

            logAudit($pdo, $userId, 'INSERT', 'enrolled_students', $newId, "Enrolled applicant {$applicant['first_name']} {$applicant['last_name']} with Admission No: {$admission_no}");

            $pdo->commit();

            sendJsonResponse(true, "Student successfully enrolled.", [
                "enrolment_id" => (int)$newId,
                "admission_no" => $admission_no
            ], 201);
            break;

        case 'DELETE':
            if (!$id) {
                sendJsonResponse(false, "Enrolment ID required for deletion.", null, 400);
            }
            $input = getJsonInput();
            $userId = (int)($input['user_id'] ?? $actorId);

            $stmt = $pdo->prepare("DELETE FROM enrolled_students WHERE enrolment_id = :id");
            $stmt->execute([':id' => $id]);

            logAudit($pdo, $userId, 'DELETE', 'enrolled_students', $id, "Deleted enrolled student ID {$id}");

            sendJsonResponse(true, "Enrolled student record removed.");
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
