<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
require_once dirname(__DIR__) . '/config.php';

try {
    $db = getDB();

    // Tablo var mı kontrol et
    $tables = $db->query("SHOW TABLES LIKE 'fb_%'")->fetchAll(PDO::FETCH_COLUMN);
    echo "Tablolar: " . implode(', ', $tables) . "\n\n";

    // fb_users kolonları
    $cols = $db->query("DESCRIBE fb_users")->fetchAll(PDO::FETCH_COLUMN);
    echo "fb_users kolonları: " . implode(', ', $cols) . "\n\n";

    // Sorguyu çalıştır
    $users = $db->query(
        "SELECT u.id, u.name, u.email, u.created_at, u.last_login, u.is_active,
                COUNT(DISTINCT sh.document_id) AS opened_docs,
                COALESCE(SUM(sh.duration_sec),0) AS total_sec,
                COUNT(DISTINCT f.document_id) AS favorites
         FROM fb_users u
         LEFT JOIN fb_study_history sh ON sh.user_id = u.id
         LEFT JOIN fb_favorites f ON f.user_id = u.id
         GROUP BY u.id, u.name, u.email, u.created_at, u.last_login, u.is_active
         ORDER BY u.created_at DESC"
    )->fetchAll();

    echo "Kullanıcı sayısı: " . count($users) . "\n";
    echo "BAŞARILI";

} catch (Exception $e) {
    echo "HATA: " . $e->getMessage() . "\n";
    echo "Kod: " . $e->getCode() . "\n";
}
