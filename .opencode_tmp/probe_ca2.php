<?php
// Throwaway probe #3: replay the failing assertion step by step.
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

$tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mf_ca_probe.pem';
file_put_contents($tmp, "x\n");
putenv('MF_CA_BUNDLE=' . $tmp);
echo "1 env   -> ", var_export(HttpTls::caBundle(), true), "\n";
putenv('MF_CA_BUNDLE');
echo "2 unset -> ", var_export(HttpTls::caBundle(), true), "\n";

// Would the framework's real base_path() differ from this stub?
echo "stub base_path('storage') = ", base_path('storage'), "\n";

$bundled = base_path('storage/certs/cacert.pem');
echo "before create is_file: ", var_export(is_file($bundled), true), "\n";
@mkdir(dirname($bundled), 0775, true);
file_put_contents($bundled, "fixture\n");
clearstatcache(true, $bundled);
echo "after create is_file: ", var_export(is_file($bundled), true), "\n";
echo "3 caBundle() -> ", var_export(HttpTls::caBundle(), true), "\n";
echo "  === bundled: ", var_export(HttpTls::caBundle() === $bundled, true), "\n";

@unlink($bundled);
@rmdir(dirname($bundled));
@unlink($tmp);
