<?php
// Run on a TEST copy only: php tests/session_isolation_test.php http://localhost/PailaTest
// One cookie jar = one browser with two tabs.
if (PHP_SAPI !== 'cli' || empty($argv[1])) exit("usage: php session_isolation_test.php BASE_URL\n");
$base = rtrim($argv[1], '/'); $jar = []; $failed = 0;
function ask(string $q): string { echo "$q: "; return trim((string) fgets(STDIN)); }
function req(string $path, ?array $post = null): array {
    global $base, $jar;
    $head = 'Cookie: ' . http_build_query($jar, '', '; ') . "\r\n";
    if ($post !== null) $head .= "Content-Type: application/x-www-form-urlencoded\r\n";
    $body = file_get_contents("$base/$path", false, stream_context_create(['http' => [
        'method' => $post === null ? 'GET' : 'POST', 'header' => $head, 'content' => http_build_query($post ?? []),
        'follow_location' => 0, 'ignore_errors' => true]]));
    $status = (int) explode(' ', $http_response_header[0])[1]; $to = '';
    foreach ($http_response_header as $h) {
        if (preg_match('/^Set-Cookie:\s*([^=]+)=([^;]*)/i', $h, $m)) {
            if ($m[2] === '' || $m[2] === 'deleted') unset($jar[$m[1]]); else $jar[$m[1]] = urldecode($m[2]);
        }
        if (stripos($h, 'Location:') === 0) $to = trim(substr($h, 9));
    }
    return [$status, $to, (string) $body];
}
function check(string $name, bool $ok): void { global $failed; $failed += !$ok; echo ($ok ? 'PASS ' : 'FAIL ') . "$name\n"; }
$a = ['identifier' => ask('Test admin email'), 'password' => ask('Test admin password')];
$c = ['identifier' => ask('Test customer email'), 'password' => ask('Test customer password')];
$rd = ['identifier' => ask('Test rider email'), 'password' => ask('Test rider password')];
$adminIn = fn() => req('admin/index.php')[0] === 200;
$custIn = fn() => (json_decode(req('auth/check-session.php')[2], true)['email'] ?? '') === $c['identifier'];

check('admin signs in', str_contains(req('auth/admin-login.php', $a)[1], 'admin/index.php'));
$r = req('auth/login.php', $c); check('customer signs in', $r[1] !== '' && !str_contains($r[1], 'error='));
check('both signed in together', $adminIn() && $custIn());
check('two different session cookies', isset($jar['paila_admin'], $jar['paila_sess']) && $jar['paila_admin'] !== $jar['paila_sess']);
check('admin refused at customer login', str_contains(req('auth/login.php', $a)[1], 'error='));
check('customer refused at admin login', str_contains(req('auth/admin-login.php', $c)[1], 'error='));
check('admin POST without CSRF token is refused', req('admin/orders.php', ['action' => 'status'])[0] === 403);
check('rider refused at customer login', str_contains(req('auth/login.php', $rd)[1], 'error=') && !isset($jar['paila_rider']));
check('customer refused at rider login', str_contains(req('auth/login.php', $c + ['from' => 'rider'])[1], 'error='));
$r = req('auth/login.php', $rd + ['from' => 'rider']); check('rider signs in on rider page, own cookie', !str_contains($r[1], 'error=') && isset($jar['paila_rider']) && $jar['paila_rider'] !== $jar['paila_sess']);
check('rider cookie does not open customer area', $custIn());
req('auth/logout.php'); check('customer logout keeps admin', !$custIn() && $adminIn());
req('auth/login.php', $c); req('admin/logout.php'); check('admin logout keeps customer', !$adminIn() && $custIn());
echo $failed ? "$failed check(s) FAILED\n" : "All checks passed\n"; exit($failed ? 1 : 0);
