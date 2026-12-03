<?php
$currentQuery = $_GET;
unset($currentQuery['page']);
?>
<div class="flex flex-wrap items-center justify-between gap-3 mb-6">
    <div>
        <h1 class="text-2xl font-extrabold text-stone-900"><?= e(trans('admin_products')) ?></h1>
        <p class="text-sm text-stone-500 mt-1" id="productCount"><?= e(format_number(count($products))) ?> <?= e(trans('admin_products_count')) ?></p>
    </div>
    <a href="<?= e(locale_url('/mf-dashboard/products/create')) ?>" class="rounded-xl bg-brand-600 hover:bg-brand-700 text-white px-4 py-2.5 text-sm font-bold">+ <?= e(trans('admin_add_product')) ?></a>
</div>

<?php
// Existing photos need a one-off backfill, and shared hosting gives no shell,
// so the whole job runs from here: small batches over HTTP, progress on screen.
$wmTotal   = count(product_image_paths());
$wmPending = $wmTotal > 0 ? count(image_watermark_pending()) : 0;
?>
<?php if ($wmTotal > 0): ?>
<script>
window.MF_WM = <?= json_encode([
    'pending'     => $wmPending,
    'total'       => $wmTotal,
    'url'         => locale_url('/mf-dashboard/products/watermark'),
    'token'       => csrf_token(),
    'pendingText' => trans('admin_wm_pending'),
    'doneText'    => trans('admin_wm_done'),
    'button'      => trans('admin_wm_button'),
    'running'     => trans('admin_wm_running'),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
</script>
<div x-data="watermarkPanel()" class="mb-5 rounded-2xl border border-honey-600/20 bg-white p-4 sm:p-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0">
            <p class="text-sm font-bold text-stone-800"><?= e(trans('admin_wm_title')) ?></p>
            <p class="text-xs text-stone-500 mt-1" x-text="summary"></p>
        </div>
        <button type="button" x-show="pending > 0" @click="run()" :disabled="busy"
                class="rounded-xl bg-brand-600 hover:bg-brand-700 disabled:bg-stone-300 disabled:cursor-not-allowed text-white px-4 py-2.5 text-sm font-bold"
                x-text="busy ? running : button"></button>
    </div>
    <div class="mt-3 h-2 rounded-full bg-honey-100/60 overflow-hidden" x-show="busy || progress > 0">
        <div class="h-full bg-brand-600 transition duration-300 ease-out" :style="'width:' + progress + '%'"></div>
    </div>
    <p class="mt-2 text-xs text-red-600" x-show="error" x-text="error"></p>
</div>
<script>
function watermarkPanel() {
    const cfg = window.MF_WM || {};
    return {
        pending: Number(cfg.pending || 0),
        total: Number(cfg.total || 0),
        busy: false,
        error: '',
        button: cfg.button || '',
        running: cfg.running || '',
        get summary() {
            if (this.pending <= 0) {
                return String(cfg.doneText || '').replace('%s', this.total);
            }
            return String(cfg.pendingText || '').replace('%s', this.pending).replace('%s', this.total);
        },
        get progress() {
            if (!this.total) return 100;
            return Math.round(((this.total - this.pending) / this.total) * 100);
        },
        async run() {
            if (this.busy) return;
            this.busy = true;
            this.error = '';
            try {
                for (let i = 0; i < 300 && this.pending > 0; i++) {
                    const body = new FormData();
                    body.append('_token', cfg.token || '');
                    const res = await fetch(cfg.url, {
                        method: 'POST',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                        body,
                        credentials: 'same-origin',
                    });
                    const data = await res.json();
                    if (!data.ok) throw new Error(data.message || ('HTTP ' + res.status));
                    this.pending = Number(data.remaining);
                    if (data.done || data.stamped === 0) break;
                }
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = false;
            }
        }
    };
}
</script>
<?php endif; ?>

<?php
$filters     = $filters ?? [];
$fStatus     = (string)($filters['status'] ?? '');
$fStock      = (string)($filters['stock'] ?? '');
$fFlag       = (string)($filters['flag'] ?? '');
$fSort       = (string)($filters['sort'] ?? 'newest');
$filterInput = 'rounded-xl border border-stone-200 bg-white px-3 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none';
$hasFilters  = $search !== '' || (int)($categoryId ?? 0) > 0
    || $fStatus !== '' || $fStock !== '' || $fFlag !== '' || $fSort !== 'newest';
?>
<form method="get" id="productFilters" class="mb-5 flex flex-wrap items-center gap-2" autocomplete="off">
    <input type="text" name="q" id="adminQ" value="<?= e($search) ?>" placeholder="<?= e(trans('admin_search')) ?>"
           class="flex-1 min-w-[12rem] <?= $filterInput ?>">
    <select name="category" aria-label="<?= e(trans('admin_category')) ?>" class="w-full sm:w-auto <?= $filterInput ?>">
        <option value="0"><?= e(trans('all_categories')) ?></option>
        <?php foreach (($categories ?? []) as $cat): ?>
        <option value="<?= (int)$cat['id'] ?>" <?= (int)($categoryId ?? 0) === (int)$cat['id'] ? 'selected' : '' ?>>
            <?= e($cat['name_en'] ?? $cat['name'] ?? '') ?>
        </option>
        <?php endforeach; ?>
    </select>
    <select name="status" aria-label="<?= e(trans('admin_active')) ?>" class="w-full sm:w-auto <?= $filterInput ?>">
        <option value=""><?= e(trans('admin_all_statuses')) ?></option>
        <option value="active" <?= $fStatus === 'active' ? 'selected' : '' ?>><?= e(trans('admin_active')) ?></option>
        <option value="inactive" <?= $fStatus === 'inactive' ? 'selected' : '' ?>><?= e(trans('admin_inactive')) ?></option>
    </select>
    <select name="stock" aria-label="<?= e(trans('admin_stock')) ?>" class="w-full sm:w-auto <?= $filterInput ?>">
        <option value=""><?= e(trans('admin_all_stock')) ?></option>
        <option value="in" <?= $fStock === 'in' ? 'selected' : '' ?>><?= e(trans('admin_in_stock')) ?></option>
        <option value="low" <?= $fStock === 'low' ? 'selected' : '' ?>><?= e(trans('admin_low_stock')) ?></option>
        <option value="out" <?= $fStock === 'out' ? 'selected' : '' ?>><?= e(trans('admin_out_of_stock')) ?></option>
    </select>
    <select name="flag" aria-label="<?= e(trans('admin_featured')) ?>" class="w-full sm:w-auto <?= $filterInput ?>">
        <option value=""><?= e(trans('admin_all_products')) ?></option>
        <option value="featured" <?= $fFlag === 'featured' ? 'selected' : '' ?>><?= e(trans('admin_featured')) ?></option>
        <option value="new" <?= $fFlag === 'new' ? 'selected' : '' ?>><?= e(trans('admin_new_arrivals')) ?></option>
        <option value="sale" <?= $fFlag === 'sale' ? 'selected' : '' ?>><?= e(trans('admin_on_sale')) ?></option>
    </select>
    <select name="sort" aria-label="<?= e(trans('admin_sort_newest')) ?>" class="w-full sm:w-auto <?= $filterInput ?>">
        <option value="newest" <?= $fSort === 'newest' ? 'selected' : '' ?>><?= e(trans('admin_sort_newest')) ?></option>
        <option value="oldest" <?= $fSort === 'oldest' ? 'selected' : '' ?>><?= e(trans('admin_sort_oldest')) ?></option>
        <option value="price_asc" <?= $fSort === 'price_asc' ? 'selected' : '' ?>><?= e(trans('admin_sort_price_asc')) ?></option>
        <option value="price_desc" <?= $fSort === 'price_desc' ? 'selected' : '' ?>><?= e(trans('admin_sort_price_desc')) ?></option>
        <option value="popular" <?= $fSort === 'popular' ? 'selected' : '' ?>><?= e(trans('admin_sort_popular')) ?></option>
        <option value="name_asc" <?= $fSort === 'name_asc' ? 'selected' : '' ?>><?= e(trans('admin_sort_name')) ?></option>
        <option value="stock_low" <?= $fSort === 'stock_low' ? 'selected' : '' ?>><?= e(trans('admin_sort_stock_low')) ?></option>
    </select>
    <button type="submit" class="rounded-xl bg-brand-600 hover:bg-brand-700 text-white px-4 py-2.5 text-sm font-bold"><?= e(trans('admin_filter')) ?></button>
    <?php if ($hasFilters): ?>
    <a href="<?= e(locale_url('/mf-dashboard/products')) ?>" class="rounded-xl border border-stone-200 px-4 py-2.5 text-sm font-semibold text-stone-600 hover:border-brand-600 hover:text-brand-700"><?= e(trans('admin_reset_filters')) ?></a>
    <?php endif; ?>
</form>

<style>
.product-actions-toggle { opacity: 0; transition: opacity .15s ease; }
tr:hover .product-actions-toggle,
tr:focus-within .product-actions-toggle,
.product-actions.open .product-actions-toggle { opacity: 1; }
@media (hover: none) { .product-actions-toggle { opacity: 1; } }
</style>

<div class="bg-card rounded-2xl border border-honey-600/15 overflow-x-auto">
    <table class="w-full text-sm admin-table">
        <thead>
            <tr class="text-left text-xs text-stone-500 border-b border-stone-100 uppercase">
                <th class="px-4 py-3 font-semibold"><?= e(trans('admin_thumb')) ?></th>
                <th class="px-4 py-3 font-semibold"><?= e(trans('admin_name')) ?></th>
                <th class="px-4 py-3 font-semibold"><?= e(trans('admin_sku')) ?></th>
                <th class="px-4 py-3 font-semibold"><?= e(trans('admin_category')) ?></th>
                <th class="px-4 py-3 font-semibold"><?= e(trans('admin_price')) ?></th>
                <th class="px-4 py-3 font-semibold"><?= e(trans('admin_stock')) ?></th>
                <th class="px-4 py-3 font-semibold"><?= e(trans('admin_featured')) ?></th>
                <th class="px-4 py-3 font-semibold"><?= e(trans('admin_new')) ?></th>
                <th class="px-4 py-3 font-semibold"><?= e(trans('admin_active')) ?></th>
                <th class="px-4 py-3 font-semibold text-right"><?= e(trans('action')) ?></th>
            </tr>
        </thead>
        <tbody id="productRows">
            <?php include views_path('admin/products/wsit__rows.php'); ?>
        </tbody>
    </table>
    <p id="productEmpty" class="text-center text-sm text-stone-400 py-12" <?= empty($products) ? '' : 'hidden' ?>><?= e(trans('admin_no_items')) ?></p>
</div>

<script>
(function () {
    const form = document.getElementById('productFilters');
    const input = document.getElementById('adminQ');
    const rows = document.getElementById('productRows');
    const empty = document.getElementById('productEmpty');
    const countEl = document.getElementById('productCount');
    if (!form || !input || !rows) { return; }
    const url = '<?= e(locale_url('/mf-dashboard/products/search')) ?>';
    let timer = null, ctrl = null, last = null;

    function query() {
        const params = new URLSearchParams();
        new FormData(form).forEach(function (value, key) {
            value = String(value).trim();
            if (value !== '' && !(key === 'category' && value === '0')) {
                params.set(key, value);
            }
        });
        return params;
    }

    function run() {
        const params = query();
        const key = params.toString();
        if (key === last) { return; }
        last = key;
        if (ctrl) { ctrl.abort(); }
        ctrl = new AbortController();
        try { history.replaceState(null, '', location.pathname + (key ? '?' + key : '')); } catch (e) {}
        fetch(url + (key ? '?' + key : ''), { headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal: ctrl.signal })
            .then(r => r.json())
            .then(d => {
                if (!d || typeof d.html !== 'string') { return; }
                rows.innerHTML = d.html || '';
                if (empty) { empty.hidden = (d.count || 0) > 0; }
                if (countEl && d.count_label) { countEl.textContent = d.count_label; }
            })
            .catch(() => {});
    }

    input.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(run, 300);
    });
    form.querySelectorAll('select').forEach(function (select) {
        select.addEventListener('change', run);
    });
})();

(function () {
    function closeMenus(except) {
        document.querySelectorAll('[data-actions]').forEach(function (wrap) {
            if (wrap === except) { return; }
            wrap.classList.remove('open');
            wrap.querySelector('.product-actions-menu').classList.add('hidden');
            wrap.querySelector('.product-actions-toggle').setAttribute('aria-expanded', 'false');
        });
    }

    document.addEventListener('click', function (ev) {
        const toggle = ev.target.closest('.product-actions-toggle');
        if (!toggle) {
            if (!ev.target.closest('.product-actions-menu')) { closeMenus(null); }
            return;
        }
        const wrap = toggle.closest('[data-actions]');
        const menu = wrap.querySelector('.product-actions-menu');
        const open = menu.classList.contains('hidden');
        closeMenus(wrap);
        menu.classList.toggle('hidden', !open);
        wrap.classList.toggle('open', open);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) {
            const down = (window.innerHeight - toggle.getBoundingClientRect().bottom) < menu.offsetHeight + 16;
            menu.classList.toggle('top-full', !down);
            menu.classList.toggle('mt-1', !down);
            menu.classList.toggle('bottom-full', down);
            menu.classList.toggle('mb-1', down);
        }
    });

    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape') { closeMenus(null); }
    });
})();
</script>