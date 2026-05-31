<?php
require_once 'config.php';

$db = getDB();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
}

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    jsonResponse(['success' => false, 'error' => 'Geçersiz sınav ID'], 400);
}

// ── Fetch exam metadata ───────────────────────────────────────────────────────
$stmt = $db->prepare(
    "SELECT id, title, description, exam_type, difficulty,
            duration_minutes, question_count, sort_order, created_at
     FROM fb_exams
     WHERE id = :id AND is_active = 1"
);
$stmt->execute([':id' => $id]);
$exam = $stmt->fetch();

if (!$exam) {
    jsonResponse(['success' => false, 'error' => 'Sınav bulunamadı'], 404);
}

$exam['id']               = (int)$exam['id'];
$exam['duration_minutes'] = (int)$exam['duration_minutes'];
$exam['question_count']   = (int)$exam['question_count'];
$exam['sort_order']       = (int)$exam['sort_order'];

// ── Fetch questions WITHOUT correct_answer, explanation, video_url ────────────
$qstmt = $db->prepare(
    "SELECT id, exam_id, question_text,
            option_a, option_b, option_c, option_d, option_e,
            sort_order
     FROM fb_questions
     WHERE exam_id = :exam_id
     ORDER BY sort_order ASC, id ASC"
);
$qstmt->execute([':exam_id' => $id]);
$questions = $qstmt->fetchAll();

foreach ($questions as &$q) {
    $q['id']         = (int)$q['id'];
    $q['exam_id']    = (int)$q['exam_id'];
    $q['sort_order'] = (int)$q['sort_order'];
    if ($q['option_e'] === null) {
        unset($q['option_e']);
    }
}
unset($q);

jsonResponse(['success' => true, 'exam' => $exam, 'questions' => $questions]);
