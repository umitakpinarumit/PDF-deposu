<?php
// Kategori şemasını 6 doğru kategoriyle senkronize eder.
// Tek seferlik çalıştır: /yokdil-api/migrate_categories.php?token=yokdil_setup_2025
if (($_GET['token'] ?? '') !== 'yokdil_setup_2025') {
    http_response_code(403);
    die(json_encode(['error' => 'Forbidden']));
}

require_once 'config.php';
$db = getDB();

$categories = [
    ['slug' => 'konu',     'name' => 'Konu Anlatımları',   'subtitle' => 'Zamanlar, bağlaçlar, edatlar, cümle tamamlama, çeviri teknikleri', 'icon' => 'book-open',  'sort_order' => 1],
    ['slug' => 'deneme',   'name' => 'Deneme ve Testler',   'subtitle' => 'Cevap anahtarlı, açıklamalı veya video çözümlü denemeler',         'icon' => 'file-text',  'sort_order' => 2],
    ['slug' => 'strateji', 'name' => 'Strateji ve İpuçları','subtitle' => 'Zaman yönetimi, soru çözüm sıralaması, yaygın hatalar',            'icon' => 'target',     'sort_order' => 3],
    ['slug' => 'kelime',   'name' => 'Kelime Listeleri',    'subtitle' => 'Sınav bazlı kelimeler, kök-ön ek-son ek analizleri',               'icon' => 'list',       'sort_order' => 4],
    ['slug' => 'ceviri',   'name' => 'Çeviri Çalışmaları',  'subtitle' => 'Sağlık, fen, sosyal, genel konularda metinler',                    'icon' => 'refresh-cw', 'sort_order' => 5],
    ['slug' => 'poster',   'name' => 'Notlar ve Posterler', 'subtitle' => 'Görsel anlatımlı PDF\'ler, özet tablolar',                          'icon' => 'layout',     'sort_order' => 6],
];

$upserted = [];
$errors   = [];

foreach ($categories as $cat) {
    try {
        $db->prepare(
            "INSERT INTO fb_categories (slug, name, subtitle, icon, sort_order, is_active)
             VALUES (:slug, :name, :subtitle, :icon, :sort_order, 1)
             ON DUPLICATE KEY UPDATE
               name       = VALUES(name),
               subtitle   = VALUES(subtitle),
               icon       = VALUES(icon),
               sort_order = VALUES(sort_order),
               is_active  = 1"
        )->execute($cat);
        $upserted[] = $cat['slug'];
    } catch (PDOException $e) {
        $errors[] = "{$cat['slug']}: " . $e->getMessage();
    }
}

// Eski/yanlış 'grammar' slug'ını kaldır (döküman bağlantısı yoksa)
$deleted = 0;
try {
    $stmt = $db->query("SELECT COUNT(*) FROM fb_documents d JOIN fb_categories c ON c.id = d.category_id WHERE c.slug = 'grammar' AND d.is_active = 1");
    if ((int)$stmt->fetchColumn() === 0) {
        $del = $db->prepare("DELETE FROM fb_categories WHERE slug = 'grammar'");
        $del->execute();
        $deleted = $del->rowCount();
    }
} catch (PDOException $e) {
    // grammar zaten yoksa hata verme
}

jsonResponse([
    'success'  => empty($errors),
    'upserted' => $upserted,
    'grammar_deleted' => $deleted,
    'errors'   => $errors,
]);
