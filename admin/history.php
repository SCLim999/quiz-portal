<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$admin = require_admin();
$pdo = get_pdo();

$totals = $pdo->query('SELECT COUNT(*) AS games, COALESCE(SUM(status = \'ended\'), 0) AS finished FROM games')->fetch();
$playerTotal = (int) $pdo->query('SELECT COUNT(*) FROM players')->fetchColumn();
$avgPlayers = $pdo->query('SELECT AVG(c) FROM (SELECT COUNT(*) AS c FROM players GROUP BY game_id) t')->fetchColumn();
$best = $pdo->query(
    'SELECT p.nickname, p.score, q.title FROM players p
     JOIN games g ON g.id = p.game_id JOIN quizzes q ON q.id = g.quiz_id
     ORDER BY p.score DESC, p.id ASC LIMIT 1'
)->fetch();

$games = $pdo->query(
    'SELECT g.id, g.pin, g.status, g.created_at, g.timed, q.title,
            (SELECT COUNT(*) FROM players p WHERE p.game_id = g.id) AS players,
            (SELECT MAX(score) FROM players p WHERE p.game_id = g.id) AS top_score,
            (SELECT AVG(score) FROM players p WHERE p.game_id = g.id) AS avg_score,
            (SELECT nickname FROM players p WHERE p.game_id = g.id ORDER BY score DESC, id ASC LIMIT 1) AS winner
     FROM games g JOIN quizzes q ON q.id = g.quiz_id
     ORDER BY g.id DESC LIMIT 200'
)->fetchAll();

$statusLabels = ['lobby' => 'Not started', 'question' => 'In progress', 'reveal' => 'In progress', 'leaderboard' => 'In progress', 'ended' => 'Finished'];
?>
<?php admin_header('Game history', 'history', true); ?>
  <h1>Game history</h1>

  <div class="stat-grid">
    <div class="stat-card"><div class="stat-num"><?= (int) $totals['games'] ?></div><div class="stat-label">Games hosted<br><small><?= (int) $totals['finished'] ?> finished</small></div></div>
    <div class="stat-card"><div class="stat-num"><?= $playerTotal ?></div><div class="stat-label">Players joined in total</div></div>
    <div class="stat-card"><div class="stat-num"><?= $avgPlayers !== null ? number_format((float) $avgPlayers, 1) : '0' ?></div><div class="stat-label">Average players per game</div></div>
    <div class="stat-card"><div class="stat-num"><?= $best ? (int) $best['score'] : 0 ?></div><div class="stat-label">Highest score ever<?= $best ? '<br><small>' . htmlspecialchars($best['nickname']) . ' &middot; ' . htmlspecialchars($best['title']) . '</small>' : '' ?></div></div>
  </div>

  <?php if (!$games): ?>
    <p class="empty-state">No games have been hosted yet.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr><th>Date</th><th>Quiz</th><th>Code</th><th>Status</th><th class="num">Players</th><th class="num">Top score</th><th class="num">Average</th><th>Winner</th><th></th></tr>
        </thead>
        <tbody>
        <?php foreach ($games as $g): ?>
          <tr>
            <td><?= htmlspecialchars(date('d M Y, H:i', strtotime($g['created_at']))) ?></td>
            <td><?= htmlspecialchars($g['title']) ?><?= (int) $g['timed'] === 0 ? ' <span class="pill pill-open">No timer</span>' : '' ?></td>
            <td><?= htmlspecialchars($g['pin']) ?></td>
            <td><span class="pill pill-<?= $g['status'] === 'ended' ? 'done' : 'open' ?>"><?= $statusLabels[$g['status']] ?></span></td>
            <td class="num"><?= (int) $g['players'] ?></td>
            <td class="num"><?= $g['top_score'] !== null ? (int) $g['top_score'] : '–' ?></td>
            <td class="num"><?= $g['avg_score'] !== null ? (int) round((float) $g['avg_score']) : '–' ?></td>
            <td><?= $g['winner'] !== null ? htmlspecialchars($g['winner']) : '–' ?></td>
            <td class="row-actions">
              <?php if ($g['status'] !== 'ended'): ?><a href="../host/play.php?game=<?= (int) $g['id'] ?>" class="btn btn-sm">Resume</a><?php endif; ?>
              <a href="game_report.php?id=<?= (int) $g['id'] ?>" class="btn btn-secondary btn-sm">Report</a>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
<?php admin_footer(); ?>
