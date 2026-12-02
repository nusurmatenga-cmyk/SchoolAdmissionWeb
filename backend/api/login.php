<?php
// backend/api/login.php
// User authentication, registration, and password recovery endpoint
// Supports login with either email address or username

require_once __DIR__ . '/../config/database.php';

$pdo = getDBConnection();
$method = $_SERVER['REQUEST_METHOD'];

if ($method !== 'POST') {
    sendJsonResponse(false, "Method not allowed. Use POST.", null, 405);
}

$input = getJsonInput();
$action = trim($input['action'] ?? 'login');

try {
    // ---------------------------------------------------------
    // 1. REGISTRATION
    // ---------------------------------------------------------
    if ($action === 'register') {
        $username = trim($input['username'] ?? '');
        $email = trim($input['email'] ?? '');
        $password = trim($input['password'] ?? '');
        $full_name = trim($input['full_name'] ?? '');
        $role = trim($input['role'] ?? 'Registrar');

        if (empty($username) || empty($email) || empty($password) || empty($full_name)) {
            sendJsonResponse(false, "Full name, official email, username, and password are required for registration.", null, 400);
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            sendJsonResponse(false, "Please provide a valid email address.", null, 400);
        }

        if (strlen($password) < 6) {
            sendJsonResponse(false, "Password must be at least 6 characters long.", null, 400);
        }

        $allowedRoles = ['Administrator', 'Registrar', 'Head Teacher', 'Assessor', 'Student'];
        if (!in_array($role, $allowedRoles)) {
            $role = 'Registrar';
        }

        $linkedId = !empty($input['linked_id']) ? (int)$input['linked_id'] : null;
        if ($role === 'Student' && !$linkedId) {
            // Find existing applicant or default to 1
            $appId = (int)$pdo->query("SELECT applicant_id FROM applicants ORDER BY applicant_id ASC LIMIT 1")->fetchColumn();
            $linkedId = $appId ?: 1;
        }

        // Check if username already exists
        $checkStmt = $pdo->prepare("SELECT user_id FROM users WHERE username = :u");
        $checkStmt->execute([':u' => $username]);
        if ($checkStmt->fetch()) {
            sendJsonResponse(false, "Username '{$username}' is already taken. Please choose another.", null, 409);
        }

        // Check if email already exists
        $checkEmailStmt = $pdo->prepare("SELECT user_id FROM users WHERE email = :e");
        $checkEmailStmt->execute([':e' => $email]);
        if ($checkEmailStmt->fetch()) {
            sendJsonResponse(false, "An account with email '{$email}' already exists. Please sign in or use another email.", null, 409);
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $insertStmt = $pdo->prepare("
            INSERT INTO users (username, email, password_hash, full_name, role, linked_id, is_active)
            VALUES (:u, :e, :p, :fn, :role, :lid, 1)
        ");
        $insertStmt->execute([
            ':u' => $username,
            ':e' => $email,
            ':p' => $hash,
            ':fn' => $full_name,
            ':role' => $role,
            ':lid' => $linkedId
        ]);
        $newId = (int)$pdo->lastInsertId();

        logAudit($pdo, $newId, 'INSERT', 'users', $newId, "User '{$username}' ({$email}) self-registered with role '{$role}'.");

        sendJsonResponse(true, "Registration successful! You can now log in.", [
            "user_id" => $newId,
            "username" => $username,
            "email" => $email,
            "full_name" => $full_name,
            "role" => $role,
            "linked_id" => $linkedId
        ], 201);
    }

    // ---------------------------------------------------------
    // 2. PASSWORD RECOVERY / FORGOT PASSWORD
    // ---------------------------------------------------------
    if ($action === 'forgot_password') {
        $identifier = trim($input['identifier'] ?? $input['email'] ?? $input['username'] ?? '');
        $new_password = trim($input['new_password'] ?? $input['password'] ?? '');

        if (empty($identifier) || empty($new_password)) {
            sendJsonResponse(false, "Email address (or username) and new password are required for recovery.", null, 400);
        }

        if (strlen($new_password) < 6) {
            sendJsonResponse(false, "New password must be at least 6 characters long.", null, 400);
        }

        $stmt = $pdo->prepare("SELECT user_id, username, email FROM users WHERE (email = :rec_e OR username = :rec_u) LIMIT 1");
        $stmt->execute([':rec_e' => $identifier, ':rec_u' => $identifier]);
        $user = $stmt->fetch();

        if (!$user) {
            sendJsonResponse(false, "No account found matching '{$identifier}'. Please verify your email or username.", null, 404);
        }

        $newHash = password_hash($new_password, PASSWORD_DEFAULT);
        $upd = $pdo->prepare("UPDATE users SET password_hash = :p, updated_at = NOW() WHERE user_id = :id");
        $upd->execute([':p' => $newHash, ':id' => $user['user_id']]);

        logAudit($pdo, $user['user_id'], 'UPDATE', 'users', $user['user_id'], "User '{$user['username']}' ({$user['email']}) reset password via recovery.");

        sendJsonResponse(true, "Password has been reset successfully. Please log in with your new password.");
    }

    // ---------------------------------------------------------
    // 3. LOGIN (DEFAULT) - Grabs Email or Username
    // ---------------------------------------------------------
    $identifier = trim($input['identifier'] ?? $input['username'] ?? $input['email'] ?? '');
    $password = trim($input['password'] ?? '');

    if (empty($identifier) || empty($password)) {
        sendJsonResponse(false, "Email address (or username) and password are required.", null, 400);
    }

    // Lookup user by either their email address or username
    $stmt = $pdo->prepare("SELECT * FROM users WHERE (email = :log_e OR username = :log_u) LIMIT 1");
    $stmt->execute([':log_e' => $identifier, ':log_u' => $identifier]);
    $user = $stmt->fetch();

    if (!$user) {
        sendJsonResponse(false, "Invalid credentials. Please check your email/username and password.", null, 401);
    }

    if (!(bool)$user['is_active']) {
        sendJsonResponse(false, "Your account has been deactivated. Contact an administrator.", null, 403);
    }

    if (!password_verify($password, $user['password_hash'])) {
        sendJsonResponse(false, "Invalid credentials. Please check your password.", null, 401);
    }

    // Update last login
    $updateStmt = $pdo->prepare("UPDATE users SET last_login = NOW() WHERE user_id = :id");
    $updateStmt->execute([':id' => $user['user_id']]);

    // Audit log login
    logAudit($pdo, $user['user_id'], 'LOGIN', 'users', $user['user_id'], "User '{$user['username']}' ({$user['email']}) logged in successfully.");

    // Remove sensitive password hash from response
    unset($user['password_hash']);

    sendJsonResponse(true, "Login successful.", $user);
} catch (PDOException $e) {
    sendJsonResponse(false, "Server error: " . $e->getMessage(), null, 500);
}
