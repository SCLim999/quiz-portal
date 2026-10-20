<?php
declare(strict_types=1);

/*
 * A tiny zip reader and writer, so Word (.docx) and Excel (.xlsx) files, which are zip files, can be read and
 * produced without the PHP "zip" extension (many hosts do not have it). Needs only zlib (gzinflate), which PHP bundles.
 */

const ZIP_MAX_ENTRY_BYTES = 8388608; // refuse anything that unpacks to more than 8 MB (zip bombs)

/** Lists the entries of a zip held in memory: name => [method, compressed size, offset of the local header]. */
function portal_zip_entries(string $data): array
{
    $len = strlen($data);
    $pos = strrpos($data, "PK\x05\x06");
    if ($len < 22 || $pos === false || $len - $pos < 22) {
        throw new RuntimeException('This file is not a valid Word or Excel file.');
    }
    $eocd = unpack('vdisk/vcdDisk/ventriesDisk/ventries/VcdSize/VcdOffset', substr($data, $pos + 4, 16));
    $entries = [];
    $p = (int) $eocd['cdOffset'];
    for ($i = 0; $i < (int) $eocd['entries']; $i++) {
        if ($p + 46 > $len || substr($data, $p, 4) !== "PK\x01\x02") {
            throw new RuntimeException('This file is damaged and cannot be read.');
        }
        $h = unpack('vmade/vneeded/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnameLen/vextraLen/vcommentLen/vdisk/vinternal/Vexternal/Voffset', substr($data, $p + 4, 42));
        $name = substr($data, $p + 46, (int) $h['nameLen']);
        $entries[$name] = ['method' => (int) $h['method'], 'csize' => (int) $h['csize'], 'offset' => (int) $h['offset']];
        $p += 46 + (int) $h['nameLen'] + (int) $h['extraLen'] + (int) $h['commentLen'];
    }
    return $entries;
}

/** Unpacks one entry; null if the file has no entry of that name. */
function portal_zip_read(string $data, array $entries, string $name): ?string
{
    if (!isset($entries[$name])) {
        return null;
    }
    $e = $entries[$name];
    if (substr($data, $e['offset'], 4) !== "PK\x03\x04") {
        throw new RuntimeException('This file is damaged and cannot be read.');
    }
    $h = unpack('vnameLen/vextraLen', substr($data, $e['offset'] + 26, 4));
    $start = $e['offset'] + 30 + (int) $h['nameLen'] + (int) $h['extraLen'];
    $raw = substr($data, $start, $e['csize']);
    if ($e['method'] === 0) {
        $out = $raw;
    } elseif ($e['method'] === 8) {
        $out = @gzinflate($raw, ZIP_MAX_ENTRY_BYTES + 1);
        if ($out === false) {
            throw new RuntimeException('This file is damaged and cannot be read.');
        }
    } else {
        throw new RuntimeException('This file uses a compression method that is not supported.');
    }
    if (strlen($out) > ZIP_MAX_ENTRY_BYTES) {
        throw new RuntimeException('This file is too large to read.');
    }
    return $out;
}

/** Builds a zip (files stored without compression, which Word and Excel open fine). $files is name => contents. */
function portal_zip_build(array $files): string
{
    $out = '';
    $central = '';
    $count = 0;
    foreach ($files as $name => $content) {
        $name = (string) $name;
        $content = (string) $content;
        $crc = crc32($content);
        $size = strlen($content);
        $offset = strlen($out);
        $out .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, 0, 0x21, $crc, $size, $size, strlen($name), 0) . $name . $content;
        $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, 0, 0x21, $crc, $size, $size, strlen($name), 0, 0, 0, 0, 0, $offset) . $name;
        $count++;
    }
    return $out . $central . pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($central), strlen($out), 0);
}
