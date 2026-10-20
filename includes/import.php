<?php
declare(strict_types=1);

/*
 * Reads quiz questions from an uploaded document: Word (.docx), Excel (.xlsx), CSV/TSV or plain text.
 *
 * Text and Word documents are written like this (numbers, letters and the word "Answer" are what the reader looks for):
 *
 *   1. Which planet is red?
 *   A. Venus
 *   B. Mars
 *   C. Earth
 *   D. Saturn
 *   Answer: B
 *   Explanation: Mars looks red because of iron oxide.      (optional, shown as feedback)
 *
 *   2. The sun is a star. (True/False)
 *   Answer: True
 *
 * "Answer: A, C" makes a select-all question. Spreadsheets and Word tables use the columns
 * Question, A, B, C, D, Answer, Explanation (with or without a header row).
 */
require_once __DIR__ . '/zipfile.php';

const IMPORT_MAX_QUESTIONS = 200;
const IMPORT_MAX_BYTES = 5242880;
const IMPORT_W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

/** Reads a file and returns ['title' => suggested quiz title, 'questions' => [...], 'warnings' => [...]]. Throws RuntimeException with a friendly message. */
function import_file(string $data, string $originalName): array
{
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if ($ext === 'pdf') {
        throw new RuntimeException('PDF files cannot be read yet. Open it in Word or Google Docs, save it as .docx (or copy the questions into a .txt file), then upload that.');
    }
    if ($ext === 'doc' || $ext === 'xls') {
        throw new RuntimeException('Old ".' . $ext . '" files are not supported. Open it and choose Save As ' . ($ext === 'doc' ? 'Word Document (.docx)' : 'Excel Workbook (.xlsx)') . ', then upload that.');
    }
    if (!in_array($ext, ['docx', 'xlsx', 'csv', 'tsv', 'txt', 'md'], true)) {
        throw new RuntimeException('Upload a Word (.docx), Excel (.xlsx), CSV or text (.txt) file.');
    }
    if (strlen($data) === 0) {
        throw new RuntimeException('That file is empty.');
    }
    if (($ext === 'docx' || $ext === 'xlsx') && (!class_exists('DOMDocument') || !function_exists('gzinflate'))) {
        throw new RuntimeException('This server cannot read Word or Excel files. Save your questions as a .csv or .txt file instead.');
    }
    if (strlen($data) > IMPORT_MAX_BYTES) {
        throw new RuntimeException('That file is too large (limit 5 MB).');
    }

    $warnings = [];
    $questions = [];
    if ($ext === 'docx') {
        foreach (import_read_docx($data) as $segment) {
            if ($segment[0] === 'lines') {
                $questions = array_merge($questions, import_parse_lines($segment[1], $warnings, count($questions)));
            } else {
                $questions = array_merge($questions, import_parse_rows($segment[1], $warnings, count($questions)));
            }
        }
    } elseif ($ext === 'xlsx') {
        $questions = import_parse_rows(import_read_xlsx($data), $warnings, 0);
    } else {
        $text = import_utf8($data);
        $lines = preg_split('/\r\n|\r|\n/', $text);
        if ($ext === 'csv' || $ext === 'tsv' || import_looks_delimited($lines)) {
            $questions = import_parse_rows(import_read_delimited($text, $ext === 'tsv'), $warnings, 0);
        } else {
            $questions = import_parse_lines($lines, $warnings, 0);
        }
    }

    if (!$questions) {
        $why = $warnings ? ' ' . $warnings[0] : '';
        throw new RuntimeException('No questions were found in that file.' . $why . ' Download the template to see the layout the reader expects.');
    }
    if (count($questions) > IMPORT_MAX_QUESTIONS) {
        $warnings[] = 'Only the first ' . IMPORT_MAX_QUESTIONS . ' questions were kept.';
        $questions = array_slice($questions, 0, IMPORT_MAX_QUESTIONS);
    }
    $title = trim((string) preg_replace('/[_\-]+/', ' ', pathinfo($originalName, PATHINFO_FILENAME)));
    return ['title' => mb_substr($title, 0, 150), 'questions' => $questions, 'warnings' => $warnings];
}

// ───────────────────────── reading files ─────────────────────────

function import_utf8(string $s): string
{
    $s = preg_replace('/^\xEF\xBB\xBF/', '', $s);
    if (!mb_check_encoding($s, 'UTF-8')) {
        $s = mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
    }
    return $s;
}

function import_clean_line(string $s): string
{
    $s = str_replace(["\xC2\xA0", "\t"], ' ', $s); // non-breaking space, tab
    return trim((string) preg_replace('/ {2,}/', ' ', $s));
}

/** True if most lines are "a | b | c" or tab separated, i.e. the paste format. */
function import_looks_delimited(array $lines): bool
{
    $filled = array_filter($lines, fn($l) => trim($l) !== '');
    if (count($filled) < 1) {
        return false;
    }
    $delimited = array_filter($filled, fn($l) => substr_count($l, '|') >= 1 || substr_count($l, "\t") >= 1);
    return count($delimited) * 2 > count($filled);
}

/** CSV, TSV or "|" separated text into rows of cells. */
function import_read_delimited(string $text, bool $tab): array
{
    $firstLine = (string) strtok($text, "\n");
    if ($tab) {
        $delim = "\t";
    } else {
        $counts = [',' => substr_count($firstLine, ','), ';' => substr_count($firstLine, ';'), "\t" => substr_count($firstLine, "\t"), '|' => substr_count($firstLine, '|')];
        arsort($counts);
        $delim = (string) array_key_first($counts);
        if ($counts[$delim] === 0) {
            $delim = ',';
        }
    }
    $fh = fopen('php://temp', 'r+');
    fwrite($fh, $text);
    rewind($fh);
    $rows = [];
    while (($row = fgetcsv($fh, 0, $delim, '"', '')) !== false) {
        if ($row === [null]) {
            continue;
        }
        $row = array_map(fn($c) => import_clean_line((string) $c), $row);
        if (implode('', $row) !== '') {
            $rows[] = $row;
        }
    }
    fclose($fh);
    return $rows;
}

function import_load_xml(string $xml): DOMDocument
{
    $dom = new DOMDocument();
    if (!@$dom->loadXML($xml, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR)) {
        throw new RuntimeException('This file is damaged and cannot be read.');
    }
    return $dom;
}

/** The text of one Word paragraph or cell; line breaks inside it become "\n". */
function import_docx_text(DOMNode $node): string
{
    $out = '';
    foreach ($node->getElementsByTagNameNS(IMPORT_W, '*') as $el) {
        switch ($el->localName) {
            case 't':
                $out .= $el->textContent;
                break;
            case 'tab':
                $out .= ' ';
                break;
            case 'br':
            case 'cr':
                $out .= "\n";
                break;
        }
    }
    return $out;
}

function import_roman(int $n): string
{
    $map = ['m' => 1000, 'cm' => 900, 'd' => 500, 'cd' => 400, 'c' => 100, 'xc' => 90, 'l' => 50, 'xl' => 40, 'x' => 10, 'ix' => 9, 'v' => 5, 'iv' => 4, 'i' => 1];
    $s = '';
    foreach ($map as $r => $v) {
        while ($n >= $v) {
            $s .= $r;
            $n -= $v;
        }
    }
    return $s;
}

/** Word's automatic numbering has no text in the file, so the "1." and "a)" labels are rebuilt here. */
function import_docx_numbering(?string $xml): array
{
    $abstract = [];
    $nums = [];
    if ($xml === null) {
        return [$nums, $abstract];
    }
    $dom = import_load_xml($xml);
    foreach ($dom->getElementsByTagNameNS(IMPORT_W, 'abstractNum') as $a) {
        $id = $a->getAttributeNS(IMPORT_W, 'abstractNumId');
        foreach ($a->getElementsByTagNameNS(IMPORT_W, 'lvl') as $lvl) {
            $ilvl = (int) $lvl->getAttributeNS(IMPORT_W, 'ilvl');
            $fmt = $lvl->getElementsByTagNameNS(IMPORT_W, 'numFmt')->item(0);
            $txt = $lvl->getElementsByTagNameNS(IMPORT_W, 'lvlText')->item(0);
            $start = $lvl->getElementsByTagNameNS(IMPORT_W, 'start')->item(0);
            $abstract[$id][$ilvl] = [
                'fmt' => $fmt ? $fmt->getAttributeNS(IMPORT_W, 'val') : 'decimal',
                'text' => $txt ? $txt->getAttributeNS(IMPORT_W, 'val') : '%1.',
                'start' => $start ? (int) $start->getAttributeNS(IMPORT_W, 'val') : 1,
            ];
        }
    }
    foreach ($dom->getElementsByTagNameNS(IMPORT_W, 'num') as $n) {
        $ref = $n->getElementsByTagNameNS(IMPORT_W, 'abstractNumId')->item(0);
        if ($ref) {
            $nums[$n->getAttributeNS(IMPORT_W, 'numId')] = $ref->getAttributeNS(IMPORT_W, 'val');
        }
    }
    return [$nums, $abstract];
}

function import_list_label(array &$counters, string $numId, int $ilvl, array $nums, array $abstract): string
{
    $def = $abstract[$nums[$numId] ?? ''][$ilvl] ?? ['fmt' => 'decimal', 'text' => '%1.', 'start' => 1];
    if ($def['fmt'] === 'bullet' || $def['fmt'] === 'none') {
        return '';
    }
    if (!isset($counters[$numId][$ilvl])) {
        $counters[$numId][$ilvl] = $def['start'] - 1;
    }
    $counters[$numId][$ilvl]++;
    foreach (array_keys($counters[$numId]) as $deeper) {
        if ($deeper > $ilvl) {
            unset($counters[$numId][$deeper]); // a new question restarts its options at "a"
        }
    }
    $n = $counters[$numId][$ilvl];
    switch ($def['fmt']) {
        case 'lowerLetter':
            $v = str_repeat(chr(96 + (($n - 1) % 26) + 1), intdiv($n - 1, 26) + 1);
            break;
        case 'upperLetter':
            $v = str_repeat(chr(64 + (($n - 1) % 26) + 1), intdiv($n - 1, 26) + 1);
            break;
        case 'lowerRoman':
            $v = import_roman($n);
            break;
        case 'upperRoman':
            $v = strtoupper(import_roman($n));
            break;
        default:
            $v = (string) $n;
    }
    $text = (string) $def['text'];
    return ($text !== '' && $text[0] === '(' ? '(' : '') . $v . (substr($text, -1) === ')' ? ')' : '.');
}

/** A Word document as segments in reading order: ['lines', [text lines]] or ['rows', [table rows]]. */
function import_read_docx(string $data): array
{
    if (substr($data, 0, 2) !== 'PK') {
        throw new RuntimeException('This does not look like a Word (.docx) file. If it is an older .doc file, save it again as .docx.');
    }
    $entries = portal_zip_entries($data);
    $xml = portal_zip_read($data, $entries, 'word/document.xml');
    if ($xml === null) {
        throw new RuntimeException('This does not look like a Word (.docx) file.');
    }
    [$nums, $abstract] = import_docx_numbering(portal_zip_read($data, $entries, 'word/numbering.xml'));
    $dom = import_load_xml($xml);
    $body = $dom->getElementsByTagNameNS(IMPORT_W, 'body')->item(0);
    if (!$body) {
        throw new RuntimeException('This Word file has no text.');
    }

    $segments = [];
    $lines = [];
    $counters = [];
    $flush = function () use (&$segments, &$lines) {
        if ($lines) {
            $segments[] = ['lines', $lines];
            $lines = [];
        }
    };

    $walk = function (DOMNode $parent) use (&$walk, &$lines, &$segments, &$counters, $nums, $abstract, $flush) {
        foreach ($parent->childNodes as $node) {
            if (!($node instanceof DOMElement) || $node->namespaceURI !== IMPORT_W) {
                continue;
            }
            if ($node->localName === 'p') {
                $label = '';
                $numPr = $node->getElementsByTagNameNS(IMPORT_W, 'numPr')->item(0);
                if ($numPr) {
                    $id = $numPr->getElementsByTagNameNS(IMPORT_W, 'numId')->item(0);
                    $lv = $numPr->getElementsByTagNameNS(IMPORT_W, 'ilvl')->item(0);
                    $numId = $id ? $id->getAttributeNS(IMPORT_W, 'val') : '0';
                    if ($numId !== '0') {
                        $label = import_list_label($counters, $numId, $lv ? (int) $lv->getAttributeNS(IMPORT_W, 'val') : 0, $nums, $abstract);
                    }
                }
                $text = import_docx_text($node);
                $parts = preg_split('/\n/', $text);
                foreach ($parts as $i => $part) {
                    $part = import_clean_line($part);
                    $lines[] = $i === 0 && $label !== '' && $part !== '' ? $label . ' ' . $part : $part;
                }
            } elseif ($node->localName === 'tbl') {
                $rows = [];
                foreach ($node->childNodes as $tr) {
                    if (!($tr instanceof DOMElement) || $tr->localName !== 'tr') {
                        continue;
                    }
                    $cells = [];
                    foreach ($tr->childNodes as $tc) {
                        if ($tc instanceof DOMElement && $tc->localName === 'tc') {
                            $cells[] = import_clean_line(str_replace("\n", ' ', import_docx_text($tc)));
                        }
                    }
                    if (implode('', $cells) !== '') {
                        $rows[] = $cells;
                    }
                }
                if ($rows && import_has_header($rows[0])) {
                    $flush();
                    $segments[] = ['rows', $rows];
                } else {
                    foreach ($rows as $cells) { // a table that is not in column layout: read it like ordinary text
                        foreach ($cells as $cell) {
                            $lines[] = $cell;
                        }
                    }
                }
            } elseif ($node->localName === 'sdt') {
                foreach ($node->childNodes as $content) {
                    if ($content instanceof DOMElement && $content->localName === 'sdtContent') {
                        $walk($content);
                    }
                }
            }
        }
    };
    $walk($body);
    $flush();
    return $segments;
}

/** An Excel sheet as rows of cells (first worksheet). */
function import_read_xlsx(string $data): array
{
    if (substr($data, 0, 2) !== 'PK') {
        throw new RuntimeException('This does not look like an Excel (.xlsx) file.');
    }
    $entries = portal_zip_entries($data);
    $sheetName = null;
    foreach (array_keys($entries) as $name) {
        if (preg_match('#^xl/worksheets/sheet\d+\.xml$#', $name) && ($sheetName === null || strnatcmp($name, $sheetName) < 0)) {
            $sheetName = $name;
        }
    }
    $sheetXml = $sheetName ? portal_zip_read($data, $entries, $sheetName) : null;
    if ($sheetXml === null) {
        throw new RuntimeException('This does not look like an Excel (.xlsx) file.');
    }

    $shared = [];
    $sharedXml = portal_zip_read($data, $entries, 'xl/sharedStrings.xml');
    if ($sharedXml !== null) {
        $sd = import_load_xml($sharedXml);
        foreach ($sd->getElementsByTagName('si') as $si) {
            $t = '';
            foreach ($si->getElementsByTagName('t') as $tn) {
                $t .= $tn->textContent;
            }
            $shared[] = $t;
        }
    }

    $sheet = import_load_xml($sheetXml);
    $rows = [];
    foreach ($sheet->getElementsByTagName('row') as $row) {
        $cells = [];
        foreach ($row->getElementsByTagName('c') as $c) {
            if (!preg_match('/^([A-Z]+)\d+$/', $c->getAttribute('r'), $m)) {
                continue;
            }
            $col = 0;
            foreach (str_split($m[1]) as $ch) {
                $col = $col * 26 + (ord($ch) - 64);
            }
            $type = $c->getAttribute('t');
            $v = $c->getElementsByTagName('v')->item(0);
            if ($type === 's') {
                $val = $v ? ($shared[(int) $v->textContent] ?? '') : '';
            } elseif ($type === 'inlineStr') {
                $val = $c->textContent;
            } else {
                $val = $v ? $v->textContent : '';
            }
            $cells[$col - 1] = import_clean_line((string) $val);
        }
        if ($cells) {
            $filled = [];
            for ($i = 0; $i <= max(array_keys($cells)); $i++) {
                $filled[] = $cells[$i] ?? '';
            }
            if (implode('', $filled) !== '') {
                $rows[] = $filled;
            }
        }
        if (count($rows) > 2000) {
            break;
        }
    }
    return $rows;
}

// ───────────────────────── turning text into questions ─────────────────────────

function import_new(string $text): array
{
    return ['text' => $text, 'opts' => [], 'answer' => null, 'explanation' => '', 'image' => ''];
}

/** Letters "a".."d" from an answer such as "B", "a, c", "AC", "b. Mars" ; null if it cannot be read. */
function import_answer_letters(string $raw): ?string
{
    $s = strtolower(trim($raw));
    $s = (string) preg_replace('/^(option|choice)\s+/', '', $s);
    $flat = (string) preg_replace('/\band\b|[,;&\s\/()+.\[\]]/', '', $s);
    if (preg_match('/^[a-d]{1,4}$/', $flat)) {
        $letters = array_values(array_unique(str_split($flat)));
        sort($letters);
        return implode('', $letters);
    }
    if (preg_match('/^\(?([a-d])[.)\]:]\s*\S/', $s, $m)) {
        return $m[1];
    }
    return null;
}

/** Checks one collected question and returns it in the quiz editor's format, or null (with a warning). */
function import_finalize(array $c, int $n, array &$warnings): ?array
{
    $text = trim((string) $c['text']);
    $label = 'Question ' . $n . ($text !== '' ? ' ("' . mb_strimwidth($text, 0, 36, '…') . '")' : '');
    if ($text === '') {
        return null;
    }
    $ans = trim((string) $c['answer']);
    if ($ans === '') {
        $warnings[] = $label . ' was skipped: it has no "Answer:" line.';
        return null;
    }
    $opts = array_filter(array_map('trim', $c['opts']), fn($v) => $v !== '');
    $word = strtolower((string) preg_replace('/[^a-z]/i', '', $ans));
    $truthy = in_array($word, ['true', 't'], true);
    $falsy = in_array($word, ['false', 'f'], true);
    $explanation = mb_substr(trim((string) $c['explanation']), 0, 600);
    $image = preg_match('#^https://\S{4,280}$#i', (string) $c['image']) ? $c['image'] : '';

    $isTf = !$opts && ($truthy || $falsy);
    if (!$isTf && count($opts) === 2 && strtolower($opts['a'] ?? '') === 'true' && strtolower($opts['b'] ?? '') === 'false') {
        $isTf = true;
    }
    $letters = import_answer_letters($ans);
    if ($isTf) {
        $set = $truthy ? 'a' : ($falsy ? 'b' : ($letters === 'a' || $letters === 'b' ? $letters : null));
        if ($set === null) {
            $warnings[] = $label . ' was skipped: the answer should be True or False.';
            return null;
        }
        return ['type' => 'tf', 'question_text' => mb_substr($text, 0, 500), 'image_url' => $image, 'option_a' => 'True', 'option_b' => 'False', 'option_c' => '', 'option_d' => '',
            'correct_set' => $set, 'time_limit_seconds' => 20, 'explanation' => $explanation];
    }

    if (count($opts) !== 4 || array_diff(array_keys($opts), ['a', 'b', 'c', 'd'])) {
        $warnings[] = $label . ' was skipped: it has ' . count($opts) . ' answer option' . (count($opts) === 1 ? '' : 's') . ', and four (A to D) are needed. For a true/false question write "Answer: True".';
        return null;
    }
    if ($letters === null) {
        $warnings[] = $label . ' was skipped: the answer "' . mb_strimwidth($ans, 0, 30, '…') . '" is not A, B, C or D.';
        return null;
    }
    return ['type' => strlen($letters) > 1 ? 'multi' : 'mcq', 'question_text' => mb_substr($text, 0, 500), 'image_url' => $image,
        'option_a' => mb_substr($opts['a'], 0, 200), 'option_b' => mb_substr($opts['b'], 0, 200), 'option_c' => mb_substr($opts['c'], 0, 200), 'option_d' => mb_substr($opts['d'], 0, 200),
        'correct_set' => $letters, 'time_limit_seconds' => 20, 'explanation' => $explanation];
}

/** Questions written as lines of text (see the format at the top of this file). $done is how many were read before, for numbering warnings. */
function import_parse_lines(array $lines, array &$warnings, int $done): array
{
    $questions = [];
    $cur = null;
    $mode = '';
    $lastOpt = null;
    $blank = false;
    $n = $done;

    $finish = function () use (&$cur, &$questions, &$warnings, &$n) {
        // A block with no options and no answer is a heading or an instruction line, not a question: skip it quietly.
        if ($cur !== null && ($cur['opts'] || $cur['answer'] !== null || !empty($cur['numbered']))) {
            $n++;
            $q = import_finalize($cur, $n, $warnings);
            if ($q !== null) {
                $questions[] = $q;
            }
        }
        $cur = null;
    };
    $start = function (string $text, bool $numbered = false) use (&$cur, &$mode, &$lastOpt, $finish) {
        $finish();
        $cur = import_new($text);
        $cur['numbered'] = $numbered;
        $mode = 'question';
        $lastOpt = null;
    };

    foreach ($lines as $raw) {
        $line = import_clean_line((string) $raw);
        if ($line === '') {
            $blank = true;
            continue;
        }
        $blankBefore = $blank;
        $blank = false;

        if ($cur !== null && preg_match('/^(?:explanation|feedback|reason|rationale|why)\s*[:=\-]\s*(.*)$/iu', $line, $m)) {
            $cur['explanation'] = $m[1];
            $mode = 'explain';
        } elseif ($cur !== null && preg_match('/^(?:correct\s+)?(?:answers?|ans\.?|key)\s*[:=\-]\s*(.+)$/iu', $line, $m)) {
            $cur['answer'] = $m[1];
            $mode = 'answer';
        } elseif ($cur !== null && $cur['answer'] === null && preg_match('/^\(?([A-Da-d])\s?[.):\]]\s*(.*)$/u', $line, $m)) {
            $lastOpt = strtolower($m[1]);
            $cur['opts'][$lastOpt] = $m[2];
            $mode = 'option';
        } elseif (preg_match('/^(?:q(?:uestion)?\s*)?(\d{1,3})\s?([.):\]])(?!\d)\s*(\S.*)$/iu', $line, $m)) {
            $start($m[3], true);
        } elseif ($cur === null) {
            $start($line);
        } elseif ($mode === 'explain' && !$blankBefore) {
            $cur['explanation'] .= ' ' . $line;
        } elseif ($mode === 'option' && !$blankBefore && $lastOpt !== null) {
            $cur['opts'][$lastOpt] .= ' ' . $line;
        } elseif ($mode === 'question' && !$cur['opts']) {
            $cur['text'] .= "\n" . $line;
        } elseif ($cur['answer'] !== null) {
            $start($line); // the next question has no number
        } elseif ($lastOpt !== null) {
            $cur['opts'][$lastOpt] .= ' ' . $line;
        } else {
            $cur['text'] .= "\n" . $line;
        }
    }
    $finish();
    return $questions;
}

function import_has_header(array $row): bool
{
    foreach ($row as $cell) {
        if (in_array(strtolower(trim((string) $cell)), ['question', 'questions', 'q', 'question text'], true)) {
            return true;
        }
    }
    return false;
}

/** Questions in table rows: Question, A, B, C, D, Answer, Explanation (a header row is used to find the columns if present). */
function import_parse_rows(array $rows, array &$warnings, int $done): array
{
    $map = ['question' => 0, 'a' => 1, 'b' => 2, 'c' => 3, 'd' => 4, 'answer' => 5, 'explanation' => 6];
    $names = [
        'question' => ['question', 'questions', 'q', 'question text', 'prompt'],
        'a' => ['a', 'option a', 'choice a', 'answer a'], 'b' => ['b', 'option b', 'choice b', 'answer b'],
        'c' => ['c', 'option c', 'choice c', 'answer c'], 'd' => ['d', 'option d', 'choice d', 'answer d'],
        'answer' => ['answer', 'answers', 'correct', 'correct answer', 'key', 'ans'],
        'explanation' => ['explanation', 'feedback', 'reason', 'rationale'],
        'image' => ['picture', 'image', 'image url', 'photo'],
    ];
    if ($rows && import_has_header($rows[0])) {
        $map = [];
        foreach ($rows[0] as $i => $cell) {
            $h = strtolower(trim((string) $cell));
            foreach ($names as $key => $aliases) {
                if (in_array($h, $aliases, true) && !isset($map[$key])) {
                    $map[$key] = $i;
                }
            }
        }
        array_shift($rows);
        if (!isset($map['question']) || !isset($map['answer'])) {
            $warnings[] = 'The table needs a "Question" column and an "Answer" column.';
            return [];
        }
    }

    $questions = [];
    $n = $done;
    foreach ($rows as $row) {
        $get = fn(string $k) => isset($map[$k]) ? trim((string) ($row[$map[$k]] ?? '')) : '';
        $c = import_new($get('question'));
        foreach (['a', 'b', 'c', 'd'] as $l) {
            $c['opts'][$l] = $get($l);
        }
        $c['answer'] = $get('answer');
        $c['image'] = $get('image');
        $extra = $get('explanation');
        $c['explanation'] = ctype_digit($extra) ? '' : $extra; // a bare number there is "seconds" from the paste format
        if ($c['answer'] === '' && preg_match('/^(true|false)$/i', $c['opts']['a']) && $c['opts']['b'] === '' && $c['opts']['c'] === '' && $c['opts']['d'] === '') {
            $c['answer'] = $c['opts']['a']; // "Question | True"
            $c['opts']['a'] = '';
        }
        if ($c['text'] === '') {
            continue;
        }
        $n++;
        $q = import_finalize($c, $n, $warnings);
        if ($q !== null) {
            $questions[] = $q;
        }
    }
    return $questions;
}

// ───────────────────────── template files ─────────────────────────

function import_template_lines(): array
{
    return [
        'Write each question like this. Delete these examples and add your own.',
        '',
        '1. Which planet is known as the Red Planet?',
        'A. Venus',
        'B. Mars',
        'C. Earth',
        'D. Saturn',
        'Answer: B',
        'Explanation: Mars looks red because of iron oxide (rust) on its surface. (optional, shown to students as feedback)',
        '',
        '2. Which of these are programming languages? (select all that apply)',
        'A. Python',
        'B. HTML',
        'C. Java',
        'D. Photoshop',
        'Answer: A, C',
        'Explanation: HTML is a markup language and Photoshop is an application.',
        '',
        '3. The sun is a star. (True/False)',
        'Answer: True',
    ];
}

function import_template_docx(): string
{
    $esc = fn(string $s) => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $body = '';
    foreach (import_template_lines() as $line) {
        $body .= '<w:p><w:r><w:t xml:space="preserve">' . $esc($line) . '</w:t></w:r></w:p>';
    }
    $ns = 'xmlns:w="' . IMPORT_W . '"';
    return portal_zip_build([
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>',
        'word/document.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document ' . $ns . '><w:body>' . $body . '</w:body></w:document>',
    ]);
}

function import_template_csv(): string
{
    $rows = [
        ['Question', 'A', 'B', 'C', 'D', 'Answer', 'Explanation'],
        ['Which planet is known as the Red Planet?', 'Venus', 'Mars', 'Earth', 'Saturn', 'B', 'Mars looks red because of iron oxide.'],
        ['Which of these are programming languages? (select all)', 'Python', 'HTML', 'Java', 'Photoshop', 'A, C', 'HTML is markup and Photoshop is an application.'],
        ['The sun is a star.', '', '', '', '', 'True', ''],
    ];
    $fh = fopen('php://temp', 'r+');
    foreach ($rows as $r) {
        fputcsv($fh, $r, ',', '"', '');
    }
    rewind($fh);
    return "\xEF\xBB\xBF" . stream_get_contents($fh);
}
