<?php
require_once 'config.php';
requireLogin();

header('Content-Type: application/json; charset=utf-8');

$db   = db();
$body = json_decode(file_get_contents('php://input'), true) ?? [];

$title    = trim($body['title']    ?? '');
$message  = trim($body['message']  ?? '');
$data     = $body['data']          ?? [];   // ekstra payload (örn. {"screen":"exams"})

if (!$title || !$message) {
    echo json_encode(['success' => false, 'error' => 'Başlık ve mesaj zorunlu']);
    exit;
}

// Tüm push token'ları çek
$rows = $db->query("SELECT token FROM fb_push_tokens")->fetchAll(PDO::FETCH_COLUMN);

if (empty($rows)) {
    // Geçmiş kaydı yine de tut
    logNotification($db, $title, $message, 0, 0);
    echo json_encode(['success' => true, 'sent' => 0, 'failed' => 0]);
    exit;
}

// Expo Push API — 100'lük batch'ler
$chunks = array_chunk($rows, 100);
$sent = 0; $failed = 0;

foreach ($chunks as $chunk) {
    $messages = array_map(fn($tok) => [
        'to'    => $tok,
        'title' => $title,
        'body'  => $message,
        'sound' => 'default',
        'data'  => $data,
    ], $chunk);

    $ch = curl_init('https://exp.host/--/api/v2/push/send');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($messages),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Accept: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
    ]);
    $resp = curl_exec($ch);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($err) { $failed += count($chunk); continue; }

    $json = json_decode($resp, true);
    foreach (($json['data'] ?? []) as $item) {
        $item['status'] === 'ok' ? $sent++ : $failed++;
    }
}

// Geçmiş tablosuna yaz
logNotification($db, $title, $message, $sent, $failed);

echo json_encode(['success' => true, 'sent' => $sent, 'failed' => $failed]);

// ─────────────────────────────────────────────────────────────────────────────
function logNotification(PDO $db, string $title, string $body, int $sent, int $failed): void {
    static $tableCreated = false;
    if (!$tableCreated) {
        $db->exec("
        CREATE TABLE IF NOT EXISTS `fb_notifications_log` (
            `id`         INT          NOT NULL AUTO_INCREMENT,
            `title`      VARCHAR(200) NOT NULL,
            `body`       TEXT         NOT NULL,
            `sent`       INT          NOT NULL DEFAULT 0,
            `failed`     INT          NOT NULL DEFAULT 0,
            `created_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $tableCreated = true;
    }
    $db->prepare("INSERT INTO fb_notifications_log (title, body, sent, failed) VALUES (:t,:b,:s,:f)")
       ->execute([':t'=>$title,':b'=>$body,':s'=>$sent,':f'=>$failed]);
}
