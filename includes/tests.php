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
