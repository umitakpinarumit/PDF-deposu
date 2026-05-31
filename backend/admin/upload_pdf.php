<?php
require_once 'config.php';
requireLogin();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success'=>false,'error'=>'Method not allowed']); exit;
}

$docId = (int)($_POST['doc_id'] ?? 0);
if (!$docId) { echo json_encode(['success'=>false,'error'=>'doc_id gerekli']); exit; }

if (empty($_FILES['pdf']) || $_FILES['pdf']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success'=>false,'error'=>'Dosya yüklenemedi: ' . ($_FILES['pdf']['error'] ?? 'bilinmiyor')]); exit;
}

$file = $_FILES['pdf'];

// Sadece PDF kabul et
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mime  = finfo_file($finfo, $file['tmp_name']);
finfo_close($finfo);
if ($mime !== 'application/pdf') {
    echo json_encode(['success'=>false,'error'=>'Sadece PDF dosyaları kabul edilir']); exit;
}

// Max 50 MB
if ($file['size'] > 50 * 1024 * 1024) {
    echo json_encode(['success'=>false,'error'=>'Dosya 50 MB limitini aşıyor']); exit;
}

// Kayıt dizini
$pdfDir = dirname(__DIR__) . '/pdfs';
if (!is_dir($pdfDir)) mkdir($pdfDir, 0755, true);

// Benzersiz dosya adı
$ext      = 'pdf';
$filename = 'doc_' . $docId . '_' . time() . '.' . $ext;
$destPath = $pdfDir . '/' . $filename;

if (!move_uploaded_file($file['tmp_name'], $destPath)) {
    echo json_encode(['success'=>false,'error'=>'Dosya kaydedilemedi']); exit;
}

// Eski PDF varsa sil
$db   = db();
$old  = $db->prepare("SELECT file_url FROM fb_documents WHERE id=:id")->execute([':id'=>$docId]);
$row  = $db->query("SELECT file_url FROM fb_documents WHERE id=$docId")->fetch();
if ($row && $row['file_url']) {
    $oldFile = basename(parse_url($row['file_url'], PHP_URL_PATH));
    $oldPath = $pdfDir . '/' . $oldFile;
    if (file_exists($oldPath)) @unlink($oldPath);
}

// DB güncelle
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host     = $_SERVER['HTTP_HOST'];
$baseUrl  = $protocol . '://' . $host . '/yokdil-api/pdfs';
$fileUrl  = $baseUrl . '/' . $filename;

$fileSize = round($file['size'] / 1024 / 1024, 1) . ' MB';

$stmt = $db->prepare("UPDATE fb_documents SET file_url=:url, file_size=:size WHERE id=:id");
$stmt->execute([':url'=>$fileUrl, ':size'=>$fileSize, ':id'=>$docId]);

echo json_encode(['success'=>true,'file_url'=>$fileUrl,'file_size'=>$fileSize]);
