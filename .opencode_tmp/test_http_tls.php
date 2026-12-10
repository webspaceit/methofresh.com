<?php
// Scoped test for App\Services\Messaging\HttpTls (no framework bootstrap needed).
// Run from the project root: php .opencode_tmp/test_http_tls.php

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

// --- 1. env override wins ---------------------------------------------------
$tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mf_ca_' . bin2hex(random_bytes(4)) . '.pem';
file_put_contents($tmp, "-----BEGIN CERTIFICATE-----\nTEST\n-----END CERTIFICATE-----\n");
clearstatcache(true, $tmp);
putenv('MF_CA_BUNDLE=' . $tmp);
check('env MF_CA_BUNDLE is used', HttpTls::caBundle() === $tmp, (string)HttpTls::caBundle());
putenv('MF_CA_BUNDLE');
putenv('CURL_CA_BUNDLE');
clearstatcache();

// --- 2. bundled fallback ----------------------------------------------------
$bundledPath = base_path('storage/certs/cacert.pem');
$hadBundledFile = file_exists($bundledPath) || is_link($bundledPath);
if (!$hadBundledFile) {
    // Throwaway fixture for this run only — removed again in section 5.
    @mkdir(dirname($bundledPath), 0775, true);
    file_put_contents($bundledPath, "-----BEGIN CERTIFICATE-----\nBUNDLED\n-----END CERTIFICATE-----\n");
    clearstatcache(true, $bundledPath);
}
check('bundled storage/certs/cacert.pem is used when php.ini is empty', HttpTls::caBundle() === $bundledPath, (string)HttpTls::caBundle());

// --- 3. apply() keeps verification on and pins CAFILE -----------------------
$opts = HttpTls::apply([CURLOPT_TIMEOUT => 7]);
check('SSL_VERIFYPEER stays true', ($opts[CURLOPT_SSL_VERIFYPEER] ?? null) === true);
check('SSL_VERIFYHOST stays 2', ($opts[CURLOPT_SSL_VERIFYHOST] ?? null) === 2);
check('CAINFO points at a readable file', isset($opts[CURLOPT_CAINFO]) && is_file($opts[CURLOPT_CAINFO]), (string)($opts[CURLOPT_CAINFO] ?? ''));
check('existing options preserved', ($opts[CURLOPT_TIMEOUT] ?? null) === 7);

// --- 4. describeFailure -----------------------------------------------------
check(
    'issuer error explained',
    str_starts_with(HttpTls::describeFailure('SSL certificate problem: unable to get local issuer certificate'), 'TLS trust store missing')
);
check('empty error -> network error', HttpTls::describeFailure('') === 'network error');
check('generic error passes through', HttpTls::describeFailure('Connection timed out') === 'Connection timed out');

// --- 5. no bundle means no CAINFO but verification still on ------------------
@rename($bundledPath, $bundledPath . '.moved');
clearstatcache();
$optsNoCa = HttpTls::apply([]);
if (!$hadBundledFile) {
    // It was created by this test and must not linger.
    @unlink($bundledPath . '.moved');
    @rmdir(dirname($bundledPath));
} else {
    @rename($bundledPath . '.moved', $bundledPath);
    clearstatcache();
}
check('missing bundle -> no CAINFO', !isset($optsNoCa[CURLOPT_CAINFO]));
check('missing bundle still verifies', ($optsNoCa[CURLOPT_SSL_VERIFYPEER] ?? null) === true);

// --- cleanup ----------------------------------------------------------------
@unlink($tmp);

echo $fail === 0 ? "ALL PASS\n" : "{$fail} FAILED\n";
exit($fail === 0 ? 0 : 1);
