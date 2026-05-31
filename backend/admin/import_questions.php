<?php
require_once 'config.php';
requireLogin();

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

$body   = json_decode(file_get_contents('php://input'), true) ?? [];
$examId = (int)($body['exam_id']   ?? 0);
$rows   = $body['questions']        ?? [];

if (!$examId || !is_array($rows) || count($rows) === 0) {
    echo json_encode(['success' => false, 'error' => 'Geçersiz veri']);
    exit;
}

$db = db();

// Deneme var mı?
$chk = $db->prepare("SELECT id FROM fb_exams WHERE id=:id");
$chk->execute([':id' => $examId]);
if (!$chk->fetch()) {
    echo json_encode(['success' => false, 'error' => 'Deneme bulunamadı']);
    exit;
}

$allowed = ['A','B','C','D','E'];
$inserted = 0;
$errors   = [];

$stmt = $db->prepare(
    "INSERT INTO fb_questions
        (exam_id, question_text, option_a, option_b, option_c, option_d,
         option_e, correct_answer, explanation, video_url, sort_order)
     VALUES
        (:exam_id, :question_text, :option_a, :option_b, :option_c, :option_d,
         :option_e, :correct_answer, :explanation, :video_url, :sort_order)"
);

// Mevcut max sort_order al
$maxSort = (int)$db->query("SELECT COALESCE(MAX(sort_order),0) FROM fb_questions WHERE exam_id=$examId")->fetchColumn();

$db->beginTransaction();
try {
    foreach ($rows as $i => $row) {
        $n = $i + 1;

        $qt = trim($row['question_text'] ?? '');
        $oa = trim($row['option_a']       ?? '');
        $ob = trim($row['option_b']       ?? '');
        $oc = trim($row['option_c']       ?? '');
        $od = trim($row['option_d']       ?? '');
        $oe = trim($row['option_e']       ?? '') ?: null;
        $ca = strtoupper(trim($row['correct_answer'] ?? ''));
        $ex = trim($row['explanation']    ?? '') ?: null;
        $vu = trim($row['video_url']      ?? '') ?: null;

        if (!$qt)                       { $errors[] = "Soru $n: soru metni boş";    continue; }
        if (!$oa || !$ob || !$oc || !$od) { $errors[] = "Soru $n: A-D şıkları zorunlu"; continue; }
        if (!in_array($ca, $allowed))   { $errors[] = "Soru $n: geçersiz doğru cevap '$ca'"; continue; }

        $stmt->execute([
            ':exam_id'        => $examId,
            ':question_text'  => $qt,
            ':option_a'       => $oa,
            ':option_b'       => $ob,
            ':option_c'       => $oc,
            ':option_d'       => $od,
            ':option_e'       => $oe,
            ':correct_answer' => $ca,
            ':explanation'    => $ex,
            ':video_url'      => $vu,
            ':sort_order'     => ++$maxSort,
        ]);
        $inserted++;
    }

    // question_count güncelle
    $cnt = (int)$db->query("SELECT COUNT(*) FROM fb_questions WHERE exam_id=$examId")->fetchColumn();
    $db->prepare("UPDATE fb_exams SET question_count=:c WHERE id=:id")->execute([':c'=>$cnt,':id'=>$examId]);

    $db->commit();
} catch (PDOException $e) {
    $db->rollBack();
    echo json_encode(['success' => false, 'error' => 'DB hatası: ' . $e->getMessage()]);
    exit;
}

echo json_encode([
    'success'  => true,
    'inserted' => $inserted,
    'errors'   => $errors,
    'total'    => count($rows),
]);
