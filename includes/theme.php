<?php
declare(strict_types=1);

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

/** The site-wide theme chosen by an instructor (stored in the settings table); indigo if none or unavailable. */
function theme_current(): string
{
    static $theme = null;
    if ($theme !== null) {
        return $theme;
    }
    $theme = 'indigo';
    try {
        $stmt = get_pdo()->prepare("SELECT value FROM settings WHERE name = 'theme'");
        $stmt->execute();
        $value = $stmt->fetchColumn();
        if (is_string($value) && isset(theme_list()[$value])) {
            $theme = $value;
        }
    } catch (Throwable $e) {
    }
    return $theme;
}

/** Attribute for the <html> tag; empty for the default theme. */
function theme_attr(): string
{
    $theme = theme_current();
    return $theme === 'indigo' ? '' : ' data-theme="' . $theme . '"';
}
