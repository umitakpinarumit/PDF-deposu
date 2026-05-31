<?php
require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
}

$db = getDB();

// Günlük tekil görüntüleme logu — yoksa oluştur
$db->exec("
    CREATE TABLE IF NOT EXISTS `fb_document_views` (
        `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `document_id` INT UNSIGNED NOT NULL,
        `user_id`     INT UNSIGNED NOT NULL,
        `viewed_date` DATE         NOT NULL,
        UNIQUE KEY `uniq_view` (`document_id`, `user_id`, `viewed_date`),
        INDEX (`document_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// Kullanıcı kimliğini çöz (token zorunlu değil — giriş yapmış olanlarda deduplicate edilir)
$auth   = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
$tok    = preg_match('/Bearer\s+(.+)/i', $auth, $m) ? trim($m[1]) : '';
$userId = null;
if ($tok) {
    $s = $db->prepare("SELECT user_id FROM fb_user_tokens WHERE token = :t AND expires_at > NOW()");
    $s->execute([':t' => $tok]);
    $userId = $s->fetchColumn() ?: null;
}

$body  = json_decode(file_get_contents('php://input'), true) ?? [];
$docId = (int)($body['document_id'] ?? 0);
if (!$docId) {
    jsonResponse(['success' => false, 'error' => 'Missing document_id'], 422);
}

$counted = false;

if ($userId) {
    // Giriş yapmış kullanıcı: aynı gün, aynı doküman → sadece 1 kez say
    $ins = $db->prepare(
        "INSERT IGNORE INTO `fb_document_views` (document_id, user_id, viewed_date)
         VALUES (:did, :uid, CURDATE())"
    );
    $ins->execute([':did' => $docId, ':uid' => $userId]);
    $counted = $ins->rowCount() > 0;
} else {
    // Oturum açmamış: her açılışı say
    $counted = true;
}

if ($counted) {
    $db->prepare("UPDATE `fb_documents` SET view_count = view_count + 1 WHERE id = :id")
       ->execute([':id' => $docId]);
}

jsonResponse(['success' => true, 'counted' => $counted]);
