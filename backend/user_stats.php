<?php
require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
}

$header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
$token  = str_replace('Bearer ', '', $header) ?: ($_GET['token'] ?? '');

if (!$token) {
    jsonResponse(['success' => false, 'error' => 'Unauthorized'], 401);
}

$db = getDB();

// Eski şemada created_at yoksa ekle
$chk = $db->query("SHOW COLUMNS FROM `fb_study_history` LIKE 'created_at'");
if ($chk->rowCount() === 0) {
    $db->exec("ALTER TABLE `fb_study_history` ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP");
}

$stmt = $db->prepare(
    "SELECT user_id FROM `fb_user_tokens` WHERE token = :token AND expires_at > NOW()"
);
$stmt->execute([':token' => $token]);
$row = $stmt->fetch();

if (!$row) {
    jsonResponse(['success' => false, 'error' => 'Geçersiz veya süresi dolmuş token'], 401);
}
$userId = (int)$row['user_id'];

// ── Toplam çalışma süresi (dakika) ────────────────────────────────────────────
$stmt = $db->prepare(
    "SELECT COALESCE(SUM(duration_sec), 0) FROM `fb_study_history` WHERE user_id = :uid"
);
$stmt->execute([':uid' => $userId]);
$studyMinutes = (int)round((int)$stmt->fetchColumn() / 60);

// ── Bugünkü çalışma (saniye) ──────────────────────────────────────────────────
$stmt = $db->prepare(
    "SELECT COALESCE(SUM(duration_sec), 0) FROM `fb_study_history`
     WHERE user_id = :uid AND DATE(created_at) = CURDATE()"
);
$stmt->execute([':uid' => $userId]);
$todayStudySec = (int)$stmt->fetchColumn();

// ── Açılan benzersiz doküman sayısı ───────────────────────────────────────────
$stmt = $db->prepare(
    "SELECT COUNT(DISTINCT document_id) FROM `fb_study_history` WHERE user_id = :uid"
);
$stmt->execute([':uid' => $userId]);
$openedDocs = (int)$stmt->fetchColumn();

// ── Favori sayısı ─────────────────────────────────────────────────────────────
$stmt = $db->prepare(
    "SELECT COUNT(*) FROM `fb_favorites` WHERE user_id = :uid"
);
$stmt->execute([':uid' => $userId]);
$favoriteCount = (int)$stmt->fetchColumn();

// ── Çalışma serisi (streak) ───────────────────────────────────────────────────
$stmt = $db->prepare(
    "SELECT DATE(created_at) AS study_date
     FROM `fb_study_history`
     WHERE user_id = :uid
     GROUP BY DATE(created_at)
     ORDER BY study_date DESC
     LIMIT 366"
);
$stmt->execute([':uid' => $userId]);
$days = $stmt->fetchAll(PDO::FETCH_COLUMN);

$streak = 0;
if (!empty($days)) {
    $today     = new DateTimeImmutable('today');
    $yesterday = $today->modify('-1 day');
    $firstDay  = new DateTimeImmutable($days[0]);

    // Seri yalnızca bugün veya dün çalışıldıysa devam eder
    if ($firstDay->format('Y-m-d') === $today->format('Y-m-d')
        || $firstDay->format('Y-m-d') === $yesterday->format('Y-m-d')
    ) {
        $streak  = 1;
        $prevDay = $firstDay;
        for ($i = 1; $i < count($days); $i++) {
            $curDay = new DateTimeImmutable($days[$i]);
            if ((int)$prevDay->diff($curDay)->days === 1) {
                $streak++;
                $prevDay = $curDay;
            } else {
                break;
            }
        }
    }
}

// ── Son çalışılan dokümanlar (en fazla 5, benzersiz doküman) ──────────────────
$stmt = $db->prepare(
    "SELECT sh.document_id, MAX(sh.created_at) AS opened_at,
            SUM(sh.duration_sec) AS duration_sec,
            d.title, d.thumbnail_color, d.file_url
     FROM `fb_study_history` sh
     JOIN `fb_documents` d ON d.id = sh.document_id
     WHERE sh.user_id = :uid
     GROUP BY sh.document_id, d.title, d.thumbnail_color, d.file_url
     ORDER BY opened_at DESC
     LIMIT 5"
);
$stmt->execute([':uid' => $userId]);
$recentHistory = $stmt->fetchAll();
foreach ($recentHistory as &$h) {
    $h['document_id']  = (int)$h['document_id'];
    $h['duration_sec'] = (int)$h['duration_sec'];
}
unset($h);

// ── Son 7 günlük çalışma (günlük dakika) ─────────────────────────────────────
$stmt = $db->prepare(
    "SELECT DATE(created_at) AS day, ROUND(SUM(duration_sec)/60) AS minutes
     FROM `fb_study_history`
     WHERE user_id = :uid AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
     GROUP BY DATE(created_at)"
);
$stmt->execute([':uid' => $userId]);
$rawWeekly = $stmt->fetchAll(PDO::FETCH_KEY_PAIR); // [date => minutes]

// Son 7 günü sıralı dizi olarak doldur (sıfır olanlar dahil)
$weeklyData = [];
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $weeklyData[] = [
        'date'    => $date,
        'minutes' => isset($rawWeekly[$date]) ? (int)$rawWeekly[$date] : 0,
    ];
}

// ── Sınav tipine göre dağılım ────────────────────────────────────────────────
$stmt = $db->prepare(
    "SELECT d.exam_type, ROUND(SUM(sh.duration_sec)/60) AS minutes
     FROM `fb_study_history` sh
     JOIN `fb_documents` d ON d.id = sh.document_id
     WHERE sh.user_id = :uid
     GROUP BY d.exam_type"
);
$stmt->execute([':uid' => $userId]);
$examBreakdown = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($examBreakdown as &$e) { $e['minutes'] = (int)$e['minutes']; }
unset($e);

// ── Zorluk seviyesine göre dağılım ───────────────────────────────────────────
$stmt = $db->prepare(
    "SELECT d.difficulty, COUNT(DISTINCT sh.document_id) AS doc_count
     FROM `fb_study_history` sh
     JOIN `fb_documents` d ON d.id = sh.document_id
     WHERE sh.user_id = :uid AND d.difficulty IS NOT NULL
     GROUP BY d.difficulty"
);
$stmt->execute([':uid' => $userId]);
$diffBreakdown = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($diffBreakdown as &$d) { $d['doc_count'] = (int)$d['doc_count']; }
unset($d);

// ── Deneme istatistikleri ─────────────────────────────────────────────────────
$examsTaken          = 0;
$bestScore           = 0;
$avgScore            = 0;
$totalQuestionsAnswered = 0;

try {
    $s = $db->prepare(
        "SELECT COUNT(*) AS taken,
                MAX(ROUND(score / NULLIF(total,0) * 100)) AS best,
                ROUND(AVG(ROUND(score / NULLIF(total,0) * 100))) AS avg_pct,
                SUM(total) AS total_q
         FROM fb_exam_results WHERE user_id = :uid"
    );
    $s->execute([':uid' => $userId]);
    $er = $s->fetch();
    if ($er && $er['taken'] > 0) {
        $examsTaken             = (int)$er['taken'];
        $bestScore              = (int)($er['best']    ?? 0);
        $avgScore               = (int)($er['avg_pct'] ?? 0);
        $totalQuestionsAnswered = (int)($er['total_q'] ?? 0);
    }
} catch (PDOException $e) {
    // Tablo henüz oluşturulmamış olabilir
}

jsonResponse([
    'success' => true,
    'data'    => [
        'study_minutes'           => $studyMinutes,
        'today_study_sec'         => $todayStudySec,
        'opened_docs'             => $openedDocs,
        'favorite_count'          => $favoriteCount,
        'streak_days'             => $streak,
        'recent_history'          => $recentHistory,
        'weekly_data'             => $weeklyData,
        'exam_breakdown'          => $examBreakdown,
        'difficulty_breakdown'    => $diffBreakdown,
        'exams_taken'             => $examsTaken,
        'best_score'              => $bestScore,
        'avg_score'               => $avgScore,
        'total_questions_answered'=> $totalQuestionsAnswered,
    ],
]);
