<?php
require_once 'config.php';

$db = getDB();

// Reuse requireAuth from profile_update pattern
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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
}

$userId = requireAuth($db);

$body = json_decode(file_get_contents('php://input'), true) ?? [];

$examId      = (int)($body['exam_id']             ?? 0);
$answers     = $body['answers']                    ?? [];
$timeSpent   = isset($body['time_spent_seconds'])
                   ? (int)$body['time_spent_seconds']
                   : null;

if ($examId <= 0) {
    jsonResponse(['success' => false, 'error' => 'Geçersiz sınav ID'], 400);
}
if (!is_array($answers)) {
    jsonResponse(['success' => false, 'error' => 'Geçersiz cevaplar'], 400);
}

// ── Fetch exam (must be active) ───────────────────────────────────────────────
$examStmt = $db->prepare("SELECT id FROM fb_exams WHERE id = :id AND is_active = 1");
$examStmt->execute([':id' => $examId]);
if (!$examStmt->fetch()) {
    jsonResponse(['success' => false, 'error' => 'Sınav bulunamadı'], 404);
}

// ── Fetch all questions WITH correct answers ──────────────────────────────────
$qstmt = $db->prepare(
    "SELECT id, question_text,
            option_a, option_b, option_c, option_d, option_e,
            correct_answer, explanation, video_url
     FROM fb_questions
     WHERE exam_id = :exam_id
     ORDER BY sort_order ASC, id ASC"
);
$qstmt->execute([':exam_id' => $examId]);
$questions = $qstmt->fetchAll();

if (empty($questions)) {
    jsonResponse(['success' => false, 'error' => 'Bu sınavda soru bulunamadı'], 422);
}

// ── Compute score ─────────────────────────────────────────────────────────────
$score       = 0;
$total       = count($questions);
$corrections = [];

foreach ($questions as $q) {
    $qid        = (int)$q['id'];
    $userAnswer = isset($answers[(string)$qid])
                      ? strtoupper(trim((string)$answers[(string)$qid]))
                      : null;
    $correct    = strtoupper(trim($q['correct_answer']));
    $isCorrect  = ($userAnswer !== null && $userAnswer !== '' && $userAnswer === $correct);

    if ($isCorrect) $score++;

    // Build options map
    $options = [
        'A' => $q['option_a'],
        'B' => $q['option_b'],
        'C' => $q['option_c'],
        'D' => $q['option_d'],
    ];
    if (!empty($q['option_e'])) {
        $options['E'] = $q['option_e'];
    }

    $corrections[] = [
        'question_id'    => $qid,
        'question_text'  => $q['question_text'],
        'your_answer'    => ($userAnswer === '' || $userAnswer === null) ? null : $userAnswer,
        'correct_answer' => $correct,
        'is_correct'     => $isCorrect,
        'explanation'    => $q['explanation'],
        'video_url'      => $q['video_url'],
        'options'        => $options,
    ];
}

$percentage = $total > 0 ? round(($score / $total) * 100, 1) : 0.0;

// ── Save result ───────────────────────────────────────────────────────────────
$ins = $db->prepare(
    "INSERT INTO fb_exam_results
        (user_id, exam_id, score, total, answers, time_spent_seconds)
     VALUES
        (:user_id, :exam_id, :score, :total, :answers, :time_spent)"
);
$ins->execute([
    ':user_id'    => $userId,
    ':exam_id'    => $examId,
    ':score'      => $score,
    ':total'      => $total,
    ':answers'    => json_encode($answers, JSON_UNESCAPED_UNICODE),
    ':time_spent' => $timeSpent,
]);

jsonResponse([
    'success'            => true,
    'score'              => $score,
    'total'              => $total,
    'percentage'         => $percentage,
    'time_spent_seconds' => $timeSpent,
    'corrections'        => $corrections,
]);
