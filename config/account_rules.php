<?php
// One set of account rules for sign-up, login and Account Settings.
require_once __DIR__ . '/db.php';

/** '' when the password is acceptable, else the message to show. */
function password_problem(string $password): string
{
    if (strlen($password) >= 8 && preg_match('/[A-Z]/', $password) && preg_match('/\d/', $password) && preg_match('/[^A-Za-z0-9]/', $password)) return '';
    return 'Use at least 8 characters with an uppercase letter, a number and a special character.';
}

/** Names: letters in any language, spaces, dots, apostrophes and hyphens. */
function name_problem(string $name): string
{
    return preg_match('/^(?=.*\p{L})[\p{L}\p{M} .\'’-]{2,100}$/Du', $name) ? '' : 'Enter a real name: letters only, 2 to 100 characters.';
}

/** Strict email check. Returns '' when fine, or the message to show. */
function email_problem(string $email): string {
    if (!preg_match('/^[A-Za-z0-9._%+\-]+@([A-Za-z0-9\-]+\.)+[A-Za-z]{2,24}$/D', $email) || str_contains($email, '..') || !filter_var($email, FILTER_VALIDATE_EMAIL)) return 'Enter a valid email address, like name@gmail.com.';
    $local = substr($email, 0, strrpos($email, '@')); $domain = strtolower(substr(strrchr($email, '@'), 1));
    if ($local[0] === '.' || substr($local, -1) === '.') return 'Enter a valid email address, like name@gmail.com.';
    foreach (['gmail.com', 'yahoo.com', 'hotmail.com', 'outlook.com', 'icloud.com', 'live.com'] as $known) {
        if ($domain !== $known && !in_array($domain, ['mail.com', 'ymail.com'], true) && levenshtein($domain, $known) <= 2) return "Did you mean $local@$known? \"$domain\" is not a real email provider.";
    }
    // The domain must really be able to receive mail (skipped when this computer has no internet).
    if (@checkdnsrr('gmail.com', 'MX') && !@checkdnsrr($domain, 'MX') && !@checkdnsrr($domain, 'A')) return "\"$domain\" is not a real email domain.";
    return '';
}
/* Five wrong passwords lock that key for 15 minutes. Counted in the database, not the session,
   so clearing cookies or switching browsers does not reset it. */
function password_tries(string $key): array
{
    $t = json_decode((string) db_val('SELECT setting_value FROM app_settings WHERE setting_key=?', ["pwfail_" . sha1($key)]), true) ?: ['n' => 0, 'at' => 0];
    return time() - $t['at'] > 900 ? ['n' => 0, 'at' => 0] : $t;
}
/* Sign-in: 5 wrong tries from one address lock that address only; 30 from anywhere lock the account. */
function login_locked(string $account): bool
{
    return password_locked("$account|" . ($_SERVER['REMOTE_ADDR'] ?? '')) || password_tries($account)['n'] >= 30;
}
function login_failed(string $account): void { password_failed("$account|" . ($_SERVER['REMOTE_ADDR'] ?? '')); password_failed($account); }
function login_passed(string $account): void { password_passed("$account|" . ($_SERVER['REMOTE_ADDR'] ?? '')); password_passed($account); }
function password_locked(string $key): bool { return password_tries($key)['n'] >= 5; }
function password_failed(string $key): void
{
    db_exec('INSERT INTO app_settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)',
        ["pwfail_" . sha1($key), json_encode(['n' => password_tries($key)['n'] + 1, 'at' => time()])]);
}
function password_passed(string $key): void { db_exec('DELETE FROM app_settings WHERE setting_key=?', ["pwfail_" . sha1($key)]); }

/** True for 10 minutes after the signed-in user confirmed with Google. */
function google_verified(int $userId): bool
{
    $v = $_SESSION['google_verified'] ?? null;
    return $v && $v['user'] === $userId && time() - $v['at'] < 600;
}

const PAILA_LOCKED = 'Too many wrong passwords. Wait 15 minutes and try again.';
