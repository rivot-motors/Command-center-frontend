<?php
// Admin-only Change Password endpoint (verify current credentials & update password_hash)

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

$allowedOrigins = [
    "http://127.0.0.1:3000",
    "http://localhost:3000",
    "https://cc.rivotmotors.com",
    "https://commandcenter.rivotmotors.com"
];

if (in_array($origin, $allowedOrigins, true)) {
    header("Access-Control-Allow-Origin: $origin");
}

header("Access-Control-Allow-Credentials: true");
header("Access-Control-Allow-Headers: Content-Type, X-CSRF-Token");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Content-Type: application/json; charset=utf-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Method not allowed"]);
    exit;
}

session_set_cookie_params([
    'secure'   => $isHttps,
    'httponly' => true,
    'samesite' => $isHttps ? 'None' : 'Lax'
]);
session_start();

if (empty($_SESSION['logged_in']) || !isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(["success" => false, "message" => "Authentication required"]);
    exit;
}

$adminUserId = (int) (getenv('RIVOT_ADMIN_USER_ID') ?: 1);
$sessionUserId = (int) $_SESSION['user_id'];

if ($sessionUserId !== $adminUserId) {
    http_response_code(403);
    echo json_encode(["success" => false, "message" => "Admin authorization required"]);
    exit;
}

$rawInput = file_get_contents("php://input");
$data = json_decode($rawInput, true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Invalid request payload"]);
    exit;
}

// CSRF validation
$csrfHeader = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
$csrfBody = isset($data['csrf_token']) && is_string($data['csrf_token']) ? $data['csrf_token'] : '';
$providedCsrf = $csrfHeader !== '' ? $csrfHeader : $csrfBody;
$sessionCsrf = $_SESSION['csrf_token'] ?? '';

if ($sessionCsrf === '' || $providedCsrf === '' || !hash_equals($sessionCsrf, $providedCsrf)) {
    http_response_code(403);
    echo json_encode(["success" => false, "message" => "Invalid or missing CSRF token. Please refresh the page."]);
    exit;
}

$action = isset($data['action']) && is_string($data['action']) ? $data['action'] : '';
$submittedUsername = isset($data['username']) && is_string($data['username']) ? trim($data['username']) : '';
$currentPassword = isset($data['currentPassword']) && is_string($data['currentPassword']) ? $data['currentPassword'] : '';

if ($submittedUsername === '' || $currentPassword === '') {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Username and current password are required"]);
    exit;
}

require_once "db.php";

// Look up only the authenticated Admin account by session user ID
$stmt = $pdo->prepare("SELECT id, username, password_hash FROM users WHERE id = ?");
$stmt->execute([$sessionUserId]);
$user = $stmt->fetch();

if (
    !$user ||
    !hash_equals(strtolower(trim((string) $user['username'])), strtolower($submittedUsername)) ||
    !password_verify($currentPassword, (string) $user['password_hash'])
) {
    http_response_code(401);
    echo json_encode(["success" => false, "message" => "Invalid credentials"]);
    exit;
}

if ($action === 'verify') {
    echo json_encode([
        "success" => true,
        "message" => "Credentials verified"
    ]);
    exit;
}

if ($action === 'change') {
    $newPassword = isset($data['newPassword']) && is_string($data['newPassword']) ? $data['newPassword'] : '';
    $confirmPassword = isset($data['confirmPassword']) && is_string($data['confirmPassword']) ? $data['confirmPassword'] : '';

    if ($newPassword === '' || $confirmPassword === '') {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "New password and confirm password are required"]);
        exit;
    }

    if (!hash_equals($newPassword, $confirmPassword)) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "New password and confirm password do not match"]);
        exit;
    }

    if (hash_equals($currentPassword, $newPassword)) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "New password must differ from the current password"]);
        exit;
    }

    if (
        strlen($newPassword) < 8 ||
        !preg_match('/[A-Z]/', $newPassword) ||
        !preg_match('/[a-z]/', $newPassword) ||
        !preg_match('/[0-9]/', $newPassword) ||
        !preg_match('/[^A-Za-z0-9]/', $newPassword)
    ) {
        http_response_code(400);
        echo json_encode([
            "success" => false,
            "message" => "Password must be at least 8 characters and include uppercase, lowercase, a number, and a special character"
        ]);
        exit;
    }

    $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
    if ($newHash === false) {
        http_response_code(500);
        echo json_encode(["success" => false, "message" => "Failed to hash new password"]);
        exit;
    }

    $updateStmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
    $updateStmt->execute([$newHash, (int) $user['id']]);

    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    echo json_encode([
        "success"    => true,
        "message"    => "Password changed successfully.",
        "csrf_token" => $_SESSION['csrf_token']
    ]);
    exit;
}

http_response_code(400);
echo json_encode(["success" => false, "message" => "Invalid action"]);
