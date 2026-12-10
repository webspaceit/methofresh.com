<?php
// Throwaway probe #6: mirror the test and dump what it compares.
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

$tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mf_ca_probe.pem';
file_put_contents($tmp, "x\n");
clearstatcache(true, $tmp);

putenv('MF_CA_BUNDLE=' . $tmp);
$r1 = HttpTls::caBundle();
echo "with env: ", var_export($r1, true), " === tmp ", var_export($r1 === $tmp, true), "\n";

putenv('MF_CA_BUNDLE');
echo "getenv after unset: ", var_export(getenv('MF_CA_BUNDLE'), true), "\n";
$r2 = HttpTls::caBundle();
echo "no env  : ", var_export($r2, true), "\n";

$bundledPath = base_path('storage/certs/cacert.pem');
echo "base_path: ", var_export(base_path(), true), "\n";
echo "bundled  : ", var_export($bundledPath, true), "\n";

@mkdir(dirname($bundledPath), 0775, true);
file_put_contents($bundledPath, "marker\n");
clearstatcache(true, $bundledPath);
echo "is_file  : ", var_export(is_file($bundledPath), true), "\n";
$r3 = HttpTls::caBundle();
echo "after   : ", var_export($r3, true), " == bundled ", var_export($r3 === $bundledPath, true), "\n";

@unlink($bundledPath);
@rmdir(dirname($bundledPath));
@unlink($tmp);
