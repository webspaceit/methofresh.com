<?php
$files       = $files ?? [];
$totalSize   = (int)($totalSize ?? 0);
$pick        = (string)($pick ?? '');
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
$months = [];
foreach ($files as $file) {
    $counts[$folderOf((string)$file['path'])]++;
    $months[date('Y-m', (int)$file['mtime'])] = date('F Y', (int)$file['mtime']);
}
krsort($months);

$typeLabel = static function (string $name): string {
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    return $ext === '' ? 'IMAGE' : strtoupper($ext);
};
?>

<style>
.mf-media-wrap{--mf-accent:#0f766e}
.mf-media-item{position:relative;--mf-accent:#0f766e}
.mf-media-thumb{position:relative;display:block;width:100%;height:auto;aspect-ratio:1/1;background:#fff;border:2px solid #e7e5e4;border-radius:14px;overflow:hidden;transition:border-color .15s, box-shadow .15s}
.mf-media-thumb img{position:absolute;top:0;left:0;display:block;box-sizing:border-box;width:100%;height:100%;max-width:none;max-height:none;padding:4px;object-fit:contain;background:#fff}
.mf-media-caption{position:absolute;left:0;right:0;bottom:0;padding:14px 8px 6px;font-size:10px;line-height:1.25;color:#fff;text-align:left;background:linear-gradient(to top,rgba(0,0,0,.75),rgba(0,0,0,0));white-space:nowrap;overflow:hidden;text-overflow:ellipsis;opacity:0;transition:opacity .15s}
.mf-media-item:hover .mf-media-caption{opacity:1}
.mf-media-item.is-active .mf-media-thumb{border-color:var(--mf-accent);box-shadow:0 0 0 3px rgba(15,118,110,.18)}
.mf-media-item.is-selected .mf-media-thumb{border-color:var(--mf-accent);box-shadow:0 0 0 2px rgba(15,118,110,.45)}
.mf-media-check{position:absolute;top:8px;left:8px;z-index:3;display:inline-flex;align-items:center;justify-content:center;width:22px;height:22px;padding:0;border-radius:6px;border:2px solid #a8a29e;background:#fff;color:#fff;opacity:1;box-shadow:0 1px 3px rgba(0,0,0,.28);transition:background .15s,border-color .15s}
.mf-media-check:hover{border-color:var(--mf-accent)}
.mf-media-check svg{width:14px;height:14px;opacity:0;transition:opacity .1s}
.mf-media-item[data-deletable="0"] .mf-media-check{opacity:.35;cursor:not-allowed}
.mf-media-item.is-selected .mf-media-check{background:var(--mf-accent);border-color:var(--mf-accent)}
.mf-media-item.is-selected .mf-media-check svg{opacity:1}
.mf-media-badges{position:absolute;top:8px;right:8px;z-index:3;display:flex;flex-direction:column;gap:4px;align-items:flex-end;pointer-events:none}
.mf-media-trash{position:absolute;bottom:8px;right:8px;z-index:3;display:inline-flex;align-items:center;justify-content:center;width:26px;height:26px;border-radius:8px;background:rgba(255,255,255,.94);border:1px solid #fecaca;color:#dc2626;opacity:0;transition:opacity .15s,background .15s}
.mf-media-trash:hover{background:#fef2f2}
.mf-media-item:hover .mf-media-trash{opacity:1}
.mf-media-badge{font-size:9px;font-weight:700;letter-spacing:.02em;padding:2px 6px;border-radius:999px;background:#fef3c7;border:1px solid #fcd34d;color:#92400e}
.mf-media-badge.is-logo{background:#0f766e;border-color:#0f766e;color:#fff}
.mf-media-meta{display:none}
.mf-media-grid.is-list{display:block}
.mf-media-grid.is-list .mf-media-item{display:flex;align-items:center;gap:12px;padding:8px 10px;border-bottom:1px solid #e7e5e4}
.mf-media-grid.is-list .mf-media-item:last-child{border-bottom:0}
.mf-media-grid.is-list .mf-media-item.is-selected{background:#f0fdfa}
.mf-media-grid.is-list .mf-media-check{position:static;flex:none;opacity:1;width:20px;height:20px;border-radius:5px;background:#fff;border-color:#a8a29e;box-shadow:none}
.mf-media-grid.is-list .mf-media-item.is-selected .mf-media-check{background:#ccfbf1;border-color:var(--mf-accent);color:#333}
.mf-media-grid.is-list .mf-media-thumb{width:48px;height:48px;min-height:48px;aspect-ratio:auto;flex:none;border-radius:8px;border-width:1px}
.mf-media-grid.is-list .mf-media-caption,
.mf-media-grid.is-list .mf-media-badges{display:none}
.mf-media-grid.is-list .mf-media-item .mf-media-trash{display:none}
.mf-media-grid.is-list .mf-media-meta{display:block;min-width:0;flex:1}
.mf-media-grid.is-list .mf-media-meta-name{display:block;font-size:12px;font-weight:600;color:#1c1917;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.mf-media-grid.is-list .mf-media-meta-sub{display:block;font-size:11px;color:#78716c;margin-top:2px}
@keyframes fadeOut {
    from { opacity:1; transform:translateY(0) }
    to { opacity:0; transform:translateY(4px) }
}
.fade-out { animation:fadeOut 0.3s ease-out forwards !important }
#mediaBulkToggle.is-on{background:#2a552f;border-color:#2a552f;color:#fff}
</style>

<div class="flex flex-wrap items-start justify-between gap-4 mb-6">
    <div>
        <h1 class="text-2xl font-extrabold text-stone-900"><?= e(trans('admin_media')) ?></h1>
        <p class="text-sm text-stone-500 mt-1"><?= e(trans('admin_media_desc')) ?></p>
        <p class="text-xs text-stone-400 mt-2">
            <?= e(trans('admin_media_count', ['n' => format_number(count($files))])) ?>
            · <?= e(format_file_size($totalSize)) ?>
        </p>
    </div>
    <button type="button" id="mediaAddNew"
            class="inline-flex items-center gap-2 rounded-xl bg-brand-600 hover:bg-brand-700 text-white px-4 py-2.5 text-sm font-bold transition">
        <span class="material-symbols-outlined text-[19px]">add_photo_alternate</span>
        <?= e(trans('admin_media_add_new')) ?>
    </button>
</div>

<?php if ($pick === 'sidebar_logo'): ?>
<div class="mb-5 flex items-start gap-3 rounded-2xl border border-brand-200 bg-brand-50 px-4 py-3 text-sm text-brand-800">
    <span class="material-symbols-outlined text-[20px] shrink-0">info</span>
    <p><?= e(trans('admin_media_pick_title')) ?></p>
</div>
<?php endif; ?>

<!-- Upload panel (WordPress-style drop area) -->
<div id="mediaUploadPanel" class="hidden mb-5">
    <form method="post" action="<?= e(locale_url('/mf-dashboard/media/upload')) ?>" enctype="multipart/form-data"
          class="bg-white rounded-2xl border-2 border-dashed border-stone-300 px-5 py-8 text-center">
        <?= csrf_field() ?>
        <span class="material-symbols-outlined text-stone-400 text-[42px]">cloud_upload</span>
        <p class="mt-2 text-sm font-bold text-stone-800"><?= e(trans('admin_media_drop')) ?></p>
        <p class="mt-1 text-xs text-stone-500"><?= e(trans('admin_media_upload_hint')) ?></p>
        <label class="mt-4 inline-flex items-center gap-2 rounded-xl border border-stone-300 bg-white hover:border-brand-500 px-4 py-2.5 text-sm font-semibold text-stone-700 cursor-pointer transition">
            <span class="material-symbols-outlined text-[18px]">folder_open</span>
            <span id="mediaUploadLabel"><?= e(trans('admin_media_select_files')) ?></span>
            <input type="file" id="mediaFileInput" name="files[]" multiple required data-no-media-picker class="sr-only"
                   accept="image/png,image/jpeg,image/gif,image/webp,image/svg+xml">
        </label>
    </form>
</div>

<!-- Toolbar -->
<div class="bg-white rounded-2xl border border-stone-200 p-3 flex flex-wrap items-center gap-2">
    <label class="sr-only" for="mediaFolder"><?= e(trans('admin_media_filter')) ?></label>
    <select id="mediaFolder" class="rounded-lg border border-stone-200 bg-white px-3 py-2 text-xs font-semibold text-stone-700 focus:ring-2 focus:ring-brand-500 focus:outline-none">
        <?php foreach ($folderLabels as $key => $label): ?>
        <option value="<?= e($key) ?>"><?= e($label) ?> (<?= e(format_number($counts[$key])) ?>)</option>
        <?php endforeach; ?>
    </select>

    <label class="sr-only" for="mediaDate"><?= e(trans('admin_media_all_dates')) ?></label>
    <select id="mediaDate" class="rounded-lg border border-stone-200 bg-white px-3 py-2 text-xs font-semibold text-stone-700 focus:ring-2 focus:ring-brand-500 focus:outline-none">
        <option value="all"><?= e(trans('admin_media_all_dates')) ?></option>
        <?php foreach ($months as $value => $label): ?>
        <option value="<?= e($value) ?>"><?= e($label) ?></option>
        <?php endforeach; ?>
    </select>

    <div class="relative flex-1 min-w-[180px]">
        <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-stone-400 text-[18px] pointer-events-none">search</span>
        <input type="search" id="mediaSearch" autocomplete="off"
               placeholder="<?= e(trans('admin_media_search')) ?>"
               class="w-full rounded-lg border border-stone-200 bg-white pl-10 pr-3 py-2 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
    </div>

    <div class="ml-auto flex items-center gap-1">
        <button type="button" id="mediaBulkToggle" title="<?= e(trans('admin_media_bulk_select')) ?>"
                class="inline-flex items-center gap-1.5 rounded-lg border border-brand-300 bg-white px-3 py-2 text-xs font-semibold text-brand-700 hover:bg-brand-50 transition">
            <span class="material-symbols-outlined text-[16px]">checklist</span>
            <?= e(trans('admin_media_bulk_select')) ?>
        </button>
        <div class="flex items-center rounded-lg border border-stone-200 overflow-hidden">
            <button type="button" data-media-view="grid" title="<?= e(trans('admin_media_grid')) ?>"
                    class="flex h-9 w-9 items-center justify-center bg-brand-600 text-white">
                <span class="material-symbols-outlined text-[18px]">grid_view</span>
            </button>
            <button type="button" data-media-view="list" title="<?= e(trans('admin_media_list')) ?>"
                    class="flex h-9 w-9 items-center justify-center bg-white text-stone-600 hover:text-brand-700">
                <span class="material-symbols-outlined text-[18px]">view_list</span>
            </button>
        </div>
    </div>
</div>

<p class="mt-3 mb-3 text-xs text-stone-500" id="mediaShowing"></p>

<!-- Grid + details -->
<div class="flex flex-col lg:flex-row lg:items-start gap-5">
    <div class="flex-1 min-w-0">

        <form method="post" action="<?= e(locale_url('/mf-dashboard/media/delete')) ?>" id="mediaBulkForm">
            <?= csrf_field() ?>

            <div id="mediaGrid" class="mf-media-grid grid grid-cols-3 sm:grid-cols-4 md:grid-cols-6 lg:grid-cols-8 xl:grid-cols-12 2xl:grid-cols-14 gap-2">
                <?php foreach ($files as $file):
                    $path      = (string)$file['path'];
                    $url       = (string)$file['url'];
                    $name      = (string)$file['name'];
                    $folder    = $folderOf($path);
                    $inUse     = media_image_in_use($path);
                    $deletable = media_image_deletable($path);
                    $isLogo    = $sidebarPath === $path;
                ?>
                <div data-media-card
                     class="mf-media-item<?= $isLogo ? ' is-active' : '' ?>"
                     data-folder="<?= e($folder) ?>"
                     data-search="<?= e(strtolower($path)) ?>"
                     data-date="<?= e(date('Y-m', (int)$file['mtime'])) ?>"
                     data-name="<?= e($name) ?>"
                     data-path="<?= e($path) ?>"
                     data-url="<?= e($url) ?>"
                     data-type="<?= e($typeLabel($name)) ?>"
                     data-size="<?= e(format_file_size((int)$file['size'])) ?>"
                     data-date-label="<?= e(date('M j, Y', (int)$file['mtime'])) ?>"
                     data-in-use="<?= $inUse ? '1' : '0' ?>"
                     data-deletable="<?= $deletable ? '1' : '0' ?>"
                     data-logo="<?= $isLogo ? '1' : '0' ?>"
                     data-selected="0">

                    <span class="mf-media-check" data-media-select role="button" tabindex="0"
                          aria-label="<?= e(trans('admin_media_bulk_select')) ?>">
                        <svg viewBox="0 -960 960 960" fill="currentColor" aria-hidden="true" style="width:14px;height:14px"><path d="M382-240 154-468l57-57 171 171 367-367 57 57-424 424Z"/></svg>
                    </span>

                    <button type="button" class="mf-media-thumb" data-media-open aria-label="<?= e($name) ?>">
                        <img src="<?= e($url) ?>" alt="<?= e($name) ?>" loading="lazy">
                        <span class="mf-media-caption"><?= e($name) ?></span>
                        <?php if ($isLogo || $inUse): ?>
                        <span class="mf-media-badges">
                            <?php if ($isLogo): ?>
                            <span class="mf-media-badge is-logo"><?= e(trans('admin_sidebar_logo')) ?></span>
                            <?php endif; ?>
                            <?php if ($inUse): ?>
                            <span class="mf-media-badge" title="<?= e(trans('admin_media_in_use_warning')) ?>"><?= e(trans('admin_media_in_use_short')) ?></span>
                            <?php endif; ?>
                        </span>
                        <?php endif; ?>
                    </button>

                    <?php if ($deletable): ?>
                    <button type="button" class="mf-media-trash" data-media-delete
                            title="<?= e(trans('admin_media_delete_file')) ?>" aria-label="<?= e(trans('admin_media_delete_file')) ?>">
                        <span class="material-symbols-outlined text-[16px]">delete</span>
                    </button>
                    <?php endif; ?>

                    <div class="mf-media-meta">
                        <span class="mf-media-meta-name"><?= e($name) ?></span>
                        <span class="mf-media-meta-sub">
                            <?= e($typeLabel($name)) ?> · <?= e(format_file_size((int)$file['size'])) ?> ·
                            <?= e(date('M j, Y', (int)$file['mtime'])) ?>
                            <?php if ($inUse): ?> · <?= e(trans('admin_media_in_use_short')) ?><?php endif; ?>
                        </span>
                    </div>

                    <input type="checkbox" name="image_path[]" value="<?= e($path) ?>"
                           class="hidden" data-media-input <?= $deletable ? '' : 'disabled' ?>>
                </div>
                <?php endforeach; ?>
            </div>
        </form>

        <form method="post" action="<?= e(locale_url('/mf-dashboard/media/delete')) ?>" id="mediaQuickDeleteForm">
            <?= csrf_field() ?>
            <input type="hidden" name="image_path" id="mediaQuickDeletePath" value="">
        </form>

        <p id="mediaEmpty" class="hidden py-16 text-center text-sm text-stone-500"><?= e(trans('admin_media_empty')) ?></p>

        <div id="mediaBulkBar" class="hidden sticky bottom-4 mt-4 z-20">
            <div class="flex flex-wrap items-center gap-3 rounded-2xl bg-stone-900 text-white px-4 py-3 shadow-lg">
                <span class="text-sm font-semibold" id="mediaBulkCount"></span>
                <div class="ml-auto flex items-center gap-2">
                    <button type="button" id="mediaSelectAll"
                            class="rounded-xl border border-white/25 px-3 py-2 text-xs font-semibold hover:bg-white/10 transition">
                        <?= e(trans('admin_media_select_all')) ?>
                    </button>
                    <button type="submit" form="mediaBulkForm"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-red-600 hover:bg-red-700 px-4 py-2 text-xs font-bold transition">
                        <span class="material-symbols-outlined text-[16px]">delete</span>
                        <?= e(trans('admin_media_bulk_delete')) ?>
                    </button>
                    <button type="button" id="mediaClearSelection"
                            class="rounded-xl border border-white/25 px-3 py-2 text-xs font-semibold hover:bg-white/10 transition">
                        <?= e(trans('admin_media_clear')) ?>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Attachment details -->
    <aside id="mediaDetails" class="hidden w-full lg:w-[336px] shrink-0 lg:sticky lg:top-4">
        <div class="bg-white rounded-2xl border border-stone-200 overflow-hidden">
            <div class="flex items-center justify-between px-4 py-3 border-b border-stone-100">
                <h2 class="text-sm font-bold text-stone-900"><?= e(trans('admin_media_details')) ?></h2>
                <button type="button" id="mediaDetailsClose"
                        class="flex h-8 w-8 items-center justify-center rounded-lg text-stone-500 hover:bg-stone-100 transition">
                    <span class="material-symbols-outlined text-[18px]">close</span>
                </button>
            </div>
            <div class="p-4">
                <img id="mediaDetailsImage" src="" alt="" class="w-full max-h-56 rounded-xl border border-stone-200 bg-stone-50 object-contain">
                <p id="mediaDetailsName" class="mt-3 text-sm font-bold text-stone-800 break-all"></p>
                <p id="mediaDetailsPath" class="mt-1 text-[11px] text-stone-400 break-all"></p>

                <dl class="mt-3 space-y-1.5 text-xs">
                    <div class="flex justify-between gap-3"><dt class="text-stone-500"><?= e(trans('admin_media_file_type')) ?></dt><dd id="mediaDetailsType" class="font-semibold text-stone-800"></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-stone-500"><?= e(trans('admin_media_file_size')) ?></dt><dd id="mediaDetailsSize" class="font-semibold text-stone-800"></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-stone-500"><?= e(trans('admin_media_dimensions')) ?></dt><dd id="mediaDetailsDimensions" class="font-semibold text-stone-800">—</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-stone-500"><?= e(trans('admin_media_uploaded_on')) ?></dt><dd id="mediaDetailsDate" class="font-semibold text-stone-800"></dd></div>
                </dl>

                <p id="mediaDetailsProtected" class="hidden mt-3 rounded-lg bg-amber-50 border border-amber-200 px-3 py-2 text-[11px] text-amber-800">
                    <?= e(trans('admin_media_in_use_warning')) ?>
                </p>

                <div class="mt-4 grid gap-2">
                    <button type="button" id="mediaCopyUrl"
                            class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-white px-3 py-2.5 text-xs font-bold transition">
                        <span class="material-symbols-outlined text-[16px]">content_copy</span>
                        <span id="mediaCopyUrlLabel"><?= e(trans('admin_media_copy_url')) ?></span>
                    </button>
                    <a id="mediaOpenFile" href="#" target="_blank" rel="noopener"
                       class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-stone-300 px-3 py-2.5 text-xs font-bold text-stone-700 hover:border-brand-500 transition">
                        <span class="material-symbols-outlined text-[16px]">open_in_new</span>
                        <?= e(trans('admin_media_open_file')) ?>
                    </a>

                    <form method="post" action="<?= e(locale_url('/mf-dashboard/settings/sidebar-logo')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="select_logo" id="mediaSidebarPath" value="">
                        <input type="hidden" name="return_to" value="media">
                        <button type="submit"
                                class="w-full inline-flex items-center justify-center gap-1.5 rounded-xl border border-brand-200 bg-brand-50 hover:bg-brand-100 text-brand-700 px-3 py-2.5 text-xs font-bold transition">
                            <span class="material-symbols-outlined text-[16px]">wallpaper</span>
                            <?= e(trans('admin_media_use_sidebar')) ?>
                        </button>
                    </form>

                    <form method="post" action="<?= e(locale_url('/mf-dashboard/media/delete')) ?>" id="mediaDeleteForm"
                          data-confirm="<?= e(trans('admin_delete_confirm')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="image_path" id="mediaDeletePath" value="">
                        <button type="submit"
                                class="w-full inline-flex items-center justify-center gap-1.5 rounded-xl border border-red-200 text-red-600 hover:bg-red-50 px-3 py-2.5 text-xs font-bold transition">
                            <span class="material-symbols-outlined text-[16px]">delete</span>
                            <?= e(trans('admin_media_delete_permanently')) ?>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </aside>
</div>

<script>
(function () {
    var T = {
        showing: <?= json_encode(trans('admin_media_showing')) ?>,
        selected: <?= json_encode(trans('admin_media_selected')) ?>,
        copied: <?= json_encode(trans('admin_media_copied')) ?>,
        copyUrl: <?= json_encode(trans('admin_media_copy_url')) ?>,
        uploading: <?= json_encode(trans('admin_media_uploading')) ?>,
        selectFiles: <?= json_encode(trans('admin_media_select_files')) ?>
    };

    var grid = document.getElementById('mediaGrid');
    var items = Array.prototype.slice.call(grid.querySelectorAll('[data-media-card]'));
    var folderSel = document.getElementById('mediaFolder');
    var dateSel = document.getElementById('mediaDate');
    var search = document.getElementById('mediaSearch');
    var empty = document.getElementById('mediaEmpty');
    var showing = document.getElementById('mediaShowing');
    var bulkBar = document.getElementById('mediaBulkBar');
    var bulkCount = document.getElementById('mediaBulkCount');
    var bulkToggle = document.getElementById('mediaBulkToggle');
    var clearBtn = document.getElementById('mediaClearSelection');
    var selectAllBtn = document.getElementById('mediaSelectAll');
    var viewBtns = Array.prototype.slice.call(document.querySelectorAll('[data-media-view]'));
    var details = document.getElementById('mediaDetails');
    var activeCard = null;

    function fill(tpl, values) {
        var out = tpl;
        Object.keys(values).forEach(function (key) {
            out = out.split('{' + key + '}').join(values[key]);
        });
        return out;
    }

    function applyFilters() {
        var q = (search.value || '').trim().toLowerCase();
        var folder = folderSel.value;
        var month = dateSel.value;
        var visible = 0;

        items.forEach(function (item) {
            var ok = (folder === 'all' || item.dataset.folder === folder)
                && (month === 'all' || item.dataset.date === month)
                && (!q || item.dataset.search.indexOf(q) !== -1);
            item.classList.toggle('hidden', !ok);
            if (ok) { visible++; }
        });

        empty.classList.toggle('hidden', visible !== 0);
        showing.textContent = fill(T.showing, { n: visible, total: items.length });
    }

    function selectedItems() {
        return items.filter(function (item) { return item.dataset.selected === '1'; });
    }

    function refreshSelection() {
        var sel = selectedItems();
        items.forEach(function (item) {
            item.classList.toggle('is-selected', item.dataset.selected === '1');
            var input = item.querySelector('[data-media-input]');
            if (input) { input.checked = item.dataset.selected === '1'; }
        });
        bulkBar.classList.toggle('hidden', sel.length === 0 && !grid.classList.contains('is-bulk'));
        bulkCount.textContent = fill(T.selected, { n: sel.length });
        grid.classList.toggle('is-bulk', sel.length > 0);
    }

    function toggleSelect(item) {
        if (item.dataset.deletable !== '1') { return; }
        item.dataset.selected = item.dataset.selected === '1' ? '0' : '1';
        refreshSelection();
    }

    function quickDelete(item) {
        if (item.dataset.deletable !== '1') { return; }
        deleteMediaViaAjax([item.dataset.path], item);
    }

    function deleteMediaViaAjax(paths, card) {
        var form = new FormData();
        paths.forEach(function (path) {
            form.append('image_path[]', path);
        });
        var csrf = document.querySelector('[name="_token"]');
        if (csrf) form.append('_token', csrf.value);
        
        fetch('<?= e(locale_url('/mf-dashboard/media/delete')) ?>', {
            method: 'POST',
            body: form,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (card) {
                card.classList.add('fade-out');
                setTimeout(function () { card.remove(); }, 300);
            } else {
                // Bulk delete: drop every card the server removed.
                items.forEach(function (item) {
                    if (paths.indexOf(item.dataset.path) === -1) { return; }
                    item.classList.add('fade-out');
                    setTimeout(function () {
                        item.remove();
                        items = items.filter(function (other) { return other !== item; });
                        applyFilters();
                    }, 300);
                });
            }
            showMediaToast(data.message);
            applyFilters();
        })
        .catch(function (err) {
            showMediaToast('<?= trans('admin_media_delete_error') ?>', true);
        });
    }

    function showMediaToast(message, isError) {
        var toast = document.createElement('div');
        toast.className = 'fixed bottom-4 right-4 max-w-sm px-4 py-3 rounded-lg shadow-lg text-sm text-white z-50 ' +
                         (isError ? 'bg-red-600' : 'bg-green-600');
        toast.textContent = message;
        document.body.appendChild(toast);
        setTimeout(function () {
            toast.style.opacity = '0';
            toast.style.transition = 'opacity 0.3s ease-out';
            setTimeout(function () { toast.remove(); }, 300);
        }, 2500);
    }

    function openDetails(item) {
        activeCard = item;
        items.forEach(function (other) {
            other.classList.remove('is-active');
        });
        item.classList.add('is-active');

        var image = document.getElementById('mediaDetailsImage');
        image.src = item.dataset.url;
        document.getElementById('mediaDetailsName').textContent = item.dataset.name;
        document.getElementById('mediaDetailsPath').textContent = item.dataset.path;
        document.getElementById('mediaDetailsType').textContent = item.dataset.type;
        document.getElementById('mediaDetailsSize').textContent = item.dataset.size;
        document.getElementById('mediaDetailsDate').textContent = item.dataset.dateLabel;

        var dims = document.getElementById('mediaDetailsDimensions');
        dims.textContent = '—';
        image.onload = function () {
            if (image.naturalWidth && image.naturalHeight) {
                dims.textContent = image.naturalWidth + ' × ' + image.naturalHeight + ' px';
            }
        };

        document.getElementById('mediaDetailsProtected').classList.toggle('hidden', item.dataset.inUse !== '1');
        document.getElementById('mediaOpenFile').href = item.dataset.url;
        document.getElementById('mediaSidebarPath').value = item.dataset.path;
        document.getElementById('mediaDeletePath').value = item.dataset.path;
        document.getElementById('mediaDeleteForm').classList.toggle('hidden', item.dataset.deletable !== '1');

        var copyLabel = document.getElementById('mediaCopyUrlLabel');
        copyLabel.textContent = T.copyUrl;

        details.classList.remove('hidden');
        if (window.innerWidth < 1024) {
            details.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }

    items.forEach(function (item) {
        item.querySelector('[data-media-open]').addEventListener('click', function () {
            openDetails(item);
        });
        item.querySelector('[data-media-select]').addEventListener('click', function (event) {
            event.preventDefault();
            event.stopPropagation();
            toggleSelect(item);
        });
        item.querySelector('[data-media-select]').addEventListener('keydown', function (event) {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                event.stopPropagation();
                toggleSelect(item);
            }
        });
        var trash = item.querySelector('[data-media-delete]');
        if (trash) {
            trash.addEventListener('click', function (event) {
                event.preventDefault();
                event.stopPropagation();
                quickDelete(item);
            });
            trash.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    quickDelete(item);
                }
            });
        }
    });

    folderSel.addEventListener('change', applyFilters);
    dateSel.addEventListener('change', applyFilters);
    search.addEventListener('input', applyFilters);

    bulkToggle.addEventListener('click', function () {
        var on = grid.classList.toggle('is-bulk');
        bulkToggle.classList.toggle('is-on', on);
        refreshSelection();
    });

    clearBtn.addEventListener('click', function () {
        items.forEach(function (item) { item.dataset.selected = '0'; });
        refreshSelection();
        grid.classList.remove('is-bulk');
        bulkToggle.classList.remove('is-on');
    });

    viewBtns.forEach(function (btn) {
        btn.addEventListener('click', function () {
            var isList = btn.dataset.mediaView === 'list';
            grid.classList.toggle('is-list', isList);
            viewBtns.forEach(function (other) {
                var active = other === btn;
                other.classList.toggle('bg-brand-600', active);
                other.classList.toggle('text-white', active);
                other.classList.toggle('bg-white', !active);
                other.classList.toggle('text-stone-600', !active);
            });
        });
    });

    document.getElementById('mediaDetailsClose').addEventListener('click', function () {
        details.classList.add('hidden');
        if (activeCard) { activeCard.classList.remove('is-active'); }
    });

    document.getElementById('mediaCopyUrl').addEventListener('click', function () {
        if (!activeCard) { return; }
        var absolute = new URL(activeCard.dataset.url, window.location.origin).href;
        var label = document.getElementById('mediaCopyUrlLabel');
        var done = function () {
            label.textContent = T.copied;
            setTimeout(function () { label.textContent = T.copyUrl; }, 1600);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(absolute).then(done, done);
        } else {
            window.prompt(T.copyUrl, absolute);
        }
    });

    var panel = document.getElementById('mediaUploadPanel');
    var addNew = document.getElementById('mediaAddNew');
    addNew.addEventListener('click', function () {
        var open = panel.classList.toggle('hidden');
        if (!open) { panel.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
    });

    // Bulk delete button handler
    var bulkForm = document.getElementById('mediaBulkForm');
    if (bulkForm) {
        bulkForm.addEventListener('submit', function (event) {
            event.preventDefault();
            var selectedPaths = [];
            items.forEach(function (item) {
                if (item.dataset.selected === '1' && item.dataset.deletable === '1') {
                    selectedPaths.push(item.dataset.path);
                }
            });
            if (selectedPaths.length === 0) {
                showMediaToast('<?= trans('admin_media_select_files') ?>', true);
                return;
            }
            deleteMediaViaAjax(selectedPaths, null);
            // Clear selection
            items.forEach(function (item) { item.dataset.selected = '0'; });
            refreshSelection();
            grid.classList.remove('is-bulk');
            bulkToggle.classList.remove('is-on');
        });
    }

    if (selectAllBtn) {
        selectAllBtn.addEventListener('click', function () {
            items.forEach(function (item) {
                if (!item.classList.contains('hidden') && item.dataset.deletable === '1') {
                    item.dataset.selected = '1';
                }
            });
            refreshSelection();
        });
    }

    var input = document.getElementById('mediaFileInput');
    var uploadLabel = document.getElementById('mediaUploadLabel');
    input.addEventListener('change', function () {
        if (input.files && input.files.length) {
            uploadLabel.textContent = T.uploading;
            input.form.submit();
        } else {
            uploadLabel.textContent = T.selectFiles;
        }
    });

    applyFilters();
    refreshSelection();
})();
</script>
