<?php
spl_autoload_register(function ($c) {
    $f = __DIR__ . '/../app/' . str_replace('\\', '/', substr($c, 4)) . '.php';
    if (is_file($f)) require_once $f;
});
function base_path(string $a = ''): string
{
    $r = dirname(__DIR__);
    return $a === '' ? $r : $r . '/' . $a;
}
$p = base_path('storage/certs/cacert.pem');
echo 'expected: ', var_export($p, true), PHP_EOL;
echo 'exists: ', var_export(is_file($p), true), PHP_EOL;
var_dump(App\Services\Messaging\HttpTls::caBundle(), $p, App\Services\Messaging\HttpTls::caBundle() === $p);
