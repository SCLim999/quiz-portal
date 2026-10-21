<?php
declare(strict_types=1);

/*
 * Tests: a quiz given as a mid-term style test. Students see every question on one page, press Submit, and are
 * marked straight away with feedback and a grade. Each question is worth one mark; "select all" questions are
 * all-or-nothing, as in live games.
 */
require_once __DIR__ . '/gameplay.php';

// Minimum percentage for each letter grade.
const TEST_GRADES = [[80, 'A'], [70, 'B'], [60, 'C'], [50, 'D'], [0, 'F']];

/** How students identify themselves for a test: 'google', 'id' (student ID and password) or 'name'. */
function test_login_mode(array $test): string
{
    if ((int) ($test['google_login'] ?? 0) === 1) {
        return 'google';
    }
    return (int) ($test['require_id'] ?? 0) === 1 ? 'id' : 'name';
}

/** Cleans what a teacher typed as the allowed Google domain ("@school.edu" becomes "school.edu"); null if not usable. */
function test_clean_domain(string $raw): ?string
{
    $d = strtolower(trim(ltrim(trim($raw), '@')));
    return preg_match('/^[a-z0-9]([a-z0-9.-]{0,98}[a-z0-9])?\.[a-z]{2,}$/', $d) ? $d : null;
}

/** Error message if this Google email may not take the test (wrong school domain), otherwise null. */
function test_google_domain_error(string $email, ?string $allowedDomain): ?string
{
    if ($allowedDomain === null || $allowedDomain === '') {
        return null;
    }
    if (substr($email, -strlen($allowedDomain) - 1) !== '@' . $allowedDomain) {
        return "This test is only for @$allowedDomain Google accounts. You signed in as $email.";
    }
    return null;
}

const TEST_NOT_ALLOWED_MESSAGE = 'You are not on the list of students who may take this test. Ask your teacher if you think this is a mistake.';

/** True if this student may take the test: always when it is open to everyone, otherwise only if the teacher chose them. */
function test_student_allowed(PDO $pdo, array $test, string $studentId): bool
{
    if ((int) ($test['restricted'] ?? 0) !== 1) {
        return true;
    }
    $stmt = $pdo->prepare('SELECT 1 FROM test_students WHERE test_id = ? AND student_id = ?');
    $stmt->execute([$test['id'], $studentId]);
    return $stmt->fetchColumn() !== false;
}

/**
 * Starts, or resumes, the attempt of a student who signed in with Google. $claims are the already verified claims of
 * Google's token. One attempt per email address, so signing in again on another device shows the same test or result.
 * Returns ['error' => ?string, 'status' => int, 'attempt_id' => ?int].
 */
function test_google_start(PDO $pdo, array $test, array $claims): array
{
    $email = strtolower(trim((string) ($claims['email'] ?? '')));
    if ($email === '') {
        return ['error' => 'Google did not share an email address.', 'status' => 401, 'attempt_id' => null];
    }
    $problem = test_google_domain_error($email, $test['allowed_domain'] ?? null);
    if ($problem !== null) {
        return ['error' => $problem, 'status' => 403, 'attempt_id' => null];
    }

    // "Only students on my class list": the Google account must be one of the emails on the Students page.
    $student = null;
    $restricted = (int) ($test['restricted'] ?? 0) === 1;
    if ((int) ($test['roster_only'] ?? 0) === 1 || $restricted) {
        $stmt = $pdo->prepare('SELECT student_id, name FROM students WHERE email = ?');
        $stmt->execute([$email]);
        $student = $stmt->fetch();
        if (!$student) {
            return ['error' => "Your Google account ($email) is not on the class list for this test. Ask your teacher to add it.", 'status' => 403, 'attempt_id' => null];
        }
        if ($restricted && !test_student_allowed($pdo, $test, (string) $student['student_id'])) {
            return ['error' => TEST_NOT_ALLOWED_MESSAGE, 'status' => 403, 'attempt_id' => null];
        }
    }

    $stmt = $pdo->prepare('SELECT id FROM test_attempts WHERE test_id = ? AND email = ?');
    $stmt->execute([$test['id'], $email]);
    $existing = $stmt->fetchColumn();
    if ($existing !== false) {
        return ['error' => null, 'status' => 200, 'attempt_id' => (int) $existing];
    }

    // On the class list the student's registered name and ID are used; otherwise the name on their Google profile.
    $name = $student ? (string) $student['name'] : trim((string) ($claims['name'] ?? ''));
    if ($name === '') {
        $name = ucfirst((string) strstr($email, '@', true));
    }
    try {
        $pdo->prepare('INSERT INTO test_attempts (test_id, student_id, email, name, started_at, shuffle_seed, shuffle_mode) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute(array_merge([$test['id'], $student ? $student['student_id'] : null, $email, mb_substr($name, 0, 60), date('Y-m-d H:i:s')], test_new_shuffle($test)));
    } catch (PDOException $e) {
        return ['error' => 'You have already started this test.', 'status' => 409, 'attempt_id' => null];
    }
    return ['error' => null, 'status' => 200, 'attempt_id' => (int) $pdo->lastInsertId()];
}

function test_generate_code(PDO $pdo): string
{
    do {
        $code = (string) random_int(100000, 999999);
        $a = $pdo->prepare('SELECT 1 FROM tests WHERE code = ?');
        $a->execute([$code]);
        $b = $pdo->prepare("SELECT 1 FROM games WHERE pin = ? AND status != 'ended'");
        $b->execute([$code]);
    } while ($a->fetchColumn() || $b->fetchColumn());
    return $code;
}

/** Percentage, letter grade and pass/fail for a score. */
function test_grade(int $score, int $total, int $passMark): array
{
    $pct = $total > 0 ? $score / $total * 100 : 0.0;
    $letter = 'F';
    foreach (TEST_GRADES as [$min, $l]) {
        if ($pct >= $min) {
            $letter = $l;
            break;
        }
    }
    return ['pct' => round($pct, 1), 'letter' => $letter, 'passed' => $pct >= $passMark];
}

/** Cleans what a student ticked down to valid option letters ('' if nothing usable). */
function test_clean_selection(string $raw, array $q): string
{
    $valid = question_valid_letters($q);
    $letters = array_values(array_unique(array_filter(str_split(strtolower(trim($raw))), fn($l) => in_array($l, $valid, true))));
    sort($letters);
    if (($q['type'] ?? 'mcq') !== 'multi') {
        $letters = array_slice($letters, 0, 1);
    }
    return implode('', $letters);
}

function test_image_src(?string $url): string
{
    $url = (string) $url;
    return preg_match('#^https?://#i', $url) ? $url : '../' . $url;
}

function test_pct_text(float $pct): string
{
    return rtrim(rtrim(number_format($pct, 1), '0'), '.') . '%';
}

/** The marked questions of one attempt, in order. */
function test_attempt_answers(PDO $pdo, int $attemptId): array
{
    $stmt = $pdo->prepare('SELECT * FROM test_answers WHERE attempt_id = ? ORDER BY COALESCE(display_pos, position)');
    $stmt->execute([$attemptId]);
    return $stmt->fetchAll();
}

/** Prints the question-by-question review (used for the student's result and the teacher's view). */
function test_render_review(array $answers, bool $teacherView = false): void
{
    foreach ($answers as $a) {
        $opts = json_decode((string) $a['options'], true) ?: [];
        // options are listed in the order this student saw them (the letters A, B, C... follow that order)
        $letters = !empty($a['order_letters']) ? str_split((string) $a['order_letters']) : ($a['type'] === 'tf' ? ['a', 'b'] : ['a', 'b', 'c', 'd']);
        $shownNo = (int) ($a['display_pos'] ?? $a['position']) + 1;
        $correct = (string) $a['correct_set'];
        $picked = (string) $a['selected'];
        $state = $picked === '' ? 'blank' : ((int) $a['is_correct'] === 1 ? 'right' : 'wrong');
        $mark = ['right' => '&#10003; Correct', 'wrong' => '&#10007; Incorrect', 'blank' => '&ndash; Not answered'][$state];
        ?>
        <div class="rv-card rv-<?= $state ?>">
          <div class="rv-head"><span class="rv-num">Question <?= $shownNo ?><?= $teacherView && $shownNo !== (int) $a['position'] + 1 ? ' <small>(question ' . ((int) $a['position'] + 1) . ' in the quiz)</small>' : '' ?></span><span class="rv-mark"><?= $mark ?> &middot; <?= $state === 'right' ? '1' : '0' ?> / 1</span></div>
          <div class="rv-q"><?= nl2br(htmlspecialchars((string) $a['question_text'])) ?></div>
          <?php if (!empty($a['image_url'])): ?><img class="rv-img" src="<?= htmlspecialchars(test_image_src($a['image_url'])) ?>" alt=""><?php endif; ?>
          <ul class="rv-opts">
            <?php foreach ($letters as $shownIndex => $l):
                $isRight = strpos($correct, $l) !== false;
                $isPicked = strpos($picked, $l) !== false; ?>
              <li class="<?= $isRight ? 'is-correct' : '' ?> <?= $isPicked ? 'is-picked' : '' ?>">
                <span class="rv-letter"><?= chr(65 + $shownIndex) ?></span>
                <span class="rv-text"><?= htmlspecialchars((string) ($opts[$l] ?? '')) ?></span>
                <?php if ($isPicked): ?><span class="rv-tag you">Your answer</span><?php endif; ?>
                <?php if ($isRight): ?><span class="rv-tag ok">Correct answer</span><?php endif; ?>
              </li>
            <?php endforeach; ?>
          </ul>
          <?php if (($a['explanation'] ?? '') !== '' && $a['explanation'] !== null): ?>
            <div class="rv-feedback"><strong>Feedback</strong> <?= nl2br(htmlspecialchars((string) $a['explanation'])) ?></div>
          <?php endif; ?>
        </div>
        <?php
    }
}

// ───────────────────────── time limits ─────────────────────────

const TEST_TIME_CHOICES = [15, 30, 45, 60, 90, 120]; // minutes the teacher can choose
const TEST_TIME_GRACE_SECONDS = 30; // covers network delay for someone who submits at the last second

/** The test's time limit in minutes, or null when students may take as long as they like. */
function test_time_limit_minutes(array $test): ?int
{
    $m = (int) ($test['time_limit_minutes'] ?? 0);
    return $m > 0 ? $m : null;
}

/** Unix time when this attempt runs out of time (each student's clock starts when they begin), or null with no limit. */
function test_attempt_deadline(array $attempt, array $test): ?int
{
    $m = test_time_limit_minutes($test);
    $start = strtotime((string) ($attempt['started_at'] ?? ''));
    return $m === null || $start === false ? null : $start + $m * 60;
}

/** A saved draft (question id => letters) with only plausible values kept. */
function test_clean_draft($answers): array
{
    $out = [];
    if (!is_array($answers)) {
        return $out;
    }
    foreach ($answers as $qid => $letters) {
        $qid = (string) $qid;
        if (!ctype_digit($qid) || strlen($qid) > 10 || !is_string($letters)) {
            continue;
        }
        $clean = implode('', array_unique(array_filter(str_split(strtolower($letters)), fn($l) => in_array($l, ['a', 'b', 'c', 'd'], true))));
        if ($clean !== '') {
            $out[$qid] = $clean;
        }
        if (count($out) >= 300) {
            break;
        }
    }
    return $out;
}

/** "42:07" or "1:05:30" from seconds. */
function test_format_duration(int $seconds): string
{
    $seconds = max(0, $seconds);
    $h = intdiv($seconds, 3600);
    $m = intdiv($seconds % 3600, 60);
    $s = $seconds % 60;
    return $h > 0 ? sprintf('%d:%02d:%02d', $h, $m, $s) : sprintf('%d:%02d', $m, $s);
}

/**
 * Marks an attempt from the given answers and stores the result. $attempt needs id and quiz_id.
 * Returns false if it had already been submitted (nothing is changed then).
 */
function test_mark_attempt(PDO $pdo, array $attempt, array $given, bool $timedOut, ?string $submittedAt = null, ?string $reason = null): bool
{
    $stmt = $pdo->prepare('SELECT * FROM questions WHERE quiz_id = ? ORDER BY order_index');
    $stmt->execute([$attempt['quiz_id']]);
    $questions = $stmt->fetchAll();

    $pdo->beginTransaction();
    try {
        $lock = $pdo->prepare('SELECT submitted_at FROM test_attempts WHERE id = ? FOR UPDATE');
        $lock->execute([$attempt['id']]);
        if ($lock->fetchColumn() !== null) {
            $pdo->rollBack();
            return false;
        }
        $insert = $pdo->prepare(
            'INSERT INTO test_answers (attempt_id, position, question_text, type, image_url, options, correct_set, selected, is_correct, explanation, display_pos, order_letters)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        [$ordered, $letterOrder] = test_view_order($questions, $attempt);
        $displayPos = [];
        foreach ($ordered as $shownIndex => $oq) {
            $displayPos[(int) $oq['id']] = $shownIndex;
        }
        $score = 0;
        foreach ($questions as $i => $q) {
            $selected = test_clean_selection((string) ($given[(string) $q['id']] ?? ''), $q);
            $correct = question_correct_letters($q);
            $isCorrect = $selected !== '' && $selected === $correct ? 1 : 0;
            $score += $isCorrect;
            $options = json_encode(['a' => $q['option_a'], 'b' => $q['option_b'], 'c' => $q['option_c'], 'd' => $q['option_d']]);
            $insert->execute([
                $attempt['id'], $i, $q['question_text'], $q['type'] ?? 'mcq', $q['image_url'] ?: null, $options, $correct, $selected, $isCorrect,
                ($q['explanation'] ?? '') !== '' ? $q['explanation'] : null,
                $displayPos[(int) $q['id']] ?? $i, $letterOrder[(int) $q['id']] ?? null,
            ]);
        }
        $pdo->prepare('UPDATE test_attempts SET submitted_at = ?, score = ?, total = ?, timed_out = ?, submit_reason = ?, draft = NULL WHERE id = ?')
            ->execute([$submittedAt ?? date('Y-m-d H:i:s'), $score, count($questions), $timedOut ? 1 : 0, $reason ?? ($timedOut ? 'time' : null), $attempt['id']]);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Finishes every attempt of a timed test whose time has run out without being submitted (browser closed, phone died),
 * marking it from the last progress the student's browser saved. Returns how many were finished.
 */
function test_expire_attempts(PDO $pdo, array $test): int
{
    $minutes = test_time_limit_minutes($test);
    if ($minutes === null) {
        return 0;
    }
    $stmt = $pdo->prepare('SELECT * FROM test_attempts WHERE test_id = ? AND submitted_at IS NULL AND started_at <= ?');
    $stmt->execute([$test['id'], date('Y-m-d H:i:s', time() - $minutes * 60 - TEST_TIME_GRACE_SECONDS)]);
    $done = 0;
    foreach ($stmt->fetchAll() as $a) {
        $a['quiz_id'] = $test['quiz_id'];
        $deadline = test_attempt_deadline($a, $test);
        try {
            if (test_mark_attempt($pdo, $a, test_clean_draft(json_decode((string) $a['draft'], true)), true, date('Y-m-d H:i:s', (int) $deadline), 'time')) {
                $done++;
            }
        } catch (Throwable $e) {
            // leave it for the next visit
        }
    }
    return $done;
}

// ───────────────────────── cheating controls ─────────────────────────

// What happens when a student leaves the test window (minimises it, switches tab, Alt+Tab to another app).
const TEST_LEAVE_MODES = [
    0 => 'Nothing (the test is not monitored)',
    1 => 'Warn once, then submit the test',
    2 => 'Submit the test immediately',
];

// Things the student's page reports, and how they are shown to the teacher.
const TEST_EVENT_LABELS = [
    'left' => 'Left the test window',
    'back' => 'Came back',
    'copy' => 'Tried to copy',
    'cut' => 'Tried to cut',
    'paste' => 'Tried to paste',
    'menu' => 'Right-clicked',
    'print' => 'Tried to print',
    'key' => 'Pressed a blocked key',
];

/** Records something that happened during a test (the clock used is PHP's, like the deadline). */
function test_log_event(PDO $pdo, int $attemptId, string $kind, ?string $detail = null): void
{
    try {
        $pdo->prepare('INSERT INTO test_events (attempt_id, kind, detail, created_at) VALUES (?, ?, ?, ?)')
            ->execute([$attemptId, $kind, $detail === null ? null : mb_substr($detail, 0, 100), date('Y-m-d H:i:s')]);
    } catch (Throwable $e) {
        // never let a log problem disturb a student's test
    }
}

// ───────────────────────── random order for each student ─────────────────────────

const TEST_SHUFFLE_QUESTIONS = 1; // each student sees the questions in their own order
const TEST_SHUFFLE_OPTIONS = 2;   // ...and the A to D answers in their own order

/** True if an answer option points at another option ("All of the above", "A and B"), so moving the options would make it wrong. */
function test_options_refer_to_each_other(array $q): bool
{
    foreach (['a', 'b', 'c', 'd'] as $l) {
        $t = (string) ($q['option_' . $l] ?? '');
        if (preg_match('/\b(all|none|both|neither)\s+of\s+(the\s+)?(above|these|them)\b/i', $t)
            || preg_match('/\b([Oo]ptions?|[Aa]nswers?|[Cc]hoices?)\s+\(?[A-D]\b|\b([Bb]oth|[Ee]ither|[Nn]either)\s+(of\s+)?\(?[A-D]\b|\b[A-D]\s*(and|&|or|,)\s*[A-D]\b/', $t)) {
            return true;
        }
    }
    return false;
}

function test_shuffle_key(int $seed, string $label): int
{
    return (int) crc32($seed . ':' . $label);
}

/** The seed and mode saved on a new attempt, so the student's order stays the same on every visit. */
function test_new_shuffle(array $test): array
{
    $mode = (int) ($test['shuffle_mode'] ?? 0);
    return [$mode > 0 ? random_int(1, 2147483646) : null, $mode];
}

/**
 * The order one student sees: [questions in display order, question id => answer letters in display order (e.g. "cabd")].
 * It is worked out from the attempt's saved seed, so it is the same each time the page is opened. True/false questions
 * and questions whose options refer to each other keep their option order.
 */
function test_view_order(array $questions, array $attempt): array
{
    $mode = (int) ($attempt['shuffle_mode'] ?? 0);
    $seed = (int) ($attempt['shuffle_seed'] ?? 0);
    $ordered = array_values($questions);
    if ($seed !== 0 && ($mode & TEST_SHUFFLE_QUESTIONS)) {
        usort($ordered, fn($a, $b) => test_shuffle_key($seed, 'q' . $a['id']) <=> test_shuffle_key($seed, 'q' . $b['id']) ?: (int) $a['id'] <=> (int) $b['id']);
    }
    $letters = [];
    foreach ($ordered as $q) {
        $type = $q['type'] ?? 'mcq';
        $set = $type === 'tf' ? ['a', 'b'] : ['a', 'b', 'c', 'd'];
        if ($seed !== 0 && ($mode & TEST_SHUFFLE_OPTIONS) && $type !== 'tf' && !test_options_refer_to_each_other($q)) {
            usort($set, fn($x, $y) => test_shuffle_key($seed, 'o' . $q['id'] . $x) <=> test_shuffle_key($seed, 'o' . $q['id'] . $y));
        }
        $letters[(int) $q['id']] = implode('', $set);
    }
    return [$ordered, $letters];
}
