<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/gameplay.php';

if (empty($_SESSION['admin_id'])) {
    json_error('Not authenticated', 401);
}

$pdo = get_pdo();
$gameId = (int) ($_POST['game_id'] ?? 0);
$action = (string) ($_POST['action'] ?? '');

$stmt = $pdo->prepare('SELECT * FROM games WHERE id = ?');
$stmt->execute([$gameId]);
$game = $stmt->fetch();
if (!$game) {
    json_error('Game not found', 404);
}
if ($game['status'] === 'ended' && $action !== 'kick') {
    json_error('This game has already ended.');
}

$set = fn(string $sql, array $params) => $pdo->prepare($sql)->execute($params);

switch ($action) {
    case 'pause':
        if ($game['status'] !== 'question' || !empty($game['paused_at'])) {
            json_error('The game can only be paused during a question.');
        }
        $set('UPDATE games SET paused_at = ? WHERE id = ?', [date('Y-m-d H:i:s'), $gameId]);
        break;

    case 'resume':
        if (empty($game['paused_at'])) {
            json_error('The game is not paused.');
        }
        // Push the start time forward by however long the pause lasted, so the question keeps its remaining time.
        $shifted = strtotime($game['question_started_at']) + (time() - strtotime($game['paused_at']));
        $set('UPDATE games SET question_started_at = ?, paused_at = NULL WHERE id = ?', [date('Y-m-d H:i:s', $shifted), $gameId]);
        break;

    case 'lock':
    case 'unlock':
        $set('UPDATE games SET locked = ? WHERE id = ?', [$action === 'lock' ? 1 : 0, $gameId]);
        break;

    case 'skip':
        if ($game['status'] !== 'question') {
            json_error('You can only skip a question while it is running.');
        }
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM questions WHERE quiz_id = ?');
        $stmt->execute([$game['quiz_id']]);
        $next = (int) $game['current_question_index'] + 1;
        if ($next >= (int) $stmt->fetchColumn()) {
            $set("UPDATE games SET status = 'ended', paused_at = NULL WHERE id = ?", [$gameId]);
        } else {
            $set("UPDATE games SET current_question_index = ?, question_started_at = ?, paused_at = NULL WHERE id = ?", [$next, question_start_time(game_is_timed($game)), $gameId]);
        }
        break;

    case 'end':
        $set("UPDATE games SET status = 'ended', paused_at = NULL WHERE id = ?", [$gameId]);
        break;

    case 'kick':
        $playerId = (int) ($_POST['player_id'] ?? 0);
        $stmt = $pdo->prepare('DELETE FROM players WHERE id = ? AND game_id = ?');
        $stmt->execute([$playerId, $gameId]);
        if ($stmt->rowCount() === 0) {
            json_error('Player not found.', 404);
        }
        break;

    default:
        json_error('Unknown action.');
}

json_response(['success' => true]);
