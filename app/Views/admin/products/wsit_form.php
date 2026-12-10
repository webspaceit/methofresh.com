<?php
$isEdit = $product !== null;
$p = $product ?? [];
$formAction = $isEdit
    ? locale_url('/mf-dashboard/products/' . $p['id'] . '/update')
    : locale_url('/mf-dashboard/products');

// Sizes already saved for this product, as plain strings for the repeater.
$variantRows = [];
foreach (($variants ?? []) as $variant) {
    $variantRows[] = [
        'label_en'   => (string)($variant['label_en'] ?? ''),
        'label_bn'   => (string)($variant['label_bn'] ?? ''),
        'weight'     => (string)(0 + (float)($variant['weight'] ?? 0)),
        'price'      => (string)(0 + (float)($variant['price'] ?? 0)),
        'sale_price' => isset($variant['sale_price']) && (float)$variant['sale_price'] > 0
            ? (string)(0 + (float)$variant['sale_price'])
            : '',
    ];
}
$variantJson = json_encode($variantRows, JSON_UNESCAPED_UNICODE) ?: '[]';
?>
<div class="max-w-3xl">
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-extrabold text-stone-900"><?= $isEdit ? e(trans('admin_edit_product')) : e(trans('admin_add_product')) ?></h1>
        </div>
        <a href="<?= e(locale_url('/mf-dashboard/products')) ?>" class="text-sm font-semibold text-brand-700 hover:underline">← <?= e(trans('admin_back')) ?></a>
    </div>

    <form method="post" action="<?= e($formAction) ?>" enctype="multipart/form-data" class="bg-card rounded-2xl border border-honey-600/15 p-6 space-y-5">
        <?= csrf_field() ?>

        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="text-xs font-semibold text-stone-500"><?= e(trans('admin_name_en')) ?> *</label>
                <input type="text" name="name_en" required value="<?= e($p['name_en'] ?? '') ?>" class="mt-1 w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
            </div>
            <div>
                <div class="flex items-center">
                    <label class="text-xs font-semibold text-stone-500"><?= e(trans('admin_name_bn')) ?> *</label>
                    <?php $source = '[name=name_en]'; $target = '[name=name_bn]'; include views_path('admin/partials/wsit_translate_btn.php'); ?>
                </div>
                <input type="text" name="name_bn" required value="<?= e($p['name_bn'] ?? '') ?>" class="mt-1 w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
            </div>
            <div>
                <label class="text-xs font-semibold text-stone-500"><?= e(trans('admin_category')) ?> *</label>
                <select name="category_id" required class="mt-1 w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none bg-white">
                    <?php foreach ($categories as $category): ?>
                    <option value="<?= (int)$category['id'] ?>" <?= isset($p['category_id']) && (int)$p['category_id'] === (int)$category['id'] ? 'selected' : '' ?>>
                        <?= e($category['name_en']) ?> / <?= e($category['name_bn']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="text-xs font-semibold text-stone-500"><?= e(trans('admin_sku')) ?> *</label>
                <input type="text" name="sku" required value="<?= e($p['sku'] ?? '') ?>" class="mt-1 w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
            </div>
            <div>
                <label class="text-xs font-semibold text-stone-500"><?= e(trans('admin_slug')) ?></label>
                <input type="text" name="slug" value="<?= e($p['slug'] ?? '') ?>" placeholder="auto from EN name" class="mt-1 w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
            </div>
            <div>
                <label class="text-xs font-semibold text-stone-500"><?= e(trans('category')) ?></label>
                <input type="text" disabled value="<?= e($p['category_name_en'] ?? '') ?>" class="mt-1 w-full rounded-xl border border-stone-200 bg-stone-50 px-3.5 py-2.5 text-sm">
            </div>
        </div>

        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div>
                <label class="text-xs font-semibold text-stone-500"><?= e(trans('admin_price')) ?> *</label>
                <input type="number" step="0.01" min="0" name="price" required value="<?= e($p['price'] ?? '') ?>" class="mt-1 w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
            </div>
            <div>
                <label class="text-xs font-semibold text-stone-500"><?= e(trans('admin_sale_price')) ?></label>
                <input type="number" step="0.01" min="0" name="sale_price" value="<?= e($p['sale_price'] ?? '') ?>" class="mt-1 w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
            </div>
            <div>
                <label class="text-xs font-semibold text-stone-500"><?= e(trans('admin_stock')) ?></label>
                <input type="number" min="0" name="stock" value="<?= e($p['stock'] ?? 0) ?>" class="mt-1 w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
            </div>
            <div>
                <label class="text-xs font-semibold text-stone-500"><?= e(trans('admin_weight')) ?></label>
                <input type="number" step="0.001" min="0" name="weight" value="<?= e((string)(0 + (float)($p['weight'] ?? 0))) ?>" class="mt-1 w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
                <p class="text-[11px] text-stone-400 mt-1"><?= e(trans('admin_weight_hint')) ?></p>
            </div>
        </div>

        <!-- Sizes & prices: one row per pack size, each with its own price -->
        <div class="border-t border-stone-200 pt-5 space-y-3" x-data='variantRows(<?= e($variantJson) ?>)'>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-sm font-bold text-stone-700 uppercase tracking-wider"><?= e(trans('admin_variants')) ?></h2>
                <button type="button" @click="add()"
                        class="rounded-lg border border-brand-600 text-brand-700 px-3 py-1.5 text-xs font-bold hover:bg-brand-50">
                    + <?= e(trans('admin_variant_add')) ?>
                </button>
            </div>
            <p class="text-[11px] text-stone-400"><?= e(trans('admin_variants_hint')) ?></p>

            <p class="text-xs text-stone-400 italic" x-show="rows.length === 0"><?= e(trans('admin_variants_empty')) ?></p>

            <div class="space-y-2">
                <template x-for="(row, i) in rows" :key="i">
                    <div class="flex flex-wrap items-end gap-2 rounded-xl bg-stone-50 p-3">
                        <div class="w-36">
                            <label class="text-[11px] font-semibold text-stone-500"><?= e(trans('admin_variant_label_en')) ?></label>
                            <input type="text" :name="'variants[' + i + '][label_en]'" x-model="row.label_en" placeholder="500 g"
                                   class="mt-1 w-full rounded-lg border border-stone-200 px-2.5 py-2 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
                        </div>
                        <div class="w-36">
                            <label class="text-[11px] font-semibold text-stone-500"><?= e(trans('admin_variant_label_bn')) ?></label>
                            <input type="text" :name="'variants[' + i + '][label_bn]'" x-model="row.label_bn" placeholder="৫০০ গ্রাম"
                                   class="mt-1 w-full rounded-lg border border-stone-200 px-2.5 py-2 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
                        </div>
                        <div class="w-24">
                            <label class="text-[11px] font-semibold text-stone-500"><?= e(trans('admin_variant_weight')) ?></label>
                            <input type="number" step="0.001" min="0" :name="'variants[' + i + '][weight]'" x-model="row.weight"
                                   class="mt-1 w-full rounded-lg border border-stone-200 px-2.5 py-2 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
                        </div>
                        <div class="w-24">
                            <label class="text-[11px] font-semibold text-stone-500"><?= e(trans('admin_price')) ?></label>
                            <input type="number" step="0.01" min="0" :name="'variants[' + i + '][price]'" x-model="row.price" required
                                   class="mt-1 w-full rounded-lg border border-stone-200 px-2.5 py-2 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
                        </div>
                        <div class="w-24">
                            <label class="text-[11px] font-semibold text-stone-500"><?= e(trans('admin_sale_price')) ?></label>
                            <input type="number" step="0.01" min="0" :name="'variants[' + i + '][sale_price]'" x-model="row.sale_price"
                                   class="mt-1 w-full rounded-lg border border-stone-200 px-2.5 py-2 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
                        </div>
                        <button type="button" @click="removeAt(i)" title="<?= e(trans('admin_delete')) ?>"
                                class="mb-1.5 rounded-lg border border-red-200 px-2.5 py-2 text-xs font-bold text-red-600 hover:bg-red-50">
                            &times;
                        </button>
                    </div>
                </template>
            </div>
        </div>

        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="text-xs font-semibold text-stone-500"><?= e(trans('admin_desc_en')) ?></label>
                <textarea name="description_en" rows="4" class="mt-1 w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none"><?= e($p['description_en'] ?? '') ?></textarea>
            </div>
            <div>
                <div class="flex items-center">
                    <label class="text-xs font-semibold text-stone-500"><?= e(trans('admin_desc_bn')) ?></label>
                    <?php $source = '[name=description_en]'; $target = '[name=description_bn]'; include views_path('admin/partials/wsit_translate_btn.php'); ?>
                </div>
                <textarea name="description_bn" rows="4" class="mt-1 w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none"><?= e($p['description_bn'] ?? '') ?></textarea>
            </div>
        </div>

        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4 items-center">
            <div>
                <label class="text-xs font-semibold text-stone-500">Main product image</label>
                <input type="file" name="image" accept="image/jpeg,image/png,image/webp,image/gif" class="mt-1 block w-full text-sm text-stone-500 file:mr-3 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-brand-700 hover:file:bg-brand-100">
                <p class="mt-1 text-[11px] text-stone-400">Choose a new file to <?= $isEdit ? 'replace' : 'set' ?> the main image.</p>
                <?php if (!empty($p['image'])): ?>
                <img src="<?= e(image_url($p['image'], '', 96)) ?>" alt="Main product image" class="mt-2 h-14 w-14 rounded-lg border object-cover">
                <?php endif; ?>
                <label class="mt-4 block text-xs font-semibold text-stone-500">Additional product images</label>
                <input type="file" name="images[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple class="mt-1 block w-full text-sm text-stone-500 file:mr-3 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-brand-700 hover:file:bg-brand-100">
                <p class="mt-1 text-[11px] text-stone-400">Select multiple images to add to the product gallery.</p>
                <?php if (!empty($productImages)): ?>
                <div class="mt-2 flex flex-wrap gap-2">
                    <?php foreach ($productImages as $productImage): ?>
                    <img src="<?= e(image_url($productImage['image'], '', 96)) ?>" alt="Product image" class="h-14 w-14 rounded-lg border object-cover">
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
            <div>
                <label class="text-xs font-semibold text-stone-500">Slideshow timing</label>
                <select name="gallery_interval" class="mt-1 w-full rounded-xl border border-stone-200 bg-white px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
                    <?php foreach ([2, 3, 5, 8, 10] as $seconds): ?>
                    <option value="<?= $seconds ?>" <?= (int)($p['gallery_interval'] ?? 5) === $seconds ? 'selected' : '' ?>>Every <?= $seconds ?> seconds</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="text-xs font-semibold text-stone-500">Slideshow effect</label>
                <select name="gallery_effect" class="mt-1 w-full rounded-xl border border-stone-200 bg-white px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
                    <option value="slide" <?= ($p['gallery_effect'] ?? 'slide') === 'slide' ? 'selected' : '' ?>>Slide</option>
                    <option value="fade" <?= ($p['gallery_effect'] ?? 'slide') === 'fade' ? 'selected' : '' ?>>Fade</option>
                </select>
            </div>
            <label class="flex items-center gap-2 text-sm font-medium cursor-pointer">
                <input type="checkbox" name="active" value="1" class="accent-brand-600" <?= $isEdit && (int)$p['active'] === 0 ? '' : 'checked' ?>>
                <?= e(trans('admin_active')) ?>
            </label>
            <label class="flex items-center gap-2 text-sm font-medium cursor-pointer">
                <input type="checkbox" name="featured" value="1" class="accent-brand-600" <?= $isEdit && (int)$p['featured'] === 1 ? 'checked' : '' ?>>
                <?= e(trans('admin_featured')) ?>
            </label>
        </div>

        <!-- SEO Settings -->
        <div class="border-t border-stone-200 pt-5 space-y-4">
            <h2 class="text-sm font-bold text-stone-700 uppercase tracking-wider">SEO</h2>
            <div>
                <label class="text-xs font-semibold text-stone-500">Meta Description</label>
                <textarea name="seo_description" rows="2" maxlength="160" placeholder="Auto-generated from product description if empty" class="mt-1 w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none"><?= e($p['seo_description'] ?? '') ?></textarea>
                <p class="text-[11px] text-stone-400 mt-1">Max 160 characters. Leave empty to auto-generate.</p>
            </div>
            <div>
                <label class="text-xs font-semibold text-stone-500">OG Image URL</label>
                <input type="url" name="seo_og_image" value="<?= e($p['seo_og_image'] ?? '') ?>" placeholder="https://… (leave empty to use product image)" class="mt-1 w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
                <p class="text-[11px] text-stone-400 mt-1">Leave empty to use the default product image.</p>
            </div>
        </div>

        <div class="flex gap-3 pt-2">
            <button type="submit" class="rounded-xl bg-brand-600 hover:bg-brand-700 text-white px-6 py-3 text-sm font-bold"><?= e(trans('admin_save')) ?></button>
            <a href="<?= e(locale_url('/mf-dashboard/products')) ?>" class="rounded-xl border border-stone-300 px-6 py-3 text-sm font-semibold text-stone-600 hover:border-stone-400"><?= e(trans('admin_cancel')) ?></a>
        </div>
    </form>
</div>

<script>
    // Repeater for sizes & prices: each row is posted as variants[i][field].
    function variantRows(initial) {
        return {
            rows: Array.isArray(initial) ? initial : [],
            add() {
                this.rows.push({ label_en: '', label_bn: '', weight: '', price: '', sale_price: '' });
            },
            removeAt(i) {
                this.rows.splice(i, 1);
            },
        };
    }
</script>
