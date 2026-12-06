<?php
$pixelCurrency = app_locale() === 'bn' ? 'BDT' : 'USD';
$pixelEventEnabled = facebook_pixel_enabled() && facebook_pixel_event_enabled('purchase');
?>
<section class="max-w-2xl mx-auto px-4 py-16 text-center">
    <div class="bg-card rounded-3xl border border-honey-600/15 p-8 sm:p-12 shadow-sm">
        <div class="mx-auto w-20 h-20 rounded-full bg-honey-100 flex items-center justify-center text-5xl">✅</div>
        <h1 class="mt-6 text-2xl sm:text-3xl font-extrabold text-brand-800"><?= e(trans('order_success')) ?></h1>
        <p class="mt-3 text-sm text-stone-500"><?= e(trans('order_success_msg')) ?></p>

        <div class="mt-6 rounded-2xl bg-cream border border-honey-600/15 p-4">
            <p class="text-xs text-stone-500 font-semibold uppercase tracking-wide"><?= e(trans('order_number')) ?></p>
            <p class="text-xl font-extrabold text-brand-700 mt-1 tracking-wide"><?= e($order['order_number']) ?></p>
            <p class="text-xs text-stone-400 mt-2"><?= e(trans('payment_method_lbl')) ?>: <span class="font-semibold text-stone-700"><?= e(payment_method_label($order['payment_method'])) ?></span>
            <?php if (!empty($order['transaction_id'])): ?>
                <span class="inline-block ml-2 px-2 py-0.5 text-[11px] font-mono font-medium rounded-md bg-honey-100/60 text-honey-700">TrxID: <?= e($order['transaction_id']) ?></span>
            <?php endif; ?>
            </p>
         </div>

         <?php if (!empty($order['items'])): ?>
         <div class="mt-4 rounded-2xl bg-cream border border-honey-600/15 p-4 text-left">
             <h3 class="text-sm font-bold text-stone-800 mb-3"><?= e(trans('order_items')) ?></h3>
             <div class="space-y-2">
                 <?php foreach ($order['items'] as $item): ?>
                 <div class="flex justify-between gap-3 text-sm pb-2 border-b border-honey-600/10 last:border-b-0 last:pb-0">
                     <div class="flex-1">
                         <div class="font-medium text-stone-800"><?= e(app_locale() === 'bn' && !empty($item['product_name_bn']) ? $item['product_name_bn'] : $item['product_name']) ?></div>
                         <?php if (app_locale() === 'bn' && !empty($item['product_name_bn']) && !empty($item['product_name']) && $item['product_name'] !== $item['product_name_bn']): ?>
                         <div class="text-xs text-stone-500"><?= e($item['product_name']) ?></div>
                         <?php endif; ?>
                         <div class="text-xs text-stone-500 mt-1"><?= e(trans('quantity')) ?>: <?= e(format_number((int)$item['quantity'])) ?></div>
                     </div>
                     <div class="text-right whitespace-nowrap">
                         <div class="text-xs text-stone-500"><?= e(format_price((float)$item['price'])) ?></div>
                         <div class="font-semibold text-stone-800"><?= e(format_price((float)$item['total'])) ?></div>
                     </div>
                 </div>
                 <?php endforeach; ?>
             </div>
         </div>
         <?php endif; ?>
 
         <div class="mt-4 rounded-2xl bg-cream border border-honey-600/15 p-4 text-left space-y-2">
             <h3 class="text-sm font-bold text-stone-800 mb-2"><?= e(trans('order_summary')) ?></h3>
            <div class="flex justify-between text-sm"><span class="text-stone-500"><?= e(trans('subtotal')) ?></span><span><?= e(format_price((float)$order['subtotal'])) ?></span></div>
            <div class="flex justify-between text-sm"><span class="text-stone-500"><?= e(trans('shipping')) ?></span><span><?= (float)$order['shipping'] > 0 ? e(format_price((float)$order['shipping'])) : e(trans('shipping_free')) ?></span></div>
            <div class="flex justify-between text-sm font-bold border-t border-honey-600/15 pt-2"><span><?= e(trans('grand_total')) ?></span><span class="text-brand-700"><?= e(format_price((float)$order['total'])) ?></span></div>
        </div>

        <div class="mt-8 flex flex-col sm:flex-row gap-3 justify-center">
            <a href="<?= e(locale_url('/products')) ?>" class="rounded-xl bg-brand-600 hover:bg-brand-700 text-white px-6 py-3 text-sm font-bold"><?= e(trans('continue_shopping2')) ?></a>
            <?php if (current_user()): ?>
            <a href="<?= e(locale_url('/account')) ?>" class="rounded-xl border border-honey-600/30 px-6 py-3 text-sm font-bold text-brand-800 hover:border-brand-600"><?= e(trans('nav_orders')) ?></a>
            <?php endif; ?>
        </div>

        <?php if (!empty($accountCreated)): ?>
        <!-- An account was created for this order. The sign-in details are
             sent by e-mail only - never shown on the page. -->
        <div class="mt-6 rounded-2xl bg-green-50 border border-green-200 p-5 text-left">
            <h3 class="text-sm font-bold text-green-900 mb-1"><?= e(trans('account_created_title')) ?></h3>
            <p class="text-xs text-green-800 leading-relaxed"><?= e(trans('account_created_body')) ?></p>
        </div>
        <?php endif; ?>
    </div>
</section>

<?php if ($pixelEventEnabled): ?>
<script>
(function () {
    if (typeof fbq !== 'function') return;
    const items = [];
    <?php foreach (($order['items'] ?? []) as $item): ?>
    items.push({
        id: '<?= e($item['product_id']) ?>',
        name: '<?= e($item['product_name']) ?>',
        quantity: <?= (int)$item['quantity'] ?>,
        price: <?= (float)$item['price'] ?>,
    });
    <?php endforeach; ?>
    fbq('track', 'Purchase', {
        event_id: '<?= e($order['order_number']) ?>',
        currency: '<?= e($pixelCurrency) ?>',
        value: <?= (float)$order['total'] ?>,
        content_type: 'product',
        contents: items,
        order_id: '<?= e($order['order_number']) ?>',
    });
})();
</script>
<?php endif; ?>