<?php
require_once 'config.php';
header('Content-Type: application/json');

// Admin session veya setup token ile erişim
$auth     = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
$setupTok = preg_match('/Bearer\s+(.+)/i', $auth, $m) ? trim($m[1]) : '';
$isSetup  = ($setupTok === 'yokdil_setup_2025');

if (!$isSetup) {
    requireLogin(); // admin session kontrolü
}

$db  = db();
$log = [];

// ── 1. view_count: sahte seed'i temizle, gerçek study_history'den doldur ──────
$db->exec("UPDATE fb_documents SET view_count = 0");
$log[] = 'view_count sıfırlandı';

// Her dokümana kaç farklı kullanıcı baktıysa onu yaz
$rows = $db->query(
    "SELECT document_id, COUNT(DISTINCT user_id) AS cnt
     FROM fb_study_history
     GROUP BY document_id"
)->fetchAll(PDO::FETCH_ASSOC);

foreach ($rows as $r) {
    $db->prepare("UPDATE fb_documents SET view_count = :cnt WHERE id = :id")
       ->execute([':cnt' => (int)$r['cnt'], ':id' => (int)$r['document_id']]);
}
$log[] = 'view_count study_history\'den güncellendi: ' . count($rows) . ' doküman';

// Ayrıca fb_document_views tablosunu da temizle (yanlış sayımlar olabilir)
try {
    $db->exec("TRUNCATE TABLE fb_document_views");
    $log[] = 'fb_document_views temizlendi (gerçek takip sıfırdan başlıyor)';
} catch (Exception $e) {
    $log[] = 'fb_document_views yok, atlandı';
}

// ── 2. file_size: yüklü PDF'lerin gerçek boyutunu diskten oku ────────────────
$pdfDir = dirname(__DIR__) . '/pdfs';
$docs   = $db->query(
    "SELECT id, file_url, file_size FROM fb_documents WHERE file_url IS NOT NULL AND file_url != ''"
)->fetchAll(PDO::FETCH_ASSOC);

$updatedSize = 0;
$notFound    = 0;

foreach ($docs as $doc) {
    $filename = basename((string)parse_url($doc['file_url'], PHP_URL_PATH));
    $path     = $pdfDir . '/' . $filename;

    if (!file_exists($path)) {
        $notFound++;
        continue;
    }

    $bytes    = filesize($path);
    $fileSize = $bytes < 1024 * 1024
        ? round($bytes / 1024) . ' KB'
        : round($bytes / 1024 / 1024, 1) . ' MB';

    $db->prepare("UPDATE fb_documents SET file_size = :fs WHERE id = :id")
       ->execute([':fs' => $fileSize, ':id' => $doc['id']]);
    $updatedSize++;
}

$log[] = "file_size güncellendi: $updatedSize doküman";
if ($notFound) $log[] = "Disk'te bulunamayan PDF: $notFound (file_url var ama dosya yok)";

// ── 3. PDF'i olmayan dokümanların file_size'ını temizle ──────────────────────
$db->exec("UPDATE fb_documents SET file_size = NULL WHERE file_url IS NULL OR file_url = ''");
$log[] = 'PDF\'siz dokümanlarda file_size temizlendi';

echo json_encode(['success' => true, 'log' => $log], JSON_UNESCAPED_UNICODE);
