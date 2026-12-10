<?php
// Throwaway probe #5: is the failure caused by the throwaway fixture file?
$base = dirname(__DIR__);

spl_autoload_register(function (string $class) use ($base): void {
    if (str_starts_with($class, 'App\\')) {
        $f = $base . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($f)) {
            require_once $f;
        }
    }
});
function base_path(string $a = ''): string
{
    global $base;
    return $a === '' ? $base : $base . '/' . ltrim($a, '/');
}

use App\Services\Messaging\HttpTls;

$dir = $base . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'certs';
$path = $dir . DIRECTORY_SEPARATOR . 'cacert.pem';

@mkdir($dir, 0775, true);

// Case A: no file at all.
@unlink($path);
clearstatcache(true, $path);
echo 'A missing   -> ', var_export(HttpTls::caBundle(), true), "\n";

// Case B: marker fixture (what the test writes).
file_put_contents($path, "-----BEGIN CERTIFICATE-----\nBUNDLED\n-----END CERTIFICATE-----\n");
clearstatcache(true, $path);
echo 'B marker    -> ', var_export(HttpTls::caBundle(), true), ' is_file=', var_export(is_file($path), true), "\n";

// Case C: a real PEM copy.
copy($base . '/.opencode_tmp/mf_cacert_source.pem', $path);
clearstatcache(true, $path);
echo 'C real pem  -> ', var_export(HttpTls::caBundle(), true), ' is_file=', var_export(is_file($path), true), "\n";

// Case D: empty file.
file_put_contents($path, '');
clearstatcache(true, $path);
echo 'D empty     -> ', var_export(HttpTls::caBundle(), true), ' is_file=', var_export(is_file($path), true), "\n";

@unlink($path);
@rmdir($dir);
clearstatcache(true, $path);
echo 'E cleaned   -> ', var_export(HttpTls::caBundle(), true), "\n";
