<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/migrations.php';

require_admin();
$pdo = get_pdo();

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

function system_back(string $type, string $message): void
{
    $_SESSION['flash'] = [$type, $message];
    header('Location: system.php');
    exit;
}

const CLEANUP_CHOICES = [30 => '30 days', 60 => '60 days', 90 => '3 months (90 days)', 180 => '6 months', 365 => '1 year'];

/** WHERE clause (on games g) for what a cleanup would remove: finished games older than $days, optionally abandoned ones. */
function cleanup_condition(int $days, bool $unfinished): string
{
    $sql = "(g.status = 'ended' AND g.created_at < (NOW() - INTERVAL $days DAY))";
    if ($unfinished) {
        $sql .= " OR (g.status <> 'ended' AND g.created_at < (NOW() - INTERVAL 2 DAY))";
    }
    return '(' . $sql . ')';
}

function cleanup_counts(PDO $pdo, int $days, bool $unfinished): array
{
    $where = cleanup_condition($days, $unfinished);
    return [
        'tests' => (int) $pdo->query("SELECT COUNT(*) FROM tests WHERE status = 'closed' AND created_at < (NOW() - INTERVAL $days DAY)")->fetchColumn(),
        'games' => (int) $pdo->query("SELECT COUNT(*) FROM games g WHERE $where")->fetchColumn(),
        'players' => (int) $pdo->query("SELECT COUNT(*) FROM players p JOIN games g ON g.id = p.game_id WHERE $where")->fetchColumn(),
        'answers' => (int) $pdo->query("SELECT COUNT(*) FROM answers a JOIN games g ON g.id = a.game_id WHERE $where")->fetchColumn(),
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        system_back('error', 'Your session expired. Please try again.');
    }
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'update') {
        $result = migrations_apply($pdo);
        if ($result['error'] !== null) {
            system_back('error', 'The update stopped: ' . $result['error'] . ' Nothing already applied was undone; fix the problem and press Update again.');
        }
        $_SESSION['mig_ok_until'] = time() + 600;
        system_back('success', $result['log'] ? 'Database updated (' . count($result['log']) . ' change' . (count($result['log']) === 1 ? '' : 's') . ').' : 'The database was already up to date.');
    }

    if ($action === 'cleanup') {
        $days = (int) ($_POST['days'] ?? 0);
        if (!isset(CLEANUP_CHOICES[$days])) {
            system_back('error', 'Choose how old the history must be.');
        }
        if (empty($_POST['confirm'])) {
            system_back('error', 'Tick the box to confirm. Deleted history cannot be brought back.');
        }
        $unfinished = !empty($_POST['unfinished']);
        $where = cleanup_condition($days, $unfinished);
        $counts = cleanup_counts($pdo, $days, $unfinished);
        $pdo->exec("DELETE g FROM games g WHERE $where");
        $pdo->exec("DELETE FROM tests WHERE status = 'closed' AND created_at < (NOW() - INTERVAL $days DAY)");
        foreach (['login_attempts', 'join_attempts'] as $logTable) {
            try {
                $pdo->prepare("DELETE FROM $logTable WHERE attempted_at < ?")->execute([date('Y-m-d H:i:s', time() - 86400)]);
            } catch (PDOException $e) {
            }
        }
        system_back('success', 'Deleted ' . $counts['games'] . ' game' . ($counts['games'] === 1 ? '' : 's') . ', ' . $counts['players'] . ' player entries and ' . $counts['answers'] . ' answers, plus ' . $counts['tests'] . ' closed test' . ($counts['tests'] === 1 ? '' : 's') . ' with their results.');
    }
}

$status = migrations_status($pdo);
$pendingCount = count(array_filter($status, fn($m) => $m['pending'] > 0));

$previewDays = (int) ($_GET['days'] ?? 0);
$previewUnfinished = !isset($_GET['days']) || !empty($_GET['unfinished']);
$preview = isset(CLEANUP_CHOICES[$previewDays]) ? cleanup_counts($pdo, $previewDays, $previewUnfinished) : null;
?>
<?php admin_header('System', 'system', false); ?>
  <h1>System</h1>
  <?php if ($flash): ?><p class="<?= $flash[0] === 'success' ? 'success' : 'error' ?>"><?= htmlspecialchars($flash[1]) ?></p><?php endif; ?>
  <?php if (!empty($_GET['pending']) && $pendingCount > 0): ?>
    <p class="error">The portal's database is behind the new files you uploaded. Press <strong>Update database</strong> below. Nothing is deleted, only missing pieces are added. (Download a backup first if you like.)</p>
  <?php endif; ?>

  <div class="card system-card">
    <div class="system-head">
      <h2>Database updates</h2>
      <span class="pill <?= $pendingCount ? 'pill-open' : 'pill-done' ?>"><?= $pendingCount ? $pendingCount . ' waiting' : 'Up to date' ?></span>
    </div>
    <ul class="mig-list">
      <?php foreach ($status as $m): ?>
        <li class="<?= $m['pending'] ? 'is-pending' : 'is-done' ?>">
          <span class="mig-dot"></span>
          <span><?= htmlspecialchars($m['title']) ?></span>
          <small><?= $m['pending'] ? $m['pending'] . ' of ' . $m['steps'] . ' change' . ($m['steps'] === 1 ? '' : 's') . ' missing' : 'applied' ?></small>
        </li>
      <?php endforeach; ?>
    </ul>
    <?php if ($pendingCount): ?>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">
        <input type="hidden" name="action" value="update">
        <button type="submit" class="btn">Update database</button>
      </form>
    <?php else: ?>
      <p class="hint">Whenever you upload a newer version of the portal, open this page: if anything is waiting, one click applies it. It is safe to press at any time.</p>
    <?php endif; ?>
  </div>

  <div class="card system-card">
    <h2>Backup</h2>
    <p class="muted-left">Downloads everything (quizzes, questions, students, games, scores and settings) as one <code>.sql</code> file. To restore it, open phpMyAdmin, choose the database and use <em>Import</em>.</p>
    <p class="muted-left">The file contains password hashes, so keep it private. Pictures you uploaded live in the <code>uploads</code> folder on the server and are not part of the file.</p>
    <a class="btn btn-secondary" href="backup_download.php">Download backup</a>
  </div>

  <div class="card system-card">
    <h2>Server check</h2>
    <p class="muted-left">Shows the PHP version, missing files and the real error message if something does not work after an upload.</p>
    <a class="btn btn-secondary" href="server_check.php">Run server check</a>
  </div>

  <div class="card system-card">
    <h2>Clean up old history</h2>
    <p class="muted-left">Removes finished games (with their players and answers) and closed tests (with their results) older than the period you choose, so student results are not kept longer than needed. Quizzes and student accounts are never touched. Download a backup first if you may need the old results.</p>
    <form method="get" class="cleanup-form">
      <label>Delete finished games older than
        <select name="days" onchange="this.form.submit()">
          <option value="">Choose…</option>
          <?php foreach (CLEANUP_CHOICES as $d => $label): ?><option value="<?= $d ?>"<?= $d === $previewDays ? ' selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
        </select>
      </label>
      <label class="chk"><input type="checkbox" name="unfinished" value="1"<?= $previewUnfinished ? ' checked' : '' ?> onchange="this.form.submit()"> Also remove games that never finished (older than 2 days)</label>
    </form>
    <?php if ($preview): ?>
      <p class="cleanup-preview">
        <?php if ($preview['games'] === 0 && $preview['tests'] === 0): ?>
          Nothing to delete for that period.
        <?php else: ?>
          This would delete <strong><?= $preview['games'] ?> game<?= $preview['games'] === 1 ? '' : 's' ?></strong>, <?= $preview['players'] ?> player entries and <?= $preview['answers'] ?> answers<?= $preview['tests'] > 0 ? ', and ' . $preview['tests'] . ' closed test' . ($preview['tests'] === 1 ? '' : 's') . ' with their results' : '' ?>.
        <?php endif; ?>
      </p>
      <?php if ($preview['games'] > 0 || $preview['tests'] > 0): ?>
        <form method="post">
          <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">
          <input type="hidden" name="action" value="cleanup">
          <input type="hidden" name="days" value="<?= $previewDays ?>">
          <?php if ($previewUnfinished): ?><input type="hidden" name="unfinished" value="1"><?php endif; ?>
          <label class="chk"><input type="checkbox" name="confirm" value="1"> I understand this cannot be undone</label>
          <p><button type="submit" class="btn btn-danger">Delete this history</button></p>
        </form>
      <?php endif; ?>
    <?php endif; ?>
  </div>
<?php admin_footer(); ?>
