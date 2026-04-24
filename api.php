<?php
error_reporting(0);
ini_set('display_errors', 0);

session_start();

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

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

function generateCode() {
    return rand(10000, 99999);
}

function sendVerificationEmail($to, $code) {
    $subject = "Quickly - Код подтверждения";
    $message = "Ваш код подтверждения: " . $code . "\n\nВведите этот код в приложении.\nКод действителен 10 минут.";
    $headers = "From: Quickly <noreply@quickly.kristiman.online>\r\n";
    return mail($to, $subject, $message, $headers);
}

function sendMessageToBotChat($userId, $code) {
    global $conn;
    $botId = 1;
    
    $chatCheck = $conn->prepare("
        SELECT c.id FROM chats c
        JOIN chat_participants cp1 ON c.id = cp1.chat_id
        JOIN chat_participants cp2 ON c.id = cp2.chat_id
        WHERE c.is_group = 0 AND cp1.user_id = ? AND cp2.user_id = ?
    ");
    $chatCheck->bind_param("ii", $userId, $botId);
    $chatCheck->execute();
    $existingChat = $chatCheck->get_result()->fetch_assoc();
    
    if ($existingChat) {
        $chatId = $existingChat['id'];
    } else {
        $chatStmt = $conn->prepare("INSERT INTO chats (name, is_group, created_by) VALUES ('Quickly Bot', 0, ?)");
        $chatStmt->bind_param("i", $userId);
        $chatStmt->execute();
        $chatId = $conn->insert_id;
        
        $partStmt = $conn->prepare("INSERT INTO chat_participants (chat_id, user_id) VALUES (?, ?)");
        $partStmt->bind_param("ii", $chatId, $userId);
        $partStmt->execute();
        $partStmt->bind_param("ii", $chatId, $botId);
        $partStmt->execute();
    }
    
    $botMsg = "🔐 *Ваш код подтверждения:* `$code`\n\nВведите этот код в приложении для входа.\nКод действителен 10 минут.";
    $msgStmt = $conn->prepare("INSERT INTO messages (chat_id, sender_id, message) VALUES (?, ?, ?)");
    $msgStmt->bind_param("iis", $chatId, $botId, $botMsg);
    $msgStmt->execute();
    
    return $chatId;
}

function addLog($userId, $action, $details = null) {
    global $conn;
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    $stmt = $conn->prepare("INSERT INTO logs (user_id, action, details, ip_address) VALUES (?, ?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param("isss", $userId, $action, $details, $ip);
        $stmt->execute();
    }
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// ==================== АВТОРИЗАЦИЯ ====================

if ($action === 'check_email') {
    $data = json_decode(file_get_contents('php://input'), true);
    $email = trim($data['email'] ?? '');
    $stmt = $conn->prepare("SELECT id, full_name, username, verify FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    echo json_encode([
        'exists' => $result->num_rows > 0,
        'name' => $user['full_name'] ?? null,
        'username' => $user['username'] ?? null,
        'verify' => $user['verify'] ?? false
    ]);
    exit;
}

if ($action === 'send_code') {
    $data = json_decode(file_get_contents('php://input'), true);
    $email = trim($data['email'] ?? '');
    $code = generateCode();
    
    $checkStmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
    $checkStmt->bind_param("s", $email);
    $checkStmt->execute();
    $exists = $checkStmt->get_result()->num_rows > 0;
    $userId = null;
    
    if ($exists) {
        $stmt = $conn->prepare("UPDATE users SET verification_code = ? WHERE email = ?");
        $stmt->bind_param("ss", $code, $email);
        $stmt->execute();
        
        $idStmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $idStmt->bind_param("s", $email);
        $idStmt->execute();
        $userRow = $idStmt->get_result()->fetch_assoc();
        $userId = $userRow['id'];
    } else {
        $stmt = $conn->prepare("INSERT INTO users (email, verification_code, diamonds) VALUES (?, ?, 10)");
        $stmt->bind_param("ss", $email, $code);
        $stmt->execute();
        $userId = $conn->insert_id;
    }
    
    sendMessageToBotChat($userId, $code);
    sendVerificationEmail($email, $code);
    
    echo json_encode(['success' => true, 'message' => 'Код отправлен']);
    exit;
}

if ($action === 'verify_code') {
    $data = json_decode(file_get_contents('php://input'), true);
    $email = trim($data['email'] ?? '');
    $code = trim($data['code'] ?? '');
    
    $stmt = $conn->prepare("SELECT id, full_name, email, username, verify, banned_until FROM users WHERE email = ? AND verification_code = ?");
    $stmt->bind_param("ss", $email, $code);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    
    if ($user) {
        if ($user['banned_until'] && strtotime($user['banned_until']) > time()) {
            echo json_encode(['success' => false, 'message' => 'Ваш аккаунт заблокирован']);
            exit;
        }
        $_SESSION['temp_user'] = $user;
        echo json_encode(['success' => true, 'user' => $user]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Неверный код']);
    }
    exit;
}

if ($action === 'register') {
    $data = json_decode(file_get_contents('php://input'), true);
    $email = trim($data['email'] ?? '');
    $password = $data['password'] ?? '';
    $fullName = trim($data['full_name'] ?? '');
    $username = trim($data['username'] ?? '');
    
    if (strlen($password) < 4) {
        echo json_encode(['success' => false, 'message' => 'Пароль минимум 4 символа']);
        exit;
    }
    
    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
    $name = !empty($fullName) ? $fullName : explode('@', $email)[0];
    $userName = !empty($username) ? $username : explode('@', $email)[0];
    
    $stmt = $conn->prepare("UPDATE users SET password = ?, full_name = ?, username = ?, is_verified = 1, last_seen = NOW(), diamonds = 10 WHERE email = ?");
    $stmt->bind_param("ssss", $hashedPassword, $name, $userName, $email);
    $stmt->execute();
    
    $userStmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
    $userStmt->bind_param("s", $email);
    $userStmt->execute();
    $user = $userStmt->get_result()->fetch_assoc();
    $userId = $user['id'];
    
    $_SESSION['user_id'] = $userId;
    $_SESSION['user_email'] = $email;
    $_SESSION['user_name'] = $name;
    $_SESSION['user_username'] = $userName;
    
    $chatStmt = $conn->prepare("INSERT IGNORE INTO chat_participants (chat_id, user_id) VALUES (1, ?)");
    $chatStmt->bind_param("i", $userId);
    $chatStmt->execute();
    
    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'login') {
    $data = json_decode(file_get_contents('php://input'), true);
    $email = trim($data['email'] ?? '');
    $code = trim($data['code'] ?? '');
    
    $stmt = $conn->prepare("SELECT id, full_name, email, username, verify, last_seen, diamonds FROM users WHERE email = ? AND verification_code = ? AND is_verified = 1");
    $stmt->bind_param("ss", $email, $code);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    
    if ($user) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_email'] = $user['email'];
        $_SESSION['user_name'] = $user['full_name'] ?? $user['email'];
        $_SESSION['user_username'] = $user['username'];
        $_SESSION['user_verify'] = $user['verify'];
        
        $updateStmt = $conn->prepare("UPDATE users SET last_seen = NOW() WHERE id = ?");
        $updateStmt->bind_param("i", $user['id']);
        $updateStmt->execute();
        
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Неверный код']);
    }
    exit;
}

if ($action === 'check_auth') {
    if (isset($_SESSION['user_id']) && $_SESSION['user_id'] > 0) {
        echo json_encode(['authorized' => true]);
    } else {
        echo json_encode(['authorized' => false]);
    }
    exit;
}

if ($action === 'get_user') {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['success' => false]);
        exit;
    }
    
    $userId = $_SESSION['user_id'];
    $stmt = $conn->prepare("SELECT id, email, full_name, username, avatar, bio, verify, last_seen, diamonds, muted_until, banned_until FROM users WHERE id = ?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    
    if ($user) {
        echo json_encode(['success' => true, 'user' => $user]);
    } else {
        echo json_encode(['success' => false]);
    }
    exit;
}

if ($action === 'logout') {
    session_destroy();
    echo json_encode(['success' => true]);
    exit;
}

// ==================== ЧАТЫ ====================

if ($action === 'get_chats') {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode([]);
        exit;
    }
    $uid = $_SESSION['user_id'];
    $stmt = $conn->prepare("
        SELECT DISTINCT c.id, 
            CASE WHEN c.is_group = 0 THEN IFNULL(u.full_name, 'Unknown') ELSE c.name END as name,
            CASE WHEN c.is_group = 0 THEN u.username ELSE NULL END as username,
            CASE WHEN c.is_group = 0 THEN u.avatar ELSE NULL END as avatar,
            CASE WHEN c.is_group = 0 THEN u.verify ELSE 0 END as verify,
            (SELECT message FROM messages WHERE chat_id = c.id ORDER BY created_at DESC LIMIT 1) as last_message,
            (SELECT created_at FROM messages WHERE chat_id = c.id ORDER BY created_at DESC LIMIT 1) as last_time,
            (SELECT COUNT(*) FROM messages WHERE chat_id = c.id AND is_read = 0 AND sender_id != ?) as unread
        FROM chats c
        JOIN chat_participants cp ON c.id = cp.chat_id
        LEFT JOIN users u ON c.is_group = 0 AND u.id != ? AND u.id = cp.user_id
        WHERE cp.user_id = ?
        ORDER BY last_time DESC
    ");
    $stmt->bind_param("iii", $uid, $uid, $uid);
    $stmt->execute();
    $chats = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    echo json_encode($chats);
    exit;
}

if ($action === 'get_messages') {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode([]);
        exit;
    }
    $cid = intval($_GET['chat_id'] ?? 0);
    $uid = $_SESSION['user_id'];
    
    $participantCheck = $conn->prepare("SELECT id FROM chat_participants WHERE chat_id = ? AND user_id = ?");
    $participantCheck->bind_param("ii", $cid, $uid);
    $participantCheck->execute();
    if ($participantCheck->get_result()->num_rows === 0) {
        echo json_encode([]);
        exit;
    }
    
    $readStmt = $conn->prepare("UPDATE messages SET is_read = 1 WHERE chat_id = ? AND sender_id != ?");
    $readStmt->bind_param("ii", $cid, $uid);
    $readStmt->execute();
    
    $stmt = $conn->prepare("SELECT m.*, u.full_name as sender_name, u.username, u.avatar, u.verify FROM messages m JOIN users u ON m.sender_id = u.id WHERE m.chat_id = ? ORDER BY m.created_at ASC");
    $stmt->bind_param("i", $cid);
    $stmt->execute();
    $messages = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    echo json_encode($messages);
    exit;
}

if ($action === 'send_message') {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit;
    }
    
    $data = json_decode(file_get_contents('php://input'), true);
    $chatId = intval($data['chat_id'] ?? 0);
    $message = trim($data['message'] ?? '');
    $userId = $_SESSION['user_id'];
    
    if (empty($message)) {
        echo json_encode(['success' => false]);
        exit;
    }
    
    $participantCheck = $conn->prepare("SELECT id FROM chat_participants WHERE chat_id = ? AND user_id = ?");
    $participantCheck->bind_param("ii", $chatId, $userId);
    $participantCheck->execute();
    if ($participantCheck->get_result()->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'You are not a member of this chat']);
        exit;
    }
    
    $stmt = $conn->prepare("INSERT INTO messages (chat_id, sender_id, message, is_read) VALUES (?, ?, ?, 0)");
    $stmt->bind_param("iis", $chatId, $userId, $message);
    
    if ($stmt->execute()) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false]);
    }
    exit;
}

if ($action === 'create_chat') {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['success' => false]);
        exit;
    }
    
    $data = json_decode(file_get_contents('php://input'), true);
    $username = trim($data['username'] ?? '');
    $uid = $_SESSION['user_id'];
    
    $stmt = $conn->prepare("SELECT id, full_name, username FROM users WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $contact = $stmt->get_result()->fetch_assoc();
    
    if (!$contact) {
        echo json_encode(['success' => false, 'message' => 'Пользователь не найден']);
        exit;
    }
    
    if ($contact['id'] == $uid) {
        echo json_encode(['success' => false, 'message' => 'Нельзя создать чат с самим собой']);
        exit;
    }
    
    $checkStmt = $conn->prepare("
        SELECT c.id FROM chats c 
        JOIN chat_participants cp1 ON c.id = cp1.chat_id 
        JOIN chat_participants cp2 ON c.id = cp2.chat_id 
        WHERE c.is_group = 0 AND cp1.user_id = ? AND cp2.user_id = ?
    ");
    $checkStmt->bind_param("ii", $uid, $contact['id']);
    $checkStmt->execute();
    $existing = $checkStmt->get_result()->fetch_assoc();
    
    if ($existing) {
        echo json_encode(['success' => false, 'message' => 'Чат уже существует', 'chat_id' => $existing['id']]);
        exit;
    }
    
    $conn->begin_transaction();
    
    $chatStmt = $conn->prepare("INSERT INTO chats (name, is_group, created_by) VALUES (?, 0, ?)");
    $chatStmt->bind_param("si", $contact['full_name'], $uid);
    $chatStmt->execute();
    $chatId = $conn->insert_id;
    
    $partStmt = $conn->prepare("INSERT INTO chat_participants (chat_id, user_id) VALUES (?, ?)");
    $partStmt->bind_param("ii", $chatId, $uid);
    $partStmt->execute();
    $partStmt->bind_param("ii", $chatId, $contact['id']);
    $partStmt->execute();
    
    $conn->commit();
    
    echo json_encode(['success' => true, 'chat_id' => $chatId]);
    exit;
}

if ($action === 'search_users') {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode([]);
        exit;
    }
    $query = $_GET['q'] ?? '';
    $uid = $_SESSION['user_id'];
    $searchTerm = "%$query%";
    $stmt = $conn->prepare("SELECT id, full_name, username, avatar, verify, diamonds FROM users WHERE (username LIKE ? OR full_name LIKE ?) AND id != ? AND username NOT IN ('quickly', 'support') LIMIT 30");
    $stmt->bind_param("ssi", $searchTerm, $searchTerm, $uid);
    $stmt->execute();
    $users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    echo json_encode($users);
    exit;
}

// ==================== ПОДАРКИ ====================

if ($action === 'get_gifts') {
    $result = $conn->query("SELECT id, name, price, animation_url, nft FROM gifts ORDER BY price ASC");
    $gifts = [];
    while ($row = $result->fetch_assoc()) {
        $gifts[] = $row;
    }
    echo json_encode($gifts);
    exit;
}

if ($action === 'get_user_gifts') {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode([]);
        exit;
    }
    $user_id = $_SESSION['user_id'];
    $stmt = $conn->prepare("
        SELECT ug.id, ug.message, ug.created_at,
               g.id as gift_id, g.name, g.animation_url, g.price, g.nft,
               u.full_name as from_name, u.username as from_username
        FROM user_gifts ug
        JOIN gifts g ON ug.gift_id = g.id
        JOIN users u ON ug.from_user_id = u.id
        WHERE ug.to_user_id = ? AND ug.is_shown_in_profile = 1
        ORDER BY ug.created_at DESC
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $gifts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    echo json_encode($gifts);
    exit;
}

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
    $from_name = $_SESSION['user_name'];
    
    $giftResult = $conn->query("SELECT price, name, animation_url FROM gifts WHERE id = $gift_id");
    $gift = $giftResult->fetch_assoc();
    if (!$gift) {
        echo json_encode(['success' => false, 'message' => 'Gift not found']);
        exit;
    }
    $price = $gift['price'];
    $giftName = $gift['name'];
    
    $userResult = $conn->query("SELECT diamonds FROM users WHERE id = $from_id");
    $user = $userResult->fetch_assoc();
    if ($user['diamonds'] < $price) {
        echo json_encode(['success' => false, 'message' => 'Insufficient diamonds']);
        exit;
    }
    
    $toStmt = $conn->prepare("SELECT id, full_name, username FROM users WHERE username = ?");
    $toStmt->bind_param("s", $to_username);
    $toStmt->execute();
    $to = $toStmt->get_result()->fetch_assoc();
    if (!$to) {
        echo json_encode(['success' => false, 'message' => 'User not found']);
        exit;
    }
    
    $conn->begin_transaction();
    $conn->query("UPDATE users SET diamonds = diamonds - $price WHERE id = $from_id");
    
    $insertStmt = $conn->prepare("INSERT INTO user_gifts (gift_id, from_user_id, to_user_id, message) VALUES (?, ?, ?, ?)");
    $insertStmt->bind_param("iiis", $gift_id, $from_id, $to['id'], $message);
    $insertStmt->execute();
    
    $conn->commit();
    
    // Отправляем сообщение в чат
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
        $giftMessageText = "🎁 *Подарок!*\n\n*{$from_name}* отправил(а) вам подарок \"*{$giftName}*\"\n\n📝 Сообщение: {$message}";
        $msgStmt = $conn->prepare("INSERT INTO messages (chat_id, sender_id, message) VALUES (?, ?, ?)");
        $msgStmt->bind_param("iis", $chat['id'], $from_id, $giftMessageText);
        $msgStmt->execute();
    }
    
    echo json_encode(['success' => true, 'message' => 'Gift sent successfully']);
    exit;
}

if ($action === 'get_diamonds') {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['success' => false]);
        exit;
    }
    $user_id = $_SESSION['user_id'];
    $stmt = $conn->prepare("SELECT diamonds FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    echo json_encode(['success' => true, 'balance' => $user['diamonds'] ?? 0]);
    exit;
}

echo json_encode(['error' => 'Unknown action: ' . $action]);
?>