<?php
declare(strict_types=1);

/**
 * Validates and stores an uploaded picture inside uploads/, returning its path (e.g. "uploads/bg-ab12....jpg").
 * The type is decided from the file's real contents, never from the name the browser sent.
 */
function save_uploaded_picture(?array $file, string $prefix, int $maxBytes, int $maxPixels): string
{
    if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException($file && $file['error'] === UPLOAD_ERR_INI_SIZE ? 'That picture is too large for this server.' : 'No picture was uploaded.');
    }
    if ($file['size'] > $maxBytes) {
        throw new RuntimeException('Pictures can be at most ' . round($maxBytes / 1048576) . ' MB.');
    }
    $info = @getimagesize($file['tmp_name']);
    $types = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($types[$info[2]])) {
        throw new RuntimeException('Please upload a PNG, JPG, GIF or WebP picture.');
    }
    if ($info[0] > $maxPixels || $info[1] > $maxPixels) {
        throw new RuntimeException("That picture is too large (maximum $maxPixels pixels on a side).");
    }
    $dir = __DIR__ . '/../uploads';
    if (!is_dir($dir) && !@mkdir($dir, 0755)) {
        throw new RuntimeException('The uploads folder is missing and could not be created.');
    }
    $name = $prefix . bin2hex(random_bytes(10)) . '.' . $types[$info[2]];
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        throw new RuntimeException('The picture could not be saved. Check that the uploads folder is writable.');
    }
    return 'uploads/' . $name;
}
