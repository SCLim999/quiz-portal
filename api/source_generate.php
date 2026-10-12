<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/source.php';

if (empty($_SESSION['admin_id'])) {
    json_error('Not authenticated', 401);
}

$pdo = get_pdo();
$input = json_decode(file_get_contents('php://input'), true);

$bankJson = setting_get($pdo, 'source_bank');
if ($bankJson === null) {
    json_error('No source is linked.');
}
$bank = json_decode($bankJson, true);

$chapter = (string) ($input['chapter'] ?? 'all');
$count = max(1, min(60, (int) ($input['count'] ?? 10)));
$timeLimit = max(5, min(120, (int) ($input['time_limit'] ?? 20)));

$pool = [];
$label = 'All chapters';
foreach ($bank as $c) {
    if ($chapter === 'all' || (string) $c['number'] === $chapter) {
        $pool = array_merge($pool, $c['questions']);
        if ($chapter !== 'all') {
            $label = 'Chapter ' . $c['number'] . ': ' . $c['title'];
        }
    }
}
if (!$pool) {
    json_error('No questions available for that selection.');
}

shuffle($pool);
$picked = array_slice($pool, 0, $count);
$title = mb_substr('PPS2114 - ' . $label, 0, 150);

$pdo->beginTransaction();
try {
    $stmt = $pdo->prepare('INSERT INTO quizzes (title, created_by) VALUES (?, ?)');
    $stmt->execute([$title, (int) $_SESSION['admin_id']]);
    $quizId = (int) $pdo->lastInsertId();

    $stmt = $pdo->prepare(
        'INSERT INTO questions (quiz_id, type, question_text, option_a, option_b, option_c, option_d, correct_option, correct_set, time_limit_seconds, order_index, explanation)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($picked as $i => $q) {
        $type = $q['type'] ?? 'mcq';
        // Answer options are shuffled so the right answer is not always the same button (true/false keeps its order).
        $order = [0, 1, 2, 3];
        if ($type === 'mcq') {
            shuffle($order);
        }
        $opts = array_map(fn($k) => $q['options'][$k], $order);
        $correct = 'abcd'[array_search($q['answer'], $order, true)];
        $stmt->execute([$quizId, $type, $q['prompt'], $opts[0], $opts[1], $opts[2], $opts[3], $correct, $correct, $timeLimit, $i, $q['explanation'] ?? null]);
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    json_error('Failed to create quiz: ' . $e->getMessage(), 500);
}

json_response(['success' => true, 'quiz_id' => $quizId, 'questions' => count($picked)]);
