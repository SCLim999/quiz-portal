<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

const STUDENT_ID_PATTERN = '/^[A-Z0-9][A-Z0-9_\/-]{2,19}$/';
const STUDENT_MIN_PASSWORD = 8;

function student_normalize_id(string $raw): ?string
{
    $id = strtoupper(trim($raw));
    return preg_match(STUDENT_ID_PATTERN, $id) ? $id : null;
}

/** Returns [student row, null] on success or [null, error message]. Failures are counted per student ID. */
function student_authenticate(PDO $pdo, string $studentId, string $password): array
{
    $key = 'S:' . $studentId;
    if (login_is_locked($pdo, $key)) {
        return [null, 'Too many failed attempts for this student ID. Wait 15 minutes, or ask your instructor to reset your password.'];
    }

    $stmt = $pdo->prepare('SELECT * FROM students WHERE student_id = ?');
    $stmt->execute([$studentId]);
    $student = $stmt->fetch();

    // Same work and same message whether or not the ID exists.
    $hash = $student['password_hash'] ?? '$2y$10$0B.CNAr8ATpqVGf9MQrZIOsuCWTD3DYRoZdlU57Y9nWxP3mdGseUe';
    if (!password_verify($password, $hash) || !$student) {
        login_record_failure($pdo, $key);
        return [null, 'Student ID or password is not correct.'];
    }

    login_clear_failures($pdo, $key);
    return [$student, null];
}
