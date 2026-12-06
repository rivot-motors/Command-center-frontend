<?php
// Detect HTTPS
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
header("Access-Control-Allow-Headers: Content-Type");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Content-Type: application/json");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

session_set_cookie_params([
    'secure'   => $isHttps,
    'httponly' => true,
    'samesite' => $isHttps ? 'None' : 'Lax'
]);

session_start();

if (empty($_SESSION['logged_in'])) {
    http_response_code(401);
    echo json_encode(["authenticated" => false, "is_admin" => false]);
    exit;
}

$adminUserId = (int) (getenv('RIVOT_ADMIN_USER_ID') ?: 1);
$isAdmin = isset($_SESSION['user_id']) && ((int) $_SESSION['user_id'] === $adminUserId);

$response = [
    "authenticated" => true,
    "is_admin"      => $isAdmin,
];

if ($isAdmin) {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    $response["csrf_token"] = $_SESSION['csrf_token'];
}

echo json_encode($response);
