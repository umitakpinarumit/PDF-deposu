<?php
require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    jsonResponse(['ok' => true]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
}

$body    = json_decode(file_get_contents('php://input'), true) ?? [];
$idToken = trim($body['id_token'] ?? '');

if (!$idToken) {
    jsonResponse(['success' => false, 'errors' => ['ID token gerekli']], 422);
}

// ── Google ID token doğrula (cURL) ───────────────────────────────────────────

$ch = curl_init('https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($idToken));
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 8,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_USERAGENT      => 'YokDilApp/1.0',
]);
$raw     = curl_exec($ch);
$curlErr = curl_error($ch);
curl_close($ch);

if ($raw === false || $curlErr) {
    jsonResponse(['success' => false, 'errors' => ['Google sunucusuna erişilemiyor: ' . $curlErr]], 503);
}

$gData = json_decode($raw, true);

if (empty($gData['sub']) || !empty($gData['error'])) {
    jsonResponse(['success' => false, 'errors' => ['Geçersiz Google token']], 401);
}

$googleId = $gData['sub'];
$email    = strtolower(trim($gData['email']   ?? ''));
$name     = trim($gData['name'] ?? ($gData['given_name'] ?? $email));

if (!$email) {
    jsonResponse(['success' => false, 'errors' => ['Google hesabından e-posta alınamadı']], 422);
}

$db = getDB();

// ── google_id sütununu yoksa ekle (ilk çalıştırmada) ─────────────────────────
try {
    $db->exec("ALTER TABLE `fb_users` ADD COLUMN `google_id` VARCHAR(255) NULL UNIQUE AFTER `email`");
} catch (PDOException $e) { /* zaten var */ }

try {
    $db->exec("ALTER TABLE `fb_users` MODIFY `password_hash` VARCHAR(255) NULL");
} catch (PDOException $e) { /* zaten nullable */ }

// ── Kullanıcıyı google_id veya email ile bul ──────────────────────────────────

$stmt = $db->prepare(
    "SELECT id, name, email, google_id, is_active FROM `fb_users`
     WHERE google_id = :gid OR email = :email
     LIMIT 1"
);
$stmt->execute([':gid' => $googleId, ':email' => $email]);
$user = $stmt->fetch();

if ($user) {
    if (!$user['is_active']) {
        jsonResponse(['success' => false, 'errors' => ['Hesabınız askıya alınmış']], 403);
    }

    // google_id yoksa güncelle (email ile eşleşen mevcut kullanıcı)
    if (!$user['google_id']) {
        $db->prepare("UPDATE `fb_users` SET google_id = :gid WHERE id = :id")
           ->execute([':gid' => $googleId, ':id' => $user['id']]);
    }

    $userId = (int)$user['id'];

} else {
    // Yeni kullanıcı oluştur
    $stmt = $db->prepare(
        "INSERT INTO `fb_users` (name, email, google_id)
         VALUES (:name, :email, :gid)"
    );
    $stmt->execute([':name' => $name, ':email' => $email, ':gid' => $googleId]);
    $userId = (int)$db->lastInsertId();
}

// ── Token üret ────────────────────────────────────────────────────────────────
$token    = bin2hex(random_bytes(32));
$expires  = date('Y-m-d H:i:s', strtotime('+30 days'));
$deviceId = $body['device_id'] ?? null;

$db->prepare(
    "INSERT INTO `fb_user_tokens` (user_id, token, device_id, expires_at)
     VALUES (:uid, :token, :did, :exp)"
)->execute([':uid' => $userId, ':token' => $token, ':did' => $deviceId, ':exp' => $expires]);

$db->prepare("UPDATE `fb_users` SET last_login = NOW() WHERE id = :id")
   ->execute([':id' => $userId]);

// ── Profil veriyi çek ─────────────────────────────────────────────────────────
$profile = $db->prepare("SELECT id, name, email FROM `fb_users` WHERE id = :id");
$profile->execute([':id' => $userId]);
$userData = $profile->fetch();

jsonResponse([
    'success' => true,
    'user'    => [
        'id'    => (int)$userData['id'],
        'name'  => $userData['name'],
        'email' => $userData['email'],
    ],
    'token'   => $token,
]);
