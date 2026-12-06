<?php
$cartItemCount = count($cart);
// The quantity boxes, line totals and the summary below are re-drawn by
// Alpine from raw JS numbers, so they would print Latin digits (and "$")
// in the Bengali store. These helpers mirror format_number()/format_price().
$isBn = app_locale() === 'bn';
$bnDigitsJs = json_encode('০১২৩৪৫৬৭৮৯', JSON_UNESCAPED_UNICODE);
?>
<section class="max-w-7xl mx-auto px-4 py-8">
    <nav class="text-xs text-stone-400 mb-6">
        <a href="<?= e(locale_url('/')) ?>" class="hover:text-brand-700"><?= e(trans('nav_home')) ?></a>
        <span> / </span>
        <span class="text-stone-600"><?= e(trans('nav_cart')) ?></span>
    </nav>

    <h1 class="text-2xl sm:text-3xl font-extrabold text-brand-800 mb-6"><?= e(trans('cart')) ?> <span class="text-base font-semibold text-stone-400">(<?= e(format_number($cartItemCount)) ?> <?= $cartItemCount === 1 ? e(trans('item')) : e(trans('items')) ?>)</span></h1>

    <?php if (empty($cart)): ?>
    <div class="text-center py-20 bg-card rounded-3xl border border-honey-600/15">
        <p class="text-7xl mb-4">🛒</p>
        <h2 class="text-xl font-bold text-brand-800"><?= e(trans('cart_empty')) ?></h2>
        <p class="text-sm text-stone-500 mt-1"><?= e(trans('cart_empty_hint')) ?></p>
        <a href="<?= e(locale_url('/products')) ?>" class="inline-block mt-6 rounded-xl bg-brand-600 text-white px-8 py-3 text-sm font-bold hover:bg-brand-700"><?= e(trans('start_shopping')) ?></a>
    </div>
    <?php else: ?>

    <div class="lg:grid lg:grid-cols-[1fr,360px] gap-8" x-data="cartSummary(<?= $isBn ? 'true' : 'false' ?>)">
        <!-- Items -->
        <form method="post" action="<?= e(locale_url('/cart/update')) ?>" class="space-y-3">
            <?= csrf_field() ?>
            <?php foreach ($cart as $cartKey => $item): ?>
            <?php $itemTotal = (float)$item['current_price'] * (int)$item['quantity']; ?>
            <div class="bg-card rounded-2xl border border-honey-600/15 p-3 sm:p-4 flex gap-4 items-center" x-data="{ qty: <?= (int)$item['quantity'] ?>, price: <?= (float)$item['current_price'] ?>, stock: <?= (int)$item['stock'] ?> }"
                 x-init="watchItem">
                <a href="<?= e(locale_url('/products/' . $item['slug'])) ?>" class="w-20 h-20 sm:w-24 sm:h-24 rounded-xl overflow-hidden bg-honey-100/40 shrink-0">
                    <img src="<?= e(image_url($item['image'] ?? '', $item['name'] ?? '', 200)) ?>" alt="<?= e($item['name']) ?>" class="w-full h-full object-cover">
                </a>

                <div class="flex-1 min-w-0">
                    <a href="<?= e(locale_url('/products/' . $item['slug'])) ?>" class="font-semibold text-brand-800 text-sm sm:text-base line-clamp-1 hover:text-brand-700"><?= e($item['name']) ?></a>
                    <?php if (!empty($item['variant_label'])): ?>
                    <p class="text-xs font-semibold text-brand-700 mt-0.5"><?= e($item['variant_label']) ?></p>
                    <?php endif; ?>
                    <p class="text-xs text-stone-500 mt-0.5"><?= e(format_price((float)$item['current_price'])) ?> <?= e(trans('unit_price')) ?></p>
                    <?php if ($item['sale_price'] !== null): ?>
                    <p class="text-xs text-stone-400 line-through"><?= e(format_price((float)$item['unit_price'])) ?></p>
                    <?php endif; ?>

                    <div class="mt-2 flex items-center gap-2 flex-wrap">
                        <div class="flex items-center rounded-lg border border-honey-600/15">
                            <button type="button" @click="qty = Math.max(1, qty - 1); $el.closest('form').watchLines()" class="px-3 py-1.5 font-bold text-stone-500 hover:text-brand-700">−</button>
                            <!-- Bengali store: a number input always paints Latin
                                 digits, so its own text is made transparent and
                                 the Bengali count below is what the customer sees.
                                 Without this both digits showed ("1১"). -->
                            <input type="number" name="quantity[<?= e((string)$cartKey) ?>]" :value="qty" min="1" :max="stock"
                                   class="w-12 text-center text-sm font-bold focus:outline-none bg-transparent <?= $isBn ? 'text-transparent caret-transparent' : '' ?>" readonly>
                            <?php if ($isBn): ?>
                            <span aria-hidden="true"
                                  class="pointer-events-none -ml-12 w-12 text-center text-sm font-bold"
                                  x-text="qtyLabel(qty)"><?= e(format_number((int)$item['quantity'])) ?></span>
                            <?php endif; ?>
                            <button type="button" @click="qty = Math.min(stock, qty + 1); $el.closest('form').watchLines()" class="px-3 py-1.5 font-bold text-stone-500 hover:text-brand-700">+</button>
                        </div>

                        <div class="ml-auto flex items-center gap-3">
                            <span class="font-extrabold text-brand-700" x-text="money(price * qty)">
                                <?= e(format_price($itemTotal)) ?>
                            </span>
                            <button type="submit" formaction="<?= e(locale_url('/cart/remove')) ?>" name="key" value="<?= e((string)$cartKey) ?>"
                                    class="inline-flex items-center gap-1 text-stone-400 hover:text-red-600 text-xs font-medium">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                <?= e(trans('remove')) ?>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>

            <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
                <button type="submit" class="rounded-xl border border-stone-300 px-5 py-2.5 text-sm font-semibold text-stone-600 hover:border-brand-600 hover:text-brand-700"><?= e(trans('update_cart')) ?></button>
                <a href="<?= e(locale_url('/products')) ?>" class="text-sm font-semibold text-brand-700 hover:underline"><?= e(trans('continue_shopping')) ?> →</a>
            </div>
        </form>

        <!-- Summary -->
        <aside class="bg-card rounded-2xl border border-honey-600/15 p-5 h-fit lg:sticky lg:top-24">
            <h2 class="font-bold text-lg mb-4"><?= e(trans('order_summary')) ?></h2>

            <?php if (coupon_active()): $couponCfg = coupon_config(); ?>
            <form method="post" action="<?= e(locale_url('/cart/coupon')) ?>" class="mb-4">
                <?= csrf_field() ?>
                <label class="text-xs font-semibold text-stone-500"><?= e(trans('coupon')) ?></label>
                <div class="flex gap-2 mt-1">
                    <input type="text" name="code" placeholder="<?= e($couponCfg['code']) ?>"
                           class="flex-1 min-w-0 rounded-xl border border-honey-600/15 px-3 py-2 text-sm uppercase focus:ring-2 focus:ring-brand-500 focus:outline-none">
                    <button type="submit" class="rounded-xl bg-brand-700 hover:bg-brand-800 text-white px-4 py-2 text-sm font-semibold"><?= e(trans('apply')) ?></button>
                </div>
                <?php $promoHint = coupon_hint_text(); ?>
                <?php if ($promoHint !== ''): ?>
                <p class="text-[11px] text-stone-400 mt-1"><?= e($promoHint) ?></p>
                <?php endif; ?>
            </form>
            <?php endif; ?>

            <div class="space-y-2 text-sm border-t border-honey-600/15 pt-4">
                <div class="flex justify-between">
                    <span class="text-stone-500"><?= e(trans('subtotal')) ?></span>
                     <span class="font-semibold" x-text="money(subtotal)"><?= e(format_price($subtotal)) ?></span>
                </div>
                <div class="flex justify-between" x-show="discount > 0">
                    <span class="text-green-600"><?= e(trans('discount')) ?></span>
                     <span class="font-semibold text-green-600" x-text="'-' + money(discount)"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-stone-500"><?= e(trans('shipping')) ?></span>
                     <span class="font-semibold" x-show="shipping > 0" x-text="money(shipping)"><?= e(format_price($shipping)) ?></span>
                    <span class="font-semibold text-green-600" x-show="shipping === 0"><?= e(trans('shipping_free')) ?></span>
                </div>
                <div class="flex justify-between border-t border-honey-600/15 pt-3 text-base">
                    <span class="font-bold text-brand-800"><?= e(trans('grand_total')) ?></span>
                     <span class="font-extrabold text-brand-700" x-text="money(grandTotal)"><?= e(format_price($total)) ?></span>
                </div>
            </div>

            <a href="<?= e(locale_url('/checkout')) ?>" class="mt-5 block w-full rounded-xl bg-brand-600 hover:bg-brand-700 text-white text-center font-bold px-6 py-3.5 text-sm transition shadow-lg shadow-brand-600/20">
                <?= e(trans('proceed_checkout')) ?> →
            </a>
        </aside>
    </div>
    <?php endif; ?>
</section>

 <script>
     const CART_BN_DIGITS = <?= $bnDigitsJs ?>;
     // Everything below is re-rendered by Alpine from live numbers, so keep the
     // same output the server produces: Bengali digits + "টাকা" in the Bengali
     // store, "৳" + 2 decimals in English (format_number() / format_price()).
     function cartNum(n) {
         const s = String(Math.round(Number(n) * 100) / 100);
         return <?= $isBn ? 'true' : 'false' ?>
             ? s.replace(/[0-9]/g, (d) => CART_BN_DIGITS.charAt(Number(d)))
             : s;
     }
     function cartMoney(n) {
         return <?= $isBn ? 'true' : 'false' ?>
             ? cartNum(n) + ' টাকা'
             : '৳' + Number(n).toFixed(2);
     }

     function cartSummary(isBn) {
         return {
             subtotal: <?= (float)$subtotal ?>,
             discount: <?= (float)$discount ?>,
             shipping: <?= (float)$shipping ?>,
             get grandTotal() {
                 return this.subtotal - this.discount + this.shipping;
             },
             qtyLabel: cartNum,
             money: cartMoney,
             watchLines() {
                 // Re-compute subtotal from the visible quantity inputs.
                 const form = document.querySelector('form[action*="cart/update"]');
                 if (!form) return;
                 let total = 0;
                 form.querySelectorAll('[name^="quantity["]').forEach(input => {
                     const lineBlock = input.closest('[x-data]');
                     const priceMatch = (lineBlock.getAttribute('x-data') || '').match(/price:\s*([\d.]+)/);
                     const price = priceMatch ? (parseFloat(priceMatch[1]) || 0) : 0;
                     total += price * parseInt(input.value || '0', 10);
                 });
                 this.subtotal = total;
             },
             init() {
                 this.watchLines();
             }
         };
     }
 </script>