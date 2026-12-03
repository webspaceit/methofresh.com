<?php foreach ($products as $product): ?>
<tr class="group border-b border-stone-50 last:border-0 hover:bg-stone-50">
    <td class="px-4 py-3">
        <img src="<?= e(image_url($product['image'] ?? '', $product['name_en'] ?? 'P', 48)) ?>"
             class="w-10 h-10 rounded-lg object-cover bg-stone-100" alt="">
    </td>
    <td class="px-4 py-3">
        <p class="font-semibold text-stone-800"><?= e($product['name_en']) ?></p>
        <p class="text-[11px] text-stone-400"><?= app_locale() === 'bn' ? e($product['name_bn'] ?? '') : e('#' . $product['id']) ?></p>
    </td>
    <td class="px-4 py-3 text-stone-600 font-mono text-xs"><?= e($product['sku']) ?></td>
    <td class="px-4 py-3 text-stone-600"><?= e($product['category_name_en'] ?? '—') ?></td>
    <td class="px-4 py-3">
        <span class="font-semibold"><?= e(format_price((float)$product['price'])) ?></span>
        <?php if ($product['sale_price']): ?>
        <span class="block text-[11px] text-red-600"><?= e(format_price((float)$product['sale_price'])) ?></span>
        <?php endif; ?>
    </td>
    <td class="px-4 py-3">
        <span class="inline-block rounded-full px-2.5 py-1 text-[11px] font-bold <?= (int)$product['stock'] > 0 ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' ?>">
            <?= e(format_number((int)$product['stock'])) ?>
        </span>
    </td>
    <td class="px-4 py-3">
        <form method="post" action="<?= e(locale_url('/mf-dashboard/products/' . $product['id'] . '/featured')) ?>">
            <?= csrf_field() ?>
            <button type="submit" class="text-lg" title="<?= e(trans('admin_featured')) ?>"><?= (int)$product['featured'] === 1 ? '⭐' : '☆' ?></button>
        </form>
    </td>
    <td class="px-4 py-3">
        <form method="post" action="<?= e(locale_url('/mf-dashboard/products/' . $product['id'] . '/new-arrival')) ?>">
            <?= csrf_field() ?>
            <button type="submit" class="text-[11px] font-bold rounded-md px-2 py-1 <?= (int)$product['new_arrival'] === 1 ? 'bg-amber-100 text-amber-700' : 'bg-stone-100 text-stone-400 hover:bg-amber-50' ?>"
                    title="<?= e(trans('admin_new_arrival')) ?>">NEW</button>
        </form>
    </td>
    <td class="px-4 py-3">
        <form method="post" action="<?= e(locale_url('/mf-dashboard/products/' . $product['id'] . '/toggle')) ?>">
            <?= csrf_field() ?>
            <button type="submit" class="text-sm font-bold <?= (int)$product['active'] === 1 ? 'text-green-600' : 'text-red-500' ?>"><?= (int)$product['active'] === 1 ? e(trans('admin_yes')) : e(trans('admin_no')) ?></button>
        </form>
    </td>
    <td class="px-4 py-3 text-right whitespace-nowrap">
        <div class="product-actions relative inline-block text-left" data-actions>
            <button type="button" class="product-actions-toggle inline-flex items-center justify-center w-8 h-8 rounded-lg text-stone-500 hover:bg-stone-100 hover:text-stone-800 focus:outline-none focus:ring-2 focus:ring-brand-500"
                    aria-haspopup="menu" aria-expanded="false" title="<?= e(trans('action')) ?>" aria-label="<?= e(trans('action')) ?>">
                <svg class="w-5 h-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><circle cx="10" cy="4" r="1.6"/><circle cx="10" cy="10" r="1.6"/><circle cx="10" cy="16" r="1.6"/></svg>
            </button>
            <div class="product-actions-menu hidden absolute right-0 top-full mt-1 z-20 w-40 rounded-xl border border-stone-200 bg-white shadow-lg py-1" role="menu">
                <a href="<?= e(locale_url('/mf-dashboard/products/' . $product['id'] . '/edit')) ?>" role="menuitem"
                   class="block px-3 py-2 text-xs font-semibold text-stone-600 hover:bg-stone-50 hover:text-brand-700"><?= e(trans('admin_edit')) ?></a>
                <form method="post" action="<?= e(locale_url('/mf-dashboard/products/' . $product['id'] . '/duplicate')) ?>">
                    <?= csrf_field() ?>
                    <button type="submit" role="menuitem" class="block w-full text-left px-3 py-2 text-xs font-semibold text-stone-600 hover:bg-stone-50 hover:text-brand-700">Duplicate</button>
                </form>
                <form method="post" action="<?= e(locale_url('/mf-dashboard/products/' . $product['id'] . '/delete')) ?>" data-confirm="<?= e(trans('admin_delete_confirm')) ?>">
                    <?= csrf_field() ?>
                    <button type="submit" role="menuitem" class="block w-full text-left px-3 py-2 text-xs font-semibold text-red-600 hover:bg-red-50"><?= e(trans('admin_delete')) ?></button>
                </form>
            </div>
        </div>
    </td>
</tr>
<?php endforeach; ?>
