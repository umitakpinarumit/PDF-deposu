<?php
// One-time setup — protect with a secret token
if (($_GET['token'] ?? '') !== 'yokdil_setup_2025') {
    http_response_code(403);
    die(json_encode(['error' => 'Forbidden']));
}

require_once 'config.php';

$db = getDB();
$errors = [];
$created = [];

$tables = [

'fb_categories' => "
CREATE TABLE IF NOT EXISTS `fb_categories` (
  `id`          INT           NOT NULL AUTO_INCREMENT,
  `slug`        VARCHAR(50)   NOT NULL,
  `name`        VARCHAR(100)  NOT NULL,
  `subtitle`    VARCHAR(200)  DEFAULT NULL,
  `icon`        VARCHAR(50)   DEFAULT 'file-text',
  `sort_order`  INT           NOT NULL DEFAULT 0,
  `is_active`   TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
",

'fb_documents' => "
CREATE TABLE IF NOT EXISTS `fb_documents` (
  `id`               INT           NOT NULL AUTO_INCREMENT,
  `title`            VARCHAR(200)  NOT NULL,
  `subtitle`         VARCHAR(200)  DEFAULT NULL,
  `category_id`      INT           DEFAULT NULL,
  `exam_type`        ENUM('YÖKDİL','YDS','YDT') NOT NULL DEFAULT 'YÖKDİL',
  `pages`            INT           NOT NULL DEFAULT 0,
  `file_size`        VARCHAR(20)   DEFAULT NULL,
  `file_url`         TEXT          DEFAULT NULL,
  `thumbnail_color`  VARCHAR(20)   NOT NULL DEFAULT '#6C63FF',
  `is_new`           TINYINT(1)   NOT NULL DEFAULT 0,
  `is_active`        TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_exam_type`   (`exam_type`),
  KEY `idx_category_id` (`category_id`),
  KEY `idx_is_active`   (`is_active`),
  CONSTRAINT `fk_doc_category` FOREIGN KEY (`category_id`)
    REFERENCES `fb_categories` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
",

'fb_device_downloads' => "
CREATE TABLE IF NOT EXISTS `fb_device_downloads` (
  `id`             INT         NOT NULL AUTO_INCREMENT,
  `device_id`      VARCHAR(100) NOT NULL,
  `document_id`    INT         NOT NULL,
  `downloaded_at`  TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_device_doc` (`device_id`, `document_id`),
  KEY `idx_device_id`   (`device_id`),
  KEY `idx_document_id` (`document_id`),
  CONSTRAINT `fk_dl_document` FOREIGN KEY (`document_id`)
    REFERENCES `fb_documents` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
",

'fb_app_settings' => "
CREATE TABLE IF NOT EXISTS `fb_app_settings` (
  `id`         INT          NOT NULL AUTO_INCREMENT,
  `key`        VARCHAR(100) NOT NULL,
  `value`      TEXT         DEFAULT NULL,
  `updated_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_key` (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
",

];

foreach ($tables as $name => $sql) {
    try {
        $db->exec($sql);
        $created[] = $name;
    } catch (PDOException $e) {
        $errors[] = "$name: " . $e->getMessage();
    }
}

// --- Seed categories ---
$seedCategories = [
    ['slug' => 'konu',    'name' => 'Konu Anlatımları', 'subtitle' => 'Gramer & Dil Bilgisi',   'icon' => 'book-open',  'sort_order' => 1],
    ['slug' => 'deneme',  'name' => 'Denemeler',         'subtitle' => 'Sınav Simülasyonları',    'icon' => 'file-text',  'sort_order' => 2],
    ['slug' => 'kelime',  'name' => 'Kelime Listeleri',  'subtitle' => 'Akademik Kelimeler',      'icon' => 'list',       'sort_order' => 3],
    ['slug' => 'grammar', 'name' => 'Gramer Testleri',   'subtitle' => 'Pratik Alıştırmalar',    'icon' => 'edit-3',     'sort_order' => 4],
];

$seeded = 0;
foreach ($seedCategories as $cat) {
    try {
        $stmt = $db->prepare(
            "INSERT IGNORE INTO `fb_categories` (slug, name, subtitle, icon, sort_order)
             VALUES (:slug, :name, :subtitle, :icon, :sort_order)"
        );
        $stmt->execute($cat);
        if ($stmt->rowCount() > 0) $seeded++;
    } catch (PDOException $e) {
        $errors[] = "seed {$cat['slug']}: " . $e->getMessage();
    }
}

// --- Seed sample documents ---
$seedDocs = [
    ['title' => 'YÖKDİL 2024 İlkbahar',    'subtitle' => 'Fen Bilimleri',        'category_slug' => 'deneme',  'exam_type' => 'YÖKDİL', 'pages' => 12, 'file_size' => '2.4 MB', 'thumbnail_color' => '#F093FB', 'is_new' => 1],
    ['title' => 'Akademik Kelimeler A1',    'subtitle' => '500 Temel Kelime',     'category_slug' => 'kelime',  'exam_type' => 'YDS',     'pages' => 24, 'file_size' => '1.8 MB', 'thumbnail_color' => '#4ECDC4', 'is_new' => 1],
    ['title' => 'Relative Clauses',         'subtitle' => 'İleri Seviye Gramer',  'category_slug' => 'konu',    'exam_type' => 'YDT',     'pages' => 8,  'file_size' => '0.9 MB', 'thumbnail_color' => '#667EEA', 'is_new' => 0],
    ['title' => 'YDS 2023 Sonbahar',        'subtitle' => 'Tam Çözümlü',          'category_slug' => 'deneme',  'exam_type' => 'YDS',     'pages' => 16, 'file_size' => '3.1 MB', 'thumbnail_color' => '#F5576C', 'is_new' => 0],
    ['title' => 'YÖKDİL 2023 Güz',         'subtitle' => 'Sosyal Bilimler',      'category_slug' => 'deneme',  'exam_type' => 'YÖKDİL', 'pages' => 14, 'file_size' => '2.8 MB', 'thumbnail_color' => '#764BA2', 'is_new' => 0],
    ['title' => 'Modal Verbs Konu',         'subtitle' => 'Yardımcı Fiiller',     'category_slug' => 'konu',    'exam_type' => 'YÖKDİL', 'pages' => 10, 'file_size' => '1.2 MB', 'thumbnail_color' => '#43E97B', 'is_new' => 1],
];

foreach ($seedDocs as $doc) {
    try {
        $catRow = $db->prepare("SELECT id FROM `fb_categories` WHERE slug = :slug");
        $catRow->execute([':slug' => $doc['category_slug']]);
        $catId = $catRow->fetchColumn();

        $stmt = $db->prepare(
            "INSERT IGNORE INTO `fb_documents`
             (title, subtitle, category_id, exam_type, pages, file_size, thumbnail_color, is_new)
             VALUES (:title, :subtitle, :category_id, :exam_type, :pages, :file_size, :thumbnail_color, :is_new)"
        );
        $stmt->execute([
            ':title'           => $doc['title'],
            ':subtitle'        => $doc['subtitle'],
            ':category_id'     => $catId ?: null,
            ':exam_type'       => $doc['exam_type'],
            ':pages'           => $doc['pages'],
            ':file_size'       => $doc['file_size'],
            ':thumbnail_color' => $doc['thumbnail_color'],
            ':is_new'          => $doc['is_new'],
        ]);
        if ($stmt->rowCount() > 0) $seeded++;
    } catch (PDOException $e) {
        $errors[] = "doc {$doc['title']}: " . $e->getMessage();
    }
}

jsonResponse([
    'success'      => empty($errors),
    'tables_created' => $created,
    'rows_seeded'  => $seeded,
    'errors'       => $errors,
]);
