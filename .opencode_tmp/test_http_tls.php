<?php
// Scoped checks for App\Services\Messaging\HttpTls.
// Run from the project root: php .opencode_tmp/test_http_tls.php
// Precondition: storage/certs/cacert.pem is installed in the project.

$rootReal = realpath(__DIR__ . '/..');

spl_autoload_register(function (string $class) use ($rootReal): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $file = $rootReal . '/app/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

if (!function_exists('base_path')) {
    function base_path(string $append = ''): string
    {
        global $rootReal;
        return $append === '' ? $rootReal : $rootReal . '/' . ltrim($append, '/');
    }
}

use App\Services\Messaging\HttpTls;

$fail = 0;
function check(string $name, bool $cond, string $detail = ''): void
{
    global $fail;
    echo ($cond ? 'PASS ' : 'FAIL ') . $name . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL;
    if (!$cond) {
        $fail++;
    }
}

// Normalise separators so a Windows backslash path compares equal to the
// forward-slash path the caller may have built.
function fsEq(?string $a, ?string $b): bool
{
    if ($a === null || $b === null) {
        return $a === $b;
    }
    $norm = static fn (string $p): string => str_replace('\\', '/', $p);
    return $norm($a) === $norm($b);
}

// --- 0. precondition: the shipped bundle exists ------------------------------
$bundledPath = base_path('storage/certs/cacert.pem');
check('storage/certs/cacert.pem is installed', is_file($bundledPath), (string)realpath($bundledPath));

// --- 1. env override wins ---------------------------------------------------
$tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mf_ca_' . bin2hex(random_bytes(4)) . '.pem';
file_put_contents($tmp, "-----BEGIN CERTIFICATE-----\nTEST\n-----END CERTIFICATE-----\n");
clearstatcache(true, $tmp);
putenv('MF_CA_BUNDLE=' . $tmp);
check('env MF_CA_BUNDLE wins over bundled file', fsEq(HttpTls::caBundle(), $tmp), (string)HttpTls::caBundle());

// invalid env path is skipped, bundled file is used again
putenv('MF_CA_BUNDLE=' . $tmp . '.missing');
check('invalid env path is ignored', fsEq(HttpTls::caBundle(), $bundledPath), (string)HttpTls::caBundle());
putenv('MF_CA_BUNDLE');
clearstatcache();

// --- 2. bundled fallback when php.ini is empty ------------------------------
if ((string)ini_get('openssl.cafile') === '' && (string)ini_get('curl.cainfo') === '') {
    check('bundled bundle is used when php.ini is empty', fsEq(HttpTls::caBundle(), $bundledPath), (string)HttpTls::caBundle());
} else {
    echo "SKIP bundled fallback (php.ini already sets a CA file)\n";
}

// --- 3. apply() keeps verification on and pins CAFILE -----------------------
$opts = HttpTls::apply([CURLOPT_TIMEOUT => 7]);
check('SSL_VERIFYPEER stays true', ($opts[CURLOPT_SSL_VERIFYPEER] ?? null) === true);
check('SSL_VERIFYHOST stays 2', ($opts[CURLOPT_SSL_VERIFYHOST] ?? null) === 2);
check('CAINFO points at a readable file', isset($opts[CURLOPT_CAINFO]) && is_file($opts[CURLOPT_CAINFO]), (string)($opts[CURLOPT_CAINFO] ?? ''));
check('existing options preserved', ($opts[CURLOPT_TIMEOUT] ?? null) === 7);
check('apply() is idempotent', HttpTls::apply($opts) === $opts);

// --- 4. describeFailure -----------------------------------------------------
check(
    'issuer error explained',
    str_starts_with(HttpTls::describeFailure('SSL certificate problem: unable to get local issuer certificate'), 'TLS trust store missing')
);
check('empty error -> network error', HttpTls::describeFailure('') === 'network error');
check('generic error passes through', HttpTls::describeFailure('Connection timed out') === 'Connection timed out');

// --- 5. real TLS handshake against Graph API --------------------------------
$ch = curl_init('https://graph.facebook.com/v21.0/me');
curl_setopt_array($ch, HttpTls::apply([
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 8,
    CURLOPT_TIMEOUT        => 15,
]));
$body  = curl_exec($ch);
$code  = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err   = curl_error($ch);
check('TLS handshake with graph.facebook.com succeeds', $err === '' && $code > 0, $err !== '' ? $err : 'HTTP ' . $code);
check('Meta answers with a Graph API JSON error (expected without token)', is_array(json_decode((string)$body, true)), substr((string)$body, 0, 80));

if (!$err) {
    $ch2 = curl_init('https://example.com');
    curl_setopt_array($ch2, HttpTls::apply([CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15]));
    curl_exec($ch2);
    check('no certificate failure redirects (example.com)', curl_error($ch2) === '', curl_error($ch2));
}

@unlink($tmp);

echo $fail === 0 ? "ALL PASS\n" : "{$fail} FAILED\n";
exit($fail === 0 ? 0 : 1);
