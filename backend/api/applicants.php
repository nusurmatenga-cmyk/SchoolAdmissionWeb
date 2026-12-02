<?php
// backend/api/applicants.php
// Applicants management endpoint

require_once __DIR__ . '/../config/database.php';

$pdo = getDBConnection();
$method = $_SERVER['REQUEST_METHOD'];
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;
$actorId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : null;

try {
    switch ($method) {
        case 'GET':
            if ($id) {
                // Get single applicant with detailed relations
                $stmt = $pdo->prepare("
                    SELECT a.*, c.class_name, c.school_level, c.stream, i.intake_name, t.academic_year, t.term_name
                    FROM applicants a
                    JOIN classes c ON a.class_applied_id = c.class_id
                    JOIN intakes i ON a.intake_id = i.intake_id
                    JOIN terms t ON i.term_id = t.term_id
                    WHERE a.applicant_id = :id
                ");
                $stmt->execute([':id' => $id]);
                $applicant = $stmt->fetch();
                if (!$applicant) {
                    sendJsonResponse(false, "Applicant not found.", null, 404);
                }

                // Fetch parents
                $parentsStmt = $pdo->prepare("SELECT * FROM applicant_parents WHERE applicant_id = :id ORDER BY parent_id ASC");
                $parentsStmt->execute([':id' => $id]);
                $applicant['parents'] = $parentsStmt->fetchAll();

                // Fetch documents
                $docsStmt = $pdo->prepare("SELECT * FROM application_documents WHERE applicant_id = :id ORDER BY created_at DESC");
                $docsStmt->execute([':id' => $id]);
                $applicant['documents'] = $docsStmt->fetchAll();

                // Fetch assessments
                $assessStmt = $pdo->prepare("SELECT * FROM entrance_assessments WHERE applicant_id = :id ORDER BY assessment_date DESC");
                $assessStmt->execute([':id' => $id]);
                $applicant['assessments'] = $assessStmt->fetchAll();

                // Fetch offers
                $offersStmt = $pdo->prepare("
                    SELECT o.*, c.class_name AS class_offered_name
                    FROM admission_offers o
                    JOIN classes c ON o.class_offered_id = c.class_id
                    WHERE o.applicant_id = :id
                    ORDER BY o.offer_date DESC
                ");
                $offersStmt->execute([':id' => $id]);
                $applicant['offers'] = $offersStmt->fetchAll();

                // Fetch payments
                $paymentsStmt = $pdo->prepare("SELECT * FROM admission_payments WHERE applicant_id = :id ORDER BY payment_date DESC");
                $paymentsStmt->execute([':id' => $id]);
                $applicant['payments'] = $paymentsStmt->fetchAll();

                // Fetch enrollment status if any
                $enrolledStmt = $pdo->prepare("
                    SELECT e.*, c.class_name, u.full_name AS enrolled_by_name
                    FROM enrolled_students e
                    JOIN classes c ON e.class_id = c.class_id
                    LEFT JOIN users u ON e.enrolled_by = u.user_id
                    WHERE e.applicant_id = :id
                ");
                $enrolledStmt->execute([':id' => $id]);
                $applicant['enrollment'] = $enrolledStmt->fetch() ?: null;

                // Fetch waiting list status if any
                $waitStmt = $pdo->prepare("SELECT * FROM waiting_list WHERE applicant_id = :id");
                $waitStmt->execute([':id' => $id]);
                $applicant['waiting_list'] = $waitStmt->fetch() ?: null;

                sendJsonResponse(true, "Applicant details retrieved.", $applicant);
            } else {
                // Search and list applicants
                $search = trim($_GET['search'] ?? '');
                $status = trim($_GET['status'] ?? '');
                $intakeId = isset($_GET['intake_id']) ? (int)$_GET['intake_id'] : null;
                $classId = isset($_GET['class_id']) ? (int)$_GET['class_id'] : null;

                $where = [];
                $params = [];

                if ($search !== '') {
                    $where[] = "(a.first_name LIKE :search OR a.last_name LIKE :search OR a.application_no LIKE :search)";
                    $params[':search'] = "%{$search}%";
                }
                if ($status !== '') {
                    $where[] = "a.status = :status";
                    $params[':status'] = $status;
                }
                if ($intakeId) {
                    $where[] = "a.intake_id = :intake";
                    $params[':intake'] = $intakeId;
                }
                if ($classId) {
                    $where[] = "a.class_applied_id = :class";
                    $params[':class'] = $classId;
                }

                $whereClause = count($where) ? "WHERE " . implode(" AND ", $where) : "";

                $sql = "
                    SELECT a.*, c.class_name, c.school_level, i.intake_name
                    FROM applicants a
                    JOIN classes c ON a.class_applied_id = c.class_id
                    JOIN intakes i ON a.intake_id = i.intake_id
                    {$whereClause}
                    ORDER BY a.created_at DESC
                ";
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
                $applicants = $stmt->fetchAll();

                sendJsonResponse(true, "Applicants retrieved.", $applicants);
            }
            break;

        case 'POST':
            $input = getJsonInput();
            $intake_id = (int)($input['intake_id'] ?? 0);
            $first_name = trim($input['first_name'] ?? '');
            $last_name = trim($input['last_name'] ?? '');
            $date_of_birth = trim($input['date_of_birth'] ?? '');
            $gender = trim($input['gender'] ?? '');
            $class_applied_id = (int)($input['class_applied_id'] ?? 0);
            $previous_school = trim($input['previous_school'] ?? '');
            $application_date = trim($input['application_date'] ?? date('Y-m-d'));
            $status = trim($input['status'] ?? 'Submitted');
            $userId = (int)($input['user_id'] ?? $actorId);

            if (!$intake_id || !$first_name || !$last_name || !$date_of_birth || !$gender || !$class_applied_id) {
                sendJsonResponse(false, "First name, last name, DOB, gender, intake, and class applied for are required.", null, 400);
            }

            // BUSINESS RULE 1: Applications can only be captured while the intake status is Open and before the closing date.
            $intakeStmt = $pdo->prepare("SELECT status, closing_date, intake_name FROM intakes WHERE intake_id = :id");
            $intakeStmt->execute([':id' => $intake_id]);
            $intake = $intakeStmt->fetch();

            if (!$intake) {
                sendJsonResponse(false, "Selected intake does not exist.", null, 404);
            }

            if ($intake['status'] !== 'Open') {
                sendJsonResponse(false, "Cannot submit application: The intake '{$intake['intake_name']}' is not Open (Status: {$intake['status']}).", null, 422);
            }

            $currentDate = date('Y-m-d');
            if ($currentDate > $intake['closing_date']) {
                sendJsonResponse(false, "Cannot submit application: The intake closing date ({$intake['closing_date']}) has passed.", null, 422);
            }

            // Generate unique application number if not explicitly given
            $application_no = trim($input['application_no'] ?? '');
            if (empty($application_no)) {
                $year = date('Y');
                $countStmt = $pdo->query("SELECT COUNT(*) FROM applicants");
                $count = (int)$countStmt->fetchColumn() + 1;
                $application_no = sprintf("APP-%s-%04d", $year, $count);
                // Ensure absolute uniqueness
                $checkUniq = $pdo->prepare("SELECT applicant_id FROM applicants WHERE application_no = :app_no");
                while (true) {
                    $checkUniq->execute([':app_no' => $application_no]);
                    if (!$checkUniq->fetch()) {
                        break;
                    }
                    $count++;
                    $application_no = sprintf("APP-%s-%04d", $year, $count);
                }
            } else {
                // Check uniqueness if provided
                $chk = $pdo->prepare("SELECT applicant_id FROM applicants WHERE application_no = :app_no");
                $chk->execute([':app_no' => $application_no]);
                if ($chk->fetch()) {
                    sendJsonResponse(false, "Application number '{$application_no}' already exists.", null, 409);
                }
            }

            $pdo->beginTransaction();

            $insertStmt = $pdo->prepare("
                INSERT INTO applicants (
                    application_no, intake_id, first_name, last_name, date_of_birth,
                    gender, class_applied_id, previous_school, application_date, status
                ) VALUES (
                    :app_no, :intake, :fn, :ln, :dob,
                    :gender, :class_id, :prev_school, :app_date, :status
                )
            ");
            $insertStmt->execute([
                ':app_no' => $application_no,
                ':intake' => $intake_id,
                ':fn' => $first_name,
                ':ln' => $last_name,
                ':dob' => $date_of_birth,
                ':gender' => $gender,
                ':class_id' => $class_applied_id,
                ':prev_school' => $previous_school ?: null,
                ':app_date' => $application_date,
                ':status' => $status
            ]);
            $applicantId = $pdo->lastInsertId();

            // Insert parent if parent details provided
            $parent_name = trim($input['parent_name'] ?? $input['parent_full_name'] ?? '');
            $relationship = trim($input['relationship'] ?? 'Parent');
            $parent_phone = trim($input['parent_phone'] ?? $input['phone'] ?? '');
            $parent_email = trim($input['parent_email'] ?? $input['email'] ?? '');
            $occupation = trim($input['occupation'] ?? '');

            if (!empty($parent_name) && !empty($parent_phone)) {
                $allowedRelations = ['Father', 'Mother', 'Guardian', 'Sponsor'];
                if (!in_array($relationship, $allowedRelations)) {
                    $relationship = 'Guardian';
                }
                $parentStmt = $pdo->prepare("
                    INSERT INTO applicant_parents (applicant_id, full_name, relationship, phone, email, occupation)
                    VALUES (:aid, :fn, :rel, :ph, :em, :occ)
                ");
                $parentStmt->execute([
                    ':aid' => $applicantId,
                    ':fn' => $parent_name,
                    ':rel' => $relationship,
                    ':ph' => $parent_phone,
                    ':em' => $parent_email ?: null,
                    ':occ' => $occupation ?: null
                ]);
            }

            logAudit($pdo, $userId, 'INSERT', 'applicants', $applicantId, "Registered applicant {$first_name} {$last_name} ({$application_no})");

            $pdo->commit();

            sendJsonResponse(true, "Applicant created successfully.", [
                "applicant_id" => (int)$applicantId,
                "application_no" => $application_no
            ], 201);
            break;

        case 'PUT':
            if (!$id) {
                sendJsonResponse(false, "Applicant ID is required for update.", null, 400);
            }
            $input = getJsonInput();
            $userId = (int)($input['user_id'] ?? $actorId);

            // Fetch current applicant
            $curStmt = $pdo->prepare("SELECT * FROM applicants WHERE applicant_id = :id");
            $curStmt->execute([':id' => $id]);
            $current = $curStmt->fetch();
            if (!$current) {
                sendJsonResponse(false, "Applicant not found.", null, 404);
            }

            // Fields to update
            $first_name = trim($input['first_name'] ?? $current['first_name']);
            $last_name = trim($input['last_name'] ?? $current['last_name']);
            $date_of_birth = trim($input['date_of_birth'] ?? $current['date_of_birth']);
            $gender = trim($input['gender'] ?? $current['gender']);
            $class_applied_id = (int)($input['class_applied_id'] ?? $current['class_applied_id']);
            $previous_school = isset($input['previous_school']) ? trim($input['previous_school']) : $current['previous_school'];
            $status = trim($input['status'] ?? $current['status']);

            $stmt = $pdo->prepare("
                UPDATE applicants
                SET first_name = :fn, last_name = :ln, date_of_birth = :dob,
                    gender = :gender, class_applied_id = :class_id, previous_school = :prev,
                    status = :status, updated_at = NOW()
                WHERE applicant_id = :id
            ");
            $stmt->execute([
                ':fn' => $first_name,
                ':ln' => $last_name,
                ':dob' => $date_of_birth,
                ':gender' => $gender,
                ':class_id' => $class_applied_id,
                ':prev' => $previous_school ?: null,
                ':status' => $status,
                ':id' => $id
            ]);

            $statusChangeNote = ($status !== $current['status']) ? " Status changed from '{$current['status']}' to '{$status}'." : "";
            logAudit($pdo, $userId, 'UPDATE', 'applicants', $id, "Updated applicant {$first_name} {$last_name}.{$statusChangeNote}");

            sendJsonResponse(true, "Applicant updated successfully.", ["applicant_id" => $id]);
            break;

        case 'DELETE':
            if (!$id) {
                sendJsonResponse(false, "Applicant ID is required for deletion.", null, 400);
            }
            $userId = (int)($input['user_id'] ?? $actorId);

            $stmt = $pdo->prepare("DELETE FROM applicants WHERE applicant_id = :id");
            $stmt->execute([':id' => $id]);

            logAudit($pdo, $userId, 'DELETE', 'applicants', $id, "Deleted applicant ID {$id}");

            sendJsonResponse(true, "Applicant deleted successfully.");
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
