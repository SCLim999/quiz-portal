<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

function layout_base(): string
{
    return rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME']))), '/');
}

function layout_icon(string $name): string
{
    $paths = [
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'play' => '<circle cx="12" cy="12" r="9"/><path d="M10 8.5l6 3.5-6 3.5z"/>',
        'doc' => '<path d="M7 3h7l4 4v14H7z"/><path d="M14 3v4h4M10 12h5M10 16h5"/>',
        'shield' => '<path d="M12 3l7.5 3v5.5c0 4.7-3.2 8-7.5 9.5-4.3-1.5-7.5-4.8-7.5-9.5V6z"/><path d="M9 12l2.2 2.2L15.5 10"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'users' => '<path d="M16 20v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 18.5V20"/><circle cx="10" cy="8" r="3.5"/><path d="M20 20v-1.5a3.5 3.5 0 0 0-2.5-3.3M15.5 4.7a3.5 3.5 0 0 1 0 6.6"/>',
        'key' => '<circle cx="8" cy="15" r="4"/><path d="M11 12l8-8M16 7l3 3"/>',
        'chart' => '<path d="M5 20V11M12 20V4M19 20v-6"/>',
        'cog' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
        'palette' => '<circle cx="12" cy="12" r="9"/><circle cx="8.5" cy="10" r="1.2"/><circle cx="12" cy="7.5" r="1.2"/><circle cx="15.5" cy="10" r="1.2"/>',
    ];
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths[$name] . '</svg>';
}

function layout_asset(string $base, string $file): string
{
    return $base . '/assets/' . $file . '?v=' . asset_v('assets/' . $file);
}

/** Opens a teacher page: sidebar navigation + content container. $active is one of dashboard, host, history, students, password. */
function admin_header(string $title, string $active = '', bool $wide = false): void
{
    $admin = current_admin();
    $base = layout_base();
    $items = [
        'dashboard' => ['Dashboard', '/admin/dashboard.php', 'grid'],
        'host' => ['Host a game', '/host/index.php', 'play'],
        'history' => ['History', '/admin/history.php', 'clock'],
        'tests' => ['Tests', '/admin/tests.php', 'doc'],
        'analytics' => ['Analytics', '/admin/analytics.php', 'chart'],
        'students' => ['Students', '/admin/students.php', 'users'],
        'appearance' => ['Appearance', '/admin/appearance.php', 'palette'],
        'password' => ['Password', '/admin/change_password.php', 'key'],
        'logs' => ['Login logs', '/admin/login_logs.php', 'shield'],
        'system' => ['System', '/admin/system.php', 'cog'],
    ];
    $name = $admin['username'] ?? '';
    ?>
<!DOCTYPE html>
<html lang="en"<?= theme_attr() ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($title) ?> — Quiz Portal</title>
<link rel="stylesheet" href="<?= htmlspecialchars(layout_asset($base, 'style.css')) ?>">
<?php if ($active === 'appearance'): ?><link rel="stylesheet" href="<?= htmlspecialchars(layout_asset($base, 'scenes.css')) ?>"><?php endif; ?>
<?php if ($active === 'tests'): ?><link rel="stylesheet" href="<?= htmlspecialchars(layout_asset($base, 'test.css')) ?>"><?php endif; ?>
</head>
<body>
<div class="app-shell">
  <aside class="sidebar">
    <a class="brand-row" href="<?= $base ?>/admin/dashboard.php">
      <span class="brand-mark"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M13 2L4 14h7l-1 8 9-12h-7z"/></svg></span>
      <span class="brand-name">Quiz Portal</span>
    </a>
    <nav class="nav">
      <?php foreach ($items as $key => [$label, $path, $icon]): ?>
        <a class="nav-link<?= $key === $active ? ' active' : '' ?>" href="<?= $base . $path ?>"><?= layout_icon($icon) ?><span><?= $label ?></span></a>
      <?php endforeach; ?>
    </nav>
    <div class="theme-picker" data-endpoint="<?= $base ?>/api/theme_set.php">
      <span class="theme-label">Theme</span>
      <?php $currentTheme = theme_current(); foreach (theme_list() as $key => $t): ?>
        <button type="button" class="theme-dot<?= $key === $currentTheme ? ' active' : '' ?>" data-key="<?= $key ?>" title="<?= htmlspecialchars($t['label']) ?>" aria-label="<?= htmlspecialchars($t['label']) ?> theme" style="--dot: <?= $t['swatch'] ?>"></button>
      <?php endforeach; ?>
      <span class="theme-status" aria-live="polite"></span>
    </div>
    <div class="sidebar-user">
      <span class="avatar"><?= htmlspecialchars(strtoupper(mb_substr($name, 0, 1))) ?></span>
      <div class="user-meta">
        <div class="user-name"><?= htmlspecialchars($name) ?></div>
        <a href="<?= $base ?>/admin/logout.php">Log out</a>
      </div>
    </div>
  </aside>
  <main class="main">
    <div class="container<?= $wide ? ' wide' : '' ?>">
<?php
}

/** Closes the page opened by admin_header(); $scripts are file names inside assets/. */
function admin_footer(array $scripts = []): void
{
    $base = layout_base();
    array_unshift($scripts, 'theme.js');
    ?>
    </div>
  </main>
</div>
<?php foreach ($scripts as $file): ?>
<script src="<?= htmlspecialchars(layout_asset($base, $file)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
<?php
}
