<?php
require_once 'config.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Not logged in']);
    exit;
}

$chat_id = $_GET['chat_id'] ?? 0;
$user_id = $_SESSION['user_id'];

$checkStmt = $conn->prepare("SELECT id FROM chat_participants WHERE chat_id = ? AND user_id = ?");
$checkStmt->bind_param("ii", $chat_id, $user_id);
$checkStmt->execute();
if ($checkStmt->get_result()->num_rows === 0) {
    echo json_encode(['success' => false, 'error' => 'Not a participant']);
    exit;
}

$stmt = $conn->prepare("
    SELECT u.id, u.full_name, u.username, u.avatar, u.verify, u.premium, u.banned_until
    FROM users u
    JOIN chat_participants cp ON u.id = cp.user_id
    WHERE cp.chat_id = ? AND cp.user_id != ?
    LIMIT 1
");
$stmt->bind_param("ii", $chat_id, $user_id);
$stmt->execute();
$result = $stmt->get_result();
$contact = $result->fetch_assoc();

if ($contact) {
    $displayName = '';
    
    if (!empty($contact['full_name']) && $contact['full_name'] !== 'Unknown' && $contact['full_name'] !== null) {
        $displayName = $contact['full_name'];
    } elseif (!empty($contact['username'])) {
        $displayName = $contact['username'];
    } else {
        $displayName = 'Пользователь';
    }
    
    $isBanned = ($contact['banned_until'] && strtotime($contact['banned_until']) > time());
    if ($isBanned) {
        $displayName = '🚫 ' . $displayName;
    }
    
    echo json_encode([
        'success' => true,
        'id' => $contact['id'],
        'name' => $displayName,
        'full_name' => $contact['full_name'],
        'username' => $contact['username'],
        'avatar' => $contact['avatar'],
        'verify' => $contact['verify'] ? true : false,
        'premium' => $contact['premium'] ? true : false,
        'is_banned' => $isBanned
    ]);
} else {
    echo json_encode([
        'success' => false,
        'id' => null,
        'name' => 'Пользователь',
        'full_name' => null,
        'username' => null,
        'avatar' => null,
        'verify' => false,
        'premium' => false,
        'is_banned' => false
    ]);
}
?>