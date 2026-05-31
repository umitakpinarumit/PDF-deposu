<?php
require_once 'config.php';

$db = getDB();

// ── Auto-migration: create tables if missing ──────────────────────────────────
$db->exec("
CREATE TABLE IF NOT EXISTS `fb_exams` (
    `id`               INT          NOT NULL AUTO_INCREMENT,
    `title`            VARCHAR(255) NOT NULL,
    `description`      TEXT         NULL,
    `exam_type`        ENUM('YÖKDİL','YDS','YDT') NOT NULL DEFAULT 'YÖKDİL',
    `difficulty`       ENUM('Başlangıç','Orta','İleri') NOT NULL DEFAULT 'Orta',
    `duration_minutes` INT          NOT NULL DEFAULT 120,
    `question_count`   INT          NOT NULL DEFAULT 0,
    `is_active`        TINYINT(1)   NOT NULL DEFAULT 1,
    `sort_order`       INT          NOT NULL DEFAULT 0,
    `created_at`       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

$db->exec("
CREATE TABLE IF NOT EXISTS `fb_questions` (
    `id`             INT          NOT NULL AUTO_INCREMENT,
    `exam_id`        INT          NOT NULL,
    `question_text`  TEXT         NOT NULL,
    `option_a`       TEXT         NOT NULL,
    `option_b`       TEXT         NOT NULL,
    `option_c`       TEXT         NOT NULL,
    `option_d`       TEXT         NOT NULL,
    `option_e`       TEXT         NULL,
    `correct_answer` CHAR(1)      NOT NULL,
    `explanation`    TEXT         NULL,
    `video_url`      VARCHAR(500) NULL,
    `sort_order`     INT          NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    CONSTRAINT `fk_questions_exam` FOREIGN KEY (`exam_id`) REFERENCES `fb_exams`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

$db->exec("
CREATE TABLE IF NOT EXISTS `fb_exam_results` (
    `id`                  INT       NOT NULL AUTO_INCREMENT,
    `user_id`             INT       NOT NULL,
    `exam_id`             INT       NOT NULL,
    `score`               INT       NOT NULL DEFAULT 0,
    `total`               INT       NOT NULL DEFAULT 0,
    `answers`             JSON      NOT NULL,
    `time_spent_seconds`  INT       NULL,
    `completed_at`        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

// ── GET: list active exams ────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
}

// Optional auth — kullanıcının tamamladığı sınavları işaretle
$userId = null;
$authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
$token      = '';
if (preg_match('/Bearer\s+(.+)/i', $authHeader, $m)) {
    $token = trim($m[1]);
}
if (!$token) $token = trim($_GET['token'] ?? '');
if ($token) {
    $ts = $db->prepare("SELECT user_id FROM fb_user_tokens WHERE token=:t AND expires_at>NOW()");
    $ts->execute([':t' => $token]);
    $userId = $ts->fetchColumn() ?: null;
}

$examType = trim($_GET['exam_type'] ?? '');
$search   = trim($_GET['search']    ?? '');
$allowed  = ['YÖKDİL', 'YDS', 'YDT'];

$where  = ['e.is_active = 1'];
$params = [];

if ($examType !== '' && in_array($examType, $allowed, true)) {
    $where[]               = 'e.exam_type = :exam_type';
    $params[':exam_type']  = $examType;
}
if ($search !== '') {
    $where[]       = '(e.title LIKE :s1 OR e.description LIKE :s2)';
    $params[':s1'] = '%' . $search . '%';
    $params[':s2'] = '%' . $search . '%';
}

$whereStr = implode(' AND ', $where);

// Kullanıcı oturum açmışsa tamamlama durumunu LEFT JOIN ile çek
$userJoin = '';
$userSelect = '';
if ($userId) {
    $userJoin = "LEFT JOIN (
        SELECT exam_id,
               MAX(ROUND(score / NULLIF(total,0) * 100)) AS best_pct,
               MAX(score)  AS best_score,
               MAX(total)  AS best_total,
               COUNT(*)    AS attempt_count
        FROM fb_exam_results
        WHERE user_id = :uid
        GROUP BY exam_id
    ) ur ON ur.exam_id = e.id";
    $userSelect = ', ur.best_pct, ur.best_score, ur.best_total, ur.attempt_count';
    $params[':uid'] = (int)$userId;
}

$stmt = $db->prepare(
    "SELECT e.id, e.title, e.description, e.exam_date, e.exam_type, e.difficulty,
            e.duration_minutes, e.question_count, e.sort_order, e.created_at
            $userSelect
     FROM fb_exams e
     $userJoin
     WHERE $whereStr
     ORDER BY e.sort_order ASC, e.id ASC"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

foreach ($rows as &$row) {
    $row['id']               = (int)$row['id'];
    $row['duration_minutes'] = (int)$row['duration_minutes'];
    $row['question_count']   = (int)$row['question_count'];
    $row['sort_order']       = (int)$row['sort_order'];
    if ($userId) {
        $row['user_completed']    = $row['best_pct'] !== null;
        $row['user_best_pct']     = $row['best_pct']      !== null ? (int)$row['best_pct']     : null;
        $row['user_best_score']   = $row['best_score']    !== null ? (int)$row['best_score']   : null;
        $row['user_best_total']   = $row['best_total']    !== null ? (int)$row['best_total']   : null;
        $row['user_attempt_count']= $row['attempt_count'] !== null ? (int)$row['attempt_count']: 0;
        unset($row['best_pct'], $row['best_score'], $row['best_total'], $row['attempt_count']);
    } else {
        $row['user_completed']     = false;
        $row['user_best_pct']      = null;
        $row['user_best_score']    = null;
        $row['user_best_total']    = null;
        $row['user_attempt_count'] = 0;
    }
}
unset($row);

jsonResponse(['success' => true, 'data' => $rows]);
