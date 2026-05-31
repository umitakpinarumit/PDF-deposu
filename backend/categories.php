<?php
require_once 'config.php';

$db = getDB();

$stmt = $db->prepare(
    "SELECT id, slug, name, subtitle, icon, sort_order
     FROM `fb_categories`
     WHERE is_active = 1
     ORDER BY sort_order ASC"
);
$stmt->execute();
$rows = $stmt->fetchAll();

// Attach document count per category
$countStmt = $db->prepare(
    "SELECT category_id, COUNT(*) AS cnt
     FROM `fb_documents`
     WHERE is_active = 1
     GROUP BY category_id"
);
$countStmt->execute();
$counts = [];
foreach ($countStmt->fetchAll() as $c) {
    $counts[(int)$c['category_id']] = (int)$c['cnt'];
}

foreach ($rows as &$row) {
    $row['id']         = (int)$row['id'];
    $row['sort_order'] = (int)$row['sort_order'];
    $row['count']      = $counts[(int)$row['id']] ?? 0;
}
unset($row);

jsonResponse(['success' => true, 'data' => $rows]);
