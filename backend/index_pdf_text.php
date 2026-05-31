<?php
require_once 'config.php';

$db = getDB();

// Ensure content_text column exists
$r = $db->prepare(
    "SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fb_documents' AND COLUMN_NAME = 'content_text'"
);
$r->execute();
if ((int)$r->fetchColumn() === 0) {
    $db->exec("ALTER TABLE `fb_documents` ADD COLUMN `content_text` MEDIUMTEXT NULL DEFAULT NULL");
    $db->exec("ALTER TABLE `fb_documents` ADD FULLTEXT INDEX `ft_content` (`content_text`)");
}

// Admin-only: simple token check (same setup token) OR Bearer user token
$auth  = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
$token = '';
if (preg_match('/Bearer\s+(.+)/i', $auth, $m)) $token = trim($m[1]);
if (!$token) $token = $_GET['token'] ?? '';

// Accept setup token for admin use
$isAdmin = ($token === 'yokdil_setup_2025');
if (!$isAdmin) {
    // Or a valid user token
    $s = $db->prepare("SELECT user_id FROM fb_user_tokens WHERE token = :t AND expires_at > NOW()");
    $s->execute([':t' => $token]);
    if (!$s->fetchColumn()) {
        jsonResponse(['success' => false, 'error' => 'Unauthorized'], 401);
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'POST required'], 405);
}

$body       = json_decode(file_get_contents('php://input'), true) ?? [];
$documentId = (int)($body['document_id'] ?? $_GET['document_id'] ?? 0);

if (!$documentId) {
    jsonResponse(['success' => false, 'error' => 'document_id gerekli'], 422);
}

$stmt = $db->prepare("SELECT file_url FROM fb_documents WHERE id = :id AND is_active = 1");
$stmt->execute([':id' => $documentId]);
$row = $stmt->fetch();
if (!$row || empty($row['file_url'])) {
    jsonResponse(['success' => false, 'error' => 'Doküman bulunamadı veya PDF yok'], 404);
}

$fileUrl = $row['file_url'];

// ── PDF metnini çıkar ────────────────────────────────────────────────────────
$text = extractPdfText($fileUrl);
$text = mb_substr(trim($text), 0, 65000); // MEDIUMTEXT'e sığdır

$db->prepare("UPDATE fb_documents SET content_text = :t WHERE id = :id")
   ->execute([':t' => $text ?: null, ':id' => $documentId]);

jsonResponse([
    'success' => true,
    'document_id' => $documentId,
    'chars' => mb_strlen($text),
    'preview' => mb_substr($text, 0, 200),
]);

// ── Yardımcı fonksiyonlar ────────────────────────────────────────────────────

function extractPdfText(string $url): string
{
    // 1. pdftotext varsa kullan
    $which = shell_exec('which pdftotext 2>/dev/null');
    if (trim((string)$which) !== '') {
        $tmp = tempnam(sys_get_temp_dir(), 'ypdf_');
        $data = @file_get_contents($url);
        if ($data !== false) {
            file_put_contents($tmp, $data);
            $out = [];
            exec("pdftotext -q -enc UTF-8 " . escapeshellarg($tmp) . " - 2>/dev/null", $out);
            unlink($tmp);
            return implode("\n", $out);
        }
    }

    // 2. Geri dönüş: ham PDF stream okuma
    $content = @file_get_contents($url);
    if ($content === false) return '';
    return parsePdfStream($content);
}

function parsePdfStream(string $raw): string
{
    $text = '';

    // Sıkıştırılmamış text stream'larını bul (BT...ET)
    if (preg_match_all('/BT(.*?)ET/s', $raw, $blocks)) {
        foreach ($blocks[1] as $block) {
            // Tj operatörü: (metin) Tj
            preg_match_all('/\(([^)\\\\]*(?:\\\\.[^)\\\\]*)*)\)\s*Tj/s', $block, $tjs);
            foreach ($tjs[1] as $t) {
                $t = decodePdfString($t);
                if ($t !== '') $text .= $t . ' ';
            }
            // TJ operatörü: [(metin)...] TJ
            preg_match_all('/\[([^\]]*)\]\s*TJ/s', $block, $tJs);
            foreach ($tJs[1] as $arr) {
                preg_match_all('/\(([^)\\\\]*(?:\\\\.[^)\\\\]*)*)\)/', $arr, $parts);
                foreach ($parts[1] as $p) {
                    $p = decodePdfString($p);
                    if ($p !== '') $text .= $p;
                }
                $text .= ' ';
            }
        }
    }

    // Temizle
    $text = preg_replace('/[^\x20-\x7E\x80-\xFF\n]/', ' ', $text);
    $text = preg_replace('/\s{2,}/', ' ', $text);
    return trim($text);
}

function decodePdfString(string $s): string
{
    // PDF octal escapes: \123
    $s = preg_replace_callback('/\\\\([0-7]{1,3})/', function($m) {
        return chr(octdec($m[1]));
    }, $s);
    // Common escapes
    $s = strtr($s, ['\\n' => ' ', '\\r' => ' ', '\\t' => ' ', '\\\\' => '\\', '\\(' => '(', '\\)' => ')']);
    // Filter non-printable
    $s = preg_replace('/[^\x20-\x7E\x80-\xFF]/', '', $s);
    return trim($s);
}
