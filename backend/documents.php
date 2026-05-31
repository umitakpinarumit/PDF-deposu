<?php
require_once 'config.php';

$db     = getDB();
$method = $_SERVER['REQUEST_METHOD'];

// content_text kolonu yoksa otomatik oluştur
$chk = $db->prepare(
    "SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fb_documents' AND COLUMN_NAME = 'content_text'"
);
$chk->execute();
if ((int)$chk->fetchColumn() === 0) {
    $db->exec("ALTER TABLE `fb_documents` ADD COLUMN `content_text` MEDIUMTEXT NULL DEFAULT NULL");
}

// ── GET: list or single ──────────────────────────────────────────────────────
if ($method === 'GET') {

    // Single document
    if (!empty($_GET['id'])) {
        $stmt = $db->prepare(
            "SELECT d.*, c.slug AS category_slug, c.name AS category_name
             FROM `fb_documents` d
             LEFT JOIN `fb_categories` c ON c.id = d.category_id
             WHERE d.id = :id AND d.is_active = 1"
        );
        $stmt->execute([':id' => (int)$_GET['id']]);
        $row = $stmt->fetch();
        if (!$row) {
            jsonResponse(['success' => false, 'error' => 'Not found'], 404);
        }
        $row['id']      = (int)$row['id'];
        $row['pages']   = (int)$row['pages'];
        $row['is_new']  = (bool)$row['is_new'];
        jsonResponse(['success' => true, 'data' => $row]);
    }

    // List by exam type / category
    $where  = ['d.is_active = 1'];
    $params = [];

    if (!empty($_GET['exam_type'])) {
        $where[]              = 'd.exam_type = :exam_type';
        $params[':exam_type'] = $_GET['exam_type'];
    }
    if (!empty($_GET['category_slug'])) {
        $where[]                 = 'c.slug = :cat_slug';
        $params[':cat_slug']     = $_GET['category_slug'];
    }
    if (!empty($_GET['search'])) {
        $q = '%' . $_GET['search'] . '%';
        $where[]       = '(d.title LIKE :q1 OR d.subtitle LIKE :q2 OR d.content_text LIKE :q3)';
        $params[':q1'] = $q;
        $params[':q2'] = $q;
        $params[':q3'] = $q;
    }
    if (!empty($_GET['difficulty'])) {
        $where[]               = 'd.difficulty = :difficulty';
        $params[':difficulty'] = $_GET['difficulty'];
    }

    $limit  = min((int)($_GET['limit']  ?? 50), 100);
    $offset = (int)($_GET['offset'] ?? 0);

    $sql = "SELECT d.id, d.title, d.subtitle, d.exam_type, d.pages, d.file_size,
                   d.file_url, d.thumbnail_color, d.is_new, d.created_at,
                   d.difficulty, d.video_url, d.has_video, d.view_count, d.sort_order,
                   c.slug AS category_slug, c.name AS category_name
            FROM `fb_documents` d
            LEFT JOIN `fb_categories` c ON c.id = d.category_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY d.is_new DESC, d.sort_order ASC, d.created_at DESC
            LIMIT :limit OFFSET :offset";

    $stmt = $db->prepare($sql);
    foreach ($params as $k => $v) { $stmt->bindValue($k, $v); }
    $stmt->bindValue(':limit',  $limit,  PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $rows = $stmt->fetchAll();
    foreach ($rows as &$row) {
        $row['id']         = (int)$row['id'];
        $row['pages']      = (int)$row['pages'];
        $row['is_new']     = (bool)$row['is_new'];
        $row['has_video']  = (bool)$row['has_video'];
        $row['view_count'] = (int)$row['view_count'];
        $row['sort_order'] = (int)$row['sort_order'];
    }
    unset($row);

    jsonResponse(['success' => true, 'data' => $rows, 'count' => count($rows)]);
}

// ── POST: create ─────────────────────────────────────────────────────────────
if ($method === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true) ?? [];

    $required = ['title', 'exam_type'];
    foreach ($required as $f) {
        if (empty($body[$f])) {
            jsonResponse(['success' => false, 'error' => "Missing: $f"], 422);
        }
    }

    $catId = null;
    if (!empty($body['category_slug'])) {
        $s = $db->prepare("SELECT id FROM `fb_categories` WHERE slug = :slug");
        $s->execute([':slug' => $body['category_slug']]);
        $catId = $s->fetchColumn() ?: null;
    }

    $stmt = $db->prepare(
        "INSERT INTO `fb_documents`
         (title, subtitle, category_id, exam_type, pages, file_size, file_url, thumbnail_color, is_new)
         VALUES (:title, :subtitle, :category_id, :exam_type, :pages, :file_size, :file_url, :thumbnail_color, :is_new)"
    );
    $stmt->execute([
        ':title'           => $body['title'],
        ':subtitle'        => $body['subtitle']        ?? null,
        ':category_id'     => $catId,
        ':exam_type'       => $body['exam_type'],
        ':pages'           => (int)($body['pages']     ?? 0),
        ':file_size'       => $body['file_size']       ?? null,
        ':file_url'        => $body['file_url']        ?? null,
        ':thumbnail_color' => $body['thumbnail_color'] ?? '#6C63FF',
        ':is_new'          => (int)($body['is_new']    ?? 0),
    ]);

    jsonResponse(['success' => true, 'id' => (int)$db->lastInsertId()], 201);
}

// ── PUT: update ──────────────────────────────────────────────────────────────
if ($method === 'PUT') {
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    if (empty($body['id'])) {
        jsonResponse(['success' => false, 'error' => 'Missing id'], 422);
    }

    $allowed = ['title','subtitle','exam_type','pages','file_size','file_url','thumbnail_color','is_new','is_active'];
    $sets = []; $params = [':id' => (int)$body['id']];
    foreach ($allowed as $f) {
        if (array_key_exists($f, $body)) {
            $sets[]        = "`$f` = :$f";
            $params[":$f"] = $body[$f];
        }
    }
    if (empty($sets)) {
        jsonResponse(['success' => false, 'error' => 'Nothing to update'], 422);
    }

    $stmt = $db->prepare("UPDATE `fb_documents` SET " . implode(', ', $sets) . " WHERE id = :id");
    $stmt->execute($params);
    jsonResponse(['success' => true, 'affected' => $stmt->rowCount()]);
}

// ── DELETE: soft delete ───────────────────────────────────────────────────────
if ($method === 'DELETE') {
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) {
        jsonResponse(['success' => false, 'error' => 'Missing id'], 422);
    }
    $stmt = $db->prepare("UPDATE `fb_documents` SET is_active = 0 WHERE id = :id");
    $stmt->execute([':id' => $id]);
    jsonResponse(['success' => true, 'affected' => $stmt->rowCount()]);
}

jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
