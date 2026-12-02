<?php
// backend/api/offers.php
// Admission Offers management endpoint with vacancy enforcement

require_once __DIR__ . '/../config/database.php';

$pdo = getDBConnection();
$method = $_SERVER['REQUEST_METHOD'];
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;
$actorId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : null;

// BUSINESS RULE: Offers past their deadline that are still Pending are expired
try {
    $expireStmt = $pdo->prepare("
        UPDATE admission_offers
        SET response = 'Expired', response_date = CURDATE(), updated_at = NOW()
        WHERE response = 'Pending' AND response_deadline < CURDATE()
    ");
    $expireStmt->execute();
} catch (Exception $e) {
    // Non-blocking
}

try {
    switch ($method) {
        case 'GET':
            if ($id) {
                $stmt = $pdo->prepare("
                    SELECT o.*, a.first_name, a.last_name, a.application_no, a.status AS applicant_status,
                           c.class_name, c.school_level, i.intake_name, i.intake_id
                    FROM admission_offers o
                    JOIN applicants a ON o.applicant_id = a.applicant_id
                    JOIN classes c ON o.class_offered_id = c.class_id
                    JOIN intakes i ON a.intake_id = i.intake_id
                    WHERE o.offer_id = :id
                ");
                $stmt->execute([':id' => $id]);
                $offer = $stmt->fetch();
                if (!$offer) {
                    sendJsonResponse(false, "Admission offer not found.", null, 404);
                }
                sendJsonResponse(true, "Admission offer retrieved.", $offer);
            } else {
                $applicantId = isset($_GET['applicant_id']) ? (int)$_GET['applicant_id'] : null;
                $responseFilter = $_GET['response'] ?? null;

                $where = [];
                $params = [];
                if ($applicantId) {
                    $where[] = "o.applicant_id = :aid";
                    $params[':aid'] = $applicantId;
                }
                if ($responseFilter) {
                    $where[] = "o.response = :resp";
                    $params[':resp'] = $responseFilter;
                }
                $whereClause = count($where) ? "WHERE " . implode(" AND ", $where) : "";

                $sql = "
                    SELECT o.*, a.first_name, a.last_name, a.application_no, a.status AS applicant_status,
                           c.class_name, c.school_level, i.intake_name
                    FROM admission_offers o
                    JOIN applicants a ON o.applicant_id = a.applicant_id
                    JOIN classes c ON o.class_offered_id = c.class_id
                    JOIN intakes i ON a.intake_id = i.intake_id
                    {$whereClause}
                    ORDER BY o.offer_date DESC
                ";
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
                $offers = $stmt->fetchAll();
                sendJsonResponse(true, "Admission offers retrieved.", $offers);
            }
            break;

        case 'POST':
            $input = getJsonInput();
            $applicant_id = (int)($input['applicant_id'] ?? 0);
            $class_offered_id = (int)($input['class_offered_id'] ?? 0);
            $offer_date = trim($input['offer_date'] ?? date('Y-m-d'));
            $response_deadline = trim($input['response_deadline'] ?? date('Y-m-d', strtotime('+14 days')));
            $userId = (int)($input['user_id'] ?? $actorId);

            if (!$applicant_id || !$class_offered_id || !$offer_date || !$response_deadline) {
                sendJsonResponse(false, "Applicant ID, offered class, offer date, and response deadline are required.", null, 400);
            }

            // Get applicant and intake
            $appStmt = $pdo->prepare("SELECT applicant_id, intake_id, first_name, last_name, status FROM applicants WHERE applicant_id = :aid");
            $appStmt->execute([':aid' => $applicant_id]);
            $applicant = $appStmt->fetch();
            if (!$applicant) {
                sendJsonResponse(false, "Applicant not found.", null, 404);
            }

            // BUSINESS RULE 2: An offer cannot be issued if the relevant class vacancy is already full.
            $vacStmt = $pdo->prepare("
                SELECT vacancy_id, places_available, places_filled
                FROM intake_vacancies
                WHERE intake_id = :intake AND class_id = :class
            ");
            $vacStmt->execute([':intake' => $applicant['intake_id'], ':class' => $class_offered_id]);
            $vacancy = $vacStmt->fetch();

            if ($vacancy && (int)$vacancy['places_filled'] >= (int)$vacancy['places_available']) {
                sendJsonResponse(false, "Cannot issue offer: The class is full for this intake ({$vacancy['places_filled']}/{$vacancy['places_available']} places filled). Consider placing on waiting list.", null, 422);
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                INSERT INTO admission_offers (
                    applicant_id, class_offered_id, offer_date, response_deadline, response
                ) VALUES (
                    :aid, :cid, :od, :rd, 'Pending'
                )
            ");
            $stmt->execute([
                ':aid' => $applicant_id,
                ':cid' => $class_offered_id,
                ':od' => $offer_date,
                ':rd' => $response_deadline
            ]);
            $newId = $pdo->lastInsertId();

            // Advance applicant status to 'Offered'
            $updApp = $pdo->prepare("UPDATE applicants SET status = 'Offered', updated_at = NOW() WHERE applicant_id = :aid");
            $updApp->execute([':aid' => $applicant_id]);

            logAudit($pdo, $userId, 'INSERT', 'admission_offers', $newId, "Created admission offer for applicant {$applicant['first_name']} {$applicant['last_name']} (Class {$class_offered_id})");

            $pdo->commit();

            sendJsonResponse(true, "Admission offer created successfully.", ["offer_id" => (int)$newId], 201);
            break;

        case 'PUT':
            if (!$id) {
                sendJsonResponse(false, "Offer ID is required for update.", null, 400);
            }
            $input = getJsonInput();
            $newResponse = trim($input['response'] ?? '');
            $userId = (int)($input['user_id'] ?? $actorId);

            $allowed = ['Pending', 'Accepted', 'Declined', 'Expired'];
            if (!in_array($newResponse, $allowed)) {
                sendJsonResponse(false, "Invalid response status. Must be Pending, Accepted, Declined, or Expired.", null, 400);
            }

            // Fetch current offer
            $curStmt = $pdo->prepare("
                SELECT o.*, a.intake_id, a.first_name, a.last_name
                FROM admission_offers o
                JOIN applicants a ON o.applicant_id = a.applicant_id
                WHERE o.offer_id = :id
            ");
            $curStmt->execute([':id' => $id]);
            $current = $curStmt->fetch();
            if (!$current) {
                sendJsonResponse(false, "Offer not found.", null, 404);
            }

            $oldResponse = $current['response'];
            $intakeId = $current['intake_id'];
            $classId = $current['class_offered_id'];
            $applicantId = $current['applicant_id'];

            $pdo->beginTransaction();

            // BUSINESS RULE 3: When an offer is accepted, places_filled should increase.
            if ($newResponse === 'Accepted' && $oldResponse !== 'Accepted') {
                // Check if vacancy exists and not exceeded
                $vacStmt = $pdo->prepare("SELECT vacancy_id, places_available, places_filled FROM intake_vacancies WHERE intake_id = :i AND class_id = :c FOR UPDATE");
                $vacStmt->execute([':i' => $intakeId, ':c' => $classId]);
                $vac = $vacStmt->fetch();

                if ($vac && (int)$vac['places_filled'] >= (int)$vac['places_available']) {
                    $pdo->rollBack();
                    sendJsonResponse(false, "Cannot accept offer: Vacancy is full.", null, 422);
                }

                if ($vac) {
                    $updVac = $pdo->prepare("UPDATE intake_vacancies SET places_filled = places_filled + 1, updated_at = NOW() WHERE vacancy_id = :vid");
                    $updVac->execute([':vid' => $vac['vacancy_id']]);
                }

                $updApp = $pdo->prepare("UPDATE applicants SET status = 'Accepted', updated_at = NOW() WHERE applicant_id = :aid");
                $updApp->execute([':aid' => $applicantId]);
            }

            // BUSINESS RULE 4: When an offer is declined or expires, the relevant vacancy should be updated appropriately
            if ($oldResponse === 'Accepted' && in_array($newResponse, ['Declined', 'Expired', 'Pending'])) {
                $updVac = $pdo->prepare("UPDATE intake_vacancies SET places_filled = GREATEST(places_filled - 1, 0), updated_at = NOW() WHERE intake_id = :i AND class_id = :c");
                $updVac->execute([':i' => $intakeId, ':c' => $classId]);

                $newAppStatus = ($newResponse === 'Declined') ? 'Rejected' : (($newResponse === 'Expired') ? 'Offered' : 'Offered');
                $updApp = $pdo->prepare("UPDATE applicants SET status = :st, updated_at = NOW() WHERE applicant_id = :aid");
                $updApp->execute([':st' => $newAppStatus, ':aid' => $applicantId]);
            }

            $response_date = ($newResponse !== 'Pending') ? date('Y-m-d') : null;

            $stmt = $pdo->prepare("
                UPDATE admission_offers
                SET response = :resp, response_date = :rd, updated_at = NOW()
                WHERE offer_id = :id
            ");
            $stmt->execute([
                ':resp' => $newResponse,
                ':rd' => $response_date,
                ':id' => $id
            ]);

            logAudit($pdo, $userId, 'UPDATE', 'admission_offers', $id, "Updated offer ID {$id} response to '{$newResponse}' (was '{$oldResponse}')");

            $pdo->commit();

            sendJsonResponse(true, "Offer response updated to '{$newResponse}'.", ["offer_id" => $id]);
            break;

        case 'DELETE':
            if (!$id) {
                sendJsonResponse(false, "Offer ID is required for deletion.", null, 400);
            }
            $input = getJsonInput();
            $userId = (int)($input['user_id'] ?? $actorId);

            // Fetch to reverse vacancy if accepted
            $chk = $pdo->prepare("
                SELECT o.response, o.class_offered_id, a.intake_id
                FROM admission_offers o
                JOIN applicants a ON o.applicant_id = a.applicant_id
                WHERE o.offer_id = :id
            ");
            $chk->execute([':id' => $id]);
            $off = $chk->fetch();

            $pdo->beginTransaction();

            if ($off && $off['response'] === 'Accepted') {
                $updVac = $pdo->prepare("UPDATE intake_vacancies SET places_filled = GREATEST(places_filled - 1, 0), updated_at = NOW() WHERE intake_id = :i AND class_id = :c");
                $updVac->execute([':i' => $off['intake_id'], ':c' => $off['class_offered_id']]);
            }

            $stmt = $pdo->prepare("DELETE FROM admission_offers WHERE offer_id = :id");
            $stmt->execute([':id' => $id]);

            logAudit($pdo, $userId, 'DELETE', 'admission_offers', $id, "Deleted admission offer ID {$id}");

            $pdo->commit();

            sendJsonResponse(true, "Admission offer deleted successfully.");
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
