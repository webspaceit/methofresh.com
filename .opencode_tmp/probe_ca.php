<?php
// Throwaway host probe #2: what does caBundle() actually see?
$base = dirname(__DIR__);
$bundled = $base . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'certs' . DIRECTORY_SEPARATOR . 'cacert.pem';

echo "bundled path: $bundled\n";
echo "before is_file: ", var_export(is_file($bundled), true), "\n";

@mkdir(dirname($bundled), 0775, true);
file_put_contents($bundled, "fixture\n");
clearstatcache(true, $bundled);
echo "after is_file: ", var_export(is_file($bundled), true), "\n";
echo "realpath: ", var_export(realpath($bundled), true), "\n";

foreach (['MF_CA_BUNDLE', 'CURL_CA_BUNDLE'] as $e) {
    echo $e, ' = ', var_export(getenv($e), true), "\n";
}
echo 'openssl.cafile = ', var_export(ini_get('openssl.cafile'), true), "\n";
echo 'curl.cainfo    = ', var_export(ini_get('curl.cainfo'), true), "\n";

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
echo 'caBundle() = ', var_export(App\Services\Messaging\HttpTls::caBundle(), true), "\n";
echo 'caBundle() === bundled: ', var_export(App\Services\Messaging\HttpTls::caBundle() === $bundled, true), "\n";

@unlink($bundled);
@rmdir(dirname($bundled));
