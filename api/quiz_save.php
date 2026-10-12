<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

if (empty($_SESSION['admin_id'])) {
    json_error('Not authenticated', 401);
}

$pdo = get_pdo();
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    json_error('Invalid request body');
}

$title = trim((string) ($input['title'] ?? ''));
$questions = $input['questions'] ?? [];
$quizId = !empty($input['quiz_id']) ? (int) $input['quiz_id'] : null;

if ($title === '') {
    json_error('Quiz title is required');
}
if (!is_array($questions) || count($questions) === 0) {
    json_error('At least one question is required');
}

/** Cleans one question; returns the row to store or throws with a message. */
function clean_question(array $q, int $n): array
{
    $type = (string) ($q['type'] ?? 'mcq');
    if (!in_array($type, ['mcq', 'tf', 'multi'], true)) {
        throw new InvalidArgumentException("Question $n has an unknown type");
    }
    $text = trim((string) ($q['question_text'] ?? ''));
    if ($text === '') {
        throw new InvalidArgumentException("Question $n needs some text");
    }

    if ($type === 'tf') {
        $options = ['True', 'False', '', ''];
        $valid = ['a', 'b'];
    } else {
        $options = array_map(fn($k) => trim((string) ($q["option_$k"] ?? '')), ['a', 'b', 'c', 'd']);
        if (in_array('', $options, true)) {
            throw new InvalidArgumentException("Question $n needs all four answer options");
        }
        $valid = ['a', 'b', 'c', 'd'];
    }

    $letters = array_unique(str_split(strtolower((string) ($q['correct_set'] ?? ''))));
    sort($letters);
    if (!$letters || array_diff($letters, $valid)) {
        throw new InvalidArgumentException("Question $n needs a correct answer");
    }
    if ($type !== 'multi' && count($letters) !== 1) {
        throw new InvalidArgumentException("Question $n must have exactly one correct answer");
    }

    $image = trim((string) ($q['image_url'] ?? ''));
    if ($image !== '' && !preg_match('#^(uploads/[a-f0-9]{16,}\.(png|jpe?g|gif|webp)|https://[^\s]{4,280})$#i', $image)) {
        throw new InvalidArgumentException("Question $n has an invalid picture link (use https:// or upload a file)");
    }

    $set = implode('', $letters);
    return [
        'type' => $type,
        'text' => mb_substr($text, 0, 500),
        'options' => array_map(fn($o) => mb_substr($o, 0, 200), $options),
        'correct_option' => $set[0],
        'correct_set' => $set,
        'image' => $image === '' ? null : $image,
        'explanation' => ($explanation = mb_substr(trim((string) ($q['explanation'] ?? '')), 0, 600)) === '' ? null : $explanation,
        'time' => max(5, min(120, (int) ($q['time_limit_seconds'] ?? 20))),
    ];
}

try {
    $rows = [];
    foreach ($questions as $i => $q) {
        $rows[] = clean_question(is_array($q) ? $q : [], $i + 1);
    }
} catch (InvalidArgumentException $e) {
    json_error($e->getMessage());
}

$pdo->beginTransaction();
try {
    if ($quizId) {
        $stmt = $pdo->prepare('SELECT id FROM quizzes WHERE id = ?');
        $stmt->execute([$quizId]);
        if (!$stmt->fetch()) {
            throw new RuntimeException('Quiz not found');
        }
        $pdo->prepare('UPDATE quizzes SET title = ? WHERE id = ?')->execute([$title, $quizId]);
        $pdo->prepare('DELETE FROM questions WHERE quiz_id = ?')->execute([$quizId]);
    } else {
        $pdo->prepare('INSERT INTO quizzes (title, created_by) VALUES (?, ?)')->execute([$title, (int) $_SESSION['admin_id']]);
        $quizId = (int) $pdo->lastInsertId();
    }

    $stmt = $pdo->prepare(
        'INSERT INTO questions (quiz_id, type, question_text, image_url, option_a, option_b, option_c, option_d, correct_option, correct_set, time_limit_seconds, order_index, explanation)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($rows as $i => $r) {
        $stmt->execute([$quizId, $r['type'], $r['text'], $r['image'], ...$r['options'], $r['correct_option'], $r['correct_set'], $r['time'], $i, $r['explanation']]);
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    json_error('Failed to save quiz: ' . $e->getMessage(), 500);
}

json_response(['success' => true, 'quiz_id' => $quizId]);
