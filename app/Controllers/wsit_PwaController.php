<?php

namespace App\Controllers;

use App\Core\wsit_Controller;

/**
 * Progressive Web App endpoints.
 *
 * These three responses (manifest, service worker and offline page) turn the
 * storefront into an installable app on a phone: browsers use the manifest for
 * the icon, name, theme colour and standalone display mode, iOS uses the
 * apple-touch-icon + apple-mobile-web-app meta tags, and the service worker
 * keeps already-visited pages and the CSS/JS bundle working offline.
 *
 * They are registered as raw routes (no locale prefix) in public/wsit_index.php
 * so the URLs are stable: /manifest.webmanifest, /sw.js, /offline.
 */
class wsit_PwaController extends wsit_Controller
{
    public function manifest(): void
    {
        $name = trim((string) trans('site_name'));
        if ($name === '') {
            $name = app_name();
        }

        $theme = $this->safeColor(site_setting('header_bg_color'), '#142e1c');

        // Icons are rendered from the favicon uploaded in Settings → Branding
        // (see site_app_icon_url() and icon()), so the installed app looks the
        // same as the browser tab. The bundled artwork is the fallback when no
        // raster favicon is set.
        $favicon = site_favicon_url();
        $icons = [
            ['src' => site_app_icon_url(192), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => site_app_icon_url(512), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => site_app_icon_url(512, true), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
        ];

        // An SVG/ICO favicon cannot be rasterised by GD. Keep it in the list so
        // browsers that accept it use it for the install icon, while the
        // bundled PNGs above satisfy the declared-size install criteria.
        if ($favicon !== '' && site_favicon_raster_path() === '') {
            array_unshift($icons, [
                'src'     => $favicon,
                'sizes'   => 'any',
                'type'    => str_ends_with(strtolower((string) parse_url($favicon, PHP_URL_PATH)), '.svg') ? 'image/svg+xml' : 'image/png',
                'purpose' => 'any',
            ]);
        }

        $shortcutIcon = [['src' => site_app_icon_url(192), 'sizes' => '192x192', 'type' => 'image/png']];

        $manifest = [
            'id'               => public_url('/'),
            'name'             => $name,
            'short_name'       => mb_substr($name, 0, 12),
            'start_url'        => locale_url('/'),
            'scope'            => public_url('/'),
            // "standalone" is what makes the site installable: Chrome only
            // shows its "Install app" prompt (and fires beforeinstallprompt)
            // for a manifest whose display mode is standalone, minimal-ui or
            // fullscreen. "browser" (the previous value) silently disabled
            // every download/install path on Chrome. display_override is listed
            // first because browsers honour it before `display`.
            'display'          => 'standalone',
            'display_override' => ['standalone', 'minimal-ui'],
            'orientation'      => 'portrait',
            'theme_color'      => $theme,
            'background_color' => '#ffffff',
            'lang'             => app_locale(),
            'dir'              => 'ltr',
            'categories'       => ['shopping', 'food'],
            // The shop is a web app, not a wrapper around a store listing.
            'prefer_related_applications' => false,
            'icons'            => $icons,
            'shortcuts'        => [
                [
                    'name'  => trans('nav_products'),
                    'url'   => locale_url('/products'),
                    'icons' => $shortcutIcon,
                ],
                [
                    'name'  => trans('nav_cart'),
                    'url'   => locale_url('/cart'),
                    'icons' => $shortcutIcon,
                ],
                [
                    'name'  => trans('nav_account'),
                    'url'   => locale_url('/account'),
                    'icons' => $shortcutIcon,
                ],
            ],
        ];

        if (ob_get_level() > 0) {
            ob_clean();
        }
        header('Content-Type: application/manifest+json; charset=utf-8');
        header('Cache-Control: no-cache, must-revalidate');
        echo json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }

    /**
     * PNG app icon derived from the uploaded favicon.
     *
     * iOS ignores the manifest and needs a real 180×180 PNG, and Android
     * launchers pick 192/512 PNGs; the favicon itself is often a single WebP
     * or a non-square image. This renders the favicon into the required square
     * PNGs (cropped to fill for "any", inset into the 80% safe zone for
     * "maskable") and caches them under var-cache/app-icons. The URL carries a
     * fingerprint, so a new favicon upload produces new files.
     */
    public function icon(string $file): void
    {
        if (!preg_match('/^(maskable-)?(180|192|512)-([a-f0-9]{10})\.png$/', $file, $matches)) {
            $this->notFound();
        }

        $maskable = $matches[1] !== '';
        $size     = (int) $matches[2];

        // Only the current fingerprint is honoured: anything else is stale or
        // made up, and rendering it would fill var-cache with unused images.
        $stamp = site_app_icon_stamp($size, $maskable);
        if ($stamp === '' || !hash_equals($stamp, $matches[3])) {
            $this->notFound();
        }

        $path = $this->faviconIcon($size, $maskable);
        if ($path === null) {
            $this->notFound();
        }

        if (ob_get_level() > 0) {
            ob_clean();
        }
        header('Content-Type: image/png');
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: public, max-age=31536000, immutable');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }

    /**
     * /favicon.ico — the icon Google and older browsers fetch by default.
     *
     * Google Search only accepts BMP, GIF, ICO, PNG, JPEG, PPM or TIFF for the
     * favicon shown in results, so a WebP upload is ignored there and Google
     * kept an old cached icon. This serves a real multi-size ICO rendered from
     * the favicon in Settings → Branding, at the stable root URL Google
     * documents (see also site_ico_from_png()).
     */
    public function faviconIco(): void
    {
        $path = $this->faviconIcoPath();
        if ($path === null) {
            $this->notFound();
        }

        if (ob_get_level() > 0) {
            ob_clean();
        }
        header('Content-Type: image/x-icon');
        header('Content-Length: ' . filesize($path));
        // One hour, not a year: Google refetches the favicon for weeks after a
        // change, and a long-lived copy at the CDN would keep the old icon in
        // results. The file is rebuilt whenever the favicon changes.
        header('Cache-Control: public, max-age=3600');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }

    /** Path of the .ico built from the uploaded favicon, else the bundled one. */
    private function faviconIcoPath(): ?string
    {
        $source = site_favicon_raster_path();
        if ($source !== '') {
            $png = site_app_icon_png($source, 192);
            if ($png !== null) {
                return site_ico_from_png($png, [16, 32, 48]);
            }
        }

        $fallback = public_path('assets/app/icon-192.png');
        return is_file($fallback) ? site_ico_from_png($fallback, [16, 32, 48]) : null;
    }

    /** Path of the PNG for this size, generated from the favicon or bundled. */
    private function faviconIcon(int $size, bool $maskable): ?string
    {
        $source = site_favicon_raster_path();
        if ($source !== '') {
            $generated = site_app_icon_png($source, $size, $maskable);
            if ($generated !== null) {
                return $generated;
            }
        }

        $fallback = public_path('assets/app/' . ($maskable
            ? 'icon-maskable-512.png'
            : ($size === 180 ? 'icon-180.png' : 'icon-' . $size . '.png')));
        return is_file($fallback) ? $fallback : null;
    }

    private function notFound(): void
    {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Not found';
        exit;
    }

    public function serviceWorker(): void
    {
        $css = public_path('assets/css/app.css');
        $js  = public_path('assets/js/app.js');
        // The precached app icon is part of the cache too, but a new icon never
        // touches the CSS/JS bundles: without an icon in the fingerprint, a
        // device would keep serving the previous icon from its old cache.
        $mtimes = [
            is_file($css) ? (int) filemtime($css) : 0,
            is_file($js) ? (int) filemtime($js) : 0,
        ];
        foreach (glob(public_path('assets/app') . '/*.png') ?: [] as $icon) {
            $mtimes[] = (int) filemtime($icon);
        }
        $version = 'v1-' . max($mtimes);

        $precache = array_values(array_filter([
            asset_url('css/app.css'),
            asset_url('js/app.js'),
            asset_url('js/alpine.min.js'),
            public_url('assets/app/icon-192.png'),
            public_url('offline'),
        ]));

        $script = <<<'JS'
/* Metho Fresh service worker — generated by wsit_PwaController. */
const VERSION = '__VERSION__';
const PRECACHE = __PRECACHE__;
const OFFLINE = '__OFFLINE__';
const PRIVATE = __PRIVATE__;

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(VERSION)
            .then((cache) => cache.addAll(PRECACHE).catch(() => undefined))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((key) => key !== VERSION).map((key) => caches.delete(key))))
            .then(() => self.clients.claim())
    );
});

function isPrivate(url) {
    return PRIVATE.some((path) => url.pathname.startsWith(path));
}

function putInCache(request, response) {
    if (!response || !response.ok) return;
    // Never store responses the app marked as private/no-store.
    if (/no-store/i.test(response.headers.get('Cache-Control') || '')) return;
    const copy = response.clone();
    caches.open(VERSION).then((cache) => cache.put(request, copy)).catch(() => undefined);
}

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') return;

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;
    if (isPrivate(url)) return;

    // Pages: fresh copy when online, last cached copy when the network is gone.
    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request)
                .then((response) => {
                    putInCache(request, response);
                    return response;
                })
                .catch(async () => {
                    const cached = await caches.match(request, { ignoreSearch: true });
                    if (cached) return cached;
                    const home = await caches.match('/');
                    if (home) return home;
                    const offline = await caches.match(OFFLINE);
                    return offline || new Response('Offline', { status: 503, headers: { 'Content-Type': 'text/plain' } });
                })
        );
        return;
    }

    // Static assets (CSS/JS/fonts/images): serve the cached copy instantly and
    // refresh it in the background.
    if (/\.(?:css|js|woff2?|ttf|png|jpe?g|webp|gif|svg|ico|avif)$/i.test(url.pathname)) {
        // CSS/JS are requested with ?v=<mtime>, which is the only cache-buster
        // after a deploy. Matching them with ignoreSearch would keep returning
        // the previous bundle, so a freshly shipped app.js would never run.
        const versioned = /\.(?:css|js)$/i.test(url.pathname);
        const cachedMatch = versioned
            ? caches.match(request)
            : caches.match(request, { ignoreSearch: true });
        event.respondWith(
            cachedMatch.then((cached) => {
                const network = fetch(request)
                    .then((response) => {
                        putInCache(request, response);
                        return response;
                    })
                    .catch(() => cached);
                return cached || network;
            })
        );
    }
});
JS;

        $script = str_replace(
            ['__VERSION__', '__PRECACHE__', '__OFFLINE__', '__PRIVATE__'],
            [
                $version,
                json_encode($precache, JSON_UNESCAPED_SLASHES),
                public_url('offline'),
                json_encode($this->privatePrefixes(), JSON_UNESCAPED_SLASHES),
            ],
            $script
        );

        if (ob_get_level() > 0) {
            ob_clean();
        }
        header('Content-Type: application/javascript; charset=utf-8');
        header('Cache-Control: no-cache, must-revalidate');
        header('Service-Worker-Allowed: ' . public_url('/'));
        echo $script;
        exit;
    }

    public function offline(): void
    {
        $isBn  = app_locale() === 'bn';
        $name  = trim((string) trans('site_name')) ?: app_name();
        $title = $isBn ? 'আপনি এখন অফলাইনে আছেন' : "You're offline";
        $text  = $isBn
            ? 'ইন্টারনেট সংযোগ ফিরে এলে আবার চেষ্টা করুন। আগে দেখা পেজগুলো এখনও খোলা যাবে।'
            : 'Check your connection and try again. Pages you already visited are still available.';
        $button = $isBn ? 'আবার চেষ্টা করুন' : 'Try again';
        $home   = locale_url('/');
        $homeLabel = $isBn ? 'হোমে যান' : 'Go to home';

        if (ob_get_level() > 0) {
            ob_clean();
        }
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: public, max-age=86400');
        ?>
<!DOCTYPE html>
<html lang="<?= e(app_locale()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($title) ?> — <?= e($name) ?></title>
<meta name="theme-color" content="#142e1c">
<link rel="manifest" href="<?= e(public_url('manifest.webmanifest')) ?>">
<style>
    * { box-sizing: border-box; }
    body {
        margin: 0; min-height: 100vh; display: flex; flex-direction: column;
        align-items: center; justify-content: center; gap: 14px; padding: 32px 24px;
        background: #fbf7ef; color: #142e1c; text-align: center;
        font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
    }
    .badge {
        width: 64px; height: 64px; border-radius: 18px; display: grid; place-items: center;
        background: #142e1c; color: #fbbf24; font-size: 30px; font-weight: 700;
        box-shadow: 0 12px 28px rgba(20, 46, 28, .22);
    }
    h1 { font-size: 1.25rem; margin: 4px 0 0; }
    p { margin: 0; max-width: 340px; line-height: 1.6; color: #57534e; font-size: .95rem; }
    .actions { display: flex; gap: 10px; margin-top: 10px; flex-wrap: wrap; justify-content: center; }
    button, a {
        font: inherit; font-weight: 600; font-size: .9rem; text-decoration: none;
        padding: 11px 20px; border-radius: 10px; cursor: pointer; border: 1px solid transparent;
    }
    button { background: #142e1c; color: #fff; }
    a { background: transparent; color: #142e1c; border-color: #d6d3d1; }
</style>
</head>
<body>
    <div class="badge"><?= e(mb_substr($name, 0, 1)) ?></div>
    <h1><?= e($title) ?></h1>
    <p><?= e($text) ?></p>
    <div class="actions">
        <button type="button" onclick="location.reload()"><?= e($button) ?></button>
        <a href="<?= e($home) ?>"><?= e($homeLabel) ?></a>
    </div>
</body>
</html>
        <?php
        exit;
    }

    /**
     * URL path prefixes that must never be cached (they contain per-user or
     * checkout state, or dashboard pages that are always rendered fresh).
     */
    private function privatePrefixes(): array
    {
        $base = rtrim(base_url_path(), '/');
        $paths = [];
        foreach (['/mf-dashboard', '/checkout', '/cart', '/account', '/login', '/logout', '/reset-password', '/forgot-password'] as $path) {
            $paths[] = $base . $path;
        }
        return $paths;
    }

    private function safeColor(string $value, string $fallback): string
    {
        $value = trim($value);
        if (preg_match('/^#[0-9a-fA-F]{3,8}$/', $value) || preg_match('/^[a-zA-Z]{3,20}$/', $value)) {
            return $value;
        }
        return $fallback;
    }
}
