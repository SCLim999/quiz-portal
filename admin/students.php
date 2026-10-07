<?php
require_once __DIR__ . '/../includes/students.php';

$admin = require_admin();
$pdo = get_pdo();

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

function flash_and_back(string $type, string $message): void
{
    $_SESSION['flash'] = [$type, $message];
    header('Location: students.php');
    exit;
}

$missingTable = false;
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
            flash_and_back('error', 'Your session expired. Please try again.');
        }
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'import') {
            set_time_limit(120);
            $added = 0;
            $existing = 0;
            $invalid = [];
            $lines = array_slice(preg_split('/\R/', (string) ($_POST['list'] ?? '')), 0, 500);
            $insert = $pdo->prepare('INSERT INTO students (student_id, name, password_hash, must_change) VALUES (?, ?, ?, 1)');
            $exists = $pdo->prepare('SELECT 1 FROM students WHERE student_id = ?');
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                $parts = preg_split('/[,;\t]+/', $line, 2);
                $rawId = trim($parts[0], " \"'");
                if (in_array(strtoupper($rawId), ['ID', 'STUDENT ID', 'STUDENTID', 'MATRIC', 'MATRIC NO'], true)) {
                    continue;
                }
                $id = student_normalize_id($rawId);
                $name = mb_substr(trim($parts[1] ?? '', " \"'"), 0, 60);
                if ($id === null || $name === '') {
                    $invalid[] = $line;
                    continue;
                }
                $exists->execute([$id]);
                if ($exists->fetchColumn()) {
                    $existing++;
                    continue;
                }
                $insert->execute([$id, $name, password_hash($id, PASSWORD_DEFAULT)]);
                $added++;
            }
            $msg = "$added student" . ($added === 1 ? '' : 's') . ' added.';
            if ($existing) {
                $msg .= " $existing already existed and were left unchanged.";
            }
            if ($invalid) {
                $msg .= ' Skipped ' . count($invalid) . ' line(s) that were not "ID, Name": ' . implode(' | ', array_slice($invalid, 0, 3)) . (count($invalid) > 3 ? ' …' : '');
            }
            flash_and_back($added > 0 || !$invalid ? 'success' : 'error', $msg);
        }

        $sid = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT student_id, name FROM students WHERE id = ?');
        $stmt->execute([$sid]);
        $row = $stmt->fetch();
        if (!$row) {
            flash_and_back('error', 'Student not found.');
        }
        if ($action === 'reset') {
            $pdo->prepare('UPDATE students SET password_hash = ?, must_change = 1 WHERE id = ?')
                ->execute([password_hash($row['student_id'], PASSWORD_DEFAULT), $sid]);
            login_clear_failures($pdo, 'S:' . $row['student_id']);
            flash_and_back('success', $row['name'] . "'s password was reset to their student ID. They must choose a new one at next login.");
        }
        if ($action === 'delete') {
            $pdo->prepare('DELETE FROM students WHERE id = ?')->execute([$sid]);
            flash_and_back('success', $row['name'] . ' was removed.');
        }
    }
    $students = $pdo->query('SELECT id, student_id, name, must_change FROM students ORDER BY student_id')->fetchAll();
} catch (PDOException $e) {
    $missingTable = true;
    $students = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Students — Quiz Portal</title>
<link rel="stylesheet" href="../assets/style.css?v=<?= asset_v('assets/style.css') ?>">
</head>
<body>
<div class="topbar">
  <span class="brand">Quiz Portal</span>
  <div>
    <a href="dashboard.php">Dashboard</a>
    <a href="history.php">History</a>
    <a href="../host/index.php">Host a Game</a>
    <a href="change_password.php">Password</a>
    <a href="logout.php">Log out (<?= htmlspecialchars($admin['username']) ?>)</a>
  </div>
</div>
<div class="container wide">
  <h1>Students</h1>

  <?php if ($missingTable): ?>
    <p class="error">The database needs one more table. Run <code>db/migration_v3.sql</code> in phpMyAdmin, then reload.</p>
  <?php else: ?>
    <?php if ($flash): ?><p class="<?= $flash[0] === 'success' ? 'success' : 'error' ?>"><?= htmlspecialchars($flash[1]) ?></p><?php endif; ?>

    <div class="card" style="margin-bottom:26px;">
      <strong>Add students</strong>
      <p class="muted-left">One student per line: <code>ID, Name</code> (you can paste straight from a spreadsheet). Each student's temporary password is their student ID in capital letters, and they must choose their own the first time they log in.</p>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
        <input type="hidden" name="action" value="import">
        <textarea name="list" rows="6" placeholder="VC1234567, Ali bin Ahmad&#10;VC1234568, Siti Nurhaliza" required></textarea>
        <p><button type="submit" class="btn">Add students</button></p>
      </form>
    </div>

    <h2><?= count($students) ?> student<?= count($students) === 1 ? '' : 's' ?></h2>
    <?php if (!$students): ?>
      <p class="empty-state">No students yet. Add your class list above.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="data-table">
          <thead><tr><th>Student ID</th><th>Name</th><th>Password</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($students as $s): ?>
            <tr>
              <td><?= htmlspecialchars($s['student_id']) ?></td>
              <td><?= htmlspecialchars($s['name']) ?></td>
              <td><span class="pill <?= (int) $s['must_change'] ? 'pill-open' : 'pill-done' ?>"><?= (int) $s['must_change'] ? 'Temporary' : 'Set by student' ?></span></td>
              <td class="row-actions">
                <form method="post" class="inline-form" onsubmit="return confirm('Reset the password for <?= htmlspecialchars(addslashes($s['name']), ENT_QUOTES) ?> to their student ID?');">
                  <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
                  <input type="hidden" name="action" value="reset"><input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                  <button type="submit" class="btn btn-secondary btn-sm">Reset password</button>
                </form>
                <form method="post" class="inline-form" onsubmit="return confirm('Remove <?= htmlspecialchars(addslashes($s['name']), ENT_QUOTES) ?>?');">
                  <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
                  <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                  <button type="submit" class="btn btn-danger btn-sm">Remove</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>
</body>
</html>
