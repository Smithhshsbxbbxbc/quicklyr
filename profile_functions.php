<?php
session_start();
error_reporting(0);
ini_set('display_errors', 0);

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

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

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// ==================== PROFILE FUNCTIONS ====================

if ($action === 'get_profile') {
    $username = $_GET['username'] ?? '';
    
    if (empty($username)) {
        if (!isset($_SESSION['user_id'])) {
            echo json_encode(['error' => 'Not logged in']);
            exit;
        }
        $userId = $_SESSION['user_id'];
        $stmt = $conn->prepare("SELECT id, email, full_name, username, avatar, bio, verify, diamonds, created_at FROM users WHERE id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        
        if ($user) {
            echo json_encode([
                'success' => true,
                'is_owner' => true,
                'user' => $user
            ]);
        } else {
            echo json_encode(['error' => 'User not found']);
        }
        exit;
    }
    
    $stmt = $conn->prepare("SELECT id, email, full_name, username, avatar, bio, verify, diamonds, created_at FROM users WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    
    if ($user) {
        $isOwner = (isset($_SESSION['user_id']) && $_SESSION['user_id'] == $user['id']);
        echo json_encode([
            'success' => true,
            'is_owner' => $isOwner,
            'user' => $user
        ]);
    } else {
        echo json_encode(['error' => 'User not found']);
    }
    exit;
}

if ($action === 'get_user_gifts_public') {
    $userId = $_GET['user_id'] ?? 0;
    
    if (!$userId) {
        echo json_encode([]);
        exit;
    }
    
    $stmt = $conn->prepare("
        SELECT ug.id, ug.message, ug.created_at, 
               g.id as gift_id, g.name, g.animation_url, g.preview_url, g.price,
               u.full_name as from_name, u.username as from_username, u.avatar as from_avatar
        FROM user_gifts ug
        JOIN gifts g ON ug.gift_id = g.id
        JOIN users u ON ug.from_user_id = u.id
        WHERE ug.to_user_id = ? AND ug.is_shown_in_profile = 1
        ORDER BY ug.created_at DESC
        LIMIT 30
    ");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $gifts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    
    echo json_encode($gifts);
    exit;
}

if ($action === 'get_my_gifts') {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode([]);
        exit;
    }
    
    $userId = $_SESSION['user_id'];
    $stmt = $conn->prepare("
        SELECT ug.id, ug.message, ug.created_at, ug.is_shown_in_profile,
               g.id as gift_id, g.name, g.animation_url, g.preview_url, g.price,
               u.full_name as from_name, u.username as from_username, u.avatar as from_avatar
        FROM user_gifts ug
        JOIN gifts g ON ug.gift_id = g.id
        JOIN users u ON ug.from_user_id = u.id
        WHERE ug.to_user_id = ?
        ORDER BY ug.created_at DESC
    ");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $gifts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    
    echo json_encode($gifts);
    exit;
}

if ($action === 'update_profile_info') {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['success' => false, 'message' => 'Not logged in']);
        exit;
    }
    
    $data = json_decode(file_get_contents('php://input'), true);
    $fullName = trim($data['full_name'] ?? '');
    $username = trim($data['username'] ?? '');
    $bio = trim($data['bio'] ?? '');
    $userId = $_SESSION['user_id'];
    
    if (empty($username)) {
        echo json_encode(['success' => false, 'message' => 'Username is required']);
        exit;
    }
    
    $checkStmt = $conn->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
    $checkStmt->bind_param("si", $username, $userId);
    $checkStmt->execute();
    if ($checkStmt->get_result()->num_rows > 0) {
        echo json_encode(['success' => false, 'message' => 'Username already taken']);
        exit;
    }
    
    $stmt = $conn->prepare("UPDATE users SET full_name = ?, username = ?, bio = ? WHERE id = ?");
    $stmt->bind_param("sssi", $fullName, $username, $bio, $userId);
    
    if ($stmt->execute()) {
        $_SESSION['user_name'] = $fullName;
        $_SESSION['user_username'] = $username;
        echo json_encode(['success' => true, 'message' => 'Profile updated']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Update failed']);
    }
    exit;
}

if ($action === 'upload_avatar_profile') {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['success' => false, 'message' => 'Not logged in']);
        exit;
    }
    
    if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === 0) {
        $allowed = ['jpg', 'jpeg', 'png', 'gif'];
        $ext = strtolower(pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION));
        
        if (!in_array($ext, $allowed)) {
            echo json_encode(['success' => false, 'message' => 'Invalid format']);
            exit;
        }
        
        if (!file_exists('ava')) {
            mkdir('ava', 0777, true);
        }
        
        $filename = 'ava/' . $_SESSION['user_id'] . '_' . time() . '.' . $ext;
        
        if (move_uploaded_file($_FILES['avatar']['tmp_name'], $filename)) {
            $stmt = $conn->prepare("UPDATE users SET avatar = ? WHERE id = ?");
            $stmt->bind_param("si", $filename, $_SESSION['user_id']);
            $stmt->execute();
            echo json_encode(['success' => true, 'avatar' => $filename]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Upload failed']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'No file']);
    }
    exit;
}

if ($action === 'hide_profile_gift') {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['success' => false]);
        exit;
    }
    
    $data = json_decode(file_get_contents('php://input'), true);
    $giftId = $data['gift_id'] ?? 0;
    $userId = $_SESSION['user_id'];
    
    $stmt = $conn->prepare("UPDATE user_gifts SET is_shown_in_profile = 0 WHERE id = ? AND to_user_id = ?");
    $stmt->bind_param("ii", $giftId, $userId);
    $stmt->execute();
    
    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'sell_profile_gift') {
    if (!isset($_SESSION['user_id'])) {
        echo json_encode(['success' => false, 'message' => 'Not logged in']);
        exit;
    }
    
    $data = json_decode(file_get_contents('php://input'), true);
    $giftId = $data['gift_id'] ?? 0;
    $userId = $_SESSION['user_id'];
    
    // Получаем информацию о подарке
    $giftStmt = $conn->prepare("
        SELECT ug.id, g.price, ug.is_collectible 
        FROM user_gifts ug
        JOIN gifts g ON ug.gift_id = g.id
        WHERE ug.id = ? AND ug.to_user_id = ? AND ug.is_shown_in_profile = 1
    ");
    $giftStmt->bind_param("ii", $giftId, $userId);
    $giftStmt->execute();
    $gift = $giftStmt->get_result()->fetch_assoc();
    
    if (!$gift) {
        echo json_encode(['success' => false, 'message' => 'Gift not found']);
        exit;
    }
    
    $refund = floor($gift['price'] * 0.7);
    
    $conn->begin_transaction();
    
    // Удаляем подарок
    $delStmt = $conn->prepare("DELETE FROM user_gifts WHERE id = ?");
    $delStmt->bind_param("i", $gift['id']);
    $delStmt->execute();
    
    // Возвращаем алмазы
    $updateStmt = $conn->prepare("UPDATE users SET diamonds = diamonds + ? WHERE id = ?");
    $updateStmt->bind_param("ii", $refund, $userId);
    $updateStmt->execute();
    
    // Записываем транзакцию
    $transStmt = $conn->prepare("INSERT INTO diamond_transactions (to_user_id, amount, type, reference_id) VALUES (?, ?, 'gift_sold', ?)");
    $transStmt->bind_param("iii", $userId, $refund, $gift['id']);
    $transStmt->execute();
    
    $conn->commit();
    
    addLog($userId, "gift_sold", "Sold gift ID $giftId for $refund diamonds");
    
    echo json_encode(['success' => true, 'refund' => $refund]);
    exit;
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

echo json_encode(['error' => 'Unknown action: ' . $action]);
?>