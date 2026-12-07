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
    'cod'    => trans('payment_cod'),
    'bkash'  => trans('payment_bkash'),
];
$statuses = ['pending', 'processing', 'shipped', 'delivered', 'cancelled'];
?>
<div id="orderToast" class="fixed top-4 right-4 z-[200] hidden max-w-sm rounded-xl border px-4 py-3 shadow-lg text-sm font-medium" role="status" aria-live="polite"></div>
<div class="flex flex-wrap items-center justify-between gap-3 mb-6">
    <h1 class="text-2xl font-extrabold text-stone-900"><?= e(trans('admin_orders')) ?></h1>
    <span class="text-sm text-stone-500" id="orderCount"><?= e(format_number($total)) ?> <?= e(trans('admin_orders_count')) ?></span>
</div>

<div class="flex flex-col sm:flex-row items-center gap-3 mb-5">
    <div class="flex flex-wrap gap-1.5">
        <?php foreach (array_merge(['all'], $statuses) as $value): ?>
        <a href="<?= e(locale_url('/mf-dashboard/orders') . '?status=' . $value) ?>"
           class="rounded-full px-3.5 py-1.5 text-xs font-semibold border <?= $status === $value ? 'bg-brand-600 border-brand-600 text-white' : 'bg-white border-stone-200 text-stone-600 hover:border-brand-600' ?>">
            <?= $value === 'all' ? e(trans('all')) : e($statusLabels[$value]) ?>
        </a>
        <?php endforeach; ?>
    </div>
    <form method="get" class="sm:ml-auto flex gap-2" autocomplete="off">
        <input type="hidden" name="status" value="<?= e($status) ?>">
        <input type="text" name="q" id="adminQ" value="<?= e($search) ?>" placeholder="<?= e(trans('admin_search')) ?>"
               class="rounded-xl border border-stone-200 bg-white px-4 py-2 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
        <button type="submit" class="rounded-xl bg-brand-700 hover:bg-brand-800 text-white px-4 py-2 text-sm font-semibold"><?= e(trans('admin_search_btn')) ?></button>
    </form>
</div>

<form method="post" action="<?= e(locale_url('/mf-dashboard/orders/bulk-delete')) ?>" id="bulkDeleteForm">
    <?= csrf_field() ?>
    <div class="mb-3 flex items-center gap-2">
        <button type="submit" class="rounded-xl bg-red-600 hover:bg-red-700 text-white px-4 py-2 text-sm font-semibold"><?= e(trans('admin_delete_selected')) ?></button>
    </div>
    <div class="bg-card rounded-2xl border border-honey-600/15 overflow-x-auto">
    <table class="w-full text-sm admin-table">
        <thead>
            <tr class="text-left text-xs text-stone-500 border-b border-stone-100 uppercase">
                <th class="px-4 py-3 font-semibold"><input type="checkbox" id="selectAllOrders" class="w-4 h-4 rounded text-brand-600 focus:ring-brand-500"></th>
                <th class="px-4 py-3 font-semibold"><?= e(trans('order_number_col')) ?></th>
                <th class="px-4 py-3 font-semibold"><?= e(trans('admin_customer')) ?></th>
                <th class="px-4 py-3 font-semibold"><?= e(trans('order_items')) ?></th>
                <th class="px-4 py-3 font-semibold"><?= e(trans('total')) ?></th>
                <th class="px-4 py-3 font-semibold"><?= e(trans('payment')) ?></th>
                <th class="px-4 py-3 font-semibold"><?= e(trans('status')) ?></th>
                <th class="px-4 py-3 font-semibold"><?= e(trans('date')) ?></th>
                <th class="px-4 py-3 font-semibold text-right"><?= e(trans('action')) ?></th>
            </tr>
        </thead>
        <tbody id="orderRows">
            <?php include views_path('admin/orders/wsit__rows.php'); ?>
        </tbody>
    </table>
    <p id="orderEmpty" class="text-center text-sm text-stone-400 py-12" <?= empty($orders) ? '' : 'hidden' ?>><?= e(trans('admin_no_orders')) ?></p>
</div>
</form>

<?php if ($pages > 1): ?>
<nav class="mt-6 flex items-center justify-center gap-1">
    <?php for ($i = 1; $i <= $pages; $i++): ?>
        <a href="?<?= e(http_build_query(array_merge($_GET, ['page' => $i]))) ?>"
           class="px-3.5 py-2 rounded-lg border text-sm <?= $i === $page ? 'bg-brand-600 border-brand-600 text-white font-bold' : 'bg-white border-stone-200 hover:border-brand-600' ?>"><?= $i ?></a>
    <?php endfor; ?>
</nav>
<?php endif; ?>

<script>
(function () {
    const input = document.getElementById('adminQ');
    const rows = document.getElementById('orderRows');
    const empty = document.getElementById('orderEmpty');
    const countEl = document.getElementById('orderCount');
    const statusInput = document.querySelector('input[name="status"]');
    const url = '<?= e(locale_url('/mf-dashboard/orders/search')) ?>';
    if (!input || !rows) { return; }
    let timer = null, ctrl = null, last = null;
    function run() {
        if (ctrl) { ctrl.abort(); }
        const q = input.value.trim();
        if (q === last) { return; }
        last = q;
        const st = statusInput ? statusInput.value : 'all';
        ctrl = new AbortController();
        fetch(url + '?status=' + encodeURIComponent(st) + '&q=' + encodeURIComponent(q), { headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal: ctrl.signal })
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
})();
</script>
<script>
(function () {
    const selectAll = document.getElementById('selectAllOrders');
    if (!selectAll) { return; }
    selectAll.addEventListener('change', function () {
        document.querySelectorAll('.order-cb').forEach(function (cb) {
            cb.checked = selectAll.checked;
        });
    });
})();
</script>
<script>
(function () {
    var form = document.getElementById('bulkDeleteForm');
    var toast = document.getElementById('orderToast');
    var input = document.getElementById('adminQ');
    var rows = document.getElementById('orderRows');
    var empty = document.getElementById('orderEmpty');
    var countEl = document.getElementById('orderCount');
    var statusInput = document.querySelector('input[name="status"]');
    var searchUrl = '<?= e(locale_url('/mf-dashboard/orders/search')) ?>';
    if (!form || !toast) { return; }

    function showToast(ok, message) {
        toast.textContent = message || '';
        toast.classList.remove('hidden', 'bg-emerald-50', 'border-emerald-300', 'text-emerald-800', 'bg-red-50', 'border-red-300', 'text-red-800');
        if (ok === false) {
            toast.classList.add('bg-red-50', 'border-red-300', 'text-red-800');
        } else {
            toast.classList.add('bg-emerald-50', 'border-emerald-300', 'text-emerald-800');
        }
        toast.classList.remove('hidden');
        clearTimeout(toast._t);
        toast._t = setTimeout(function () { toast.classList.add('hidden'); }, 3500);
    }

    function refreshRows() {
        if (!rows) { return; }
        var q = input ? input.value.trim() : '';
        var st = statusInput ? statusInput.value : 'all';
        fetch(searchUrl + '?status=' + encodeURIComponent(st) + '&q=' + encodeURIComponent(q), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d || typeof d.html !== 'string') { return; }
                rows.innerHTML = d.html || '';
                if (empty) { empty.hidden = (d.count || 0) > 0; }
                if (countEl && d.count_label) { countEl.textContent = d.count_label; }
                var sa = document.getElementById('selectAllOrders');
                if (sa) { sa.checked = false; }
            })
            .catch(function () {});
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        var checked = Array.prototype.slice.call(document.querySelectorAll('.order-cb:checked'));
        if (checked.length === 0) {
            showToast(false, '<?= e(trans('admin_no_orders')) ?>');
            return;
        }
        if (!window.confirm('<?= e(trans('admin_confirm_delete')) ?>')) {
            return;
        }
        var fd = new FormData(form);
        fetch(form.action, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d && d.ok) {
                    showToast(true, d.message);
                    refreshRows();
                } else {
                    showToast(false, (d && d.message) ? d.message : '<?= e(trans('admin_deleted')) ?>');
                }
            })
            .catch(function () { window.location.reload(); });
    });
})();
</script>