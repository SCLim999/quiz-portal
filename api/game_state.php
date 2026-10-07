<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = get_pdo();
$gameId = (int) ($_GET['game'] ?? 0);
if (!$gameId) {
    json_error('game is required');
}

$stmt = $pdo->prepare('SELECT * FROM games WHERE id = ?');
$stmt->execute([$gameId]);
$game = $stmt->fetch();
if (!$game) {
    json_error('Game not found', 404);
}

$isHost = !empty($_SESSION['admin_id']);
$isPlayer = !empty($_SESSION['player_id']) && !empty($_SESSION['player_game_id'])
    && (int) $_SESSION['player_game_id'] === $gameId;

if (!$isHost && !$isPlayer) {
    json_error('Not authorized', 403);
}

$stmt = $pdo->prepare('SELECT * FROM questions WHERE quiz_id = ? ORDER BY order_index');
$stmt->execute([$game['quiz_id']]);
$questions = $stmt->fetchAll();
$totalQuestions = count($questions);

$response = [
    'status' => $game['status'],
    'pin' => $game['pin'],
    'current_question_index' => (int) $game['current_question_index'],
    'total_questions' => $totalQuestions,
    'require_id' => (int) $game['require_id'] === 1,
];

if ($isHost || in_array($game['status'], ['lobby', 'leaderboard', 'ended'], true)) {
    $stmt = $pdo->prepare('SELECT id, nickname, score FROM players WHERE game_id = ? ORDER BY score DESC, id ASC');
    $stmt->execute([$gameId]);
    $response['players'] = $stmt->fetchAll();
}

$idx = (int) $game['current_question_index'];
if (in_array($game['status'], ['question', 'reveal'], true) && $idx >= 0 && $idx < $totalQuestions) {
    $q = $questions[$idx];
    $elapsed = $game['question_started_at'] ? (microtime(true) - strtotime($game['question_started_at'])) : 0.0;
    $remaining = max(0.0, (float) $q['time_limit_seconds'] - $elapsed);

    $questionPayload = [
        'id' => (int) $q['id'],
        'question_text' => $q['question_text'],
        'option_a' => $q['option_a'],
        'option_b' => $q['option_b'],
        'option_c' => $q['option_c'],
        'option_d' => $q['option_d'],
        'time_limit_seconds' => (int) $q['time_limit_seconds'],
        'remaining_seconds' => round($remaining, 1),
    ];

    if ($game['status'] === 'reveal') {
        $questionPayload['correct_option'] = $q['correct_option'];
        $stmt = $pdo->prepare('SELECT selected_option, COUNT(*) AS cnt FROM answers WHERE game_id = ? AND question_id = ? GROUP BY selected_option');
        $stmt->execute([$gameId, $q['id']]);
        $dist = ['a' => 0, 'b' => 0, 'c' => 0, 'd' => 0];
        foreach ($stmt->fetchAll() as $row) {
            $dist[$row['selected_option']] = (int) $row['cnt'];
        }
        $questionPayload['answer_distribution'] = $dist;
    }

    $response['question'] = $questionPayload;

    if ($isPlayer) {
        $stmt = $pdo->prepare('SELECT * FROM answers WHERE player_id = ? AND question_id = ?');
        $stmt->execute([(int) $_SESSION['player_id'], $q['id']]);
        $mine = $stmt->fetch();
        $response['my_answer'] = $mine ? [
            'selected_option' => $mine['selected_option'],
            'is_correct' => $game['status'] === 'reveal' ? (bool) $mine['is_correct'] : null,
            'points_awarded' => $game['status'] === 'reveal' ? (int) $mine['points_awarded'] : null,
        ] : null;
    }
}

if ($isPlayer) {
    $stmt = $pdo->prepare('SELECT id, nickname, score FROM players WHERE id = ?');
    $stmt->execute([(int) $_SESSION['player_id']]);
    $response['me'] = $stmt->fetch();
}

json_response($response);
