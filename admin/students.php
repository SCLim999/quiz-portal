<?php
require_once __DIR__ . '/../includes/students.php';
require_once __DIR__ . '/../includes/layout.php';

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
            $lines = array_slice(preg_split('/\R/', (string) ($_POST['list'] ?? '')), 0, 500);
            $r = students_import($pdo, $lines);
            $added = $r['added'];
            $invalid = $r['invalid'];
            $msg = "$added student" . ($added === 1 ? '' : 's') . ' added.';
            if ($r['updated']) {
                $msg .= " Google email added to {$r['updated']} existing student" . ($r['updated'] === 1 ? '' : 's') . '.';
            }
            if ($r['unchanged']) {
                $msg .= " {$r['unchanged']} already existed and were left unchanged.";
            }
            if ($invalid) {
                $msg .= ' Skipped ' . count($invalid) . ' line(s) that could not be read: ' . implode(' | ', array_slice($invalid, 0, 3)) . (count($invalid) > 3 ? ' …' : '');
            }
            flash_and_back($added > 0 || $r['updated'] > 0 || !$invalid ? 'success' : 'error', $msg);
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
    $students = $pdo->query('SELECT id, student_id, name, email, group_name, must_change FROM students ORDER BY group_name IS NULL, group_name, student_id')->fetchAll();
} catch (PDOException $e) {
    $missingTable = true;
    $students = [];
}
?>
<?php admin_header('Students', 'students', true); ?>
  <h1>Students</h1>

  <?php if ($missingTable): ?>
    <p class="error">The database needs one more table. Run <code>db/migration_v3.sql</code> in phpMyAdmin, then reload.</p>
  <?php else: ?>
    <?php if ($flash): ?><p class="<?= $flash[0] === 'success' ? 'success' : 'error' ?>"><?= htmlspecialchars($flash[1]) ?></p><?php endif; ?>

    <div class="card" style="margin-bottom:26px;">
      <strong>Add students</strong>
      <p class="muted-left">One student per line (you can paste straight from a spreadsheet): <code>ID, Name</code>, or with the student's Google account: <code>ID, Name, email</code>, and optionally a class or group at the end: <code>ID, Name, email, Group</code> (for example <code>Class A</code>). Groups make it quick to choose which students may take a test; listing a student again with a different group moves them. A list of just <code>Name, email</code> also works, and the ID is made from the email. Adding emails to students you already imported fills in their email without changing anything else. Emails are what let students take a test by signing in with Google. Each student's temporary password is their student ID in capital letters, and they must choose their own the first time they log in.</p>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
        <input type="hidden" name="action" value="import">
        <textarea name="list" rows="6" placeholder="VC1234567, Ali bin Ahmad, ali@student.myschool.edu.my&#10;VC1234568, Siti Nurhaliza, siti@student.myschool.edu.my" required></textarea>
        <p><button type="submit" class="btn">Add students</button></p>
      </form>
    </div>

    <h2><?= count($students) ?> student<?= count($students) === 1 ? '' : 's' ?></h2>
    <?php if (!$students): ?>
      <p class="empty-state">No students yet. Add your class list above.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="data-table">
          <thead><tr><th>Student ID</th><th>Name</th><th>Google email</th><th>Group</th><th>Password</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($students as $s): ?>
            <tr>
              <td><?= htmlspecialchars($s['student_id']) ?></td>
              <td><?= htmlspecialchars($s['name']) ?></td>
              <td><?= $s['email'] ? htmlspecialchars($s['email']) : '<span class="muted-left" style="margin:0">not added</span>' ?></td>
              <td><?= $s['group_name'] !== null && $s['group_name'] !== '' ? htmlspecialchars($s['group_name']) : '<span class="muted-left" style="margin:0">&ndash;</span>' ?></td>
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
<?php admin_footer(); ?>
