<?php
require_once "E:/wamp64/www/methofresh.com/app/wsit_helpers.php";
echo "apcu_store: "; var_dump(function_exists("apcu_store"));
echo "cache path: "; var_dump(wsit_cache_path("k1"));
$dir = dirname(wsit_cache_path("k1"));
echo "dir: "; var_dump($dir);
var_dump(is_dir($dir));
$r = @mkdir($dir, 0775, true);
echo "mkdir: "; var_dump($r);
var_dump(is_dir($dir));
var_dump(is_writable($dir));
