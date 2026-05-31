<?php
require_once 'config.php';

$db     = getDB();
$method = $_SERVER['REQUEST_METHOD'];

// Tablo ve eksik kolon auto-create
$db->exec("CREATE TABLE IF NOT EXISTS `fb_study_history` (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    user_id      INT NOT NULL,
    document_id  INT NOT NULL,
    duration_sec INT NOT NULL DEFAULT 0,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX(user_id),
    INDEX(document_id)
)");
// Eski şemada created_at yoksa ekle
$chk = $db->query("SHOW COLUMNS FROM `fb_study_history` LIKE 'created_at'");
if ($chk->rowCount() === 0) {
    $db->exec("ALTER TABLE `fb_study_history` ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP");
}

// ── POST: çalışma süresi kaydet ───────────────────────────────────────────────
if ($method === 'POST') {
    $auth  = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    $token = '';
    if (preg_match('/Bearer\s+(.+)/i', $auth, $m)) {
        $token = trim($m[1]);
    }
    if (!$token) {
        jsonResponse(['success' => false, 'error' => 'Unauthorized'], 401);
    }

    $stmt = $db->prepare(
        "SELECT user_id FROM fb_user_tokens WHERE token = :t AND expires_at > NOW()"
    );
    $stmt->execute([':t' => $token]);
    $userId = $stmt->fetchColumn();
    if (!$userId) {
        jsonResponse(['success' => false, 'error' => 'Invalid token'], 401);
    }

    $body        = json_decode(file_get_contents('php://input'), true) ?? [];
    $documentId  = (int)($body['document_id'] ?? 0);
    $durationSec = (int)($body['duration_sec'] ?? 0);

    if (!$documentId || $durationSec < 5) {
        jsonResponse(['success' => false, 'error' => 'Geçersiz veri'], 422);
    }

    // Bugün aynı doküman için kayıt varsa güncelle, yoksa ekle
    $existing = $db->prepare(
        "SELECT id, duration_sec FROM fb_study_history
         WHERE user_id = :u AND document_id = :d AND DATE(created_at) = CURDATE()"
    );
    $existing->execute([':u' => $userId, ':d' => $documentId]);
    $row = $existing->fetch();

    if ($row) {
        $db->prepare(
            "UPDATE fb_study_history SET duration_sec = duration_sec + :dur WHERE id = :id"
        )->execute([':dur' => $durationSec, ':id' => $row['id']]);
    } else {
        $db->prepare(
            "INSERT INTO fb_study_history (user_id, document_id, duration_sec) VALUES (:u, :d, :dur)"
        )->execute([':u' => $userId, ':d' => $documentId, ':dur' => $durationSec]);
    }

    jsonResponse(['success' => true]);
}

jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
