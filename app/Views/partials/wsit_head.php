<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($pageTitle) ?></title>
<meta name="theme-color" content="#142e1c">
<?php if (!empty($seoRobots)): ?>
<meta name="robots" content="<?= e($seoRobots) ?>">
<?php endif; ?>
<?php $favicon = site_favicon_url(); ?>
<?php include views_path('partials/wsit_pixel.php'); ?>
<?php
// Google Search only accepts BMP, GIF, ICO, PNG, JPEG, PPM or TIFF for the
// favicon shown in results and looks for /favicon.ico by default: the WebP
// upload in Settings → Branding is ignored there, which left an old icon
// cached in the results. Both files below are rendered from that same upload
// (see wsit_PwaController::faviconIco() and ::icon()).
?>
<link rel="icon" href="<?= e(public_url('favicon.ico')) ?>" sizes="any" type="image/x-icon">
<link rel="icon" type="image/png" sizes="192x192" href="<?= e(site_app_icon_url(192)) ?>">
<?php if ($favicon !== ''): ?>
<link rel="icon" href="<?= e($favicon) ?>">
<?php else: ?>
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🍯</text></svg>">
<?php endif; ?>
<?php
// Installable mobile app (PWA): the manifest and icons are served by
// wsit_PwaController, the service worker is registered in wsit_main.php.
?>
<link rel="manifest" href="<?= e(public_url('manifest.webmanifest')) ?>">
<link rel="apple-touch-icon" sizes="180x180" href="<?= e(site_app_icon_url(180)) ?>">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="<?= e(trans('site_name')) ?>">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="application-name" content="<?= e(trans('site_name')) ?>">
<?php
// Compiled storefront stylesheet: Tailwind utilities + self-hosted fonts
// (Hind Siliguri / Noto Sans Bengali). Replaces the Tailwind Play CDN.
// Rebuild with `npm run build:css` after changing storefront markup.
?>
<link rel="stylesheet" href="<?= e(asset_url('css/app.css')) ?>">
<?php
// Taka-sign face: the Latin sans stack has no ৳, which made it render from a
// system fallback at a smaller size than the digits. Small file, own link so a
// Tailwind rebuild cannot drop it.
?>
<link rel="stylesheet" href="<?= e(asset_url('css/taka.css')) ?>">
<?php
// Tiny per-request config for the static assets/js/app.js bundle. Everything
// else on the page is now cacheable.
?>
<?php include views_path('partials/wsit_seo.php'); ?>
<script>window.MF_CONFIG = <?= json_encode([
    'csrf'          => csrf_token(),
    'cartAdd'       => locale_url('/cart/add'),
    'cartItems'     => locale_url('/cart/items'),
    'cartUpdate'    => locale_url('/cart/update'),
    'cartVariant'   => locale_url('/cart/variant'),
    'cartRemove'    => locale_url('/cart/remove'),
    'cartClear'     => locale_url('/cart/clear'),
    'searchSuggest' => locale_url('/search/suggest'),
    'searchResults' => locale_url('/products'),
    'searchLog'     => locale_url('/search/log'),
], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
