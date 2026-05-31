<?php
require_once 'config.php';

$db = getDB();

// fb_favorites tablosunu yoksa oluştur
$db->exec("
    CREATE TABLE IF NOT EXISTS `fb_favorites` (
        `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `user_id`     INT UNSIGNED NOT NULL,
        `document_id` INT UNSIGNED NOT NULL,
        `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY `uniq_fav` (`user_id`, `document_id`),
        INDEX (`user_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// Auth
$auth   = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
$tok    = preg_match('/Bearer\s+(.+)/i', $auth, $m) ? trim($m[1]) : '';
if (!$tok) jsonResponse(['success' => false, 'error' => 'Unauthorized'], 401);

$stmt = $db->prepare("SELECT user_id FROM fb_user_tokens WHERE token = :t AND expires_at > NOW()");
$stmt->execute([':t' => $tok]);
$userId = $stmt->fetchColumn();
if (!$userId) jsonResponse(['success' => false, 'error' => 'Invalid token'], 401);
$userId = (int)$userId;

$method = $_SERVER['REQUEST_METHOD'];

// ── GET: kullanıcının favori doküman ID'lerini döndür ─────────────────────────
if ($method === 'GET') {
    $rows = $db->prepare("SELECT document_id FROM fb_favorites WHERE user_id = :uid ORDER BY created_at DESC");
    $rows->execute([':uid' => $userId]);
    $ids  = array_map('intval', $rows->fetchAll(PDO::FETCH_COLUMN));
    jsonResponse(['success' => true, 'data' => $ids]);
}

// ── POST: favori ekle ─────────────────────────────────────────────────────────
if ($method === 'POST') {
    $body  = json_decode(file_get_contents('php://input'), true) ?? [];
    $docId = (int)($body['document_id'] ?? 0);
    if (!$docId) jsonResponse(['success' => false, 'error' => 'Missing document_id'], 422);

    $db->prepare("INSERT IGNORE INTO fb_favorites (user_id, document_id) VALUES (:uid, :did)")
       ->execute([':uid' => $userId, ':did' => $docId]);
    jsonResponse(['success' => true]);
}

// ── DELETE: favori kaldır ─────────────────────────────────────────────────────
if ($method === 'DELETE') {
    $body  = json_decode(file_get_contents('php://input'), true) ?? [];
    $docId = (int)($body['document_id'] ?? $_GET['document_id'] ?? 0);
    if (!$docId) jsonResponse(['success' => false, 'error' => 'Missing document_id'], 422);

    $db->prepare("DELETE FROM fb_favorites WHERE user_id = :uid AND document_id = :did")
       ->execute([':uid' => $userId, ':did' => $docId]);
    jsonResponse(['success' => true]);
}

jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
