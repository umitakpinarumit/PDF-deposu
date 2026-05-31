<?php
if (($_GET['token'] ?? '') !== 'yokdil_setup_2025') {
    http_response_code(403); die(json_encode(['error' => 'Forbidden']));
}
require_once 'config.php';
$db = getDB();
$log = [];

// ── 1. Alter fb_documents ────────────────────────────────────────────────────
$alterColumns = [
    "difficulty" => "ALTER TABLE `fb_documents` ADD COLUMN `difficulty` ENUM('Başlangıç','Orta','İleri') NOT NULL DEFAULT 'Orta'",
    "video_url"  => "ALTER TABLE `fb_documents` ADD COLUMN `video_url` TEXT DEFAULT NULL",
    "has_video"  => "ALTER TABLE `fb_documents` ADD COLUMN `has_video` TINYINT(1) NOT NULL DEFAULT 0",
    "view_count" => "ALTER TABLE `fb_documents` ADD COLUMN `view_count` INT NOT NULL DEFAULT 0",
    "is_favorite_able" => "ALTER TABLE `fb_documents` ADD COLUMN `sort_order` INT NOT NULL DEFAULT 0",
];
foreach ($alterColumns as $col => $sql) {
    try { $db->exec($sql); $log[] = "Added column: $col"; }
    catch (PDOException $e) {
        if (str_contains($e->getMessage(), 'Duplicate column')) $log[] = "Column exists: $col";
        else $log[] = "Error $col: " . $e->getMessage();
    }
}

// ── 2. Add fb_favorites table ─────────────────────────────────────────────────
try {
    $db->exec("
    CREATE TABLE IF NOT EXISTS `fb_favorites` (
      `id`          INT  NOT NULL AUTO_INCREMENT,
      `user_id`     INT  NOT NULL,
      `document_id` INT  NOT NULL,
      `created_at`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      UNIQUE KEY `uq_user_doc` (`user_id`, `document_id`),
      CONSTRAINT `fk_fav_user` FOREIGN KEY (`user_id`) REFERENCES `fb_users`(`id`) ON DELETE CASCADE,
      CONSTRAINT `fk_fav_doc`  FOREIGN KEY (`document_id`) REFERENCES `fb_documents`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
    $log[] = 'Created: fb_favorites';
} catch (PDOException $e) { $log[] = 'fb_favorites: ' . $e->getMessage(); }

// ── 3. Add fb_study_history ────────────────────────────────────────────────────
try {
    $db->exec("
    CREATE TABLE IF NOT EXISTS `fb_study_history` (
      `id`           INT  NOT NULL AUTO_INCREMENT,
      `user_id`      INT  NOT NULL,
      `document_id`  INT  NOT NULL,
      `opened_at`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `duration_sec` INT NOT NULL DEFAULT 0,
      PRIMARY KEY (`id`),
      KEY `idx_user_history` (`user_id`, `opened_at`),
      CONSTRAINT `fk_hist_user` FOREIGN KEY (`user_id`) REFERENCES `fb_users`(`id`) ON DELETE CASCADE,
      CONSTRAINT `fk_hist_doc`  FOREIGN KEY (`document_id`) REFERENCES `fb_documents`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
    $log[] = 'Created: fb_study_history';
} catch (PDOException $e) { $log[] = 'fb_study_history: ' . $e->getMessage(); }

// ── 4. Re-seed categories (6 real ones) ───────────────────────────────────────
$db->exec("DELETE FROM `fb_categories`");
$db->exec("ALTER TABLE `fb_categories` AUTO_INCREMENT = 1");

$categories = [
    ['konu',     'Konu Anlatımları',    'Zamanlar, bağlaçlar, edatlar, cümle teknikleri',  'book-open',    1],
    ['deneme',   'Deneme ve Testler',   'Cevap anahtarlı ve video çözümlü denemeler',       'file-text',    2],
    ['strateji', 'Strateji ve İpuçları','Zaman yönetimi, soru sıralaması, yaygın hatalar', 'target',       3],
    ['kelime',   'Kelime Listeleri',    'Sınav bazlı kelimeler, kök-ön ek-son ek',          'list',         4],
    ['ceviri',   'Çeviri Çalışmaları', 'Fen, sosyal, sağlık konularında çeviri metinleri', 'refresh-cw',   5],
    ['poster',   'Notlar ve Posterler', 'Görsel anlatımlı PDF\'ler, özet tablolar',          'layout',       6],
];
$catStmt = $db->prepare("INSERT INTO `fb_categories` (slug,name,subtitle,icon,sort_order) VALUES (?,?,?,?,?)");
foreach ($categories as $c) { $catStmt->execute($c); }
$log[] = 'Re-seeded 6 categories';

// ── 5. Re-seed documents ───────────────────────────────────────────────────────
$db->exec("DELETE FROM `fb_documents`");
$db->exec("ALTER TABLE `fb_documents` AUTO_INCREMENT = 1");

$catIds = [];
$rows = $db->query("SELECT id, slug FROM `fb_categories`")->fetchAll();
foreach ($rows as $r) $catIds[$r['slug']] = (int)$r['id'];

$docs = [
    // ── KONU ANLATIMLARI ──────────────────────────────────────────────────────
    ['Simple Tenses - Geniş, Geçmiş ve Gelecek Zamanlar', 'Temel Zaman Yapıları', 'konu', 'YÖKDİL', 24, '1.8 MB', '#667EEA', 0, 'Başlangıç', 0, null],
    ['Perfect Tenses - Bitmiş Zamanlar',                   'Have/Had/Will Have',   'konu', 'YÖKDİL', 18, '1.4 MB', '#667EEA', 0, 'Orta',      0, null],
    ['Conditional Sentences - Koşul Cümleleri',            'Type 1, 2, 3 ve Mixed','konu', 'YDS',   16, '1.2 MB', '#764BA2', 1, 'Orta',      0, null],
    ['Relative Clauses - İlgi Cümleleri',                  'Who, Which, That, Where','konu','YDS',  12, '0.9 MB', '#764BA2', 0, 'İleri',     0, null],
    ['Passive Voice - Edilgen Çatı',                       'Geniş ve Zamanla Birlikte','konu','YDT',10,'0.8 MB','#667EEA', 0, 'Başlangıç', 0, null],
    ['Bağlaçlar ve Edatlar Kılavuzu',                      'Although, Despite, In Spite Of...','konu','YÖKDİL',20,'1.6 MB','#764BA2',1,'Başlangıç',0,null],
    ['Cümle Tamamlama Teknikleri',                         'YÖKDİL/YDS Odaklı Yaklaşım','konu','YÖKDİL',14,'1.1 MB','#667EEA',1,'Orta',0,null],
    ['Paragraf Stratejileri',                              'Ana Fikir, Destekleyici Cümleler','konu','YDS',16,'1.3 MB','#764BA2',0,'İleri',0,null],
    ['Gerunds & Infinitives',                              'Fiilimsi Yapıları ve Kullanımı','konu','YDT',12,'0.9 MB','#667EEA',0,'İleri',0,null],
    ['Modals - Yardımcı Fiiller',                          'Must, Should, May, Might...','konu','YÖKDİL',10,'0.8 MB','#764BA2',1,'Başlangıç',0,'https://youtube.com'],

    // ── DENEME VE TESTLER ──────────────────────────────────────────────────────
    ['YÖKDİL 2024 İlkbahar - Fen Bilimleri',  'Tam Çözümlü + Açıklamalı',   'deneme','YÖKDİL',14,'2.4 MB','#F093FB',1,'Orta', 0, 'https://youtube.com'],
    ['YÖKDİL 2024 Güz - Sosyal Bilimler',     'Tam Çözümlü',                'deneme','YÖKDİL',14,'2.2 MB','#F5576C',1,'Orta', 0, null],
    ['YÖKDİL 2023 İlkbahar - Sağlık Bilimleri','Video Çözümlü',             'deneme','YÖKDİL',14,'2.1 MB','#F093FB',0,'Orta', 0, 'https://youtube.com'],
    ['YÖKDİL 2023 Güz - Fen Bilimleri',       'Cevap Anahtarlı',            'deneme','YÖKDİL',14,'2.0 MB','#F5576C',0,'Orta', 0, null],
    ['YDS Mayıs 2024',                         'Tam Çözümlü + Video',        'deneme','YDS',   20,'3.2 MB','#764BA2',1,'İleri',0, 'https://youtube.com'],
    ['YDS Kasım 2023',                         'Açıklamalı Cevap Anahtarı',  'deneme','YDS',   20,'3.0 MB','#667EEA',0,'İleri',0, null],
    ['YDT İngilizce 2024',                     'Tüm Sorular + Çözümler',     'deneme','YDT',   24,'3.8 MB','#F093FB',1,'İleri',0, 'https://youtube.com'],
    ['YDT İngilizce 2023',                     'Açıklamalı Tam Çözüm',      'deneme','YDT',   24,'3.6 MB','#F5576C',0,'İleri',0, null],

    // ── STRATEJİ VE İPUÇLARI ──────────────────────────────────────────────────
    ['Zaman Yönetimi Rehberi',         'Sınavda 85 Dakikayı Optimize Et',   'strateji','YÖKDİL', 8,'0.6 MB','#FF9A3C',1,'Başlangıç',0,null],
    ['Soru Çözüm Sıralaması',          'Hangi Sorudan Başlamalısın?',        'strateji','YDS',    6,'0.5 MB','#FF6B35',0,'Başlangıç',0,'https://youtube.com'],
    ['Yaygın Hatalar ve Çözümler',     'En Sık Yapılan 30 Hata',            'strateji','YÖKDİL',10,'0.8 MB','#FF9A3C',0,'Orta',     0,null],
    ['30 Günlük Çalışma Planı',        'Hedefe Göre Özelleştirilmiş Program','strateji','YDT',   12,'0.9 MB','#FF6B35',1,'Orta',     0,null],
    ['Son 15 Gün Taktikleri',          'Sınav Öncesi Hazırlık Stratejisi',   'strateji','YÖKDİL', 8,'0.7 MB','#FF9A3C',1,'İleri',    0,'https://youtube.com'],

    // ── KELİME LİSTELERİ ──────────────────────────────────────────────────────
    ['Akademik Kelimeler A1 - 500 Kelime','Bağlam İçinde Kullanım Örnekleri','kelime','YÖKDİL',30,'2.2 MB','#4ECDC4',1,'Başlangıç',0,null],
    ['Akademik Kelimeler A2 - 500 Kelime','Alıştırmalar ve Test Sorularıyla', 'kelime','YÖKDİL',30,'2.3 MB','#2BAE9E',0,'Başlangıç',0,null],
    ['Akademik Kelimeler A3 - İleri',     'Bağlaç ve Edat Ağırlıklı Kelimeler','kelime','YDS', 24,'1.9 MB','#4ECDC4',0,'Orta',     0,null],
    ['YÖKDİL 2024 Çıkmış Kelimeler',     'Son 5 Yıl Derlemesi',             'kelime','YÖKDİL',20,'1.5 MB','#2BAE9E',1,'Orta',     0,'https://youtube.com'],
    ['Kök-Ön ek-Son ek Analizi',         'Word Formation Rehberi',           'kelime','YDS',   18,'1.4 MB','#4ECDC4',1,'İleri',    0,null],
    ['Bağlaçlar ve Edatlar Kelime Seti', 'Discourse Markers Tam Liste',      'kelime','YDT',   12,'0.9 MB','#2BAE9E',0,'Orta',     0,null],

    // ── ÇEVİRİ ÇALIŞMALARI ────────────────────────────────────────────────────
    ['Fen Bilimleri Çeviri Metinleri',   'Fizik, Kimya, Biyoloji Pasajları', 'ceviri','YÖKDİL',20,'1.6 MB','#43E97B',0,'Orta', 0,null],
    ['Sosyal Bilimler Çeviri Metinleri', 'Sosyoloji, Psikoloji, Tarih',      'ceviri','YÖKDİL',18,'1.4 MB','#38F9D7',1,'Orta', 0,null],
    ['Sağlık Bilimleri Çeviri Metinleri','Tıp ve Eczacılık Terimleri',       'ceviri','YÖKDİL',16,'1.3 MB','#43E97B',0,'İleri',0,null],
    ['Teknoloji ve Bilişim Çevirileri',  'Güncel Teknoloji Metinleri',        'ceviri','YDS',  14,'1.1 MB','#38F9D7',0,'Orta', 0,'https://youtube.com'],

    // ── NOTLAR VE POSTERLER ────────────────────────────────────────────────────
    ['Zamanlar Özet Posteri',        '12 Zaman Tek Sayfada',                 'poster','YÖKDİL', 2,'0.4 MB','#F7971E',1,'Başlangıç',0,null],
    ['Modal Verbs Posteri',          'Tüm Modallar ve Kullanımları',          'poster','YDS',    2,'0.3 MB','#FFD200',0,'Başlangıç',0,null],
    ['Linking Words Posteri',        'Discourse Markers Görsel Özeti',        'poster','YDT',    4,'0.5 MB','#F7971E',1,'Başlangıç',0,null],
    ['Grammar Summary Table',        'YÖKDİL Gramer Tam Özet Tablosu',       'poster','YÖKDİL', 6,'0.6 MB','#FFD200',1,'Orta',     0,'https://youtube.com'],
    ['Cümle Yapıları Şema Posteri',  'Subject, Verb, Object Yapıları',        'poster','YDS',    4,'0.5 MB','#F7971E',0,'Başlangıç',0,null],
];

$docStmt = $db->prepare(
    "INSERT INTO `fb_documents`
     (title, subtitle, category_id, exam_type, pages, file_size, thumbnail_color,
      is_new, difficulty, view_count, video_url, has_video, is_active)
     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,1)"
);
foreach ($docs as $d) {
    $docStmt->execute([
        $d[0], $d[1], $catIds[$d[2]] ?? null, $d[3], $d[4], $d[5], $d[6],
        $d[7],                         // is_new
        $d[8],                         // difficulty
        rand(12, 340),                 // view_count
        $d[10],                        // video_url
        $d[10] ? 1 : 0,               // has_video
    ]);
}
$log[] = 'Re-seeded ' . count($docs) . ' documents';

jsonResponse(['success' => true, 'log' => $log]);
