<?php
session_start();

define('DB_HOST', 'localhost');
define('DB_USER', 'u3478885_default');
define('DB_PASS', '0HTcy59L5Qd2bvmM');
define('DB_NAME', 'u3478885_default');

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
$conn->set_charset("utf8mb4");

if ($conn->connect_error) {
    die(json_encode(['error' => 'Database connection failed: ' . $conn->connect_error]));
}

function generateCode() {
    return rand(10000, 99999);
}

function addLog($userId, $action, $details = null) {
    global $conn;
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    $stmt = $conn->prepare("INSERT INTO logs (user_id, action, details, ip_address) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("isss", $userId, $action, $details, $ip);
    $stmt->execute();
}
?>