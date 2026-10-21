<?php
// Instructor-only diagnostics: shows what is missing or unsupported on this server, with the real error messages.
// It needs only config.php (for the login session), so it still runs when other parts of the portal are broken.
ini_set('display_errors', '1');
error_reporting(E_ALL);
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        if (!headers_sent()) {
            http_response_code(200); // so the browser shows this message instead of its own error page
        }
        echo '<pre style="background:#fee2e2;color:#7f1d1d;padding:14px;margin:16px;border-radius:8px;white-space:pre-wrap;">PHP stopped with a fatal error:
'
            . htmlspecialchars($e['message']) . '
(' . basename($e['file']) . ' line ' . $e['line'] . ')</pre>';
    }
});
require_once __DIR__ . '/../config.php';
ini_set('display_errors', '1'); // config.php switches it off on the live server
if (empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$root = dirname(__DIR__);
$rows = [];
function check_row(array &$rows, string $label, bool $ok, string $detail = ''): void
{
    $rows[] = [$label, $ok, $detail];
}

check_row($rows, 'PHP version', version_compare(PHP_VERSION, '7.4.0', '>='), PHP_VERSION . ' (7.4 or newer is needed)');
foreach (['pdo_mysql' => 'Database', 'mbstring' => 'Text handling', 'curl' => 'Google sign-in', 'dom' => 'Reading Word and Excel files', 'zlib' => 'Reading Word and Excel files (gzinflate)'] as $ext => $why) {
    check_row($rows, 'Extension ' . $ext, extension_loaded($ext), $why);
}
check_row($rows, 'Upload limit', true, 'upload_max_filesize ' . ini_get('upload_max_filesize') . ', post_max_size ' . ini_get('post_max_size') . ' (the importer accepts files up to 5 MB)');

// Every file the portal needs; anything not uploaded yet is listed here.
$expected = [
    'includes/auth.php', 'includes/db.php', 'includes/functions.php', 'includes/gameplay.php', 'includes/layout.php', 'includes/migrations.php',
    'includes/tests.php', 'includes/import.php', 'includes/zipfile.php', 'includes/loginlog.php', 'includes/backup.php', 'includes/joinlimit.php', 'includes/google.php',
    'api/import_parse.php', 'api/test_create.php', 'api/test_join.php', 'api/test_submit.php', 'api/test_save.php', 'api/test_event.php', 'api/game_info.php',
    'admin/import_template.php', 'admin/tests.php', 'admin/test_results.php', 'admin/test_attempt.php', 'admin/test_export.php', 'admin/system.php', 'admin/login_logs.php', 'admin/login_logs_export.php',
    'test/take.php', 'assets/test.css', 'assets/test.js', 'assets/admin.js', 'assets/join.js',
];
$missing = array_values(array_filter($expected, fn($f) => !is_file($root . '/' . $f)));
check_row($rows, 'Portal files', !$missing, $missing ? 'MISSING on the server: ' . implode(', ', $missing) : 'all ' . count($expected) . ' checked files are present');

// Load the question-import code and run it, so a real error shows up here instead of a blank 500 page.
// (A file that is not uploaded yet is reported above; steps that need it are skipped, since PHP cannot recover from a missing include.)
$haveImport = is_file($root . '/includes/import.php') && is_file($root . '/includes/zipfile.php');
$tries = [];
if ($haveImport) {
    $tries['Load includes/import.php (and zipfile.php)'] = function () use ($root) {
        require_once $root . '/includes/import.php';
        return 'ok';
    };
    $tries['Build the Word template'] = fn() => strlen(import_template_docx()) . ' bytes';
    $tries['Build the CSV template'] = fn() => strlen(import_template_csv()) . ' bytes';
    $tries['Read the Word template back'] = fn() => count(import_file(import_template_docx(), 'template.docx')['questions']) . ' questions found';
} else {
    check_row($rows, 'Question import code', false, 'Not tested: includes/import.php or includes/zipfile.php is missing (see above). Upload them, then reload this page.');
}
foreach (['db.php', 'auth.php', 'functions.php', 'migrations.php', 'gameplay.php', 'layout.php', 'joinlimit.php'] as $core) {
    if (is_file($root . '/includes/' . $core)) {
        $tries['Load includes/' . $core] = function () use ($root, $core) {
            require_once $root . '/includes/' . $core;
            return 'ok';
        };
    }
}
if (is_file($root . '/includes/tests.php')) {
    $tries['Load includes/tests.php'] = function () use ($root) {
        require_once $root . '/includes/tests.php';
        return 'ok';
    };
}
foreach ($tries as $label => $run) {
    try {
        $out = $run();
        check_row($rows, $label, true, is_string($out) ? $out : 'ok');
    } catch (Throwable $e) {
        check_row($rows, $label, false, get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ' line ' . $e->getLine() . ')');
    }
}

$bad = count(array_filter($rows, fn($r) => !$r[1]));
?>
<!DOCTYPE html>
<html lang="en"<?= function_exists('theme_attr') ? theme_attr() : '' ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Server check — Quiz Portal</title>
<style>
  body { font-family: system-ui, "Segoe UI", sans-serif; margin: 0; background: #f4f6fb; color: #1e293b; }
  .wrap { max-width: 860px; margin: 0 auto; padding: 24px 16px 60px; }
  h1 { margin: 0 0 6px; }
  .sum { padding: 12px 16px; border-radius: 10px; margin: 14px 0; font-weight: 600; }
  .sum.good { background: #dcfce7; color: #15803d; } .sum.bad { background: #fee2e2; color: #b91c1c; }
  table { width: 100%; border-collapse: collapse; background: #fff; border-radius: 10px; overflow: hidden; box-shadow: 0 1px 4px rgba(0,0,0,.08); }
  td { padding: 10px 14px; border-bottom: 1px solid #e6e9f2; vertical-align: top; font-size: 0.92rem; }
  td:first-child { white-space: nowrap; font-weight: 600; width: 1%; }
  .ok { color: #15803d; font-weight: 700; } .no { color: #b91c1c; font-weight: 700; }
  .detail { color: #475569; word-break: break-word; }
  a { color: #4f46e5; }
</style>
</head>
<body>
<div class="wrap">
  <p><a href="system.php">&larr; System</a></p>
  <h1>Server check</h1>
  <div class="sum <?= $bad ? 'bad' : 'good' ?>"><?= $bad ? $bad . ' problem' . ($bad === 1 ? '' : 's') . ' found. Read the red lines below.' : 'Everything checked is fine.' ?></div>
  <table>
    <?php foreach ($rows as [$label, $ok, $detail]): ?>
      <tr><td><?= htmlspecialchars($label) ?></td><td class="<?= $ok ? 'ok' : 'no' ?>"><?= $ok ? 'OK' : 'PROBLEM' ?></td><td class="detail"><?= htmlspecialchars($detail) ?></td></tr>
    <?php endforeach; ?>
  </table>
</div>
</body>
</html>
