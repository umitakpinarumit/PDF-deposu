<?php
// Geliştirme aşaması için örnek PDF URL'leri ata
// Gerçek PDF'ler yüklenince bu dosya silinecek
if (($_GET['token'] ?? '') !== 'yokdil_setup_2025') {
    http_response_code(403); die(json_encode(['error' => 'Forbidden']));
}
require_once 'config.php';
$db = getDB();

// Halka açık örnek akademik PDF'ler
$samplePdfs = [
    'https://www.w3.org/WAI/WCAG21/Techniques/pdf/PDF1.pdf',
    'https://www.africau.edu/images/general/sample.pdf',
    'https://www.orimi.com/pdf-test.pdf',
];

$rows = $db->query("SELECT id FROM fb_documents ORDER BY id ASC")->fetchAll();
$updated = 0;

foreach ($rows as $i => $row) {
    $url = $samplePdfs[$i % count($samplePdfs)];
    $stmt = $db->prepare("UPDATE fb_documents SET file_url = :url WHERE id = :id");
    $stmt->execute([':url' => $url, ':id' => $row['id']]);
    $updated++;
}

jsonResponse(['success' => true, 'updated' => $updated]);
