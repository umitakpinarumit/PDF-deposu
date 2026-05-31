<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
header('Content-Type: application/json');
$auth = isset($_SERVER['HTTP_AUTHORIZATION']) ? $_SERVER['HTTP_AUTHORIZATION'] : '';
if (strpos($auth, 'yokdil_setup_2025') === false) {
    http_response_code(403); echo json_encode(['error'=>'forbidden']); exit;
}
require_once 'config.php';
$db = getDB();
// user 2'nin tam tokenını al ve user_stats'ı çağır
$tok = $db->query("SELECT token FROM fb_user_tokens WHERE user_id = 2 AND expires_at > NOW() LIMIT 1")->fetchColumn();
$opts = ['http'=>['header'=>"Authorization: Bearer $tok\r\n", 'ignore_errors'=>true]];
$ctx  = stream_context_create($opts);
$raw  = file_get_contents('http://euprathessoft.com/yokdil-api/user_stats.php', false, $ctx);
echo $raw;
