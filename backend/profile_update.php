<?php
require_once 'config.php';

$db = getDB();

// Ensure extended profile columns exist (runs cheap IF NOT EXISTS check)
$extraCols = [
    'university'        => "VARCHAR(200) NULL DEFAULT NULL",
    'target_score'      => "SMALLINT UNSIGNED NULL DEFAULT NULL",
    'target_exam_date'  => "DATE NULL DEFAULT NULL",
    'daily_goal_min'    => "SMALLINT UNSIGNED NULL DEFAULT NULL",
    'target_exam_type'  => "ENUM('YÖKDİL','YDS','YDT') NULL DEFAULT NULL",
];
foreach ($extraCols as $col => $def) {
    $r = $db->prepare(
        "SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fb_users' AND COLUMN_NAME = :col"
    );
    $r->execute([':col' => $col]);
    if ((int)$r->fetchColumn() === 0) {
        $db->exec("ALTER TABLE `fb_users` ADD COLUMN `$col` $def");
    }
}
// TINYINT → SMALLINT yükseltmesi (YDT 500-ölçeği için gerekli, idempotent)
$db->exec("ALTER TABLE `fb_users` MODIFY COLUMN `target_score` SMALLINT UNSIGNED NULL DEFAULT NULL");

function requireAuth(PDO $db): int {
    $auth  = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    $token = '';
    if (preg_match('/Bearer\s+(.+)/i', $auth, $m)) $token = trim($m[1]);
    if (!$token) jsonResponse(['success' => false, 'error' => 'Unauthorized'], 401);

    $s = $db->prepare("SELECT user_id FROM fb_user_tokens WHERE token = :t AND expires_at > NOW()");
    $s->execute([':t' => $token]);
    $uid = $s->fetchColumn();
    if (!$uid) jsonResponse(['success' => false, 'error' => 'Invalid token'], 401);
    return (int)$uid;
}

$method = $_SERVER['REQUEST_METHOD'];

// ── GET: fetch extended profile ───────────────────────────────────────────────
if ($method === 'GET') {
    $userId = requireAuth($db);
    $stmt   = $db->prepare(
        "SELECT name, email, university, target_score, target_exam_date, daily_goal_min, target_exam_type
         FROM fb_users WHERE id = :id"
    );
    $stmt->execute([':id' => $userId]);
    $row = $stmt->fetch();
    $row['target_score']   = $row['target_score']   ? (int)$row['target_score']   : null;
    $row['daily_goal_min'] = $row['daily_goal_min'] ? (int)$row['daily_goal_min'] : null;
    jsonResponse(['success' => true, 'data' => $row]);
}

// ── PUT: update profile ───────────────────────────────────────────────────────
if ($method === 'PUT') {
    $userId = requireAuth($db);
    $body   = json_decode(file_get_contents('php://input'), true) ?? [];

    $allowed = ['name', 'university', 'target_score', 'target_exam_date', 'daily_goal_min', 'target_exam_type'];
    $sets = []; $params = [':id' => $userId];
    foreach ($allowed as $f) {
        if (array_key_exists($f, $body)) {
            $sets[]        = "`$f` = :$f";
            $params[":$f"] = ($body[$f] === '' || $body[$f] === null) ? null : $body[$f];
        }
    }
    if (empty($sets)) jsonResponse(['success' => false, 'error' => 'Nothing to update'], 422);

    if (isset($params[':name']) && strlen(trim((string)$params[':name'])) < 2) {
        jsonResponse(['success' => false, 'error' => 'İsim en az 2 karakter olmalı'], 422);
    }

    $db->prepare("UPDATE fb_users SET " . implode(', ', $sets) . " WHERE id = :id")->execute($params);

    $stmt = $db->prepare(
        "SELECT id, name, email, university, target_score, target_exam_date, daily_goal_min, target_exam_type
         FROM fb_users WHERE id = :id"
    );
    $stmt->execute([':id' => $userId]);
    $user = $stmt->fetch();
    $user['id']            = (int)$user['id'];
    $user['target_score']  = $user['target_score']   ? (int)$user['target_score']   : null;
    $user['daily_goal_min']= $user['daily_goal_min'] ? (int)$user['daily_goal_min'] : null;

    jsonResponse(['success' => true, 'user' => $user]);
}

jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
