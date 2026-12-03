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
$footerPages   = \App\Models\wsit_Page::activeMenu();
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
        .site-footer .ft-pay-label { position: absolute; left: 2px; right: 2px; bottom: 4px; font-size: 11px; line-height: 1.2; color: var(--ft-text); opacity: .92; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        /* Phones: brand, delivery info and payments each take a full row, while
           "Important links" and "Contact us" share the row between them:
             row 1  brand
             row 2  links | contact
             row 3  delivery info
             row 4  payments (centred)
           The centring stops at .ft-pay-wrap — the language switcher, when it
           shares that column, stays left-aligned. */
        @media (max-width: 767px) {
            .site-footer .ft-grid > .ft-col-brand,
            .site-footer .ft-grid > .ft-col-delivery,
            .site-footer .ft-grid > .ft-col-payments { grid-column: 1 / -1; }
            .site-footer .ft-col-payments .ft-pay-wrap { text-align: center; }
            .site-footer .ft-col-payments .ft-pay-icons { max-width: 17rem; margin-left: auto; margin-right: auto; }
        }
    </style>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 ft-inner">
        <div class="ft-grid">

            <?php foreach (footer_column_layout() as $column): ?>
            <?php
            // Column markers used by the phone layout above: brand, delivery and
            // payments take a full row; everything else shares the two columns.
            $colClasses = [];
            foreach (['brand' => 'ft-col-brand', 'delivery' => 'ft-col-delivery', 'payments' => 'ft-col-payments'] as $markerBlock => $markerClass) {
                if (in_array($markerBlock, $column, true)) {
                    $colClasses[] = $markerClass;
                }
            }
            ?>
            <div class="<?= e(implode(' ', $colClasses)) ?>">
                <?php foreach ($column as $block): ?>

                <?php if ($block === 'brand' && $showBrand): ?>
                <!-- Brand -->
                <div class="mb-6 last:mb-0">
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

                <?php elseif ($block === 'links' && $showLinks): ?>
                <!-- Important Links -->
                <div class="mb-6 last:mb-0">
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
                <div class="mb-6 last:mb-0">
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
                <div class="mb-6 last:mb-0">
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
                <div class="mb-6 last:mb-0">
                    <h4 class="ft-heading mb-3"><?= e($headingDelivery) ?></h4>
                    <?php if ($deliveryText !== ''): ?>
                        <p class="ft-muted leading-relaxed"><?= nl2br(e($deliveryText)) ?></p>
                    <?php endif; ?>
                </div>

                <?php elseif ($block === 'lang' && $showLang): ?>
                <!-- Language switcher -->
                <div class="mb-6 last:mb-0">
                    <div class="inline-flex items-center rounded-lg border border-[var(--ft-border)] p-0.5 text-xs font-semibold">
                        <a href="<?= e(locale_url_for('en', '/' . $path)) ?>?lang=en"
                           class="px-2.5 py-1 rounded-md transition <?= $locale === 'en' ? 'bg-amber-500 text-stone-900' : 'text-[var(--ft-link)] hover:text-[var(--ft-hover)]' ?>">EN</a>
                        <a href="<?= e(locale_url_for('bn', '/' . $path)) ?>?lang=bn"
                           class="px-2.5 py-1 rounded-md transition <?= $locale === 'bn' ? 'bg-amber-500 text-stone-900' : 'text-[var(--ft-link)] hover:text-[var(--ft-hover)]' ?>">বাংলা</a>
                    </div>
                </div>

                <?php elseif ($block === 'payments' && $showPayments && ($payments || $paymentsLabel !== '' || $paymentsText !== '')): ?>
                 <!-- Accepted payments -->
                 <div class="mb-6 last:mb-0 ft-pay-wrap">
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
            <?php if ($showPagesBar && $footerPages): ?>
            <div class="flex flex-wrap gap-4">
                <?php foreach ($footerPages as $page): ?>
                    <a href="<?= e(locale_url('/pages/' . $page['slug'])) ?>"><?= e($page['title']) ?></a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</footer>
<!-- END: MainFooter -->

<!-- Floating back-to-top (inline SVG, no webfont) -->
<button type="button"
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
        class="fixed bottom-6 right-5 z-40 w-11 h-11 rounded-full bg-brand-700 text-amber-400 shadow-lg hover:bg-brand-800 focus:outline-none focus:ring-2 focus:ring-amber-400/70 flex items-center justify-center">
    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M5 15l7-7 7 7"/>
    </svg>
</button>
