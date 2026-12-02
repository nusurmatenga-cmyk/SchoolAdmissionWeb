<?php
// backend/api/users.php
// Users management endpoint with email address and secure password hashing

require_once __DIR__ . '/../config/database.php';

$pdo = getDBConnection();
$method = $_SERVER['REQUEST_METHOD'];
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;
$actorId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : null;

try {
    switch ($method) {
        case 'GET':
            if ($id) {
                $stmt = $pdo->prepare("SELECT user_id, username, email, full_name, role, linked_id, is_active, last_login, created_at FROM users WHERE user_id = :id");
                $stmt->execute([':id' => $id]);
                $user = $stmt->fetch();
                if (!$user) {
                    sendJsonResponse(false, "User not found.", null, 404);
                }
                sendJsonResponse(true, "User retrieved.", $user);
            } else {
                $role = $_GET['role'] ?? null;
                $where = [];
                $params = [];
                if ($role) {
                    $where[] = "role = :role";
                    $params[':role'] = $role;
                }
                $whereClause = count($where) ? "WHERE " . implode(" AND ", $where) : "";

                $stmt = $pdo->prepare("SELECT user_id, username, email, full_name, role, linked_id, is_active, last_login, created_at FROM users {$whereClause} ORDER BY created_at DESC");
                $stmt->execute($params);
                $users = $stmt->fetchAll();
                sendJsonResponse(true, "Users retrieved.", $users);
            }
            break;

        case 'POST':
            $input = getJsonInput();
            $username = trim($input['username'] ?? '');
            $email = trim($input['email'] ?? '');
            $password = trim($input['password'] ?? '');
            $full_name = trim($input['full_name'] ?? '');
            $role = trim($input['role'] ?? '');
            $linked_id = !empty($input['linked_id']) ? (int)$input['linked_id'] : null;
            $is_active = isset($input['is_active']) ? ((int)$input['is_active'] ? 1 : 0) : 1;
            $userId = (int)($input['user_id'] ?? $actorId);

            if (!$username || !$email || !$password || !$full_name || !$role) {
                sendJsonResponse(false, "Username, official email, password, full name, and role are required.", null, 400);
            }

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                sendJsonResponse(false, "Please provide a valid email address.", null, 400);
            }

            $allowedRoles = ['Administrator', 'Registrar', 'Head Teacher', 'Assessor', 'Student'];
            if (!in_array($role, $allowedRoles)) {
                sendJsonResponse(false, "Invalid role. Must be Administrator, Registrar, Head Teacher, Assessor, or Student.", null, 400);
            }

            // Check duplicate username
            $chkU = $pdo->prepare("SELECT user_id FROM users WHERE username = :u");
            $chkU->execute([':u' => $username]);
            if ($chkU->fetch()) {
                sendJsonResponse(false, "Username '{$username}' is already in use.", null, 409);
            }

            // Check duplicate email
            $chkE = $pdo->prepare("SELECT user_id FROM users WHERE email = :e");
            $chkE->execute([':e' => $email]);
            if ($chkE->fetch()) {
                sendJsonResponse(false, "Email address '{$email}' is already registered.", null, 409);
            }

            $hash = password_hash($password, PASSWORD_DEFAULT);

            $stmt = $pdo->prepare("
                INSERT INTO users (username, email, password_hash, full_name, role, linked_id, is_active)
                VALUES (:u, :e, :ph, :fn, :role, :lid, :ia)
            ");
            $stmt->execute([
                ':u' => $username,
                ':e' => $email,
                ':ph' => $hash,
                ':fn' => $full_name,
                ':role' => $role,
                ':lid' => $linked_id,
                ':ia' => $is_active
            ]);
            $newId = $pdo->lastInsertId();

            logAudit($pdo, $userId, 'INSERT', 'users', $newId, "Created user '{$username}' ({$email}) with role '{$role}'");

            sendJsonResponse(true, "Staff account created successfully.", [
                "user_id" => (int)$newId,
                "username" => $username,
                "email" => $email,
                "full_name" => $full_name,
                "role" => $role
            ], 201);
            break;

        case 'PUT':
            if (!$id) {
                sendJsonResponse(false, "User ID is required for update.", null, 400);
            }
            $input = getJsonInput();
            $full_name = trim($input['full_name'] ?? '');
            $email = trim($input['email'] ?? '');
            $role = trim($input['role'] ?? '');
            $is_active = isset($input['is_active']) ? ((int)$input['is_active'] ? 1 : 0) : null;
            $newPassword = trim($input['password'] ?? '');
            $userId = (int)($input['user_id'] ?? $actorId);

            $curStmt = $pdo->prepare("SELECT * FROM users WHERE user_id = :id");
            $curStmt->execute([':id' => $id]);
            $current = $curStmt->fetch();
            if (!$current) {
                sendJsonResponse(false, "User not found.", null, 404);
            }

            $updateFields = [
                'full_name = :fn',
                'role = :role',
                'updated_at = NOW()'
            ];
            $params = [
                ':fn' => $full_name ?: $current['full_name'],
                ':role' => $role ?: $current['role'],
                ':id' => $id
            ];

            if ($email) {
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    sendJsonResponse(false, "Please provide a valid email address.", null, 400);
                }
                // Check uniqueness if email changed
                $chkE = $pdo->prepare("SELECT user_id FROM users WHERE email = :e AND user_id != :id");
                $chkE->execute([':e' => $email, ':id' => $id]);
                if ($chkE->fetch()) {
                    sendJsonResponse(false, "Email '{$email}' is already in use by another user.", null, 409);
                }
                $updateFields[] = 'email = :email';
                $params[':email'] = $email;
            }

            if ($is_active !== null) {
                $updateFields[] = 'is_active = :ia';
                $params[':ia'] = $is_active;
            }

            if (!empty($newPassword)) {
                $updateFields[] = 'password_hash = :ph';
                $params[':ph'] = password_hash($newPassword, PASSWORD_DEFAULT);
            }

            $sql = "UPDATE users SET " . implode(", ", $updateFields) . " WHERE user_id = :id";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);

            logAudit($pdo, $userId, 'UPDATE', 'users', $id, "Updated user account ID {$id}");

            sendJsonResponse(true, "User updated successfully.", ["user_id" => $id]);
            break;

        case 'DELETE':
            if (!$id) {
                sendJsonResponse(false, "User ID is required for deletion.", null, 400);
            }
            $input = getJsonInput();
            $userId = (int)($input['user_id'] ?? $actorId);

            if ($id === 1) {
                sendJsonResponse(false, "Primary administrator account cannot be deleted.", null, 403);
            }

            $stmt = $pdo->prepare("DELETE FROM users WHERE user_id = :id");
            $stmt->execute([':id' => $id]);

            logAudit($pdo, $userId, 'DELETE', 'users', $id, "Deleted user account ID {$id}");

            sendJsonResponse(true, "User deleted successfully.");
            break;

        default:
            sendJsonResponse(false, "Method not allowed.", null, 405);
    }
} catch (PDOException $e) {
    sendJsonResponse(false, "Database error: " . $e->getMessage(), null, 500);
}
