<?php
// backend/index.php
// AEMS API Health & Service Index

require_once __DIR__ . '/config/database.php';

$pdo = getDBConnection();
$tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

sendJsonResponse(true, "School Admission and Enrollment Management System (AEMS) API is running.", [
    "system" => "AEMS REST API",
    "status" => "Healthy",
    "timestamp" => date('Y-m-d H:i:s'),
    "database" => "school_admission_db",
    "tables_count" => count($tables),
    "tables" => $tables,
    "endpoints" => [
        "login" => "api/login.php",
        "dashboard" => "api/dashboard.php",
        "terms" => "api/terms.php",
        "classes" => "api/classes.php",
        "intakes" => "api/intakes.php",
        "vacancies" => "api/vacancies.php",
        "applicants" => "api/applicants.php",
        "parents" => "api/parents.php",
        "documents" => "api/documents.php",
        "assessments" => "api/assessments.php",
        "offers" => "api/offers.php",
        "payments" => "api/payments.php",
        "enrolled_students" => "api/enrolled_students.php",
        "enrollment" => "api/enrollment.php",
        "waiting_list" => "api/waiting_list.php",
        "users" => "api/users.php",
        "audit_log" => "api/audit_log.php"
    ]
]);
