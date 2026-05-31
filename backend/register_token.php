<?php
require_once 'config.php';

$db = getDB();

// Tablo yoksa oluştur
$db->exec("
CREATE TABLE IF NOT EXISTS `fb_push_tokens` (
    `id`         INT          NOT NULL AUTO_INCREMENT,
    `user_id`    INT          NULL DEFAULT NULL,
    `token`      VARCHAR(255) NOT NULL,
    `platform`   VARCHAR(10)  NOT NULL DEFAULT 'unknown',
    `updated_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_token` (`token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
}

$body     = json_decode(file_get_contents('php://input'), true) ?? [];
$pushToken = trim($body['push_token'] ?? '');
$platform  = in_array($body['platform'] ?? '', ['ios','android']) ? $body['platform'] : 'unknown';

if (!$pushToken || !str_starts_with($pushToken, 'ExponentPushToken[')) {
    jsonResponse(['success' => false, 'error' => 'Invalid push token'], 422);
}

// Opsiyonel kullanıcı eşleştirmesi
$userId = null;
$authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
if (preg_match('/Bearer\s+(.+)/i', $authHeader, $m)) {
    $ts = $db->prepare("SELECT user_id FROM fb_user_tokens WHERE token=:t AND expires_at>NOW()");
    $ts->execute([':t' => trim($m[1])]);
    $userId = $ts->fetchColumn() ?: null;
}

$db->prepare("
    INSERT INTO fb_push_tokens (user_id, token, platform)
    VALUES (:uid, :tok, :plt)
    ON DUPLICATE KEY UPDATE user_id=:uid2, platform=:plt2, updated_at=NOW()
")->execute([
    ':uid'  => $userId,
    ':tok'  => $pushToken,
    ':plt'  => $platform,
    ':uid2' => $userId,
    ':plt2' => $platform,
]);

jsonResponse(['success' => true]);
