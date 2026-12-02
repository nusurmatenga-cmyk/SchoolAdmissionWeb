<?php
// backend/api/dashboard.php
// Dashboard metrics and statistical overview endpoint

require_once __DIR__ . '/../config/database.php';

$pdo = getDBConnection();

try {
    // 1. Total applicants
    $totalApplicants = (int)$pdo->query("SELECT COUNT(*) FROM applicants")->fetchColumn();

    // 2. Status counts
    $statusCountsStmt = $pdo->query("SELECT status, COUNT(*) AS count FROM applicants GROUP BY status");
    $statusMap = [];
    while ($row = $statusCountsStmt->fetch()) {
        $statusMap[$row['status']] = (int)$row['count'];
    }

    $submitted = $statusMap['Submitted'] ?? 0;
    $shortlisted = $statusMap['Shortlisted'] ?? 0;
    $assessed = $statusMap['Assessed'] ?? 0;
    $offered = $statusMap['Offered'] ?? 0;
    $accepted = $statusMap['Accepted'] ?? 0;
    $rejected = $statusMap['Rejected'] ?? 0;
    $enrolled = (int)$pdo->query("SELECT COUNT(*) FROM enrolled_students")->fetchColumn();
    $waitingList = (int)$pdo->query("SELECT COUNT(*) FROM waiting_list")->fetchColumn();

    // 3. Vacancies metrics
    $vacStmt = $pdo->query("
        SELECT COALESCE(SUM(places_available), 0) AS total_available,
               COALESCE(SUM(places_filled), 0) AS total_filled
        FROM intake_vacancies
    ");
    $vacData = $vacStmt->fetch();
    $totalAvailableVacancies = (int)$vacData['total_available'];
    $totalFilledVacancies = (int)$vacData['total_filled'];
    $remainingVacancies = max(0, $totalAvailableVacancies - $totalFilledVacancies);

    // 4. Payments summary
    $paymentsStmt = $pdo->query("SELECT COALESCE(SUM(amount), 0) AS total_collected, COUNT(*) AS count FROM admission_payments");
    $paymentsData = $paymentsStmt->fetch();

    // 5. Current term and open intake
    $currTerm = $pdo->query("SELECT term_id, academic_year, term_name FROM terms WHERE is_current = 1 LIMIT 1")->fetch();
    $openIntake = $pdo->query("SELECT intake_id, intake_name, closing_date, status FROM intakes WHERE status = 'Open' ORDER BY closing_date ASC LIMIT 1")->fetch();

    // 6. Recent applicants
    $recentApplicantsStmt = $pdo->query("
        SELECT a.applicant_id, a.application_no, a.first_name, a.last_name, a.status, a.application_date,
               c.class_name, c.school_level
        FROM applicants a
        JOIN classes c ON a.class_applied_id = c.class_id
        ORDER BY a.created_at DESC
        LIMIT 6
    ");
    $recentApplicants = $recentApplicantsStmt->fetchAll();

    // 7. Recent audit activity
    $recentAuditStmt = $pdo->query("
        SELECT l.action, l.table_affected, l.details, l.action_time, u.full_name
        FROM audit_log l
        LEFT JOIN users u ON l.user_id = u.user_id
        ORDER BY l.action_time DESC
        LIMIT 5
    ");
    $recentAudit = $recentAuditStmt->fetchAll();

    // 8. Staff and assessment totals (for Admin & Assessor roles)
    $totalStaff = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role != 'Student'")->fetchColumn();
    $totalAssessments = (int)$pdo->query("SELECT COUNT(*) FROM entrance_assessments")->fetchColumn();

    // 9. Shortlisted candidates queue (for Assessor)
    $shortlistedQueueStmt = $pdo->query("
        SELECT a.applicant_id, a.application_no, a.first_name, a.last_name, a.status, a.created_at,
               c.class_name, c.school_level
        FROM applicants a
        JOIN classes c ON a.class_applied_id = c.class_id
        WHERE a.status = 'Shortlisted'
        ORDER BY a.created_at DESC
        LIMIT 6
    ");
    $shortlistedQueue = $shortlistedQueueStmt->fetchAll();

    // 10. Class capacity & census overview (for Head Teacher)
    $classCapacitiesStmt = $pdo->query("
        SELECT c.class_id, c.class_name, c.school_level, c.capacity,
               COUNT(e.enrolment_id) AS enrolled_count
        FROM classes c
        LEFT JOIN enrolled_students e ON c.class_id = e.class_id
        GROUP BY c.class_id, c.class_name, c.school_level, c.capacity
        ORDER BY c.school_level, c.class_name
    ");
    $classCapacities = $classCapacitiesStmt->fetchAll();

    $data = [
        "statistics" => [
            "total_applicants" => $totalApplicants,
            "submitted_applications" => $submitted,
            "shortlisted_applicants" => $shortlisted,
            "assessed_applicants" => $assessed,
            "offered_places" => $offered,
            "accepted_applicants" => $accepted,
            "enrolled_students" => $enrolled,
            "waiting_list_applicants" => $waitingList,
            "rejected_applicants" => $rejected,
            "available_vacancies" => $remainingVacancies,
            "total_capacity_vacancies" => $totalAvailableVacancies,
            "filled_vacancies" => $totalFilledVacancies,
            "total_payments_amount" => (float)$paymentsData['total_collected'],
            "total_payments_count" => (int)$paymentsData['count'],
            "total_staff" => $totalStaff,
            "total_assessments" => $totalAssessments
        ],
        "current_term" => $currTerm ?: null,
        "active_intake" => $openIntake ?: null,
        "recent_applicants" => $recentApplicants,
        "recent_activity" => $recentAudit,
        "shortlisted_queue" => $shortlistedQueue,
        "class_capacities" => $classCapacities
    ];

    sendJsonResponse(true, "Dashboard statistics retrieved.", $data);
} catch (PDOException $e) {
    sendJsonResponse(false, "Database error: " . $e->getMessage(), null, 500);
}
