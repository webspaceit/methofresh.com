<?php
require_once "E:/wamp64/www/methofresh.com/app/wsit_helpers.php";
echo "lookup 103.108.144.1 (BD): "; var_dump(checkout_city_lookup_ip("103.108.144.1"));
$_SERVER["REMOTE_ADDR"] = "103.108.144.1";
$_SERVER["HTTP_CF_IPCITY"] = "Dhaka";
echo "from IP+header: "; var_dump(checkout_city_from_ip());
