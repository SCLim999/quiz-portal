<?php
declare(strict_types=1);

/** Returns an error message if the verified token is not acceptable for this site, otherwise null. */
function google_check_claims(array $claims, string $clientId, int $now): ?string
{
    if (($claims['aud'] ?? '') !== $clientId) {
        return 'This sign-in was not issued for this site.';
    }
    if (!in_array($claims['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true)) {
        return 'The sign-in did not come from Google.';
    }
    if ((int) ($claims['exp'] ?? 0) <= $now) {
        return 'The Google sign-in expired. Please try again.';
    }
    $verified = $claims['email_verified'] ?? false;
    if ($verified !== true && $verified !== 'true') {
        return 'Your Google email address is not verified.';
    }
    if (empty($claims['email']) || !is_string($claims['email'])) {
        return 'Google did not share an email address.';
    }
    return null;
}

/** Asks Google to validate the ID token (signature, expiry) and returns its claims. */
function google_verify_credential(string $credential): array
{
    $ch = curl_init('https://oauth2.googleapis.com/tokeninfo?id_token=' . rawurlencode($credential));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_USERAGENT => 'QuizPortal/1.0',
    ]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    if ($body === false) {
        throw new RuntimeException('Could not reach Google to verify the sign-in. Please try again.');
    }
    $claims = json_decode((string) $body, true);
    if ($code !== 200 || !is_array($claims)) {
        throw new RuntimeException('Google could not verify this sign-in.');
    }
    return $claims;
}
