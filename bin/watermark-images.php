<?php

declare(strict_types=1);

/**
 * Stamp the site logo onto product photos (see image_watermark_apply()).
 *
 *   php bin/watermark-images.php                 # product images from the DB
 *   php bin/watermark-images.php --all           # every photo under assets/img
 *   php bin/watermark-images.php --force         # restamp existing copies
 *   php bin/watermark-images.php --dry-run       # report only
 *   php bin/watermark-images.php assets/img/x.jpg ...   # just these files
 *
 * Originals are never touched: stamped copies go to the sibling `wm/` folder
 * and image_url() serves them automatically.
 */

require __DIR__ . '/../app/autoload.php';
require __DIR__ . '/../app/wsit_helpers.php';

use App\Core\wsit_App;
use App\Core\wsit_Database;

wsit_App::set('db', wsit_Database::connect(db_config()));

$args     = array_slice($argv, 1);
$flags    = array_values(array_filter($args, static fn($a) => str_starts_with($a, '--')));
$explicit = array_values(array_filter($args, static fn($a) => !str_starts_with($a, '--')));

$all   = in_array('--all', $flags, true);
$force = in_array('--force', $flags, true);
$dry   = in_array('--dry-run', $flags, true);

$logo = image_watermark_logo_file();
if ($logo === null) {
    fwrite(STDERR, "No logo found: set one in Dashboard → Settings → Logo, or drop a *logo*.png into assets/img/uploads/.\n");
    exit(1);
}
echo 'logo : ' . $logo . PHP_EOL;

/** @return list<string> */
function watermark_collect_paths(bool $all): array
{
    if ($all) {
        $root = public_path('assets/img');
        $out  = [];
        $it   = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $rel = str_replace('\\', '/', substr($file->getPathname(), strlen(public_path(''))));
            if (str_contains($rel, '/wm/') || str_contains($rel, 'payment-methods/') || str_contains($rel, 'brand/')) {
                continue;
            }
            if (in_array(strtolower($file->getExtension()), ['jpg', 'jpeg', 'png', 'webp'], true)) {
                $out[] = $rel;
            }
        }
        sort($out);
        return $out;
    }

    $db   = wsit_App::get('db');
    $rows = $db->fetchAll('SELECT `image` FROM ' . table('products') . " WHERE `image` IS NOT NULL AND `image` <> ''");
    $out  = [];
    foreach ($rows as $row) {
        $path = trim((string)($row['image'] ?? ''));
        if ($path === '' || preg_match('#^[a-z][a-z0-9+.-]*://#i', $path)) {
            continue;
        }
        $rel = str_starts_with($path, 'assets/') ? $path : 'assets/img/' . basename($path);
        // SVG placeholders and GIFs cannot be stamped — leave them out of the run.
        if (in_array(strtolower(pathinfo($rel, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $out[] = $rel;
        }
    }
    return array_values(array_unique($out));
}

$paths = $explicit !== [] ? $explicit : watermark_collect_paths($all);

$stamped = $skipped = $failed = 0;
foreach ($paths as $rel) {
    $rel    = ltrim(str_replace('\\', '/', $rel), '/');
    $target = image_watermark_relative($rel);
    $exists = is_file(public_path($target));

    if ($dry) {
        echo ($exists ? 'have  ' : 'stamp ') . $rel . PHP_EOL;
        continue;
    }

    if (image_watermark_apply($rel, $force)) {
        if ($exists && !$force) {
            $skipped++;
        } else {
            $stamped++;
        }
        echo 'ok    ' . $rel . ' → ' . $target . PHP_EOL;
    } else {
        $failed++;
        echo 'skip  ' . $rel . PHP_EOL;
    }
}

if (!$dry) {
    printf("\n%d stamped, %d already done, %d skipped/failed (of %d)\n", $stamped, $skipped, $failed, count($paths));
}

exit($failed > 0 ? 0 : 0);
