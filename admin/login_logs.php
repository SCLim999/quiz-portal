<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

require_admin();
if (!is_file(__DIR__ . '/../includes/loginlog.php')) {
    die('The file includes/loginlog.php is missing on the server. Upload it from the upload folder and reload.');
}
require_once __DIR__ . '/../includes/loginlog.php';
$pdo = get_pdo();

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

const LOG_PURGE_CHOICES = [30 => '30 days', 90 => '90 days', 180 => '180 days'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $days = (int) ($_POST['days'] ?? 0);
    if (!csrf_valid()) {
        $_SESSION['flash'] = ['error', 'Your session expired. Please try again.'];
    } elseif (!isset(LOG_PURGE_CHOICES[$days])) {
        $_SESSION['flash'] = ['error', 'Choose how old the entries must be.'];
    } else {
        $stmt = $pdo->prepare('DELETE FROM login_log WHERE created_at < ?');
        $stmt->execute([date('Y-m-d H:i:s', time() - $days * 86400)]);
        $_SESSION['flash'] = ['success', $stmt->rowCount() . ' login log entr' . ($stmt->rowCount() === 1 ? 'y' : 'ies') . ' older than ' . $days . ' days deleted.'];
    }
    header('Location: login_logs.php');
    exit;
}

[$whereSql, $params, $f] = login_log_filters($_GET);

// Summary of the last 24 hours and 7 days (not affected by the filters).
$since24 = date('Y-m-d H:i:s', time() - 86400);
$since7 = date('Y-m-d H:i:s', time() - 7 * 86400);
$one = function (string $sql, array $p = []) use ($pdo) {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($p);
    return (int) $stmt->fetchColumn();
};
$okToday = $one('SELECT COUNT(*) FROM login_log WHERE success = 1 AND created_at >= ?', [$since24]);
$failToday = $one('SELECT COUNT(*) FROM login_log WHERE success = 0 AND created_at >= ?', [$since24]);
$fail7 = $one('SELECT COUNT(*) FROM login_log WHERE success = 0 AND created_at >= ?', [$since7]);
$ipsToday = $one('SELECT COUNT(DISTINCT ip) FROM login_log WHERE success = 0 AND created_at >= ?', [$since24]);

$perPage = 50;
$total = $one("SELECT COUNT(*) FROM login_log $whereSql", $params);
$pages = max(1, (int) ceil($total / $perPage));
$page = max(1, min($pages, (int) ($_GET['page'] ?? 1)));
$stmt = $pdo->prepare("SELECT * FROM login_log $whereSql ORDER BY id DESC LIMIT $perPage OFFSET " . ($page - 1) * $perPage);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$query = fn(array $extra = []) => http_build_query(array_filter(array_merge($f, $extra), fn($v) => $v !== '' && $v !== null));
?>
<?php admin_header('Login logs', 'logs', true); ?>
  <h1>Login logs</h1>
  <p class="muted-left">Every sign-in attempt, successful or not: teachers, students signing in, students joining a game and taking a test. Passwords are never recorded. Entries are kept for <?= LOGIN_LOG_KEEP_DAYS ?> days.</p>
  <?php if ($flash): ?><p class="<?= $flash[0] === 'success' ? 'success' : 'error' ?>"><?= htmlspecialchars($flash[1]) ?></p><?php endif; ?>

  <div class="stat-grid">
    <div class="stat-card"><div class="stat-num"><?= $okToday ?></div><div class="stat-label">Successful sign-ins<br><small>last 24 hours</small></div></div>
    <div class="stat-card"><div class="stat-num"><?= $failToday ?></div><div class="stat-label">Failed attempts<br><small>last 24 hours</small></div></div>
    <div class="stat-card"><div class="stat-num"><?= $ipsToday ?></div><div class="stat-label">Addresses that failed<br><small>last 24 hours</small></div></div>
    <div class="stat-card"><div class="stat-num"><?= $fail7 ?></div><div class="stat-label">Failed attempts<br><small>last 7 days</small></div></div>
  </div>

  <form method="get" class="card log-filter">
    <label>Where
      <select name="area"><option value="">All</option><?php foreach (LOGIN_LOG_AREAS as $k => $label): ?><option value="<?= $k ?>"<?= $f['area'] === $k ? ' selected' : '' ?>><?= htmlspecialchars($label) ?></option><?php endforeach; ?></select>
    </label>
    <label>How
      <select name="method"><option value="">Any</option><option value="password"<?= $f['method'] === 'password' ? ' selected' : '' ?>>Password</option><option value="google"<?= $f['method'] === 'google' ? ' selected' : '' ?>>Google</option></select>
    </label>
    <label>Result
      <select name="result"><option value="">All</option><option value="ok"<?= $f['result'] === 'ok' ? ' selected' : '' ?>>Successful</option><option value="fail"<?= $f['result'] === 'fail' ? ' selected' : '' ?>>Failed</option></select>
    </label>
    <label>Search
      <input type="text" name="q" value="<?= htmlspecialchars($f['q']) ?>" placeholder="name, ID, email or address" maxlength="100">
    </label>
    <label>From <input type="date" name="from" value="<?= htmlspecialchars($f['from']) ?>"></label>
    <label>To <input type="date" name="to" value="<?= htmlspecialchars($f['to']) ?>"></label>
    <div class="log-filter-actions">
      <button type="submit" class="btn btn-sm">Filter</button>
      <a class="btn btn-secondary btn-sm" href="login_logs.php">Reset</a>
      <a class="btn btn-secondary btn-sm" href="login_logs_export.php?<?= htmlspecialchars($query()) ?>">Download CSV</a>
    </div>
  </form>

  <h2><?= number_format($total) ?> entr<?= $total === 1 ? 'y' : 'ies' ?></h2>
  <?php if (!$rows): ?>
    <p class="empty-state"><?= $whereSql === '' ? 'No sign-ins recorded yet. They appear here as people log in.' : 'Nothing matches those filters.' ?></p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th>When</th><th>Where</th><th>How</th><th>Who</th><th>Result</th><th>Details</th><th>Address</th><th>Device</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td style="white-space:nowrap"><?= htmlspecialchars(date('d M Y, H:i:s', strtotime($r['created_at']))) ?></td>
            <td><?= htmlspecialchars(LOGIN_LOG_AREAS[$r['area']] ?? $r['area']) ?></td>
            <td><?= $r['method'] === 'google' ? 'Google' : 'Password' ?></td>
            <td><?= $r['identity'] !== null ? htmlspecialchars($r['identity']) : '<span class="muted-left" style="margin:0">unknown</span>' ?></td>
            <td><span class="pill <?= (int) $r['success'] === 1 ? 'pill-done' : 'pill-low' ?>"><?= (int) $r['success'] === 1 ? 'Signed in' : 'Failed' ?></span></td>
            <td><?= htmlspecialchars((string) $r['detail']) ?></td>
            <td style="white-space:nowrap"><a href="login_logs.php?<?= htmlspecialchars($query(['q' => $r['ip'], 'page' => ''])) ?>" title="Show everything from this address"><?= htmlspecialchars($r['ip']) ?></a></td>
            <td title="<?= htmlspecialchars((string) $r['user_agent']) ?>"><?= htmlspecialchars(login_log_device($r['user_agent'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($pages > 1): ?>
      <p class="log-pager">
        <?php if ($page > 1): ?><a class="btn btn-secondary btn-sm" href="login_logs.php?<?= htmlspecialchars($query(['page' => $page - 1])) ?>">&larr; Newer</a><?php endif; ?>
        <span>Page <?= $page ?> of <?= $pages ?></span>
        <?php if ($page < $pages): ?><a class="btn btn-secondary btn-sm" href="login_logs.php?<?= htmlspecialchars($query(['page' => $page + 1])) ?>">Older &rarr;</a><?php endif; ?>
      </p>
    <?php endif; ?>
  <?php endif; ?>

  <form method="post" class="card log-purge" onsubmit="return confirm('Delete the login log entries older than the chosen time? This cannot be undone.');">
    <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">
    <strong>Delete old entries</strong>
    <span class="muted-left" style="margin:0">Older entries are also removed automatically after <?= LOGIN_LOG_KEEP_DAYS ?> days.</span>
    <label>Older than <select name="days"><?php foreach (LOG_PURGE_CHOICES as $d => $label): ?><option value="<?= $d ?>"><?= $label ?></option><?php endforeach; ?></select></label>
    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
  </form>
<?php admin_footer(); ?>
