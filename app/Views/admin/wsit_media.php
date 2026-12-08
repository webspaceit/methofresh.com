<?php
$files     = $files ?? [];
$totalSize = (int)($totalSize ?? 0);
$pick      = (string)($pick ?? '');
$sidebarPath = trim((string)site_setting('sidebar_logo', ''));

$folderOf = static function (string $path): string {
    if (str_contains($path, '/uploads/')) {
        return 'uploads';
    }
    $name = basename($path);
    if (str_starts_with($name, 'prod_')) {
        return 'products';
    }
    if (str_starts_with($name, 'cat_')) {
        return 'categories';
    }
    return 'other';
};

$folderLabels = [
    'all'        => trans('admin_media_all'),
    'uploads'    => trans('admin_media_uploads'),
    'products'   => trans('admin_media_products'),
    'categories' => trans('admin_media_categories'),
    'other'      => trans('admin_media_other'),
];

$counts = ['all' => count($files), 'uploads' => 0, 'products' => 0, 'categories' => 0, 'other' => 0];
foreach ($files as $file) {
    $counts[$folderOf((string)$file['path'])]++;
}
?>

<div class="flex flex-wrap items-start justify-between gap-4 mb-6">
    <div>
        <h1 class="text-2xl font-extrabold text-stone-900"><?= e(trans('admin_media')) ?></h1>
        <p class="text-sm text-stone-500 mt-1"><?= e(trans('admin_media_desc')) ?></p>
        <p class="text-xs text-stone-400 mt-2">
            <?= e(trans('admin_media_count', ['n' => format_number(count($files))])) ?>
            · <?= e(format_file_size($totalSize)) ?>
        </p>
    </div>
</div>

<?php if ($pick === 'sidebar_logo'): ?>
<div class="mb-5 flex items-start gap-3 rounded-2xl border border-brand-200 bg-brand-50 px-4 py-3 text-sm text-brand-800">
    <span class="material-symbols-outlined text-[20px] shrink-0">info</span>
    <p><?= e(trans('admin_media_pick_title')) ?></p>
</div>
<?php endif; ?>

<!-- Upload -->
<div class="bg-card rounded-2xl border border-honey-600/15 overflow-hidden mb-6">
    <div class="px-5 py-4 border-b border-stone-100 flex items-center gap-3">
        <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-brand-50 text-brand-600">
            <span class="material-symbols-outlined text-[20px]">cloud_upload</span>
        </span>
        <div>
            <h2 class="font-bold text-stone-900"><?= e(trans('admin_media_upload')) ?></h2>
            <p class="text-xs text-stone-500 mt-0.5"><?= e(trans('admin_media_upload_hint')) ?></p>
        </div>
    </div>
    <form method="post" action="<?= e(locale_url('/mf-dashboard/media/upload')) ?>" enctype="multipart/form-data" class="p-5">
        <?= csrf_field() ?>
        <div class="flex flex-col sm:flex-row sm:items-center gap-3">
            <input type="file" name="files[]" multiple required
                   accept="image/png,image/jpeg,image/gif,image/webp,image/svg+xml"
                   class="block w-full text-sm text-stone-600 file:mr-3 file:rounded-xl file:border-0 file:bg-brand-50 file:px-4 file:py-2.5 file:text-sm file:font-semibold file:text-brand-700 hover:file:bg-brand-100">
            <button type="submit" class="shrink-0 rounded-xl bg-brand-600 hover:bg-brand-700 text-white px-5 py-2.5 text-sm font-bold transition">
                <?= e(trans('admin_media_upload')) ?>
            </button>
        </div>
    </form>
</div>

<!-- Filters -->
<div class="flex flex-col lg:flex-row lg:items-center gap-3 mb-5">
    <div class="flex flex-wrap gap-1.5">
        <?php foreach ($folderLabels as $key => $label): ?>
        <button type="button" data-media-tab="<?= e($key) ?>"
                class="rounded-full px-3.5 py-1.5 text-xs font-semibold border transition <?= $key === 'all' ? 'bg-brand-600 border-brand-600 text-white' : 'bg-white border-stone-200 text-stone-600 hover:border-brand-500' ?>">
            <?= e($label) ?>
            <span class="opacity-70">(<?= e(format_number($counts[$key])) ?>)</span>
        </button>
        <?php endforeach; ?>
    </div>
    <div class="relative lg:ml-auto lg:w-72">
        <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-stone-400 text-[18px] pointer-events-none">search</span>
        <input type="search" id="mediaSearch" autocomplete="off"
               placeholder="<?= e(trans('admin_media_search')) ?>"
               class="w-full rounded-xl border border-stone-200 bg-white pl-10 pr-3 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
    </div>
</div>

<p class="text-xs text-stone-500 mb-4"><?= e(trans('admin_media_hint')) ?></p>

<!-- Grid -->
<div id="mediaGrid" class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 gap-4">
    <?php foreach ($files as $file):
        $path      = (string)$file['path'];
        $url       = (string)$file['url'];
        $folder    = $folderOf($path);
        $inUse     = media_image_in_use($path);
        $deletable = media_image_deletable($path);
        $selected  = $sidebarPath === $path;
    ?>
    <div data-media-card data-folder="<?= e($folder) ?>" data-search="<?= e(strtolower($path)) ?>"
         class="group bg-white rounded-2xl border <?= $selected ? 'border-brand-500 ring-2 ring-brand-200' : 'border-stone-200' ?> overflow-hidden">
        <a href="<?= e($url) ?>" target="_blank" rel="noopener"
           class="relative block aspect-square bg-stone-50 overflow-hidden">
            <img src="<?= e($url) ?>" alt="<?= e($file['name']) ?>" loading="lazy"
                 class="w-full h-full object-cover transition duration-300 group-hover:scale-[1.03]">
            <?php if ($selected): ?>
            <span class="absolute top-2 left-2 rounded-full bg-brand-600 text-white text-[10px] font-bold px-2 py-0.5"><?= e(trans('admin_sidebar_logo')) ?></span>
            <?php elseif ($inUse): ?>
            <span class="absolute top-2 left-2 rounded-full bg-amber-100 border border-amber-300 text-amber-800 text-[10px] font-bold px-2 py-0.5"><?= e(trans('admin_media_in_use')) ?></span>
            <?php endif; ?>
        </a>
        <div class="p-3">
            <p class="text-xs font-semibold text-stone-800 truncate" title="<?= e($path) ?>"><?= e($file['name']) ?></p>
            <p class="text-[11px] text-stone-500 mt-0.5"><?= e(format_file_size((int)$file['size'])) ?> · <?= e($folderLabels[$folder]) ?></p>

            <form method="post" action="<?= e(locale_url('/mf-dashboard/settings/sidebar-logo')) ?>" class="mt-2.5">
                <?= csrf_field() ?>
                <input type="hidden" name="select_logo" value="<?= e($path) ?>">
                <input type="hidden" name="return_to" value="media">
                <button type="submit"
                        class="w-full rounded-lg bg-brand-50 hover:bg-brand-100 text-brand-700 px-2.5 py-2 text-[11px] font-bold transition">
                    <?= e(trans('admin_media_use_sidebar')) ?>
                </button>
            </form>

            <div class="mt-2 flex items-center justify-end gap-1.5">
                <a href="<?= e($url) ?>" target="_blank" rel="noopener" title="<?= e(trans('admin_media_open_file')) ?>"
                   class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-stone-200 text-stone-500 hover:text-brand-700 hover:border-brand-300 transition">
                    <span class="material-symbols-outlined text-[17px]">open_in_new</span>
                </a>
                <?php if ($deletable): ?>
                <form method="post" action="<?= e(locale_url('/mf-dashboard/media/delete')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="image_path" value="<?= e($path) ?>">
                    <button type="submit" data-confirm="<?= e(trans('admin_delete_confirm')) ?>" title="<?= e(trans('admin_media_delete_file')) ?>"
                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-red-200 text-red-600 hover:bg-red-50 transition">
                        <span class="material-symbols-outlined text-[17px]">delete</span>
                    </button>
                </form>
                <?php else: ?>
                <span title="<?= e($inUse ? trans('admin_media_in_use') : trans('admin_media_delete_error')) ?>"
                      class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-stone-200 text-stone-300 cursor-not-allowed">
                    <span class="material-symbols-outlined text-[17px]">lock</span>
                </span>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<p id="mediaEmpty" class="hidden py-16 text-center text-sm text-stone-500"><?= e(trans('admin_media_empty')) ?></p>

<script>
(function () {
    var cards = Array.prototype.slice.call(document.querySelectorAll('[data-media-card]'));
    var tabs = Array.prototype.slice.call(document.querySelectorAll('[data-media-tab]'));
    var search = document.getElementById('mediaSearch');
    var empty = document.getElementById('mediaEmpty');
    var activeFolder = 'all';

    function apply() {
        var q = (search.value || '').trim().toLowerCase();
        var visible = 0;
        cards.forEach(function (card) {
            var folderOk = activeFolder === 'all' || card.dataset.folder === activeFolder;
            var searchOk = !q || (card.dataset.search || '').indexOf(q) !== -1;
            var show = folderOk && searchOk;
            card.classList.toggle('hidden', !show);
            if (show) visible++;
        });
        empty.classList.toggle('hidden', visible !== 0);
        empty.textContent = <?= json_encode(trans('admin_media_empty')) ?>;
    }

    tabs.forEach(function (tab) {
        tab.addEventListener('click', function () {
            activeFolder = tab.dataset.mediaTab || 'all';
            tabs.forEach(function (other) {
                var active = other === tab;
                other.classList.toggle('bg-brand-600', active);
                other.classList.toggle('border-brand-600', active);
                other.classList.toggle('text-white', active);
                other.classList.toggle('bg-white', !active);
                other.classList.toggle('border-stone-200', !active);
                other.classList.toggle('text-stone-600', !active);
            });
            apply();
        });
    });

    search.addEventListener('input', apply);
    apply();
})();
</script>
