<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/gameplay.php';

$admin = require_admin();
$pdo = get_pdo();

$gameId = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT g.*, q.title FROM games g JOIN quizzes q ON q.id = g.quiz_id WHERE g.id = ?');
$stmt->execute([$gameId]);
$game = $stmt->fetch();
if (!$game) {
    http_response_code(404);
    die('Game not found.');
}

$stmt = $pdo->prepare(
    'SELECT p.id, p.nickname, p.student_id, p.avatar, p.score, COUNT(a.id) AS answered, COALESCE(SUM(a.is_correct), 0) AS correct, AVG(a.answer_time_ms) AS avg_ms
     FROM players p LEFT JOIN answers a ON a.player_id = p.id
     WHERE p.game_id = ? GROUP BY p.id ORDER BY p.score DESC, p.id ASC'
);
$stmt->execute([$gameId]);
$players = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT * FROM questions WHERE quiz_id = ? ORDER BY order_index');
$stmt->execute([$game['quiz_id']]);
$questions = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT question_id, selected_option, is_correct FROM answers WHERE game_id = ?');
$stmt->execute([$gameId]);
$dist = [];      // per question: how many times each letter was chosen
$answeredBy = []; // per question: how many students answered
$rightBy = [];    // per question: how many got it fully right
foreach ($stmt->fetchAll() as $row) {
    $qid = (int) $row['question_id'];
    $answeredBy[$qid] = ($answeredBy[$qid] ?? 0) + 1;
    $rightBy[$qid] = ($rightBy[$qid] ?? 0) + (int) $row['is_correct'];
    foreach (str_split((string) $row['selected_option']) as $letter) {
        $dist[$qid][$letter] = ($dist[$qid][$letter] ?? 0) + 1;
    }
}

$playerCount = count($players);
$scores = array_column($players, 'score');
$topScore = $scores ? max($scores) : 0;
$avgScore = $scores ? array_sum($scores) / count($scores) : 0;
$totalAnswers = array_sum(array_column($players, 'answered'));
$totalCorrect = array_sum(array_column($players, 'correct'));
$accuracy = $totalAnswers > 0 ? round($totalCorrect / $totalAnswers * 100) : null;
$statusLabels = ['lobby' => 'Not started', 'question' => 'In progress', 'reveal' => 'In progress', 'leaderboard' => 'In progress', 'ended' => 'Finished'];
?>
<?php admin_header('Game report', 'history', true); ?>
  <div class="list-header">
    <div>
      <h1><?= htmlspecialchars($game['title']) ?><?= (int) ($game['timed'] ?? 1) === 0 ? ' <span class="pill pill-open">No timer</span>' : '' ?></h1>
      <p class="muted-left">Code <?= htmlspecialchars($game['pin']) ?> &middot; <?= htmlspecialchars(date('d M Y, H:i', strtotime($game['created_at']))) ?> &middot; <?= $statusLabels[$game['status']] ?></p>
    </div>
    <?php if ($playerCount): ?><a href="game_export.php?id=<?= $gameId ?>" class="btn btn-secondary">Download CSV</a><?php endif; ?>
  </div>

  <div class="stat-grid">
    <div class="stat-card"><div class="stat-num"><?= $playerCount ?></div><div class="stat-label">Players</div></div>
    <div class="stat-card"><div class="stat-num"><?= (int) $topScore ?></div><div class="stat-label">Highest score<?= $players ? '<br><small>' . htmlspecialchars($players[0]['nickname']) . '</small>' : '' ?></div></div>
    <div class="stat-card"><div class="stat-num"><?= (int) round($avgScore) ?></div><div class="stat-label">Average score</div></div>
    <div class="stat-card"><div class="stat-num"><?= $accuracy !== null ? $accuracy . '%' : '–' ?></div><div class="stat-label">Answers correct</div></div>
  </div>

  <h2>Players</h2>
  <?php if (!$players): ?>
    <p class="empty-state">Nobody joined this game.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th class="num">Rank</th><th>Student ID</th><th>Name</th><th class="num">Score</th><th class="num">Correct</th><th class="num">Answered</th><th class="num">Avg. answer time</th></tr></thead>
        <tbody>
        <?php foreach ($players as $i => $p): ?>
          <tr>
            <td class="num"><?= $i + 1 ?></td>
            <td><?= $p['student_id'] !== null ? htmlspecialchars($p['student_id']) : '–' ?></td>
            <td><span class="av av-xs" data-avatar="<?= htmlspecialchars(avatar_or_default($p['avatar'], (int) $p['id'])) ?>"></span> <?= htmlspecialchars($p['nickname']) ?></td>
            <td class="num"><?= (int) $p['score'] ?></td>
            <td class="num"><?= (int) $p['correct'] ?></td>
            <td class="num"><?= (int) $p['answered'] ?></td>
            <td class="num"><?= $p['avg_ms'] !== null ? number_format((float) $p['avg_ms'] / 1000, 1) . ' s' : '–' ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <h2>Questions</h2>
  <?php if (!$questions): ?>
    <p class="empty-state">The questions for this quiz are no longer available.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th class="num">#</th><th>Question</th><th class="num">Answered</th><th class="num">Correct</th><th>Answers (A / B / C / D)</th></tr></thead>
        <tbody>
        <?php foreach ($questions as $n => $q):
            $d = $dist[(int) $q['id']] ?? [];
            $answered = $answeredBy[(int) $q['id']] ?? 0;
            $right = $rightBy[(int) $q['id']] ?? 0;
            $correctSet = question_correct_letters($q);
            $letters = question_valid_letters($q);
            ?>
          <tr>
            <td class="num"><?= $n + 1 ?></td>
            <td><?= nl2br(htmlspecialchars($q['question_text'])) ?></td>
            <td class="num"><?= $answered ?></td>
            <td class="num"><?= $answered > 0 ? round($right / $answered * 100) . '%' : '–' ?></td>
            <td class="dist-cell">
              <?php foreach ($letters as $L): $isRight = strpos($correctSet, $L) !== false; ?>
                <span class="dist-item opt-<?= $L ?><?= $isRight ? ' is-correct' : '' ?>" title="<?= htmlspecialchars($q['option_' . $L]) ?>"><?= strtoupper($L) ?>: <?= $d[$L] ?? 0 ?><?= $isRight ? ' ✓' : '' ?></span>
              <?php endforeach; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
<?php admin_footer(['avatars.js']); ?>
