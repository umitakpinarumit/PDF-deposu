<?php
require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
}

$body = json_decode(file_get_contents('php://input'), true) ?? [];
$name     = trim($body['name']     ?? '');
$email    = trim($body['email']    ?? '');
$password = trim($body['password'] ?? '');

// Validation
$errors = [];
if (strlen($name) < 2)                     $errors[] = 'İsim en az 2 karakter olmalı';
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Geçerli bir e-posta girin';
if (strlen($password) < 6)                 $errors[] = 'Şifre en az 6 karakter olmalı';
if (!empty($errors)) {
    jsonResponse(['success' => false, 'errors' => $errors], 422);
}

$db = getDB();

// Check duplicate
$stmt = $db->prepare("SELECT id FROM `fb_users` WHERE email = :email");
$stmt->execute([':email' => $email]);
if ($stmt->fetchColumn()) {
    jsonResponse(['success' => false, 'errors' => ['Bu e-posta zaten kayıtlı']], 409);
}

// Insert user
$hash = password_hash($password, PASSWORD_BCRYPT);
$stmt = $db->prepare(
    "INSERT INTO `fb_users` (name, email, password_hash) VALUES (:name, :email, :hash)"
);
$stmt->execute([':name' => $name, ':email' => $email, ':hash' => $hash]);
$userId = (int)$db->lastInsertId();

// Generate token (30 days)
$token    = bin2hex(random_bytes(32));
$expires  = date('Y-m-d H:i:s', strtotime('+30 days'));
$deviceId = $body['device_id'] ?? null;

$stmt = $db->prepare(
    "INSERT INTO `fb_user_tokens` (user_id, token, device_id, expires_at)
     VALUES (:uid, :token, :did, :exp)"
);
$stmt->execute([':uid' => $userId, ':token' => $token, ':did' => $deviceId, ':exp' => $expires]);

// Update last_login
$db->prepare("UPDATE `fb_users` SET last_login = NOW() WHERE id = :id")
   ->execute([':id' => $userId]);

jsonResponse([
    'success' => true,
    'user'    => ['id' => $userId, 'name' => $name, 'email' => $email],
    'token'   => $token,
], 201);
