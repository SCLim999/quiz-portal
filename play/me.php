<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/gameplay.php';
require_once __DIR__ . '/../includes/tests.php';

$pdo = get_pdo();

if (isset($_GET['logout'])) {
    unset($_SESSION['student_ref']);
    header('Location: me.php');
    exit;
}

$student = null;
if (!empty($_SESSION['student_ref'])) {
    try {
        $stmt = $pdo->prepare('SELECT id, student_id, name, avatar FROM students WHERE student_id = ?');
        $stmt->execute([$_SESSION['student_ref']]);
        $student = $stmt->fetch() ?: null;
    } catch (PDOException $e) {
        $student = null;
    }
    if ($student === null) {
        unset($_SESSION['student_ref']);
    }
}

$games = [];
$summary = null;
if ($student !== null) {
    $stmt = $pdo->prepare(
        "SELECT p.id AS player_id, p.game_id, p.score, p.best_streak, p.team, g.created_at, g.team_count, q.title,
                (SELECT COUNT(*) + 1 FROM players p2 WHERE p2.game_id = p.game_id AND p2.score > p.score) AS rank_pos,
                (SELECT COUNT(*) FROM players p3 WHERE p3.game_id = p.game_id) AS total_players,
                (SELECT COUNT(*) FROM answers a WHERE a.player_id = p.id) AS answered,
                (SELECT COALESCE(SUM(a.is_correct), 0) FROM answers a WHERE a.player_id = p.id) AS correct
         FROM players p JOIN games g ON g.id = p.game_id AND g.status = 'ended' JOIN quizzes q ON q.id = g.quiz_id
         WHERE p.student_id = ? ORDER BY g.created_at DESC, g.id DESC LIMIT 50"
    );
    $stmt->execute([$student['student_id']]);
    $games = $stmt->fetchAll();

    $answered = $correct = $best = $scoreSum = 0;
    foreach ($games as &$g) {
        $badges = compute_game_badges($pdo, (int) $g['game_id']);
        $g['badges'] = $badges[(int) $g['player_id']] ?? [];
        $answered += (int) $g['answered'];
        $correct += (int) $g['correct'];
        $best = max($best, (int) $g['best_streak']);
        $scoreSum += (int) $g['score'];
    }
    unset($g);
    $maxScore = max(1, ...array_map(fn($g) => (int) $g['score'], $games ?: [['score' => 1]]));
    $summary = [
        'games' => count($games),
        'avg' => $games ? (int) round($scoreSum / count($games)) : 0,
        'accuracy' => $answered > 0 ? (int) round($correct / $answered * 100) : null,
        'best_streak' => $best,
        'wins' => count(array_filter($games, fn($g) => (int) $g['rank_pos'] === 1 && (int) $g['score'] > 0)),
        'max' => $maxScore,
    ];

    // Questions this student got wrong or ran out of time on in finished games, newest first.
    $stmt = $pdo->prepare(
        "SELECT qu.*, a.selected_option, qz.title AS quiz_title, g.created_at AS played_at
         FROM answers a
         JOIN players p ON p.id = a.player_id AND p.student_id = ?
         JOIN games g ON g.id = a.game_id AND g.status = 'ended'
         JOIN quizzes qz ON qz.id = g.quiz_id
         JOIN questions qu ON qu.id = a.question_id
         WHERE a.is_correct = 0
         ORDER BY g.created_at DESC, g.id DESC, qu.order_index LIMIT 60"
    );
    $stmt->execute([$student['student_id']]);
    $mistakes = $stmt->fetchAll();

    // Finished tests, newest first.
    try {
        $stmt = $pdo->prepare(
            'SELECT a.id, a.score, a.total, a.submitted_at, t.pass_mark, q.title
             FROM test_attempts a JOIN tests t ON t.id = a.test_id JOIN quizzes q ON q.id = t.quiz_id
             WHERE a.student_id = ? AND a.submitted_at IS NOT NULL ORDER BY a.submitted_at DESC LIMIT 50'
        );
        $stmt->execute([$student['student_id']]);
        $myTests = $stmt->fetchAll();
    } catch (PDOException $e) {
        $myTests = [];
    }
}

function option_text_list(array $q, string $letters): string
{
    $parts = [];
    foreach (str_split($letters) as $l) {
        if (in_array($l, ['a', 'b', 'c', 'd'], true)) {
            $parts[] = strtoupper($l) . '. ' . $q["option_$l"];
        }
    }
    return implode(' / ', $parts);
}
?>
<!DOCTYPE html>
<html lang="en"<?= theme_attr() ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Student sign in — Quiz Portal</title>
<link rel="stylesheet" href="../assets/style.css?v=<?= asset_v('assets/style.css') ?>">
<?= scene_link() ?>
</head>
<?php if ($student === null): ?>
<body class="join-page">
  <div class="join-card">
    <h1>Student sign in</h1>
    <p class="muted-left" style="text-align:center;margin-top:-8px;">See your results, badges and tests.</p>
    <?php if (GOOGLE_CLIENT_ID !== ''): ?>
      <div id="student-google" class="google-wrap" data-client-id="<?= htmlspecialchars(GOOGLE_CLIENT_ID) ?>" data-api="../api/student_google.php" data-redirect="me.php"></div>
      <p id="student-google-error" class="error" style="display:none;margin-top:12px;"></p>
      <div class="or-divider"><span>or use your student ID</span></div>
    <?php endif; ?>
    <form id="me-form">
      <label for="me-id">Student ID</label>
      <input type="text" id="me-id" maxlength="20" autocomplete="username" autocapitalize="characters" required>
      <label for="me-pw">Password</label>
      <input type="password" id="me-pw" autocomplete="current-password" required>
      <p class="hint">First time? Your temporary password is your student ID.</p>
      <p id="me-notice" class="success" style="display:none;margin-top:14px;"></p>
      <div id="me-newpw-row" style="display:none">
        <label for="me-new">New password (at least 8 characters)</label>
        <input type="password" id="me-new" minlength="8" autocomplete="new-password">
        <label for="me-new2">Confirm new password</label>
        <input type="password" id="me-new2" minlength="8" autocomplete="new-password">
      </div>
      <button type="submit" class="btn btn-block">Log in</button>
      <p id="me-error" class="error" style="display:none"></p>
    </form>
    <p class="link-row"><a href="index.php">&larr; Join a game</a> &nbsp;&middot;&nbsp; <a href="password.php">Change my password</a></p>
  </div>
  <script src="../assets/me.js?v=<?= asset_v('assets/me.js') ?>"></script>
  <?php if (GOOGLE_CLIENT_ID !== ''): ?><script src="../assets/student_google.js?v=<?= asset_v('assets/student_google.js') ?>"></script><?php endif; ?>
</body>
<?php else: ?>
<body class="student-page">
  <div class="student-wrap">
    <div class="student-head">
      <div class="student-id-line">
        <span class="av av-lg" id="me-avatar" data-avatar="<?= htmlspecialchars(avatar_or_default($student['avatar'], (int) $student['id'])) ?>"></span>
        <div>
          <h1><?= htmlspecialchars($student['name']) ?></h1>
          <p class="muted-left" style="margin:0;"><?= htmlspecialchars($student['student_id']) ?></p>
        </div>
      </div>
      <div class="student-links">
        <a class="btn btn-secondary btn-sm" href="index.php">Join a game</a>
        <a class="btn btn-secondary btn-sm" href="password.php">Change password</a>
        <a class="btn btn-secondary btn-sm" href="me.php?logout=1">Log out</a>
      </div>
    </div>

    <details class="card student-avatar-box">
      <summary>Change my avatar</summary>
      <div id="me-avatar-picker" data-current="<?= htmlspecialchars(avatar_or_default($student['avatar'], (int) $student['id'])) ?>"></div>
      <p id="me-avatar-status" class="hint"></p>
    </details>

    <div class="stat-grid" style="margin-top:18px;">
      <div class="stat-card"><div class="stat-num"><?= $summary['games'] ?></div><div class="stat-label">Games played</div></div>
      <div class="stat-card"><div class="stat-num"><?= $summary['avg'] ?></div><div class="stat-label">Average score</div></div>
      <div class="stat-card"><div class="stat-num"><?= $summary['accuracy'] !== null ? $summary['accuracy'] . '%' : '–' ?></div><div class="stat-label">Answers correct</div></div>
      <div class="stat-card"><div class="stat-num"><?= $summary['wins'] ?></div><div class="stat-label">Wins<br><small>Best streak: <?= $summary['best_streak'] ?></small></div></div>
    </div>

    <h2>My games</h2>
    <?php if (!$games): ?>
      <p class="empty-state">No finished games yet. Join one with a code from your teacher.</p>
    <?php else: ?>
      <div class="game-list">
        <?php foreach ($games as $g): $acc = $g['answered'] > 0 ? (int) round($g['correct'] / $g['answered'] * 100) : null; ?>
          <div class="game-card">
            <div class="game-card-top">
              <div>
                <div class="title"><?= htmlspecialchars($g['title']) ?></div>
                <div class="meta"><?= htmlspecialchars(date('d M Y, H:i', strtotime($g['created_at']))) ?><?= $g['team'] ? ' &middot; Team ' . htmlspecialchars(TEAM_NAMES[(int) $g['team'] - 1]) : '' ?></div>
              </div>
              <div class="rank-badge<?= (int) $g['rank_pos'] === 1 ? ' first' : '' ?>">#<?= (int) $g['rank_pos'] ?><small>of <?= (int) $g['total_players'] ?></small></div>
            </div>
            <div class="score-bar"><span style="width:<?= (int) round($g['score'] / $summary['max'] * 100) ?>%"></span></div>
            <div class="game-card-stats">
              <span><strong><?= (int) $g['score'] ?></strong> points</span>
              <span><strong><?= $acc !== null ? $acc . '%' : '–' ?></strong> correct</span>
              <?php if ((int) $g['best_streak'] >= 2): ?><span>Best streak <strong><?= (int) $g['best_streak'] ?></strong></span><?php endif; ?>
            </div>
            <?php if ($g['badges']): ?><div class="badge-line"><?php foreach ($g['badges'] as $b): ?><span class="badge-pill dark"><?= htmlspecialchars($b) ?></span><?php endforeach; ?></div><?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if (!empty($myTests)): ?>
      <h2>My tests</h2>
      <div class="game-list">
        <?php foreach ($myTests as $t): $g = test_grade((int) $t['score'], (int) $t['total'], (int) $t['pass_mark']); ?>
          <a class="game-card" href="../test/take.php?attempt=<?= (int) $t['id'] ?>" style="display:block;text-decoration:none;color:inherit;">
            <div class="game-card-top">
              <div>
                <div class="title"><?= htmlspecialchars($t['title']) ?></div>
                <div class="meta"><?= htmlspecialchars(date('d M Y, H:i', strtotime($t['submitted_at']))) ?> &middot; <?= (int) $t['score'] ?> / <?= (int) $t['total'] ?> &middot; <?= test_pct_text($g['pct']) ?></div>
              </div>
              <div class="rank-badge"><?= $g['letter'] ?><small><?= $g['passed'] ? 'pass' : 'fail' ?></small></div>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if (!empty($mistakes)): ?>
      <details class="card mistakes-box">
        <summary>Review my mistakes (<?= count($mistakes) ?>)</summary>
        <?php foreach ($mistakes as $m): ?>
          <div class="mistake">
            <div class="meta"><?= htmlspecialchars($m['quiz_title']) ?> &middot; <?= htmlspecialchars(date('d M Y', strtotime($m['played_at']))) ?></div>
            <div class="mq"><?= htmlspecialchars($m['question_text']) ?></div>
            <div class="m-yours">Your answer: <?= $m['selected_option'] === '' || $m['selected_option'] === '-' ? '<em>no answer</em>' : htmlspecialchars(option_text_list($m, $m['selected_option'])) ?></div>
            <div class="m-right">Correct: <?= htmlspecialchars(option_text_list($m, question_correct_letters($m))) ?></div>
            <?php if (($m['explanation'] ?? '') !== ''): ?><div class="explain-box"><strong>Why?</strong> <?= htmlspecialchars($m['explanation']) ?></div><?php endif; ?>
          </div>
        <?php endforeach; ?>
      </details>
    <?php endif; ?>
  </div>
  <script src="../assets/avatars.js?v=<?= asset_v('assets/avatars.js') ?>"></script>
  <script src="../assets/me.js?v=<?= asset_v('assets/me.js') ?>"></script>
</body>
<?php endif; ?>
</html>
