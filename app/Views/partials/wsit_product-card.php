<?php
// A product can be sold in several sizes, each with its own price. The card
// therefore quotes the size that "Order now" actually adds — the same first
// size the cart would fall back to — and lets the customer switch size (and so
// the price) right on the card.
$sizes = empty($product['category_hide_price']) ? product_sizes((int)$product['id']) : [];
$defaultSize = $sizes[0] ?? null;
$productPriceInfo = price_display($product);
$priceInfo = $defaultSize !== null ? price_display($defaultSize) : $productPriceInfo;

$sizeOptions = [];
foreach ($sizes as $sizeRow) {
    $sizePrice = price_display($sizeRow);
    $sizeOptions[(string)(int)$sizeRow['id']] = [
        'label'        => variant_label($sizeRow),
        'priceText'    => format_price((float)$sizePrice['current']),
        'oldText'      => $sizePrice['sale'] !== null ? format_price((float)$sizePrice['price']) : '',
        'discountText' => $sizePrice['discount'] > 0 ? '-' . format_number((int)$sizePrice['discount']) . '%' : '',
        'current'      => (float)$sizePrice['current'],
    ];
}
$baseOption = [
    'label'        => '',
    'priceText'    => format_price((float)$productPriceInfo['current']),
    'oldText'      => $productPriceInfo['sale'] !== null ? format_price((float)$productPriceInfo['price']) : '',
    'discountText' => $productPriceInfo['discount'] > 0 ? '-' . format_number((int)$productPriceInfo['discount']) . '%' : '',
    'current'      => (float)$productPriceInfo['current'],
];

$name = $product['name'] ?? ($product['name_en'] ?? '');
$image = $product['image'] ?? '';
$imgUrl = image_url($image, $name);
$askUrl = ask_for_price_url($product);
?>
<div class="group flex flex-col bg-white rounded-2xl overflow-hidden border border-stone-200 hover:border-amber-400 hover:shadow-xl transition"
     x-data='cardBuy(<?= e(json_encode($sizeOptions, JSON_UNESCAPED_UNICODE)) ?>, <?= e(json_encode($baseOption, JSON_UNESCAPED_UNICODE)) ?>, <?= (int)($defaultSize['id'] ?? 0) ?>)'>
    <a href="<?= e(locale_url('/products/' . $product['slug'])) ?>" class="relative overflow-hidden bg-stone-100 h-52 sm:h-56 flex items-center justify-center p-4">
        <img src="<?= e($imgUrl) ?>" alt="<?= e($name) ?>" loading="lazy"
             class="max-h-full max-w-full object-contain group-hover:scale-105 transition duration-500">
        <?php if ((int)$product['stock'] > 0): ?>
        <span class="absolute bottom-3 right-3 bg-white/95 text-stone-900 text-[11px] font-semibold px-2.5 py-1 rounded-full shadow opacity-0 group-hover:opacity-100 transition pointer-events-none z-10">
            <?= e(trans('in_stock')) ?>: <?= e(format_number((int)$product['stock'])) ?>
        </span>
        <?php endif; ?>
        <span x-cloak x-show="sel.discountText" x-text="sel.discountText"
              class="absolute top-3 left-3 bg-amber-600 text-white text-[11px] font-semibold px-2.5 py-0.5 rounded-full z-10"></span>
        <?php if ((int)$product['stock'] <= 0): ?>
        <span class="absolute inset-0 bg-black/50 flex items-center justify-center text-white font-semibold text-sm uppercase tracking-wide"><?= e(trans('out_of_stock')) ?></span>
        <?php endif; ?>
    </a>
    <div class="p-5 flex-1 flex flex-col justify-between">
        <div>
            <a href="<?= e(locale_url('/categories/' . ($product['category_slug'] ?? ''))) ?>" class="text-[11px] font-medium text-amber-600 uppercase tracking-wide">
                <?= e($product['category_name'] ?? '') ?>
            </a>
            <a href="<?= e(locale_url('/products/' . $product['slug'])) ?>" class="mt-1 block text-base font-bold text-stone-900 leading-snug line-clamp-2 group-hover:text-brand-700 transition">
                <?= e($name) ?>
            </a>
            <?php if (!empty($product['category_hide_price'])): ?>
            <div class="mt-3 min-w-0">
                <span class="inline-flex items-center gap-1.5 rounded-lg bg-stone-100 text-stone-500 px-3 py-1.5 text-xs font-semibold">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <?= e(trans('price_on_request')) ?>
                </span>
            </div>
            <?php else: ?>
            <div class="mt-3 min-w-0">
                <div class="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                    <span class="text-base sm:text-lg font-bold text-stone-900" x-text="sel.priceText"><?= e(format_price((float)$priceInfo['current'])) ?></span>
                    <span class="text-xs sm:text-sm text-stone-400 line-through" x-cloak x-show="sel.oldText" x-text="sel.oldText"></span>
                </div>
                <p class="mt-0.5 text-[11px] font-medium text-stone-500" x-cloak x-show="sel.label" x-text="sel.label"><?= e($defaultSize !== null ? variant_label($defaultSize) : '') ?></p>
                <?php if (count($sizeOptions) > 1): ?>
                <select x-model.number="variant" aria-label="<?= e(trans('choose_size')) ?>"
                        class="mt-2 w-full rounded-lg border border-stone-200 bg-white px-2 py-1.5 text-xs font-semibold text-stone-700 focus:border-brand-600 focus:outline-none">
                    <?php foreach ($sizeOptions as $sizeId => $option): ?>
                    <option value="<?= (int)$sizeId ?>"><?= e($option['label'] !== '' ? $option['label'] . ' — ' . $option['priceText'] : $option['priceText']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php endif; ?>
                <div class="mt-1" x-cloak x-show="sel.discountText">
                    <span class="inline-flex text-[10px] sm:text-xs font-bold text-amber-900 bg-amber-100 px-2 py-0.5 rounded-md"><?= e(trans('discount_pill')) ?></span>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <?php if (empty($product['category_hide_price']) && (int)$product['stock'] > 0): ?>
        <button @click="flyToCart($event, '<?= e($imgUrl) ?>'); addToCart(<?= (int)$product['id'] ?>, 1, variant); trackAddToCart(<?= (int)$product['id'] ?>, 1, '<?= e($name) ?>', sel.current, '<?= e(app_locale() === 'bn' ? 'BDT' : 'USD') ?>')"
                title="<?= (int)$product['stock'] > 0 ? e(trans('in_stock')) . ': ' . e(format_number((int)$product['stock'])) : e(trans('out_of_stock')) ?>"
                class="mt-5 w-full py-2.5 px-2 sm:px-4 rounded-lg bg-brand-700 hover:bg-brand-800 text-xs sm:text-sm font-semibold transition flex items-center justify-center gap-1.5 sm:gap-2 whitespace-nowrap">
            <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
            <span class="text-white"><?= e(trans('land_order_now_short')) ?></span>
        </button>
        <?php elseif (empty($product['category_hide_price'])): ?>
        <span class="mt-5 block w-full py-2.5 px-4 rounded-lg bg-stone-100 text-stone-400 text-sm font-semibold text-center"><?= e(trans('out_of_stock')) ?></span>
        <a href="<?= e($askUrl) ?>"
           class="mt-2 w-full py-2.5 px-2 sm:px-4 rounded-lg border border-stone-300 bg-white hover:border-brand-600 hover:text-brand-700 text-stone-700 text-xs sm:text-sm font-semibold transition flex items-center justify-center gap-1.5 sm:gap-2 whitespace-nowrap">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/></svg>
            <span><?= e(trans('ask_for_price')) ?></span>
        </a>
        <?php else: ?>
        <a href="<?= e($askUrl) ?>"
           class="mt-5 w-full py-2.5 px-2 sm:px-4 rounded-lg bg-brand-700 hover:bg-brand-800 text-xs sm:text-sm font-semibold transition flex items-center justify-center gap-1.5 sm:gap-2 whitespace-nowrap">
            <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/></svg>
            <span class="text-white"><?= e(trans('ask_for_price')) ?></span>
        </a>
        <?php endif; ?>
    </div>
</div>
