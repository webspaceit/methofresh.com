<?php

use App\Core\wsit_App;
use App\Core\wsit_Database;

// ---------------------------------------------------------------------------
// Application container
// ---------------------------------------------------------------------------

function app(): wsit_App
{
    static $app;
    if ($app === null) {
        $app = new wsit_App();
    }
    return $app;
}

function app_name(): string
{
    return (string) config('app.name');
}

function app_debug(): bool
{
    return (bool) config('app.debug', false);
}

/**
 * Read one value from the project's .env file, falling back to the process
 * environment.
 *
 * The .env file is untracked and per-machine: it is where a checkout's database
 * credentials live, so local development and the live server run the same code
 * without editing (or committing) PHP config. Parsing is deliberately small —
 * KEY=VALUE lines, # comments, one optional layer of matching quotes — because
 * nothing else is needed and the project ships no dependency for it.
 */
function env_value(string $key, string|null $default = null): string|null
{
    static $loaded = null;
    if ($loaded === null) {
        $loaded = [];
        $file = dirname(__DIR__) . '/.env';
        if (is_readable($file)) {
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                    continue;
                }
                [$name, $value] = explode('=', $line, 2);
                $name = trim($name);
                $value = trim($value);
                $length = strlen($value);
                if ($length >= 2
                    && ($value[0] === '"' || $value[0] === "'")
                    && $value[$length - 1] === $value[0]) {
                    $value = substr($value, 1, -1);
                }
                $loaded[$name] = $value;
            }
        }
    }
    // A real environment variable wins over the file, so a one-off override
    // (MF_DB_NAME=... php script.php) behaves as expected.
    $value = getenv($key);
    if ($value !== false && $value !== '') {
        return $value;
    }
    if (array_key_exists($key, $loaded)) {
        return $loaded[$key];
    }
    if (isset($_ENV[$key]) && is_scalar($_ENV[$key])) {
        return (string) $_ENV[$key];
    }
    return $default;
}

function app_config(): array
{
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }
    // Base config is developer-local and gitignored; fall back to the tracked
    // sample so a bare hosting upload (repo + production override) can boot.
    $base   = dirname(__DIR__) . '/app/config/wsit_config.php';
    $sample = dirname(__DIR__) . '/app/config/wsit_config.sample.php';
    if (file_exists($base)) {
        $cfg = require $base;
    } elseif (file_exists($sample)) {
        $cfg = require $sample;
    } else {
        $cfg = [];
    }
    // Load production overrides only in production env (never commit these files).
    // Also self-activates on any HTTPS request: a live server is always https,
    // so the production config can never be silently skipped after upload.
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $override = dirname(__DIR__) . '/app/config/wsit_config.production.php';
    if (($cfg['app']['env'] ?? '') === 'production' || ($isHttps && file_exists($override))) {
        if (file_exists($override)) {
            $prod = require $override;
            $cfg = array_replace_recursive($cfg, $prod);
        }
    }
    // Database credentials come from .env when it defines them, so each machine
    // keeps its own in an untracked file instead of in committed PHP config.
    // An absent or empty variable leaves the file-based value in place.
    $dbEnvKeys = [
        'driver'   => 'MF_DB_DRIVER',
        'host'     => 'MF_DB_HOST',
        'port'     => 'MF_DB_PORT',
        'name'     => 'MF_DB_NAME',
        'username' => 'MF_DB_USER',
        'password' => 'MF_DB_PASS',
        'charset'  => 'MF_DB_CHARSET',
        'prefix'   => 'MF_DB_PREFIX',
    ];
    foreach ($dbEnvKeys as $dbKey => $envKey) {
        $value = env_value($envKey);
        if ($value === null || $value === '') {
            continue;
        }
        $cfg['database'][$dbKey] = $dbKey === 'port' ? (int) $value : $value;
    }
    return $cfg;
}

function config(string|null $key = null, mixed $default = null): mixed
{
    $config = app_config();
    if ($key === null) {
        return $config;
    }
    foreach (explode('.', $key) as $segment) {
        if (!is_array($config) || !array_key_exists($segment, $config)) {
            return $default;
        }
        $config = $config[$segment];
    }
    return $config;
}

function db_config(): array
{
    return config('database');
}

/**
 * Prefix a bare table name with the configured DB table prefix (once).
 * e.g. table('products') => 'wsit_products'
 */
function table(string $name): string
{
    static $prefix = null;
    if ($prefix === null) {
        $prefix = (string) config('database.prefix', '');
    }
    if ($prefix !== '' && !str_starts_with($name, $prefix)) {
        return $prefix . $name;
    }
    return $name;
}

// ---------------------------------------------------------------------------
// Paths
// ---------------------------------------------------------------------------

function base_path(string $append = ''): string
{
    return dirname(__DIR__) . ($append !== '' ? DIRECTORY_SEPARATOR . ltrim($append, '/\\') : '');
}

function views_path(string $append = ''): string
{
    return base_path('app/Views') . ($append !== '' ? DIRECTORY_SEPARATOR . ltrim($append, '/\\') : '');
}

function base_url_path(): string
{
    if (PHP_SAPI === 'cli') {
        return '';
    }

    // On a proper vhost (e.g. methofresh.com pointing to /public),
    // SCRIPT_NAME is /public/wsit_index.php → dirname = /public which is wrong.
    // Use the config base_url to derive the correct sub-path instead.
    $configUrl = (string) config('app.base_url', '');
    if ($configUrl !== '') {
        $parsed = parse_url($configUrl);
        $configHost = ($parsed['host'] ?? '');
        $serverHost = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '';
        // Strip port from server host for comparison
        $serverHost = explode(':', $serverHost)[0];
        // If config host matches current host, use the config path as base
        if ($configHost !== '' && ($configHost === $serverHost || $serverHost === 'localhost')) {
            $path = rtrim($parsed['path'] ?? '', '/');
            // Remove /public suffix — the vhost document root points there
            if (str_ends_with($path, '/public')) {
                $path = substr($path, 0, -7);
            }
            return $path;
        }
        // Production: different host (e.g. methofresh.com) — base path is root
        if ($configHost !== '' && $configHost !== $serverHost) {
            return '';
        }
    }

    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
    // Remove /public suffix when running from a vhost pointing at /public
    if (str_ends_with($scriptDir, '/public')) {
        $scriptDir = substr($scriptDir, 0, -7);
    }
    return rtrim($scriptDir, '/');
}

function public_url(string $path = ''): string
{
    $base = rtrim(base_url_path(), '/');
    return $base . '/' . ltrim($path, '/');
}

function public_path(string $path = ''): string
{
    return base_path('public') . DIRECTORY_SEPARATOR . ltrim($path, '/\\');
}

/**
 * Base-aware URL for a bundled asset under public/assets/ (e.g. 'css/app.css'),
 * with a cache-busting query string derived from the file's mtime.
 *
 * Bundled assets are served with a long, immutable Cache-Control (see the root
 * .htaccess), so the ?v=... token is what makes a fresh deploy show up
 * immediately instead of being served from a stale browser/edge cache.
 */
function asset_url(string $path): string
{
    $rel  = 'assets/' . ltrim($path, '/');
    $url  = public_url($rel);
    $file = public_path($rel);
    if (is_file($file)) {
        $url .= '?v=' . filemtime($file);
    }
    return $url;
}

function image_url(?string $path, string $fallbackText = '', int $size = 400): string
{
    $path = trim((string)$path);
    if ($path === '') {
        $letter = $fallbackText !== '' ? mb_substr($fallbackText, 0, 1) : '?';
        return 'https://placehold.co/' . $size . 'x' . $size . '/16a34a/ffffff?text=' . rawurlencode($letter);
    }
    if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $path) || str_starts_with($path, 'data:')) {
        return $path;
    }
    if (!str_starts_with($path, 'assets/')) {
        $path = 'assets/img/' . basename($path);
    }

    // Serve the watermarked copy when one exists (see image_watermark_apply()).
    // If it does not exist yet, create it on the spot — shared hosting has no
    // shell and the shop owner should not have to press a button for every new
    // photo. A couple of stamps per request keeps the first paint fast; the
    // rest follow on the next page views.
    if (str_starts_with($path, 'assets/img/') && !str_contains($path, '/wm/')) {
        $wm = image_watermark_relative($path);
        if (!is_file(public_path($wm))) {
            image_watermark_lazy($path);
        }
        if (is_file(public_path($wm))) {
            return public_url($wm);
        }
    }

    return public_url($path);
}

/**
 * Product-photo watermarking.
 *
 * Uploaded product photos are a shop's most copied asset, so every product
 * image gets a semi-transparent copy of the brand mark in the middle of the
 * photo. The artwork is assets/img/brand/watermark-logo.png (see
 * image_watermark_logo_file()); swapping that one file re-brands every future
 * stamp. The original file is never modified: the stamped copy is written to
 * a sibling `wm/` folder (`assets/img/wm/prod_123.jpg`) and image_url() serves
 * that copy whenever it exists. That keeps the pipeline re-runnable (`--force`),
 * lets the watermark change later without touching originals, and means a
 * failed stamp can never destroy a customer's photo.
 *
 * CLI: php bin/watermark-images.php [--all] [--force] [--dry-run]
 */

/**
 * Absolute path of the artwork used for stamping (null = no watermark).
 *
 * Resolution order: explicit `watermark_image` setting → the artwork bundled at
 * assets/img/brand/watermark-logo.png → the site logo → the newest uploaded
 * *logo* file. The bundled mark wins over site_logo on purpose: the header logo
 * and the photo stamp can be changed independently.
 */
function image_watermark_logo_file(): ?string
{
    $setting = trim((string)site_setting('watermark_image', ''));
    if ($setting !== '') {
        $abs = str_starts_with($setting, 'assets/')
            ? public_path($setting)
            : public_path('assets/img/' . basename($setting));
        if (is_file($abs)) {
            return $abs;
        }
    }

    foreach (['png', 'webp', 'jpg', 'jpeg'] as $ext) {
        $abs = public_path('assets/img/brand/watermark-logo.' . $ext);
        if (is_file($abs)) {
            return $abs;
        }
    }

    $logo = trim((string)site_setting('site_logo', ''));
    if ($logo !== '') {
        $abs = str_starts_with($logo, 'assets/')
            ? public_path($logo)
            : public_path('assets/img/' . basename($logo));
        if (is_file($abs)) {
            return $abs;
        }
    }

    $candidates = glob(public_path('assets/img/uploads/*logo*.{png,webp,jpg,jpeg}'), GLOB_BRACE) ?: [];
    if ($candidates === []) {
        return null;
    }
    usort($candidates, static fn($a, $b) => filemtime($b) <=> filemtime($a));
    return $candidates[0];
}

/** Relative paths of every product photo that can be stamped (URLs, SVGs and GIFs skipped). */
function product_image_paths(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $db = wsit_App::get('db');
    if ($db === null) {
        return [];
    }

    $rows = $db->fetchAll('SELECT `image` FROM ' . table('products') . " WHERE `image` IS NOT NULL AND `image` <> ''");
    $out  = [];
    foreach ($rows as $row) {
        $path = trim((string)($row['image'] ?? ''));
        if ($path === '' || preg_match('#^[a-z][a-z0-9+.-]*://#i', $path)) {
            continue;
        }
        $rel = str_starts_with($path, 'assets/') ? $path : 'assets/img/' . basename($path);
        if (!in_array(strtolower(pathinfo($rel, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true)) {
            continue;
        }
        $out[strtolower($rel)] = $rel;
    }

    $cache = array_values($out);
    return $cache;
}

/**
 * Create the stamped copy during a normal page view.
 *
 * Only product photos qualify (so banners and brand art are left alone), at
 * most two per request so an uncached page cannot stall, and each file is tried
 * once per request. Failed attempts simply retry on the next view.
 */
function image_watermark_lazy(string $relPath): void
{
    static $budget = 2;
    static $tried = [];

    if ($budget <= 0 || isset($tried[$relPath])) {
        return;
    }
    $tried[$relPath] = true;

    // Category images are stamped too: the dashboard shows them at 80px and the
    // storefront at ~400px, and a copied category photo is just as exposed.
    if (!in_array($relPath, watermarkable_image_paths(), true)) {
        return;
    }

    $budget--;
    image_watermark_apply($relPath);
}

/** Relative paths of category images that can be stamped (SVG and GIF are skipped). */
function category_image_paths(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $db = wsit_App::get('db');
    if ($db === null) {
        return [];
    }

    $out = [];
    try {
        $rows = $db->fetchAll('SELECT `image` FROM ' . table('categories') . " WHERE `image` IS NOT NULL AND `image` <> ''");
    } catch (\Throwable $e) {
        return $cache = [];
    }
    foreach ($rows as $row) {
        $path = trim((string)($row['image'] ?? ''));
        if ($path === '' || preg_match('#^[a-z][a-z0-9+.-]*://#i', $path)) {
            continue;
        }
        $rel = str_starts_with($path, 'assets/') ? $path : 'assets/img/' . basename($path);
        if (!in_array(strtolower(pathinfo($rel, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true)) {
            continue;
        }
        $out[strtolower($rel)] = $rel;
    }

    $cache = array_values($out);
    return $cache;
}

/** Every photo the watermarker may stamp: product photos plus category images. */
function watermarkable_image_paths(): array
{
    return array_values(array_unique(array_merge(product_image_paths(), category_image_paths())));
}

/**
 * Photos that still need a stamped copy ($limit = 0 → all of them).
 * Used by the dashboard batch button and by bin/watermark-images.php.
 */
function image_watermark_pending(int $limit = 0): array
{
    $pending = [];
    foreach (watermarkable_image_paths() as $rel) {
        $src = public_path($rel);
        if (!is_file($src)) {
            continue;
        }
        // The style version is part of the path, so a new look simply means a
        // new destination: old copies can never be mistaken for current ones.
        $dst = public_path(image_watermark_relative($rel));
        if (is_file($dst) && filemtime($dst) >= filemtime($src)) {
            continue;
        }
        $pending[] = $rel;
        if ($limit > 0 && count($pending) >= $limit) {
            break;
        }
    }

    return $pending;
}

/**
 * Style version of the mark. Bump it whenever the watermark's look or position
 * changes: the stamped copies live in a `wm/v<version>/` folder, so bumping the
 * number makes every photo pending again, gives the new files new URLs (browser
 * and Pagespeed caches cannot serve the old corner mark), and needs no cleanup
 * of the previous folder.
 */
function image_watermark_style_version(): int
{
    return 5;
}

/** Where the stamped copy of a relative image path lives ('assets/img/x.jpg' → 'assets/img/wm/v3/x.jpg'). */
function image_watermark_relative(string $relPath): string
{
    $relPath = ltrim(str_replace('\\', '/', $relPath), '/');
    $dir = dirname($relPath);
    return ($dir === '.' || $dir === '' ? '' : $dir . '/') . 'wm/v' . image_watermark_style_version() . '/' . basename($relPath);
}

/** Composite $logo onto $dst at ($dx,$dy), scaled to $w×$h, at $opacity (0-1). */
function image_watermark_stamp($dst, $logo, int $dx, int $dy, int $w, int $h, float $opacity): void
{
    if ($w < 1 || $h < 1) {
        return;
    }

    $layer = imagecreatetruecolor($w, $h);
    imagesavealpha($layer, true);
    imagealphablending($layer, false);
    imagefilledrectangle($layer, 0, 0, $w, $h, imagecolorallocatealpha($layer, 0, 0, 0, 127));
    imagealphablending($layer, true);
    imagecopyresampled($layer, $logo, 0, 0, 0, 0, $w, $h, imagesx($logo), imagesy($logo));

    // GD has no per-image opacity, so scale the alpha channel of every pixel.
    // The logo is small (~300px wide), so this loop is cheap.
    imagealphablending($layer, false);
    for ($x = 0; $x < $w; $x++) {
        for ($y = 0; $y < $h; $y++) {
            $rgba = imagecolorat($layer, $x, $y);
            $alpha = ($rgba >> 24) & 0x7F;
            $alpha = 127 - (int)round((127 - $alpha) * $opacity);
            imagesetpixel($layer, $x, $y, ($alpha << 24) | ($rgba & 0xFFFFFF));
        }
    }

    imagealphablending($dst, true);
    imagecopy($dst, $layer, $dx, $dy, 0, 0, $w, $h);
}

/**
 * Stamp the logo onto a relative image path. Returns true when a stamped copy
 * exists afterwards (freshly written or already up to date).
 */
function image_watermark_apply(string $relPath, bool $force = false): bool
{
    $relPath = ltrim(str_replace('\\', '/', $relPath), '/');
    if ($relPath === '' || !str_starts_with($relPath, 'assets/img/') || str_contains($relPath, '/wm/')) {
        return false;
    }

    $srcAbs = public_path($relPath);
    if (!is_file($srcAbs)) {
        return false;
    }
    $ext = strtolower(pathinfo($srcAbs, PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        return false;
    }
    // Never stamp the brand logo, favicons or payment-provider marks.
    if (stripos(basename($srcAbs), 'logo') !== false || str_contains($relPath, 'payment-methods/')) {
        return false;
    }

    $logoAbs = image_watermark_logo_file();
    if ($logoAbs === null || realpath($logoAbs) === realpath($srcAbs)) {
        return false;
    }

    $dstAbs = public_path(image_watermark_relative($relPath));
    if (!$force && is_file($dstAbs) && filemtime($dstAbs) >= filemtime($srcAbs)) {
        return true;
    }

    $info = @getimagesize($srcAbs);
    if ($info === false) {
        return false;
    }
    [$width, $height] = [(int)$info[0], (int)$info[1]];
    if ($width < 160 || $height < 160 || ($width * $height) > 40000000) {
        return false; // icons / oversized originals are left alone
    }

    $src = match ($ext) {
        'jpg', 'jpeg' => @imagecreatefromjpeg($srcAbs),
        'png'         => @imagecreatefrompng($srcAbs),
        'webp'        => @imagecreatefromwebp($srcAbs),
        default       => null,
    };
    $logo = match (strtolower(pathinfo($logoAbs, PATHINFO_EXTENSION))) {
        'jpg', 'jpeg' => @imagecreatefromjpeg($logoAbs),
        'webp'        => @imagecreatefromwebp($logoAbs),
        default       => @imagecreatefrompng($logoAbs),
    };
    if (!$src instanceof \GdImage || !$logo instanceof \GdImage) {
        return false;
    }

    if (!imageistruecolor($src)) {
        imagepalettetotruecolor($src);
    }
    if ($ext === 'png' || $ext === 'webp') {
        imagesavealpha($src, true);
    }

    // The mark sits in the middle of the photo (so a cropped or recoloured copy
    // still carries it), at 40% of the width and never taller than 28% of the
    // picture height — twice the earlier 20% / 14% footprint.
    $logoW = (int)max(88, min(760, (int)round($width * 0.40)));
    $logoH = (int)max(1, (int)round($logoW * imagesy($logo) / max(1, imagesx($logo))));
    $maxH = (int)round($height * 0.28);
    if ($logoH > $maxH && $maxH > 0) {
        $logoW = (int)round($logoW * $maxH / $logoH);
        $logoH = $maxH;
    }

    $markX = (int)round(($width - $logoW) / 2);
    $markY = (int)round(($height - $logoH) / 2);

    image_watermark_stamp($src, $logo, $markX, $markY, $logoW, $logoH, 0.32);

    $dir = dirname($dstAbs);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        return false;
    }

    // Write then rename, so two visitors hitting the same photo at once can
    // never leave a half-written file behind.
    $tmpAbs = $dstAbs . '.tmp';
    $saved  = match ($ext) {
        'jpg', 'jpeg' => imagejpeg($src, $tmpAbs, 88),
        'png'         => imagepng($src, $tmpAbs, 7),
        'webp'        => imagewebp($src, $tmpAbs, 86),
        default       => false,
    };

    if ($saved && @rename($tmpAbs, $dstAbs)) {
        return true;
    }
    @unlink($tmpAbs);

    return false;
}

/**
 * URL of the custom site logo uploaded from the admin Settings page.
 * Returns '' when no custom logo is set (views then fall back to the
 * brand-letter badge).
 */
function site_logo_url(): string
{
    static $url = false;
    if ($url !== false) {
        return $url;
    }

    $url = '';
    $db = wsit_App::get('db');
    if ($db !== null) {
        $row = $db->fetch("SELECT `value` FROM " . table('settings') . " WHERE `key` = 'site_logo' LIMIT 1");
        $path = trim((string)($row['value'] ?? ''));
        if ($path !== '') {
            $url = image_url($path);
        }
    }
    return $url;
}

/**
 * URL of the logo uploaded specifically for the admin sidebar. Falls back to
 * the site logo when no separate sidebar logo has been uploaded.
 */
function sidebar_logo_url(): string
{
    static $url = false;
    if ($url !== false) {
        return $url;
    }

    $url = '';
    $db = wsit_App::get('db');
    if ($db !== null) {
        $row = $db->fetch("SELECT `value` FROM " . table('settings') . " WHERE `key` = 'sidebar_logo' LIMIT 1");
        $path = trim((string)($row['value'] ?? ''));
        if ($path !== '') {
            // Use the original file (no watermark stamp) for the sidebar mark.
            $url = str_starts_with($path, 'assets/')
                ? asset_url(substr($path, strlen('assets/')))
                : image_url($path);
        }
    }
    return $url !== '' ? $url : site_logo_url();
}

/**
 * Returns ['height' => int, 'width' => int] for the logo image tag.
 * Defaults: height 40px, width auto (0 = auto).
 */
function site_logo_dimensions(): array
{
    $h = (int) site_setting('logo_height', '40');
    $w = (int) site_setting('logo_width',  '0');
    return [
        'height' => max(10, min(200, $h ?: 40)),
        'width'  => max(0,  min(600, $w)),
    ];
}

/**
 * Returns an inline style string for the logo img tag based on saved dimensions.
 * Width 0 means "auto".
 */
function site_logo_style(): string
{
    $d = site_logo_dimensions();
    // Constrain only ONE dimension and let the other follow the image's own
    // aspect ratio. Forcing both height and width turns the <img> into a fixed
    // box that "letterboxes" any non-square logo, which shows up as empty
    // (header-coloured) space above and below the artwork.
    if ($d['width'] > 0) {
        $style = 'width:' . $d['width'] . 'px;height:auto;';
    } else {
        $style = 'height:' . $d['height'] . 'px;width:auto;';
    }
    $style .= 'border-radius:17px;';
    return $style;
}

/**
 * List of images already uploaded to the server (for the Settings picker).
 * Returns an array of relative paths like 'assets/img/uploads/foo.png',
 * newest first.
 */
/**
 * Every image available on the server under assets/img (product photos,
 * category artwork, uploads, etc.) for the admin media pickers. Watermarked
 * copies and payment-method icons are skipped. Newest first.
 */
function server_images(): array
{
    static $images = null;
    if ($images !== null) {
        return $images;
    }

    $base = public_path('assets/img');
    if (!is_dir($base)) {
        return $images = [];
    }

    $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'ico'];
    $images  = [];

    try {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $rel = 'assets/img/' . str_replace('\\', '/', substr($file->getPathname(), strlen($base) + 1));
            if (str_contains($rel, '/wm/') || str_contains($rel, '/payment-methods/')) {
                continue;
            }
            $ext = strtolower($file->getExtension());
            if (!in_array($ext, $allowed, true)) {
                continue;
            }
            $images[] = [
                'name'     => $file->getBasename(),
                'path'     => $rel,
                'url'      => asset_url(substr($rel, strlen('assets/'))),
                'mtime'    => $file->getMTime() ?: 0,
                'size'     => $file->getSize() ?: 0,
                'uploaded' => str_starts_with($rel, 'assets/img/uploads/'),
            ];
        }
    } catch (\Throwable $e) {
        return $images = [];
    }

    usort($images, static fn(array $a, array $b): int => $b['mtime'] <=> $a['mtime']);
    return $images;
}

/** Human-readable file size for the Media Library. */
function format_file_size(int $bytes): string
{
    if ($bytes >= 1024 * 1024) {
        return number_format($bytes / (1024 * 1024), 1) . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 0) . ' KB';
    }
    return max(0, $bytes) . ' B';
}

/**
 * Basenames of every image the site currently references (settings, products,
 * categories). Used to protect in-use files from deletion in the Media Library.
 */
function media_referenced_image_names(): array
{
    static $names = null;
    if ($names !== null) {
        return $names;
    }

    $names = [];
    $add = static function (?string $value) use (&$names): void {
        $value = trim((string)$value);
        if ($value === '') {
            return;
        }
        $names[strtolower(basename(parse_url($value, PHP_URL_PATH) ?: $value))] = true;
    };

    try {
        $db = \App\Core\wsit_App::get('db');
        if ($db === null) {
            return $names;
        }

        foreach ($db->fetchAll('SELECT `value` FROM ' . table('settings') . ' WHERE `value` IS NOT NULL') as $row) {
            $add((string)($row['value'] ?? ''));
        }
        foreach ($db->fetchAll('SELECT `image`, `seo_og_image` FROM ' . table('products')) as $row) {
            $add((string)($row['image'] ?? ''));
            $add((string)($row['seo_og_image'] ?? ''));
        }
        foreach ($db->fetchAll('SELECT `image` FROM ' . table('categories')) as $row) {
            $add((string)($row['image'] ?? ''));
        }
    } catch (\Throwable $e) {
        return $names;
    }

    return $names;
}

function media_image_in_use(string $path): bool
{
    $name = strtolower(basename($path));
    return $name !== '' && isset(media_referenced_image_names()[$name]);
}

/**
 * Media Library files that may be deleted from the server. The admin can
 * remove any image the library lists; generated watermark copies and
 * payment-method icons are not listed, so they stay off limits.
 */
function media_image_deletable(string $path): bool
{
    if (!str_starts_with($path, 'assets/img/')) {
        return false;
    }
    return !str_contains($path, '/wm/') && !str_contains($path, '/payment-methods/');
}

function uploaded_images(string $prefix = ''): array
{
    $dir = public_path('assets/img/uploads');
    if (!is_dir($dir)) {
        return [];
    }
    $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'ico'];
    $files = [];
    foreach (scandir($dir) as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed, true)) {
            continue;
        }
        // Optional filter by file-name prefix, e.g. 'logo-' or 'favicon-'.
        if ($prefix !== '' && !str_starts_with($name, $prefix)) {
            continue;
        }
        $full = $dir . DIRECTORY_SEPARATOR . $name;
        if (!is_file($full)) {
            continue;
        }
        $files[] = [
            'name' => $name,
            'path' => 'assets/img/uploads/' . $name,
            'url'  => asset_url('img/uploads/' . $name),
            'mtime'=> filemtime($full) ?: 0,
        ];
    }
    usort($files, static fn(array $a, array $b): int => $b['mtime'] <=> $a['mtime']);
    return $files;
}

/**
 * URL of the custom favicon uploaded from the admin Settings page.
 * Returns '' when no custom favicon is set (views then fall back to the
 * built-in emoji icon).
 */
function site_favicon_url(): string
{
    $path = site_setting('site_favicon');
    return $path !== '' ? image_url($path) : '';
}

/**
 * Relative path of the uploaded favicon when it is a raster image GD can read.
 * Returns '' when no favicon is set, or for SVG/ICO uploads that cannot be
 * rasterised here (the bundled app artwork is used in that case).
 */
function site_favicon_raster_path(): string
{
    $path = trim((string) site_setting('site_favicon'));
    if ($path === '' || !str_starts_with($path, 'assets/')) {
        return '';
    }
    if (!in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['png', 'jpg', 'jpeg', 'gif', 'webp', 'avif'], true)) {
        return '';
    }
    return is_file(public_path($path)) ? $path : '';
}

/**
 * URL of an installable app icon (phone home screen / app drawer).
 *
 * The icon is generated from the favicon uploaded in Settings → Branding, so
 * the installed app carries exactly the same mark as the browser tab. The URL
 * is fingerprinted with the source file's mtime: re-uploading a favicon makes
 * every page emit a new icon URL, so launchers pick the new artwork up instead
 * of a cached old one. Without a raster favicon the bundled artwork is used.
 * The PNGs themselves are rendered by wsit_PwaController::icon().
 */
function site_app_icon_url(int $size = 192, bool $maskable = false): string
{
    $size = in_array($size, [180, 192, 512], true) ? $size : 192;

    $stamp = site_app_icon_stamp($size, $maskable);
    if ($stamp !== '') {
        return public_url('app-icon/' . ($maskable ? 'maskable-' : '') . $size . '-' . $stamp . '.png');
    }

    if ($maskable) {
        return public_url('assets/app/icon-maskable-512.png');
    }
    return public_url($size === 180 ? 'assets/app/icon-180.png' : 'assets/app/icon-' . $size . '.png');
}

/**
 * Fingerprint of the app icon currently served for this size and purpose.
 * Returns '' when no raster favicon is set (the bundled static icon is used).
 * wsit_PwaController::icon() only accepts URLs carrying the current stamp, so
 * a crafted name cannot fill var-cache with throwaway images.
 */
function site_app_icon_stamp(int $size, bool $maskable = false): string
{
    $source = site_favicon_raster_path();
    if ($source === '') {
        return '';
    }
    return substr(sha1($source . '|' . filemtime(public_path($source)) . '|' . $size . '|' . ($maskable ? 'm' : 'a')), 0, 10);
}

/**
 * Render (and cache) a square PNG app icon from an image under public/.
 *
 * "any" icons are centre-cropped to fill the square; "maskable" icons are
 * inset into the central 80% safe zone so Android can crop them to any shape.
 * The padding colour is sampled from the source's top-left corner, so a
 * full-bleed favicon keeps its own background instead of gaining a frame.
 * Returns the absolute path of the PNG, or null when GD is unavailable or the
 * image cannot be read (SVG/ICO, corrupted upload).
 */
function site_app_icon_png(string $source, int $size, bool $maskable = false): ?string
{
    if (!function_exists('imagecreatefromstring')) {
        return null;
    }

    $sourceFile = public_path($source);
    if (!is_file($sourceFile)) {
        return null;
    }

    $cacheDir  = base_path('var-cache') . '/app-icons';
    $cacheFile = $cacheDir . '/' . ($maskable ? 'maskable-' : '') . $size . '-'
        . substr(sha1($source . '|' . filemtime($sourceFile)), 0, 12) . '.png';

    if (is_file($cacheFile) && filesize($cacheFile) > 0) {
        return $cacheFile;
    }

    $data  = @file_get_contents($sourceFile);
    $image = $data === false ? false : @imagecreatefromstring($data);
    if ($image === false) {
        return null;
    }

    $width  = imagesx($image);
    $height = imagesy($image);
    $canvas = imagecreatetruecolor($size, $size);

    $corner = imagecolorsforindex($image, imagecolorat($image, 0, 0));
    if (($corner['alpha'] ?? 0) > 0) {
        $corner = ['red' => 255, 'green' => 255, 'blue' => 255];
    }
    $background = imagecolorallocate($canvas, $corner['red'], $corner['green'], $corner['blue']);
    imagefilledrectangle($canvas, 0, 0, $size - 1, $size - 1, $background);

    $target = $maskable ? (int) round($size * 0.8) : $size;
    $scale  = $target / max(1, min($width, $height));
    $drawW  = max(1, (int) round($width * $scale));
    $drawH  = max(1, (int) round($height * $scale));
    imagecopyresampled(
        $canvas,
        $image,
        (int) round(($size - $drawW) / 2),
        (int) round(($size - $drawH) / 2),
        0,
        0,
        $drawW,
        $drawH,
        $width,
        $height
    );

    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0755, true);
    }
    $written = @imagepng($canvas, $cacheFile, 9);

    return ($written && is_file($cacheFile) && filesize($cacheFile) > 0) ? $cacheFile : null;
}

/**
 * Build (and cache) a multi-size .ico from a square PNG.
 *
 * Google Search does not accept WebP favicons, and crawlers plus older
 * browsers ask for /favicon.ico by default, so one real ICO is generated from
 * the same square PNG the app icons use. Each size is stored as a 32-bit DIB
 * (BITMAPINFOHEADER + bottom-up BGRA pixels + AND mask), which every ICO
 * reader understands — PNG-in-ICO is not universally supported.
 * Returns the absolute path of the .ico, or null when GD cannot read the PNG.
 */
function site_ico_from_png(string $pngPath, array $sizes = [16, 32, 48]): ?string
{
    if (!function_exists('imagecreatefromstring') || !is_file($pngPath)) {
        return null;
    }

    $cacheDir  = base_path('var-cache') . '/app-icons';
    $cacheFile = $cacheDir . '/favicon-'
        . substr(sha1($pngPath . '|' . filemtime($pngPath) . '|' . implode(',', $sizes)), 0, 12) . '.ico';

    if (is_file($cacheFile) && filesize($cacheFile) > 0) {
        return $cacheFile;
    }

    $data = @file_get_contents($pngPath);
    $src  = $data === false ? false : @imagecreatefromstring($data);
    if ($src === false) {
        return null;
    }
    $srcW = imagesx($src);
    $srcH = imagesy($src);

    $payloads = [];
    foreach ($sizes as $size) {
        $size   = (int) $size;
        $canvas = imagecreatetruecolor($size, $size);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $src, 0, 0, 0, 0, $size, $size, $srcW, $srcH);

        $pixels = '';
        for ($y = $size - 1; $y >= 0; $y--) { // DIB rows run bottom-up
            for ($x = 0; $x < $size; $x++) {
                $rgb     = imagecolorat($canvas, $x, $y);
                $pixels .= chr($rgb & 0xFF) . chr(($rgb >> 8) & 0xFF) . chr(($rgb >> 16) & 0xFF) . "\xFF";
            }
        }
        // Opaque image: the AND mask is all zeroes, padded to 4-byte rows.
        $mask = str_repeat(str_repeat("\0", (int) (ceil($size / 32) * 4)), $size);

        $payloads[] = [
            'size' => $size,
            'data' => pack('V', 40) . pack('V', $size) . pack('V', $size * 2)
                . pack('v', 1) . pack('v', 32)
                . pack('V', 0) . pack('V', strlen($pixels) + strlen($mask))
                . pack('V', 0) . pack('V', 0) . pack('V', 0) . pack('V', 0)
                . $pixels . $mask,
        ];
    }

    $count  = count($payloads);
    $ico    = pack('vvv', 0, 1, $count);
    $offset = 6 + 16 * $count;
    foreach ($payloads as $entry) {
        $dim   = $entry['size'] >= 256 ? 0 : $entry['size'];
        $ico  .= chr($dim) . chr($dim) . chr(0) . chr(0)
            . pack('v', 1) . pack('v', 32)
            . pack('V', strlen($entry['data'])) . pack('V', $offset);
        $offset += strlen($entry['data']);
    }
    foreach ($payloads as $entry) {
        $ico .= $entry['data'];
    }

    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0755, true);
    }

    return @file_put_contents($cacheFile, $ico) !== false ? $cacheFile : null;
}

/**
 * Whether the math captcha is required on the storefront contact form.
 * Defaults to enabled until the admin turns it off in Settings.
 */
function contact_captcha_enabled(): bool
{
    return site_setting('contact_captcha', '1') === '1';
}

/**
 * The store-wide discount coupon (Settings → Discount coupon).
 * One code at a time; the admin can switch it off, change the code and
 * change the percentage without touching code.
 */
function coupon_config(): array
{
    return [
        'enabled' => site_setting('coupon_enabled', '1') !== '0',
        'code'    => strtoupper(trim(site_setting('coupon_code', 'WELCOME10'))),
        'percent' => max(0.0, min(100.0, (float) site_setting('coupon_percent', '10'))),
    ];
}

/** Whether a coupon code can be redeemed right now. */
function coupon_active(): bool
{
    $coupon = coupon_config();
    return $coupon['enabled'] && $coupon['code'] !== '' && $coupon['percent'] > 0;
}

/** "10" for 10.0, "7.5" for 7.5 — used in the hint and the admin field. */
function coupon_percent_label(float $percent): string
{
    $label = rtrim(rtrim(number_format($percent, 2, '.', ''), '0'), '.');
    return $label === '' ? '0' : $label;
}

/** The promo line under the cart/product price; empty when the coupon is off. */
function coupon_hint_text(): string
{
    if (!coupon_active()) {
        return '';
    }

    $coupon = coupon_config();
    return str_replace(
        [':code', ':percent'],
        [$coupon['code'], coupon_percent_label($coupon['percent'])],
        (string) trans('promo_hint')
    );
}

/**
 * Read an admin-managed site setting (footer text, logo, copyright, etc.)
 * with a fallback for when it has not been set. Cached per request.
 */
function site_setting(string $key, string $default = ''): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        $db = wsit_App::get('db');
        if ($db !== null) {
            foreach ($db->fetchAll('SELECT `key`, `value` FROM ' . table('settings')) as $row) {
                $cache[$row['key']] = (string)$row['value'];
            }
        }
    }
    $value = trim($cache[$key] ?? '');
    return $value !== '' ? $value : $default;
}

/**
 * Announcement-bar offers: a list of
 * ['offer_en','offer_bn','coupon_en','coupon_bn','code'] rows, stored as JSON
 * under the `ann_offers` setting. If the admin never saved the JSON, fall back
 * to the legacy single-offer keys, then to the language files, so the bar
 * keeps working out of the box. An explicit (empty) JSON means "no offers".
 */
function announcement_offers(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $fields = ['offer_en', 'offer_bn', 'coupon_en', 'coupon_bn', 'code'];
    $raw = site_setting('ann_offers', '');

    if ($raw !== '') {
        $decoded = json_decode($raw, true);
        $cache = [];
        foreach ((is_array($decoded) ? $decoded : []) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $item = [];
            foreach ($fields as $field) {
                $item[$field] = trim((string)($row[$field] ?? ''));
            }
            $cache[] = $item;
        }
        return $cache;
    }

    // No JSON yet: one offer built from the legacy keys / language defaults.
    $en = require base_path('app/Lang/wsit_en.php');
    $bn = require base_path('app/Lang/wsit_bn.php');
    $cache = [[
        'offer_en'  => site_setting('ann_offer_en', (string)($en['ann_offer'] ?? '')),
        'offer_bn'  => site_setting('ann_offer_bn', (string)($bn['ann_offer'] ?? '')),
        'coupon_en' => site_setting('ann_coupon_en', (string)($en['ann_coupon'] ?? '')),
        'coupon_bn' => site_setting('ann_coupon_bn', (string)($bn['ann_coupon'] ?? '')),
        'code'      => site_setting('ann_code', (string)($en['ann_code'] ?? '')),
    ]];
    return $cache;
}

/**
 * Footer "Quick Links" list. Falls back to the built-in links (Home /
 * Products / Categories / Cart) until the admin saves their own list.
 */
function footer_quick_links(): array
{
    $defaults = [
        ['label_en' => 'Home',       'label_bn' => 'হোম',     'url' => '/',          'enabled' => true],
        ['label_en' => 'Products',   'label_bn' => 'পণ্য',     'url' => '/products',  'enabled' => true],
        ['label_en' => 'Categories', 'label_bn' => 'ক্যাটাগরি', 'url' => '/categories','enabled' => true],
        ['label_en' => 'Cart',       'label_bn' => 'কার্ট',    'url' => '/cart',      'enabled' => true],
    ];

    $db = wsit_App::get('db');
    if ($db !== null) {
        try {
            $setting = new \App\Models\wsit_Setting();
            $raw = $setting->get('footer_quick_links', '');
            if ($raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded) && count($decoded) > 0) {
                    $defaults = $decoded;
                }
            }
        } catch (\Throwable $e) {
            // DB unavailable — fall back to built-in defaults.
        }
    }

    $template = ['label_en' => '', 'label_bn' => '', 'url' => '', 'enabled' => true];
    foreach ($defaults as &$link) {
        $link = array_merge($template, is_array($link) ? $link : []);
    }
    unset($link);

    return $defaults;
}

/**
 * Custom links for the bottom (copyright) bar, managed in Dashboard → Footer.
 * Sorted by the admin-set order number; empty until the admin saves items.
 */
function copyright_bar_links(): array
{
    $items = [];
    $db = wsit_App::get('db');
    if ($db !== null) {
        try {
            $setting = new \App\Models\wsit_Setting();
            $raw = $setting->get('copyright_menu', '');
            if ($raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $items = $decoded;
                }
            }
        } catch (\Throwable $e) {
            // DB unavailable — no custom links.
        }
    }

    $template = ['label_en' => '', 'label_bn' => '', 'url' => '', 'target' => 0, 'enabled' => true, 'order' => 0];
    $items = array_values(array_filter($items, 'is_array'));
    foreach ($items as &$item) {
        $item = array_merge($template, $item);
    }
    unset($item);
    usort($items, static fn(array $a, array $b): int => (int) $a['order'] <=> (int) $b['order']);

    return $items;
}

/**
 * The footer columns that can be shown and reordered from the Footer editor.
 * Order here is the default order; the admin can drag them into any order and
 * the result is stored as JSON under the `footer_block_order` setting.
 */
function footer_block_keys(): array
{
    return ['brand', 'app', 'links', 'contact', 'social', 'delivery', 'lang', 'payments'];
}

/**
 * Effective footer column layout: returns an array of columns, where each column
 * is an array of block keys. This allows multiple blocks to be stacked in the same column.
 * Falls back to default layout if saved data is invalid.
 */
function footer_column_layout(): array
{
    $known = footer_block_keys();
    $default = [['brand', 'app'], ['links'], ['contact', 'social'], ['delivery'], ['payments']];
    
    $db = wsit_App::get('db');
    if ($db !== null) {
        try {
            $setting = new \App\Models\wsit_Setting();
            $raw = $setting->get('footer_column_layout', '');
            if ($raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    // Validate structure: array of arrays
                    $layout = [];
                    $usedKeys = [];
                    foreach ($decoded as $column) {
                        if (!is_array($column)) continue;
                        $validColumn = [];
                        foreach ($column as $key) {
                            if (is_string($key) && in_array($key, $known, true) && !in_array($key, $usedKeys, true)) {
                                $validColumn[] = $key;
                                $usedKeys[] = $key;
                            }
                        }
                        if (!empty($validColumn)) {
                            $layout[] = $validColumn;
                        }
                    }
                    // Add any missing blocks to the last column. The app block
                    // is the exception: it belongs right under the brand blurb,
                    // so layouts saved before it existed do not push it to the
                    // very bottom of the footer.
                    foreach ($known as $key) {
                        if (in_array($key, $usedKeys, true)) {
                            continue;
                        }
                        if (empty($layout)) {
                            $layout[] = [$key];
                            continue;
                        }
                        if ($key === 'app') {
                            $placed = false;
                            foreach ($layout as $columnIndex => $column) {
                                $brandIndex = array_search('brand', $column, true);
                                if ($brandIndex !== false) {
                                    array_splice($layout[$columnIndex], $brandIndex + 1, 0, [$key]);
                                    $placed = true;
                                    break;
                                }
                            }
                            if ($placed) {
                                continue;
                            }
                        }
                        $layout[count($layout) - 1][] = $key;
                    }
                    if (!empty($layout)) {
                        return $layout;
                    }
                }
            }
        } catch (\Throwable $e) {
            // DB unavailable — fall back to the default layout.
        }
    }
    
    return $default;
}

/**
 * Legacy compatibility: returns flat array of all blocks in column order.
 */
function footer_block_order(): array
{
    $layout = footer_column_layout();
    $order = [];
    foreach ($layout as $column) {
        foreach ($column as $block) {
            $order[] = $block;
        }
    }
    return $order;
}

/**
 * Footer social links: a list of ['platform','url','enabled'] rows stored as
 * JSON under the `footer_social_links` setting. Empty until the admin saves
 * some from the Footer editor. Platforms map to the inline SVGs in the footer
 * partial (facebook, instagram, youtube, twitter/x, whatsapp, tiktok, linkedin).
 */
function footer_social_links(): array
{
    $links = [];

    $db = wsit_App::get('db');
    if ($db !== null) {
        try {
            $setting = new \App\Models\wsit_Setting();
            $raw = $setting->get('footer_social_links', '');
            if ($raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $links = $decoded;
                }
            }
        } catch (\Throwable $e) {
            // DB unavailable — no social links.
        }
    }

    $template = ['platform' => '', 'url' => '', 'enabled' => true];
    foreach ($links as &$link) {
        $link = array_merge($template, is_array($link) ? $link : []);
    }
    unset($link);

    return $links;
}

/**
 * Material Symbols outlined icon names embedded as inline SVGs by the icon
 * engine in public/assets/js/icons.js (source: partials/wsit_icons.php).
 * MUST stay in sync with the ICONS map there.
 */
define('NAV_ICON_NAMES', [
    'account_balance_wallet', 'add', 'arrow_forward', 'bolt', 'calendar_today',
    'campaign', 'check', 'checklist', 'chevron_right', 'contact_support',
    'done_all', 'download', 'eco', 'expand_more', 'group', 'groups',
    'inventory', 'inventory_2', 'keyboard_arrow_down', 'language', 'local_mall',
    'local_shipping', 'location_city', 'logout', 'menu', 'more_vert',
    'notifications', 'notifications_off', 'open_in_new', 'payments',
    'pending_actions', 'percent', 'person', 'person_add', 'quiz', 'receipt',
    'receipt_long', 'repeat', 'savings', 'schedule', 'search',
    'share_location', 'shopping_basket', 'space_dashboard', 'storefront',
    'support_agent', 'task_alt', 'today', 'trending_down', 'trending_up',
    'tune', 'unfold_more', 'verified', 'visibility', 'workspace_premium',
    'add_box', 'article', 'call', 'category', 'help_center', 'home', 'mail',
    'map', 'north_east', 'translate', 'update', 'view_agenda',
]);

/**
 * Whether the given string is a valid inline-SVG icon name (see NAV_ICON_NAMES).
 * Frontend rendering only emits icon spans for known names so an unknown
 * icon never leaks raw text.
 */
function nav_icon_valid(string $icon): bool
{
    return in_array($icon, NAV_ICON_NAMES, true);
}

/**
 * Top navigation menu items for the frontend header. Empty until the admin
 * saves custom items from Settings → "Top Navigation Menu".
 */
function nav_menu_items(): array
{
    $db = wsit_App::get('db');
    if ($db !== null) {
        try {
            $setting = new \App\Models\wsit_Setting();
            $raw = $setting->get('nav_menu', '');
            if ($raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $template = [
                        'label_en' => '',
                        'label_bn' => '',
                        'url'      => '',
                        'icon'     => '',
                        'target'   => 0,
                        'enabled'  => true,
                        'order'    => 0,
                    ];
                    foreach ($decoded as &$link) {
                        $link = array_merge($template, is_array($link) ? $link : []);
                    }
                    unset($link);
                    return $decoded;
                }
            }
        } catch (\Throwable $e) {
            // DB unavailable — no custom items.
        }
    }
    return [];
}

/**
 * Build the href for a top-nav menu item: internal paths get the current
 * locale prefix; anchors, mailto/tel and absolute URLs pass through.
 */
function nav_menu_url(string $url): string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }
    $first = $url[0];
    if ($first === '#' || str_starts_with($url, 'http://') || str_starts_with($url, 'https://')
        || str_starts_with($url, 'mailto:') || str_starts_with($url, 'tel:')) {
        return $url;
    }
    return locale_url($url);
}

// ---------------------------------------------------------------------------
// Localization
// ---------------------------------------------------------------------------

function locales(): array
{
    return (array) config('app.locales');
}

function default_locale(string $scope = 'frontend'): string
{
    $scope = in_array($scope, ['frontend', 'dashboard'], true) ? $scope : 'frontend';
    $keys  = ['default_locale_' . $scope];
    // Older installs stored a single site-wide default; keep honouring it as
    // a fallback so nothing changes until the admin saves the new settings.
    $keys[] = 'default_locale';

    // Prefer the DB setting when a connection is available.
    $db = \App\Core\wsit_App::get('db');
    if ($db !== null) {
        foreach ($keys as $key) {
            $row = $db->fetch("SELECT `value` FROM " . table('settings') . " WHERE `key` = ? LIMIT 1", [$key]);
            if ($row && is_locale($row['value'])) {
                return $row['value'];
            }
        }
    }
    // Fall back to config file (used before DB connects, e.g. in App::__construct).
    return (string) config('app.default_locale', 'en');
}

function is_locale(string $locale): bool
{
    return in_array($locale, locales(), true);
}

function requested_locale(): string
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $base = base_url_path();
    if ($base !== '' && str_starts_with($path, $base . '/')) {
        $path = substr($path, strlen($base));
    }
    $segments = explode('/', trim($path, '/'));
    $first = $segments[0] ?? '';

    if (is_locale($first)) {
        return $first;
    }

    // Fall back to cookie, then to the default locale.
    $cookie = $_COOKIE['methofresh_locale'] ?? '';
    return is_locale($cookie) ? $cookie : default_locale();
}

function app_locale(): string
{
    return wsit_App::locale();
}

function restore_locale(string $locale): void
{
    if (is_locale($locale)) {
        wsit_App::setLocale($locale);
    }
}

function locale_url(string $path = ''): string
{
    return public_url(app_locale() . $path);
}

/**
 * Validate a redirect target that came from the browser (e.g. ?redirect=).
 * Only same-site absolute paths are allowed, so a crafted link can never
 * bounce a visitor off to another host. Returns null when the path is not
 * safe, so callers fall back to their default destination.
 */
function safe_redirect_path(mixed $path): ?string
{
    $path = trim((string)$path);
    if ($path === '' || !str_starts_with($path, '/')) {
        return null;
    }
    // "//evil.com" is protocol-relative, and "http://…" inside the path is
    // never legitimate here.
    if (str_starts_with($path, '//') || str_contains($path, '://') || str_contains($path, '\\')) {
        return null;
    }
    // No path traversal and no query string.
    if (str_contains($path, '..') || str_contains($path, '?')) {
        return null;
    }
    // Only plain URL characters.
    if (!preg_match('#^/[A-Za-z0-9/_-]*$#', $path)) {
        return null;
    }
    return $path;
}

function locale_url_for(string $locale, string $path = ''): string
{
    $base = rtrim(base_url_path(), '/');
    return $base . '/' . $locale . $path;
}

function current_page_path(): string
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $base = base_url_path();
    if ($base !== '' && str_starts_with($path, $base . '/')) {
        $path = substr($path, strlen($base));
    }
    $path = trim($path, '/');
    $segments = explode('/', $path);
    if (is_locale($segments[0] ?? '')) {
        array_shift($segments);
    }
    return implode('/', array_filter($segments));
}

/**
 * Translate a key.
 *
 * $replace fills {name} placeholders in the string, e.g.
 * trans('admin_x_done', ['count' => 3]) with "Created {count} customers".
 */
function trans(string|null $key, array $replace = []): string
{
    if ($key === null || $key === '') {
        return '';
    }
    $locale = app_locale();
    static $strings = [];
    if (!isset($strings[$locale])) {
        $file = base_path('app/Lang/wsit_' . $locale . '.php');
        $strings[$locale] = file_exists($file) ? require $file : [];
    }
    $text = $strings[$locale][$key] ?? $key;
    foreach ($replace as $name => $value) {
        $text = str_replace('{' . $name . '}', (string)$value, $text);
    }
    return $text;
}

// ---------------------------------------------------------------------------
// Homepage blocks (shop-by-category / featured / new arrivals)
// ---------------------------------------------------------------------------

function homepage_blocks(): array
{
    $blocks = [
        'categories' => ['id' => 'categories', 'label_key' => 'home_categories', 'visible' => true, 'order' => 1, 'title_en' => '', 'title_bn' => ''],
        'featured'   => ['id' => 'featured',   'label_key' => 'home_featured',   'visible' => true, 'order' => 2, 'title_en' => '', 'title_bn' => '', 'limit' => 8],
        'new'        => ['id' => 'new',        'label_key' => 'home_new',        'visible' => true, 'order' => 3, 'title_en' => '', 'title_bn' => '', 'limit' => 8],
    ];

    $db = wsit_App::get('db');
    if ($db === null) {
        return $blocks;
    }

    $settings = new \App\Models\wsit_Setting();
    foreach ($blocks as $key => &$definition) {
        $raw = $settings->get('home_block_' . $key, '');
        if ($raw === '') {
            continue;
        }
        $json = json_decode($raw, true);
        if (!is_array($json)) {
            continue;
        }
        foreach (['visible', 'order', 'title_en', 'title_bn', 'limit'] as $field) {
            if (!array_key_exists($field, $json)) {
                continue;
            }
            if ($field === 'visible') {
                $definition[$field] = (bool)$json[$field];
            } elseif ($field === 'order') {
                $definition[$field] = (int)$json[$field];
            } elseif ($field === 'limit') {
                $definition[$field] = max(1, min(48, (int)$json[$field]));
            } else {
                $definition[$field] = trim((string)$json[$field]);
            }
        }
    }
    unset($definition);

    return $blocks;
}

function block_title(array $block, string $fallbackKey): string
{
    $title = app_locale() === 'bn' ? ($block['title_bn'] ?? '') : ($block['title_en'] ?? '');
    return trim((string)$title) !== '' ? (string)$title : trans($fallbackKey);
}

// ---------------------------------------------------------------------------
// Hero slides (homepage rotating banner)
// ---------------------------------------------------------------------------

/**
 * Return the homepage hero slide configuration.
 *
 * Defaults are returned when nothing has been saved yet. Stored slides
 * (JSON in the `hero_slides` setting) fully replace the defaults, and each
 * slide is merged with a template so every field always exists. The result
 * is sorted by `order`.
 */
function hero_slides(): array
{
    $defaults = [
        [
            'id'            => 1,
            'enabled'       => true,
            'order'         => 1,
            'emoji'         => '🥬',
            'title_en'      => 'Fresh & Healthy, Delivered Fast',
            'title_bn'      => 'তাজা ও স্বাস্থ্যকর, দ্রুত ডেলিভারি',
            'subtitle_en'   => 'Shop premium groceries, fruits and vegetables at great prices.',
            'subtitle_bn'   => 'সেরা মানের সবজি, ফল ও প্রতিদিনের পণ্য সাশ্রয়ী দামে কিনুন।',
            'btn1_text_en'  => 'Shop Now',
            'btn1_text_bn'  => 'এখনই কিনুন',
            'btn1_link'     => '/products',
            'btn2_text_en'  => 'Categories',
            'btn2_text_bn'  => 'ক্যাটাগরি',
            'btn2_link'     => '/categories',
            'image'         => '',
        ],
        [
            'id'            => 2,
            'enabled'       => true,
            'order'         => 2,
            'emoji'         => '🛵',
            'title_en'      => 'Same-Day Delivery',
            'title_bn'      => 'একই দিনে ডেলিভারি',
            'subtitle_en'   => 'Order before noon and get it delivered to your door today.',
            'subtitle_bn'   => 'দুপুরের আগে অর্ডার করুন, আজই দিনে পৌঁছে যাবে আপনার দরজায়।',
            'btn1_text_en'  => 'Order Now',
            'btn1_text_bn'  => 'এখনই অর্ডার করুন',
            'btn1_link'     => '/products',
            'btn2_text_en'  => 'Contact Us',
            'btn2_text_bn'  => 'যোগাযোগ',
            'btn2_link'     => '/contact',
            'image'         => '',
        ],
        [
            'id'            => 3,
            'enabled'       => true,
            'order'         => 3,
            'emoji'         => '🌿',
            'title_en'      => 'Straight From the Farm',
            'title_bn'      => 'সরাসরি খামার থেকে',
            'subtitle_en'   => 'Hand-picked produce at farm prices — no middlemen, no markup.',
            'subtitle_bn'   => 'মধ্যস্বত্বভোগী ছাড়াই খামার থেকে সরাসরি তাজা পণ্য, কৃষক দামে।',
            'btn1_text_en'  => 'Shop Now',
            'btn1_text_bn'  => 'এখনই কিনুন',
            'btn1_link'     => '/products',
            'btn2_text_en'  => 'Categories',
            'btn2_text_bn'  => 'ক্যাটাগরি',
            'btn2_link'     => '/categories',
            'image'         => '',
        ],
    ];

    $db = wsit_App::get('db');
    if ($db !== null) {
        try {
            $setting = new \App\Models\wsit_Setting();
            $raw = $setting->get('hero_slides', '');
            if ($raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded) && count($decoded) > 0) {
                    $defaults = $decoded;
                }
            }
        } catch (\Throwable $e) {
            // DB unavailable — fall back to built-in defaults.
        }
    }

    $template = [
        'id'            => 0,
        'enabled'       => true,
        'order'         => 1,
        'emoji'         => '🥬',
        'title_en'      => '',
        'title_bn'      => '',
        'subtitle_en'   => '',
        'subtitle_bn'   => '',
        'btn1_text_en'  => '',
        'btn1_text_bn'  => '',
        'btn1_link'     => '/products',
        'btn2_text_en'  => '',
        'btn2_text_bn'  => '',
        'btn2_link'     => '/categories',
        'image'         => '',
    ];

    foreach ($defaults as &$slide) {
        $slide = array_merge($template, is_array($slide) ? $slide : []);
    }
    unset($slide);

    usort($defaults, static function (array $a, array $b) {
        return ((int)($a['order'] ?? 99) <=> (int)($b['order'] ?? 99))
            ?: ((int)($a['id'] ?? 0) <=> (int)($b['id'] ?? 0));
    });

    return $defaults;
}

/**
 * Clamp a raw speed value (ms) to the allowed range.
 */
function hero_carousel_speed_clamped(string|int $value): int
{
    return min(20000, max(1000, (int)$value));
}

/**
 * Autoplay speed (in milliseconds) for the homepage hero carousel.
 * Admin-configurable, clamped to a sane range.
 */
function hero_carousel_speed(): int
{
    return hero_carousel_speed_clamped(site_setting('hero_speed', '5500'));
}

/**
 * Clamp a raw height value (px) to the allowed range.
 */
function hero_carousel_height_clamped(string|int $value): int
{
    return min(900, max(300, (int)$value));
}

/**
 * Fixed height (in px) of the homepage hero banner.
 * Admin-configurable, clamped to a sane range.
 */
function hero_carousel_height(): int
{
    return hero_carousel_height_clamped(site_setting('hero_height', '540'));
}

/**
 * Whether the homepage hero carousel is hidden on mobile screens.
 * Admin-configurable toggle (Admin → Homepage).
 */
function hero_hide_on_mobile(): bool
{
    return site_setting('hero_hide_mobile', '0') === '1';
}

function e(string|null $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Render a tiny, safe subset of inline HTML (used for the editable footer
 * copyright bar, which admins may fill with e.g. a credit link).
 *
 * Only a small allow-list of inline tags survives; every attribute is dropped
 * except safe href/target/rel/class/title on <a>, and javascript: style URLs
 * are rejected. Anything else is removed, so this never echoes raw admin HTML.
 */
function safe_inline_html(string|null $html): string
{
    $html = (string) $html;
    if (trim($html) === '') {
        return '';
    }

    // 1) Drop every tag that is not on the allow-list.
    $html = strip_tags($html, '<a><b><strong><i><em><u><span><small><sub><sup><br>');

    // 2) Rebuild each remaining opening tag: anchors keep a few safe
    //    attributes, everything else loses all of them.
    return (string) preg_replace_callback('/<([a-zA-Z0-9]+)\b([^>]*)>/', static function (array $m): string {
        $tag = strtolower($m[1]);

        if ($tag !== 'a') {
            return '<' . $tag . '>';
        }

        $keep = ['href', 'target', 'rel', 'class', 'title'];
        $out  = '';
        if (preg_match_all(
            '/([a-zA-Z0-9_:-]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+))/',
            $m[2],
            $attrs,
            PREG_SET_ORDER
        )) {
            foreach ($attrs as $attr) {
                $name  = strtolower($attr[1]);
                $value = $attr[2] ?? '';
                if ($value === '') {
                    $value = $attr[3] ?? '';
                }
                if ($value === '') {
                    $value = $attr[4] ?? '';
                }
                if (!in_array($name, $keep, true)) {
                    continue;
                }
                if ($name === 'href') {
                    $scheme = strtolower((string) parse_url(trim($value), PHP_URL_SCHEME));
                    if ($scheme !== '' && !in_array($scheme, ['http', 'https', 'mailto', 'tel'], true)) {
                        continue;
                    }
                }
                $out .= ' ' . $name . '="' . e($value) . '"';
            }
        }

        return '<a' . $out . '>';
    }, $html);
}

// ---------------------------------------------------------------------------
// Session & authentication
// ---------------------------------------------------------------------------

function session(): ?\App\Core\wsit_Session
{
    return wsit_App::get('session');
}

function start_session(): void
{
    $name = config('session.name');
    $lifetime = (int) config('session.lifetime', 86400);
    session_name($name);
    session_set_cookie_params([
        'lifetime' => $lifetime,
        'path' => '/',
        'domain' => '',
        // Send Secure automatically on HTTPS (live server), not on http dev.
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(string|null $token = null): bool
{
    $token = $token ?? ($_POST['_token'] ?? '');
    return hash_equals($_SESSION['csrf_token'] ?? '', (string)$token);
}

function current_user(): ?array
{
    if (!isset($_SESSION['user_id'])) {
        return null;
    }
    static $user = null;
    if ($user === null) {
        $db = wsit_App::get('db');
        if ($db === null) {
            return null;
        }
        $stmt = $db->get()->prepare('SELECT * FROM ' . table('users') . ' WHERE id = ?');
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch() ?: null;
    }
    return $user;
}

function user_display_name(?array $user = null, ?string $locale = null): string
{
    $locale = $locale ?? app_locale();
    $user = $user ?? current_user();
    if (!$user) {
        return '';
    }
    $nameBn = trim((string)($user['name_bn'] ?? ''));
    $name   = trim((string)($user['name'] ?? ''));
    if ($locale === 'bn' && $nameBn !== '') {
        return $nameBn;
    }
    if ($name === 'মেঠোফ্রেশ অ্যাডমিন' || $name === 'MethoFresh Admin' || ($user['email'] ?? '') === 'admin@methofresh.com') {
        return $locale === 'bn' ? 'মেঠোফ্রেশ অ্যাডমিন' : 'MethoFresh Admin';
    }
    return $name;
}

function customer_display_name(?string $name, ?string $email = null, ?string $locale = null): string
{
    $locale = $locale ?? app_locale();
    $name = trim((string)$name);
    if ($name === 'মেঠোফ্রেশ অ্যাডমিন' || $name === 'MethoFresh Admin' || $email === 'admin@methofresh.com') {
        return $locale === 'bn' ? 'মেঠোফ্রেশ অ্যাডমিন' : 'MethoFresh Admin';
    }
    return $name;
}

// ---------------------------------------------------------------------------
// Currency / formatting
// ---------------------------------------------------------------------------

function format_price(float $amount): string
{
    if (app_locale() === 'bn') {
        $formatted = number_format($amount, 2, '.', ',');
        // Use mb_str_split so multi-byte Bengali digits are not corrupted by str_split
        $bn = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
        $en = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $result = str_replace($en, $bn, $formatted);
        return $result . ' টাকা';
    }
    return '৳' . number_format($amount, 2);
}

function format_number(int|float|string $number): string
{
    $formatted = (string)$number;
    if (app_locale() === 'bn') {
        $bn = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
        $en = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $formatted = str_replace($en, $bn, $formatted);
    }
    return $formatted;
}

/**
 * Material-admin currency format matching the dashboard mockup:
 *   bn → '৳ ৩,৪২,৮৫০' (lakh grouping + Bengali digits)
 *   en → '৳ 342,850'  (thousands grouping, latin digits)
 */
function admin_price(int|float|string $amount): string
{
    $amount = (float)$amount;
    $int = (string)(int)$amount;

    if (app_locale() === 'bn') {
        // Indian/lakh grouping: 342850 => "3,42,850".
        if (strlen($int) > 3) {
            $last3 = substr($int, -3);
            $rest  = substr($int, 0, -3);
            $groups = [];
            while (strlen($rest) > 2) {
                array_unshift($groups, substr($rest, -2));
                $rest = substr($rest, 0, -2);
            }
            if ($rest !== '') {
                array_unshift($groups, $rest);
            }
            $int = implode(',', array_merge($groups, [$last3]));
        }
        $bn = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
        $en = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        return '৳ ' . str_replace($en, $bn, $int);
    }

    return '৳ ' . number_format($amount);
}

/**
 * Stable visitor identity for an IP address.
 *
 * IPv6 addresses on mobile and ISP connections rotate (privacy extensions
 * and per-session prefixes), so the full address is not a usable identity —
 * the same person shows up under several different addresses. The /64
 * prefix is stable for the subscriber line, so we group on that. IPv4
 * addresses do not rotate and are already short, so they are used as-is.
 *
 * Returns '' when the address is empty or cannot be parsed.
 */
function visitor_ip_key(string $ip): string
{
    $ip = trim($ip);
    if ($ip === '') {
        return '';
    }

    // IPv4-mapped IPv6 (::ffff:203.0.113.7) — treat it as plain IPv4.
    if (stripos($ip, '::ffff:') === 0) {
        $ip = substr($ip, 7);
    }

    if (strpos($ip, ':') === false) {
        return $ip;
    }

    $packed = @inet_pton($ip);
    if ($packed === false || strlen($packed) !== 16) {
        return $ip; // unparseable — keep it as-is rather than invent a key
    }

    // Loopback and the unspecified address have no meaningful /64.
    if ($packed === inet_pton('::1')) {
        return '::1';
    }
    if ($packed === inet_pton('::')) {
        return '::';
    }

    // First 8 bytes of an IPv6 address = the /64 prefix.
    $groups = unpack('n4', substr($packed, 0, 8));
    $parts  = [];
    for ($i = 1; $i <= 4; $i++) {
        $parts[] = sprintf('%x', $groups[$i]);
    }

    // Compress trailing zero groups: 2001:db8:0:0 => "2001:db8::".
    $trailing = 0;
    while (count($parts) - $trailing > 1 && $parts[count($parts) - 1 - $trailing] === '0') {
        $trailing++;
    }
    if ($trailing > 0) {
        $parts = array_slice($parts, 0, count($parts) - $trailing);
        return implode(':', $parts) . '::';
    }

    return implode(':', $parts);
}

function format_date(string $date, string $format = 'h:i A d-m-Y'): string
{
    // Parse the date as UTC first (MySQL stores CURRENT_TIMESTAMP in UTC)
    $dt = DateTime::createFromFormat('Y-m-d H:i:s', $date, new DateTimeZone('UTC'));
    if ($dt === false) {
        // Fallback: try strtotime
        $ts = strtotime($date);
        if ($ts === false) {
            return $date;
        }
        $formatted = date($format, $ts);
    } else {
        // Convert from UTC to app timezone (Asia/Dhaka)
        $dt->setTimezone(new DateTimeZone(date_default_timezone_get()));
        $formatted = $dt->format($format);
    }

    // Convert to Bengali digits and month names when locale is bn.
    if (app_locale() === 'bn') {
        // Bengali month names matching PHP's 'M' (short) and 'F' (full) tokens.
        $monthsShort = [
            'Jan' => 'জানু', 'Feb' => 'ফেব',  'Mar' => 'মার্চ',
            'Apr' => 'এপ্রি', 'May' => 'মে',   'Jun' => 'জুন',
            'Jul' => 'জুলা', 'Aug' => 'আগ',   'Sep' => 'সেপ',
            'Oct' => 'অক্টো', 'Nov' => 'নভে',  'Dec' => 'ডিসে',
        ];
        $monthsFull = [
            'January'   => 'জানুয়ারি', 'February' => 'ফেব্রুয়ারি',
            'March'     => 'মার্চ',      'April'    => 'এপ্রিল',
            'May'       => 'মে',         'June'     => 'জুন',
            'July'      => 'জুলাই',      'August'   => 'আগস্ট',
            'September' => 'সেপ্টেম্বর', 'October'  => 'অক্টোবর',
            'November'  => 'নভেম্বর',    'December' => 'ডিসেম্বর',
        ];
        $formatted = str_replace(array_keys($monthsFull), array_values($monthsFull), $formatted);
        $formatted = str_replace(array_keys($monthsShort), array_values($monthsShort), $formatted);

        // Convert AM/PM markers to Bengali.
        $formatted = str_replace(['AM', 'PM'], ['পূর্বাহ্ন', 'অপরাহ্ন'], $formatted);

        // Convert ASCII digits to Bengali digits.
        $bn = ['০','১','২','৩','৪','৫','৬','৭','৮','৯'];
        $en = ['0','1','2','3','4','5','6','7','8','9'];
        $formatted = str_replace($en, $bn, $formatted);
    }

    return $formatted;
}

// ---------------------------------------------------------------------------
// Misc helpers shared by controllers
// ---------------------------------------------------------------------------

function slugify(string $text): string
{
    $base = strtolower(trim($text));
    $base = preg_replace('/[^a-z0-9]+/', '-', $base);
    $base = trim($base, '-');
    if ($base === '') {
        return 'item-' . substr(md5($text), 0, 6);
    }
    return $base;
}

// ---------------------------------------------------------------------------
// Bengali → Latin search normalization (romanized-Bengali search)
// ---------------------------------------------------------------------------

/**
 * Transliterate Bengali characters to a coarse Latin approximation so a query
 * typed in English letters ("shorisha") can match Bengali names ("সরিষা").
 * A consonant with no following vowel sign takes the Bengali inherent vowel
 * "o": তেল → "telo", সরিষা → "sorisa". Hasant joins consonants without a
 * vowel (গ্রাম → "gram…"), Bengali digits map to ASCII.
 */
function bn_to_latin(string $text): string
{
    if (!preg_match('/[\x{0980}-\x{09FF}]/u', $text)) {
        return $text; // Fast path: nothing Bengali to transliterate.
    }

    static $map = null;
    if ($map === null) {
        $map = [
            // Independent vowels
            'অ' => 'a',  'আ' => 'a',  'ই' => 'i',  'ঈ' => 'i',  'উ' => 'u',  'ঊ' => 'u',
            'ঋ' => 'ri', 'এ' => 'e',  'ঐ' => 'ai', 'ও' => 'o',  'ঔ' => 'au',
            // Consonants
            'ক' => 'k',  'খ' => 'kh', 'গ' => 'g',  'ঘ' => 'gh', 'ঙ' => 'ng',
            'চ' => 'c',  'ছ' => 'c',  'জ' => 'j',  'ঝ' => 'j',  'ঞ' => 'n',
            'ট' => 't',  'ঠ' => 't',  'ড' => 'd',  'ঢ' => 'd',  'ণ' => 'n',
            'ত' => 't',  'থ' => 't',  'দ' => 'd',  'ধ' => 'd',  'ন' => 'n',
            'প' => 'p',  'ফ' => 'f',  'ব' => 'b',  'ভ' => 'b',  'ম' => 'm',
            'য' => 'y',  'র' => 'r',  'ল' => 'l',
            'শ' => 's',  'ষ' => 's',  'স' => 's',  'হ' => 'h',
            // Nukta letters via \u escapes so the codepoints are unambiguous
            // regardless of how the literals in this file are encoded.
            "\u{09DC}" => 'r', "\u{09DD}" => 'r', "\u{09DF}" => 'y', 'ৎ' => 't',
            // Vowel signs (matras)
            'া' => 'a',  'ি' => 'i',  'ী' => 'i',  'ু' => 'u',  'ূ' => 'u',  'ৃ' => 'ri',
            'ে' => 'e',  'ৈ' => 'ai', 'ো' => 'o',  'ৌ' => 'au', 'ৗ' => 'au',
            // Signs, hasant, nukta (emitted as nothing)
            'ং' => 'ng', 'ঁ' => 'n',  'ঃ' => '',   '্' => '',   '়' => '',
            // Bengali digits
            '০' => '0',  '১' => '1',  '২' => '2',  '৩' => '3',  '৪' => '4',
            '৫' => '5',  '৬' => '6',  '৭' => '7',  '৮' => '8',  '৯' => '9',
        ];
    }

    static $consonants = null;
    if ($consonants === null) {
        $consonants = array_flip([
            'ক', 'খ', 'গ', 'ঘ', 'ঙ', 'চ', 'ছ', 'জ', 'ঝ', 'ঞ', 'ট', 'ঠ', 'ড', 'ঢ', 'ণ',
            'ত', 'থ', 'দ', 'ধ', 'ন', 'প', 'ফ', 'ব', 'ভ', 'ম', 'য', 'র', 'ল', 'শ', 'ষ',
            'স', 'হ', "\u{09DC}", "\u{09DD}", "\u{09DF}", 'ৎ',
        ]);
    }

    static $matras = null;
    if ($matras === null) {
        $matras = array_flip(['া', 'ি', 'ী', 'ু', 'ূ', 'ৃ', 'ে', 'ৈ', 'ো', 'ৌ', 'ৗ']);
    }

    // Canonicalize decomposed nukta letters (ড+়, ঢ+়, য+়) to their single
    // codepoints so both encodings of the same letter hit the same map entry.
    $text = str_replace(
        ["\u{09A1}\u{09BC}", "\u{09A2}\u{09BC}", "\u{09AF}\u{09BC}"],
        ["\u{09DC}", "\u{09DD}", "\u{09DF}"],
        $text
    );

    $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
    $out = '';
    $n = count($chars);
    for ($i = 0; $i < $n; $i++) {
        $c = $chars[$i];
        if (!isset($map[$c])) {
            $out .= $c; // Latin passthrough (letters, spaces, punctuation).
            continue;
        }
        $out .= $map[$c];
        if (isset($consonants[$c])) {
            $next = $chars[$i + 1] ?? '';
            // Inherent "o" unless a vowel sign (matra) or hasant follows.
            if ($next === '' || ($next !== '্' && !isset($matras[$next]))) {
                $out .= 'o';
            }
        }
    }
    return $out;
}

/**
 * Normalize any text into the canonical search-key space. Both the product
 * side (stored in wsit_products.search_key) and the visitor's query pass
 * through this, so spelling variants collapse onto one key: "shorisha",
 * "sorisha", "sorisa" → "sorisa"; Bengali input is transliterated first.
 */
function search_normalize(string $text): string
{
    $text = bn_to_latin($text);
    $text = mb_strtolower($text, 'UTF-8');
    $text = str_replace(
        ['sh', 'ch', 'th', 'kh', 'gh', 'ph', 'bh', 'dh', 'rh', 'jh', 'oo', 'ee', 'aa'],
        ['s',  'c',  't',  'k',  'g',  'f',  'b',  'd',  'r',  'j',  'u',  'i',  'a'],
        $text
    );
    $text = (string)preg_replace('/[^a-z0-9]+/', ' ', $text);
    return trim((string)preg_replace('/\s+/', ' ', $text));
}

/**
 * Canonical search key for a product: names (both locales), slug, SKU and
 * descriptions, normalized into one Latin string the storefront search and
 * the dashboard's search-log filter both LIKE against.
 */
function product_search_key(array $product): string
{
    $parts = [
        $product['name_en'] ?? '',
        $product['name_bn'] ?? '',
        $product['slug'] ?? '',
        $product['sku'] ?? '',
        $product['description_en'] ?? '',
        $product['description_bn'] ?? '',
    ];
    return search_normalize(implode(' ', $parts));
}

function price_display(array $product): array
{
    $price = (float)$product['price'];
    $sale = isset($product['sale_price']) && (float)$product['sale_price'] > 0 ? (float)$product['sale_price'] : null;
    $current = $sale ?? $price;
    $discount = ($sale !== null && $price > 0)
        ? (int)round((($price - $sale) / $price) * 100)
        : 0;
    return ['price' => $price, 'sale' => $sale, 'current' => $current, 'discount' => $discount];
}

/**
 * Active sizes of a product, in the same order the cart uses when it picks a
 * default size (smallest/cheapest first). Cached per request: a product grid
 * asks for the same card price many times.
 */
function product_sizes(int $productId): array
{
    static $cache = [];
    if (!array_key_exists($productId, $cache)) {
        $cache[$productId] = (new \App\Models\wsit_ProductVariant())->forProduct($productId);
    }
    return $cache[$productId];
}

/**
 * Readable name of a product size: its own label when set (bilingual),
 * otherwise derived from the weight — "500 g", "1.5 kg" / "৫০০ গ্রাম".
 */
function variant_label(array $variant, string|null $locale = null): string
{
    $locale = $locale ?? app_locale();
    $primary = $locale === 'bn' ? 'label_bn' : 'label_en';
    $fallback = $locale === 'bn' ? 'label_en' : 'label_bn';

    $label = trim((string)($variant[$primary] ?? ''));
    if ($label === '') {
        $label = trim((string)($variant[$fallback] ?? ''));
    }
    if ($label !== '') {
        return $label;
    }

    $kg = (float)($variant['weight'] ?? 0);
    if ($kg <= 0) {
        return '';
    }
    if ($kg < 1) {
        $grams = (int)round($kg * 1000);
        return $locale === 'bn'
            ? format_number($grams) . ' গ্রাম'
            : $grams . ' g';
    }

    $text = rtrim(rtrim(number_format($kg, 3, '.', ''), '0'), '.');
    return $locale === 'bn'
        ? format_number($text) . ' কেজি'
        : $text . ' kg';
}

function guest_cart(): array
{
    if (!isset($_SESSION['cart'])) {
        $_SESSION['cart'] = [];
    }
    return $_SESSION['cart'];
}

function guest_cart_count(): int
{
    $count = 0;
    foreach (guest_cart() as $item) {
        $count += (int)$item['quantity'];
    }
    return $count;
}

function guest_cart_subtotal(): float
{
    $total = 0.0;
    foreach (guest_cart() as $item) {
        $total += (float)$item['current_price'] * (int)$item['quantity'];
    }
    return $total;
}

// ---------------------------------------------------------------------------
// Payment method configuration helpers
// ---------------------------------------------------------------------------

function payment_methods_config(): array
{
    $default = [
        'cod' => [
            'key'         => 'cod',
            'enabled'     => true,
            'icon'        => '/assets/img/payment-methods/cash-on-delivery.png',
            'title_en'    => 'Cash on Delivery',
            'title_bn'    => 'ক্যাশ অন ডেলিভারি',
            'desc_en'     => 'Pay with cash upon delivery at your doorstep.',
            'desc_bn'     => 'দোরগোড়ায় পণ্য পৌঁছানোর পর নগদে মূল্য পরিশোধ করুন।',
            'account_no'  => '',
            'account_type'=> '',
            'require_trx' => false,
        ],
        'bkash' => [
            'key'         => 'bkash',
            'enabled'     => true,
            'icon'        => '/assets/img/payment-methods/bkash.png',
            'title_en'    => 'bKash',
            'title_bn'    => 'বিকাশ',
            'desc_en'     => 'Send money to our bKash number and enter the transaction ID.',
            'desc_bn'     => 'আমাদের বিকাশ নম্বরে টাকা পাঠিয়ে ট্রানজেকশন আইডি প্রদান করুন।',
            'account_no'  => '',
            'account_type'=> 'personal',
            'require_trx' => true,
        ],
        'nagad' => [
            'key'         => 'nagad',
            'enabled'     => false,
            'icon'        => '/assets/img/payment-methods/nagad.png',
            'title_en'    => 'Nagad',
            'title_bn'    => 'নগদ',
            'desc_en'     => 'Send money to our Nagad number and enter the transaction ID.',
            'desc_bn'     => 'আমাদের নগদ নম্বরে টাকা পাঠিয়ে ট্রানজেকশন আইডি প্রদান করুন।',
            'account_no'  => '',
            'account_type'=> 'personal',
            'require_trx' => true,
        ],
        'rocket' => [
            'key'         => 'rocket',
            'enabled'     => false,
            'icon'        => '/assets/img/payment-methods/rocket.png',
            'title_en'    => 'Rocket',
            'title_bn'    => 'রকেট',
            'desc_en'     => 'Send money to our DBBL Rocket account number.',
            'desc_bn'     => 'আমাদের রকেট অ্যাকাউন্ট নম্বরে টাকা পাঠিয়ে ট্রানজেকশন আইডি দিন।',
            'account_no'  => '',
            'account_type'=> 'personal',
            'require_trx' => true,
        ],
        'bank' => [
            'key'         => 'bank',
            'enabled'     => false,
            'icon'        => '/assets/img/payment-methods/bank-transfer.svg',
            'title_en'    => 'Bank Transfer',
            'title_bn'    => 'ব্যাংক ট্রান্সফার',
            'desc_en'     => 'Direct deposit to our corporate bank account.',
            'desc_bn'     => 'সরাসরি আমাদের ব্যাংক অ্যাকাউন্টে টাকা স্থানান্তর করুন।',
            'bank_name'   => '',
            'account_name'=> '',
            'account_no'  => '',
            'branch_name' => '',
            'routing_no'  => '',
            'require_trx' => false,
        ],
    ];

    try {
        $settingModel = new \App\Models\wsit_Setting();
        $raw = $settingModel->get('payment_methods', '');
        if ($raw === '') {
            return $default;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return $default;
        }
        foreach ($default as $key => $val) {
            if (isset($decoded[$key]) && is_array($decoded[$key])) {
                $default[$key] = array_merge($val, $decoded[$key]);
            }
        }
    } catch (\Throwable $e) {
        // Fallback to default in case of DB connection unavailability during early bootstrap
    }

    return $default;
}

function active_payment_methods(string|null $locale = null): array
{
    $locale = $locale ?? app_locale();
    $all = payment_methods_config();
    $active = [];
    foreach ($all as $key => $method) {
        if (!empty($method['enabled'])) {
            // A mobile wallet must never be offered with an example or empty
            // destination number. Set the real merchant number in the admin.
            if (in_array($key, ['bkash', 'nagad', 'rocket'], true) && trim((string)($method['account_no'] ?? '')) === '') {
                continue;
            }
            $method['title'] = $locale === 'bn' ? ($method['title_bn'] ?: $method['title_en']) : $method['title_en'];
            $method['desc']  = $locale === 'bn' ? ($method['desc_bn'] ?: $method['desc_en']) : $method['desc_en'];
            $active[$key] = $method;
        }
    }
    return $active;
}

/**
 * Get all payment methods for footer display (regardless of enabled status)
 */
function all_payment_methods_for_footer(string|null $locale = null): array
{
    $locale = $locale ?? app_locale();
    $all = payment_methods_config();
    $methods = [];
    foreach ($all as $key => $method) {
        $method['title'] = $locale === 'bn' ? ($method['title_bn'] ?: $method['title_en']) : $method['title_en'];
        $method['desc']  = $locale === 'bn' ? ($method['desc_bn'] ?: $method['desc_en']) : $method['desc_en'];
        $methods[$key] = $method;
    }
    return $methods;
}

function payment_method_label(string $key, string|null $locale = null): string
{
    $locale = $locale ?? app_locale();
    $all = payment_methods_config();
    if (isset($all[$key])) {
        return $locale === 'bn' ? ($all[$key]['title_bn'] ?: $all[$key]['title_en']) : $all[$key]['title_en'];
    }
    return strtoupper($key);
}

// ---------------------------------------------------------------------------
// Shipping method configuration — conditional by locality and cart weight
// ---------------------------------------------------------------------------

/**
 * Admin-managed shipping settings (setting key: `shipping_config`, JSON).
 *
 * Shape:
 *   enabled   — master switch; off = delivery free on every order
 *   free_over — subtotal at/above which every method charges 0 (0 = never)
 *   methods   — list of {id, name_en, name_bn, enabled, base, per_kg,
 *                areas, exclude}
 *                 base/per_kg  → charge = base (first kg) + per_kg × extra kg
 *                 areas        — comma keywords; when set, the method is only
 *                                offered when the entered city matches one
 *                 exclude      — comma keywords; the method is skipped when
 *                                the city matches one
 *
 * Factory default = the shop's published tariff: ৳120 for the first kg
 * inside Dhaka and ৳135 for the first kg everywhere else in Bangladesh,
 * with ৳20 for every extra kg in both cases. No free-delivery threshold,
 * so the tariff applies to every order until the admin saves a different
 * configuration.
 */
function shipping_config(): array
{
    $default = [
        'enabled'   => true,
        'free_over' => 0.0,
        'methods'   => [
            [
                'id'      => 'dhaka',
                'name_en' => 'Inside Dhaka',
                'name_bn' => 'ঢাকার ভিতরে',
                'enabled' => true,
                'base'    => 120.0,
                'per_kg'  => 20.0,
                'areas'   => 'ঢাকা, dhaka',
                'exclude' => '',
            ],
            [
                'id'      => 'outside',
                'name_en' => 'Outside Dhaka',
                'name_bn' => 'ঢাকা ছাড়া সারা বাংলাদেশ',
                'enabled' => true,
                'base'    => 135.0,
                'per_kg'  => 20.0,
                'areas'   => '',
                'exclude' => 'ঢাকা, dhaka',
            ],
        ],
    ];

    try {
        $raw = site_setting('shipping_config');
        if ($raw === '') {
            return $default;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return $default;
        }

        $cfg = [
            'enabled'   => !empty($decoded['enabled']),
            'free_over' => max(0.0, (float)($decoded['free_over'] ?? 0)),
            'methods'   => [],
        ];
        foreach ((array)($decoded['methods'] ?? []) as $m) {
            if (!is_array($m)) {
                continue;
            }
            $cfg['methods'][] = [
                'id'      => trim((string)($m['id'] ?? '')) !== '' ? trim((string)$m['id']) : ('m' . uniqid()),
                'name_en' => trim((string)($m['name_en'] ?? '')),
                'name_bn' => trim((string)($m['name_bn'] ?? '')),
                'enabled' => !empty($m['enabled']),
                'base'    => max(0.0, (float)($m['base'] ?? 0)),
                'per_kg'  => max(0.0, (float)($m['per_kg'] ?? 0)),
                'areas'   => trim((string)($m['areas'] ?? '')),
                'exclude' => trim((string)($m['exclude'] ?? '')),
            ];
        }
        return $cfg;
    } catch (\Throwable) {
        return $default;
    }
}

/**
 * Built-in starting list for the checkout city dropdown: all 64 districts of
 * Bangladesh (bilingual). Used until the list is first saved in the dashboard
 * (Settings → Checkout Cities).
 */
function default_checkout_cities(): array
{
    return [
        // Dhaka division
        ['name_en' => 'Dhaka', 'name_bn' => 'ঢাকা'],
        ['name_en' => 'Gazipur', 'name_bn' => 'গাজীপুর'],
        ['name_en' => 'Kishoreganj', 'name_bn' => 'কিশোরগঞ্জ'],
        ['name_en' => 'Manikganj', 'name_bn' => 'মানিকগঞ্জ'],
        ['name_en' => 'Munshiganj', 'name_bn' => 'মুন্সিগঞ্জ'],
        ['name_en' => 'Narayanganj', 'name_bn' => 'নারায়ণগঞ্জ'],
        ['name_en' => 'Narsingdi', 'name_bn' => 'নরসিংদী'],
        ['name_en' => 'Tangail', 'name_bn' => 'টাঙ্গাইল'],
        ['name_en' => 'Faridpur', 'name_bn' => 'ফরিদপুর'],
        ['name_en' => 'Gopalganj', 'name_bn' => 'গোপালগঞ্জ'],
        ['name_en' => 'Madaripur', 'name_bn' => 'মাদারীপুর'],
        ['name_en' => 'Rajbari', 'name_bn' => 'রাজবাড়ী'],
        ['name_en' => 'Shariatpur', 'name_bn' => 'শরীয়তপুর'],
        // Chattogram division
        ['name_en' => 'Chattogram', 'name_bn' => 'চট্টগ্রাম'],
        ['name_en' => "Cox's Bazar", 'name_bn' => 'কক্সবাজার'],
        ['name_en' => 'Bandarban', 'name_bn' => 'বান্দরবান'],
        ['name_en' => 'Rangamati', 'name_bn' => 'রাঙ্গামাটি'],
        ['name_en' => 'Khagrachhari', 'name_bn' => 'খাগড়াছড়ি'],
        ['name_en' => 'Feni', 'name_bn' => 'ফেনী'],
        ['name_en' => 'Lakshmipur', 'name_bn' => 'লক্ষ্মীপুর'],
        ['name_en' => 'Noakhali', 'name_bn' => 'নোয়াখালী'],
        ['name_en' => 'Cumilla', 'name_bn' => 'কুমিল্লা'],
        ['name_en' => 'Brahmanbaria', 'name_bn' => 'ব্রাহ্মণবাড়িয়া'],
        ['name_en' => 'Chandpur', 'name_bn' => 'চাঁদপুর'],
        // Rajshahi division
        ['name_en' => 'Rajshahi', 'name_bn' => 'রাজশাহী'],
        ['name_en' => 'Joypurhat', 'name_bn' => 'জয়পুরহাট'],
        ['name_en' => 'Naogaon', 'name_bn' => 'নওগাঁ'],
        ['name_en' => 'Natore', 'name_bn' => 'নাটোর'],
        ['name_en' => 'Chapainawabganj', 'name_bn' => 'চাঁপাইনবাবগঞ্জ'],
        ['name_en' => 'Pabna', 'name_bn' => 'পাবনা'],
        ['name_en' => 'Sirajganj', 'name_bn' => 'সিরাজগঞ্জ'],
        ['name_en' => 'Bogura', 'name_bn' => 'বগুড়া'],
        // Khulna division
        ['name_en' => 'Khulna', 'name_bn' => 'খুলনা'],
        ['name_en' => 'Bagerhat', 'name_bn' => 'বাগেরহাট'],
        ['name_en' => 'Satkhira', 'name_bn' => 'সাতক্ষীরা'],
        ['name_en' => 'Jashore', 'name_bn' => 'যশোর'],
        ['name_en' => 'Jhenaidah', 'name_bn' => 'ঝিনাইদহ'],
        ['name_en' => 'Magura', 'name_bn' => 'মাগুরা'],
        ['name_en' => 'Meherpur', 'name_bn' => 'মেহেরপুর'],
        ['name_en' => 'Narail', 'name_bn' => 'নড়াইল'],
        ['name_en' => 'Kushtia', 'name_bn' => 'কুষ্টিয়া'],
        ['name_en' => 'Chuadanga', 'name_bn' => 'চুয়াডাঙ্গা'],
        // Barishal division
        ['name_en' => 'Barishal', 'name_bn' => 'বরিশাল'],
        ['name_en' => 'Patuakhali', 'name_bn' => 'পটুয়াখালী'],
        ['name_en' => 'Bhola', 'name_bn' => 'ভোলা'],
        ['name_en' => 'Pirojpur', 'name_bn' => 'পিরোজপুর'],
        ['name_en' => 'Barguna', 'name_bn' => 'বরগুনা'],
        ['name_en' => 'Jhalokathi', 'name_bn' => 'ঝালকাঠি'],
        // Sylhet division
        ['name_en' => 'Sylhet', 'name_bn' => 'সিলেট'],
        ['name_en' => 'Moulvibazar', 'name_bn' => 'মৌলভীবাজার'],
        ['name_en' => 'Habiganj', 'name_bn' => 'হবিগঞ্জ'],
        ['name_en' => 'Sunamganj', 'name_bn' => 'সুনামগঞ্জ'],
        // Rangpur division
        ['name_en' => 'Rangpur', 'name_bn' => 'রংপুর'],
        ['name_en' => 'Dinajpur', 'name_bn' => 'দিনাজপুর'],
        ['name_en' => 'Thakurgaon', 'name_bn' => 'ঠাকুরগাঁও'],
        ['name_en' => 'Panchagarh', 'name_bn' => 'পঞ্চগড়'],
        ['name_en' => 'Nilphamari', 'name_bn' => 'নীলফামারী'],
        ['name_en' => 'Lalmonirhat', 'name_bn' => 'লালমনিরহাট'],
        ['name_en' => 'Kurigram', 'name_bn' => 'কুড়িগ্রাম'],
        ['name_en' => 'Gaibandha', 'name_bn' => 'গাইবান্ধা'],
        // Mymensingh division
        ['name_en' => 'Mymensingh', 'name_bn' => 'ময়মনসিংহ'],
        ['name_en' => 'Jamalpur', 'name_bn' => 'জামালপুর'],
        ['name_en' => 'Netrokona', 'name_bn' => 'নেত্রকোণা'],
        ['name_en' => 'Sherpur', 'name_bn' => 'শেরপুর'],
    ];
}

/**
 * Checkout city dropdown options (dashboard → Settings → Checkout Cities).
 * Setting absent = the built-in 64 districts; stored empty list = the admin
 * cleared every row (the checkout field then falls back to a text input).
 */
function checkout_cities(): array
{
    try {
        $raw = site_setting('checkout_cities');
        if ($raw === '') {
            return default_checkout_cities();
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return default_checkout_cities();
        }
        $out = [];
        foreach ($decoded as $row) {
            if (!is_array($row)) {
                continue;
            }
            $en = trim((string)($row['name_en'] ?? ''));
            $bn = trim((string)($row['name_bn'] ?? ''));
            if ($en === '' && $bn === '') {
                continue;
            }
            $out[] = ['name_en' => $en, 'name_bn' => $bn];
        }
        return $out;
    } catch (\Throwable) {
        return default_checkout_cities();
    }
}

/**
 * Minimal cache read for the IP-geo helper: APCu when the extension is
 * loaded, otherwise a short-lived JSON file under /var-cache.
 */
function wsit_cache_get(string $key)
{
    if (function_exists('apcu_fetch')) {
        $ok = false;
        $val = apcu_fetch($key, $ok);
        return $ok ? $val : null;
    }

    $file = wsit_cache_path($key);
    if (!is_file($file)) {
        return null;
    }
    $raw = @file_get_contents($file);
    if (!is_string($raw) || $raw === '') {
        return null;
    }
    $data = json_decode($raw, true);
    if (!is_array($data) || !isset($data['exp']) || (int)$data['exp'] < time()) {
        @unlink($file);
        return null;
    }
    return $data['val'] ?? null;
}

/** Write a value to the same cache used by wsit_cache_get(). */
function wsit_cache_set(string $key, $value, int $ttl): void
{
    if (function_exists('apcu_store')) {
        apcu_store($key, $value, $ttl);
        return;
    }

    $dir = dirname(wsit_cache_path($key));
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    @file_put_contents(
        wsit_cache_path($key),
        json_encode(['exp' => time() + $ttl, 'val' => $value]),
        LOCK_EX
    );
}

/** Absolute path of the cache file backing $key. */
function wsit_cache_path(string $key): string
{
    $dir = base_path('var-cache');
    return $dir . DIRECTORY_SEPARATOR . preg_replace('/[^a-z0-9_]/i', '', $key) . '.json';
}

/**
 * Best-effort city guess from the visitor's IP.
 *
 * Order of evidence, cheapest and most reliable first:
 *   1. Edge/CDN geo headers (Cloudflare, Vercel, Fastly) — no network call.
 *   2. A cached GeoIP result for this address (24h), so we call out at most
 *      once per visitor per day.
 *   3. A free public IP-geolocation lookup, short timeout, failure-tolerant.
 *
 * The result is only ever a *default* for the city <select>; the customer can
 * always change it and the POSTed value is authoritative. Returns '' when
 * nothing is known, and always returns the locale's spelling from the
 * configured city list so the value matches an <option>.
 */
function checkout_city_from_ip(): string
{
    // Already resolved this session? Reuse it — the city does not change
    // between two page loads from the same visitor.
    static $resolved = null;
    if ($resolved !== null) {
        return $resolved;
    }
    $resolved = '';

    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    // Behind a proxy the real client address is the first hop in the chain.
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $first = trim(explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        if ($first !== '') {
            $ip = $first;
        }
    }
    if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
        return '';
    }
    // Private/loopback addresses (local dev) carry no geo information.
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
        return '';
    }

    $rawCity = '';

    // 1. Edge headers.
    foreach (['HTTP_CF_IPCITY', 'HTTP_X_VERCEL_IP_CITY', 'HTTP_X_CITY'] as $header) {
        $val = trim((string)($_SERVER[$header] ?? ''));
        if ($val !== '') {
            $rawCity = $val;
            break;
        }
    }

    // 2. Cache, then 3. live lookup.
    if ($rawCity === '') {
        $cacheKey = 'geo_city_' . md5($ip);
        $cached = wsit_cache_get($cacheKey);
        if (is_string($cached)) {
            $rawCity = $cached;
        } else {
            $rawCity = checkout_city_lookup_ip($ip);
            // Cache negatives too (as '') to avoid hammering the API on
            // repeat visits from an address the service cannot resolve.
            wsit_cache_set($cacheKey, $rawCity, 86400);
        }
    }

    if ($rawCity === '') {
        return '';
    }

    // Match against the configured list; unmatched cities fall back to '' so
    // the <select> never receives a value with no option.
    $label = checkout_city_label($rawCity);
    foreach (checkout_cities() as $c) {
        $bn = trim((string)($c['name_bn'] ?? ''));
        $en = trim((string)($c['name_en'] ?? ''));
        if (($bn !== '' && strcasecmp($bn, $label) === 0)
            || ($en !== '' && strcasecmp($en, $label) === 0)) {
            $resolved = app_locale() === 'bn' ? $bn : $en;
            return $resolved;
        }
    }

    return '';
}

/**
 * Locate a CA certificate bundle for outbound HTTPS.
 *
 * Checks php.ini first (the admin may have set curl.cainfo), then the usual
 * per-platform locations. Returns '' when none is found so callers keep the
 * default curl behaviour rather than pointing at a missing file.
 */
function checkout_city_ca_bundle(): string
{
    $candidates = [
        (string)ini_get('curl.cainfo'),
        (string)ini_get('openssl.cafile'),
        base_path('app/config/cacert.pem'),
        base_path('cacert.pem'),
    ];

    if (DIRECTORY_SEPARATOR === '\\') {
        $candidates[] = 'C:\\Windows\\System32\\curl-ca-bundle.crt';
        $candidates[] = 'C:\\ProgramData\\cacert.pem';
    } else {
        $candidates[] = '/etc/ssl/certs/ca-certificates.crt';
        $candidates[] = '/etc/pki/tls/certs/ca-bundle.crt';
        $candidates[] = '/usr/local/etc/openssl/cert.pem';
    }

    foreach ($candidates as $path) {
        if ($path !== '' && is_file($path) && is_readable($path)) {
            return $path;
        }
    }

    return '';
}

/**
 * Ask a public IP-geolocation service for the city of $ip.
 * Returns '' on any failure — this is a convenience, never a hard dependency.
 */
function checkout_city_lookup_ip(string $ip): string
{
    if (!function_exists('curl_init')) {
        return '';
    }

    $url = 'https://ipapi.co/' . rawurlencode($ip) . '/json/';
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 2,
        CURLOPT_CONNECTTIMEOUT => 1,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERAGENT      => 'MethoFresh/1.0 checkout-geo',
    ];

    // Some hosts ship no CA bundle, which makes every HTTPS call fail with
    // "unable to get local issuer certificate". Point curl at one when we can
    // find it, so the lookup works on those hosts too.
    $ca = checkout_city_ca_bundle();
    if ($ca !== '') {
        $opts[CURLOPT_CAINFO] = $ca;
    }

    curl_setopt_array($ch, $opts);
    $body = curl_exec($ch);
    $ok = curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200;

    if (!$ok || !is_string($body) || $body === '') {
        return '';
    }

    $data = json_decode($body, true);
    if (!is_array($data)) {
        return '';
    }
    // ipapi.co returns city names like "Dhaka" and a region of the same name.
    foreach (['city', 'region'] as $field) {
        $val = trim((string)($data[$field] ?? ''));
        if ($val !== '') {
            return $val;
        }
    }
    return '';
}

/**
 * The current locale's spelling of a saved/typed city.
 *
 * Profile and order addresses keep whatever spelling the customer used
 * ("Dhaka" from the English checkout, "ঢাকা" from the Bengali one). The city
 * <select> is built from the locale's spellings, so a Bengali page showing a
 * stored "Dhaka" would not find it among the options and used to append it as
 * a second, Latin entry at the bottom of the list. Mapping the value to the
 * locale first keeps one option per district; a city that is not in the list
 * at all (free-text entry) is returned unchanged.
 */
function checkout_city_label(string $city): string
{    $city = trim($city);
    if ($city === '') {
        return '';
    }

    foreach (checkout_cities() as $c) {
        $bn = trim((string)($c['name_bn'] ?? ''));
        $en = trim((string)($c['name_en'] ?? ''));
        $hit = ($bn !== '' && $bn === $city)
            || ($en !== '' && strcasecmp($en, $city) === 0);
        if (!$hit) {
            continue;
        }
        $label = app_locale() === 'bn' ? $bn : $en;
        return $label !== '' ? $label : $city;
    }

    return $city;
}

/** Dropdown value → every spelling of that district ([bn, en]) — for the JS preview. */
function checkout_city_alts(): array
{
    $map = [];
    foreach (checkout_cities() as $c) {
        $pair = [];
        foreach (['name_bn', 'name_en'] as $field) {
            $v = trim((string)$c[$field]);
            if ($v !== '' && !in_array($v, $pair, true)) {
                $pair[] = $v;
            }
        }
        foreach ($pair as $val) {
            $map[$val] = $pair;
        }
    }
    return $map;
}

/**
 * The entered city plus its BN/EN counterparts from the dropdown list —
 * so shipping keywords written in the other language still match.
 */
function checkout_city_spellings(string $city): array
{
    $spellings = [mb_strtolower(trim($city))];
    $entered = trim($city);
    if ($entered !== '') {
        foreach (checkout_cities() as $c) {
            $bn = trim((string)$c['name_bn']);
            $en = trim((string)$c['name_en']);
            $hit = ($bn !== '' && strcasecmp($bn, $entered) === 0)
                || ($en !== '' && strcasecmp($en, $entered) === 0);
            if (!$hit) {
                continue;
            }
            foreach ([$bn, $en] as $s) {
                $low = mb_strtolower($s);
                if ($s !== '' && !in_array($low, $spellings, true)) {
                    $spellings[] = $low;
                }
            }
            break;
        }
    }
    return $spellings;
}

/** Does the entered city match any comma-separated keyword? (case-insensitive)
 * Cities from the dropdown also match via their other-language spelling —
 * "Dhaka" hits a "ঢাকা" keyword and vice versa. */
function shipping_city_matches(string $city, string $keywords): bool
{
    if (trim($city) === '' || trim($keywords) === '') {
        return false;
    }
    $spellings = checkout_city_spellings($city);
    foreach (explode(',', $keywords) as $keyword) {
        $keyword = mb_strtolower(trim($keyword));
        if ($keyword === '') {
            continue;
        }
        foreach ($spellings as $spelling) {
            if (mb_strpos($spelling, $keyword) !== false) {
                return true;
            }
        }
    }
    return false;
}

/**
 * Is this method offered for the given city? A null city means "locality
 * unknown" (cart page estimate) → only the enabled flag is checked.
 */
function shipping_method_available(array $method, ?string $city): bool
{
    if (empty($method['enabled'])) {
        return false;
    }
    if ($city === null) {
        return true;
    }
    $areas = (string)($method['areas'] ?? '');
    if (trim($areas) !== '' && !shipping_city_matches($city, $areas)) {
        return false;
    }
    $exclude = (string)($method['exclude'] ?? '');
    if (trim($exclude) !== '' && shipping_city_matches($city, $exclude)) {
        return false;
    }
    return true;
}

/** Enabled methods (master switch on) available for the city — [] = free. */
function shipping_available_methods(?string $city = null): array
{
    $cfg = shipping_config();
    if (!$cfg['enabled']) {
        return [];
    }
    $available = [];
    foreach ($cfg['methods'] as $method) {
        if (shipping_method_available($method, $city)) {
            $available[] = $method;
        }
    }
    return $available;
}

/**
 * Charge for one method: `base` covers the first kg, `per_kg` is added for
 * every kg after it (a cart with no weight costs just `base`). 0 when the
 * subtotal is at/above the free-delivery threshold.
 */
function shipping_method_charge(array $method, float $subtotal, float $weight, float|null $freeOver = null): float
{
    $freeOver = $freeOver ?? shipping_config()['free_over'];
    if ($freeOver > 0 && $subtotal >= $freeOver) {
        return 0.0;
    }
    return round(max(0.0, (float)$method['base'] + (float)$method['per_kg'] * max(0.0, $weight - 1.0)), 2);
}

/**
 * Human-readable breakdown of a delivery charge, shown under the option at
 * checkout — "প্রথম কেজি ১২০ টাকা + ৩ কেজি × ২০ টাকা" / "First kg ৳120 + 3 kg
 * × ৳20". Values mirror shipping_method_charge() exactly, so the line always
 * adds up to the price beside it. Empty when the free-delivery threshold
 * zeroes the charge (there is nothing to break down).
 */
function shipping_breakdown(array $method, float $weight, float $subtotal = 0.0, float|null $freeOver = null): string
{
    $freeOver = $freeOver ?? shipping_config()['free_over'];
    if ($freeOver > 0 && $subtotal >= $freeOver) {
        return '';
    }

    $plain = static function (float $value): string {
        $out = rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
        return $out === '' ? '0' : $out;
    };
    $money = static function (float $value) use ($plain): string {
        return app_locale() === 'bn'
            ? format_number($plain($value)) . ' টাকা'
            : '৳' . $plain($value);
    };

    $out = trans('ship_first_kg') . ' ' . $money((float)($method['base'] ?? 0));
    $extra = max(0.0, $weight - 1.0);
    if ($extra > 0) {
        $out .= ' + ' . format_number($plain($extra)) . ' ' . trans('ship_kg')
            . ' × ' . $money((float)($method['per_kg'] ?? 0));
    }

    return $out;
}

/** Total weight (kg) of the guest cart — items carry `weight` after hydration. */
function cart_total_weight(): float
{
    $weight = 0.0;
    foreach (guest_cart() as $item) {
        $weight += (float)($item['weight'] ?? 0) * max(1, (int)($item['quantity'] ?? 1));
    }
    return round($weight, 3);
}

/** Method name in the given (or current) locale, falling back to the other language. */
function shipping_method_name(array $method, string|null $locale = null): string
{
    $locale = $locale ?? app_locale();
    $en = trim((string)($method['name_en'] ?? ''));
    $bn = trim((string)($method['name_bn'] ?? ''));
    if ($locale === 'bn') {
        return $bn !== '' ? $bn : ($en !== '' ? $en : trans('shipping'));
    }
    return $en !== '' ? $en : ($bn !== '' ? $bn : trans('shipping'));
}

/** Whether a string contains Bengali script (used to pick the right language). */
function has_bengali_text(string $value): bool
{
    return preg_match('/[\x{0980}-\x{09FF}]/u', $value) === 1;
}

/**
 * Label of the shipping method saved on an order, in the given locale.
 *
 * Orders store the method name in the language the customer ordered in, so an
 * English dashboard would otherwise show the Bengali label of a Bengali order.
 */
function shipping_method_label(string|null $stored, string|null $locale = null): string
{
    $stored = trim((string)$stored);
    if ($stored === '') {
        return '';
    }
    $locale = $locale ?? app_locale();
    foreach (shipping_config()['methods'] as $method) {
        foreach (['name_en', 'name_bn'] as $field) {
            if (mb_strtolower(trim((string)($method[$field] ?? ''))) === mb_strtolower($stored)) {
                return shipping_method_name($method, $locale);
            }
        }
    }
    return $stored;
}

/**
 * Product line names for an order item in the given locale.
 *
 * Orders placed on the Bengali storefront wrote the Bengali product title into
 * `product_name` as well, so the stored pair can hold the same language twice.
 * The live product row (name_en / name_bn) fills in the missing language.
 *
 * @return array{0:string,1:string} primary and secondary label, secondary may be ''
 */
function order_item_names(array $item, array|null $product = null, string|null $locale = null): array
{
    $locale = $locale ?? app_locale();
    $en = trim((string)($item['product_name'] ?? ''));
    $bn = trim((string)($item['product_name_bn'] ?? ''));

    // Keep the chosen size suffix (" — 1 kg") when the base name is replaced.
    $baseBn = trim((string)($product['name_bn'] ?? ''));
    $suffix = ($baseBn !== '' && $bn !== '' && str_starts_with($bn, $baseBn))
        ? mb_substr($bn, mb_strlen($baseBn))
        : '';

    $productEn = trim((string)($product['name_en'] ?? ''));
    $productBn = trim((string)($product['name_bn'] ?? ''));
    if ($productEn !== '' && ($en === '' || has_bengali_text($en))) {
        $en = $productEn . $suffix;
    }
    if ($productBn !== '' && ($bn === '' || !has_bengali_text($bn))) {
        $bn = $productBn . $suffix;
    }

    if ($locale === 'bn') {
        $primary = $bn !== '' ? $bn : $en;
        $secondary = $primary === $bn ? $en : $bn;
    } else {
        $primary = $en !== '' ? $en : $bn;
        $secondary = $primary === $en ? $bn : $en;
    }

    return [$primary, $secondary === $primary ? '' : $secondary];
}

/** Two-line item label (name plus a small second language) for e-mail tables. */
function order_item_name_html(array $item, string|null $locale = null): string
{
    [$primary, $secondary] = order_item_names($item, null, $locale);
    $html = e($primary);
    if ($secondary !== '') {
        $html .= '<br><span style="font-size:11px;color:#888;">' . e($secondary) . '</span>';
    }
    return $html;
}

/** The address all storefront mail is sent from and replies to. */
function mail_from_address(): string
{
    $email = trim((string)site_setting('contact_email', 'support@methofresh.com'));
    return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : 'support@methofresh.com';
}

/**
 * RFC 5322 `Date:` value. PHP's mail() omits the header, and its absence is a
 * spam signal — so every message we build carries an explicit one.
 */
function mail_rfc_date(): string
{
    return date('D, j M Y H:i:s O');
}

/**
 * Unique `Message-ID:` value rooted in the sending domain. Missing Message-ID
 * is a strong spam signal, so the header is always emitted.
 *
 * The domain part must be the sending domain, never the machine's hostname:
 * on shared hosting that is the node (ssh-node-gb.lhr.stackcp.net), and a
 * Message-ID for an unrelated domain is itself a spam signal.
 */
function mail_message_id(): string
{
    $domain = mail_domain();
    return '<' . bin2hex(random_bytes(16)) . '.' . time() . '@' . $domain . '>';
}

/** The domain all storefront mail is sent from, taken from the From address. */
function mail_domain(): string
{
    $from = mail_from_address();
    if (preg_match('/@([A-Za-z0-9.-]+)$/', $from, $m)) {
        return $m[1];
    }
    return 'methofresh.com';
}

/** Default port usable for authenticated submission. */
function mf_smtp_default_port(): int
{
    return 465;
}

/**
 * How outbound mail is submitted, as configured in the dashboard.
 *
 * The host's default transport is a shared sendmail relay that accepts mail
 * from PHP and then drops it, so the storefront has to submit through the
 * mailbox provider's authenticated SMTP endpoint instead.
 *
 * @return array{enabled: bool, host: string, port: int, secure: string, username: string, password: string}
 */
function mf_smtp_settings(): array
{
    $secure = strtolower(site_setting('smtp_secure', 'ssl'));
    if (!in_array($secure, ['ssl', 'tls', 'none'], true)) {
        $secure = 'ssl';
    }
    $port = (int)site_setting('smtp_port', (string)mf_smtp_default_port());
    if ($port < 1 || $port > 65535) {
        $port = mf_smtp_default_port();
    }
    return [
        'enabled'  => site_setting('smtp_enabled', '0') === '1',
        'host'     => site_setting('smtp_host', 'smtp.gmail.com'),
        'port'     => $port,
        'secure'   => $secure,
        'username' => site_setting('smtp_username', ''),
        // Gmail shows App Passwords in four spaced groups; the spaces are only
        // for reading and break AUTH, so they are dropped here.
        'password' => preg_replace('/\s+/', '', site_setting('smtp_password', '')),
    ];
}

/**
 * The address storefront mail is sent from.
 *
 * Gmail and most providers reject, or rewrite, a message whose From header is
 * not an address the authenticated account owns, so once SMTP is on the login
 * address wins over the public contact address.
 */
function mf_smtp_from_address(): string
{
    $username = trim(mf_smtp_settings()['username']);
    return filter_var($username, FILTER_VALIDATE_EMAIL) ? $username : mail_from_address();
}

/** True when every value authenticated SMTP submission needs is present. */
function mf_smtp_configured(): bool
{
    $config = mf_smtp_settings();
    return $config['enabled']
        && $config['host'] !== ''
        && $config['username'] !== ''
        && $config['password'] !== '';
}

/**
 * Submit one message over authenticated SMTP.
 *
 * Hand-rolled rather than a library: the project ships no mail dependency and
 * this only needs EHLO, optional STARTTLS, AUTH LOGIN, MAIL, RCPT and DATA.
 * Returns false and fills $error instead of throwing, because every caller of
 * this mail path is best-effort.
 */
function mf_smtp_send(string $to, string $from, array $headers, string $body, ?string &$error = null): bool
{
    $error = null;
    $config = mf_smtp_settings();
    $host = $config['host'];
    $timeout = 20;

    $context = stream_context_create([
        'ssl' => [
            'SNI_enabled'      => true,
            'peer_name'        => $host,
            'verify_peer'      => true,
            'verify_peer_name' => true,
        ],
    ]);

    $scheme = $config['secure'] === 'ssl' ? 'ssl' : 'tcp';
    $socket = @stream_socket_client(
        $scheme . '://' . $host . ':' . $config['port'],
        $errno,
        $errstr,
        $timeout,
        STREAM_CLIENT_CONNECT,
        $context
    );
    if (!is_resource($socket)) {
        $error = 'connect to ' . $host . ':' . $config['port'] . ' failed: ' . $errstr;
        return false;
    }
    stream_set_timeout($socket, $timeout);

    // Read one (possibly multi-line) reply and require one of $codes.
    $reply = static function (array $codes, string $stage) use ($socket, &$error): bool {
        $raw = '';
        while (($line = fgets($socket, 2048)) !== false) {
            $raw .= $line;
            $trimmed = rtrim($line, "\r\n");
            if (strlen($trimmed) < 4 || $trimmed[3] !== '-') {
                break;
            }
        }
        if ($raw === '') {
            $error = $stage . ': server closed the connection';
            return false;
        }
        $code = (int)substr(ltrim($raw), 0, 3);
        if (!in_array($code, $codes, true)) {
            $error = $stage . ': ' . trim($raw);
            return false;
        }
        return true;
    };
    $send = static function (string $line) use ($socket): void {
        fwrite($socket, $line . "\r\n");
    };
    $finish = static function (bool $ok) use ($socket): bool {
        @fwrite($socket, "QUIT\r\n");
        @fclose($socket);
        return $ok;
    };

    if (!$reply([220], 'greeting')) {
        return $finish(false);
    }

    $send('EHLO ' . mail_domain());
    if (!$reply([250], 'EHLO')) {
        return $finish(false);
    }

    if ($config['secure'] === 'tls') {
        $send('STARTTLS');
        if (!$reply([220], 'STARTTLS')) {
            return $finish(false);
        }
        if (!@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            $error = 'STARTTLS: encryption could not be negotiated';
            return $finish(false);
        }
        $send('EHLO ' . mail_domain());
        if (!$reply([250], 'EHLO after STARTTLS')) {
            return $finish(false);
        }
    }

    if ($config['username'] !== '') {
        $send('AUTH LOGIN');
        if (!$reply([334], 'AUTH LOGIN')) {
            return $finish(false);
        }
        $send(base64_encode($config['username']));
        if (!$reply([334], 'AUTH username')) {
            return $finish(false);
        }
        $send(base64_encode($config['password']));
        if (!$reply([235], 'AUTH password')) {
            // Google answers a normal account password with 534-5.7.9 and a
            // link to App Passwords; name the step instead of only relaying it.
            if (preg_match('/5\.7\.9|Application-specific password/i', (string)$error)) {
                $error .= '\n' . 'Gmail needs an App Password, not the account password: turn on 2-Step Verification, then create one under Google Account > Security > App passwords and save it here.';
            }
            return $finish(false);
        }
    }

    $send('MAIL FROM:<' . $from . '>');
    if (!$reply([250], 'MAIL FROM')) {
        return $finish(false);
    }
    $send('RCPT TO:<' . $to . '>');
    if (!$reply([250, 251], 'RCPT TO')) {
        return $finish(false);
    }
    $send('DATA');
    if (!$reply([354], 'DATA')) {
        return $finish(false);
    }

    $message = implode("\r\n", $headers) . "\r\n\r\n" . $body;
    // A body line that starts with "." would otherwise end the message early.
    $message = preg_replace('/^\./m', '..', $message);
    $send(rtrim($message, "\r\n") . "\r\n.");
    if (!$reply([250], 'message body')) {
        return $finish(false);
    }

    return $finish(true);
}

/**
 * Strip HTML down to a readable plain-text alternative. Spam filters penalise
 * HTML-only mail, so every HTML message ships a text/plain part alongside it.
 */
function mail_html_to_text(string $html): string
{
    $text = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', '', $html);
    $text = preg_replace('#<br\s*/?>#i', "\n", $text);
    // Cells become tab-separated so a row reads as a line, not stacked words.
    $text = preg_replace('#</t[dh]>#i', "\t", $text);
    $text = preg_replace('#</(p|div|tr|table|h[1-6]|li)>#i', "\n", $text);
    $text = strip_tags($text);
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = str_replace("\xc2\xa0", ' ', $text);
    $text = preg_replace('/[ \t]+/', ' ', $text);
    $text = preg_replace('/ *\n */', "\n", $text);
    $text = preg_replace('/\t+/', "\t", $text);
    $text = preg_replace('/\n{3,}/', "\n\n", $text);
    return trim($text);
}

/**
 * Encode one MIME header value, folding long ASCII runs so no line exceeds the
 * RFC 2047 / 5322 limits (long Subjects otherwise get truncated or garbled).
 */
function mail_encode_header(string $value): string
{
    $value = trim(str_replace(["\r", "\n"], ' ', $value));
    if ($value === '') {
        return '';
    }
    if (preg_match('/[\x80-\xFF]/', $value)) {
        return '=?UTF-8?B?' . base64_encode($value) . '?=';
    }
    return preg_replace('/(.{76})(?=.)/', "$1\r\n ", $value);
}

/**
 * Single place that builds and sends storefront mail.
 *
 * Adds the headers PHP's mail() leaves out (Date, Message-ID), sends a
 * multipart/alternative body when HTML is supplied, and adds List-Unsubscribe
 * for bulk/marketing mail. Every caller is best-effort: this returns false
 * instead of throwing so a mail failure can never break a request.
 *
 * @param string        $to      Recipient address.
 * @param string        $subject Subject line, encoded as needed.
 * @param string        $html    HTML body, or '' for a plain-text message.
 * @param string        $text    Plain-text body; derived from $html when ''.
 * @param string        $replyTo Reply-To address, ignored when not valid.
 * @param string        $from    From address; defaults to the storefront's.
 * @param string[]|null $unsub   Endpoints for List-Unsubscribe, or null.
 * @param bool          $auto    Mark as machine-generated automatic mail.
 * @param string|null   $error   Set to the transport's failure reason when false is returned.
 */
function mf_send_mail(
    string $to,
    string $subject,
    string $html = '',
    string $text = '',
    string $replyTo = '',
    string $from = '',
    ?array $unsub = null,
    bool $auto = true,
    ?string &$error = null
): bool {
    $error = null;
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
        $from = mail_from_address();
    }

    if (mf_smtp_configured()) {
        $from = mf_smtp_from_address();
    }

    $html = trim($html);
    $text = trim($text);
    if ($text === '' && $html !== '') {
        $text = mail_html_to_text($html);
    }
    if ($text === '') {
        $text = trim(strip_tags($html));
    }
    if ($text === '') {
        return false;
    }

    $hasHtml = $html !== '';

    $headers = [];
    $headers[] = 'From: ' . mail_encode_header(app_name()) . ' <' . $from . '>';
    if (filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
        $headers[] = 'Reply-To: <' . $replyTo . '>';
    }
    $headers[] = 'Date: ' . mail_rfc_date();
    $headers[] = 'Message-ID: ' . mail_message_id();
    $headers[] = 'MIME-Version: 1.0';
    $headers[] = 'X-Mailer: PHP/' . phpversion();
    if ($auto) {
        // Marks this as machine-generated correspondence (RFC 3834) rather
        // than bulk mail, which is what order and contact messages are.
        // Deliberately NOT Precedence: bulk — on transactional mail that
        // works against delivery and is itself treated as a spam signal.
        $headers[] = 'Auto-Submitted: auto-generated';
    }
    if ($unsub !== null && $unsub) {
        $wrapped = [];
        foreach ($unsub as $endpoint) {
            $endpoint = trim((string)$endpoint);
            if ($endpoint === '') {
                continue;
            }
            // Tolerate callers that already supplied the angle brackets.
            $wrapped[] = ($endpoint[0] === '<') ? $endpoint : '<' . $endpoint . '>';
        }
        if ($wrapped) {
            $headers[] = 'List-Unsubscribe: ' . implode(', ', $wrapped);
        }
    }

    if ($hasHtml) {
        // text/plain first, as RFC 2046 says the least-faithful part goes first.
        $boundary = '=_mf_' . bin2hex(random_bytes(12));
        $headers[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';

        $body = "--{$boundary}\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($text), 76, "\r\n") . "\r\n"
                . "--{$boundary}\r\n"
                . "Content-Type: text/html; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($html), 76, "\r\n") . "\r\n"
                . "--{$boundary}--";
    } else {
        $headers[] = 'Content-Type: text/plain; charset=UTF-8';
        $headers[] = 'Content-Transfer-Encoding: base64';
        $body = chunk_split(base64_encode($text), 76, "\r\n");
    }

    $subject = mail_encode_header($subject);

    // No $additional_params: the host's sendmail wrapper does not tolerate
     // envelope flags (-f/-r) and fails the whole call with them, so the
     // message is sent with mail() defaults. Deliverability comes from the
     // headers above plus DKIM at the mail host, not from the envelope.
    if (mf_smtp_configured()) {
        // The envelope sender must be the authenticated mailbox: providers
        // reject, or silently drop, mail submitted for a sender the login is
        // not allowed to use.
        $smtpHeaders = array_merge(['To: <' . $to . '>', 'Subject: ' . $subject], $headers);
        $smtpError = null;
        if (mf_smtp_send($to, mf_smtp_settings()['username'], $smtpHeaders, $body, $smtpError)) {
            error_log('[MAIL] smtp send to ' . $to . ': OK', 0);
            return true;
        }
        $error = $smtpError;
        error_log('[MAIL] smtp send to ' . $to . ': FAILED - ' . $smtpError, 0);
        return false;
    }

    $result = @mail($to, $subject, $body, implode("\r\n", $headers));
    error_log('[MAIL] send to ' . $to . ': ' . ($result ? 'OK (sendmail, no SMTP configured)' : 'FAILED'), 0);
    if (!$result) {
        $error = 'the sendmail transport is not available or was rejected';
    }
    return $result;
}

/**
 * "Set your password" link for an account that was created automatically
 * when the customer placed an order.
 *
 * The customer never chose a password (a random one is stored that nobody
 * knows), so this is how they get one. It reuses the same one-time token
 * store as the forgot-password flow, but with a longer lifetime because it
 * travels with an order confirmation the customer may open days later.
 *
 * Returns null when the token cannot be issued - a missing link must never
 * break the order it belongs to.
 */
function account_setup_link(int $userId, int $hours = 168): ?string
{
    if ($userId <= 0) {
        return null;
    }
    try {
        $token = bin2hex(random_bytes(32));
        (new \App\Models\wsit_PasswordReset())->issue($userId, hash('sha256', $token), $hours);
        $baseUrl = rtrim((string)config('app.base_url', ''), '/');
        return $baseUrl . '/' . app_locale() . '/reset-password?token=' . rawurlencode($token);
    } catch (\Throwable) {
        return null;
    }
}

/**
 * Resolve the icon of a payment method for display.
 *
 * The stored value is either a path to an image (a bundled asset under
 * public/assets/, or an uploaded custom icon) or literal text such as an
 * emoji. Returns ['type' => 'img'|'text', 'src' => ...] so a view never
 * prints a file path as if it were text.
 *
 * An uploaded custom icon wins over the bundled one.
 */
function payment_method_icon(array $method): array
{
    $custom = trim((string)($method['custom_icon'] ?? ''));
    if ($custom !== '' && file_exists(public_path($custom))) {
        return ['type' => 'img', 'src' => public_url(ltrim($custom, '/'))];
    }

    $icon = trim((string)($method['icon'] ?? ''));
    if ($icon !== '' && str_starts_with($icon, '/')) {
        // A path to an image. Resolve it against the site root so it also
        // works when the shop lives in a sub folder.
        return ['type' => 'img', 'src' => public_url(ltrim($icon, '/'))];
    }

    return $icon !== '' ? ['type' => 'text', 'src' => $icon] : ['type' => 'text', 'src' => '💳'];
}

/**
 * Generate a strong random password for an account that is created for the
 * customer automatically when they order.
 *
 * At least 12 characters, always containing a lower-case letter, an upper-
 * case letter, a digit and a symbol. Ambiguous characters (l, I, O, 0, 1)
 * are left out so the password can be read out or copied from an e-mail
 * without confusion, and the symbols are limited to ones that survive being
 * pasted around (no quotes, slashes or backslashes).
 *
 * random_int() is a CSPRNG, so the result is not predictable.
 */
function mf_generate_password(int $length = 14): string
{
    $length = max(12, min(64, $length));

    $lower   = 'abcdefghijkmnopqrstuvwxyz';
    $upper   = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    $digits  = '23456789';
    $symbols = '!@#%*+-_=?';
    $all     = $lower . $upper . $digits . $symbols;

    $pick = static function (string $set): string {
        return $set[random_int(0, strlen($set) - 1)];
    };

    // One of each class first, so the password always has all four.
    $chars = [$pick($lower), $pick($upper), $pick($digits), $pick($symbols)];
    for ($i = count($chars); $i < $length; $i++) {
        $chars[] = $pick($all);
    }

    // Fisher-Yates with a CSPRNG, so the class of each position is not
    // predictable either.
    for ($i = count($chars) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
    }

    return implode('', $chars);
}

/**
 * Create the customer's account automatically when they place an order.
 *
 * On by default: a guest order with an e-mail that has no account creates
 * one, so the customer never has to register and their order history
 * follows them.
 */
function auto_create_account_on_order(): bool
{
    return site_setting('auto_create_account_on_order', '1') !== '0';
}

/**
 * Ask a customer who already has an account to sign in before ordering.
 *
 * Off by default: the order is simply attached to the existing account.
 * Turn it on to make one e-mail address behave as exactly one customer.
 */
function require_login_for_existing_account(): bool
{
    return site_setting('require_login_for_existing_account', '0') === '1';
}

function send_order_status_email(array $order, string $oldStatus, string $newStatus): bool
{
    $email = trim((string)($order['shipping_email'] ?? ''));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $siteName = app_name();
    $locale = app_locale();
    $statusLabels = [
        'pending'     => $locale === 'bn' ? 'পেন্ডিং' : 'Pending',
        'processing'  => $locale === 'bn' ? 'প্রসেসিং' : 'Processing',
        'shipped'     => $locale === 'bn' ? 'শিপড' : 'Shipped',
        'delivered'   => $locale === 'bn' ? 'ডেলিভারড' : 'Delivered',
        'cancelled'   => $locale === 'bn' ? 'ক্যান্সেলড' : 'Cancelled',
    ];

    $itemsHtml = '';
    foreach (($order['items'] ?? []) as $item) {
        $itemsHtml .= '<tr>
            <td style="padding:8px 12px;border-bottom:1px solid #E3E8E3;font-size:13px;color:#444;">' . order_item_name_html($item, $locale) . '</td>
            <td style="padding:8px 12px;border-bottom:1px solid #E3E8E3;font-size:13px;color:#444;text-align:center;">' . e(format_number((int)$item['quantity'])) . '</td>
            <td style="padding:8px 12px;border-bottom:1px solid #E3E8E3;font-size:13px;color:#444;text-align:right;">' . e(format_price((float)$item['total'])) . '</td>
        </tr>';
    }

    $subject = '[' . $siteName . '] ' . ($locale === 'bn' ? 'আপনার অর্ডারের স্ট্যাটাস পরিবর্তন' : 'Your Order Status Has Been Updated') . ' — ' . e($order['order_number']);

    $oldLabel = $statusLabels[$oldStatus] ?? $oldStatus;
    $newLabel = $statusLabels[$newStatus] ?? $newStatus;

    $body = '
    <div style="font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica, Arial, sans-serif; margin:0; padding:24px 12px; background:#EEF2EE;">
        <div style="max-width:600px; margin:0 auto; box-sizing:border-box; background:#11301A; color:#fff; padding:14px 28px; border-radius:14px 14px 0 0; font-size:17px; font-weight:bold; letter-spacing:0.02em;">
            ' . e($siteName) . '
        </div>
        <div style="max-width:600px; margin:0 auto; box-sizing:border-box; border:1px solid #DDE4DD; border-top:none; padding:28px; background:#fff; border-radius:0 0 14px 14px;">
            <p style="font-size:15px; color:#333; margin:0 0 16px;">' . sprintf(
                $locale === 'bn' ? 'আপনার অর্ডার %s এর স্ট্যাটাস পরিবর্তন হয়েছে।' : 'Your order %s status has been updated.',
                '<strong>' . e($order['order_number']) . '</strong>'
            ) . '</p>

            <div style="background:#F1F6F2; border:1px solid #D5E1D7; border-left:4px solid #11301A; border-radius:8px; padding:14px 18px; margin-bottom:22px;">
                <p style="font-size:13px; color:#555; margin:0 0 4px;">' . ($locale === 'bn' ? 'পূর্ববর্তী স্ট্যাটাস' : 'Previous Status') . ': <strong>' . e($oldLabel) . '</strong></p>
                <p style="font-size:13px; color:#555; margin:0;">' . ($locale === 'bn' ? 'নতুন স্ট্যাটাস' : 'New Status') . ': <strong style="color:#11301A;">' . e($newLabel) . '</strong></p>
            </div>

            <h2 style="font-size:12px; color:#11301A; margin:0 0 10px; font-weight:700; text-transform:uppercase; letter-spacing:0.08em;">' . ($locale === 'bn' ? 'অর্ডার আইটেম' : 'Order Items') . '</h2>
            <table style="width:100%; border-collapse:collapse; margin-bottom:20px;">
                <thead>
                    <tr style="background:#F2F5F2;">
                        <th style="padding:8px 12px; text-align:left; font-size:12px; color:#6B7A70; border-bottom:2px solid #E3E8E3; text-transform:uppercase;">' . ($locale === 'bn' ? 'পণ্য' : 'Item') . '</th>
                        <th style="padding:8px 12px; text-align:center; font-size:12px; color:#6B7A70; border-bottom:2px solid #E3E8E3; text-transform:uppercase;">' . ($locale === 'bn' ? 'পরিমাণ' : 'Qty') . '</th>
                        <th style="padding:8px 12px; text-align:right; font-size:12px; color:#6B7A70; border-bottom:2px solid #E3E8E3; text-transform:uppercase;">' . ($locale === 'bn' ? 'মোট' : 'Total') . '</th>
                    </tr>
                </thead>
                <tbody>' . $itemsHtml . '</tbody>
            </table>

            <p style="font-size:14px; color:#333; margin:0 0 4px; text-align:right;">
                <strong>' . ($locale === 'bn' ? 'মোট মূল্য:' : 'Grand Total:') . '</strong> ' . e(format_price((float)$order['total'])) . '
            </p>

            <hr style="border:none; border-top:1px solid #E3E8E3; margin:20px 0;">

            <p style="font-size:12px; color:#8A968D; margin:0;">
                ' . ($locale === 'bn' ? 'এই ইমেইলটি MethoFresh থেকে পাঠানো হয়েছে। আপনার প্রশ্নের জন্য ' : 'This email was sent by ' . $siteName . '. For any questions, please contact ') . '<a href="mailto:support@methofresh.com" style="color:#11301A;">support@methofresh.com</a>.
            </p>
        </div>
    </div>';

    // Envelope sender = published From address, so bounces and SPF test the
    // same domain. -f is not offered here: $email is the envelope recipient.
    return mf_send_mail($email, $subject, $body, '', 'support@methofresh.com');
}

/**
 * Order confirmation for the customer, sent the moment checkout succeeds.
 *
 * Distinct from send_order_status_email(), which only fires when an admin
 * moves the order off `pending`; without this, a customer who just bought
 * something hears nothing at all. Best effort — returns false rather than
 * throwing so a mail failure can never affect checkout.
 */
/**
 * Order confirmation to the customer.
 *
 * $setupLink is a "set your own password" link, used for an account that
 * exists but has no password yet.
 *
 * $credentials carries the sign-in details of an account that was just
 * created for this order: ['email' => ..., 'password' => ...]. They are
 * only ever delivered here, by e-mail.
 */
function send_customer_order_confirmation_email(array $order, ?string $setupLink = null, ?array $credentials = null): bool
{
    $email = trim((string)($order['shipping_email'] ?? ''));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $mail = order_confirmation_mail($order, $setupLink, $credentials);
    return mf_send_mail($email, $mail['subject'], $mail['body'], '', 'support@methofresh.com');
}

/**
 * Subject and HTML body of the customer order confirmation.
 *
 * Kept apart from the sender so the layout can be inspected without
 * actually mailing anything.
 */
function order_confirmation_mail(array $order, ?string $setupLink = null, ?array $credentials = null): array
{
    $siteName = app_name();
    $locale = app_locale();

    $itemsHtml = '';
    foreach (($order['items'] ?? []) as $item) {
        $itemsHtml .= '<tr>
            <td style="padding:8px 12px;border-bottom:1px solid #E3E8E3;font-size:13px;color:#444;">' . order_item_name_html($item, $locale) . '</td>
            <td style="padding:8px 12px;border-bottom:1px solid #E3E8E3;font-size:13px;color:#444;text-align:center;">' . e(format_number((int)$item['quantity'])) . '</td>
            <td style="padding:8px 12px;border-bottom:1px solid #E3E8E3;font-size:13px;color:#444;text-align:right;">' . e(format_price((float)$item['total'])) . '</td>
        </tr>';
    }

    $orderNumber = (string)($order['order_number'] ?? '');
    $subject = '[' . $siteName . '] ' . ($locale === 'bn' ? 'অর্ডার নিশ্চিত হয়েছে' : 'Order Confirmed') . ' — ' . $orderNumber;

    $row = static function (string $label, string $value): string {
        if (trim($value) === '') {
            return '';
        }
        return '<tr>'
            . '<td style="padding:6px 12px;border-bottom:1px solid #E3E8E3;font-size:12px;color:#6B7A70;white-space:nowrap;vertical-align:top;">' . e($label) . '</td>'
            . '<td style="padding:6px 12px;border-bottom:1px solid #E3E8E3;font-size:13px;color:#333;">' . $value . '</td>'
            . '</tr>';
    };

    $address = trim((string)($order['shipping_address'] ?? ''));
    $cityLine = trim((string)($order['shipping_city'] ?? ''));
    if (trim((string)($order['shipping_postal'] ?? '')) !== '') {
        $cityLine .= ($cityLine !== '' ? ' - ' : '') . trim((string)$order['shipping_postal']);
    }

    // Account block.
    //
    //  • $credentials: an account was just created for this order, so the
    //    sign-in details travel with the confirmation.
    //  • $setupLink only: the account exists but has no password yet, so the
    //    customer gets a link to set one.
    $setupBlock = '';

    if (is_array($credentials) && trim((string)($credentials['email'] ?? '')) !== '') {
        $loginUrl = rtrim((string)config('app.base_url', ''), '/') . '/' . $locale . '/login';
        $setupBtn = '';
        if ($setupLink !== null && trim($setupLink) !== '') {
            $setupBtn = '
                <a href="' . e($setupLink) . '" style="display:inline-block; background:#fff; color:#11301A; border:2px solid #11301A; padding:10px 18px; border-radius:8px; font-size:13px; font-weight:bold; text-decoration:none; margin-left:8px;">'
                    . ($locale === 'bn' ? 'নিজের পাসওয়ার্ড সেট করুন' : 'Set your own password')
                . '</a>';
        }
        $setupBlock = '
            <div style="margin:24px 0 0; padding:18px; background:#F1F6F2; border:1px solid #CFDDD3; border-radius:10px;">
                <p style="font-size:15px; color:#11301A; margin:0 0 4px; font-weight:bold;">'
                    . ($locale === 'bn' ? 'আপনার অ্যাকাউন্ট তৈরি হয়েছে' : 'Your account is ready')
                . '</p>
                <p style="font-size:13px; color:#333; margin:0 0 14px; line-height:1.6;">'
                    . ($locale === 'bn'
                        ? 'আপনাকে আলাদা করে নিবন্ধন করতে হবে না — অর্ডারের সময়ই অ্যাকাউন্টটি তৈরি করে দেওয়া হয়েছে। নিচের তথ্য দিয়ে সাইন ইন করুন।'
                        : 'No need to register — we created your account while placing this order. Sign in with the details below.')
                . '</p>
                <table style="width:100%; border-collapse:collapse; margin:0 0 14px;">
                    <tr>
                        <td style="padding:7px 0; width:110px; font-size:12px; color:#6B7A70; white-space:nowrap; vertical-align:top;">'
                            . ($locale === 'bn' ? 'ইমেইল' : 'Email')
                        . '</td>
                        <td style="padding:7px 0; font-size:14px; color:#11301A; font-weight:bold; font-family: Menlo, Consolas, monospace; word-break:break-all;">'
                            . e((string)$credentials['email'])
                        . '</td>
                    </tr>
                    <tr>
                        <td style="padding:7px 0; font-size:12px; color:#6B7A70; white-space:nowrap; vertical-align:top;">'
                            . ($locale === 'bn' ? 'পাসওয়ার্ড' : 'Password')
                        . '</td>
                        <td style="padding:7px 0; font-size:14px; color:#11301A; font-weight:bold; font-family: Menlo, Consolas, monospace; letter-spacing:0.5px;">'
                            . e((string)($credentials['password'] ?? ''))
                        . '</td>
                    </tr>
                </table>
                <p style="font-size:12px; color:#475569; margin:0 0 14px; line-height:1.6;">'
                    . ($locale === 'bn'
                        ? 'এই পাসওয়ার্ড দিয়ে সাইন ইন করে যেকোনো সময় নিজের পাসওয়ার্ড পরিবর্তন করতে পারবেন। এই ইমেইলটি সুরক্ষিত রাখুন।'
                        : 'Sign in with this password and change it any time from your account page. Please keep this e-mail safe.')
                . '</p>
                <a href="' . e($loginUrl) . '" style="display:inline-block; background:#11301A; color:#fff; padding:12px 24px; border-radius:8px; font-size:14px; font-weight:bold; text-decoration:none; letter-spacing:0.01em;">'
                    . ($locale === 'bn' ? 'সাইন ইন করুন' : 'Sign in')
                . '</a>' . $setupBtn . '
            </div>';
    } elseif ($setupLink !== null && trim($setupLink) !== '') {
        $setupBlock = '
            <div style="margin:24px 0 0; padding:16px 18px; background:#F1F6F2; border:1px solid #CFDDD3; border-radius:10px;">
                <p style="font-size:14px; color:#11301A; margin:0 0 6px; font-weight:bold;">'
                    . ($locale === 'bn' ? 'আপনার অ্যাকাউন্ট তৈরি হয়েছে' : 'Your account is ready')
                . '</p>
                <p style="font-size:13px; color:#333; margin:0 0 14px; line-height:1.6;">'
                    . ($locale === 'bn'
                        ? 'ভবিষ্যতে দ্রুত অর্ডার করতে এখনই একটি পাসওয়ার্ড সেট করে নিন। এই লিংক ৭ দিন সক্রিয় থাকবে।'
                        : 'Set a password now so your next order is quicker. This link stays active for 7 days.')
                . '</p>
                <a href="' . e($setupLink) . '" style="display:inline-block; background:#11301A; color:#fff; padding:12px 24px; border-radius:8px; font-size:14px; font-weight:bold; text-decoration:none; letter-spacing:0.01em;">'
                    . ($locale === 'bn' ? 'পাসওয়ার্ড সেট করুন' : 'Set your password')
                . '</a>
            </div>';
    }

    $body = '
    <div style="font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica, Arial, sans-serif; margin:0; padding:24px 12px; background:#EEF2EE;">
        <div style="max-width:600px; margin:0 auto; box-sizing:border-box; background:#11301A; color:#fff; padding:14px 28px; border-radius:14px 14px 0 0; font-size:17px; font-weight:bold; letter-spacing:0.02em;">
            ' . e($siteName) . '
        </div>
        <div style="max-width:600px; margin:0 auto; box-sizing:border-box; border:1px solid #DDE4DD; border-top:none; padding:28px; background:#fff; border-radius:0 0 14px 14px;">
            <h2 style="font-size:19px; color:#11301A; margin:0 0 12px; letter-spacing:-0.01em;">' . ($locale === 'bn' ? 'আপনার অর্ডার নিশ্চিত হয়েছে' : 'Your order is confirmed') . '</h2>
            <p style="font-size:15px; color:#333; margin:0 0 6px;">' . sprintf(
                $locale === 'bn' ? 'ধন্যবাদ! আপনার অর্ডার %s সফলভাবে গ্রহণ করা হয়েছে।' : 'Thank you! We have received your order %s.',
                '<strong>' . e($orderNumber) . '</strong>'
            ) . '</p>
            <p style="font-size:14px; color:#555; margin:0 0 20px;">' . ($locale === 'bn'
                ? 'আমরা শীঘ্রই ডেলিভারি নিশ্চিত করতে আপনার সাথে যোগাযোগ করব।'
                : 'We will contact you shortly to confirm delivery.') . '</p>

            <h3 style="font-size:12px; color:#11301A; margin:0 0 10px; font-weight:700; text-transform:uppercase; letter-spacing:0.08em;">' . ($locale === 'bn' ? 'ডেলিভারি ঠিকানা' : 'Delivery Details') . '</h3>
            <table style="width:100%; border-collapse:collapse; margin-bottom:20px;">
                ' . $row($locale === 'bn' ? 'নাম' : 'Name', e((string)($order['shipping_name'] ?? ''))) . '
                ' . $row($locale === 'bn' ? 'ফোন' : 'Phone', e((string)($order['shipping_phone'] ?? ''))) . '
                ' . $row($locale === 'bn' ? 'ঠিকানা' : 'Address', nl2br(e($address))) . '
                ' . $row($locale === 'bn' ? 'শহর' : 'City', e($cityLine)) . '
                ' . $row($locale === 'bn' ? 'শিপিং' : 'Shipping', e(shipping_method_label($order['shipping_method'] ?? '', $locale))) . '
            </table>

            <h3 style="font-size:12px; color:#11301A; margin:0 0 10px; font-weight:700; text-transform:uppercase; letter-spacing:0.08em;">' . ($locale === 'bn' ? 'অর্ডার আইটেম' : 'Order Items') . '</h3>
            <table style="width:100%; border-collapse:collapse; margin-bottom:16px;">
                <thead>
                    <tr style="background:#F2F5F2;">
                        <th style="padding:8px 12px; text-align:left; font-size:12px; color:#6B7A70; border-bottom:2px solid #E3E8E3; text-transform:uppercase;">' . ($locale === 'bn' ? 'পণ্য' : 'Item') . '</th>
                        <th style="padding:8px 12px; text-align:center; font-size:12px; color:#6B7A70; border-bottom:2px solid #E3E8E3; text-transform:uppercase;">' . ($locale === 'bn' ? 'পরিমাণ' : 'Qty') . '</th>
                        <th style="padding:8px 12px; text-align:right; font-size:12px; color:#6B7A70; border-bottom:2px solid #E3E8E3; text-transform:uppercase;">' . ($locale === 'bn' ? 'মোট' : 'Total') . '</th>
                    </tr>
                </thead>
                <tbody>' . $itemsHtml . '</tbody>
            </table>

            <table style="width:100%; border-collapse:collapse; margin-bottom:20px;">
                <tr>
                    <td style="padding:4px 12px; font-size:13px; color:#6B7A70; text-align:right;">' . ($locale === 'bn' ? 'সাবটোটাল:' : 'Subtotal:') . '</td>
                    <td style="padding:4px 12px; font-size:13px; color:#333; text-align:right; width:120px;">' . e(format_price((float)($order['subtotal'] ?? 0))) . '</td>
                </tr>
                ' . ((float)($order['discount'] ?? 0) > 0 ? '<tr>
                    <td style="padding:4px 12px; font-size:13px; color:#6B7A70; text-align:right;">' . ($locale === 'bn' ? 'ছাড়:' : 'Discount:') . '</td>
                    <td style="padding:4px 12px; font-size:13px; color:#333; text-align:right;">- ' . e(format_price((float)$order['discount'])) . '</td>
                </tr>' : '') . '
                <tr>
                    <td style="padding:4px 12px; font-size:13px; color:#6B7A70; text-align:right;">' . ($locale === 'bn' ? 'শিপিং:' : 'Shipping:') . '</td>
                    <td style="padding:4px 12px; font-size:13px; color:#333; text-align:right;">' . e(format_price((float)($order['shipping'] ?? 0))) . '</td>
                </tr>
                <tr>
                    <td style="padding:8px 12px; font-size:14px; color:#333; text-align:right; border-top:2px solid #E3E8E3;"><strong>' . ($locale === 'bn' ? 'সর্বমোট:' : 'Grand Total:') . '</strong></td>
                    <td style="padding:8px 12px; font-size:14px; color:#11301A; text-align:right; border-top:2px solid #E3E8E3;"><strong>' . e(format_price((float)($order['total'] ?? 0))) . '</strong></td>
                </tr>
            </table>

            <hr style="border:none; border-top:1px solid #E3E8E3; margin:20px 0;">

            ' . $setupBlock . '

            <p style="font-size:12px; color:#8A968D; margin:0;">
                ' . ($locale === 'bn'
                    ? 'এই ইমেইলটি ' . e($siteName) . ' থেকে পাঠানো হয়েছে। কোনো প্রশ্ন থাকলে '
                    : 'This email was sent by ' . e($siteName) . '. For any questions, please contact ')
                . '<a href="mailto:support@methofresh.com" style="color:#11301A;">support@methofresh.com</a>.
            </p>
        </div>
    </div>';

    return ['subject' => $subject, 'body' => $body];
}

/**
 * Notify the shop owner that a new order came in.
 *
 * Sent to the same address as contact-form mail: Order Notification Email
 * (Dashboard → Settings → Outgoing Mail), falling back to the public contact
 * address, so the owner has one place to configure store alerts. Best effort:
 * a mail failure can never affect checkout.
 */
function send_admin_new_order_email(array $order): bool
{
    $to = contact_recipient_email();
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $siteName = app_name();
    $locale = app_locale();

    $itemsHtml = '';
    foreach (($order['items'] ?? []) as $item) {
        $itemsHtml .= '<tr>
            <td style="padding:8px 12px;border-bottom:1px solid #E3E8E3;font-size:13px;color:#444;">' . order_item_name_html($item, $locale) . '</td>
            <td style="padding:8px 12px;border-bottom:1px solid #E3E8E3;font-size:13px;color:#444;text-align:center;">' . e(format_number((int)$item['quantity'])) . '</td>
            <td style="padding:8px 12px;border-bottom:1px solid #E3E8E3;font-size:13px;color:#444;text-align:right;">' . e(format_price((float)$item['total'])) . '</td>
        </tr>';
    }

    $orderNumber = (string)($order['order_number'] ?? '');
    $subject = '[' . $siteName . '] ' . ($locale === 'bn' ? 'নতুন অর্ডার' : 'New Order') . ' — ' . $orderNumber;

    // Label => value rows for the customer/shipping block.
    $row = static function (string $label, string $value): string {
        if (trim($value) === '') {
            return '';
        }
        return '<tr>'
            . '<td style="padding:6px 12px;border-bottom:1px solid #E3E8E3;font-size:12px;color:#6B7A70;white-space:nowrap;vertical-align:top;">' . e($label) . '</td>'
            . '<td style="padding:6px 12px;border-bottom:1px solid #E3E8E3;font-size:13px;color:#333;">' . $value . '</td>'
            . '</tr>';
    };

    $customerEmail = trim((string)($order['shipping_email'] ?? ''));
    $emailCell = filter_var($customerEmail, FILTER_VALIDATE_EMAIL)
        ? '<a href="mailto:' . e($customerEmail) . '" style="color:#11301A;">' . e($customerEmail) . '</a>'
        : e($customerEmail);

    $address = trim((string)($order['shipping_address'] ?? ''));
    $cityLine = trim((string)($order['shipping_city'] ?? ''));
    if (trim((string)($order['shipping_postal'] ?? '')) !== '') {
        $cityLine .= ($cityLine !== '' ? ' - ' : '') . trim((string)$order['shipping_postal']);
    }

    $paymentLabel = (string)($order['payment_method'] ?? '');
    $trxId = trim((string)($order['transaction_id'] ?? ''));

    $notes = trim((string)($order['notes'] ?? ''));

    $body = '
    <div style="font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica, Arial, sans-serif; margin:0; padding:24px 12px; background:#EEF2EE;">
        <div style="max-width:600px; margin:0 auto; box-sizing:border-box; background:#11301A; color:#fff; padding:14px 28px; border-radius:14px 14px 0 0; font-size:17px; font-weight:bold; letter-spacing:0.02em;">
            ' . e($siteName) . ' — ' . ($locale === 'bn' ? 'নতুন অর্ডার' : 'New Order') . '
        </div>
        <div style="max-width:600px; margin:0 auto; box-sizing:border-box; border:1px solid #DDE4DD; border-top:none; padding:28px; background:#fff; border-radius:0 0 14px 14px;">
            <p style="font-size:15px; color:#333; margin:0 0 6px;">' . sprintf(
                $locale === 'bn' ? 'নতুন অর্ডার %s পাওয়া গেছে।' : 'A new order %s has been placed.',
                '<strong>' . e($orderNumber) . '</strong>'
            ) . '</p>
            <p style="font-size:13px; color:#6B7A70; margin:0 0 20px;">' . e(date('Y-m-d H:i')) . '</p>

            <h2 style="font-size:12px; color:#11301A; margin:0 0 10px; font-weight:700; text-transform:uppercase; letter-spacing:0.08em;">' . ($locale === 'bn' ? 'গ্রাহকের তথ্য' : 'Customer') . '</h2>
            <table style="width:100%; border-collapse:collapse; margin-bottom:20px;">
                ' . $row($locale === 'bn' ? 'নাম' : 'Name', e((string)($order['shipping_name'] ?? ''))) . '
                ' . $row($locale === 'bn' ? 'ফোন' : 'Phone', e((string)($order['shipping_phone'] ?? ''))) . '
                ' . $row($locale === 'bn' ? 'ইমেইল' : 'Email', $emailCell) . '
                ' . $row($locale === 'bn' ? 'ঠিকানা' : 'Address', nl2br(e($address))) . '
                ' . $row($locale === 'bn' ? 'শহর' : 'City', e($cityLine)) . '
                ' . $row($locale === 'bn' ? 'শিপিং' : 'Shipping', e(shipping_method_label($order['shipping_method'] ?? '', $locale))) . '
                ' . $row($locale === 'bn' ? 'পেমেন্ট' : 'Payment', e($paymentLabel) . ($trxId !== '' ? ' / ' . e($trxId) : '')) . '
                ' . $row($locale === 'bn' ? 'নোট' : 'Notes', nl2br(e($notes))) . '
            </table>

            <h2 style="font-size:12px; color:#11301A; margin:0 0 10px; font-weight:700; text-transform:uppercase; letter-spacing:0.08em;">' . ($locale === 'bn' ? 'অর্ডার আইটেম' : 'Order Items') . '</h2>
            <table style="width:100%; border-collapse:collapse; margin-bottom:20px;">
                <thead>
                    <tr style="background:#F2F5F2;">
                        <th style="padding:8px 12px; text-align:left; font-size:12px; color:#6B7A70; border-bottom:2px solid #E3E8E3; text-transform:uppercase;">' . ($locale === 'bn' ? 'পণ্য' : 'Item') . '</th>
                        <th style="padding:8px 12px; text-align:center; font-size:12px; color:#6B7A70; border-bottom:2px solid #E3E8E3; text-transform:uppercase;">' . ($locale === 'bn' ? 'পরিমাণ' : 'Qty') . '</th>
                        <th style="padding:8px 12px; text-align:right; font-size:12px; color:#6B7A70; border-bottom:2px solid #E3E8E3; text-transform:uppercase;">' . ($locale === 'bn' ? 'মোট' : 'Total') . '</th>
                    </tr>
                </thead>
                <tbody>' . $itemsHtml . '</tbody>
            </table>

            <table style="width:100%; border-collapse:collapse; margin-bottom:20px;">
                <tr>
                    <td style="padding:4px 12px; font-size:13px; color:#6B7A70; text-align:right;">' . ($locale === 'bn' ? 'সাবটোটাল:' : 'Subtotal:') . '</td>
                    <td style="padding:4px 12px; font-size:13px; color:#333; text-align:right; width:120px;">' . e(format_price((float)($order['subtotal'] ?? 0))) . '</td>
                </tr>
                ' . ((float)($order['discount'] ?? 0) > 0 ? '<tr>
                    <td style="padding:4px 12px; font-size:13px; color:#6B7A70; text-align:right;">' . ($locale === 'bn' ? 'ছাড়:' : 'Discount:') . '</td>
                    <td style="padding:4px 12px; font-size:13px; color:#333; text-align:right;">- ' . e(format_price((float)$order['discount'])) . '</td>
                </tr>' : '') . '
                <tr>
                    <td style="padding:4px 12px; font-size:13px; color:#6B7A70; text-align:right;">' . ($locale === 'bn' ? 'শিপিং:' : 'Shipping:') . '</td>
                    <td style="padding:4px 12px; font-size:13px; color:#333; text-align:right;">' . e(format_price((float)($order['shipping'] ?? 0))) . '</td>
                </tr>
                <tr>
                    <td style="padding:8px 12px; font-size:14px; color:#333; text-align:right; border-top:2px solid #E3E8E3;"><strong>' . ($locale === 'bn' ? 'সর্বমোট:' : 'Grand Total:') . '</strong></td>
                    <td style="padding:8px 12px; font-size:14px; color:#11301A; text-align:right; border-top:2px solid #E3E8E3;"><strong>' . e(format_price((float)($order['total'] ?? 0))) . '</strong></td>
                </tr>
            </table>

            <hr style="border:none; border-top:1px solid #E3E8E3; margin:20px 0;">
            <p style="font-size:12px; color:#8A968D; margin:0;">
                ' . ($locale === 'bn' ? 'ড্যাশবোর্ড থেকে এই অর্ডারটি প্রসেস করুন।' : 'Process this order from the dashboard.') . '
            </p>
        </div>
    </div>';

    return mf_send_mail($to, $subject, $body, '', $customerEmail);
}

function contact_recipient_email(): string
{
    // Store alerts can go to a Gmail inbox while the public contact address
    // stays on the store domain.
    foreach ([
        site_setting('notify_email', ''),
        site_setting('contact_email', 'support@methofresh.com'),
        mf_smtp_settings()['username'],
    ] as $candidate) {
        $candidate = trim((string)$candidate);
        if (filter_var($candidate, FILTER_VALIDATE_EMAIL)) {
            return $candidate;
        }
    }
    return 'support@methofresh.com';
}

function send_contact_message_email(array $data): bool
{
    $to = contact_recipient_email();
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $siteName = app_name();
    $locale = app_locale();
    $name    = trim((string)($data['name'] ?? ''));
    $email   = trim((string)($data['email'] ?? ''));
    $phone   = trim((string)($data['phone'] ?? ''));
    $subject = trim((string)($data['subject'] ?? ''));
    $message = trim((string)($data['message'] ?? ''));

    $mailSubject = '[' . $siteName . '] ' . ($locale === 'bn' ? 'নতুন যোগাযোগ বার্তা' : 'New Contact Message') . ': ' . $subject;

    $row = static function (string $label, string $value): string {
        return '<tr>'
            . '<td style="padding:8px 12px;border-bottom:1px solid #E3E8E3;font-size:12px;color:#6B7A70;text-transform:uppercase;width:120px;vertical-align:top;">' . e($label) . '</td>'
            . '<td style="padding:8px 12px;border-bottom:1px solid #E3E8E3;font-size:14px;color:#333;">' . $value . '</td>'
            . '</tr>';
    };

    $body = '
    <div style="font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica, Arial, sans-serif; margin:0; padding:24px 12px; background:#EEF2EE;">
        <div style="max-width:600px; margin:0 auto; box-sizing:border-box; background:#11301A; color:#fff; padding:14px 28px; border-radius:14px 14px 0 0; font-size:17px; font-weight:bold; letter-spacing:0.02em;">
            ' . e($siteName) . '
        </div>
        <div style="max-width:600px; margin:0 auto; box-sizing:border-box; border:1px solid #DDE4DD; border-top:none; padding:28px; background:#fff; border-radius:0 0 14px 14px;">
            <h2 style="font-size:19px; color:#11301A; margin:0 0 16px; letter-spacing:-0.01em;">' . ($locale === 'bn' ? 'নতুন যোগাযোগ বার্তা' : 'New Contact Message') . '</h2>
            <table style="width:100%; border-collapse:collapse; margin-bottom:20px;">
                ' . $row($locale === 'bn' ? 'নাম' : 'Name', e($name)) . '
                ' . $row($locale === 'bn' ? 'ইমেইল' : 'Email', filter_var($email, FILTER_VALIDATE_EMAIL) ? '<a href="mailto:' . e($email) . '" style="color:#11301A;">' . e($email) . '</a>' : e($email)) . '
                ' . ($phone !== '' ? $row($locale === 'bn' ? 'ফোন' : 'Phone', e($phone)) : '') . '
                ' . $row($locale === 'bn' ? 'বিষয়' : 'Subject', e($subject)) . '
            </table>
            <h3 style="font-size:12px; color:#11301A; margin:0 0 10px; font-weight:700; text-transform:uppercase; letter-spacing:0.08em;">' . ($locale === 'bn' ? 'বার্তা' : 'Message') . '</h3>
            <div style="background:#F5F7F5; border:1px solid #DDE4DD; border-radius:8px; padding:14px 18px; font-size:14px; color:#333; line-height:1.7; white-space:pre-wrap;">' . nl2br(e($message)) . '</div>
            <hr style="border:none; border-top:1px solid #E3E8E3; margin:20px 0;">
            <p style="font-size:12px; color:#8A968D; margin:0;">
                ' . ($locale === 'bn' ? 'এই ইমেইলটি ওয়েবসাইটের যোগাযোগ ফর্ম থেকে পাঠানো হয়েছে।' : 'This email was sent from the website contact form.') . '
            </p>
        </div>
    </div>';

    return mf_send_mail(
        $to,
        $mailSubject,
        $body,
        '',
        filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '',
        // Contact-form mail is correspondence, not bulk: no List-Unsubscribe.
    );
}

function whatsapp_order_url(): string
{
    $phone = trim((string) site_setting('footer_phone', ''));
    if ($phone === '') {
        return '';
    }
    $phone = preg_replace('/[^0-9+]/', '', $phone);
    if ($phone === '') {
        return '';
    }
    return 'https://wa.me/' . ltrim($phone, '+');
}

/**
 * Link to the contact page with the product name already filled in.
 *
 * Used by "Ask for Price" buttons for products whose price is not shown
 * (a category with hide_price = 1). Pre-filling the subject and message
 * means the owner immediately knows which product the customer is asking
 * about, without the customer having to type it.
 */
function ask_for_price_url(array $product): string
{
    $name = (string)($product['name'] ?? ($product['name_en'] ?? ''));
    $url  = locale_url('/contact');

    $subject = trans('ask_price_subject') . ': ' . $name;
    $message = trans('ask_price_message') . ' ' . $name;
    if (!empty($product['slug'])) {
        $message .= "\n" . locale_url('/products/' . $product['slug']);
    }

    return $url . '?subject=' . rawurlencode($subject)
        . '&message=' . rawurlencode($message);
}

function homepage_sections(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $enFile = base_path('app/Lang/wsit_en.php');
    $bnFile = base_path('app/Lang/wsit_bn.php');
    $enStrings = file_exists($enFile) ? (array) require $enFile : [];
    $bnStrings = file_exists($bnFile) ? (array) require $bnFile : [];

    $allKeys = [
        'section_land_trust' => [
            'label_key' => 'Home Trust Badges',
            'icon' => '🛡️',
            'fields' => ['land_trust_1', 'land_trust_2', 'land_trust_3', 'land_trust_4'],
        ],
        'section_land_value' => [
            'label_key' => 'Home Value Cards',
            'icon' => '🚚',
            'fields' => [
                'land_value_1_icon', 'land_value_1', 'land_value_1_text',
                'land_value_2_icon', 'land_value_2', 'land_value_2_text',
                'land_value_3_icon', 'land_value_3', 'land_value_3_text',
                'land_value_4_icon', 'land_value_4', 'land_value_4_text',
            ],
        ],
        'section_land_story' => [
            'label_key' => 'Home Story',
            'icon' => '📖',
            'fields' => [
                'land_story_badge', 'land_story_title', 'land_story_par',
                'land_story_image_label',
                'land_story_1',
                'land_story_2',
                'land_story_3',
                'land_story_4',
            ],
        ],
        'section_land_why' => [
            'label_key' => 'Home Why Us',
            'icon' => '🏆',
            'fields' => [
                'land_why_title',
                'land_why_1_icon', 'land_why_1', 'land_why_1_text',
                'land_why_2_icon', 'land_why_2', 'land_why_2_text',
                'land_why_3_icon', 'land_why_3', 'land_why_3_text',
                'land_why_4_icon', 'land_why_4', 'land_why_4_text',
            ],
        ],
        'section_land_how' => [
            'label_key' => 'Home How To Order',
            'icon' => '📦',
            'fields' => [
                'land_how_title',
                'land_how_1_num', 'land_how_1', 'land_how_1_text',
                'land_how_2_num', 'land_how_2', 'land_how_2_text',
                'land_how_3_num', 'land_how_3', 'land_how_3_text',
            ],
        ],
        'section_hero_content' => [
            'label_key' => 'Hero Content',
            'icon' => '🌟',
            'fields' => ['land_hero_highlight', 'land_hero_1', 'land_hero_2', 'land_hero_3', 'land_stamp_label', 'land_stamp_text'],
        ],
        'section_land_products' => [
            'label_key' => 'Products Heading',
            'icon' => '🛒',
            'fields' => ['land_products', 'land_products_text', 'land_tab_all'],
        ],
        'section_land_testimonials' => [
            'label_key' => 'Home Testimonials',
            'icon' => '⭐',
            'fields' => [
                'land_testimonials',
                'land_testimonial_1_stars', 'land_testimonial_1', 'land_testimonial_1_by', 'land_testimonial_1_loc',
                'land_testimonial_2_stars', 'land_testimonial_2', 'land_testimonial_2_by', 'land_testimonial_2_loc',
                'land_testimonial_3_stars', 'land_testimonial_3', 'land_testimonial_3_by', 'land_testimonial_3_loc',
        'land_testimonial_4_stars', 'land_testimonial_4', 'land_testimonial_4_by', 'land_testimonial_4_loc',
            ],
        ],
        'section_land_faq' => [
            'label_key' => 'Home FAQ',
            'icon' => '❓',
            'fields' => [
                'land_faq_title',
                'land_faq_1_q', 'land_faq_1_a',
                'land_faq_2_q', 'land_faq_2_a',
                'land_faq_3_q', 'land_faq_3_a',
                'land_faq_4_q', 'land_faq_4_a',
            ],
        ],
        'section_land_cta' => [
            'label_key' => 'Home CTA Banner',
            'icon' => '🔔',
            'fields' => ['land_cta_title', 'land_cta_text', 'land_cta_btn', 'land_cta_wa', 'land_cta_call'],
        ],
        'section_footer_newsletter' => [
            'label_key' => 'Home Newsletter',
            'icon' => '📰',
            'fields' => ['footer_newsletter', 'footer_newsletter_text', 'newsletter_placeholder', 'newsletter_btn'],
        ],
    ];

    // Human-readable labels for the homepage content fields (used by the admin
    // editor; falls back to the raw key when a field is missing from this map).
    $fieldLabels = [
        // Home Trust Badges
        'land_trust_1'            => 'Trust Badge 1',
        'land_trust_2'            => 'Trust Badge 2',
        'land_trust_3'            => 'Trust Badge 3',
        'land_trust_4'            => 'Trust Badge 4',
        // Home Value Cards
        'land_value_1_icon'       => 'Value Card 1 – Icon',
        'land_value_1'            => 'Value Card 1 – Title',
        'land_value_1_text'       => 'Value Card 1 – Text',
        'land_value_2_icon'       => 'Value Card 2 – Icon',
        'land_value_2'            => 'Value Card 2 – Title',
        'land_value_2_text'       => 'Value Card 2 – Text',
        'land_value_3_icon'       => 'Value Card 3 – Icon',
        'land_value_3'            => 'Value Card 3 – Title',
        'land_value_3_text'       => 'Value Card 3 – Text',
        'land_value_4_icon'       => 'Value Card 4 – Icon',
        'land_value_4'            => 'Value Card 4 – Title',
        'land_value_4_text'       => 'Value Card 4 – Text',
        // Home Story
        'land_story_badge'        => 'Story Badge',
        'land_story_title'        => 'Story Title',
        'land_story_par'          => 'Story Paragraph',
        'land_story_image_label'  => 'Story Image Caption',
        'land_story_1'            => 'Story Point 1',
        'land_story_2'            => 'Story Point 2',
        'land_story_3'            => 'Story Point 3',
        'land_story_4'            => 'Story Point 4',
        // Home Why Us
        'land_why_title'          => 'Why Us Title',
        'land_why_1_icon'         => 'Why Us 1 – Icon',
        'land_why_1'              => 'Why Us 1 – Title',
        'land_why_1_text'         => 'Why Us 1 – Text',
        'land_why_2_icon'         => 'Why Us 2 – Icon',
        'land_why_2'              => 'Why Us 2 – Title',
        'land_why_2_text'         => 'Why Us 2 – Text',
        'land_why_3_icon'         => 'Why Us 3 – Icon',
        'land_why_3'              => 'Why Us 3 – Title',
        'land_why_3_text'         => 'Why Us 3 – Text',
        'land_why_4_icon'         => 'Why Us 4 – Icon',
        'land_why_4'              => 'Why Us 4 – Title',
        'land_why_4_text'         => 'Why Us 4 – Text',
        // Home How To Order
        'land_how_title'          => 'How To Order Title',
        'land_how_1_num'          => 'Step 1 – Number',
        'land_how_1'              => 'Step 1 – Title',
        'land_how_1_text'         => 'Step 1 – Text',
        'land_how_2_num'          => 'Step 2 – Number',
        'land_how_2'              => 'Step 2 – Title',
        'land_how_2_text'         => 'Step 2 – Text',
        'land_how_3_num'          => 'Step 3 – Number',
        'land_how_3'              => 'Step 3 – Title',
        'land_how_3_text'         => 'Step 3 – Text',
        // Hero Content
        'land_hero_highlight'     => 'Hero Highlight',
        'land_hero_1'             => 'Hero Badge 1',
        'land_hero_2'             => 'Hero Badge 2',
        'land_hero_3'             => 'Hero Badge 3',
        'land_stamp_label'        => 'Stamp Label',
        'land_stamp_text'         => 'Stamp Text',
        // Products Heading
        'land_products'           => 'Products Heading',
        'land_products_text'      => 'Products Subtitle',
        'land_tab_all'            => 'All Products Tab Label',
        // Home Testimonials
        'land_testimonials'       => 'Testimonials Heading',
        'land_testimonial_1_stars' => 'Testimonial 1 – Stars',
        'land_testimonial_1'      => 'Testimonial 1 – Text',
        'land_testimonial_1_by'   => 'Testimonial 1 – Author',
        'land_testimonial_1_loc'  => 'Testimonial 1 – Location',
        'land_testimonial_2_stars' => 'Testimonial 2 – Stars',
        'land_testimonial_2'      => 'Testimonial 2 – Text',
        'land_testimonial_2_by'   => 'Testimonial 2 – Author',
        'land_testimonial_2_loc'  => 'Testimonial 2 – Location',
        'land_testimonial_3_stars' => 'Testimonial 3 – Stars',
        'land_testimonial_3'      => 'Testimonial 3 – Text',
        'land_testimonial_3_by'   => 'Testimonial 3 – Author',
        'land_testimonial_3_loc'  => 'Testimonial 3 – Location',
        'land_testimonial_4_stars' => 'Testimonial 4 – Stars',
        'land_testimonial_4'      => 'Testimonial 4 – Text',
        'land_testimonial_4_by'   => 'Testimonial 4 – Author',
        'land_testimonial_4_loc'  => 'Testimonial 4 – Location',
        // Home FAQ
        'land_faq_title'          => 'FAQ Heading',
        'land_faq_1_q'            => 'FAQ 1 – Question',
        'land_faq_1_a'            => 'FAQ 1 – Answer',
        'land_faq_2_q'            => 'FAQ 2 – Question',
        'land_faq_2_a'            => 'FAQ 2 – Answer',
        'land_faq_3_q'            => 'FAQ 3 – Question',
        'land_faq_3_a'            => 'FAQ 3 – Answer',
        'land_faq_4_q'            => 'FAQ 4 – Question',
        'land_faq_4_a'            => 'FAQ 4 – Answer',
        // Home CTA Banner
        'land_cta_title'          => 'CTA Title',
        'land_cta_text'           => 'CTA Text',
        'land_cta_btn'            => 'CTA Button Label',
        'land_cta_wa'             => 'CTA WhatsApp Number',
        'land_cta_call'           => 'CTA Call Number',
        // Home Newsletter
        'footer_newsletter'       => 'Newsletter Heading',
        'footer_newsletter_text'  => 'Newsletter Text',
        'newsletter_placeholder'  => 'Newsletter Email Placeholder',
        'newsletter_btn'          => 'Newsletter Subscribe Button',
    ];

    $defaults = [];
    foreach ($allKeys as $sectionId => $section) {
        foreach ($section['fields'] as $key) {
            $en = $enStrings[$key] ?? $key;
            $bn = $bnStrings[$key] ?? $en;
            $defaults[$key] = ['en' => (string) $en, 'bn' => (string) $bn];
        }
    }

    $db = wsit_App::get('db');
    if ($db !== null) {
        try {
            $setting = new \App\Models\wsit_Setting();
            $raw = $setting->get('home_content', '');
            if ($raw !== '') {
                $overrides = json_decode($raw, true);
                if (is_array($overrides)) {
                    foreach ($overrides as $key => $value) {
                        if (isset($defaults[$key]) && is_array($value)) {
                            if (isset($value['en'])) {
                                $defaults[$key]['en'] = (string) $value['en'];
                            }
                            if (isset($value['bn'])) {
                                $defaults[$key]['bn'] = (string) $value['bn'];
                            }
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            // DB unavailable — use defaults
        }
    }

    $cache = ['defaults' => $defaults, 'sections' => $allKeys, 'field_labels' => $fieldLabels];
    return $cache;
}

function homepage_section(string $key, ?string $locale = null): string
{
    $locale = $locale ?? app_locale();
    $sections = homepage_sections();
    return (string) ($sections['defaults'][$key][$locale] ?? ($sections['defaults'][$key]['en'] ?? $key));
}

// ---------------------------------------------------------------------------
// SEO helpers
// ---------------------------------------------------------------------------

/**
 * Return the canonical base URL (scheme + host + base subpath) as an absolute URL.
 */
function canonical_base_url(): string
{
    $configUrl = rtrim((string) config('app.base_url', ''), '/');
    if ($configUrl !== '') {
        $parsed = parse_url($configUrl);
        $configHost = $parsed['host'] ?? '';
        $serverHost = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '';
        $serverHost = explode(':', $serverHost)[0];
        if ($configHost !== '' && ($configHost === $serverHost || $serverHost === 'localhost' || $serverHost === '')) {
            return $configUrl;
        }
        if ($serverHost !== '' && $configHost !== $serverHost) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            return rtrim($scheme . '://' . ($_SERVER['HTTP_HOST'] ?? $serverHost) . base_url_path(), '/');
        }
        return $configUrl;
    }

    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost';
    return rtrim($scheme . '://' . $host . base_url_path(), '/');
}

/**
 * Convert any path or relative URL into a fully-qualified absolute URL.
 */
function absolute_url(string $path = ''): string
{
    $path = trim($path);
    if ($path === '' || preg_match('#^[a-z][a-z0-9+.-]*://#i', $path)) {
        return $path;
    }
    $base = canonical_base_url();
    $basePath = rtrim(base_url_path(), '/');
    if ($basePath !== '' && str_starts_with($path, $basePath . '/')) {
        $path = substr($path, strlen($basePath));
    }
    return rtrim($base, '/') . '/' . ltrim($path, '/');
}

/**
 * Return the site-wide default SEO description.
 * Checks Dashboard → SEO override, then falls back to tagline.
 */
function seo_default_description(): string
{
    $adminDesc = trim((string) site_setting('seo_default_description', ''));
    if ($adminDesc !== '') {
        return $adminDesc;
    }
    return (string) site_setting('tagline_' . app_locale(), trans('tagline'));
}

/**
 * Build the canonical absolute URL for the current request.
 */
function seo_canonical_url(): string
{
    $path = current_page_path();
    $locale = app_locale();
    $prefix = $locale ? '/' . $locale : '';
    $rel = $prefix . ($path ? '/' . $path : '');
    return absolute_url($rel ?: '/');
}

/**
 * Get the default OG image as an absolute URL (Dashboard → SEO, or site logo).
 */
function seo_default_og_image(): string
{
    $img = (string) site_setting('seo_og_image', '');
    if ($img !== '') {
        return absolute_url($img);
    }
    $logo = site_logo_url();
    if ($logo !== '') {
        return absolute_url($logo);
    }
    return '';
}

/**
 * Build hreflang alternate links for all locales, including x-default.
 *
 * @return list<array{lang:string,url:string}>
 */
function seo_hreflang_links(string $canonicalUrl = ''): array
{
    $links = [];
    $path = current_page_path();

    foreach (locales() as $loc) {
        $prefix = $loc ? '/' . $loc : '';
        $rel = $prefix . ($path ? '/' . $path : '');
        $links[] = [
            'lang' => $loc,
            'url'  => absolute_url($rel ?: '/'),
        ];
    }

    $defaultLoc = (string) config('app.default_locale', 'en');
    $defaultRel = ($defaultLoc ? '/' . $defaultLoc : '') . ($path ? '/' . $path : '');
    $links[] = [
        'lang' => 'x-default',
        'url'  => absolute_url($defaultRel ?: '/'),
    ];

    return $links;
}

/**
 * Generate BreadcrumbList JSON-LD structured data.
 *
 * @param list<array{name:string,url:string}> $crumbs
 * @return array<string,mixed>
 */
function seo_breadcrumb_jsonld(array $crumbs): array
{
    $listItems = [];
    $position = 1;

    foreach ($crumbs as $crumb) {
        $name = trim((string)($crumb['name'] ?? ''));
        $url  = trim((string)($crumb['url'] ?? ''));
        if ($name === '') {
            continue;
        }
        $item = [
            '@type'    => 'ListItem',
            'position' => $position++,
            'name'     => $name,
        ];
        if ($url !== '') {
            $item['item'] = absolute_url($url);
        }
        $listItems[] = $item;
    }

    if (empty($listItems)) {
        return [];
    }

    return [
        '@context'        => 'https://schema.org',
        '@type'           => 'BreadcrumbList',
        'itemListElement' => $listItems,
    ];
}

/**
 * Generate default JSON-LD structured data (Organization + WebSite with SearchAction).
 *
 * @return array<string,mixed>
 */
function seo_default_jsonld(string $title, string $description, string $url, string $image = ''): array
{
    $schemas = [];
    $base = canonical_base_url();

    // Determine official organization logo (never a product photo)
    $orgLogo = seo_default_og_image();
    if ($orgLogo === '') {
        $logo = site_logo_url();
        if ($logo !== '') {
            $orgLogo = absolute_url($logo);
        }
    }

    $orgName = site_setting('seo_org_name', app_name());
    $phone   = site_setting('footer_phone', '');
    $email   = site_setting('footer_email', '');
    $address = site_setting('footer_address_' . app_locale(), site_setting('footer_address_en', ''));

    $org = [
        '@context' => 'https://schema.org',
        '@type'    => 'Organization',
        'name'     => $orgName,
        'url'      => rtrim($base, '/') . '/',
    ];
    if ($orgLogo !== '') {
        $org['logo'] = $orgLogo;
    }
    if ($email !== '') {
        $org['email'] = $email;
    }
    if ($phone !== '') {
        $org['telephone'] = $phone;
    }
    if ($address !== '') {
        $org['address'] = [
            '@type'          => 'PostalAddress',
            'streetAddress'  => $address,
            'addressCountry' => 'BD',
        ];
    }
    $schemas['organization'] = $org;

    // WebSite schema with Sitelinks Searchbox
    $schemas['website'] = [
        '@context'        => 'https://schema.org',
        '@type'           => 'WebSite',
        'name'            => $orgName,
        'url'             => rtrim($base, '/') . '/',
        'potentialAction' => [
            '@type'       => 'SearchAction',
            'target'      => absolute_url('/' . app_locale() . '/products?q={search_term_string}'),
            'query-input' => 'required name=search_term_string',
        ],
    ];

    return $schemas;
}

/**
 * Generate Product JSON-LD structured data.
 *
 * @return array<string,mixed>
 */
function seo_product_jsonld(array $product, string $description = '', string $image = ''): array
{
    $productName = $product['name'] ?? ($product['name_en'] ?? app_name());
    $productUrl  = seo_canonical_url();
    $absImage    = $image !== '' ? absolute_url($image) : '';

    $schemas = seo_default_jsonld($productName, $description, $productUrl, $absImage);

    // Calculate actual active price
    $hasSale = isset($product['sale_price']) && (float)$product['sale_price'] > 0;
    $finalPrice = $hasSale ? (float)$product['sale_price'] : (float)($product['price'] ?? 0);

    $schemas['product'] = [
        '@context'    => 'https://schema.org',
        '@type'       => 'Product',
        'name'        => $productName,
        'description' => $description,
        'url'         => $productUrl,
        'sku'         => !empty($product['sku']) ? (string)$product['sku'] : ('PROD-' . ($product['id'] ?? '0')),
        'brand'       => [
            '@type' => 'Brand',
            'name'  => app_name(),
        ],
        'offers'      => [
            '@type'         => 'Offer',
            'price'         => number_format($finalPrice, 2, '.', ''),
            'priceCurrency' => 'BDT',
            'itemCondition' => 'https://schema.org/NewCondition',
            'availability'  => ((int)($product['stock'] ?? 0) > 0)
                ? 'https://schema.org/InStock'
                : 'https://schema.org/OutOfStock',
            'url'           => $productUrl,
            'hasMerchantReturnPolicy' => [
                '@type'                => 'MerchantReturnPolicy',
                'applicableCountry'    => 'BD',
                'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
                'merchantReturnDays'   => 7,
                'returnMethod'         => 'https://schema.org/ReturnByMail',
                'returnFees'           => 'https://schema.org/ReturnFeesCustomerResponsibility',
            ],
        ],
    ];

    // Only include image when a real image URL exists (a page URL is not valid
    // for Schema.org Product.image).
    if ($absImage !== '') {
        $schemas['product']['image'] = $absImage;
    }

    return $schemas;
}

/**
 * Generate LocalBusiness JSON-LD structured data for the contact page.
 *
 * @return array<string,mixed>
 */
function seo_local_business_jsonld(string $name, string $url = ''): array
{
    $base = rtrim(canonical_base_url(), '/');
    $phone   = site_setting('footer_phone', '');
    $email   = site_setting('footer_email', '');
    $address = site_setting('footer_address_' . app_locale(), site_setting('footer_address_en', ''));
    $geoLat  = site_setting('footer_geo_lat', '');
    $geoLng  = site_setting('footer_geo_lng', '');

    $business = [
        '@context' => 'https://schema.org',
        '@type'    => 'LocalBusiness',
        'name'     => $name,
        'url'      => $url !== '' ? $url : $base . '/',
    ];
    if ($phone !== '') {
        $business['telephone'] = $phone;
    }
    if ($email !== '') {
        $business['email'] = $email;
    }
    if ($address !== '') {
        $business['address'] = [
            '@type'          => 'PostalAddress',
            'streetAddress'  => $address,
            'addressCountry' => 'BD',
        ];
    }
    if ($geoLat !== '' && $geoLng !== '') {
        $business['geo'] = [
            '@type'     => 'GeoCoordinates',
            'latitude'  => (float) $geoLat,
            'longitude' => (float) $geoLng,
        ];
    }

    return ['local_business' => $business];
}

/**
 * Return the story section image path (stored as a standalone setting so it
 * can be uploaded independently of the hero slides).
 */
function story_image_path(): string
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    try {
        $setting = new \App\Models\wsit_Setting();
        $cache = trim($setting->get('story_image', ''));
    } catch (\Throwable $e) {
        $cache = '';
    }
    return $cache;
}

// ---------------------------------------------------------------------------
// Facebook Pixel
// ---------------------------------------------------------------------------

/**
 * Return the merged Facebook Pixel configuration with defaults.
 * Shape: ['pixel_id' => '', 'enabled' => bool, 'test_mode' => bool,
 *          'events' => ['view_content'=>bool, 'add_to_cart'=>bool,
 *                       'initiate_checkout'=>bool, 'purchase'=>bool]]
 */
function facebook_pixel_config(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $default = [
        'pixel_id' => '',
        'enabled'  => false,
        'test_mode' => false,
        'events'   => [
            'view_content'      => true,
            'add_to_cart'       => true,
            'initiate_checkout' => true,
            'purchase'          => true,
        ],
    ];

    try {
        $setting = new \App\Models\wsit_Setting();
        $raw = $setting->get('facebook_pixel', '');
        if ($raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                foreach ($default as $key => $val) {
                    if (!array_key_exists($key, $decoded)) {
                        continue;
                    }
                    if (is_array($val)) {
                        if (is_array($decoded[$key])) {
                            $default[$key] = array_merge($val, $decoded[$key]);
                        }
                    } elseif (is_bool($val)) {
                        $default[$key] = (bool)$decoded[$key];
                    } else {
                        $default[$key] = trim((string)$decoded[$key]);
                    }
                }
            }
        }
    } catch (\Throwable $e) {
        // DB unavailable — fall back to defaults.
    }

    // Pixel is only "enabled" when a pixel ID is present and the master
    // switch is on; an empty ID always disables the snippet.
    $cache = $default;
    $cache['enabled'] = $default['enabled'] && trim((string)$default['pixel_id']) !== '';
    return $cache;
}

/** Whether the Facebook Pixel snippet should render at all. */
function facebook_pixel_enabled(): bool
{
    $cfg = facebook_pixel_config();
    return !empty($cfg['enabled']) && trim((string)$cfg['pixel_id']) !== '';
}

/** The raw pixel ID (empty when not configured). */
function facebook_pixel_id(): string
{
    return trim((string)(facebook_pixel_config()['pixel_id'] ?? ''));
}

/** True when the given event name is toggled on in the admin. */
function facebook_pixel_event_enabled(string $event): bool
{
    $events = facebook_pixel_config()['events'] ?? [];
    return !empty($events[$event]);
}

/** True when test mode is on (events logged, not sent to Facebook). */
function facebook_pixel_test_mode(): bool
{
    return !empty(facebook_pixel_config()['test_mode']);
}

/**
 * Build the standard <script> base snippet for the <head>.
 * Returns an empty string when the pixel is disabled.
 */
function facebook_pixel_base_script(): string
{
    if (!facebook_pixel_enabled()) {
        return '';
    }

    $pixelId = facebook_pixel_id();
    $testMode = facebook_pixel_test_mode() ? 'true' : 'false';

    return <<<HTML
<script>
!function(f,b,e,v,n,t,s)
{if(f.fbq)return;n=f.fbq=function(){n.callMethod?
n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;
n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);
t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];
s.parentNode.insertBefore(t,s)}(window, document,'script',
'https://connect.facebook.net/en_US/fbevents.js');
fbq('init', '{$pixelId}', {test_mode: {$testMode}});
fbq('track', 'PageView');
</script>
<noscript><img height="1" width="1" style="display:none"
src="https://www.facebook.com/tr?id={$pixelId}&ev=PageView&noscript=1"
 /></noscript>
HTML;
}

/**
 * Render a standard event call for the given event name + parameters.
 * Returns '' when the pixel is disabled or the event is toggled off.
 */
function facebook_pixel_track(string $event, array $params = []): string
{
    if (!facebook_pixel_enabled() || !facebook_pixel_event_enabled($event)) {
        return '';
    }

    $json = json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return "fbq('track', '" . e($event) . "', " . $json . ');';
}

// ---------------------------------------------------------------------------
// Steadfast Courier (merchant API)
// ---------------------------------------------------------------------------

/**
 * Steadfast account settings, read from the dashboard settings table.
 *
 * @return array{enabled: bool, api_key: string, secret_key: string, base_url: string, auto_submit: bool}
 */
/**
 * Storefront intro popup: one image or one video, a short title, text and an
 * optional button. Everything comes from Dashboard → Settings → Intro popup.
 * The Bengali fields fall back to the English text when they are empty.
 *
 * @return array{enabled: bool, type: string, image_url: string, video_url: string,
 *               title: string, text: string, cta_label: string, cta_url: string,
 *               delay: int, repeat_days: int}
 */
function intro_popup_config(): array
{
    $isBn  = app_locale() === 'bn';
    $pair  = static function (string $key) use ($isBn): string {
        $en = site_setting($key . '_en', '');
        $bn = site_setting($key . '_bn', '');
        $value = $isBn ? $bn : $en;
        if ($value === '') {
            $value = $isBn ? $en : $bn;
        }
        return $value;
    };

    $imagePath = site_setting('intro_image', '');
    $videoPath = site_setting('intro_video', '');
    $imageUrl  = $imagePath !== '' ? public_url($imagePath) : '';
    $videoUrl  = $videoPath !== '' ? public_url($videoPath) : '';

    $type = site_setting('intro_media_type', 'image') === 'video' ? 'video' : 'image';
    if ($type === 'video' && $videoUrl === '') {
        $type = 'image';
    }
    if ($type === 'image' && $imageUrl === '' && $videoUrl !== '') {
        $type = 'video';
    }

    $ctaUrl = trim(site_setting('intro_cta_url', ''));
    if ($ctaUrl !== '' && !preg_match('#^(https?:)?//#i', $ctaUrl) && !str_starts_with($ctaUrl, 'mailto:')) {
        $ctaUrl = locale_url($ctaUrl);
    }

    return [
        'enabled'     => site_setting('intro_enabled', '0') === '1' && ($imageUrl !== '' || $videoUrl !== ''),
        'type'        => $type,
        'image_url'   => $imageUrl,
        'video_url'   => $videoUrl,
        'title'       => $pair('intro_title'),
        'text'        => $pair('intro_text'),
        'cta_label'   => $pair('intro_cta_label'),
        'cta_url'     => $ctaUrl,
        'delay'       => max(0, min(10, (int)site_setting('intro_delay', '1'))),
        'repeat_days' => max(0, min(365, (int)site_setting('intro_repeat_days', '1'))),
    ];
}

function steadfast_settings(): array
{
    return [
        'enabled'     => site_setting('steadfast_enabled', '0') === '1',
        'api_key'     => site_setting('steadfast_api_key', ''),
        'secret_key'  => site_setting('steadfast_secret_key', ''),
        'base_url'    => 'https://portal.packzy.com/api/v1',
        'auto_submit' => site_setting('steadfast_auto_submit', '0') === '1',
    ];
}

/** True when both merchant API keys are saved and the courier is switched on. */
function steadfast_configured(): bool
{
    $config = steadfast_settings();
    return $config['enabled'] && $config['api_key'] !== '' && $config['secret_key'] !== '';
}

/** Human label for a Steadfast delivery status value. */
function steadfast_status_label(string $status): string
{
    $status = strtolower(trim($status));
    if ($status === '') {
        return '';
    }
    $key = 'sf_status_' . $status;
    $label = trans($key);
    return $label === $key ? $status : $label;
}

/** Booking error turned into something the admin can act on. */
function steadfast_error_text(string $error): string
{
    if ($error === 'not_configured') {
        return trans('admin_steadfast_not_configured');
    }
    if ($error === 'curl_missing') {
        return trans('admin_steadfast_curl_missing');
    }
    return $error !== '' ? $error : trans('admin_steadfast_unknown_error');
}
