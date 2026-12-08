<?php
$locale = app_locale();

// Only allow safe CSS colour tokens from the admin; otherwise fall back.
$ftColor = static function (string $val, string $fallback): string {
    $val = trim($val);
    if ($val !== '' && (
        preg_match('/^#[0-9a-fA-F]{3,8}$/', $val)
        || preg_match('/^rgba?\([0-9.,%\s]+\)$/', $val)
        || preg_match('/^[a-zA-Z]{3,20}$/', $val)
    )) {
        return $val;
    }
    return $fallback;
};
$ftNum = static function (string $val, int $min, int $max, int $fallback): int {
    $val = trim($val);
    if ($val === '' || !is_numeric($val)) {
        return $fallback;
    }
    return max($min, min($max, (int) $val));
};

// --- Content -------------------------------------------------------------
// Only pages ticked "Show in bottom bar" in Dashboard → Pages.
$footerPages   = \App\Models\wsit_Page::footerBarPages();
$brandName     = site_setting('footer_brand_' . $locale) ?: trans('site_name');
$footerAbout   = site_setting('footer_about_' . $locale) ?: site_setting('footer_about_en');
$footerEmail   = site_setting('footer_email', 'support@methofresh.com');
$footerPhone   = site_setting('footer_phone');
$footerAddress = site_setting('footer_address_' . $locale) ?: site_setting('footer_address_en');

$headingLinks    = site_setting('footer_heading_links_' . $locale)    ?: trans('footer_quick_links');
$headingContact  = site_setting('footer_heading_contact_' . $locale)  ?: trans('footer_contact');
$headingDelivery = site_setting('footer_heading_delivery_' . $locale) ?: trans('footer_delivery');
$headingSocial   = site_setting('footer_heading_social_' . $locale)   ?: trans('footer_follow_us');
$headingCustom   = site_setting('footer_heading_custom_' . $locale)   ?: trans('footer_custom_title');

$deliveryText  = site_setting('footer_delivery_text_' . $locale) ?: trans('footer_delivery_text');
$paymentsLabel = site_setting('footer_payments_label_' . $locale) ?: trans('footer_payments');
$paymentsText  = site_setting('footer_payments_text_' . $locale)  ?: trans('footer_payments_text');
$customTitle   = site_setting('footer_custom_title_' . $locale)   ?: trans('footer_custom_title');
$customDesc    = site_setting('footer_custom_desc_' . $locale)    ?: trans('footer_custom_desc');

// --- Mobile app (installable PWA) ----------------------------------------
// Optional store listings: when the shop is later published to Google Play /
// the App Store the admin can paste the URLs in Dashboard → Footer and the
// buttons become plain download links. Until then the buttons trigger the
// browser's own install prompt (Chrome/Edge/Android) and fall back to
// step-by-step instructions (iOS Safari, in-app browsers).
$appTitle    = site_setting('footer_app_title_' . $locale) ?: trans('footer_app_title');
$appDesc     = site_setting('footer_app_desc_' . $locale)  ?: trans('footer_app_desc');
$storeUrl    = static function (string $url): string {
    $url = trim($url);
    return preg_match('#^https?://#i', $url) ? $url : '';
};
$appPlayUrl  = $storeUrl(site_setting('footer_app_play_url'));
$appIosUrl   = $storeUrl(site_setting('footer_app_ios_url'));

$copyright = site_setting('copyright_' . $locale) ?: site_setting('copyright_en');
// {year} is the documented token; {বছর} is accepted too because the built-in
// translator may have localised the token before this guard existed.
$copyright = str_replace(
    ['{year}', '{বছর}', '{site_name}', '{rights}'],
    [format_number(date('Y')), format_number(date('Y')), trans('site_name'), trans('footer_rights')],
    $copyright
);
if ($copyright === '') {
    $copyright = '© ' . format_number(date('Y')) . ' ' . trans('site_name') . '. ' . trans('footer_rights');
}

// --- Visibility ----------------------------------------------------------
$showBrand     = site_setting('footer_show_brand', '1') !== '0';
$showLinks     = site_setting('footer_show_links', '1') !== '0';
$showContact   = site_setting('footer_show_contact', '1') !== '0';
$showDelivery  = site_setting('footer_show_delivery', '1') !== '0';
$showLang      = site_setting('footer_show_lang', '1') !== '0';
$showSocial    = site_setting('footer_show_social', '1') !== '0';
$showPayments  = site_setting('footer_show_payments', '1') !== '0';
$showPagesBar  = site_setting('footer_show_pages_bar', '1') !== '0';
$showApp       = site_setting('footer_show_app', '1') !== '0';

$path = current_page_path();

// The brand-name text is redundant when a logo image already spells out the
// brand, so it defaults to hidden when a logo is set. Editable in the dashboard.
$showBrandName = site_setting('footer_show_brand_name', site_logo_url() !== '' ? '0' : '1') !== '0';

// --- Appearance ----------------------------------------------------------
$ftVars = sprintf(
    '--ft-bg:%s;--ft-heading:%s;--ft-text:%s;--ft-link:%s;--ft-hover:%s;--ft-border:%s;--ft-fs:%dpx;--ft-hs:%dpx;--ft-py:%dpx;',
    $ftColor(site_setting('footer_bg_color'), '#0B1F16'),
    $ftColor(site_setting('footer_heading_color'), '#ffffff'),
    $ftColor(site_setting('footer_text_color'), '#d6d3d1'),
    $ftColor(site_setting('footer_link_color'), '#e7e5e4'),
    $ftColor(site_setting('footer_link_hover_color'), '#f2a635'),
    $ftColor(site_setting('footer_border_color'), '#2c4a39'),
    $ftNum(site_setting('footer_font_size'), 11, 22, 14),
    $ftNum(site_setting('footer_heading_size'), 11, 26, 15),
    $ftNum(site_setting('footer_padding'), 12, 72, 28)
);

$socials = [];
if ($showSocial) {
    foreach (footer_social_links() as $social) {
        if (!empty($social['enabled']) && trim((string) ($social['url'] ?? '')) !== '') {
            $socials[] = $social;
        }
    }
}

// Accepted payment methods (icons configured under Dashboard → Payment Methods).
$payments = $showPayments ? all_payment_methods_for_footer($locale) : [];

$socialSvg = static function (string $platform): string {
    $paths = [
        'facebook'  => '<path d="M22 12a10 10 0 1 0-11.6 9.9v-7H7.9V12h2.5V9.8c0-2.5 1.5-3.9 3.8-3.9 1.1 0 2.2.2 2.2.2v2.4h-1.2c-1.2 0-1.6.8-1.6 1.5V12h2.7l-.4 2.9h-2.3v7A10 10 0 0 0 22 12z"/>',
        'instagram' => '<path d="M12 2.2c3.2 0 3.6 0 4.9.1 1.2.1 1.8.3 2.2.4.6.2 1 .5 1.4.9.4.4.7.8.9 1.4.2.4.4 1 .4 2.2.1 1.3.1 1.7.1 4.8s0 3.5-.1 4.8c-.1 1.2-.3 1.8-.4 2.2-.2.6-.5 1-.9 1.4-.4.4-.8.7-1.4.9-.4.2-1 .4-2.2.4-1.3.1-1.7.1-4.9.1s-3.6 0-4.9-.1c-1.2-.1-1.8-.3-2.2-.4-.6-.2-1-.5-1.4-.9-.4-.4-.7-.8-.9-1.4-.2-.4-.4-1-.4-2.2-.1-1.3-.1-1.7-.1-4.8s0-3.5.1-4.8c.1-1.2.3-1.8.4-2.2.2-.6.5-1 .9-1.4.4-.4.8-.7 1.4-.9.4-.2 1-.4 2.2-.4C9 2.2 9.4 2.2 12 2.2zm0 1.8c-3.1 0-3.5 0-4.7.1-1.1.1-1.7.2-2.1.4-.5.2-.9.4-1.2.7-.3.3-.6.7-.7 1.2-.2.4-.3 1-.4 2.1-.1 1.2-.1 1.6-.1 4.7s0 3.5.1 4.7c.1 1.1.2 1.7.4 2.1.2.5.4.9.7 1.2.3.3.7.6 1.2.7.4.2 1 .3 2.1.4 1.2.1 1.6.1 4.7.1s3.5 0 4.7-.1c1.1-.1 1.7-.2 2.1-.4.5-.2.9-.4 1.2-.7.3-.3.6-.7.7-1.2.2-.4.3-1 .4-2.1.1-1.2.1-1.6.1-4.7s0-3.5-.1-4.7c-.1-1.1-.2-1.7-.4-2.1-.2-.5-.4-.9-.7-1.2-.3-.3-.7-.6-1.2-.7-.4-.2-1-.3-2.1-.4-1.2-.1-1.6-.1-4.7-.1zm0 3.1a4.9 4.9 0 1 1 0 9.8 4.9 4.9 0 0 1 0-9.8zm0 8.1a3.2 3.2 0 1 0 0-6.4 3.2 3.2 0 0 0 0 6.4zm6.3-8.3a1.15 1.15 0 1 1-2.3 0 1.15 1.15 0 0 1 2.3 0z"/>',
        'youtube'   => '<path d="M23 12s0-3.2-.4-4.7c-.2-.9-.9-1.5-1.7-1.7C19.4 5.2 12 5.2 12 5.2s-7.4 0-8.9.4c-.8.2-1.5.8-1.7 1.7C1 8.8 1 12 1 12s0 3.2.4 4.7c.2.9.9 1.5 1.7 1.7 1.5.4 8.9.4 8.9.4s7.4 0 8.9-.4c.8-.2 1.5-.8 1.7-1.7.4-1.5.4-4.7.4-4.7zM9.8 15.3V8.7l6 3.3-6 3.3z"/>',
        'twitter'   => '<path d="M18.9 2H22l-7.3 8.3L23.3 22h-6.8l-5.3-6.9L5 22H1.9l7.8-8.9L1 2h7l4.8 6.3L18.9 2zm-1.2 18h1.9L6.1 3.9H4.1L17.7 20z"/>',
        'x'         => '<path d="M18.9 2H22l-7.3 8.3L23.3 22h-6.8l-5.3-6.9L5 22H1.9l7.8-8.9L1 2h7l4.8 6.3L18.9 2zm-1.2 18h1.9L6.1 3.9H4.1L17.7 20z"/>',
        'whatsapp'  => '<path d="M12 2a10 10 0 0 0-8.6 15L2 22l5.1-1.3A10 10 0 1 0 12 2zm5.3 14.1c-.2.6-1.3 1.2-1.8 1.2-.5.1-1 .1-1.7-.1-1.8-.6-3.6-2.3-4.4-4-.3-.6-.5-1.3-.5-1.9 0-.7.3-1.3.7-1.7.2-.2.4-.2.5-.2h.5c.2 0 .4 0 .6.4l.7 1.6c.1.2 0 .4-.1.5l-.4.5c-.1.1-.2.3-.1.5.4.7 1 1.3 1.7 1.7.2.1.4.1.5 0l.5-.5c.2-.2.3-.2.5-.1l1.6.8c.3.1.4.2.4.4 0 .2 0 .6-.2 1z"/>',
        'tiktok'    => '<path d="M16.5 2c.3 2.1 1.6 3.6 3.7 3.9v2.5c-1.3.1-2.5-.3-3.7-1v6.3c0 3.6-2.6 6.3-6 6.3-3.2 0-5.7-2.4-5.7-5.6 0-3.4 2.9-6 6.6-5.4v2.6c-.4-.1-.8-.2-1.2-.2-1.7 0-3 1.3-3 3s1.3 3 3 3 3.1-1.3 3.1-3V2h3.2z"/>',
        'linkedin'  => '<path d="M20.4 3H3.6C3 3 2.5 3.5 2.5 4.1v15.8c0 .6.5 1.1 1.1 1.1h16.8c.6 0 1.1-.5 1.1-1.1V4.1c0-.6-.5-1.1-1.1-1.1zM8.3 18.3H5.6V9.8h2.7v8.5zM6.9 8.6a1.6 1.6 0 1 1 0-3.2 1.6 1.6 0 0 1 0 3.2zm11.5 9.7h-2.7v-4.1c0-1 0-2.3-1.4-2.3s-1.6 1.1-1.6 2.2v4.2h-2.7V9.8h2.6v1.2h.1c.4-.7 1.2-1.4 2.5-1.4 2.7 0 3.2 1.8 3.2 4.1v4.6z"/>',
    ];
    return $paths[strtolower(trim($platform))] ?? '';
};

$ftIcon = static function (string $name): string {
    $paths = [
        'phone' => '<path d="M6.62 10.79a15.05 15.05 0 0 0 6.59 6.59l2.2-2.2a1 1 0 0 1 1.02-.24c1.12.37 2.33.57 3.57.57a1 1 0 0 1 1 1V20a1 1 0 0 1-1 1C10.61 21 3 13.39 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.25.2 2.45.57 3.57a1 1 0 0 1-.25 1.02l-2.2 2.2z"/>',
        'mail'  => '<path d="M3 5h18a1 1 0 0 1 1 1v12a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1zm9 8.2L4.2 7h15.6L12 13.2zM4 8.6V17h16V8.6l-7.4 5.1a1 1 0 0 1-1.2 0L4 8.6z"/>',
        'pin'   => '<path d="M12 2a7 7 0 0 0-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 0 0-7-7zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5z"/>',
    ];
    return $paths[$name] ?? '';
};

$quickLinks = array_values(array_filter(footer_quick_links(), static fn($l) => !empty($l['enabled'])));

// Custom links for the copyright bar (Dashboard → Footer → Copyright bar menu).
$barLinks = [];
foreach (copyright_bar_links() as $barLink) {
    if (empty($barLink['enabled'])) {
        continue;
    }
    $barLabel = trim((string) ($locale === 'bn' ? $barLink['label_bn'] : '')) !== ''
        ? $barLink['label_bn']
        : $barLink['label_en'];
    if (trim((string) $barLabel) === '' || trim((string) $barLink['url']) === '') {
        continue;
    }
    $barLinks[] = [
        'label'  => $barLabel,
        'url'    => nav_menu_url((string) $barLink['url']),
        'target' => !empty($barLink['target']),
    ];
}
?>
<!-- BEGIN: MainFooter -->
<footer class="site-footer" data-purpose="site-footer" style="<?= e($ftVars) ?>">
    <style>
        .site-footer { background: var(--ft-bg); color: var(--ft-text); font-size: var(--ft-fs); border-top: 1px solid var(--ft-border); }
        .site-footer .ft-inner { padding-top: var(--ft-py); padding-bottom: var(--ft-py); }
        .site-footer .ft-heading { color: var(--ft-heading); font-size: var(--ft-hs); font-weight: 700; letter-spacing: .01em; }
        .site-footer a { color: var(--ft-link); text-decoration: none; transition: color .2s ease; }
        .site-footer a:hover { color: var(--ft-hover); }
        .site-footer .ft-muted { opacity: .78; }
        /* Phones: two columns so the half-empty single-column stack is gone.
           Rows keep a wider gap than the columns so blocks stay grouped. */
        .site-footer .ft-grid { display: grid; gap: 2rem 1.25rem; grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .site-footer .ft-grid > div { min-width: 0; }
        /* Contact rows (long e-mail address) must wrap instead of pushing the
           second column off-screen. */
        .site-footer .ft-list li, .site-footer .ft-list a { min-width: 0; overflow-wrap: anywhere; }
        /* Very narrow phones (~320px) drop back to one column. */
        @media (max-width: 359px) { .site-footer .ft-grid { grid-template-columns: 1fr; } }
        @media (min-width: 768px) { .site-footer .ft-grid { grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); } }
        .site-footer .ft-list { list-style: none; margin: 0; padding: 0; }
        .site-footer .ft-list li + li { margin-top: .5rem; }
        .site-footer .ft-list .ft-link-row { transition: transform .2s ease; }
        .site-footer .ft-list .ft-link-row:hover { transform: translateX(3px); }
        .site-footer .ft-icon { width: 1rem; height: 1rem; flex: none; opacity: .85; }
        .site-footer .ft-social a { display: inline-flex; align-items: center; justify-content: center; width: 2.25rem; height: 2.25rem; border-radius: 9999px; border: 1px solid var(--ft-border); color: var(--ft-link); }
        .site-footer .ft-social a:hover { background: var(--ft-hover); border-color: var(--ft-hover); color: var(--ft-bg); }
        .site-footer .ft-pay { border-top: 1px solid var(--ft-border); margin-top: .85rem; padding-top: .85rem; }
        .site-footer .ft-pay-icon { position: relative; display: flex; align-items: center; justify-content: center; min-height: 4.5rem; padding: 0.35rem; border-radius: 8px; border: 1px solid var(--ft-border); background: rgba(255,255,255,0.05); text-align: center; }
        .site-footer .ft-pay-icon img { width: 32px; height: 32px; object-fit: contain; }
        .site-footer .ft-pay-icon:hover { border-color: var(--ft-hover); }
        /* Mobile app download buttons */
        .site-footer .ft-app-row { display: flex; flex-wrap: wrap; gap: .5rem; }
        .site-footer .ft-app-btn {
            display: inline-flex; align-items: center; gap: .6rem;
            padding: .5rem .85rem; border-radius: .7rem;
            border: 1px solid var(--ft-border); background: rgba(255, 255, 255, .06);
            color: var(--ft-heading); text-align: left; line-height: 1.15;
            font: inherit; cursor: pointer; text-decoration: none;
            transition: background .2s ease, border-color .2s ease, transform .2s ease;
        }
        .site-footer .ft-app-btn:hover,
        .site-footer .ft-app-btn:focus-visible {
            background: rgba(255, 255, 255, .13);
            border-color: var(--ft-hover);
            color: var(--ft-heading);
            transform: translateY(-1px);
        }
        .site-footer .ft-app-btn[hidden] { display: none !important; }
        .site-footer .ft-app-btn svg { width: 1.3rem; height: 1.3rem; flex: none; }
        .site-footer .ft-app-btn small { display: block; font-size: 10px; letter-spacing: .06em; text-transform: uppercase; opacity: .72; }
        .site-footer .ft-app-btn strong { display: block; font-size: .8125rem; font-weight: 700; }
        .site-footer .ft-app-hint { margin-top: .5rem; font-size: .7rem; line-height: 1.4; opacity: .68; max-width: 20rem; }
        .site-footer .ft-app-installed { margin-top: .6rem; font-size: .75rem; opacity: .8; }
        .site-footer .ft-app-installed[hidden] { display: none; }
        /* Install instructions dialog (lives outside <footer>, so unscoped) */
        .mf-app-modal {
            position: fixed; inset: 0; z-index: 120; display: flex;
            align-items: center; justify-content: center; padding: 1rem;
            background: rgba(9, 20, 14, .62);
        }
        .mf-app-modal[hidden] { display: none !important; }
        .mf-app-modal__card {
            width: 100%; max-width: 24rem; max-height: 86vh; overflow-y: auto;
            border-radius: 1rem; background: #ffffff; color: #1c1917;
            padding: 1.25rem 1.25rem 1.35rem;
            box-shadow: 0 26px 60px rgba(0, 0, 0, .38);
        }
        .mf-app-modal__head { display: flex; align-items: flex-start; justify-content: space-between; gap: .75rem; }
        .mf-app-modal__title { margin: 0; font-size: 1.05rem; font-weight: 800; color: #142e1c; }
        .mf-app-modal__close {
            flex: none; width: 2rem; height: 2rem; border: 0; border-radius: .5rem;
            background: #f5f5f4; color: #57534e; font-size: 1.1rem; line-height: 1;
            cursor: pointer;
        }
        .mf-app-modal__close:hover { background: #e7e5e4; color: #1c1917; }
        .mf-app-modal__intro { margin: .5rem 0 .9rem; font-size: .8125rem; line-height: 1.55; color: #57534e; }
        .mf-app-steps { display: none; }
        .mf-app-steps ol { margin: 0; padding-left: 1.15rem; font-size: .8125rem; line-height: 1.6; color: #44403c; }
        .mf-app-steps li + li { margin-top: .35rem; }
        .mf-app-steps strong { color: #142e1c; }
        .mf-app-modal[data-platform="android"] .mf-app-steps[data-for="android"],
        .mf-app-modal[data-platform="ios"] .mf-app-steps[data-for="ios"],
        .mf-app-modal[data-platform="desktop"] .mf-app-steps[data-for="desktop"],
        .mf-app-modal[data-platform="webview"] .mf-app-steps[data-for="webview"],
        .mf-app-modal:not([data-platform]) .mf-app-steps[data-for="any"] { display: block; }
        .mf-app-modal__note {
            margin: 1rem 0 0; padding-top: .8rem; border-top: 1px solid #e7e5e4;
            font-size: .75rem; line-height: 1.5; color: #78716c;
        }
        .site-footer .ft-pay-label { position: absolute; left: 2px; right: 2px; bottom: 4px; font-size: 11px; line-height: 1.2; color: var(--ft-text); opacity: .92; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        /* Phones: the column wrappers stop being boxes (display: contents) so
           every block can be placed on its own line or share one:
             row 1  brand
             row 2  links | contact
             row 3  delivery info | follow us
             row 4  payments (full width, centred)
           Desktop keeps the column layout from the dashboard. */
        @media (max-width: 767px) {
            .site-footer .ft-grid > div { display: contents; }
            .site-footer .ft-block { margin-bottom: 0; }
            .site-footer .ft-block-brand { grid-column: 1 / -1; order: 1; }
            .site-footer .ft-block-links { order: 2; }
            .site-footer .ft-block-contact { order: 3; }
            .site-footer .ft-block-delivery { order: 4; }
            .site-footer .ft-block-social { order: 5; }
            .site-footer .ft-block-payments { grid-column: 1 / -1; order: 6; text-align: center; }
            .site-footer .ft-block-payments .ft-pay-icons { max-width: 17rem; margin-left: auto; margin-right: auto; }
            .site-footer .ft-block-lang { order: 7; }
            .site-footer .ft-block-app { grid-column: 1 / -1; order: 8; }
        }
    </style>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 ft-inner">
        <div class="ft-grid">

            <?php foreach (footer_column_layout() as $column): ?>
            <div>
                <?php foreach ($column as $block): ?>

                <?php if ($block === 'brand' && $showBrand): ?>
                <!-- Brand -->
                <div class="ft-block ft-block-brand mb-6 last:mb-0">
                    <div class="flex items-center gap-2.5">
                        <?php $logo = site_logo_url(); ?>
                        <?php if ($logo !== ''): ?>
                            <img src="<?= e($logo) ?>" alt="<?= e($brandName) ?>" style="<?= e(site_logo_style()) ?>" class="object-contain max-w-[150px]">
                        <?php else: ?>
                            <div class="w-9 h-9 rounded-full flex items-center justify-center font-bold text-sm" style="background:var(--ft-heading);color:var(--ft-bg)"><?= e(mb_substr($brandName, 0, 1)) ?></div>
                        <?php endif; ?>
                        <?php if ($showBrandName): ?>
                            <span class="text-lg font-bold" style="color:var(--ft-heading)"><?= e($brandName) ?></span>
                        <?php endif; ?>
                    </div>
                    <?php if ($footerAbout !== ''): ?>
                        <p class="ft-muted mt-3 leading-relaxed"><?= e($footerAbout) ?></p>
                    <?php endif; ?>
                </div>

                <?php elseif ($block === 'app' && $showApp): ?>
                <!-- Mobile app download / install -->
                <div class="ft-block ft-block-app mb-6 last:mb-0" data-purpose="footer-app">
                    <?php if ($appTitle !== ''): ?>
                        <h4 class="ft-heading mb-3"><?= e($appTitle) ?></h4>
                    <?php endif; ?>
                    <?php if ($appDesc !== ''): ?>
                        <p class="ft-muted mb-3 leading-relaxed"><?= e($appDesc) ?></p>
                    <?php endif; ?>
                    <div class="ft-app-row">
                        <?php if ($appPlayUrl !== ''): ?>
                        <a class="ft-app-btn" href="<?= e($appPlayUrl) ?>" target="_blank" rel="noopener noreferrer">
                            <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.6 9.48l1.84-3.18c.16-.31.04-.69-.26-.85-.29-.15-.65-.06-.83.22l-1.88 3.24a11.5 11.5 0 0 0-8.94 0L5.65 5.67c-.19-.29-.58-.38-.87-.2-.28.18-.37.54-.22.83L6.4 9.48A10.8 10.8 0 0 0 1 18h22a10.8 10.8 0 0 0-5.4-8.52zM7 15.25a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5zm10 0a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5z"/></svg>
                            <span><small><?= e(trans('app_download_for')) ?></small><strong>Google Play</strong></span>
                        </a>
                        <?php else: ?>
                        <button type="button" class="ft-app-btn" data-mf-app-install>
                            <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.6 9.48l1.84-3.18c.16-.31.04-.69-.26-.85-.29-.15-.65-.06-.83.22l-1.88 3.24a11.5 11.5 0 0 0-8.94 0L5.65 5.67c-.19-.29-.58-.38-.87-.2-.28.18-.37.54-.22.83L6.4 9.48A10.8 10.8 0 0 0 1 18h22a10.8 10.8 0 0 0-5.4-8.52zM7 15.25a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5zm10 0a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5z"/></svg>
                            <span><small><?= e(trans('app_download_for')) ?></small><strong><?= e(trans('app_android')) ?></strong></span>
                        </button>
                        <?php endif; ?>
                        <?php if ($appIosUrl !== ''): ?>
                        <a class="ft-app-btn" href="<?= e($appIosUrl) ?>" target="_blank" rel="noopener noreferrer">
                            <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M16.37 1.43c0 1.14-.42 2.2-1.26 3.06-.9.94-2.02 1.48-3.06 1.4-.03-.14-.05-.28-.05-.43 0-1.1.48-2.2 1.29-3.01.42-.42.96-.77 1.56-1.02.6-.25 1.16-.38 1.7-.4.02.14.02.27.02.4zM20.9 17.2c-.5 1.16-.74 1.68-1.38 2.7-.9 1.43-2.17 3.2-3.74 3.22-1.4.01-1.76-.92-3.66-.9-1.9.01-2.3.92-3.7.9-1.57-.02-2.77-1.62-3.67-3.04-2.5-3.97-2.77-8.63-1.22-11.1 1.1-1.76 2.84-2.79 4.47-2.79 1.66 0 2.7.92 4.07.92 1.33 0 2.14-.92 4.06-.92 1.45 0 2.98.79 4.08 2.16-3.59 1.98-3.02 7.13.69 8.85z"/></svg>
                            <span><small><?= e(trans('app_download_for')) ?></small><strong>App Store</strong></span>
                        </a>
                        <?php else: ?>
                        <button type="button" class="ft-app-btn" data-mf-app-install>
                            <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M16.37 1.43c0 1.14-.42 2.2-1.26 3.06-.9.94-2.02 1.48-3.06 1.4-.03-.14-.05-.28-.05-.43 0-1.1.48-2.2 1.29-3.01.42-.42.96-.77 1.56-1.02.6-.25 1.16-.38 1.7-.4.02.14.02.27.02.4zM20.9 17.2c-.5 1.16-.74 1.68-1.38 2.7-.9 1.43-2.17 3.2-3.74 3.22-1.4.01-1.76-.92-3.66-.9-1.9.01-2.3.92-3.7.9-1.57-.02-2.77-1.62-3.67-3.04-2.5-3.97-2.77-8.63-1.22-11.1 1.1-1.76 2.84-2.79 4.47-2.79 1.66 0 2.7.92 4.07.92 1.33 0 2.14-.92 4.06-.92 1.45 0 2.98.79 4.08 2.16-3.59 1.98-3.02 7.13.69 8.85z"/></svg>
                            <span><small><?= e(trans('app_download_for')) ?></small><strong><?= e(trans('app_ios')) ?></strong></span>
                        </button>
                        <?php endif; ?>
                    </div>
                    <p class="ft-app-installed" data-mf-app-installed hidden>
                        ✓ <?= e(trans('app_installed_note')) ?>
                    </p>
                    <p class="ft-app-hint"><?= e(trans('app_hint')) ?></p>
                </div>

                <?php elseif ($block === 'links' && $showLinks): ?>
                <!-- Important Links -->
                <div class="ft-block ft-block-links mb-6 last:mb-0">
                    <h4 class="ft-heading mb-3"><?= e($headingLinks) ?></h4>
                    <ul class="ft-list">
                        <?php foreach ($quickLinks as $link): ?>
                            <?php $label = trim((string) ($link['label_' . $locale] ?? '')) ?: trim((string) ($link['label_en'] ?? '')); ?>
                            <?php $url = trim((string) ($link['url'] ?? '')); ?>
                            <?php if ($url === '' || $label === '') continue; ?>
                            <li class="ft-link-row"><a href="<?= e(locale_url($url)) ?>"><?= e($label) ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <?php elseif ($block === 'contact' && $showContact): ?>
                <!-- Contact -->
                <div class="ft-block ft-block-contact mb-6 last:mb-0">
                    <h4 class="ft-heading mb-3"><?= e($headingContact) ?></h4>
                    <ul class="ft-list">
                        <?php if ($footerPhone !== ''): ?>
                            <li class="flex items-center gap-2">
                                <svg class="ft-icon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><?= $ftIcon('phone') ?></svg>
                                <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $footerPhone)) ?>"><?= e($footerPhone) ?></a>
                            </li>
                        <?php endif; ?>
                        <?php if ($footerEmail !== ''): ?>
                            <li class="flex items-center gap-2">
                                <svg class="ft-icon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><?= $ftIcon('mail') ?></svg>
                                <?php // <wbr> lets a long address wrap after the "@" instead of mid-word. ?>
                                <a href="mailto:<?= e($footerEmail) ?>"><?= str_replace('@', '@<wbr>', e($footerEmail)) ?></a>
                            </li>
                        <?php endif; ?>
                        <?php if ($footerAddress !== ''): ?>
                            <li class="flex items-start gap-2">
                                <svg class="ft-icon mt-0.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><?= $ftIcon('pin') ?></svg>
                                <span class="ft-muted"><?= nl2br(e($footerAddress)) ?></span>
                            </li>
                        <?php endif; ?>
                    </ul>
                </div>

                <?php elseif ($block === 'social' && $showSocial && $socials): ?>
                <!-- Social -->
                <div class="ft-block ft-block-social mb-6 last:mb-0">
                    <?php if ($headingSocial !== ''): ?>
                        <h4 class="ft-heading mb-3"><?= e($headingSocial) ?></h4>
                    <?php endif; ?>
                    <div class="ft-social flex flex-wrap gap-2.5">
                        <?php foreach ($socials as $social): ?>
                            <?php $platform = (string) ($social['platform'] ?? ''); ?>
                            <?php $svg = $socialSvg($platform); ?>
                            <?php if ($svg === '') continue; ?>
                            <a href="<?= e($social['url']) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= e(ucfirst($platform)) ?>" title="<?= e(ucfirst($platform)) ?>">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><?= $svg ?></svg>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>

                <?php elseif ($block === 'delivery' && $showDelivery): ?>
                <!-- Delivery -->
                <div class="ft-block ft-block-delivery mb-6 last:mb-0">
                    <h4 class="ft-heading mb-3"><?= e($headingDelivery) ?></h4>
                    <?php if ($deliveryText !== ''): ?>
                        <p class="ft-muted leading-relaxed"><?= nl2br(e($deliveryText)) ?></p>
                    <?php endif; ?>
                </div>

                <?php elseif ($block === 'lang' && $showLang): ?>
                <!-- Language switcher -->
                <div class="ft-block ft-block-lang mb-6 last:mb-0">
                    <div class="inline-flex items-center rounded-lg border border-[var(--ft-border)] p-0.5 text-xs font-semibold">
                        <a href="<?= e(locale_url_for('en', '/' . $path)) ?>?lang=en"
                           class="px-2.5 py-1 rounded-md transition <?= $locale === 'en' ? 'bg-amber-500 text-stone-900' : 'text-[var(--ft-link)] hover:text-[var(--ft-hover)]' ?>">EN</a>
                        <a href="<?= e(locale_url_for('bn', '/' . $path)) ?>?lang=bn"
                           class="px-2.5 py-1 rounded-md transition <?= $locale === 'bn' ? 'bg-amber-500 text-stone-900' : 'text-[var(--ft-link)] hover:text-[var(--ft-hover)]' ?>">বাংলা</a>
                    </div>
                </div>

                <?php elseif ($block === 'payments' && $showPayments && ($payments || $paymentsLabel !== '' || $paymentsText !== '')): ?>
                 <!-- Accepted payments -->
                 <div class="ft-block ft-block-payments mb-6 last:mb-0 ft-pay-wrap">
                    <?php if ($paymentsLabel !== ''): ?>
                        <h4 class="ft-heading mb-3"><?= e($paymentsLabel) ?></h4>
                    <?php endif; ?>
                    <?php if ($payments): ?>
                        <?php
                        // Define the desired order and layout
                        $layoutOrder = [
                            'bkash' => 'col',
                            'nagad' => 'col',
                            'rocket' => 'col',
                            'bank' => 'col',
                            'cod' => 'col-span-2',
                        ];
                        // Sort payments according to layout order
                        $orderedPayments = [];
                        foreach ($layoutOrder as $key => $span) {
                            if (isset($payments[$key])) {
                                $payments[$key]['_span'] = $span;
                                $orderedPayments[] = $payments[$key];
                            }
                        }
                        ?>
                        <div class="ft-pay-icons grid grid-cols-2 gap-2">
                            <?php foreach ($orderedPayments as $method): ?>
                                <?php $spanClass = $method['_span'] ?? 'col'; ?>
                                <?php $pmIcon = payment_method_icon($method); ?>
                                <span class="ft-pay-icon <?= $spanClass === 'col-span-2' ? 'col-span-2' : '' ?>" title="<?= e((string) ($method['title'] ?? '')) ?>">
                                    <?php if ($pmIcon['type'] === 'img'): ?>
                                        <img src="<?= e($pmIcon['src']) ?>" alt="<?= e((string) ($method['title'] ?? '')) ?>" class="w-8 h-8 object-contain" />
                                    <?php else: ?>
                                        <span class="text-lg" aria-hidden="true"><?= e($pmIcon['src']) ?></span>
                                    <?php endif; ?>
                                    <span class="ft-pay-label"><?= e((string) ($method['title'] ?? '')) ?></span>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <?php endif; ?>

                <?php endforeach; ?>
            </div>
            <?php endforeach; ?>
        </div>

        <?php if ($showPagesBar || $copyright !== ''): ?>
        <!-- Copyright -->
        <div class="mt-9 pt-5 flex flex-col sm:flex-row justify-between items-center gap-3" style="border-top:1px solid var(--ft-border)">
            <p class="ft-muted"><?= safe_inline_html($copyright) ?></p>
            <?php if ($showPagesBar && ($footerPages || $barLinks)): ?>
            <div class="flex flex-wrap gap-4">
                <?php foreach ($footerPages as $page): ?>
                    <a href="<?= e(locale_url('/pages/' . $page['slug'])) ?>"><?= e($page['title']) ?></a>
                <?php endforeach; ?>
                <?php foreach ($barLinks as $barLink): ?>
                    <a href="<?= e($barLink['url']) ?>"<?= $barLink['target'] ? ' target="_blank" rel="noopener"' : '' ?>><?= e($barLink['label']) ?></a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</footer>
<!-- END: MainFooter -->

<!-- Install instructions: opened by the footer app buttons whenever the
     browser has no native install prompt (iOS, Firefox, in-app browsers). -->
<div id="mf-app-help" class="mf-app-modal" role="dialog" aria-modal="true"
     aria-labelledby="mf-app-help-title" hidden>
    <div class="mf-app-modal__card">
        <div class="mf-app-modal__head">
            <h3 class="mf-app-modal__title" id="mf-app-help-title"><?= e(trans('app_help_title')) ?></h3>
            <button type="button" class="mf-app-modal__close" data-mf-app-close
                    aria-label="<?= e(trans('close')) ?>">&times;</button>
        </div>
        <p class="mf-app-modal__intro"><?= e(trans('app_help_intro')) ?></p>

        <div class="mf-app-steps" data-for="android">
            <ol>
                <li><?= safe_inline_html(trans('app_help_android_1')) ?></li>
                <li><?= safe_inline_html(trans('app_help_android_2')) ?></li>
                <li><?= safe_inline_html(trans('app_help_android_3')) ?></li>
                <li><?= safe_inline_html(trans('app_help_android_4')) ?></li>
            </ol>
        </div>
        <div class="mf-app-steps" data-for="ios">
            <ol>
                <li><?= safe_inline_html(trans('app_help_ios_1')) ?></li>
                <li><?= safe_inline_html(trans('app_help_ios_2')) ?></li>
                <li><?= safe_inline_html(trans('app_help_ios_3')) ?></li>
                <li><?= safe_inline_html(trans('app_help_ios_4')) ?></li>
            </ol>
        </div>
        <div class="mf-app-steps" data-for="desktop">
            <ol>
                <li><?= safe_inline_html(trans('app_help_desktop_1')) ?></li>
                <li><?= safe_inline_html(trans('app_help_desktop_2')) ?></li>
            </ol>
        </div>
        <div class="mf-app-steps" data-for="webview">
            <ol>
                <li><?= safe_inline_html(trans('app_help_webview_1')) ?></li>
                <li><?= safe_inline_html(trans('app_help_webview_2')) ?></li>
                <li><?= safe_inline_html(trans('app_help_webview_3')) ?></li>
            </ol>
        </div>
        <div class="mf-app-steps" data-for="any">
            <ol>
                <li><?= safe_inline_html(trans('app_help_android_2')) ?></li>
                <li><?= safe_inline_html(trans('app_help_android_3')) ?></li>
            </ol>
        </div>

        <p class="mf-app-modal__note"><?= e(trans('app_help_note')) ?></p>
    </div>
</div>

<script>
/* Safety net for the app buttons: if assets/js/app.js is still a stale copy
   (service-worker update in flight) window.MFPwa is missing, and the buttons
   would otherwise do nothing. This keeps the instructions reachable. */
document.addEventListener('click', function (event) {
    if (window.MFPwa || !event.target || !event.target.closest) {
        return;
    }
    var dialog = document.getElementById('mf-app-help');
    if (!dialog) {
        return;
    }
    if (event.target.closest('[data-mf-app-install]')) {
        event.preventDefault();
        var ua = navigator.userAgent || '';
        var platform = (/iPhone|iPad|iPod/i.test(ua)
            || (navigator.maxTouchPoints > 1 && /Macintosh/i.test(ua))) ? 'ios'
            : (/Android/i.test(ua) ? 'android' : 'desktop');
        if (/FBAN|FBAV|FB_IAB|Instagram|Line\/|MicroMessenger|; wv\)/i.test(ua)) {
            platform = 'webview';
        }
        dialog.setAttribute('data-platform', platform);
        dialog.hidden = false;
        document.body.style.overflow = 'hidden';
        return;
    }
    if (event.target.closest('[data-mf-app-close]') || event.target === dialog) {
        dialog.hidden = true;
        document.body.style.overflow = '';
    }
});
</script>

<!-- Floating back-to-top (inline SVG, no webfont) -->
<button type="button" id="mf-back-to-top"
        x-data="{ show: false }"
        x-init="show = window.scrollY > 400"
        @scroll.window="show = window.scrollY > 400"
        @click="window.scrollTo({ top: 0, behavior: 'smooth' })"
        x-show="show"
        x-transition:enter="transition ease-out duration-200 transform"
        x-transition:enter-start="opacity-0 translate-y-4"
        x-transition:enter-end="opacity-100 translate-y-0"
        x-transition:leave="transition ease-in duration-150 transform"
        x-transition:leave-start="opacity-100 translate-y-0"
        x-transition:leave-end="opacity-0 translate-y-4"
        aria-label="<?= e(trans('back_to_top')) ?>"
        title="<?= e(trans('back_to_top')) ?>"
        class="mf-back-to-top fixed bottom-6 z-40 w-11 h-11 rounded-full bg-brand-700 text-amber-400 shadow-lg hover:bg-brand-800 focus:outline-none focus:ring-2 focus:ring-amber-400/70 flex items-center justify-center">
    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M5 15l7-7 7 7"/>
    </svg>
</button>

<?php
$recentPopupEnabled = site_setting('recent_order_popup_enabled', '1') === '1';
$recentPopupData = [];
if ($recentPopupEnabled) {
    try {
        $isBn = $locale === 'bn';
        $cityList = checkout_cities();
        // Map a stored city (either spelling) onto the current locale so the
        // English storefront shows "Dhaka" where the order saved "ঢাকা".
        $cityLabel = static function (string $stored) use ($cityList, $isBn): string {
            $stored = trim($stored);
            if ($stored === '') {
                return '';
            }
            $needle = mb_strtolower($stored);
            foreach ($cityList as $c) {
                $en = trim((string)($c['name_en'] ?? ''));
                $bn = trim((string)($c['name_bn'] ?? ''));
                if ($needle === mb_strtolower($en) || $needle === mb_strtolower($bn)) {
                    $label = $isBn ? $bn : $en;
                    return $label !== '' ? $label : $stored;
                }
            }
            return $stored;
        };

        foreach ((new \App\Models\wsit_Order())->recentWithItems(6) as $o) {
            // Prefer the account's Bengali name on the Bengali storefront.
            $name = $isBn ? trim((string)($o['user_name_bn'] ?? '')) : '';
            if ($name === '') {
                $name = trim((string)($o['shipping_name'] ?? ''));
            }
            if ($name !== '') {
                $parts = preg_split('/\s+/u', $name);
                $name = $parts[0] ?? $name;
            }
            // A Latin-only name would leave English text inside the Bengali
            // card; fall back to a neutral Bengali label instead.
            if ($isBn && $name !== '' && !has_bengali_text($name)) {
                $name = '';
            }
            $recentPopupData[] = [
                'name'  => $name,
                'city'  => $cityLabel((string)($o['shipping_city'] ?? '')),
                'items' => trim((string)($o['items_summary'] ?? '')),
            ];
        }
    } catch (\Throwable $e) {
        $recentPopupData = [];
    }
}
?>
<?php
$recentPopupShow      = $ftNum(site_setting('recent_order_popup_show_seconds', '5'), 3, 15, 5);
$recentPopupInterval  = $ftNum(site_setting('recent_order_popup_interval_seconds', '4'), 2, 20, 4);
?>
<?php if ($recentPopupEnabled && $recentPopupData): ?>
<div id="mf-recent-order-popup"
     x-data="mfRecentOrderPopup(<?= htmlspecialchars(json_encode($recentPopupData, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>, <?= (int)$recentPopupShow ?>, <?= (int)$recentPopupInterval ?>, '<?= e($locale) ?>')"
     x-init="start()"
     x-show="show"
     x-transition:enter="transition ease-out duration-300"
     x-transition:enter-start="opacity-0 translate-y-4"
     x-transition:enter-end="opacity-100 translate-y-0"
     x-transition:leave="transition ease-in duration-200"
     x-transition:leave-start="opacity-100 translate-y-0"
     x-transition:leave-end="opacity-0 translate-y-4"
      class="mf-order-popup fixed z-50 overflow-hidden"
      style="display:none;">
     <button type="button" @click="stop()" aria-label="Close notification" class="mf-op-close">
         <svg fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/></svg>
     </button>
     <div class="mf-op-body">
         <div class="mf-op-avatar">
             <svg fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/></svg>
             <span class="mf-op-dot"></span>
         </div>
         <div class="mf-op-text">
             <p class="mf-op-eyebrow"><span class="mf-op-live"></span><span x-text="whenText"></span></p>
             <p class="mf-op-customer"><span x-text="who"></span><span class="mf-op-muted" x-text="suffix"></span></p>
             <p class="mf-op-items" x-text="current.items"></p>
             <span class="mf-op-verified">
                 <span class="mf-op-check"><svg fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg></span>
                 <span x-text="metaText"></span>
             </span>
         </div>
     </div>
 </div>
 <?php endif; ?>

 <style>
 /* Anchor left/bottom in plain CSS: the compiled Tailwind build only emits
    utilities some template already used, so `.left-5` may not exist. */
 .mf-back-to-top { left: 1.25rem; }
 @media (max-width: 400px) {
     .mf-back-to-top { left: 0.875rem; }
 }
 #mf-recent-order-popup {
     transition: box-shadow .25s ease, transform .25s ease;
     box-shadow: 0 1px 2px rgba(15, 23, 42, 0.06), 0 14px 34px -10px rgba(15, 23, 42, 0.24);
 }
 #mf-recent-order-popup:hover {
     box-shadow: 0 1px 2px rgba(15, 23, 42, 0.06), 0 20px 44px -10px rgba(15, 23, 42, 0.3);
 }
 .mf-order-popup {
     /* Must stay under 100vw minus the right inset, otherwise the card
        overflows the viewport and gets clipped on narrow phones. */
     width: min(calc(100vw - 2rem), 340px);
     /* Own the anchor here instead of relying on the `right-4` utility. */
     left: auto;
     right: 1rem;
     bottom: 1.5rem;
     background: #ffffff;
     border: 1px solid rgba(28, 25, 23, 0.08);
     border-radius: 14px;
 }
 @media (max-width: 400px) {
     .mf-order-popup {
         width: calc(100vw - 1.75rem);
         right: 0.875rem;
     }
 }
 /* App install banner already pushes the button up; follow it. */
 body.mf-app-banner-open .mf-order-popup { bottom: 6.75rem; }

 .mf-op-close {
     position: absolute;
     top: 8px;
     right: 8px;
     z-index: 2;
     display: flex;
     align-items: center;
     justify-content: center;
     width: 22px;
     height: 22px;
     border: 0;
     border-radius: 50%;
     background: transparent;
     color: #a8a29e;
     cursor: pointer;
     transition: background .15s ease, color .15s ease;
 }
 .mf-op-close:hover { background: #f5f5f4; color: #57534e; }
 .mf-op-close svg { width: 12px; height: 12px; }

 .mf-op-body {
     display: flex;
     align-items: flex-start;
     gap: 12px;
     padding: 14px 34px 14px 14px;
 }
 .mf-op-avatar {
     position: relative;
     flex: none;
     display: flex;
     align-items: center;
     justify-content: center;
     width: 38px;
     height: 38px;
     border-radius: 11px;
     background: #F4F7F4;
     color: #2D6A4F;
 }
 .mf-op-avatar svg { width: 19px; height: 19px; }
 .mf-op-dot {
     position: absolute;
     right: -3px;
     bottom: -3px;
     width: 11px;
     height: 11px;
     border-radius: 50%;
     background: #10b981;
     border: 2px solid #ffffff;
 }
 .mf-op-text { min-width: 0; flex: 1; }
 .mf-op-eyebrow {
     display: flex;
     align-items: center;
     gap: 6px;
     margin: 0 0 3px;
     font-size: 10.5px;
     font-weight: 600;
     letter-spacing: .07em;
     text-transform: uppercase;
     color: #a8a29e;
 }
 .mf-op-live {
     width: 6px;
     height: 6px;
     border-radius: 50%;
     background: #10b981;
     box-shadow: 0 0 0 3px rgba(16, 185, 129, .14);
 }
 .mf-op-customer {
     margin: 0;
     font-size: 12.5px;
     line-height: 1.35;
     font-weight: 600;
     color: #1c1917;
 }
 .mf-op-customer .mf-op-muted { font-weight: 400; color: #78716c; }
 .mf-op-items {
     display: -webkit-box;
     -webkit-line-clamp: 2;
     -webkit-box-orient: vertical;
     overflow: hidden;
     margin: 5px 0 0;
     font-size: 12.75px;
     line-height: 1.45;
     color: #44403c;
     text-align: start;
     overflow-wrap: break-word;
 }
 /* Bengali conjuncts and vowel signs get clipped by tight leading. */
 html[lang="bn"] .mf-op-items { line-height: 1.7; }
 .mf-op-verified {
     display: inline-flex;
     align-items: center;
     gap: 5px;
     margin-top: 8px;
     font-size: 10.5px;
     font-weight: 600;
     color: #047857;
 }
 .mf-op-check {
     display: flex;
     align-items: center;
     justify-content: center;
     width: 14px;
     height: 14px;
     border-radius: 50%;
     background: #d1fae5;
     color: #059669;
 }
 .mf-op-check svg { width: 8px; height: 8px; }
 </style>
 <script>
 window.mfRecentOrderPopup = function (orders, showSeconds, intervalSeconds, locale) {
    // Trust the rendered page language over the baked value, so the card can
    // never show English labels on a Bengali page (or the reverse).
    const pageLang = (document.documentElement.getAttribute('lang') || '').toLowerCase();
    locale = (pageLang === 'bn' || pageLang === 'en')
        ? pageLang
        : ((locale === 'bn') ? 'bn' : 'en');
    showSeconds = Math.max(3, Math.min(15, parseInt(showSeconds, 10) || 5));
    intervalSeconds = Math.max(2, Math.min(20, parseInt(intervalSeconds, 10) || 4));
    return {
        orders: orders || [],
        idx: 0,
        show: false,
        timer: null,
        showMs: showSeconds * 1000,
        intervalMs: intervalSeconds * 1000,
        get current() {
            return this.orders[this.idx] || { items: '', meta: '' };
        },
         get who() {
             const c = this.current;
             const name = (c.name || '').trim();
             const city = (c.city || '').trim();
             if (name && city) return name + ', ' + city;
             if (name) return name;
             if (city) {
                 return locale === 'bn' ? city + ' থেকে একজন গ্রাহক' : 'A customer from ' + city;
             }
             return locale === 'bn' ? 'একজন গ্রাহক' : 'A customer';
         },
         get suffix() {
             return locale === 'bn' ? ' অর্ডার করেছেন' : ' just ordered';
         },
         get label() {
             return this.who + this.suffix;
         },
         get whenText() {
             if (locale === 'bn') return 'সাম্প্রতিক অর্ডার';
             return 'Recent order';
         },
         get metaText() {
             if (locale === 'bn') return 'ভেরিফায়েড অর্ডার';
             return 'Verified order';
         },
        start() {
            if (!this.orders.length) return;
            this.cycle();
        },
        cycle() {
            this.idx = Math.floor(Math.random() * this.orders.length);
            this.show = true;
            this.timer = setTimeout(() => {
                this.show = false;
                this.timer = setTimeout(() => this.cycle(), this.intervalMs);
            }, this.showMs);
        },
        stop() {
            this.show = false;
            if (this.timer) clearTimeout(this.timer);
            this.timer = null;
        }
    };
 };
 </script>
