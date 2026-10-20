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
function student_authenticate(PDO $pdo, string $studentId, string $password, string $area = 'student'): array
{
    $key = 'S:' . $studentId;
    if (login_is_locked($pdo, $key)) {
        login_log($pdo, $area, 'password', $studentId, false, 'Blocked: too many failed attempts for this student ID');
        return [null, 'Too many failed attempts for this student ID. Wait 15 minutes, or ask your instructor to reset your password.'];
    }

    $stmt = $pdo->prepare('SELECT * FROM students WHERE student_id = ?');
    $stmt->execute([$studentId]);
    $student = $stmt->fetch();

    // Same work and same message whether or not the ID exists.
    $hash = $student['password_hash'] ?? '$2y$10$0B.CNAr8ATpqVGf9MQrZIOsuCWTD3DYRoZdlU57Y9nWxP3mdGseUe';
    if (!password_verify($password, $hash) || !$student) {
        login_record_failure($pdo, $key);
        login_log($pdo, $area, 'password', $studentId, false, $student ? 'Wrong password' : 'Unknown student ID');
        return [null, 'Student ID or password is not correct.'];
    }

    login_clear_failures($pdo, $key);
    login_log($pdo, $area, 'password', $studentId, true);
    return [$student, null];
}

/** A usable Google/school email address in lower case, or null. */
function student_clean_email(string $raw): ?string
{
    $e = strtolower(trim($raw, " \t\"'<>"));
    return filter_var($e, FILTER_VALIDATE_EMAIL) && strlen($e) <= 190 ? $e : null;
}

/** A student ID made from an email address ("ali.hassan@school.edu" becomes "ALI-HASSAN"), for lists that have no IDs. */
function student_id_from_email(PDO $pdo, string $email): ?string
{
    $base = strtoupper(substr((string) preg_replace('/[^A-Za-z0-9]+/', '-', (string) strstr($email, '@', true)), 0, 17));
    $base = trim($base, '-');
    if (strlen($base) < 3) {
        return null;
    }
    $exists = $pdo->prepare('SELECT 1 FROM students WHERE student_id = ?');
    for ($n = 0; $n < 50; $n++) {
        $id = $n === 0 ? $base : $base . '-' . ($n + 1);
        $exists->execute([$id]);
        if (!$exists->fetchColumn()) {
            return $id;
        }
    }
    return null;
}

/**
 * Adds students from pasted lines. Each line has a name and optionally a student ID and a Google email, separated by
 * commas, semicolons or tabs: "ID, Name, email" or "Name, email" (the ID is then made from the email) or "ID, Name".
 * A student who already exists keeps their password; a missing email is filled in. Returns counts and the lines it could not read.
 */
function students_import(PDO $pdo, array $lines): array
{
    $result = ['added' => 0, 'updated' => 0, 'unchanged' => 0, 'invalid' => []];
    $byId = $pdo->prepare('SELECT id, email, group_name FROM students WHERE student_id = ?');
    $byEmail = $pdo->prepare('SELECT student_id FROM students WHERE email = ?');
    $insert = $pdo->prepare('INSERT INTO students (student_id, name, email, group_name, password_hash, must_change) VALUES (?, ?, ?, ?, ?, 1)');
    $setEmail = $pdo->prepare('UPDATE students SET email = ? WHERE id = ?');
    $setGroup = $pdo->prepare('UPDATE students SET group_name = ? WHERE id = ?');

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        $email = null;
        $others = [];
        foreach (preg_split('/[,;\t]+/', $line) as $token) {
            $token = trim($token, " \"'");
            if ($token === '') {
                continue;
            }
            if (strpos($token, '@') !== false) {
                $email = student_clean_email($token);
                if ($email === null) {
                    $others = [];
                    break;
                }
            } else {
                $others[] = $token;
            }
        }
        if (!$others) {
            $result['invalid'][] = $line;
            continue;
        }
        if (count($others) === 1 && $email === null && in_array(strtoupper($others[0]), ['ID', 'NAME', 'EMAIL'], true)) {
            continue; // a header row
        }
        if (in_array(strtoupper($others[0]), ['ID', 'STUDENT ID', 'STUDENTID', 'MATRIC', 'MATRIC NO', 'NAME'], true)) {
            continue; // a header row
        }

        $group = null;
        if (count($others) >= 2) {
            $id = student_normalize_id($others[0]);
            $name = $others[1];
            if (isset($others[2])) {
                $group = mb_substr($others[2], 0, 60); // "ID, Name, email, Group"
            }
        } else {
            $id = $email !== null ? student_id_from_email($pdo, $email) : null;
            $name = $others[0];
        }
        $name = mb_substr($name, 0, 60);
        if ($id === null || $name === '') {
            $result['invalid'][] = $line;
            continue;
        }

        $byId->execute([$id]);
        $existing = $byId->fetch();
        if ($existing) {
            $changed = false;
            if ($email !== null && $existing['email'] === null) {
                $byEmail->execute([$email]);
                if ($byEmail->fetchColumn() === false) {
                    $setEmail->execute([$email, $existing['id']]);
                    $changed = true;
                }
            }
            if ($group !== null && $group !== ($existing['group_name'] ?? null)) {
                $setGroup->execute([$group, $existing['id']]); // listing a group again moves the student to it
                $changed = true;
            }
            $result[$changed ? 'updated' : 'unchanged']++;
            continue;
        }
        if ($email !== null) {
            $byEmail->execute([$email]);
            if ($byEmail->fetchColumn() !== false) {
                $result['invalid'][] = $line . ' (that email is already on another student)';
                continue;
            }
        }
        $insert->execute([$id, $name, $email, $group, password_hash($id, PASSWORD_DEFAULT)]);
        $result['added']++;
    }
    return $result;
}

/**
 * The student a verified Google sign-in belongs to, found by the email on the class list (Students page).
 * Returns [student row, null, 200] or [null, error message, HTTP status].
 */
function student_from_claims(PDO $pdo, array $claims): array
{
    $email = strtolower(trim((string) ($claims['email'] ?? '')));
    if ($email === '') {
        return [null, 'Google did not share an email address.', 401];
    }
    $stmt = $pdo->prepare('SELECT * FROM students WHERE email = ?');
    $stmt->execute([$email]);
    $student = $stmt->fetch();
    if (!$student) {
        return [null, "Your Google account ($email) is not on the class list. Ask your teacher to add your Google email on the Students page, or log in with your student ID.", 403];
    }
    return [$student, null, 200];
}

/** Checks a Google ID token with Google, then finds the student. Returns [student row, null, 200] or [null, message, status]. */
function student_from_google(PDO $pdo, string $credential, string $area = 'student'): array
{
    require_once __DIR__ . '/google.php';
    if (GOOGLE_CLIENT_ID === '') {
        return [null, 'Google sign-in is not set up on this server. Log in with your student ID instead.', 503];
    }
    if (login_is_locked($pdo)) {
        login_log($pdo, $area, 'google', null, false, 'Blocked: too many failed attempts from this address');
        return [null, 'Too many failed attempts. Please wait 15 minutes and try again.', 429];
    }
    if (strlen($credential) > 4096 || !preg_match('/^[A-Za-z0-9_\-]+\.[A-Za-z0-9_\-]+\.[A-Za-z0-9_\-]+$/', $credential)) {
        return [null, 'Invalid sign-in.', 400];
    }
    try {
        $claims = google_verify_credential($credential);
    } catch (RuntimeException $e) {
        login_record_failure($pdo);
        login_log($pdo, $area, 'google', null, false, $e->getMessage());
        return [null, $e->getMessage(), 401];
    }
    $problem = google_check_claims($claims, GOOGLE_CLIENT_ID, time());
    if ($problem !== null) {
        login_record_failure($pdo);
        login_log($pdo, $area, 'google', (string) ($claims['email'] ?? ''), false, $problem);
        return [null, $problem, 401];
    }
    $result = student_from_claims($pdo, $claims);
    $email = strtolower(trim((string) ($claims['email'] ?? '')));
    if ($result[0] === null) {
        login_record_failure($pdo);
        login_log($pdo, $area, 'google', $email, false, 'Google email is not on the class list');
    } else {
        login_log($pdo, $area, 'google', $email . ' (' . $result[0]['student_id'] . ')', true);
    }
    return $result;
}
