<?php
error_reporting(0);
ini_set('display_errors', 0);
session_start();
header('Content-Type: application/json');

define('DB_HOST', 'localhost');
define('DB_USER', 'u3478885_default');
define('DB_PASS', '0HTcy59L5Qd2bvmM');
define('DB_NAME', 'u3478885_default');

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
$conn->set_charset("utf8mb4");

if ($conn->connect_error) {
    echo json_encode(['error' => 'Database connection failed']);
    exit;
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// ==================== GET GIFTS ====================
if ($action === 'get_gifts') {
    $result = $conn->query("SELECT id, name, price, animation_url, preview_url, is_collectible FROM gifts ORDER BY price ASC");
    $gifts = [];
    while ($row = $result->fetch_assoc()) {
        $gifts[] = $row;
    }
    echo json_encode($gifts);
    exit;
}

// ==================== GET USER GIFTS ====================
if ($action === 'get_user_gifts') {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode([]);
        exit;
    }
    $user_id = $_SESSION['user_id'];
    $stmt = $conn->prepare("
        SELECT ug.*, g.name, g.animation_url, g.preview_url, u.full_name as from_name, u.username as from_username
        FROM user_gifts ug
        JOIN gifts g ON ug.gift_id = g.id
        JOIN users u ON ug.from_user_id = u.id
        WHERE ug.to_user_id = ? AND ug.is_shown_in_profile = 1
        ORDER BY ug.created_at DESC
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $gifts = [];
    while ($row = $result->fetch_assoc()) {
        $gifts[] = $row;
    }
    echo json_encode($gifts);
    exit;
}

// ==================== SEND GIFT ====================
if ($action === 'send_gift') {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['success' => false, 'message' => 'Not logged in']);
        exit;
    }
    
    $data = json_decode(file_get_contents('php://input'), true);
    $gift_id = intval($data['gift_id'] ?? 0);
    $to_username = trim($data['to_username'] ?? '');
    $message = trim($data['message'] ?? '');
    $from_id = $_SESSION['user_id'];
    
    // Get gift price
    $giftResult = $conn->query("SELECT price, name FROM gifts WHERE id = $gift_id");
    $gift = $giftResult->fetch_assoc();
    
    if (!$gift) {
        echo json_encode(['success' => false, 'message' => 'Gift not found']);
        exit;
    }
    
    $price = $gift['price'];
    $giftName = $gift['name'];
    
    // Check user diamonds
    $userResult = $conn->query("SELECT diamonds FROM users WHERE id = $from_id");
    $user = $userResult->fetch_assoc();
    
    if ($user['diamonds'] < $price) {
        echo json_encode(['success' => false, 'message' => 'Insufficient diamonds']);
        exit;
    }
    
    // Get recipient
    $toStmt = $conn->prepare("SELECT id, full_name, username FROM users WHERE username = ?");
    $toStmt->bind_param("s", $to_username);
    $toStmt->execute();
    $to = $toStmt->get_result()->fetch_assoc();
    
    if (!$to) {
        echo json_encode(['success' => false, 'message' => 'User not found']);
        exit;
    }
    
    $conn->begin_transaction();
    
    // Remove diamonds
    $conn->query("UPDATE users SET diamonds = diamonds - $price WHERE id = $from_id");
    
    // Add gift
    $insertStmt = $conn->prepare("INSERT INTO user_gifts (gift_id, from_user_id, to_user_id, message) VALUES (?, ?, ?, ?)");
    $insertStmt->bind_param("iiis", $gift_id, $from_id, $to['id'], $message);
    $insertStmt->execute();
    $userGiftId = $conn->insert_id;
    
    // Add transaction
    $transStmt = $conn->prepare("INSERT INTO diamond_transactions (from_user_id, to_user_id, amount, type, reference_id) VALUES (?, ?, ?, 'gift', ?)");
    $transStmt->bind_param("iiii", $from_id, $to['id'], $price, $userGiftId);
    $transStmt->execute();
    
    $conn->commit();
    
    // Send notification to chat
    $chatCheck = $conn->prepare("
        SELECT c.id FROM chats c
        JOIN chat_participants cp1 ON c.id = cp1.chat_id
        JOIN chat_participants cp2 ON c.id = cp2.chat_id
        WHERE c.is_group = 0 AND cp1.user_id = ? AND cp2.user_id = ?
    ");
    $chatCheck->bind_param("ii", $from_id, $to['id']);
    $chatCheck->execute();
    $chat = $chatCheck->get_result()->fetch_assoc();
    
    if ($chat) {
        $giftMessage = "🎁 *Подарок!*\n\n{$_SESSION['user_name']} отправил(а) вам подарок \"$giftName\"\n\nСообщение: $message";
        $msgStmt = $conn->prepare("INSERT INTO messages (chat_id, sender_id, message) VALUES (?, ?, ?)");
        $msgStmt->bind_param("iis", $chat['id'], $from_id, $giftMessage);
        $msgStmt->execute();
    }
    
    echo json_encode(['success' => true, 'message' => 'Gift sent successfully']);
    exit;
}

// ==================== HIDE GIFT ====================
if ($action === 'hide_gift') {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['success' => false]);
        exit;
    }
    
    $data = json_decode(file_get_contents('php://input'), true);
    $gift_id = intval($data['gift_id'] ?? 0);
    $user_id = $_SESSION['user_id'];
    
    $conn->query("UPDATE user_gifts SET is_shown_in_profile = 0 WHERE id = $gift_id AND to_user_id = $user_id");
    
    echo json_encode(['success' => true]);
    exit;
}

// ==================== SELL GIFT ====================
if ($action === 'sell_gift') {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['success' => false]);
        exit;
    }
    
    $data = json_decode(file_get_contents('php://input'), true);
    $gift_id = intval($data['gift_id'] ?? 0);
    $user_id = $_SESSION['user_id'];
    
    // Get gift price
    $giftResult = $conn->query("
        SELECT ug.id, g.price 
        FROM user_gifts ug
        JOIN gifts g ON ug.gift_id = g.id
        WHERE ug.id = $gift_id AND ug.to_user_id = $user_id AND ug.is_shown_in_profile = 1
    ");
    $gift = $giftResult->fetch_assoc();
    
    if (!$gift) {
        echo json_encode(['success' => false, 'message' => 'Gift not found']);
        exit;
    }
    
    $refund = floor($gift['price'] * 0.7);
    
    $conn->begin_transaction();
    
    $conn->query("DELETE FROM user_gifts WHERE id = {$gift['id']}");
    $conn->query("UPDATE users SET diamonds = diamonds + $refund WHERE id = $user_id");
    
    $conn->commit();
    
    echo json_encode(['success' => true, 'refund' => $refund]);
    exit;
}

// ==================== GET USER BALANCE ====================
if ($action === 'get_balance') {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['balance' => 0]);
        exit;
    }
    $user_id = $_SESSION['user_id'];
    $result = $conn->query("SELECT diamonds FROM users WHERE id = $user_id");
    $user = $result->fetch_assoc();
    echo json_encode(['balance' => $user['diamonds'] ?? 0]);
    exit;
}

// ==================== SEARCH USERS ====================
if ($action === 'search_users') {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode([]);
        exit;
    }
    $query = $_GET['q'] ?? '';
    $uid = $_SESSION['user_id'];
    $searchTerm = "%$query%";
    $stmt = $conn->prepare("
        SELECT id, full_name, username, avatar, verify
        FROM users 
        WHERE (username LIKE ? OR full_name LIKE ?) 
        AND id != ? 
        AND username NOT IN ('quickly', 'support')
        LIMIT 30
    ");
    $stmt->bind_param("ssi", $searchTerm, $searchTerm, $uid);
    $stmt->execute();
    $users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    echo json_encode($users);
    exit;
}

echo json_encode(['error' => 'Unknown action']);
?>