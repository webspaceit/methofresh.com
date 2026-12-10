<?php
$pageTitle = $pageTitle ?? app_name();
$currentUser = current_user();
$cartCount = guest_cart_count();
$locale = app_locale();
?>
<!DOCTYPE html>
<html lang="<?= e($locale) ?>">
<?php include views_path('partials/wsit_head.php'); ?>
<body class="flex flex-col min-h-screen bg-cream text-brand-900 font-sans" x-data="store({ cartCount: <?= (int)$cartCount ?>, itemsLabel: '<?= e(trans('cart_items_count')) ?>', isBn: <?= $locale === 'bn' ? 'true' : 'false' ?>, message: '' })">

    <?php include views_path('partials/wsit_header.php'); ?>

    <main class="flex-1">
        <?= $content ?>
    </main>

    <?php include views_path('partials/wsit_footer.php'); ?>
    <?php include views_path('partials/wsit_intro-popup.php'); ?>
    <?php include views_path('partials/wsit_app-banner.php'); ?>
    <?php include views_path('partials/wsit_cart-drawer.php'); ?>
    <?php include views_path('partials/wsit_flash.php'); ?>

    <?php // app.js must be requested BEFORE alpine.min.js (both `defer`, so they
          // execute in document order): it registers the `alpine:init` listener
          // that defines the store/liveSearch Alpine components. ?>
    <?php // Installable mobile app (PWA): register the service worker so the shop
          // opens in its own window and already-visited pages work offline. ?>
    <script>
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () {
            navigator.serviceWorker.register(<?= json_encode(public_url('sw.js')) ?>, { scope: <?= json_encode(public_url('/')) ?> }).catch(function () {});
        });
    }
    </script>
    <script src="<?= e(asset_url('js/app.js')) ?>" defer></script>
    <script src="<?= e(asset_url('js/alpine.min.js')) ?>" defer></script>
    <?php include views_path('partials/wsit_icons.php'); ?>
    <style>[x-cloak]{display:none!important}</style>
</body>
</html>