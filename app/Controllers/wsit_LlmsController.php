<?php

namespace App\Controllers;

use App\Core\wsit_Controller;
use App\Models\wsit_Category;
use App\Models\wsit_Page;
use App\Models\wsit_Product;

/**
 * Serves /llms.txt — a Markdown site summary for AI assistants and crawlers.
 *
 * The file follows the llms.txt convention (https://llmstxt.org/): an H1
 * title, a blockquote summary, key facts, and H2 sections of links. Catalog
 * sections are built from the live database (active categories, products and
 * pages) so the summary never drifts from the storefront.
 */
class wsit_LlmsController extends wsit_Controller
{
    public function index(): void
    {
        $locale = 'en';
        $en = require base_path('app/Lang/wsit_en.php');

        $baseUrl = rtrim(canonical_base_url(), '/');
        $defaultLocale = (string) config('app.default_locale', $locale);
        if (!in_array($defaultLocale, locales(), true)) {
            $defaultLocale = $locale;
        }

        $productModel  = new wsit_Product();
        $categoryModel = new wsit_Category();
        $pageModel     = new wsit_Page();

        $categories = $categoryModel->localized($categoryModel->allWithCounts(true), $locale);
        $products   = $productModel->localized($productModel->allActive(), $locale);
        $pages      = $pageModel->localized($pageModel->allActive(), $locale);

        $url = function (string $path = '') use ($baseUrl, $defaultLocale): string {
            $url = $baseUrl . '/' . $defaultLocale;
            if ($path !== '') {
                $url .= '/' . ltrim($path, '/');
            }
            return $url;
        };

        $lines = [];
        $lines[] = '# MethoFresh';
        $lines[] = '';

        $about = trim(site_setting('footer_about_en', ''));
        $tagline = (string) ($en['tagline'] ?? '');
        $summary = $about !== ''
            ? $about
            : trim($tagline . ' — ' . (string) ($en['hero_subtitle'] ?? ''));
        if ($summary !== '') {
            $lines[] = '> ' . $summary;
            $lines[] = '';
        }

        $lines[] = 'MethoFresh is an online store in Bangladesh selling pure date palm gur, patali, cold-pressed mustard oil and freshly ground spices, delivered to customers nationwide.';
        $lines[] = 'The storefront is available in English (`/' . $defaultLocale . '/`) and Bangla (`/bn/`); every page can be opened in either language by switching the URL prefix.';
        $lines[] = '';

        $facts = [];
        if ($tagline !== '') {
            $facts[] = 'Quality guarantee: ' . $tagline . '.';
        }
        if (!empty($en['land_why_3_text'])) {
            $facts[] = 'Delivery: ' . $en['land_why_3_text'];
        }
        if (!empty($en['ann_cod'])) {
            $facts[] = 'Payment: ' . $en['ann_cod'] . '; advance payment via bKash, Nagad, Rocket or card is also available.';
        }
        $phone   = trim(site_setting('footer_phone', ''));
        $email   = trim(site_setting('footer_email', ''));
        $address = trim(site_setting('footer_address_en', ''));
        if ($phone !== '') {
            $facts[] = 'Phone / WhatsApp: ' . $phone . '.';
        }
        if ($email !== '') {
            $facts[] = 'Email: ' . $email . '.';
        }
        if ($address !== '') {
            $facts[] = 'Location: ' . $address . '.';
        }
        if ($facts) {
            $lines[] = '## Key facts';
            $lines[] = '';
            foreach ($facts as $fact) {
                $lines[] = '- ' . $fact;
            }
            $lines[] = '';
        }

        $lines[] = '## Main pages';
        $lines[] = '';
        $lines[] = '- [Home](' . $url('') . '): Storefront landing page and featured products.';
        $lines[] = '- [Products](' . $url('products') . '): Full catalog of all available products.';
        $lines[] = '- [Categories](' . $url('categories') . '): Browse the catalog by product category.';
        $lines[] = '- [Contact](' . $url('contact') . '): Contact form and customer support details.';
        $lines[] = '';

        if ($categories) {
            $lines[] = '## Categories';
            $lines[] = '';
            foreach ($categories as $category) {
                $name = $this->clean((string) ($category['name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $desc = $this->clean((string) ($category['description'] ?? ''));
                $desc = $this->excerpt($desc, 160);
                $count = (int) ($category['product_count'] ?? 0);
                $meta = $count . ' product' . ($count === 1 ? '' : 's');
                if ($desc !== '') {
                    $meta .= ' — ' . $desc;
                }
                $lines[] = '- [' . $this->mdLabel($name) . '](' . $url('categories/' . rawurlencode((string) $category['slug'])) . '): ' . $meta;
            }
            $lines[] = '';
        }

        if ($products) {
            $lines[] = '## Products';
            $lines[] = '';
            $lines[] = 'Prices are in Bangladeshi Taka (BDT, ৳).';
            $lines[] = '';
            foreach ($products as $product) {
                $name = $this->clean((string) ($product['name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $parts = [];
                $categoryName = $this->clean((string) ($product['category_name'] ?? ''));
                if ($categoryName !== '') {
                    $parts[] = $categoryName;
                }
                $desc = $this->excerpt($this->clean((string) ($product['description'] ?? '')), 140);
                if ($desc !== '') {
                    $parts[] = $desc;
                }

                $meta = [];
                if ((int) ($product['category_hide_price'] ?? 0) !== 1) {
                    $price = $this->price($product['price'] ?? null);
                    $sale = $this->price($product['sale_price'] ?? null);
                    if ($sale !== '' && (float) ($product['sale_price'] ?? 0) < (float) ($product['price'] ?? 0)) {
                        $meta[] = '৳' . $sale . ' (regular ৳' . $price . ')';
                    } elseif ($price !== '') {
                        $meta[] = '৳' . $price;
                    }
                }
                $meta[] = ((int) ($product['stock'] ?? 0) > 0) ? 'in stock' : 'out of stock';
                $parts[] = implode(', ', $meta);

                $lines[] = '- [' . $this->mdLabel($name) . '](' . $url('products/' . rawurlencode((string) $product['slug'])) . '): ' . implode(' — ', $parts);
            }
            $lines[] = '';
        }

        $staticPages = array_values(array_filter($pages, static function (array $page): bool {
            return ($page['slug'] ?? '') !== 'contact' && trim((string) ($page['title'] ?? '')) !== '';
        }));
        if ($staticPages) {
            $lines[] = '## Pages';
            $lines[] = '';
            foreach ($staticPages as $page) {
                $title = $this->clean((string) $page['title']);
                $lines[] = '- [' . $this->mdLabel($title) . '](' . $url('pages/' . rawurlencode((string) $page['slug'])) . ')';
            }
            $lines[] = '';
        }

        $lines[] = '## Resources';
        $lines[] = '';
        $lines[] = '- [XML Sitemap](' . $baseUrl . '/sitemap.xml): Complete list of indexable URLs in English and Bangla.';
        $lines[] = '';

        if (ob_get_level() > 0) {
            ob_clean();
        }
        header('Content-Type: text/plain; charset=utf-8');
        header_remove('Pragma');
        header_remove('Expires');
        header('Cache-Control: public, max-age=3600');
        echo implode("\n", $lines);
        exit;
    }

    /** Collapse HTML/whitespace from admin-entered text into one plain line. */
    private function clean(string $text): string
    {
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    private function excerpt(string $text, int $limit): string
    {
        if ($text === '' || mb_strlen($text) <= $limit) {
            return $text;
        }
        return rtrim(mb_substr($text, 0, $limit)) . '…';
    }

    private function mdLabel(string $text): string
    {
        return str_replace(['[', ']'], ['\[', '\]'], $text);
    }

    private function price(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        $amount = (float) $value;
        if ($amount <= 0) {
            return '';
        }
        $decimals = abs($amount - round($amount)) > 0.001 ? 2 : 0;
        return number_format($amount, $decimals);
    }
}
