<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

function setting_get(PDO $pdo, string $name): ?string
{
    $stmt = $pdo->prepare('SELECT value FROM settings WHERE name = ?');
    $stmt->execute([$name]);
    $v = $stmt->fetchColumn();
    return $v === false ? null : (string) $v;
}

function setting_set(PDO $pdo, string $name, string $value): void
{
    $pdo->prepare('INSERT INTO settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)')
        ->execute([$name, $value]);
}

function setting_delete(PDO $pdo, string $name): void
{
    $pdo->prepare('DELETE FROM settings WHERE name = ?')->execute([$name]);
}

function source_normalize_url(string $url): string
{
    $url = trim($url);
    $parts = parse_url($url);
    if (!$parts || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user'])) {
        throw new RuntimeException('Enter a valid https:// address.');
    }
    $ip = gethostbyname($parts['host']);
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        throw new RuntimeException('That address is not reachable from the server.');
    }
    $path = rtrim($parts['path'] ?? '/', '/') . '/';
    return 'https://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '') . $path;
}

function source_http_get(string $url): string
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_USERAGENT => 'QuizPortal/1.0',
    ]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($body === false) {
        throw new RuntimeException("Could not reach the source ($err).");
    }
    if ($code !== 200) {
        throw new RuntimeException("The source returned HTTP $code for $url");
    }
    return (string) $body;
}

/** Fetches several URLs at once; returns bodies keyed like $urls. */
function source_http_get_many(array $urls): array
{
    $multi = curl_multi_init();
    $handles = [];
    foreach ($urls as $key => $url) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 40,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_USERAGENT => 'QuizPortal/1.0',
        ]);
        curl_multi_add_handle($multi, $ch);
        $handles[$key] = $ch;
    }
    do {
        $status = curl_multi_exec($multi, $running);
        if ($running) {
            curl_multi_select($multi, 1.0);
        }
    } while ($running && $status === CURLM_OK);

    $out = [];
    foreach ($handles as $key => $ch) {
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($code !== 200) {
            throw new RuntimeException("The source returned HTTP $code for {$urls[$key]}");
        }
        $out[$key] = (string) curl_multi_getcontent($ch);
        curl_multi_remove_handle($multi, $ch);
        curl_close($ch);
    }
    curl_multi_close($multi);
    return $out;
}

// ---- Minimal JS object-literal reader (strings, numbers, booleans, arrays, objects) ----

function js_skip_ws(string $s, int $i): int
{
    $n = strlen($s);
    while ($i < $n) {
        if (ctype_space($s[$i])) {
            $i++;
        } elseif (substr($s, $i, 2) === '//') {
            $e = strpos($s, "\n", $i);
            $i = $e === false ? $n : $e + 1;
        } elseif (substr($s, $i, 2) === '/*') {
            $e = strpos($s, '*/', $i + 2);
            $i = $e === false ? $n : $e + 2;
        } else {
            break;
        }
    }
    return $i;
}

function js_string_end(string $s, int $i): int
{
    $q = $s[$i];
    $n = strlen($s);
    for ($i++; $i < $n; $i++) {
        if ($s[$i] === '\\') {
            $i++;
        } elseif ($s[$i] === $q) {
            return $i + 1;
        }
    }
    throw new RuntimeException('Unterminated string');
}

function js_match_bracket(string $s, int $i): int
{
    $open = $s[$i];
    $close = $open === '[' ? ']' : '}';
    $depth = 0;
    $n = strlen($s);
    while ($i < $n) {
        $c = $s[$i];
        if ($c === '"' || $c === "'" || $c === '`') {
            $i = js_string_end($s, $i);
            continue;
        }
        if (substr($s, $i, 2) === '//' || substr($s, $i, 2) === '/*') {
            $i = js_skip_ws($s, $i);
            continue;
        }
        if ($c === $open) {
            $depth++;
        } elseif ($c === $close) {
            $depth--;
            if ($depth === 0) {
                return $i;
            }
        }
        $i++;
    }
    throw new RuntimeException('Unbalanced brackets');
}

function js_decode_string(string $raw): string
{
    $out = '';
    $n = strlen($raw);
    for ($i = 0; $i < $n; $i++) {
        if ($raw[$i] !== '\\') {
            $out .= $raw[$i];
            continue;
        }
        $i++;
        $c = $raw[$i] ?? '';
        switch ($c) {
            case 'n': $out .= "\n"; break;
            case 't': $out .= "\t"; break;
            case 'r': $out .= "\r"; break;
            case "\n": break;
            case 'u':
                $out .= html_entity_decode('&#x' . substr($raw, $i + 1, 4) . ';', ENT_QUOTES, 'UTF-8');
                $i += 4;
                break;
            case 'x':
                $out .= html_entity_decode('&#x' . substr($raw, $i + 1, 2) . ';', ENT_QUOTES, 'UTF-8');
                $i += 2;
                break;
            default: $out .= $c;
        }
    }
    return $out;
}

function js_parse_value(string $s, int &$i)
{
    $i = js_skip_ws($s, $i);
    $c = $s[$i] ?? '';
    if ($c === '"' || $c === "'" || $c === '`') {
        $text = '';
        while (true) {
            $end = js_string_end($s, $i);
            $text .= js_decode_string(substr($s, $i + 1, $end - $i - 2));
            $i = js_skip_ws($s, $end);
            if (($s[$i] ?? '') !== '+') {
                break;
            }
            $j = js_skip_ws($s, $i + 1);
            $nc = $s[$j] ?? '';
            if ($nc !== '"' && $nc !== "'" && $nc !== '`') {
                throw new RuntimeException('Unsupported expression');
            }
            $i = $j;
        }
        return $text;
    }
    if ($c === '[') {
        $i++;
        $arr = [];
        while (true) {
            $i = js_skip_ws($s, $i);
            if (($s[$i] ?? '') === ']') {
                $i++;
                return $arr;
            }
            $arr[] = js_parse_value($s, $i);
            $i = js_skip_ws($s, $i);
            if (($s[$i] ?? '') === ',') {
                $i++;
            }
        }
    }
    if ($c === '{') {
        $i++;
        $obj = [];
        while (true) {
            $i = js_skip_ws($s, $i);
            if (($s[$i] ?? '') === '}') {
                $i++;
                return $obj;
            }
            if (preg_match('/\G[A-Za-z_$][\w$]*/', $s, $m, 0, $i)) {
                $key = $m[0];
                $i += strlen($key);
            } elseif ($s[$i] === '"' || $s[$i] === "'") {
                $end = js_string_end($s, $i);
                $key = js_decode_string(substr($s, $i + 1, $end - $i - 2));
                $i = $end;
            } else {
                throw new RuntimeException('Bad object key');
            }
            $i = js_skip_ws($s, $i);
            if (($s[$i] ?? '') !== ':') {
                throw new RuntimeException('Unsupported object member');
            }
            $i++;
            $obj[$key] = js_parse_value($s, $i);
            $i = js_skip_ws($s, $i);
            if (($s[$i] ?? '') === ',') {
                $i++;
            }
        }
    }
    if (preg_match('/\G-?\d+(\.\d+)?/', $s, $m, 0, $i)) {
        $i += strlen($m[0]);
        return $m[0] + 0;
    }
    foreach (['true' => true, 'false' => false, 'null' => null] as $word => $val) {
        if (substr($s, $i, strlen($word)) === $word) {
            $i += strlen($word);
            return $val;
        }
    }
    throw new RuntimeException('Unsupported value');
}

function source_clean_text(string $t): string
{
    $t = preg_replace('/\[\[(.+?)\]\]/s', '$1', $t);
    $t = preg_replace('/\*\*(.+?)\*\*/s', '$1', $t);
    $t = preg_replace('/(?<![\w*])\*(?=\S)([^*\n]+?)(?<=\S)\*(?![\w*])/', '$1', $t);
    $t = str_replace('`', '', $t);
    return trim($t);
}

/** The "why this is the answer" text of a source question, cleaned and capped, or null if it has none. */
function source_explanation(array $q): ?string
{
    if (!is_string($q['explanation'] ?? null)) {
        return null;
    }
    $text = mb_substr(source_clean_text($q['explanation']), 0, 600);
    return $text === '' ? null : $text;
}

/** Returns the importable 4-option multiple-choice questions found in one chapter module. */
function source_extract_chapter(string $js): array
{
    $questions = [];
    if (!preg_match_all('/\bquestions\s*:\s*\[/', $js, $hits, PREG_OFFSET_CAPTURE)) {
        return $questions;
    }
    foreach ($hits[0] as [$match, $offset]) {
        try {
            $open = $offset + strlen($match) - 1;
            $close = js_match_bracket($js, $open);
        } catch (Throwable $e) {
            continue;
        }
        $i = $open + 1;
        while ($i < $close) {
            $i = js_skip_ws($js, $i);
            if ($i >= $close) {
                break;
            }
            if ($js[$i] === ',') {
                $i++;
                continue;
            }
            if ($js[$i] !== '{') {
                break;
            }
            try {
                $end = js_match_bracket($js, $i);
            } catch (Throwable $e) {
                break;
            }
            try {
                $pos = $i;
                $q = js_parse_value($js, $pos);
            } catch (Throwable $e) {
                $i = $end + 1;
                continue;
            }
            $i = $end + 1;
            if (
                ($q['type'] ?? '') === 'mcq' && is_string($q['prompt'] ?? null)
                && is_array($q['options'] ?? null) && count($q['options']) === 4
                && is_int($q['answer'] ?? null) && $q['answer'] >= 0 && $q['answer'] <= 3
            ) {
                $prompt = source_clean_text($q['prompt']);
                if (!empty($q['code']) && is_string($q['code'])) {
                    $prompt .= "\n" . $q['code'];
                }
                $questions[(string) ($q['id'] ?? count($questions))] = [
                    'type' => 'mcq',
                    'prompt' => mb_substr($prompt, 0, 500),
                    'options' => array_map(fn($o) => mb_substr(source_clean_text((string) $o), 0, 200), $q['options']),
                    'answer' => $q['answer'],
                    'explanation' => source_explanation($q),
                ];
            } elseif (($q['type'] ?? '') === 'truefalse' && is_string($q['prompt'] ?? null) && is_bool($q['answer'] ?? null)) {
                $prompt = source_clean_text($q['prompt']);
                if (!empty($q['code']) && is_string($q['code'])) {
                    $prompt .= "\n" . $q['code'];
                }
                $questions[(string) ($q['id'] ?? count($questions))] = [
                    'type' => 'tf',
                    'prompt' => mb_substr($prompt, 0, 500),
                    'options' => ['True', 'False', '', ''],
                    'answer' => $q['answer'] ? 0 : 1,
                    'explanation' => source_explanation($q),
                ];
            }
        }
    }
    return array_values($questions);
}

function source_chapter_title(string $js, string $fallback): string
{
    return preg_match("/^ {0,4}title: '([^']+)'/m", $js, $t) ? $t[1] : $fallback;
}

/** Downloads every chapter from the linked course and returns the importable question bank. */
function source_build_bank(string $baseUrl): array
{
    $content = $baseUrl . 'assets/js/content/';
    $index = source_http_get($content . 'index.js');
    if (!preg_match_all("/from\s+'\.\/(chapter\d+)\.js'/", $index, $m)) {
        throw new RuntimeException('This address does not look like a supported course module.');
    }
    $urls = [];
    foreach ($m[1] as $n => $file) {
        $urls[$n] = $content . $file . '.js';
    }
    $files = source_http_get_many($urls);
    $bank = [];
    foreach ($m[1] as $n => $file) {
        $js = $files[$n];
        $title = source_chapter_title($js, $file);
        $qs = source_extract_chapter($js);
        if ($qs) {
            $bank[] = ['number' => $n + 1, 'title' => $title, 'questions' => $qs];
        }
    }
    if (!$bank) {
        throw new RuntimeException('No multiple-choice questions were found at that address.');
    }
    return $bank;
}
