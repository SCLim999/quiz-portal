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
        $pdo->prepare('INSERT INTO test_attempts (test_id, student_id, email, name) VALUES (?, ?, ?, ?)')
            ->execute([$test['id'], $student ? $student['student_id'] : null, $email, mb_substr($name, 0, 60)]);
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
    $stmt = $pdo->prepare('SELECT * FROM test_answers WHERE attempt_id = ? ORDER BY position');
    $stmt->execute([$attemptId]);
    return $stmt->fetchAll();
}

/** Prints the question-by-question review (used for the student's result and the teacher's view). */
function test_render_review(array $answers): void
{
    foreach ($answers as $a) {
        $opts = json_decode((string) $a['options'], true) ?: [];
        $letters = $a['type'] === 'tf' ? ['a', 'b'] : ['a', 'b', 'c', 'd'];
        $correct = (string) $a['correct_set'];
        $picked = (string) $a['selected'];
        $state = $picked === '' ? 'blank' : ((int) $a['is_correct'] === 1 ? 'right' : 'wrong');
        $mark = ['right' => '&#10003; Correct', 'wrong' => '&#10007; Incorrect', 'blank' => '&ndash; Not answered'][$state];
        ?>
        <div class="rv-card rv-<?= $state ?>">
          <div class="rv-head"><span class="rv-num">Question <?= (int) $a['position'] + 1 ?></span><span class="rv-mark"><?= $mark ?> &middot; <?= $state === 'right' ? '1' : '0' ?> / 1</span></div>
          <div class="rv-q"><?= nl2br(htmlspecialchars((string) $a['question_text'])) ?></div>
          <?php if (!empty($a['image_url'])): ?><img class="rv-img" src="<?= htmlspecialchars(test_image_src($a['image_url'])) ?>" alt=""><?php endif; ?>
          <ul class="rv-opts">
            <?php foreach ($letters as $l):
                $isRight = strpos($correct, $l) !== false;
                $isPicked = strpos($picked, $l) !== false; ?>
              <li class="<?= $isRight ? 'is-correct' : '' ?> <?= $isPicked ? 'is-picked' : '' ?>">
                <span class="rv-letter"><?= strtoupper($l) ?></span>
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
