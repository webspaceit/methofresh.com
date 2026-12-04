<?php
/**
 * Bottom "Install the app" notification.
 *
 * Mirrors the native install prompt pattern: a small card pinned above the
 * bottom edge with the app icon, one line of copy, an Install button and a
 * close button. Shown by MFPwa in assets/js/app.js once the page has settled,
 * and skipped when the app is already installed, the visitor dismissed it
 * recently, or the page is checkout.
 */
// One switch for app promotion: Dashboard → Footer → Mobile app download.
if (site_setting('footer_show_app', '1') === '0') {
    return;
}

$bannerIcon = site_favicon_url();
if ($bannerIcon === '') {
    $bannerIcon = public_url('assets/app/icon-192.png');
}
?>
<style>
    .mf-app-banner {
        /* Below the cart drawer (70) and the install dialog (120). */
        position: fixed; left: 0; right: 0; bottom: 0; z-index: 60;
        display: flex; justify-content: center;
        padding: 0 .75rem calc(.9rem + env(safe-area-inset-bottom, 0px));
        pointer-events: none; visibility: hidden; opacity: 0;
        transform: translateY(130%);
        transition: opacity .25s ease, transform .3s cubic-bezier(.22, .61, .36, 1), visibility 0s linear .3s;
    }
    .mf-app-banner[hidden] { display: none !important; }
    .mf-app-banner.is-visible {
        visibility: visible; opacity: 1; transform: none;
        transition: opacity .25s ease, transform .3s cubic-bezier(.22, .61, .36, 1), visibility 0s;
    }
    .mf-app-banner__card {
        pointer-events: auto; display: flex; align-items: center; gap: .65rem;
        width: 100%; max-width: 26rem; padding: .6rem .7rem;
        background: #ffffff; border: 1px solid rgba(20, 46, 28, .07);
        border-radius: .85rem;
        box-shadow: 0 16px 38px rgba(9, 20, 14, .3), 0 2px 6px rgba(9, 20, 14, .12);
    }
    .mf-app-banner__icon {
        flex: none; width: 2.6rem; height: 2.6rem; border-radius: .65rem;
        object-fit: cover; background: #142e1c;
    }
    .mf-app-banner__body { flex: 1; min-width: 0; }
    .mf-app-banner__title {
        margin: 0; font-size: .8125rem; line-height: 1.25; font-weight: 800; color: #142e1c;
    }
    .mf-app-banner__text {
        margin: .1rem 0 0; font-size: .6875rem; line-height: 1.35; color: #6b7280;
    }
    .mf-app-banner__cta {
        flex: none; border: 0; cursor: pointer; border-radius: .5rem;
        background: #142e1c; color: #ffffff;
        font: inherit; font-size: .75rem; font-weight: 700;
        padding: .5rem .85rem; transition: background .2s ease;
    }
    .mf-app-banner__cta:hover { background: #1d4230; }
    .mf-app-banner__cta:focus-visible { outline: 2px solid #fbbf24; outline-offset: 2px; }
    .mf-app-banner__close {
        flex: none; width: 1.6rem; height: 1.6rem; border: 0; border-radius: .4rem;
        background: transparent; color: #9ca3af; cursor: pointer;
        font-size: 1.15rem; line-height: 1; transition: background .2s ease, color .2s ease;
    }
    .mf-app-banner__close:hover { background: #f5f5f4; color: #44403c; }
    /* Keep the floating back-to-top button clear of the notification. */
    body.mf-app-banner-open #mf-back-to-top { bottom: 6.75rem; }
    #mf-back-to-top { transition: bottom .25s ease; }
    @media (prefers-reduced-motion: reduce) {
        .mf-app-banner, .mf-app-banner.is-visible { transition: none; }
    }
</style>

<div id="mf-app-banner" class="mf-app-banner" role="region" aria-live="polite"
     aria-label="<?= e(trans('app_banner_title')) ?>" hidden>
    <div class="mf-app-banner__card">
        <img class="mf-app-banner__icon" src="<?= e($bannerIcon) ?>"
             alt="" width="42" height="42" loading="lazy" decoding="async">
        <div class="mf-app-banner__body">
            <p class="mf-app-banner__title"><?= e(trans('app_banner_title')) ?></p>
            <p class="mf-app-banner__text"><?= e(trans('app_banner_text')) ?></p>
        </div>
        <button type="button" class="mf-app-banner__cta" data-mf-app-install data-mf-app-banner-install>
            <?= e(trans('app_banner_cta')) ?>
        </button>
        <button type="button" class="mf-app-banner__close" data-mf-app-banner-close
                aria-label="<?= e(trans('close')) ?>" title="<?= e(trans('close')) ?>">&times;</button>
    </div>
</div>
