<?php

declare(strict_types=1);

/**
 * Front controller — every request passes through here.
 */

require_once dirname(__DIR__) . '/app/wsit_bootstrap.php';

use App\Core\wsit_Router;
use App\Controllers\wsit_AuthController;
use App\Controllers\wsit_CartController;
use App\Controllers\wsit_CategoryController;
use App\Controllers\wsit_CheckoutController;
use App\Controllers\wsit_ContactController;
use App\Controllers\wsit_ErrorController;
use App\Controllers\wsit_HomeController;
use App\Controllers\wsit_LlmsController;
use App\Controllers\wsit_OrderController;
use App\Controllers\wsit_ProductController;
use App\Controllers\wsit_AdminController;
use App\Controllers\wsit_AdminProductController;
use App\Controllers\wsit_AdminCategoryController;
use App\Controllers\wsit_AdminPageController;
use App\Controllers\wsit_AdminMessagingController;
use App\Controllers\wsit_AdminWhatsAppCampaignController;
use App\Controllers\wsit_MessengerWebhookController;
use App\Controllers\wsit_PageController;
use App\Controllers\wsit_PwaController;
use App\Controllers\wsit_SitemapController;
use App\Controllers\wsit_WhatsAppWebhookController;

$router = app()->router;

// ---- Storefront ----
$router->get('/',                        [wsit_HomeController::class, 'index']);
$router->post('/',                       [wsit_HomeController::class, 'newsletter']);
$router->get('/products',                [wsit_ProductController::class, 'index']);
$router->get('/products/load-more',      [wsit_ProductController::class, 'loadMore']);
$router->get('/products/{slug}',         [wsit_ProductController::class, 'show']);
$router->get('/search/suggest',          [wsit_ProductController::class, 'suggest']);
$router->post('/search/log',            [wsit_ProductController::class, 'logClick']);
$router->get('/categories',              [wsit_CategoryController::class, 'index']);
$router->get('/categories/{slug}',       [wsit_CategoryController::class, 'show']);
$router->get('/pages/{slug}',            [wsit_PageController::class, 'show']);
$router->get('/sitemap.xml',            [wsit_SitemapController::class, 'index']);
$router->addRaw('GET', '/llms.txt',      [wsit_LlmsController::class, 'index']);

// ---- Mobile app (PWA) — raw URLs, no locale prefix ----
$router->addRaw('GET', '/manifest.webmanifest', [wsit_PwaController::class, 'manifest']);
$router->addRaw('GET', '/app-icon/{file}',       [wsit_PwaController::class, 'icon']);
$router->addRaw('GET', '/favicon.ico',            [wsit_PwaController::class, 'faviconIco']);
$router->addRaw('GET', '/sw.js',                [wsit_PwaController::class, 'serviceWorker']);
$router->addRaw('GET', '/offline',              [wsit_PwaController::class, 'offline']);

// ---- Cart ----
$router->get('/cart',                    [wsit_CartController::class, 'index']);
$router->get('/cart/items',              [wsit_CartController::class, 'items']);
$router->post('/cart/add',               [wsit_CartController::class, 'add']);
$router->post('/cart/update',            [wsit_CartController::class, 'update']);
$router->post('/cart/variant',           [wsit_CartController::class, 'changeVariant']);
$router->post('/cart/remove',            [wsit_CartController::class, 'remove']);
$router->post('/cart/clear',             [wsit_CartController::class, 'destroy']);
$router->post('/cart/coupon',            [wsit_CartController::class, 'applyCoupon']);

// ---- Checkout ----
$router->get('/checkout',                [wsit_CheckoutController::class, 'show']);
$router->post('/checkout',               [wsit_CheckoutController::class, 'place']);
$router->get('/order/success/{number}',  [wsit_CheckoutController::class, 'success']);

// ---- Contact ----
$router->get('/contact',                  [wsit_ContactController::class, 'show']);
$router->post('/contact/submit',          [wsit_ContactController::class, 'submit']);
$router->get('/contact/captcha',          [wsit_ContactController::class, 'captchaImage']);

// ---- Auth ----
$router->get('/login',                   [wsit_AuthController::class, 'showLogin']);
$router->post('/login',                  [wsit_AuthController::class, 'login']);
$router->get('/register',                [wsit_AuthController::class, 'showRegister']);
$router->post('/register',               [wsit_AuthController::class, 'register']);
$router->get('/forgot-password',          [wsit_AuthController::class, 'showForgotPassword']);
$router->post('/forgot-password',         [wsit_AuthController::class, 'requestPasswordReset']);
$router->get('/reset-password',           [wsit_AuthController::class, 'showResetPassword']);
$router->post('/reset-password',          [wsit_AuthController::class, 'resetPassword']);
$router->get('/logout',                  [wsit_AuthController::class, 'logout']);

// ---- Account ----
$router->get('/account',                 [wsit_OrderController::class, 'account']);
$router->get('/account/orders/{id}',     [wsit_OrderController::class, 'show']);
$router->post('/account/orders/{id}/cancel', [wsit_OrderController::class, 'cancel']);
$router->post('/account/orders/{id}/return-request', [wsit_OrderController::class, 'requestReturn']);

// ---- Admin ----
$router->get('/mf-dashboard',                              [wsit_AdminController::class, 'dashboard']);
$router->get('/mf-dashboard/settings',                     [wsit_AdminController::class, 'settings']);
$router->post('/mf-dashboard/settings',                    [wsit_AdminController::class, 'updateSettings']);
$router->post('/mf-dashboard/settings/logo',               [wsit_AdminController::class, 'updateLogo']);
$router->post('/mf-dashboard/settings/sidebar-logo',       [wsit_AdminController::class, 'updateSidebarLogo']);
$router->post('/mf-dashboard/settings/favicon',            [wsit_AdminController::class, 'updateFavicon']);
$router->get('/mf-dashboard/media',                        [wsit_AdminController::class, 'mediaLibrary']);
$router->get('/mf-dashboard/media/list',                   [wsit_AdminController::class, 'mediaList']);
$router->post('/mf-dashboard/media/upload',                 [wsit_AdminController::class, 'uploadMedia']);
$router->post('/mf-dashboard/media/delete',                 [wsit_AdminController::class, 'deleteMedia']);
$router->post('/mf-dashboard/settings/delete-image',       [wsit_AdminController::class, 'deleteUploadedImage']);
$router->post('/mf-dashboard/settings/captcha',            [wsit_AdminController::class, 'updateContactCaptcha']);
$router->post('/mf-dashboard/settings/contact-email',      [wsit_AdminController::class, 'updateContactEmail']);
$router->post('/mf-dashboard/settings/mail',               [wsit_AdminController::class, 'updateMailSettings']);
$router->post('/mf-dashboard/settings/mail-test',          [wsit_AdminController::class, 'sendTestMail']);
$router->post('/mf-dashboard/settings/steadfast',          [wsit_AdminController::class, 'updateSteadfastSettings']);
$router->post('/mf-dashboard/settings/account-settings',   [wsit_AdminController::class, 'updateAccountSettings']);
$router->post('/mf-dashboard/settings/announcement',       [wsit_AdminController::class, 'updateAnnouncement']);
$router->post('/mf-dashboard/settings/coupon',             [wsit_AdminController::class, 'updateCoupon']);
$router->post('/mf-dashboard/settings/nav-menu',            [wsit_AdminController::class, 'updateNavMenu']);
$router->post('/mf-dashboard/settings/recent-order-popup', [wsit_AdminController::class, 'updateRecentOrderPopupSettings']);
$router->post('/mf-dashboard/settings/intro-popup',        [wsit_AdminController::class, 'updateIntroPopup']);
$router->post('/mf-dashboard/settings/cities',             [wsit_AdminController::class, 'updateCheckoutCities']);
$router->post('/mf-dashboard/settings/facebook-pixel',     [wsit_AdminController::class, 'updateFacebookPixel']);
$router->get('/mf-dashboard/homepage',                     [wsit_AdminController::class, 'homepage']);
$router->post('/mf-dashboard/homepage',                    [wsit_AdminController::class, 'updateHomepage']);
$router->get('/mf-dashboard/orders',                       [wsit_AdminController::class, 'orders']);
$router->get('/mf-dashboard/orders/search',                [wsit_AdminController::class, 'ordersJson']);
$router->get('/mf-dashboard/search',                       [wsit_AdminController::class, 'searchJson']);
$router->get('/mf-dashboard/orders/{id}',                  [wsit_AdminController::class, 'orderShow']);
$router->get('/mf-dashboard/orders/{id}/invoice',         [wsit_AdminController::class, 'orderInvoice']);
$router->post('/mf-dashboard/orders/bulk-delete',       [wsit_AdminController::class, 'deleteOrdersBulk']);
$router->post('/mf-dashboard/orders/{id}/status',          [wsit_AdminController::class, 'updateStatus']);
$router->post('/mf-dashboard/orders/{id}/price',          [wsit_AdminController::class, 'updateOrderPrice']);
$router->post('/mf-dashboard/orders/{id}/shipping',       [wsit_AdminController::class, 'updateShippingAddress']);
$router->post('/mf-dashboard/orders/{id}/steadfast',       [wsit_AdminController::class, 'steadfastSubmit']);
$router->post('/mf-dashboard/orders/{id}/steadfast-sync',  [wsit_AdminController::class, 'steadfastSync']);
$router->get('/mf-dashboard/products',                     [wsit_AdminProductController::class, 'index']);
$router->post('/mf-dashboard/products/watermark',          [wsit_AdminProductController::class, 'watermarkBatch']);
$router->get('/mf-dashboard/products/watermark/status',    [wsit_AdminProductController::class, 'watermarkStatus']);
$router->get('/mf-dashboard/products/search',              [wsit_AdminProductController::class, 'searchJson']);
$router->get('/mf-dashboard/products/create',              [wsit_AdminProductController::class, 'create']);
$router->post('/mf-dashboard/products',                    [wsit_AdminProductController::class, 'store']);
$router->get('/mf-dashboard/products/{id}/edit',           [wsit_AdminProductController::class, 'edit']);
$router->post('/mf-dashboard/products/{id}/duplicate',     [wsit_AdminProductController::class, 'duplicate']);
$router->post('/mf-dashboard/products/{id}/update',        [wsit_AdminProductController::class, 'update']);
$router->post('/mf-dashboard/products/{id}/delete',        [wsit_AdminProductController::class, 'destroy']);
$router->post('/mf-dashboard/products/{id}/toggle',        [wsit_AdminProductController::class, 'toggle']);
$router->post('/mf-dashboard/products/{id}/featured',      [wsit_AdminProductController::class, 'toggleFeatured']);
$router->post('/mf-dashboard/products/{id}/new-arrival',   [wsit_AdminProductController::class, 'toggleNewArrival']);
$router->get('/mf-dashboard/categories',                   [wsit_AdminCategoryController::class, 'index']);
$router->get('/mf-dashboard/categories/create',            [wsit_AdminCategoryController::class, 'create']);
$router->post('/mf-dashboard/categories',                  [wsit_AdminCategoryController::class, 'store']);
$router->get('/mf-dashboard/categories/{id}/edit',         [wsit_AdminCategoryController::class, 'edit']);
$router->post('/mf-dashboard/categories/{id}/update',      [wsit_AdminCategoryController::class, 'update']);
$router->post('/mf-dashboard/categories/{id}/delete',      [wsit_AdminCategoryController::class, 'destroy']);
$router->post('/mf-dashboard/categories/reorder',           [wsit_AdminCategoryController::class, 'reorder']);
$router->post('/mf-dashboard/categories/{id}/duplicate',   [wsit_AdminCategoryController::class, 'duplicate']);
$router->post('/mf-dashboard/categories/{id}/toggle',      [wsit_AdminCategoryController::class, 'toggle']);
$router->get('/mf-dashboard/pages',                        [wsit_AdminPageController::class, 'index']);
$router->get('/mf-dashboard/pages/create',                 [wsit_AdminPageController::class, 'create']);
$router->post('/mf-dashboard/pages',                       [wsit_AdminPageController::class, 'store']);
$router->get('/mf-dashboard/pages/{id}/edit',              [wsit_AdminPageController::class, 'edit']);
$router->post('/mf-dashboard/pages/{id}/update',           [wsit_AdminPageController::class, 'update']);
$router->post('/mf-dashboard/pages/{id}/delete',           [wsit_AdminPageController::class, 'destroy']);
$router->post('/mf-dashboard/pages/{id}/toggle',           [wsit_AdminPageController::class, 'toggle']);
$router->get('/mf-dashboard/footer',                       [wsit_AdminController::class, 'footer']);
$router->post('/mf-dashboard/footer',                      [wsit_AdminController::class, 'updateFooter']);
$router->get('/mf-dashboard/header',                       [wsit_AdminController::class, 'header']);
$router->post('/mf-dashboard/header',                      [wsit_AdminController::class, 'updateHeader']);
$router->get('/mf-dashboard/payment-methods',              [wsit_AdminController::class, 'paymentMethods']);
$router->post('/mf-dashboard/payment-methods',             [wsit_AdminController::class, 'updatePaymentMethods']);
$router->get('/mf-dashboard/shipping',                     [wsit_AdminController::class, 'shippingMethods']);
$router->post('/mf-dashboard/shipping',                    [wsit_AdminController::class, 'updateShippingMethods']);
$router->get('/mf-dashboard/customers',                    [wsit_AdminController::class, 'customers']);
$router->get('/mf-dashboard/delivery-tracking',            [wsit_AdminController::class, 'deliveryTracking']);
$router->get('/mf-dashboard/support',                      [wsit_AdminController::class, 'support']);
$router->get('/mf-dashboard/messages',                     [wsit_AdminController::class, 'contactMessages']);
$router->post('/mf-dashboard/messages/{id}/read',          [wsit_AdminController::class, 'markContactMessageRead']);
$router->post('/mf-dashboard/messages/{id}/delete',        [wsit_AdminController::class, 'deleteContactMessage']);
$router->get('/mf-dashboard/subscribers',                  [wsit_AdminController::class, 'newsletterSubscribers']);
$router->post('/mf-dashboard/subscribers/{id}/delete',     [wsit_AdminController::class, 'deleteNewsletterSubscriber']);
$router->get('/mf-dashboard/users',                       [wsit_AdminController::class, 'users']);
$router->post('/mf-dashboard/users/guest-accounts',       [wsit_AdminController::class, 'createGuestAccounts']);
$router->get('/mf-dashboard/users/create',                [wsit_AdminController::class, 'createUserForm']);
$router->post('/mf-dashboard/users/create',               [wsit_AdminController::class, 'createUser']);
$router->get('/mf-dashboard/users/{id}/edit',             [wsit_AdminController::class, 'editUserForm']);
$router->post('/mf-dashboard/users/{id}/edit',            [wsit_AdminController::class, 'updateUser']);
$router->post('/mf-dashboard/users/{id}/delete',          [wsit_AdminController::class, 'deleteUser']);
$router->get('/mf-dashboard/seo',                          [wsit_AdminController::class, 'seoSettings']);
$router->post('/mf-dashboard/seo',                         [wsit_AdminController::class, 'updateSeoSettings']);
$router->post('/mf-dashboard/translate',                   [wsit_AdminController::class, 'translate']);

// ---- Messaging automation (dashboard) ----
$router->get('/mf-dashboard/messaging',                    [wsit_AdminMessagingController::class, 'index']);
$router->get('/mf-dashboard/messaging/diagnostics',        [wsit_AdminMessagingController::class, 'diagnostics']);
$router->post('/mf-dashboard/messaging/save',              [wsit_AdminMessagingController::class, 'save']);
$router->post('/mf-dashboard/messaging/test',              [wsit_AdminMessagingController::class, 'test']);
$router->get('/mf-dashboard/whatsapp-campaigns',           [wsit_AdminWhatsAppCampaignController::class, 'index']);
$router->post('/mf-dashboard/whatsapp-campaigns/contacts', [wsit_AdminWhatsAppCampaignController::class, 'addContact']);
$router->post('/mf-dashboard/whatsapp-campaigns/import',   [wsit_AdminWhatsAppCampaignController::class, 'import']);
$router->post('/mf-dashboard/whatsapp-campaigns/create',   [wsit_AdminWhatsAppCampaignController::class, 'create']);
$router->post('/mf-dashboard/whatsapp-campaigns/{id}/send',[wsit_AdminWhatsAppCampaignController::class, 'sendBatch']);
$router->get('/mf-dashboard/message-logs',                 [wsit_AdminMessagingController::class, 'logs']);
$router->post('/mf-dashboard/message-logs/clear',          [wsit_AdminMessagingController::class, 'clearLogs']);
$router->get('/mf-dashboard/conversations',                [wsit_AdminMessagingController::class, 'conversations']);
$router->post('/mf-dashboard/conversations/{id}/status',   [wsit_AdminMessagingController::class, 'updateConversationStatus']);

// ---- Messaging automation (Meta webhooks — no locale prefix) ----
$router->addRaw('GET',  '/api/whatsapp/webhook',           [wsit_WhatsAppWebhookController::class, 'verify']);
$router->addRaw('POST', '/api/whatsapp/webhook',           [wsit_WhatsAppWebhookController::class, 'handle']);
$router->addRaw('GET',  '/api/messenger/webhook',          [wsit_MessengerWebhookController::class, 'verify']);
$router->addRaw('POST', '/api/messenger/webhook',          [wsit_MessengerWebhookController::class, 'handle']);
$router->addRaw('GET',  '/api/messenger/data-deletion',     [wsit_MessengerWebhookController::class, 'deletionStatus']);
$router->addRaw('POST', '/api/messenger/data-deletion',     [wsit_MessengerWebhookController::class, 'dataDeletion']);

// ---- Errors ----
$router->get('/404',                               [wsit_ErrorController::class, 'notFound']);
$router->get('/403',                               [wsit_ErrorController::class, 'forbidden']);

// Admin pages must never be served from browser cache — otherwise a stale
// cached copy of a dashboard/orders page (e.g. an older layout) keeps showing
// even after a deploy. No output has been sent yet, so headers are still safe.
$reqPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$base = base_url_path();
if ($base !== '' && str_starts_with($reqPath, $base . '/')) {
    $reqPath = substr($reqPath, strlen($base));
}
if (str_starts_with($reqPath, '/mf-dashboard')) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
} else {
    // Early Hints: Cloudflare turns this Link header into a 103 response so the
    // browser can start fetching the storefront stylesheet while PHP is still
    // rendering (origin TTFB is the slowest part of the request). Enable
    // "Early Hints" in the Cloudflare dashboard for this to have any effect.
    header('Link: <' . asset_url('css/app.css') . '>; rel=preload; as=style');
}

$app->run();
