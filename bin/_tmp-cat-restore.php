<?php

declare(strict_types=1);

require __DIR__ . '/../app/autoload.php';
require __DIR__ . '/../app/wsit_helpers.php';

use App\Core\wsit_App;
use App\Core\wsit_Database;

wsit_App::set('db', wsit_Database::connect(db_config()));
$db = wsit_App::get('db');

$stmt = $db->pdo()->prepare('UPDATE ' . table('categories') . ' SET `image` = ? WHERE `id` = ?');
$stmt->execute(['gur.svg', 1]);
echo 'restored rows: ' . $stmt->rowCount() . PHP_EOL;

foreach ($db->fetchAll('SELECT id, slug, image FROM ' . table('categories') . ' ORDER BY id') as $r) {
    printf("#%-3s %-14s image=%s\n", $r['id'], $r['slug'], var_export($r['image'], true));
}
