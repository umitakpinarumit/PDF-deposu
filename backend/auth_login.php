<?php
require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
}

$body     = json_decode(file_get_contents('php://input'), true) ?? [];
$email    = trim($body['email']    ?? '');
$password = trim($body['password'] ?? '');

if (!$email || !$password) {
    jsonResponse(['success' => false, 'errors' => ['E-posta ve şifre gerekli']], 422);
}

$db = getDB();

// Fetch user
$stmt = $db->prepare(
    "SELECT id, name, email, password_hash, is_active FROM `fb_users` WHERE email = :email"
);
$stmt->execute([':email' => $email]);
$user = $stmt->fetch();

if (!$user || !password_verify($password, $user['password_hash'])) {
    jsonResponse(['success' => false, 'errors' => ['E-posta veya şifre hatalı']], 401);
}

if (!$user['is_active']) {
    jsonResponse(['success' => false, 'errors' => ['Hesabınız askıya alınmış']], 403);
}

// Delete old tokens for this device (optional cleanup)
$deviceId = $body['device_id'] ?? null;
if ($deviceId) {
    $db->prepare("DELETE FROM `fb_user_tokens` WHERE user_id = :uid AND device_id = :did")
       ->execute([':uid' => $user['id'], ':did' => $deviceId]);
}

// Generate fresh token
$token   = bin2hex(random_bytes(32));
$expires = date('Y-m-d H:i:s', strtotime('+30 days'));

$db->prepare(
    "INSERT INTO `fb_user_tokens` (user_id, token, device_id, expires_at)
     VALUES (:uid, :token, :did, :exp)"
)->execute([':uid' => $user['id'], ':token' => $token, ':did' => $deviceId, ':exp' => $expires]);

$db->prepare("UPDATE `fb_users` SET last_login = NOW() WHERE id = :id")
   ->execute([':id' => $user['id']]);

jsonResponse([
    'success' => true,
    'user'    => ['id' => (int)$user['id'], 'name' => $user['name'], 'email' => $user['email']],
    'token'   => $token,
]);
