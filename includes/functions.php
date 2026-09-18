<?php
declare(strict_types=1);

function json_response($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function json_error(string $message, int $status = 400): void
{
    json_response(['error' => $message], $status);
}

function generate_unique_pin(PDO $pdo): string
{
    do {
        $pin = (string) random_int(100000, 999999);
        $stmt = $pdo->prepare("SELECT id FROM games WHERE pin = ? AND status != 'ended'");
        $stmt->execute([$pin]);
    } while ($stmt->fetch());
    return $pin;
}

function calculate_points(bool $correct, int $timeLimitSeconds, float $elapsedSeconds): int
{
    if (!$correct) {
        return 0;
    }
    $remaining = max(0.0, $timeLimitSeconds - $elapsedSeconds);
    $ratio = $timeLimitSeconds > 0 ? $remaining / $timeLimitSeconds : 0.0;
    return (int) round(500 + 500 * $ratio);
}
