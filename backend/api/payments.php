<?php
// backend/api/payments.php
// Admission Payments management endpoint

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
                    SELECT p.*, a.first_name, a.last_name, a.application_no, c.class_name
                    FROM admission_payments p
                    JOIN applicants a ON p.applicant_id = a.applicant_id
                    JOIN classes c ON a.class_applied_id = c.class_id
                    WHERE p.payment_id = :id
                ");
                $stmt->execute([':id' => $id]);
                $payment = $stmt->fetch();
                if (!$payment) {
                    sendJsonResponse(false, "Payment record not found.", null, 404);
                }
                sendJsonResponse(true, "Payment retrieved.", $payment);
            } else {
                $applicantId = isset($_GET['applicant_id']) ? (int)$_GET['applicant_id'] : null;
                $type = $_GET['payment_type'] ?? null;
                $search = trim($_GET['search'] ?? '');

                $where = [];
                $params = [];
                if ($applicantId) {
                    $where[] = "p.applicant_id = :aid";
                    $params[':aid'] = $applicantId;
                }
                if ($type) {
                    $where[] = "p.payment_type = :type";
                    $params[':type'] = $type;
                }
                if ($search !== '') {
                    $where[] = "(p.receipt_no LIKE :search OR a.first_name LIKE :search OR a.last_name LIKE :search OR a.application_no LIKE :search)";
                    $params[':search'] = "%{$search}%";
                }
                $whereClause = count($where) ? "WHERE " . implode(" AND ", $where) : "";

                $sql = "
                    SELECT p.*, a.first_name, a.last_name, a.application_no, c.class_name
                    FROM admission_payments p
                    JOIN applicants a ON p.applicant_id = a.applicant_id
                    JOIN classes c ON a.class_applied_id = c.class_id
                    {$whereClause}
                    ORDER BY p.payment_date DESC, p.payment_id DESC
                ";
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
                $payments = $stmt->fetchAll();
                sendJsonResponse(true, "Payments retrieved.", $payments);
            }
            break;

        case 'POST':
            $input = getJsonInput();
            $applicant_id = (int)($input['applicant_id'] ?? 0);
            $payment_type = trim($input['payment_type'] ?? '');
            $amount = isset($input['amount']) ? (float)$input['amount'] : 0.0;
            $payment_date = trim($input['payment_date'] ?? date('Y-m-d'));
            $receipt_no = trim($input['receipt_no'] ?? '');
            $method_used = trim($input['method'] ?? 'Cash');
            $userId = (int)($input['user_id'] ?? $actorId);

            if (!$applicant_id || !$payment_type || $amount <= 0 || !$payment_date) {
                sendJsonResponse(false, "Applicant ID, payment type, positive amount, and payment date are required.", null, 400);
            }

            $allowedTypes = ['Application Fee', 'Admission Fee', 'Assessment Fee'];
            if (!in_array($payment_type, $allowedTypes)) {
                sendJsonResponse(false, "Invalid payment type. Must be Application Fee, Admission Fee, or Assessment Fee.", null, 400);
            }

            $allowedMethods = ['Cash', 'Bank Deposit', 'Mobile Money', 'Cheque'];
            if (!in_array($method_used, $allowedMethods)) {
                $method_used = 'Cash';
            }

            // Generate receipt number if not provided
            if (empty($receipt_no)) {
                $count = (int)$pdo->query("SELECT COUNT(*) FROM admission_payments")->fetchColumn() + 1;
                $receipt_no = sprintf("REC-%s-%05d", date('Y'), $count);
                $chk = $pdo->prepare("SELECT payment_id FROM admission_payments WHERE receipt_no = :r");
                while (true) {
                    $chk->execute([':r' => $receipt_no]);
                    if (!$chk->fetch()) {
                        break;
                    }
                    $count++;
                    $receipt_no = sprintf("REC-%s-%05d", date('Y'), $count);
                }
            } else {
                $chk = $pdo->prepare("SELECT payment_id FROM admission_payments WHERE receipt_no = :r");
                $chk->execute([':r' => $receipt_no]);
                if ($chk->fetch()) {
                    sendJsonResponse(false, "Duplicate receipt number '{$receipt_no}'.", null, 409);
                }
            }

            $stmt = $pdo->prepare("
                INSERT INTO admission_payments (
                    applicant_id, payment_type, amount, payment_date, receipt_no, method
                ) VALUES (
                    :aid, :type, :amt, :pdate, :rcpt, :mth
                )
            ");
            $stmt->execute([
                ':aid' => $applicant_id,
                ':type' => $payment_type,
                ':amt' => $amount,
                ':pdate' => $payment_date,
                ':rcpt' => $receipt_no,
                ':mth' => $method_used
            ]);
            $newId = $pdo->lastInsertId();

            logAudit($pdo, $userId, 'INSERT', 'admission_payments', $newId, "Recorded {$payment_type} of {$amount} (Receipt: {$receipt_no}) for applicant {$applicant_id}");

            sendJsonResponse(true, "Payment recorded successfully.", [
                "payment_id" => (int)$newId,
                "receipt_no" => $receipt_no
            ], 201);
            break;

        case 'PUT':
            if (!$id) {
                sendJsonResponse(false, "Payment ID is required for update.", null, 400);
            }
            $input = getJsonInput();
            $payment_type = trim($input['payment_type'] ?? '');
            $amount = isset($input['amount']) ? (float)$input['amount'] : 0.0;
            $payment_date = trim($input['payment_date'] ?? date('Y-m-d'));
            $method_used = trim($input['method'] ?? 'Cash');
            $userId = (int)($input['user_id'] ?? $actorId);

            if (!$payment_type || $amount <= 0 || !$payment_date) {
                sendJsonResponse(false, "Payment type, positive amount, and payment date are required.", null, 400);
            }

            $stmt = $pdo->prepare("
                UPDATE admission_payments
                SET payment_type = :type, amount = :amt, payment_date = :pdate, method = :mth, updated_at = NOW()
                WHERE payment_id = :id
            ");
            $stmt->execute([
                ':type' => $payment_type,
                ':amt' => $amount,
                ':pdate' => $payment_date,
                ':mth' => $method_used,
                ':id' => $id
            ]);

            logAudit($pdo, $userId, 'UPDATE', 'admission_payments', $id, "Updated payment ID {$id}");

            sendJsonResponse(true, "Payment record updated successfully.", ["payment_id" => $id]);
            break;

        case 'DELETE':
            if (!$id) {
                sendJsonResponse(false, "Payment ID is required for deletion.", null, 400);
            }
            $input = getJsonInput();
            $userId = (int)($input['user_id'] ?? $actorId);

            $stmt = $pdo->prepare("DELETE FROM admission_payments WHERE payment_id = :id");
            $stmt->execute([':id' => $id]);

            logAudit($pdo, $userId, 'DELETE', 'admission_payments', $id, "Deleted payment ID {$id}");

            sendJsonResponse(true, "Payment deleted successfully.");
            break;

        default:
            sendJsonResponse(false, "Method not allowed.", null, 405);
    }
} catch (PDOException $e) {
    sendJsonResponse(false, "Database error: " . $e->getMessage(), null, 500);
}
