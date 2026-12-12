<?php
$statusColors = [
    'pending' => 'bg-amber-100 text-amber-700',
    'processing' => 'bg-sky-100 text-sky-700',
    'shipped' => 'bg-indigo-100 text-indigo-700',
    'delivered' => 'bg-green-100 text-green-700',
    'cancelled' => 'bg-red-100 text-red-700',
];
$statusLabels = [
    'pending' => trans('status_pending'),
    'processing' => trans('status_processing'),
    'shipped' => trans('status_shipped'),
    'delivered' => trans('status_delivered'),
    'cancelled' => trans('status_cancelled'),
];
$paymentLabels = [
    'cod'   => trans('payment_cod'),
    'bkash' => trans('payment_bkash'),
];
$statuses = ['pending', 'processing', 'shipped', 'delivered', 'cancelled'];
?>
<div class="max-w-4xl">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
        <div>
            <a href="<?= e(locale_url('/mf-dashboard/orders')) ?>" class="text-sm font-semibold text-brand-700 hover:underline">← <?= e(trans('admin_back')) ?></a>
            <h1 class="mt-1 text-2xl font-extrabold text-stone-900"><?= e(trans('order_details')) ?> <span class="text-brand-700">#<?= e($order['order_number']) ?></span></h1>
            <p class="text-sm text-stone-500 mt-1"><?= e(format_date($order['created_at'])) ?></p>
        </div>
        <span class="inline-block rounded-full px-3 py-1.5 text-xs font-bold <?= $statusColors[$order['status']] ?? 'bg-stone-100 text-stone-600' ?>"><?= e($statusLabels[$order['status']] ?? $order['status']) ?></span>
        <a href="<?= e(locale_url('/mf-dashboard/orders/' . $order['id'] . '/invoice')) ?>" target="_blank" class="inline-block rounded-lg bg-brand-600 hover:bg-brand-700 text-white px-4 py-2 text-sm font-bold"><?= e(trans('invoice') ?? 'Invoice') ?></a>
    </div>

    <div class="grid md:grid-cols-3 gap-4 mb-6">
        <div class="bg-card rounded-2xl border border-honey-600/15 p-5 col-span-2">
            <h2 class="font-bold text-sm mb-3 text-stone-900"><?= e(trans('shipping_address')) ?></h2>
            <p class="text-sm font-semibold"><?= e(customer_display_name($order['shipping_name'], $order['shipping_email'] ?? null)) ?></p>
            <p class="text-sm text-stone-500"><?= e($order['shipping_address']) ?></p>
            <p class="text-sm text-stone-500"><?= e($order['shipping_city']) ?><?= $order['shipping_postal'] ? ', ' . e($order['shipping_postal']) : '' ?></p>
            <p class="text-sm text-stone-500">📞 <?= e($order['shipping_phone']) ?></p>
            <p class="text-sm text-stone-500">✉️ <?= e($order['shipping_email']) ?></p>
            <?php if ($order['notes']): ?>
            <p class="text-sm text-stone-500 mt-2 border-t border-stone-100 pt-2"><span class="font-semibold text-stone-700"><?= e(trans('notes')) ?>:</span> <?= e($order['notes']) ?></p>
            <?php endif; ?>
            <div class="mt-3 pt-3 border-t border-stone-100 flex flex-wrap items-center justify-between gap-2 text-xs">
                <div>
                    <span class="text-stone-500"><?= e(trans('payment_method')) ?>:</span>
                    <span class="font-bold text-stone-800 ml-1"><?= e(payment_method_label($order['payment_method'])) ?></span>
                </div>
                <?php if (!empty($order['transaction_id'])): ?>
                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-stone-100 border border-stone-200">
                    <span class="text-stone-500 font-semibold"><?= e(trans('payment_trx_id')) ?>:</span>
                    <span class="font-mono font-bold text-brand-700"><?= e($order['transaction_id']) ?></span>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <div class="bg-card rounded-2xl border border-honey-600/15 p-5">
            <h2 class="font-bold text-sm mb-3 text-stone-900"><?= e(trans('admin_update_status')) ?></h2>
            <?php $statusLocked = ($order['status'] ?? '') === 'delivered'; ?>
            <form method="post" action="<?= e(locale_url('/mf-dashboard/orders/' . $order['id'] . '/status')) ?>">
                <?= csrf_field() ?>
                <select name="status" <?= $statusLocked ? 'disabled' : '' ?> class="w-full rounded-xl border border-stone-200 px-3 py-2.5 text-sm bg-white focus:ring-2 focus:ring-brand-500 focus:outline-none disabled:bg-stone-100 disabled:text-stone-500 disabled:cursor-not-allowed">
                    <?php foreach ($statuses as $value): ?>
                    <option value="<?= $value ?>" <?= $order['status'] === $value ? 'selected' : '' ?>><?= e($statusLabels[$value]) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" <?= $statusLocked ? 'disabled' : '' ?> class="mt-3 w-full rounded-xl bg-brand-600 hover:bg-brand-700 text-white px-4 py-2.5 text-sm font-bold disabled:bg-stone-300 disabled:text-stone-500 disabled:cursor-not-allowed disabled:hover:bg-stone-300"><?= e(trans('admin_save')) ?></button>
                <?php if ($statusLocked): ?>
                <p class="mt-2 text-[11px] leading-relaxed text-stone-500"><?= e(trans('admin_status_delivered_locked')) ?></p>
                <?php endif; ?>
                <?php
                $sfAutoCfg = steadfast_settings();
                $sfReady   = steadfast_configured();
                $sfBooked  = !empty($order['steadfast_consignment_id']);
                ?>
                <?php if ($sfReady && $order['status'] !== 'cancelled'): ?>
                <label class="mt-3 flex items-start gap-2 rounded-xl border border-brand-600/30 bg-brand-50/60 px-3 py-2.5 cursor-pointer">
                    <input type="checkbox" name="send_steadfast" value="1" <?= $sfAutoCfg['auto_submit'] ? 'checked' : '' ?> class="mt-0.5 w-4 h-4 rounded text-brand-600 focus:ring-brand-500">
                    <span class="text-xs leading-relaxed text-stone-700">
                        <span class="block font-bold text-stone-900"><?= e(trans('admin_steadfast_send_with_status')) ?></span>
                        <?= e(trans('admin_steadfast_send_with_status_hint')) ?>
                    </span>
                </label>
                <?php elseif (!$sfReady): ?>
                <p class="mt-2 text-[11px] leading-relaxed text-stone-400"><?= e(trans('admin_steadfast_not_configured')) ?></p>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <div class="bg-card rounded-2xl border border-honey-600/15 overflow-hidden mb-6">
        <div class="px-5 py-4 border-b border-stone-100 flex items-center gap-3">
            <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-brand-50 text-brand-600">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z"/>
                </svg>
            </span>
            <div>
                <h2 class="font-bold text-stone-900"><?= e(trans('shipping_address')) ?></h2>
                <p class="text-xs text-stone-500 mt-0.5">Edit the delivery details for this order.</p>
            </div>
        </div>
        <form method="post" action="<?= e(locale_url('/mf-dashboard/orders/' . $order['id'] . '/shipping')) ?>" class="p-5 space-y-4">
            <?= csrf_field() ?>
            <div class="grid sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-stone-700 mb-1"><?= e(trans('name')) ?></label>
                    <input type="text" name="shipping_name" value="<?= e((string)($order['shipping_name'] ?? '')) ?>" required class="w-full rounded-lg border border-stone-200 px-3 py-2 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-stone-700 mb-1"><?= e(trans('email')) ?></label>
                    <input type="email" name="shipping_email" value="<?= e((string)($order['shipping_email'] ?? '')) ?>" class="w-full rounded-lg border border-stone-200 px-3 py-2 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-stone-700 mb-1"><?= e(trans('phone')) ?></label>
                    <input type="text" name="shipping_phone" value="<?= e((string)($order['shipping_phone'] ?? '')) ?>" required class="w-full rounded-lg border border-stone-200 px-3 py-2 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-stone-700 mb-1"><?= e(trans('city')) ?></label>
                    <input type="text" name="shipping_city" value="<?= e((string)($order['shipping_city'] ?? '')) ?>" class="w-full rounded-lg border border-stone-200 px-3 py-2 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
                </div>
            </div>
            <div>
                <label class="block text-xs font-semibold text-stone-700 mb-1"><?= e(trans('shipping_address')) ?></label>
                <textarea name="shipping_address" rows="2" required class="w-full rounded-lg border border-stone-200 px-3 py-2 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none"><?= e((string)($order['shipping_address'] ?? '')) ?></textarea>
            </div>
            <div>
                <label class="block text-xs font-semibold text-stone-700 mb-1"><?= e(trans('postal_code')) ?></label>
                <input type="text" name="shipping_postal" value="<?= e((string)($order['shipping_postal'] ?? '')) ?>" class="w-full rounded-lg border border-stone-200 px-3 py-2 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
            </div>
            <button type="submit" class="w-full rounded-xl bg-brand-600 hover:bg-brand-700 text-white px-4 py-2.5 text-sm font-bold">Save shipping address</button>
        </form>
    </div>

    <?php
    $sfSent  = !empty($order['steadfast_consignment_id']);
    $sfReady = $steadfastReady ?? steadfast_configured();
    $sfCod   = strtolower((string)$order['payment_method']) === 'cod' ? (float)$order['total'] : 0;
    ?>
    <div class="bg-card rounded-2xl border border-honey-600/15 overflow-hidden mb-6">
        <div class="px-5 py-4 border-b border-stone-100 flex items-center gap-3">
            <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-brand-50 text-brand-600">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 17a2 2 0 11-4 0 2 2 0 014 0zm10 0a2 2 0 11-4 0 2 2 0 014 0zM13 16V6a1 1 0 00-1-1H4v11h2m7 0h3m0 0V8h4l3 4v4h-2"/>
                </svg>
            </span>
            <div>
                <h2 class="font-bold text-stone-900"><?= e(trans('admin_steadfast_title')) ?></h2>
                <p class="text-xs text-stone-500 mt-0.5"><?= e(trans('admin_steadfast_desc')) ?></p>
            </div>
        </div>
        <div class="p-5 text-sm">
            <?php if ($sfSent): ?>
            <dl class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                <div>
                    <dt class="text-xs text-stone-500"><?= e(trans('admin_steadfast_consignment')) ?></dt>
                    <dd class="font-mono font-bold text-stone-800"><?= e((string)$order['steadfast_consignment_id']) ?></dd>
                </div>
                <div>
                    <dt class="text-xs text-stone-500"><?= e(trans('admin_steadfast_tracking')) ?></dt>
                    <dd class="font-mono font-bold text-brand-700"><?= e((string)($order['steadfast_tracking_code'] ?? '')) ?></dd>
                </div>
                <div>
                    <dt class="text-xs text-stone-500"><?= e(trans('admin_steadfast_status')) ?></dt>
                    <dd class="font-semibold text-stone-800"><?= e(steadfast_status_label((string)($order['steadfast_status'] ?? ''))) ?></dd>
                </div>
                <div>
                    <dt class="text-xs text-stone-500"><?= e(trans('admin_steadfast_sent_at')) ?></dt>
                    <dd class="text-stone-700"><?= e(!empty($order['steadfast_sent_at']) ? format_date($order['steadfast_sent_at']) : '') ?></dd>
                </div>
            </dl>
            <form method="post" action="<?= e(locale_url('/mf-dashboard/orders/' . $order['id'] . '/steadfast-sync')) ?>" class="mt-4">
                <?= csrf_field() ?>
                <button type="submit" class="rounded-xl border border-brand-600 text-brand-700 hover:bg-brand-50 px-4 py-2 text-sm font-bold transition">
                    <?= e(trans('admin_steadfast_sync')) ?>
                </button>
            </form>
            <?php elseif (!$sfReady): ?>
            <p class="text-stone-600"><?= e(trans('admin_steadfast_not_configured')) ?></p>
            <a href="<?= e(locale_url('/mf-dashboard/settings')) ?>" class="mt-2 inline-block text-sm font-bold text-brand-700 hover:underline"><?= e(trans('admin_steadfast_open_settings')) ?> →</a>
            <?php elseif ($order['status'] === 'pending'): ?>
            <p class="text-stone-600"><?= e(trans('admin_steadfast_confirm_first')) ?></p>
            <?php elseif ($order['status'] === 'cancelled'): ?>
            <p class="text-stone-600"><?= e(trans('admin_steadfast_cancelled')) ?></p>
            <?php else: ?>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-stone-600"><?= e(trans('admin_steadfast_send_hint')) ?> <span class="font-bold text-stone-900"><?= e(format_price($sfCod)) ?></span></p>
                <form method="post" action="<?= e(locale_url('/mf-dashboard/orders/' . $order['id'] . '/steadfast')) ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="rounded-xl bg-brand-600 hover:bg-brand-700 text-white px-5 py-2.5 text-sm font-bold transition">
                        <?= e(trans('admin_steadfast_send')) ?>
                    </button>
                </form>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="bg-card rounded-2xl border border-honey-600/15 overflow-x-auto mb-6">
        <table class="w-full text-sm admin-table">
            <thead>
                <tr class="text-left text-xs text-stone-500 border-b border-stone-100 uppercase">
                    <th class="px-4 py-3 font-semibold"><?= e(trans('order_items')) ?></th>
                    <th class="px-4 py-3 font-semibold text-right"><?= e(trans('unit_price')) ?></th>
                    <th class="px-4 py-3 font-semibold text-center"><?= e(trans('quantity')) ?></th>
                    <th class="px-4 py-3 font-semibold text-right"><?= e(trans('total')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($order['items'] as $item): ?>
                <tr class="border-b border-stone-50 last:border-0">
                    <td class="px-4 py-3">
                        <p class="font-semibold text-stone-800"><?= e($item['name_primary'] ?? $item['product_name']) ?></p>
                        <?php if (($item['name_secondary'] ?? '') !== ''): ?>
                        <p class="text-[11px] text-stone-400"><?= e($item['name_secondary']) ?></p>
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-3 text-right text-stone-500"><?= e(format_price((float)$item['price'])) ?></td>
                    <td class="px-4 py-3 text-center"><?= e(format_number((int)$item['quantity'])) ?></td>
                    <td class="px-4 py-3 text-right font-semibold"><?= e(format_price((float)$item['total'])) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if (!empty($priceEditor)): ?>
    <div class="bg-card rounded-2xl border border-honey-600/15 overflow-hidden mb-6">
        <div class="px-5 py-4 border-b border-stone-100">
            <h2 class="font-bold text-stone-900">Edit order prices</h2>
            <p class="text-xs text-stone-500 mt-0.5">Only available to your account.</p>
        </div>
        <form method="post" action="<?= e(locale_url('/mf-dashboard/orders/' . $order['id'] . '/price')) ?>" class="p-5 space-y-4">
            <?= csrf_field() ?>
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-xs text-stone-500 border-b border-stone-100 uppercase">
                        <th class="pb-2 font-semibold"><?= e(trans('order_items')) ?></th>
                        <th class="pb-2 font-semibold text-right">Price</th>
                        <th class="pb-2 font-semibold text-center">Qty</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($order['items'] as $item): ?>
                    <tr class="border-b border-stone-50 last:border-0">
                        <td class="py-2 pr-2">
                            <input type="hidden" name="item_id[]" value="<?= (int)$item['id'] ?>">
                            <span class="text-stone-800"><?= e($item['name_primary'] ?? $item['product_name']) ?></span>
                        </td>
                        <td class="py-2 px-2 text-right">
                            <input type="number" step="0.01" min="0" name="item_price[]" value="<?= e((string)$item['price']) ?>" class="w-24 rounded-lg border border-stone-200 px-2 py-1.5 text-sm text-right focus:ring-2 focus:ring-brand-500 focus:outline-none">
                        </td>
                        <td class="py-2 pl-2 text-center">
                            <input type="number" step="1" min="1" name="item_qty[]" value="<?= (int)$item['quantity'] ?>" class="w-16 rounded-lg border border-stone-200 px-2 py-1.5 text-sm text-center focus:ring-2 focus:ring-brand-500 focus:outline-none">
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <div class="grid grid-cols-2 gap-3 pt-2">
                <div>
                    <label class="block text-xs font-semibold text-stone-700 mb-1">Shipping</label>
                    <input type="number" step="0.01" min="0" name="shipping" value="<?= e((string)$order['shipping']) ?>" class="w-full rounded-lg border border-stone-200 px-3 py-2 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-stone-700 mb-1">Discount</label>
                    <input type="number" step="0.01" min="0" name="discount" value="<?= e((string)$order['discount']) ?>" class="w-full rounded-lg border border-stone-200 px-3 py-2 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
                </div>
            </div>
            <button type="submit" class="w-full rounded-xl bg-brand-600 hover:bg-brand-700 text-white px-4 py-2.5 text-sm font-bold">Save prices</button>
        </form>
    </div>
    <?php endif; ?>

    <div class="bg-card rounded-2xl border border-honey-600/15 p-5 max-w-sm ml-auto">
        <div class="space-y-1.5 text-sm">
            <div class="flex justify-between"><span class="text-stone-500"><?= e(trans('subtotal')) ?></span><span><?= e(format_price((float)$order['subtotal'])) ?></span></div>
            <?php if ((float)$order['discount'] > 0): ?>
            <div class="flex justify-between text-green-600"><span><?= e(trans('discount')) ?></span><span>-<?= e(format_price((float)$order['discount'])) ?></span></div>
            <?php endif; ?>
            <div class="flex justify-between"><span class="text-stone-500"><?= e(trans('shipping')) ?></span><span><?= (float)$order['shipping'] > 0 ? e(format_price((float)$order['shipping'])) : e(trans('shipping_free')) ?><?php if (($order['shipping_method_label'] ?? '') !== ''): ?> <span class="text-xs text-stone-400">(<?= e($order['shipping_method_label']) ?>)</span><?php endif; ?></span></div>
            <div class="flex justify-between font-bold border-t border-stone-100 pt-2 text-base"><span><?= e(trans('grand_total')) ?></span><span class="text-brand-700"><?= e(format_price((float)$order['total'])) ?></span></div>
        </div>
    </div>
</div>