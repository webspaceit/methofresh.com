<?php
$priceInfo = price_display($product);
$productName = $product['name'] ?? '';
$image = $product['image'] ?? '';
$imgUrl = image_url($image, $productName, 600);
$galleryImages = array_values(array_unique(array_merge([$image], $productImages ?? [])));
$galleryImages = array_values(array_filter($galleryImages, static fn($path) => is_string($path) && $path !== ''));
$galleryUrls = array_map(static fn($path) => image_url($path, $productName, 900), $galleryImages);
$inStock = (int)($product['stock'] ?? 0) > 0;
$productPrice = $priceInfo['current'];
$currency = app_locale() === 'bn' ? 'BDT' : 'USD';
$askUrl = ask_for_price_url($product);

// One price per size. A product with no sizes keeps the single price above.
$variantOptions = [];
$sizeOptions = [];
foreach (($variants ?? []) as $variantRow) {
    $variantPrice = price_display($variantRow);
    $option = [
        'id'        => (int)$variantRow['id'],
        'label'     => variant_label($variantRow),
        'priceText' => format_price((float)$variantPrice['current']),
        'oldText'   => $variantPrice['sale'] !== null ? format_price((float)$variantPrice['price']) : '',
        'saveText'  => $variantPrice['sale'] !== null
            ? format_price((float)$variantPrice['price'] - (float)$variantPrice['current'])
            : '',
        'discount'  => (int)$variantPrice['discount'],
        'current'   => (float)$variantPrice['current'],
    ];
    $variantOptions[] = $option;
    $sizeOptions[$option['id']] = $option;
}
$firstVariantId = (int)($variantOptions[0]['id'] ?? 0);
$baseOption = [
    'id'        => 0,
    'label'     => '',
    'priceText' => format_price((float)$priceInfo['current']),
    'oldText'   => $priceInfo['sale'] !== null ? format_price((float)$priceInfo['price']) : '',
    'saveText'  => $priceInfo['sale'] !== null
        ? format_price((float)$priceInfo['price'] - (float)$priceInfo['current'])
        : '',
    'discount'  => (int)$priceInfo['discount'],
    'current'   => (float)$priceInfo['current'],
];
$displayPrice = $variantOptions[0]['current'] ?? (float)$priceInfo['current'];
?>
<section class="max-w-7xl mx-auto px-4 py-8">
    <nav class="text-xs text-stone-400 mb-6">
        <a href="<?= e(locale_url('/')) ?>" class="hover:text-brand-700"><?= e(trans('nav_home')) ?></a>
        <span> / </span>
        <a href="<?= e(locale_url('/products')) ?>" class="hover:text-brand-700"><?= e(trans('nav_products')) ?></a>
        <span> / </span>
        <span class="text-stone-600"><?= e($product['name']) ?></span>
    </nav>

    <?php if (facebook_pixel_enabled() && facebook_pixel_event_enabled('view_content')): ?>
    <script>
    (function () {
        if (typeof fbq === 'function') {
            fbq('track', 'ViewContent', {
                content_ids: ['<?= e($product['id']) ?>'],
                content_name: '<?= e($productName) ?>',
                content_type: 'product',
                currency: '<?= e($currency) ?>',
                value: <?= (float)$displayPrice ?>
            });
        }
    })();
    </script>
    <?php endif; ?>

    <div class="grid md:grid-cols-2 gap-8 lg:gap-12">
        <!-- Image -->
        <div class="lg:sticky lg:top-24 self-start"
             x-data='productGallery(<?= e(json_encode($galleryUrls ?: [$imgUrl], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?>, <?= (int)($product['gallery_interval'] ?? 5) ?>, <?= e(json_encode(($product['gallery_effect'] ?? 'slide') === 'fade' ? 'fade' : 'slide')) ?>)'
             x-init="start()" @mouseenter="paused = true" @mouseleave="paused = false">
            <div class="relative rounded-3xl overflow-hidden bg-honey-100/40 border border-honey-600/15 aspect-square">
            <div class="absolute inset-0 overflow-hidden" x-show="effect === 'slide'">
                <div class="flex h-full transition-transform duration-500 ease-in-out" :style="'transform:translateX(-' + (index * 100) + '%)'">
                    <template x-for="(src, slideIndex) in images" :key="src">
                        <div class="h-full w-full shrink-0"><img :src="src" alt="<?= e($product['name']) ?>" class="h-full w-full object-cover"></div>
                    </template>
                </div>
            </div>
            <div class="absolute inset-0" x-show="effect === 'fade'">
                <template x-for="(src, slideIndex) in images" :key="src">
                    <img :src="src" alt="<?= e($product['name']) ?>" class="absolute inset-0 h-full w-full object-cover transition-opacity duration-500 ease-in-out" :class="index === slideIndex ? 'opacity-100' : 'opacity-0'">
                </template>
            </div>
            <?php if ($priceInfo['discount'] > 0): ?>
            <span class="absolute top-4 left-4 bg-red-600 text-white text-sm font-bold px-3 py-1.5 rounded-xl">-<?= e(format_number((int)$priceInfo['discount'])) ?>%</span>
            <?php endif; ?>
            <?php if (count($galleryUrls) > 1): ?>
            <button type="button" @click="previous()" aria-label="Previous product image" class="absolute left-3 top-1/2 -translate-y-1/2 z-10 focus:outline-none focus:ring-2 focus:ring-brand-500" style="width:48px;height:48px;display:flex;align-items:center;justify-content:center;background:#fff;border:2px solid #14532d;border-radius:9999px;color:#14532d;box-shadow:0 2px 8px rgba(0,0,0,.28);">
                <svg style="width:24px;height:24px;display:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6"/></svg>
            </button>
            <button type="button" @click="next()" aria-label="Next product image" class="absolute right-3 top-1/2 -translate-y-1/2 z-10 focus:outline-none focus:ring-2 focus:ring-brand-500" style="width:48px;height:48px;display:flex;align-items:center;justify-content:center;background:#fff;border:2px solid #14532d;border-radius:9999px;color:#14532d;box-shadow:0 2px 8px rgba(0,0,0,.28);">
                <svg style="width:24px;height:24px;display:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="m9 18 6-6-6-6"/></svg>
            </button>
            <div class="absolute bottom-4 left-1/2 z-10 -translate-x-1/2 rounded-full px-3 py-1.5 text-xs font-bold text-white" style="background:rgba(0,0,0,.72);box-shadow:0 2px 8px rgba(0,0,0,.28);" aria-live="polite">
                <span x-text="(index + 1) + ' / ' + images.length"><?= count($galleryUrls) ? '1 / ' . count($galleryUrls) : '1 / 1' ?></span>
            </div>
            <?php endif; ?>
            </div>
            <?php if (count($galleryUrls) > 1): ?>
            <div class="mt-3 flex gap-2 overflow-x-auto pb-1" aria-label="Product image thumbnails">
                <?php foreach ($galleryUrls as $thumbnailIndex => $galleryUrl): ?>
                <button type="button" @click="goTo(<?= (int)$thumbnailIndex ?>)" aria-label="Show product image <?= (int)$thumbnailIndex + 1 ?>" :aria-current="index === <?= (int)$thumbnailIndex ?> ? 'true' : null" class="shrink-0 overflow-hidden rounded-xl border-2 focus:outline-none focus:ring-2 focus:ring-brand-500" style="width:76px;height:76px" :class="index === <?= (int)$thumbnailIndex ?> ? 'border-brand-600' : 'border-honey-600/20 hover:border-brand-400'">
                    <img src="<?= e($galleryUrl) ?>" alt="" class="h-full w-full object-cover">
                </button>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>

        <!-- Info -->
        <div>
            <a href="<?= e(locale_url('/categories/' . $product['category_slug'])) ?>" class="inline-block text-xs font-bold text-brand-700 uppercase tracking-wider bg-brand-50 px-3 py-1 rounded-lg">
                <?= e($product['category_name']) ?>
            </a>
            <h1 class="mt-3 text-2xl sm:text-3xl font-extrabold text-brand-800"><?= e($product['name']) ?></h1>

            <div class="mt-3 flex items-center gap-2 text-sm text-stone-500">
                <span class="inline-flex items-center gap-1 rounded-full bg-green-50 text-green-700 px-3 py-1 text-xs font-semibold">
                    <?= $inStock ? e(trans('in_stock')) . ' (' . e(format_number((int)$product['stock'])) . ')' : e(trans('out_of_stock')) ?>
                </span>
                <?php if ((int)$product['stock'] > 0 && (int)$product['stock'] <= 5): ?>
                <span class="text-amber-600 font-medium"><?= e(str_replace(':count', format_number((int)$product['stock']), trans('low_stock'))) ?></span>
                <?php endif; ?>
                <?php if ((int)$product['sold'] > 0): ?>
                <span>• <?= e(trans('product_sold')) ?>: <?= e(format_number((int)$product['sold'])) ?></span>
                <?php endif; ?>
            </div>

            <?php if (!empty($product['category_hide_price'])): ?>
            <!-- The category is listed in the shop but its price is not live
                 yet. Instead of an order button, customers can ask for the
                 price by contacting us; the product name is pre-filled. -->
            <div class="mt-5 inline-flex items-center gap-2 rounded-xl bg-stone-100 text-stone-600 px-4 py-2.5 text-sm font-semibold">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <?= e(trans('price_on_request')) ?>
            </div>
            <div class="mt-6 flex flex-wrap items-center gap-3">
                <a href="<?= e($askUrl) ?>"
                   class="flex-1 sm:flex-none inline-flex items-center justify-center gap-2 rounded-xl bg-brand-600 hover:bg-brand-700 text-white font-bold px-8 py-3.5 text-sm transition shadow-lg shadow-brand-600/20">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/></svg>
                    <?= e(trans('ask_for_price')) ?>
                </a>
            </div>
            <p class="mt-3 text-sm text-stone-500"><?= e(trans('ask_for_price_desc')) ?></p>
            <?php else: ?>
            <!-- Price + size picker (each size has its own price) -->
            <div x-data='productBuy(<?= e(json_encode($sizeOptions, JSON_UNESCAPED_UNICODE) ?: '{}') ?>, <?= e(json_encode($baseOption, JSON_UNESCAPED_UNICODE)) ?>, <?= $firstVariantId ?>)'>
                <div class="mt-5 flex items-baseline gap-3">
                    <span class="text-3xl font-extrabold text-brand-700" x-text="sel.priceText"><?= e(format_price($displayPrice)) ?></span>
                    <span class="text-lg text-stone-400 line-through" x-show="sel.oldText" x-text="sel.oldText"></span>
                    <span class="text-sm font-bold text-red-600" x-show="sel.discount > 0"><?= e(trans('save')) ?> <span x-text="sel.saveText"></span></span>
                </div>

                <?php if ($variantOptions): ?>
                <div class="mt-5">
                    <p class="text-xs font-bold text-stone-500 uppercase tracking-wider"><?= e(trans('choose_quantity')) ?></p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <?php foreach ($variantOptions as $option): ?>
                        <button type="button" @click="variant = <?= (int)$option['id'] ?>"
                                :class="variant === <?= (int)$option['id'] ?> ? 'border-brand-600 bg-brand-50 text-brand-700' : 'border-stone-200 bg-white text-stone-600 hover:border-brand-300'"
                                class="rounded-xl border px-3.5 py-2 text-left transition">
                            <span class="block text-sm font-bold"><?= e($option['label']) ?></span>
                            <span class="block text-xs"><?= e($option['priceText']) ?></span>
                        </button>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

            <!-- Quantity + add to cart -->
            <div class="mt-6 flex flex-wrap items-center gap-3">
                <div class="flex items-center rounded-xl border border-honey-600/15 bg-cream">
                    <button @click="qty = Math.max(1, qty - 1)" class="px-4 py-3 text-lg font-bold text-stone-500 hover:text-brand-700">−</button>
                    <input type="number" x-model="qty" min="1" max="<?= (int)$product['stock'] ?>" readonly
                           class="w-14 text-center text-sm font-bold focus:outline-none bg-transparent">
                    <button @click="qty = Math.min(<?= (int)$product['stock'] ?>, qty + 1)" class="px-4 py-3 text-lg font-bold text-stone-500 hover:text-brand-700">+</button>
                </div>

                <?php if ($inStock): ?>
                <button @click="flyToCart($event, '<?= e($imgUrl) ?>'); addToCart(<?= (int)$product['id'] ?>, qty, variant); trackAddToCart(<?= (int)$product['id'] ?>, qty, '<?= e($productName) ?>', sel.current, '<?= e($currency) ?>')"
                        class="flex-1 sm:flex-none inline-flex items-center justify-center gap-2 rounded-xl bg-brand-600 hover:bg-brand-700 text-white font-bold px-8 py-3.5 text-sm transition shadow-lg shadow-brand-600/20">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                    <?= e(trans('add_to_cart')) ?>
                </button>
                <?php else: ?>
                <button disabled class="flex-1 sm:flex-none inline-flex items-center justify-center gap-2 rounded-xl bg-stone-300 text-stone-500 font-bold px-8 py-3.5 text-sm cursor-not-allowed">
                    <?= e(trans('out_of_stock')) ?>
                </button>
                <?php endif; ?>
            </div>
            </div><!-- /size picker -->
            <?php if (!$inStock): ?>
            <a href="<?= e($askUrl) ?>"
               class="mt-3 inline-flex items-center justify-center gap-2 rounded-xl border border-stone-300 bg-white hover:border-brand-600 hover:text-brand-700 text-stone-700 font-bold px-8 py-3.5 text-sm transition">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/></svg>
                <?= e(trans('ask_for_price')) ?>
            </a>
            <?php endif; ?>
            <?php endif; ?>

            <?php $promoHint = coupon_hint_text(); ?>
            <?php if ($promoHint !== ''): ?>
            <p class="mt-3 text-xs text-stone-400"><?= e($promoHint) ?></p>
            <?php endif; ?>

            <!-- Description -->
            <div class="mt-8 border-t border-honey-600/15 pt-6">
                <h2 class="text-lg font-bold text-brand-800 mb-2"><?= e(trans('description')) ?></h2>
                <p class="text-sm leading-relaxed text-stone-600 whitespace-pre-line"><?= e($product['description']) ?></p>
            </div>
        </div>
    </div>

    <?php if (!empty($related)): ?>
    <section class="mt-14">
        <div class="flex items-end justify-between mb-5">
            <h2 class="text-xl sm:text-2xl font-extrabold text-brand-800"><?= e(trans('related_products')) ?></h2>
            <a href="<?= e(locale_url('/categories/' . $product['category_slug'])) ?>" class="text-sm font-semibold text-brand-700 hover:underline"><?= e(trans('view_all')) ?> →</a>
        </div>
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-4">
            <?php foreach ($related as $product) include views_path('partials/wsit_product-card.php'); ?>
        </div>
    </section>
    <?php endif; ?>
</section>

<script>
    function productGallery(images, intervalSeconds, effect) {
        return {
            images: Array.isArray(images) && images.length ? images : [],
            index: 0,
            paused: false,
            intervalSeconds: [2, 3, 5, 8, 10].includes(Number(intervalSeconds)) ? Number(intervalSeconds) : 5,
            effect: effect === 'fade' ? 'fade' : 'slide',
            start() {
                if (this.images.length > 1) {
                    window.setInterval(() => {
                        if (!this.paused) this.next();
                    }, this.intervalSeconds * 1000);
                }
            },
            next() {
                this.index = (this.index + 1) % this.images.length;
            },
            previous() {
                this.index = (this.index - 1 + this.images.length) % this.images.length;
            },
            goTo(index) {
                this.index = index;
            },
        };
    }

    // Price and add-to-cart follow the selected size.
    function productBuy(options, base, initialId) {
        return {
            qty: 1,
            variant: initialId || 0,
            options: options || {},
            base: base,
            get sel() {
                return this.options[this.variant] || this.base;
            },
        };
    }
</script>
