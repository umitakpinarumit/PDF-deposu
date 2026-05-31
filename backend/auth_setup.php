<?php
if (($_GET['token'] ?? '') !== 'yokdil_setup_2025') {
    http_response_code(403); die(json_encode(['error' => 'Forbidden']));
}
require_once 'config.php';
$db = getDB();
$errors = []; $created = [];

$tables = [

'fb_users' => "
CREATE TABLE IF NOT EXISTS `fb_users` (
  `id`            INT           NOT NULL AUTO_INCREMENT,
  `name`          VARCHAR(100)  NOT NULL,
  `email`         VARCHAR(200)  NOT NULL,
  `password_hash` VARCHAR(255)  NOT NULL,
  `google_id`     VARCHAR(100)  DEFAULT NULL,
  `avatar_url`    TEXT          DEFAULT NULL,
  `is_active`     TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_login`    TIMESTAMP    NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
",

'fb_user_tokens' => "
CREATE TABLE IF NOT EXISTS `fb_user_tokens` (
  `id`         INT          NOT NULL AUTO_INCREMENT,
  `user_id`    INT          NOT NULL,
  `token`      VARCHAR(64)  NOT NULL,
  `device_id`  VARCHAR(100) DEFAULT NULL,
  `created_at` TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` TIMESTAMP   NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_token` (`token`),
  KEY `idx_user_id`    (`user_id`),
  CONSTRAINT `fk_token_user` FOREIGN KEY (`user_id`)
    REFERENCES `fb_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
",

];

foreach ($tables as $name => $sql) {
    try { $db->exec($sql); $created[] = $name; }
    catch (PDOException $e) { $errors[] = "$name: " . $e->getMessage(); }
}
jsonResponse(['success' => empty($errors), 'created' => $created, 'errors' => $errors]);
