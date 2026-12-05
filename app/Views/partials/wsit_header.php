<?php
$path = current_page_path();
$locale = app_locale();
$currentUser = current_user();
$headerPhone = site_setting('footer_phone', '01700-000000');
$annOther = $locale === 'bn' ? 'en' : 'bn';
$annSlides = [];
foreach (announcement_offers() as $annOffer) {
    $annBadge = $annOffer['offer_' . $locale] !== '' ? $annOffer['offer_' . $locale] : $annOffer['offer_' . $annOther];
    $annMsg   = $annOffer['coupon_' . $locale] !== '' ? $annOffer['coupon_' . $locale] : $annOffer['coupon_' . $annOther];
    if ($annBadge === '' && $annMsg === '' && $annOffer['code'] === '') {
        continue;
    }
    $annSlides[] = ['badge' => $annBadge, 'msg' => $annMsg, 'code' => $annOffer['code']];
}
$headerCategories = app()->get('footer_categories') ?? \App\Models\wsit_Category::allStatic();
$headerQuick = array_slice(array_values($headerCategories), 0, 4);
$headerAllCategories = array_values($headerCategories);
$pathIsHome = $path === '';

// --- Header / top-navigation appearance (dashboard-editable) --------------
// Only safe CSS colour tokens are honoured; anything else falls back.
$hdColor = static function (string $val, string $fallback): string {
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
$hdNum = static function (string $val, int $min, int $max, int $fallback): int {
    $val = trim($val);
    if ($val === '' || !is_numeric($val)) {
        return $fallback;
    }
    return max($min, min($max, (int) $val));
};

$hdVars = sprintf(
    '--hd-bg:%s;--hd-text:%s;--hd-hover:%s;--hd-nav-bg:%s;--hd-nav-text:%s;--hd-accent:%s;'
    . '--hd-ann-bg:%s;--hd-ann-text:%s;--hd-nav-fs:%dpx;--hd-label-fs:%dpx;--hd-py:%dpx;--hd-nav-py:%dpx;',
    $hdColor(site_setting('header_bg_color'), '#142e1c'),
    $hdColor(site_setting('header_text_color'), '#d6d3d1'),
    $hdColor(site_setting('header_text_hover_color'), '#ffffff'),
    $hdColor(site_setting('nav_bg_color'), '#142e1c'),
    $hdColor(site_setting('nav_text_color'), '#e7e5e4'),
    $hdColor(site_setting('nav_accent_color'), '#fbbf24'),
    $hdColor(site_setting('ann_bg_color'), '#143626'),
    $hdColor(site_setting('ann_text_color'), '#ffffff'),
    $hdNum(site_setting('nav_font_size'), 11, 20, 14),
    $hdNum(site_setting('header_label_size'), 9, 16, 11),
    $hdNum(site_setting('header_padding'), 6, 28, 14),
    $hdNum(site_setting('nav_padding'), 4, 24, 10)
);

$showAnn = site_setting('header_show_announcement', '1') !== '0';
$showNav = site_setting('header_show_nav', '1') !== '0';
?>
<div class="site-header" style="<?= e($hdVars) ?>">
<style>
    .site-header .hd-ann { background: var(--hd-ann-bg); color: var(--hd-ann-text); }
    .site-header .hd-bar { background: var(--hd-bg); }
    .site-header .hd-bar-inner { padding-top: var(--hd-py); padding-bottom: var(--hd-py); }
    .site-header .hd-icon { color: var(--hd-text); }
    .site-header .hd-icon:hover { color: var(--hd-hover); }
    .site-header .hd-label { font-size: var(--hd-label-fs); }
    .site-header .hd-nav { background: var(--hd-nav-bg); }
    .site-header .hd-nav-inner { padding-top: var(--hd-nav-py); padding-bottom: var(--hd-nav-py); }
    .site-header .hd-nav-link { color: var(--hd-nav-text); font-size: var(--hd-nav-fs); }
    .site-header .hd-nav-link:hover { color: var(--hd-accent); }
    .site-header .hd-nav-active { color: var(--hd-accent); border-bottom-color: var(--hd-accent) !important; }
    /* Mobile: the saved logo width can be far taller than the icon row, which
       left a large empty band inside the header. Constrain it on phones so the
       bar hugs its content. */
    @media (max-width: 1023.98px) {
        .site-header .hd-logo { width: auto !important; max-width: 112px; max-height: 56px; }
        .site-header .hd-bar-inner { padding-top: 8px; padding-bottom: 8px; }
    }
    /* Phones: centre the announcement line (it hugs the left edge otherwise). */
    @media (max-width: 767.98px) {
        .site-header .hd-ann-slide { justify-content: center; }
        .site-header .hd-ann-msg { text-align: center; }
    }
    /* Phones: pull the login/cart icons in from the right edge and space the
       two of them apart so the icon labels do not crowd each other. */
    @media (max-width: 767.98px) {
        .site-header .hd-actions { padding-right: 14px; }
        .site-header .hd-actions > * + * { margin-left: 14px !important; }
    }
</style>
<!-- BEGIN: AnnouncementBar -->
<?php if ($showAnn): ?>
<div class="hd-ann bg-brand-800 text-white text-xs sm:text-sm py-2 px-4" data-purpose="announcement-bar">
    <div class="max-w-7xl mx-auto flex flex-col md:flex-row justify-between items-center gap-2">
        <div class="w-full md:w-auto md:flex-1 md:pr-6 min-w-0 h-6 overflow-hidden"
             x-data="{ i: 0, n: <?= count($annSlides) ?>, t: null }"
             x-init="n > 1 && (t = setInterval(() => i = (i + 1) % n, 4500))"
             @mouseenter="if (t) { clearInterval(t); t = null; }"
             @mouseleave="if (n > 1 && !t) { t = setInterval(() => i = (i + 1) % n, 4500); }">
            <div class="ann-slider flex flex-col" :style="'transform: translateY(calc(-' + i + ' * 100% / ' + n + '))'">
                <?php foreach ($annSlides as $annSlide): ?>
                <div class="hd-ann-slide w-full h-6 shrink-0 flex items-center space-x-2 min-w-0 mb-2">
                    <?php if ($annSlide['badge'] !== ''): ?>
                    <span class="bg-amber-500 text-stone-900 font-bold px-2 py-0.5 rounded text-[11px] uppercase tracking-wide whitespace-nowrap shrink-0"><?= e($annSlide['badge']) ?></span>
                    <?php endif; ?>
                    <?php if ($annSlide['msg'] !== '' || $annSlide['code'] !== ''): ?>
                    <span class="hd-ann-msg min-w-0 overflow-hidden text-ellipsis whitespace-nowrap"><?= e($annSlide['msg']) ?><?php if ($annSlide['code'] !== ''): ?> <strong class="text-amber-400 font-semibold tracking-wider"><?= e($annSlide['code']) ?></strong><?php endif; ?></span>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="flex items-center space-x-6 text-xs text-stone-300 shrink-0">
            <span class="flex items-center gap-1">
                <svg class="w-3.5 h-3.5 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
                <?= e(trans('ann_help')) ?>: <?= e($headerPhone) ?>
            </span>
            <!-- Mobile only: language switcher sits in the same row as the phone number -->
            <div class="lg:hidden flex items-center rounded-lg border border-white/25 p-0.5 text-xs font-semibold">
                <a href="<?= e(locale_url_for('en', '/' . $path)) ?>?lang=en"
                   class="px-2.5 py-1 rounded-md transition <?= $locale === 'en' ? 'bg-amber-500 text-stone-900' : 'hd-icon hover:text-white' ?>">EN</a>
                <a href="<?= e(locale_url_for('bn', '/' . $path)) ?>?lang=bn"
                   class="px-2.5 py-1 rounded-md transition font-bengali <?= $locale === 'bn' ? 'bg-amber-500 text-stone-900' : 'hd-icon hover:text-white' ?>">বাংলা</a>
            </div>
            <span class="hidden sm:inline">|</span>
            <span class="hidden sm:inline"><?= e(trans('ann_cod')) ?></span>
        </div>
    </div>
</div>
<?php endif; ?>
<!-- END: AnnouncementBar -->
<!-- BEGIN: MainHeader -->
<header class="hd-bar bg-[#142e1c] border-b border-white/15 top-0 z-50 shadow-sm" data-purpose="primary-header">
    <div class="hd-bar-inner max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-2 lg:py-3.5">
        <div class="flex items-center justify-between gap-4">

            <!-- Mobile hamburger -->
            <button @click="openMobile = !openMobile" class="lg:hidden p-2 -ml-2 rounded-lg text-white hover:bg-white/10"
                    aria-label="<?= e(trans('nav_menu')) ?>">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/>
                </svg>
            </button>

            <!-- Logo -->
            <a href="<?= e(locale_url('/')) ?>" class="flex items-center gap-2 group shrink-0">
                <?php $logo = site_logo_url(); ?>
                <?php if ($logo !== ''): ?>
                    <img src="<?= e($logo) ?>" alt="<?= e(trans('site_name')) ?>"
                         style="<?= e(site_logo_style()) ?>"
                         class="hd-logo object-contain max-w-[130px] sm:max-w-[200px] max-h-9 sm:max-h-none">
                <?php else: ?>
                    <div class="w-10 h-10 rounded-full bg-brand-700 flex items-center justify-center text-amber-400 font-bold text-xl shadow-inner">
                        <?= e(mb_substr(trans('site_name'), 0, 1)) ?>
                    </div>
                <?php endif; ?>
            </a>

            <!-- Search Bar with Quick Tags -->
            <div class="hidden lg:flex flex-col flex-1 max-w-xl mx-8">
                <form action="<?= e(locale_url('/products')) ?>" method="get" x-data="liveSearch()">
                    <div class="relative" @click.outside="open = false">
                        <input type="text" name="q" autocomplete="off" x-model="query" role="combobox" aria-autocomplete="list"
                               @input.debounce.300ms="runSearch()"
                               @keydown.arrow-down.prevent="move(1)"
                               @keydown.arrow-up.prevent="move(-1)"
                               @keydown.enter.prevent="if (!$event.isComposing) go()"
                               @keydown.escape="open = false"
                               @focus="if (results.length) open = true"
                               placeholder="<?= e(trans('nav_search')) ?>"
                               class="w-full bg-stone-50 border border-stone-300 rounded-full py-2 pl-4 pr-10 text-sm focus:outline-none focus:ring-2 focus:ring-brand-700 focus:border-brand-700 focus:bg-white transition">
                        <button type="submit" class="absolute right-3 top-2.5 text-stone-300 hover:text-white" title="<?= e(trans('nav_products')) ?>">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"/></svg>
                        </button>
                        <div x-show="open" x-cloak
                             class="absolute left-0 right-0 top-full mt-2 rounded-xl border border-stone-200 bg-white shadow-xl overflow-hidden z-50">
                            <template x-for="(r, i) in results" :key="r.id">
                                <a :href="r.url" @mouseenter="active = i" @mousedown.prevent="go()"
                                   class="flex items-center gap-3 px-3 py-2.5 hover:bg-stone-50 transition"
                                   :class="i === active ? 'bg-stone-50' : ''">
                                    <img :src="r.image" :alt="r.name" class="w-9 h-9 rounded-lg object-cover bg-stone-100 shrink-0" loading="lazy">
                                    <span class="flex-1 min-w-0 text-sm font-medium text-stone-900 truncate" x-text="r.name"></span>
                                    <span class="text-sm font-bold text-brand-700 shrink-0" x-text="r.price"></span>
                                </a>
                            </template>
                            <p x-show="ready && results.length === 0" class="px-3 py-2.5 text-sm text-stone-500"><?= e(trans('search_no_results')) ?></p>
                            <a :href="resultsUrl + '?q=' + encodeURIComponent((query || '').trim())" x-show="results.length > 0" x-cloak
                               class="block px-3 py-2.5 border-t border-stone-200 text-sm font-semibold text-brand-700 hover:bg-stone-50 transition"><?= e(trans('search_see_all')) ?> →</a>
                        </div>
                    </div>
                </form>
                <?php if (count($headerQuick) > 0): ?>
                <div class="hd-icon flex items-center gap-2 mt-1.5 text-[11px] text-stone-300 pl-3">
                    <span><?= e(trans('popular_label')) ?></span>
                    <?php foreach ($headerQuick as $quickCat): ?>
                    <a class="hover:text-white underline decoration-white/40" href="<?= e(locale_url('/categories/' . $quickCat['slug'])) ?>"><?= e($quickCat['name']) ?></a>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>

            <!-- Action Items -->
            <div class="hd-actions flex items-center space-x-2 sm:space-x-4">

                <!-- Language switcher (mobile copy lives in the phone row of the announcement bar) -->
                <div class="hidden lg:flex items-center rounded-lg border border-white/25 p-0.5 text-xs font-semibold" x-data>
                    <a href="<?= e(locale_url_for('en', '/' . $path)) ?>?lang=en"
                       class="px-2 py-1 rounded-md transition <?= $locale === 'en' ? 'bg-amber-500 text-stone-900' : 'hd-icon text-stone-300 hover:text-white' ?>">EN</a>
                    <a href="<?= e(locale_url_for('bn', '/' . $path)) ?>?lang=bn"
                       class="px-2 py-1 rounded-md transition font-bengali <?= $locale === 'bn' ? 'bg-amber-500 text-stone-900' : 'hd-icon text-stone-300 hover:text-white' ?>">বাংলা</a>
                </div>

                 <!-- Account -->
                 <?php if ($currentUser): ?>
                 <div x-data="{ openAccount: false }" class="relative">
                    <button @click="openAccount = !openAccount" @click.outside="openAccount = false"
                            class="hd-icon flex flex-col items-center text-stone-300 hover:text-white transition">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                    </button>
                    <div x-show="openAccount" x-cloak x-transition
                         class="absolute right-0 top-full mt-1.5 w-48 rounded-xl border border-stone-200 bg-white p-1.5 shadow-xl z-50 text-sm">
                        <a href="<?= e(locale_url('/account')) ?>" class="flex items-center gap-2.5 px-3 py-2 rounded-lg hover:bg-stone-50 font-medium text-stone-800 transition"><?= e(trans('nav_account')) ?></a>
                        <?php if ((int)$currentUser['is_admin'] === 1): ?>
                        <a href="<?= e(locale_url('/mf-dashboard')) ?>" class="flex items-center gap-2.5 px-3 py-2 rounded-lg hover:bg-stone-50 font-semibold text-brand-700 transition"><?= e(trans('nav_admin')) ?></a>
                        <?php endif; ?>
                        <div class="my-1 border-t border-stone-100"></div>
                        <a href="<?= e(locale_url('/logout')) ?>" class="flex items-center gap-2.5 px-3 py-2 rounded-lg hover:bg-red-50 text-red-600 font-medium transition"><?= e(trans('nav_logout')) ?></a>
                    </div>
                </div>
                <?php else: ?>
                 <a href="<?= e(locale_url('/login')) ?>" class="hd-icon flex flex-col items-center text-stone-300 hover:text-white transition">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                    <span class="hd-label text-[11px] mt-0.5"><?= e(trans('nav_login')) ?></span>
                </a>
                <?php endif; ?>

                <!-- Cart -->
                <a href="<?= e(locale_url('/cart')) ?>" @click.prevent="openCart()" class="hd-icon relative flex flex-col items-center text-stone-300 hover:text-white transition" aria-label="<?= e(trans('nav_cart')) ?>">
                    <span class="relative inline-block" id="cart-icon">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/></svg>
                        <span x-show="cartCount > 0" x-cloak
                              class="absolute -top-1.5 -right-2 inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-amber-500 text-white text-[10px] font-bold px-1">
                            <span x-text="cartBadge(cartCount)"></span>
                        </span>
                    </span>
                    <span class="hd-label text-[11px] mt-0.5"><?= e(trans('nav_cart')) ?></span>
                </a>

                <a class="hidden sm:inline-flex items-center gap-1.5 bg-amber-500 text-stone-900 hover:bg-amber-400 text-sm font-medium px-4 py-2 rounded-lg transition shadow-sm" href="<?= e(locale_url('/products')) ?>">
                    <span><?= e(trans('order_btn')) ?></span>
                </a>
            </div>
        </div>
    </div>

    <!-- Category Mega Navigation -->
    <?php if ($showNav): ?>
    <nav class="hd-nav border-t border-white/10 bg-[#142e1c]" data-purpose="main-navigation">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <ul class="hd-nav-inner flex items-center justify-start lg:justify-center space-x-6 sm:space-x-8 overflow-x-auto lg:overflow-x-visible py-1.5 lg:py-2.5 text-sm font-medium text-stone-200 scrollbar-none whitespace-nowrap">
                <li><a class="hd-nav-link <?= $pathIsHome ? 'hd-nav-active text-amber-400 font-semibold border-b-2 border-amber-400 pb-1' : 'hover:text-amber-400' ?>" href="<?= e(locale_url('/')) ?>"><?= e(trans('nav_home')) ?></a></li>
                <!-- On a touch device :hover does not exist, so the dropdown
                     is opened by tapping. On a hover-capable device the
                     mouseenter/mouseleave still open and close it. -->
                <li class="relative" x-data="{
                        open: false,
                        canHover: window.matchMedia('(hover: hover)').matches,
                        positionMenu() {
                            const trigger = this.$refs.categoryTrigger;
                            const menu = this.$refs.categoryMenu;
                            if (!trigger || !menu) return;
                            const rect = trigger.getBoundingClientRect();
                            const mobile = window.innerWidth < 1024;
                            const width = mobile ? Math.min(window.innerWidth - 32, 360) : 256;
                            const left = mobile ? 16 : Math.max(16, Math.min(rect.left, window.innerWidth - width - 16));
                            menu.style.left = left + 'px';
                            menu.style.top = (rect.bottom + 8) + 'px';
                            menu.style.width = width + 'px';
                        }
                    }"
                    @mouseenter="if (canHover) open = true"
                    @mouseleave="if (canHover) open = false"
                    @resize.window="if (open) positionMenu()"
                    @scroll.window="if (open) positionMenu()"
                    x-effect="if (open) $nextTick(() => positionMenu())">
                    <a class="hd-nav-link flex items-center gap-1 py-1 <?= str_starts_with($path, 'categories') ? 'hd-nav-active font-semibold' : 'hover:text-amber-400' ?>" href="<?= e(locale_url('/categories')) ?>"
                       x-ref="categoryTrigger"
                       @click="if (!canHover) { $event.preventDefault(); open = !open; }">
                        <span><?= e(trans('nav_all_categories')) ?></span>
                        <svg class="w-3.5 h-3.5 text-stone-400 transition" :class="open ? 'rotate-180 text-amber-400' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </a>
                    <?php if (count($headerAllCategories) > 0): ?>
                    <div x-show="open" x-cloak @click.outside="open = false" x-transition
                         x-ref="categoryMenu" class="fixed z-[80]">
                        <div>
                            <div class="w-64 rounded-xl border border-white/10 bg-[#0B1F16] shadow-xl p-2">
                                <a href="<?= e(locale_url('/categories')) ?>" class="block px-3 py-2 rounded-lg text-sm font-semibold <?= $path === 'categories' ? 'bg-white/10 text-amber-400' : 'text-amber-400 hover:bg-white/10' ?> transition"><?= e(trans('nav_all_categories')) ?> →</a>
                                <?php foreach ($headerAllCategories as $cat): ?>
                                <a href="<?= e(locale_url('/categories/' . $cat['slug'])) ?>" class="block px-3 py-2 rounded-lg text-sm font-medium <?= $path === 'categories/' . $cat['slug'] ? 'bg-white/10 text-amber-400' : 'text-stone-200 hover:bg-white/10 hover:text-amber-400' ?> transition"><?= e($cat['name']) ?></a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </li>
                <?php foreach ($headerQuick as $cat): ?>
                <li><a class="hd-nav-link py-1 <?= $path === 'categories/' . $cat['slug'] ? 'hd-nav-active font-semibold' : 'hover:text-amber-400' ?>" href="<?= e(locale_url('/categories/' . $cat['slug'])) ?>"><?= e($cat['name']) ?></a></li>
                <?php endforeach; ?>
                <li><a class="hd-nav-link hover:text-amber-400 py-1" href="<?= e(locale_url('/#story')) ?>"><?= e(trans('land_story_badge')) ?></a></li>
                <li><a class="hd-nav-link hover:text-amber-400 py-1" href="<?= e(locale_url('/#faq')) ?>"><?= e(trans('land_faq_title')) ?></a></li>
                <?php foreach (nav_menu_items() as $navItem): ?>
                <?php if (empty($navItem['enabled'])) continue; ?>
                <?php $navLabel = trim((string)($navItem['label_' . $locale] ?? '')) ?: trim((string)($navItem['label_en'] ?? '')); ?>
                <?php $navUrl = trim((string)($navItem['url'] ?? '')); ?>
                <?php if ($navLabel === '' || $navUrl === '') continue; ?>
                <?php
                $navIsActive = false;
                if ($navUrl !== '' && !str_starts_with($navUrl, 'http://') && !str_starts_with($navUrl, 'https://')
                    && !str_starts_with($navUrl, '#') && !str_starts_with($navUrl, 'mailto:') && !str_starts_with($navUrl, 'tel:')) {
                    $navTargetPath = ltrim($navUrl, '/');
                    $navIsActive = ($navTargetPath === '' ? $path === '' : $navTargetPath === $path);
                }
                ?>
                <li>
                    <a class="hd-nav-link py-1 flex items-center gap-1.5 <?= $navIsActive ? 'hd-nav-active font-semibold' : 'hover:text-amber-400' ?>" href="<?= e(nav_menu_url($navUrl)) ?>"<?= !empty($navItem['target']) ? ' target="_blank" rel="noopener"' : '' ?>>
                        <?php if (!empty($navItem['icon']) && nav_icon_valid($navItem['icon'])): ?><span class="material-symbols-outlined text-[16px]"><?= e($navItem['icon']) ?></span><?php endif; ?>
                        <?= e($navLabel) ?>
                    </a>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </nav>
    <?php endif; ?>

    <!-- Mobile search -->
    <div class="lg:hidden px-4 pb-3" x-data="liveSearch()">
        <form action="<?= e(locale_url('/products')) ?>" method="get">
            <div class="relative" @click.outside="open = false">
                <input type="text" name="q" autocomplete="off" x-model="query" role="combobox" aria-autocomplete="list"
                       @input.debounce.300ms="runSearch()"
                       @keydown.arrow-down.prevent="move(1)"
                       @keydown.arrow-up.prevent="move(-1)"
                       @keydown.enter.prevent="if (!$event.isComposing) go()"
                       @keydown.escape="open = false"
                       @focus="if (results.length) open = true"
                       placeholder="<?= e(trans('nav_search')) ?>"
                       class="w-full bg-stone-50 border border-stone-300 rounded-full py-2 pl-4 pr-4 text-sm focus:outline-none focus:ring-2 focus:ring-brand-700 focus:border-brand-700 transition">
                <div x-show="open" x-cloak
                     class="absolute left-0 right-0 top-full mt-2 rounded-xl border border-stone-200 bg-white shadow-xl overflow-hidden z-50">
                    <template x-for="(r, i) in results" :key="r.id">
                        <a :href="r.url" @mouseenter="active = i"
                           class="flex items-center gap-3 px-3 py-2.5 hover:bg-stone-50 transition"
                           :class="i === active ? 'bg-stone-50' : ''">
                            <img :src="r.image" :alt="r.name" class="w-9 h-9 rounded-lg object-cover bg-stone-100 shrink-0" loading="lazy">
                            <span class="flex-1 min-w-0 text-sm font-medium text-stone-900 truncate" x-text="r.name"></span>
                            <span class="text-sm font-bold text-brand-700 shrink-0" x-text="r.price"></span>
                        </a>
                    </template>
                    <p x-show="ready && results.length === 0" class="px-3 py-2.5 text-sm text-stone-500"><?= e(trans('search_no_results')) ?></p>
                    <a :href="resultsUrl + '?q=' + encodeURIComponent((query || '').trim())" x-show="results.length > 0" x-cloak
                       class="block px-3 py-2.5 border-t border-stone-200 text-sm font-semibold text-brand-700 hover:bg-stone-50 transition"><?= e(trans('search_see_all')) ?> →</a>
                </div>
            </div>
        </form>
    </div>

    <!-- Mobile menu -->
    <div x-show="openMobile" x-cloak x-transition.opacity
         class="lg:hidden border-t border-stone-200 bg-white shadow-lg">
        <nav class="px-4 py-3 space-y-1 text-sm font-medium">
            <a href="<?= e(locale_url('/')) ?>" class="block px-3 py-2 rounded-lg hover:bg-stone-50"><?= e(trans('nav_home')) ?></a>
            <a href="<?= e(locale_url('/products')) ?>" class="block px-3 py-2 rounded-lg hover:bg-stone-50"><?= e(trans('nav_products')) ?></a>
            <div x-data="{ catsOpen: false }" class="rounded-lg">
                <button type="button" @click="catsOpen = !catsOpen"
                        class="w-full flex items-center justify-between px-3 py-2 rounded-lg hover:bg-stone-50 text-left">
                    <span><?= e(trans('nav_all_categories')) ?></span>
                    <svg class="w-4 h-4 text-stone-500 transition" :class="catsOpen ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div x-show="catsOpen" x-transition class="pl-4 pb-1 space-y-0.5">
                    <a href="<?= e(locale_url('/categories')) ?>" class="block px-3 py-1.5 rounded-lg text-sm font-semibold text-brand-700 hover:bg-stone-50"><?= e(trans('nav_all_categories')) ?> →</a>
                    <?php foreach ($headerAllCategories as $cat): ?>
                    <a href="<?= e(locale_url('/categories/' . $cat['slug'])) ?>" class="block px-3 py-1.5 rounded-lg text-sm hover:bg-stone-50"><?= e($cat['name']) ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php foreach ($headerQuick as $cat): ?>
            <a href="<?= e(locale_url('/categories/' . $cat['slug'])) ?>" class="block px-3 py-2 rounded-lg hover:bg-stone-50"><?= e($cat['name']) ?></a>
            <?php endforeach; ?>
            <a href="<?= e(locale_url('/#story')) ?>" class="block px-3 py-2 rounded-lg hover:bg-stone-50"><?= e(trans('land_story_badge')) ?></a>
            <?php foreach (nav_menu_items() as $navItem): ?>
            <?php if (empty($navItem['enabled'])) continue; ?>
            <?php $navLabel = trim((string)($navItem['label_' . $locale] ?? '')) ?: trim((string)($navItem['label_en'] ?? '')); ?>
            <?php $navUrl = trim((string)($navItem['url'] ?? '')); ?>
            <?php if ($navLabel === '' || $navUrl === '') continue; ?>
            <?php
            $navIsActive = false;
            if ($navUrl !== '' && !str_starts_with($navUrl, 'http://') && !str_starts_with($navUrl, 'https://')
                && !str_starts_with($navUrl, '#') && !str_starts_with($navUrl, 'mailto:') && !str_starts_with($navUrl, 'tel:')) {
                $navTargetPath = ltrim($navUrl, '/');
                $navIsActive = ($navTargetPath === '' ? $path === '' : $navTargetPath === $path);
            }
            ?>
            <a href="<?= e(nav_menu_url($navUrl)) ?>" class="block px-3 py-2 rounded-lg flex items-center gap-2 <?= $navIsActive ? 'bg-stone-100 text-amber-600 font-semibold' : 'hover:bg-stone-50' ?>"<?= !empty($navItem['target']) ? ' target="_blank" rel="noopener"' : '' ?>>
                <?php if (!empty($navItem['icon']) && nav_icon_valid($navItem['icon'])): ?><span class="material-symbols-outlined text-[16px]"><?= e($navItem['icon']) ?></span><?php endif; ?>
                <?= e($navLabel) ?>
            </a>
            <?php endforeach; ?>
            <?php if ($currentUser): ?>
            <a href="<?= e(locale_url('/account')) ?>" class="block px-3 py-2 rounded-lg hover:bg-stone-50"><?= e(trans('nav_account')) ?></a>
            <?php if ((int)$currentUser['is_admin'] === 1): ?>
            <a href="<?= e(locale_url('/mf-dashboard')) ?>" class="block px-3 py-2 rounded-lg text-brand-700 font-semibold"><?= e(trans('nav_admin')) ?></a>
            <?php endif; ?>
            <a href="<?= e(locale_url('/logout')) ?>" class="block px-3 py-2 rounded-lg text-red-600 hover:bg-red-50"><?= e(trans('nav_logout')) ?></a>
            <?php else: ?>
            <a href="<?= e(locale_url('/login')) ?>" class="block px-3 py-2 rounded-lg hover:bg-stone-50"><?= e(trans('nav_login')) ?></a>
            <a href="<?= e(locale_url('/register')) ?>" class="block px-3 py-2 rounded-lg hover:bg-stone-50"><?= e(trans('nav_register')) ?></a>
            <?php endif; ?>
        </nav>
    </div>

    <!-- In-page alert dialog (from AJAX cart actions) -->
    <template x-teleport="body">
        <div>
            <div x-show="toast.show" x-cloak
                 class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/55 p-4"
                 @keydown.escape.window="toast.show = false" role="presentation">
                <section role="alertdialog" aria-modal="true" aria-live="assertive"
                         class="w-full max-w-md rounded-lg bg-white px-6 py-7 text-center shadow-2xl sm:px-8">
                    <div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-full border-[3px] text-3xl font-light"
                     :class="toast.type === 'success' ? 'border-[#002819] text-[#002819]' : 'border-red-300 text-red-500'"
                         x-text="toast.type === 'success' ? '✓' : '×'"></div>
                    <h2 class="mb-2 text-xl font-semibold text-slate-700"
                        x-text="toast.type === 'success' ? <?= e(json_encode($locale === 'bn' ? 'সফল!' : 'Success!')) ?> : <?= e(json_encode($locale === 'bn' ? 'দুঃখিত!' : 'Oops!')) ?>"></h2>
                    <p class="text-sm leading-6 text-slate-600" x-text="toast.message"></p>
                    <button type="button" @click="toast.show = false"
                        class="mt-6 min-w-20 rounded px-5 py-2 text-sm font-medium shadow-sm focus:outline-none focus:ring-2 focus:ring-offset-2"
                        style="background-color:#002819;color:#fff">
                        <?= $locale === 'bn' ? 'ঠিক আছে' : 'OK' ?>
                    </button>
                </section>
            </div>
        </div>
    </template>
</header>
</div>
<!-- END: MainHeader -->
