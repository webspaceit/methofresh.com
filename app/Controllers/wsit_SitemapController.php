<?php

namespace App\Controllers;

use App\Core\wsit_Controller;
use App\Models\wsit_Category;
use App\Models\wsit_Page;
use App\Models\wsit_Product;

/**
 * Generates a dynamic XML sitemap (sitemap.xml) for search engines.
 *
 * The sitemap is built on every request from the live database, so it
 * always reflects the current set of pages, categories and products —
 * including both locales (en/bn) when the app is configured with them.
 *
 * Every URL lists its en/bn alternate plus x-default so Google can pair
 * the two language versions directly from the sitemap, and every entry
 * carries a lastmod so re-crawls are prioritised correctly.
 */
class wsit_SitemapController extends wsit_Controller
{
    public function index(): void
    {
        $productModel  = new wsit_Product();
        $categoryModel = new wsit_Category();
        $pageModel     = new wsit_Page();

        $locales = locales();
        $baseUrl = rtrim(canonical_base_url(), '/');

        // x-default must point at the same locale the <head> hreflang tags use.
        $defaultLocale = (string) config('app.default_locale', $locales[0] ?? 'en');
        if (!in_array($defaultLocale, $locales, true)) {
            $defaultLocale = $locales[0] ?? 'en';
        }

        // Relative path (without the /en or /bn prefix) => sitemap entry.
        // Hubs are listed first, then products, categories and static pages.
        $entries = [
            ''           => ['changefreq' => 'daily',   'priority' => '1.0'],
            'products'   => ['changefreq' => 'daily',   'priority' => '0.9'],
            'categories' => ['changefreq' => 'weekly',  'priority' => '0.8'],
        ];

        // Newest content timestamp, used as lastmod for the listing pages
        // (they change whenever a product, category or page is added).
        $latest = null;
        $touch  = static function (string|null $timestamp) use (&$latest): void {
            if (empty($timestamp)) {
                return;
            }
            $ts = strtotime($timestamp);
            if ($ts !== false && ($latest === null || $ts > $latest)) {
                $latest = $ts;
            }
        };

        foreach ($locales as $loc) {
            // Products — each with its Google Image extension.
            foreach ($productModel->localized($productModel->allActive(), $loc) as $p) {
                $touch($p['updated_at'] ?? $p['created_at'] ?? null);

                $path = 'products/' . $p['slug'];
                if (!isset($entries[$path])) {
                    $stamp = !empty($p['updated_at']) ? $p['updated_at'] : ($p['created_at'] ?? null);
                    $entries[$path] = [
                        'changefreq' => 'weekly',
                        'priority'   => '0.8',
                        'lastmod'    => !empty($stamp) ? date('c', strtotime($stamp)) : null,
                    ];
                }

                if (!empty($p['image'])) {
                    $entries[$path]['image'] = [
                        'loc'   => absolute_url(image_url($p['image'], $p['name'] ?? '', 1200)),
                        'title' => $p['name'] ?? ($p['name_en'] ?? ''),
                    ];
                }
            }

            // Categories.
            foreach ($categoryModel->localized($categoryModel->allWithCounts(true), $loc) as $c) {
                $touch($c['updated_at'] ?? $c['created_at'] ?? null);

                $path = 'categories/' . $c['slug'];
                if (!isset($entries[$path])) {
                    $entries[$path] = [
                        'changefreq' => 'weekly',
                        'priority'   => '0.7',
                        'lastmod'    => !empty($c['created_at']) ? date('c', strtotime($c['created_at'])) : null,
                    ];
                }
            }

            // Static pages — 'contact' is skipped because the standalone
            // /{locale}/contact route is listed below instead.
            foreach ($pageModel->localized($pageModel->allActive(), $loc) as $pg) {
                if (($pg['slug'] ?? '') === 'contact') {
                    continue;
                }

                $touch($pg['updated_at'] ?? $pg['created_at'] ?? null);

                $path = 'pages/' . $pg['slug'];
                if (!isset($entries[$path])) {
                    $entries[$path] = [
                        'changefreq' => 'monthly',
                        'priority'   => '0.5',
                        'lastmod'    => !empty($pg['created_at']) ? date('c', strtotime($pg['created_at'])) : null,
                    ];
                }
            }
        }

        // Contact page — always indexable.
        $entries['contact'] = [
            'changefreq' => 'monthly',
            'priority'   => '0.5',
        ];

        // Listing pages get the newest content date; dates in the future are
        // never emitted (Google distrusts them).
        $hubStamp = ($latest !== null && $latest <= time()) ? date('c', $latest) : null;
        if ($hubStamp !== null) {
            foreach (['', 'products', 'categories', 'contact'] as $hub) {
                $entries[$hub]['lastmod'] = $hubStamp;
            }
        }

        $urls = [];
        foreach ($entries as $path => $entry) {
            $alternates = [];
            foreach ($locales as $loc) {
                $alternates[] = [
                    'lang' => $loc,
                    'url'  => $this->localeUrl($baseUrl, $loc, (string) $path),
                ];
            }
            $alternates[] = [
                'lang' => 'x-default',
                'url'  => $this->localeUrl($baseUrl, $defaultLocale, (string) $path),
            ];

            foreach ($locales as $loc) {
                $urls[] = [
                    'loc'        => $this->localeUrl($baseUrl, $loc, (string) $path),
                    'lastmod'    => $entry['lastmod'] ?? null,
                    'changefreq' => $entry['changefreq'],
                    'priority'   => $entry['priority'],
                    'alternates' => $alternates,
                    'image'      => $entry['image'] ?? null,
                ];
            }
        }

        header('Content-Type: application/xml; charset=utf-8');
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"'
            . ' xmlns:xhtml="http://www.w3.org/1999/xhtml"'
            . ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
        foreach ($urls as $entry) {
            echo "  <url>\n";
            echo '    <loc>' . e($entry['loc']) . "</loc>\n";
            if (!empty($entry['lastmod'])) {
                echo '    <lastmod>' . e($entry['lastmod']) . "</lastmod>\n";
            }
            echo '    <changefreq>' . e($entry['changefreq']) . "</changefreq>\n";
            echo '    <priority>' . e($entry['priority']) . "</priority>\n";
            foreach ($entry['alternates'] as $alt) {
                echo '    <xhtml:link rel="alternate" hreflang="' . e($alt['lang'])
                    . '" href="' . e($alt['url']) . '"/>' . "\n";
            }
            if (!empty($entry['image']['loc'])) {
                echo "    <image:image>\n";
                echo '      <image:loc>' . e($entry['image']['loc']) . "</image:loc>\n";
                if (!empty($entry['image']['title'])) {
                    echo '      <image:title>' . e($entry['image']['title']) . "</image:title>\n";
                }
                echo "    </image:image>\n";
            }
            echo "  </url>\n";
        }
        echo "</urlset>\n";
        exit;
    }

    /**
     * Absolute URL for one locale + locale-less relative path.
     */
    private function localeUrl(string $baseUrl, string $locale, string $path): string
    {
        $url = $baseUrl . '/' . $locale;
        if ($path !== '') {
            $url .= '/' . ltrim($path, '/');
        }
        return $url;
    }
}
