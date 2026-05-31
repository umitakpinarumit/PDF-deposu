<?php
require_once 'config.php';

$db     = getDB();
$method = $_SERVER['REQUEST_METHOD'];

// GET: list downloaded document ids for a device
if ($method === 'GET') {
    $deviceId = $_GET['device_id'] ?? '';
    if (!$deviceId) {
        jsonResponse(['success' => false, 'error' => 'Missing device_id'], 422);
    }
    $stmt = $db->prepare(
        "SELECT document_id FROM `fb_device_downloads` WHERE device_id = :did"
    );
    $stmt->execute([':did' => $deviceId]);
    $ids = array_column($stmt->fetchAll(), 'document_id');
    jsonResponse(['success' => true, 'downloaded_ids' => array_map('intval', $ids)]);
}

// POST: mark document as downloaded
if ($method === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    if (empty($body['device_id']) || empty($body['document_id'])) {
        jsonResponse(['success' => false, 'error' => 'Missing device_id or document_id'], 422);
    }
    $stmt = $db->prepare(
        "INSERT IGNORE INTO `fb_device_downloads` (device_id, document_id)
         VALUES (:did, :docid)"
    );
    $stmt->execute([
        ':did'   => $body['device_id'],
        ':docid' => (int)$body['document_id'],
    ]);
    jsonResponse(['success' => true, 'inserted' => $stmt->rowCount()]);
}

// DELETE: remove download record
if ($method === 'DELETE') {
    $deviceId   = $_GET['device_id']   ?? '';
    $documentId = (int)($_GET['document_id'] ?? 0);
    if (!$deviceId || !$documentId) {
        jsonResponse(['success' => false, 'error' => 'Missing params'], 422);
    }
    $stmt = $db->prepare(
        "DELETE FROM `fb_device_downloads` WHERE device_id = :did AND document_id = :docid"
    );
    $stmt->execute([':did' => $deviceId, ':docid' => $documentId]);
    jsonResponse(['success' => true, 'affected' => $stmt->rowCount()]);
}

jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
