<?php
require_once 'config.php';

$db     = getDB();
$method = $_SERVER['REQUEST_METHOD'];

// fb_share_links tablosunu yoksa oluştur
$db->exec("
    CREATE TABLE IF NOT EXISTS `fb_share_links` (
        `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `token`       CHAR(40)      NOT NULL UNIQUE,
        `document_id` INT UNSIGNED  NOT NULL,
        `expires_at`  DATETIME      NOT NULL,
        `click_count` INT UNSIGNED  NOT NULL DEFAULT 0,
        `created_at`  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX(`token`),
        INDEX(`document_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// ── POST: yeni link oluştur ────────────────────────────────────────────────────
if ($method === 'POST') {
    // Auth
    $auth  = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    $token_str = str_starts_with($auth, 'Bearer ') ? substr($auth, 7) : '';
    if (!$token_str) {
        jsonResponse(['success' => false, 'error' => 'Unauthorized'], 401);
    }

    $stmt = $db->prepare("SELECT id FROM `fb_users` WHERE token = :t AND is_active = 1");
    $stmt->execute([':t' => $token_str]);
    if (!$stmt->fetchColumn()) {
        jsonResponse(['success' => false, 'error' => 'Unauthorized'], 401);
    }

    $body   = json_decode(file_get_contents('php://input'), true) ?? [];
    $docId  = (int)($body['document_id'] ?? 0);
    if (!$docId) {
        jsonResponse(['success' => false, 'error' => 'Missing document_id'], 422);
    }

    // Doküman var mı?
    $check = $db->prepare("SELECT id FROM `fb_documents` WHERE id = :id AND is_active = 1");
    $check->execute([':id' => $docId]);
    if (!$check->fetchColumn()) {
        jsonResponse(['success' => false, 'error' => 'Document not found'], 404);
    }

    // Eski aktif link var mı? (aynı belgeden 5 dk içinde oluşturulmuşsa tekrar kullan)
    $existing = $db->prepare(
        "SELECT token FROM `fb_share_links`
         WHERE document_id = :did AND expires_at > NOW() AND created_at > DATE_SUB(NOW(), INTERVAL 5 MINUTE)
         ORDER BY created_at DESC LIMIT 1"
    );
    $existing->execute([':did' => $docId]);
    $existingToken = $existing->fetchColumn();

    if ($existingToken) {
        $shareToken = $existingToken;
    } else {
        $shareToken = bin2hex(random_bytes(20)); // 40 karakter hex
        $ins = $db->prepare(
            "INSERT INTO `fb_share_links` (token, document_id, expires_at)
             VALUES (:tok, :did, DATE_ADD(NOW(), INTERVAL 48 HOUR))"
        );
        $ins->execute([':tok' => $shareToken, ':did' => $docId]);
    }

    $shareUrl = 'https://euprathessoft.com/yokdil-api/s.php?t=' . $shareToken;
    jsonResponse(['success' => true, 'url' => $shareUrl, 'expires_in_hours' => 48]);
}

// ── DELETE: linki iptal et ─────────────────────────────────────────────────────
if ($method === 'DELETE') {
    $t = trim($_GET['t'] ?? '');
    if (!$t) jsonResponse(['success' => false, 'error' => 'Missing token'], 422);
    $db->prepare("DELETE FROM `fb_share_links` WHERE token = :t")->execute([':t' => $t]);
    jsonResponse(['success' => true]);
}

jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
