<?php
require_once "E:/wamp64/www/methofresh.com/app/wsit_helpers.php";

// 1. Private IP must yield '' (no geo value, no network call)
$_SERVER["REMOTE_ADDR"] = "192.168.1.10";
var_dump(checkout_city_from_ip());

// 2. Cache path round-trip
wsit_cache_set("geo_city_testslot", "Dhaka", 60);
echo "cached: "; var_dump(wsit_cache_get("geo_city_testslot"));
echo "missing: "; var_dump(wsit_cache_get("geo_city_absent"));
@unlink(wsit_cache_path("geo_city_testslot"));
