<?php
// $blocks is the associative homepage block config from homepage_blocks().
$blockOrder = array_values($blocks ?? []);
usort($blockOrder, fn($a, $b) => ($a['order'] ?? 99) <=> ($b['order'] ?? 99));
$blockNames = [
    'categories' => trans('admin_home_block_categories'),
    'featured'   => trans('admin_home_block_featured'),
    'new'        => trans('admin_home_block_new'),
];

// $heroSlides is the rotating banner config from hero_slides().
$heroRows = array_values($heroSlides ?? hero_slides());
$heroCount = count($heroRows);
?>
<div class="flex flex-wrap items-center justify-between gap-3 mb-6">
    <div>
        <h1 class="text-2xl font-extrabold text-stone-900"><?= e(trans('admin_homepage')) ?></h1>
        <p class="text-sm text-stone-500 mt-1"><?= e(trans('admin_homepage_subtitle')) ?></p>
    </div>
</div>

<form method="post" action="<?= e(locale_url('/mf-dashboard/homepage')) ?>" enctype="multipart/form-data" class="max-w-4xl space-y-6">
    <?= csrf_field() ?>

    <!-- Tagline -->
    <div class="bg-card rounded-2xl border border-honey-600/15 p-5 space-y-3">
        <div>
            <h2 class="font-bold text-stone-900"><?= e(trans('admin_tagline')) ?></h2>
            <p class="text-xs text-stone-500 mt-0.5"><?= e(trans('admin_tagline_hint')) ?></p>
        </div>
        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-semibold text-stone-500 mb-1"><?= e(trans('admin_lang_en')) ?></label>
                <input type="text" name="tagline_en" value="<?= e(site_setting('tagline_en')) ?>"
                       placeholder="<?= e(trans('tagline')) ?>"
                       class="w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
            </div>
            <div>
                <div class="flex items-center">
                    <label class="text-xs font-semibold text-stone-500"><?= e(trans('admin_lang_bn')) ?></label>
                    <?php $source = '[name=tagline_en]'; $target = '[name=tagline_bn]'; include views_path('admin/partials/wsit_translate_btn.php'); ?>
                </div>
                <input type="text" name="tagline_bn" value="<?= e(site_setting('tagline_bn')) ?>"
                       placeholder="<?= e('তাজা সবজি ও ফল, হাতের নাগালে') ?>"
                       class="mt-1 w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
            </div>
        </div>
    </div>

    <!-- Hero slides -->
    <div class="bg-card rounded-2xl border border-honey-600/15 overflow-hidden" id="section_hero_slides">
        <div class="px-5 py-4 border-b border-stone-100 flex items-center justify-between gap-3">
            <div>
                <h2 class="font-bold text-stone-900"><?= e(trans('admin_hero')) ?></h2>
                <p class="text-xs text-stone-500 mt-0.5"><?= e(trans('admin_hero_subtitle')) ?></p>
            </div>
            <button type="button" id="add-hero-slide"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-white px-4 py-2 text-xs font-bold transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                <?= e(trans('admin_hero_add')) ?>
            </button>
        </div>
        <div class="px-5 py-4 grid sm:grid-cols-2 gap-4 border-b border-stone-100">
            <div>
                <label class="block text-xs font-semibold text-stone-600 mb-1"><?= e(trans('admin_hero_speed')) ?></label>
                <input type="number" name="hero_speed" min="1000" max="20000" step="100" value="<?= (int)site_setting('hero_speed', '5500') ?>"
                       class="w-full rounded-xl border border-stone-200 px-4 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
                <p class="text-xs text-stone-400 mt-1"><?= e(trans('admin_hero_speed_hint')) ?></p>
            </div>
            <div>
                <label class="block text-xs font-semibold text-stone-600 mb-1"><?= e(trans('admin_hero_height')) ?></label>
                <input type="number" name="hero_height" min="300" max="900" step="10" value="<?= (int)site_setting('hero_height', '540') ?>"
                       class="w-full rounded-xl border border-stone-200 px-4 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
                <p class="text-xs text-stone-400 mt-1"><?= e(trans('admin_hero_height_hint')) ?></p>
            </div>
            <div class="sm:col-span-2">
                <label class="flex items-center gap-2 text-xs font-semibold text-stone-600 cursor-pointer">
                    <input type="checkbox" name="hero_hide_mobile" value="1" <?= hero_hide_on_mobile() ? 'checked' : '' ?> class="w-4 h-4 text-brand-600 focus:ring-brand-500 rounded">
                    <?= e(trans('admin_hero_hide_mobile')) ?>
                </label>
                <p class="text-xs text-stone-400 mt-1"><?= e(trans('admin_hero_hide_mobile_hint')) ?></p>
            </div>
        </div>
        <div id="hero-slides" class="p-5 space-y-5">
            <?php foreach ($heroRows as $i => $slide): ?>
            <?php $key = $i; include views_path('admin/partials/wsit_hero_slide.php'); ?>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Homepage blocks -->
    <div class="pt-2">
        <h2 class="text-lg font-extrabold text-stone-900"><?= e(trans('admin_home_blocks')) ?></h2>
        <p class="text-xs text-stone-500 mt-0.5"><?= e(trans('admin_home_blocks_hint')) ?></p>
    </div>
    <?php foreach ($blockOrder as $block): ?>
    <?php $bid = $block['id']; ?>
    <div class="bg-card rounded-2xl border border-honey-600/15 overflow-hidden scroll-mt-24" id="section_home_block_<?= e($bid) ?>">
        <div class="px-5 py-4 border-b border-stone-100 flex items-center justify-between gap-3">
            <h2 class="font-bold text-stone-900"><?= e($blockNames[$bid] ?? $bid) ?></h2>
            <label class="flex items-center gap-2 text-xs font-semibold text-stone-600 cursor-pointer">
                <input type="checkbox" name="<?= e($bid) ?>_visible" value="1" <?= $block['visible'] ? 'checked' : '' ?> class="w-4 h-4 text-brand-600 focus:ring-brand-500 rounded">
                <?= e(trans('admin_home_show')) ?>
            </label>
        </div>
        <div class="p-5 grid sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-semibold text-stone-600 mb-1"><?= e(trans('admin_home_order')) ?></label>
                <input type="number" name="<?= e($bid) ?>_order" min="1" max="3" value="<?= (int)$block['order'] ?>"
                       class="w-full rounded-xl border border-stone-200 px-4 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
            </div>
            <?php if (array_key_exists('limit', $block)): ?>
            <div>
                <label class="block text-xs font-semibold text-stone-600 mb-1"><?= e(trans('admin_home_limit')) ?></label>
                <input type="number" name="<?= e($bid) ?>_limit" min="1" max="48" value="<?= (int)$block['limit'] ?>"
                       class="w-full rounded-xl border border-stone-200 px-4 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
                <p class="text-xs text-stone-400 mt-1"><?= e(trans('admin_home_limit_hint')) ?></p>
            </div>
            <?php endif; ?>
            <div class="sm:col-span-2">
                <label class="block text-xs font-semibold text-stone-600 mb-1"><?= e(trans('admin_home_title_en')) ?></label>
                <input type="text" name="<?= e($bid) ?>_title_en" value="<?= e($block['title_en']) ?>"
                       placeholder="<?= e(trans('admin_home_title_placeholder')) ?>"
                       class="w-full rounded-xl border border-stone-200 px-4 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
            </div>
            <div class="sm:col-span-2">
                <label class="block text-xs font-semibold text-stone-600 mb-1"><?= e(trans('admin_home_title_bn')) ?></label>
                <input type="text" name="<?= e($bid) ?>_title_bn" value="<?= e($block['title_bn']) ?>"
                       placeholder="<?= e(trans('admin_home_title_placeholder')) ?>"
                       class="w-full rounded-xl border border-stone-200 px-4 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
            </div>
        </div>
        <?php if ($bid === 'featured'): ?>
        <div class="px-5 pb-5">
            <p class="flex gap-2 text-xs text-stone-500">
                <svg class="mt-0.5 w-4 h-4 shrink-0 text-blue-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <circle cx="12" cy="12" r="10"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8h.01M12 12v4"/>
                </svg>
                <span>
                    <?= e(trans('admin_home_featured_hint')) ?>
                    <a href="<?= e(locale_url('/mf-dashboard/products')) ?>" class="font-semibold text-brand-700 underline"><?= e(trans('admin_products')) ?></a>
                </span>
            </p>
        </div>
        <?php endif; ?>
        <?php if ($bid === 'new'): ?>
        <div class="px-5 pb-5">
            <p class="flex gap-2 text-xs text-stone-500">
                <svg class="mt-0.5 w-4 h-4 shrink-0 text-blue-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <circle cx="12" cy="12" r="10"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8h.01M12 12v4"/>
                </svg>
                <span><?= e(trans('admin_home_block_new_hint')) ?></span>
            </p>
        </div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>

    <!-- Story Image Upload -->
    <?php
    $currentStoryImage = trim((string) site_setting('story_image', ''));
    ?>
    <div class="bg-card rounded-2xl border border-honey-600/15 overflow-hidden">
        <div class="px-5 py-4 border-b border-stone-100">
            <h2 class="font-bold text-stone-900 flex items-center gap-2">
                <span class="text-lg">📖</span>
                <?= e(trans('admin_story_image')) ?>
            </h2>
            <p class="text-xs text-stone-500 mt-0.5"><?= e(trans('admin_story_image_hint')) ?></p>
        </div>
        <div class="p-5">
            <div class="flex items-start gap-4">
                <div class="flex-1">
                    <input type="file" name="story_image_file" accept="image/png,image/jpeg,image/webp,image/gif"
                           data-preview-target="#story-image-preview" onchange="storyImagePreview(this)"
                           class="w-full text-sm text-stone-500 file:mr-3 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-brand-700 hover:file:bg-brand-100">
                    <?php if ($currentStoryImage !== ''): ?>
                    <label class="mt-3 inline-flex items-center gap-2 text-xs font-semibold text-red-600 cursor-pointer">
                        <input type="checkbox" name="remove_story_image" value="1" class="w-4 h-4 text-red-600 focus:ring-red-500 rounded">
                        <?= e(trans('admin_story_image_remove')) ?>
                    </label>
                    <?php endif; ?>
                </div>
                <div class="shrink-0">
                    <img id="story-image-preview"
                         src="<?= $currentStoryImage !== '' ? e(image_url($currentStoryImage, 'Story', 640)) : '' ?>"
                         alt=""
                         class="h-24 w-36 rounded-lg border border-stone-200 object-cover <?= $currentStoryImage !== '' ? '' : 'hidden' ?>">
                </div>
            </div>
        </div>
    </div>

    <!-- Homepage Content Sections -->
    <?php
    // Fields that are emoji/icon/number only — show as single-language inputs (EN value used for both locales).
    $monoFields = [
        'land_value_1_icon', 'land_value_2_icon', 'land_value_3_icon', 'land_value_4_icon',
        'land_why_1_icon',   'land_why_2_icon',   'land_why_3_icon',   'land_why_4_icon',
        'land_how_1_num',    'land_how_2_num',     'land_how_3_num',
        'land_testimonial_1_stars', 'land_testimonial_2_stars', 'land_testimonial_3_stars', 'land_testimonial_4_stars',
    ];
    $contentSections = homepage_sections()['sections'] ?? [];
    $fieldLabels     = homepage_sections()['field_labels'] ?? [];
    $homeContent = [];
    try {
        $homeContent = json_decode((string) site_setting('home_content', ''), true) ?? [];
    } catch (\Throwable $e) {}
    ?>
    <?php foreach ($contentSections as $sectionId => $section): ?>
    <?php
        $sectionLabel = $section['label_key'] ?? trans($section['label_key']);
    ?>
    <div class="bg-card rounded-2xl border border-honey-600/15 overflow-hidden" id="<?= e($sectionId) ?>">
        <div class="px-5 py-4 border-b border-stone-100">
            <h2 class="font-bold text-stone-900 flex items-center gap-2">
                <?php if (!empty($section['icon'])): ?><span class="text-lg"><?= e($section['icon']) ?></span><?php endif; ?>
                <?= e($sectionLabel) ?>
            </h2>
        </div>
        <div class="p-5 grid sm:grid-cols-2 gap-4">
            <?php foreach ($section['fields'] as $fieldKey): ?>
            <?php
                $val   = $homeContent[$fieldKey] ?? [];
                $valEn = $val['en'] ?? homepage_section($fieldKey, 'en');
                $valBn = $val['bn'] ?? homepage_section($fieldKey, 'bn');
                $isMono = in_array($fieldKey, $monoFields, true);
                $fieldLabel = $fieldLabels[$fieldKey] ?? $fieldKey;
            ?>
            <?php if ($isMono): ?>
            <!-- Emoji / number / stars — single input (locale-neutral) -->
            <div>
                <label class="block text-xs font-semibold text-stone-600 mb-1"><?= e($fieldLabel) ?></label>
                <input type="text" name="home_content[<?= e($fieldKey) ?>][en]" value="<?= e($valEn) ?>"
                       maxlength="20"
                       class="w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
                <!-- mirror EN value to BN so both locales stay in sync -->
                <input type="hidden" name="home_content[<?= e($fieldKey) ?>][bn]" value="<?= e($valEn) ?>">
            </div>
            <?php else: ?>
            <div class="sm:col-span-2">
                <label class="block text-xs font-semibold text-stone-600 mb-1"><?= e($fieldLabel) ?> (EN)</label>
                <input type="text" name="home_content[<?= e($fieldKey) ?>][en]" value="<?= e($valEn) ?>"
                       class="w-full rounded-xl border border-stone-200 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none mb-2">
                <label class="block text-xs font-semibold text-stone-600 mb-1"><?= e($fieldLabel) ?> (BN)</label>
                <div class="flex items-center gap-2">
                    <input type="text" name="home_content[<?= e($fieldKey) ?>][bn]" value="<?= e($valBn) ?>"
                           class="flex-1 rounded-xl border border-stone-200 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
                    <?php $src = '[name="home_content[' . $fieldKey . '][en]"]'; $tgt = '[name="home_content[' . $fieldKey . '][bn]"]'; include views_path('admin/partials/wsit_translate_btn.php'); ?>
                </div>
            </div>
            <?php endif; ?>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endforeach; ?>

    <div class="flex items-center gap-4">
        <button type="submit" class="rounded-xl bg-brand-600 hover:bg-brand-700 text-white px-6 py-2.5 text-sm font-bold transition">
            <?= e(trans('admin_save')) ?>
        </button>
        <a href="<?= e(locale_url('/')) ?>" class="text-sm font-semibold text-stone-500 hover:text-brand-700"><?= e(trans('admin_view_website')) ?> →</a>
    </div>
</form>

<template id="hero-slide-template">
    <?php $key = '{{KEY}}'; $slide = []; include views_path('admin/partials/wsit_hero_slide.php'); ?>
</template>

<script>
(function () {
    var addBtn = document.getElementById('add-hero-slide');
    var container = document.getElementById('hero-slides');
    var tpl = document.getElementById('hero-slide-template');
    if (!addBtn || !container || !tpl) return;

    function addSlide() {
        var box = tpl.content.cloneNode(true);
        var existing = container.querySelectorAll('[data-slide-key]');
        var max = -1;
        existing.forEach(function (el) {
            var v = parseInt(el.getAttribute('data-slide-key'), 10);
            if (!isNaN(v) && v > max) max = v;
        });
        var key = max + 1;
        walk(box, function (node) {
            if (node.nodeType === 1 && node.attributes) {
                for (var i = 0; i < node.attributes.length; i++) {
                    node.attributes[i].value = node.attributes[i].value.split('{{KEY}}').join(key);
                }
            }
        });
        box.querySelectorAll('[data-slide-badge]').forEach(function (b) {
            b.textContent = parseInt(key, 10) + 1;
        });
        container.appendChild(box);
    }
    function walk(node, fn) {
        fn(node);
        Array.prototype.slice.call(node.childNodes || []).forEach(function (c) { walk(c, fn); });
    }
    addBtn.addEventListener('click', addSlide);
})();

function heroSlidePreview(input) {
    var target = document.querySelector(input ? input.getAttribute('data-preview-target') : null);
    if (!target || !input.files || !input.files[0]) return;
    target.src = URL.createObjectURL(input.files[0]);
    target.classList.remove('hidden');
}

function storyImagePreview(input) {
    var target = document.getElementById('story-image-preview');
    if (!target || !input.files || !input.files[0]) return;
    target.src = URL.createObjectURL(input.files[0]);
    target.classList.remove('hidden');
}
</script>