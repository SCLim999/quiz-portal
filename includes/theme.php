<?php
declare(strict_types=1);

const BG_IMAGE_PATTERN = '#^uploads/bg-[a-f0-9]{16,}\.(jpg|png|webp|gif)$#';

function theme_list(): array
{
    return [
        'indigo' => ['label' => 'Indigo', 'swatch' => '#4f46e5'],
        'green' => ['label' => 'Emerald', 'swatch' => '#059669'],
        'ocean' => ['label' => 'Ocean', 'swatch' => '#0284c7'],
        'sunset' => ['label' => 'Sunset', 'swatch' => '#ea580c'],
        'dark' => ['label' => 'Dark', 'swatch' => '#1e293b'],
    ];
}

/** Built-in animated game backgrounds. */
function bg_scene_list(): array
{
    return [
        'default' => ['label' => 'Classic gradient', 'note' => 'The plain coloured background'],
        'synthwave' => ['label' => 'Synthwave city', 'note' => 'Neon skyline and glowing grid'],
        'cosmic' => ['label' => 'Cosmic bubbles', 'note' => 'Floating glass spheres in space'],
        'forest' => ['label' => 'Enchanted forest', 'note' => 'Misty woods with fireflies'],
        'autumn' => ['label' => 'Autumn forest', 'note' => 'Golden light and falling leaves'],
        'crystal' => ['label' => 'Crystal glass', 'note' => 'Glass shards on deep navy'],
    ];
}

/** All appearance settings, loaded once per request. */
function appearance_settings(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $cache = ['theme' => 'indigo', 'game_bg' => 'default', 'game_bg_image' => '', 'bg_library' => []];
    try {
        $rows = get_pdo()->query("SELECT name, value FROM settings WHERE name IN ('theme', 'game_bg', 'game_bg_image', 'bg_library')")->fetchAll(PDO::FETCH_KEY_PAIR);
    } catch (Throwable $e) {
        return $cache;
    }
    if (isset($rows['theme'], theme_list()[$rows['theme']])) {
        $cache['theme'] = $rows['theme'];
    }
    if (!empty($rows['game_bg'])) {
        $cache['game_bg'] = (string) $rows['game_bg'];
    }
    $cache['game_bg_image'] = (string) ($rows['game_bg_image'] ?? '');
    $library = json_decode((string) ($rows['bg_library'] ?? '[]'), true);
    $cache['bg_library'] = is_array($library) ? array_values(array_filter($library, fn($p) => is_string($p) && preg_match(BG_IMAGE_PATTERN, $p))) : [];
    return $cache;
}

/** The site-wide colour theme chosen by an instructor; indigo if none or unavailable. */
function theme_current(): string
{
    return appearance_settings()['theme'];
}

function bg_library(): array
{
    return appearance_settings()['bg_library'];
}

/** What the game screens show right now: [scene name or 'custom', image path or '']. Picks at random when set to shuffle. */
function bg_resolve(): array
{
    static $resolved = null;
    if ($resolved !== null) {
        return $resolved;
    }
    $s = appearance_settings();
    $mode = $s['game_bg'];
    $resolved = ['default', ''];
    if ($mode === 'custom' && in_array($s['game_bg_image'], $s['bg_library'], true)) {
        $resolved = ['custom', $s['game_bg_image']];
    } elseif ($mode === 'shuffle' && $s['bg_library']) {
        $resolved = ['custom', $s['bg_library'][array_rand($s['bg_library'])]];
    } elseif (isset(bg_scene_list()[$mode]) && $mode !== 'default') {
        $resolved = [$mode, ''];
    }
    return $resolved;
}

/** Path prefix from the current page back to the site root, e.g. "../" for pages one folder deep. */
function theme_root_prefix(): string
{
    $root = str_replace('\\', '/', (string) realpath(dirname(__DIR__)));
    $dir = str_replace('\\', '/', (string) realpath(dirname((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''))));
    if ($root === '' || strpos($dir, $root) !== 0) {
        return '';
    }
    $rel = trim(substr($dir, strlen($root)), '/');
    return $rel === '' ? '' : str_repeat('../', substr_count($rel, '/') + 1);
}

/** Attributes for the <html> tag: colour theme and game background. */
function theme_attr(): string
{
    $attr = '';
    $theme = theme_current();
    if ($theme !== 'indigo') {
        $attr .= ' data-theme="' . $theme . '"';
    }
    [$scene, $image] = bg_resolve();
    if ($scene !== 'default') {
        $attr .= ' data-bg="' . $scene . '"';
        if ($scene === 'custom') {
            $attr .= ' style="--scene-image:url(\'' . theme_root_prefix() . $image . '\')"';
        }
    }
    return $attr;
}

/** Stylesheet for the animated scenes; only loaded on pages when a scene is active. */
function scene_link(): string
{
    if (bg_resolve()[0] === 'default') {
        return '';
    }
    $prefix = theme_root_prefix();
    return '<link rel="stylesheet" href="' . $prefix . 'assets/scenes.css?v=' . asset_v('assets/scenes.css') . '">';
}
