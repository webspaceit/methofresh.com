<?php
// Throwaway host probe for the .opencode_tmp / storage folder behaviour.
$base = dirname(__DIR__);

$target = $base . DIRECTORY_SEPARATOR . '.opencode_tmp' . DIRECTORY_SEPARATOR . 'probe_created.txt';
file_put_contents($target, 'x');
clearstatcache(true, $target);
echo "tmp create+is_file: ", var_export(is_file($target), true), "\n";

$dir = $base . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'probe_dir';
mkdir($dir, 0775, true);
clearstatcache(true, $dir);
echo "storage mkdir exists: ", var_export(file_exists($dir), true), " isdir: ", var_export(is_dir($dir), true), "\n";
var_dump(scandir(dirname($dir)));

$pem = $base . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'probe.pem';
file_put_contents($pem, "pem\n");
clearstatcache(true, $pem);
echo "storage .pem is_file: ", var_export(is_file($pem), true), "\n";
echo "storage .pem realpath: ", var_export(realpath($pem), true), "\n";

@unlink($target);
@unlink($pem);
@rmdir($dir);
echo "php_ini_loaded: ", php_ini_loaded_file() ?: 'none', "\n";
echo "open_basedir: [", ini_get('open_basedir'), "]\n";
echo "cwd: ", getcwd(), "\n";
