<?php
// Same-origin proxy for https://cc.rivotmotors.com -> http://ccbackend.rivotmotors.com:8080
// Verifies the user's dashboard PHP session, manages the backend JWT token server-side,
// and forwards commands without exposing credentials or triggering CORS/Mixed Content.

$isHttps = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off");
session_set_cookie_params([
    "secure"   => $isHttps,
    "httponly" => true,
    "samesite" => $isHttps ? "None" : "Lax",
]);
session_start();

header("Content-Type: application/json; charset=utf-8");

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(204);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["error" => "Method not allowed"]);
    exit;
}

if (!isset($_SESSION["logged_in"])) {
    http_response_code(401);
    echo json_encode(["error" => "Dashboard session expired. Please log in again."]);
    exit;
}

$endpoint = isset($_GET["endpoint"]) ? $_GET["endpoint"] : "";
$backendBase = "http://ccbackend.rivotmotors.com:8080";
$routes = [
    "login"    => $backendBase . "/api/auth/login",
    "commands" => $backendBase . "/api/commands",
];

if (!isset($routes[$endpoint])) {
    http_response_code(400);
    echo json_encode(["error" => "Invalid endpoint"]);
    exit;
}

function httpPostJson($url, $rawBody, $authHeader = "") {
    $headers = ["Content-Type: application/json"];
    if ($authHeader !== "") {
        $headers[] = "Authorization: " . $authHeader;
    }

    if (function_exists("curl_init")) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $rawBody);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        $response = curl_exec($ch);
        $curlErr = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false) {
            return [
                "code" => 502,
                "body" => json_encode(["error" => "Upstream curl error: " . $curlErr]),
            ];
        }

        return [
            "code" => $httpCode > 0 ? $httpCode : 502,
            "body" => $response,
        ];
    }

    $context = stream_context_create([
        "http" => [
            "method"        => "POST",
            "header"        => implode("\r\n", $headers) . "\r\n",
            "content"       => $rawBody,
            "timeout"       => 30,
            "ignore_errors" => true,
        ],
    ]);

    $response = @file_get_contents($url, false, $context);
    if ($response === false) {
        $lastErr = error_get_last();
        return [
            "code" => 502,
            "body" => json_encode([
                "error"  => "Upstream stream error",
                "detail" => $lastErr ? $lastErr["message"] : "Unknown error",
            ]),
        ];
    }

    $httpCode = 200;
    if (isset($http_response_header) && is_array($http_response_header) && isset($http_response_header[0])) {
        if (preg_match('/HTTP\/\S+\s+(\d{3})/', $http_response_header[0], $m)) {
            $httpCode = (int) $m[1];
        }
    }

    return [
        "code" => $httpCode,
        "body" => $response,
    ];
}

function getCacheFilePath() {
    return rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . "rivot_command_api_token.json";
}

function fetchAndCacheToken($loginUrl) {
    $apiUser = getenv("RIVOT_API_USER") ?: "telemetryadmin";
    $apiPass = getenv("RIVOT_API_PASS") ?: "admin@RIVOTM0tors";

    $loginRes = httpPostJson($loginUrl, json_encode([
        "username" => $apiUser,
        "password" => $apiPass,
    ]));

    if ($loginRes["code"] < 200 || $loginRes["code"] >= 300) {
        return ["ok" => false, "res" => $loginRes];
    }

    $decoded = json_decode($loginRes["body"], true);
    if (!is_array($decoded) || empty($decoded["accessToken"])) {
        return [
            "ok"  => false,
            "res" => [
                "code" => 502,
                "body" => json_encode(["error" => "Backend login did not return accessToken"]),
            ],
        ];
    }

    $expiresIn = isset($decoded["expiresIn"]) ? (int) $decoded["expiresIn"] : 3600;
    @file_put_contents(getCacheFilePath(), json_encode([
        "accessToken" => $decoded["accessToken"],
        "expiresAt"   => time() + max(60, $expiresIn - 60),
    ]), LOCK_EX);

    return ["ok" => true, "token" => $decoded["accessToken"]];
}

function getValidToken($loginUrl) {
    $cacheFile = getCacheFilePath();
    if (is_file($cacheFile)) {
        $raw = @file_get_contents($cacheFile);
        $cached = $raw ? json_decode($raw, true) : null;
        if (
            is_array($cached) &&
            !empty($cached["accessToken"]) &&
            !empty($cached["expiresAt"]) &&
            (int) $cached["expiresAt"] > time()
        ) {
            return ["ok" => true, "token" => $cached["accessToken"]];
        }
    }
    return fetchAndCacheToken($loginUrl);
}

$rawBody = file_get_contents("php://input");
if ($rawBody === false) {
    $rawBody = "";
}

if ($endpoint === "login") {
    $res = httpPostJson($routes["login"], $rawBody);
    http_response_code($res["code"]);
    echo $res["body"];
    exit;
}

// Forward /api/commands with server-managed JWT token (auto-refresh on 401)
$tokenResult = getValidToken($routes["login"]);
if (!$tokenResult["ok"]) {
    http_response_code($tokenResult["res"]["code"]);
    echo $tokenResult["res"]["body"];
    exit;
}

$cmdRes = httpPostJson($routes["commands"], $rawBody, "Bearer " . $tokenResult["token"]);
if ($cmdRes["code"] === 401) {
    $refreshResult = fetchAndCacheToken($routes["login"]);
    if (!$refreshResult["ok"]) {
        http_response_code($refreshResult["res"]["code"]);
        echo $refreshResult["res"]["body"];
        exit;
    }
    $cmdRes = httpPostJson($routes["commands"], $rawBody, "Bearer " . $refreshResult["token"]);
}

http_response_code($cmdRes["code"]);
echo $cmdRes["body"];
