<?php
// Shared Media Library picker. The script below adds a "Media Library" button
// to every image upload field in the dashboard. A chosen server image is
// copied into the file input, so each form saves it exactly like a normal
// upload and no form or controller needs a special case.
$mediaPickerUrl = locale_url('/mf-dashboard/media/list');
?>
<style>
#mfMediaPicker{border:0;padding:0;border-radius:18px;width:min(60rem,calc(100vw - 2rem));max-height:min(84vh,48rem);overflow:hidden;background:#fff;color:#1c1917;box-shadow:0 30px 80px rgba(0,0,0,.35);font-family:inherit}
#mfMediaPicker::backdrop{background:rgba(12,10,9,.55)}
.mf-pk-head{display:flex;align-items:flex-start;gap:1rem;padding:1rem 1.25rem;border-bottom:1px solid #e7e5e4}
.mf-pk-title{margin:0;font-size:1rem;font-weight:800}
.mf-pk-sub{margin:.2rem 0 0;font-size:.75rem;color:#78716c}
.mf-pk-x{margin-left:auto;flex:none;width:2.25rem;height:2.25rem;border-radius:10px;border:1px solid #e7e5e4;background:#fff;color:#57534e;font-size:1.15rem;line-height:1;cursor:pointer}
.mf-pk-search{padding:.75rem 1.25rem;border-bottom:1px solid #e7e5e4}
.mf-pk-search input{width:100%;border:1px solid #d6d3d1;border-radius:10px;padding:.55rem .75rem;font-size:.875rem;background:#fff}
.mf-pk-filters{display:flex;align-items:center;gap:.5rem;flex-wrap:wrap;padding:.6rem 1.25rem;border-bottom:1px solid #e7e5e4;background:#fafaf9}
.mf-pk-filters select{border:1px solid #d6d3d1;border-radius:8px;padding:.35rem .5rem;font-size:.75rem;background:#fff}
.mf-pk-filters .mf-pk-tool{padding:.35rem .7rem}
.mf-pk-tools{display:flex;align-items:center;gap:.5rem;flex-wrap:wrap;padding:.6rem 1.25rem;border-bottom:1px solid #e7e5e4;background:#fff}
.mf-pk-tool{display:inline-flex;align-items:center;gap:.35rem;padding:.35rem .7rem;border:1px solid #d6d3d1;border-radius:8px;background:#fff;color:#57534e;font-size:.75rem;font-weight:600;cursor:pointer}
.mf-pk-tool:hover{background:#f5f5f4}
.mf-pk-tool:disabled{opacity:.45;cursor:not-allowed}
.mf-pk-tool.is-danger{border-color:#fecaca;background:#fef2f2;color:#dc2626}
.mf-pk-tool.is-danger:hover{background:#fee2e2}
.mf-pk-note{margin-left:auto;font-size:.72rem;color:#0f766e}
.mf-pk-note.is-error{color:#dc2626}
.mf-pk-check{position:absolute;top:5px;left:5px;z-index:2;display:flex;align-items:center;justify-content:center;width:20px;height:20px;border-radius:6px;border:2px solid #a8a29e;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.2);cursor:pointer}
.mf-pk-check .material-symbols-outlined{font-size:14px;line-height:1;opacity:0;color:#fff}
.mf-pk-item.is-checked .mf-pk-check{background:#0f766e;border-color:#0f766e}
.mf-pk-item.is-checked .mf-pk-check .material-symbols-outlined{opacity:1}
.mf-pk-item.is-checked{box-shadow:0 0 0 2px rgba(15,118,110,.45)}
.mf-pk-body{display:grid;grid-template-columns:minmax(0,1fr) 15rem;gap:1rem;padding:1rem 1.25rem}
.mf-pk-grid{display:grid;grid-template-columns:repeat(auto-fill,96px);align-items:start;align-content:start;gap:.6rem;max-height:54vh;overflow-y:auto;overflow-x:hidden;padding-right:.25rem}
.mf-pk-item{position:relative;display:block;box-sizing:border-box;width:100%;height:auto;margin:0;padding:0;aspect-ratio:1/1;border:2px solid #e7e5e4;border-radius:12px;background:#fff;cursor:pointer;overflow:hidden}
.mf-pk-item:hover{border-color:#a8a29e}
.mf-pk-item img{position:absolute;top:0;left:0;display:block;box-sizing:border-box;width:100%;height:100%;max-width:none;max-height:none;padding:5px;object-fit:contain;background:#fff}
.mf-pk-item.is-active{border-color:#0f766e;box-shadow:0 0 0 2px rgba(15,118,110,.35)}
.mf-pk-item.is-active img{background:#f0fdfa}
.mf-pk-item b{position:absolute;left:0;right:0;bottom:0;padding:3px 5px;background:rgba(0,0,0,.62);color:#fff;font-size:9px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;opacity:0;transition:opacity .15s}
.mf-pk-item:hover b,.mf-pk-item.is-active b{opacity:1}
.mf-pk-status{grid-column:1/-1;padding:.75rem 0;font-size:.8rem;color:#78716c}
.mf-pk-side{display:flex;flex-direction:column;gap:.5rem;padding:.75rem;border:1px solid #e7e5e4;border-radius:12px;background:#fafaf9}
.mf-pk-preview{display:flex;align-items:center;justify-content:center;height:8.5rem;border-radius:10px;background:#f5f5f4;overflow:hidden;font-size:.75rem;color:#a8a29e}
.mf-pk-preview img{max-width:100%;max-height:100%;object-fit:contain}
.mf-pk-name{font-size:.8rem;font-weight:700;word-break:break-word}
.mf-pk-info{font-size:.7rem;color:#78716c}
.mf-pk-use{margin-top:auto;padding:.6rem;border:0;border-radius:10px;background:#0f766e;color:#fff;font-size:.8rem;font-weight:700;cursor:pointer}
.mf-pk-use:disabled{opacity:.45;cursor:not-allowed}
.mf-pk-foot{display:flex;justify-content:flex-end;gap:.5rem;padding:.75rem 1.25rem;border-top:1px solid #e7e5e4;background:#fafaf9}
.mf-pk-close{padding:.5rem 1rem;border:1px solid #d6d3d1;border-radius:10px;background:#fff;font-size:.8rem;font-weight:600;cursor:pointer}
.mf-pk-field{display:flex;align-items:center;gap:.5rem;flex-wrap:wrap;width:100%;min-width:0}
.mf-pk-open{display:inline-flex;flex:none;align-items:center;gap:.35rem;padding:.5rem .8rem;border:1px solid #0f766e;border-radius:10px;background:#f0fdfa;color:#0f766e;font-size:.78rem;font-weight:700;white-space:nowrap;cursor:pointer}
.mf-pk-open:hover{background:#ccfbf1}
.mf-pk-open .material-symbols-outlined{font-size:16px;line-height:1}
@media (max-width:720px){.mf-pk-body{grid-template-columns:1fr}.mf-pk-side{order:-1}}
</style>

<dialog id="mfMediaPicker" aria-labelledby="mfPkTitle">
    <div class="mf-pk-head">
        <div>
            <h2 class="mf-pk-title" id="mfPkTitle"><?= e(trans('admin_media')) ?></h2>
            <p class="mf-pk-sub"><?= e(trans('admin_media_picker_desc')) ?></p>
        </div>
        <button type="button" class="mf-pk-x" data-mf-pk-close aria-label="<?= e(trans('admin_media_picker_close')) ?>">&times;</button>
    </div>
    <div class="mf-pk-search">
        <input type="search" data-mf-pk-search placeholder="<?= e(trans('admin_media_search')) ?>" autocomplete="off">
    </div>
    <div class="mf-pk-filters">
        <select data-mf-pk-folder aria-label="<?= e(trans('admin_media_filter')) ?>">
            <option value="all"><?= e(trans('admin_media_all')) ?></option>
            <option value="uploads"><?= e(trans('admin_media_uploads')) ?></option>
            <option value="products"><?= e(trans('admin_media_products')) ?></option>
            <option value="categories"><?= e(trans('admin_media_categories')) ?></option>
            <option value="other"><?= e(trans('admin_media_other')) ?></option>
        </select>
        <select data-mf-pk-date aria-label="<?= e(trans('admin_media_all_dates')) ?>">
            <option value="all"><?= e(trans('admin_media_all_dates')) ?></option>
        </select>
        <button type="button" class="mf-pk-tool" data-mf-pk-upload>
            <span class="material-symbols-outlined" style="font-size:16px">upload</span>
            <?= e(trans('admin_media_add_new')) ?>
        </button>
        <input type="file" data-mf-pk-file multiple hidden accept="image/png,image/jpeg,image/gif,image/webp,image/svg+xml">
    </div>
    <div class="mf-pk-tools">
        <button type="button" class="mf-pk-tool" data-mf-pk-selectall><?= e(trans('admin_media_bulk_select')) ?></button>
        <button type="button" class="mf-pk-tool is-danger" data-mf-pk-delete disabled><?= e(trans('admin_media_bulk_delete')) ?></button>
        <span class="mf-pk-note" data-mf-pk-note></span>
    </div>
    <div class="mf-pk-body">
        <div class="mf-pk-grid" data-mf-pk-grid>
            <p class="mf-pk-status" data-mf-pk-status><?= e(trans('admin_media_picker_loading')) ?></p>
        </div>
        <aside class="mf-pk-side">
            <div class="mf-pk-preview" data-mf-pk-preview><?= e(trans('admin_media_picker_none')) ?></div>
            <div class="mf-pk-name" data-mf-pk-name></div>
            <div class="mf-pk-info" data-mf-pk-info></div>
            <button type="button" class="mf-pk-use" data-mf-pk-use disabled><?= e(trans('admin_media_picker_use')) ?></button>
        </aside>
    </div>
    <div class="mf-pk-foot">
        <button type="button" class="mf-pk-close" data-mf-pk-close><?= e(trans('admin_media_picker_close')) ?></button>
    </div>
</dialog>

<script>
(function () {
    var endpoint = <?= json_encode($mediaPickerUrl) ?>;
    var deleteEndpoint = <?= json_encode(locale_url('/mf-dashboard/media/delete')) ?>;
    var uploadEndpoint = <?= json_encode(locale_url('/mf-dashboard/media/upload')) ?>;
    var csrf = <?= json_encode(csrf_token()) ?>;
    var text = <?= json_encode([
        'button'    => trans('admin_media_picker_button'),
        'empty'     => trans('admin_media_picker_empty'),
        'loading'   => trans('admin_media_picker_loading'),
        'none'      => trans('admin_media_picker_none'),
        'failed'    => trans('admin_media_picker_failed'),
        'selectAll' => trans('admin_media_bulk_select'),
        'selected'  => trans('admin_media_selected'),
        'confirm'   => trans('admin_media_bulk_confirm'),
        'deleted'   => trans('admin_media_bulk_deleted'),
        'deleteErr' => trans('admin_media_delete_error'),
        'uploading' => trans('admin_media_uploading'),
        'uploaded'  => trans('admin_media_uploaded'),
        'uploadErr' => trans('admin_media_upload_error'),
        'allDates'  => trans('admin_media_all_dates'),
    ]) ?>;

    var dialog = document.getElementById('mfMediaPicker');
    if (!dialog || typeof dialog.showModal !== 'function') { return; }

    var grid      = dialog.querySelector('[data-mf-pk-grid]');
    var statusEl  = dialog.querySelector('[data-mf-pk-status]');
    var searchEl  = dialog.querySelector('[data-mf-pk-search]');
    var previewEl = dialog.querySelector('[data-mf-pk-preview]');
    var nameEl    = dialog.querySelector('[data-mf-pk-name]');
    var infoEl    = dialog.querySelector('[data-mf-pk-info]');
    var useBtn    = dialog.querySelector('[data-mf-pk-use]');
    var selectAllBtn = dialog.querySelector('[data-mf-pk-selectall]');
    var deleteBtn    = dialog.querySelector('[data-mf-pk-delete]');
    var noteEl       = dialog.querySelector('[data-mf-pk-note]');
    var folderSel    = dialog.querySelector('[data-mf-pk-folder]');
    var dateSel      = dialog.querySelector('[data-mf-pk-date]');
    var uploadBtn    = dialog.querySelector('[data-mf-pk-upload]');
    var fileInput    = dialog.querySelector('[data-mf-pk-file]');

    var images   = null;
    var selected = null;
    var target   = null;
    var marked   = [];

    function note(message, isError) {
        noteEl.textContent = message || '';
        noteEl.className = 'mf-pk-note' + (isError ? ' is-error' : '');
    }

    function updateTools() {
        deleteBtn.disabled = marked.length === 0;
        if (marked.length > 0) {
            note(text.selected.replace('{n}', marked.length));
        }
        var visible = visibleImages();
        selectAllBtn.disabled = visible.length === 0;
    }

    function setStatus(message) {
        grid.querySelectorAll('.mf-pk-item').forEach(function (node) { node.remove(); });
        var p = document.createElement('p');
        p.className = 'mf-pk-status';
        p.setAttribute('data-mf-pk-status', '');
        p.textContent = message;
        grid.appendChild(p);
        statusEl = p;
    }

    function visibleImages() {
        var query = (searchEl.value || '').trim().toLowerCase();
        var folder = folderSel.value;
        var month = dateSel.value;
        return (images || []).filter(function (image) {
            return (folder === 'all' || image.folder === folder)
                && (month === 'all' || image.month === month)
                && (query === '' || image.name.toLowerCase().indexOf(query) !== -1);
        });
    }

    function populateDates() {
        var months = {};
        (images || []).forEach(function (image) {
            if (image.month) { months[image.month] = true; }
        });
        var current = dateSel.value;
        dateSel.innerHTML = '';
        var all = document.createElement('option');
        all.value = 'all';
        all.textContent = text.allDates;
        dateSel.appendChild(all);
        Object.keys(months).sort().reverse().forEach(function (value) {
            var opt = document.createElement('option');
            opt.value = value;
            var d = new Date(value + '-01');
            opt.textContent = isNaN(d.getTime()) ? value : d.toLocaleString(undefined, { month: 'long', year: 'numeric' });
            dateSel.appendChild(opt);
        });
        if (Array.prototype.some.call(dateSel.options, function (o) { return o.value === current; })) {
            dateSel.value = current;
        }
    }

    function render() {
        var list = visibleImages();

        grid.querySelectorAll('.mf-pk-item, [data-mf-pk-status]').forEach(function (node) { node.remove(); });

        if (list.length === 0) {
            var empty = document.createElement('p');
            empty.className = 'mf-pk-status';
            empty.textContent = images === null ? text.loading : text.empty;
            grid.appendChild(empty);
            updateTools();
            return;
        }

        list.forEach(function (image) {
            var button = document.createElement('button');
            button.type = 'button';
            var isMarked = marked.indexOf(image.path) !== -1;
            button.className = 'mf-pk-item'
                + (selected && selected.url === image.url ? ' is-active' : '')
                + (isMarked ? ' is-checked' : '');
            button.title = image.name;

            var img = document.createElement('img');
            img.src = image.url;
            img.alt = image.name;
            img.loading = 'lazy';
            // Inline sizes: no outside stylesheet rule can squash the thumbnail.
            img.style.cssText = 'position:absolute;top:0;left:0;display:block;box-sizing:border-box;'
                + 'width:100%;height:100%;padding:6px;object-fit:contain;object-position:center;'
                + 'background:#fff;max-width:none;max-height:none;';
            button.style.cssText = 'position:relative;display:block;box-sizing:border-box;'
                + 'width:100%;height:96px;margin:0;padding:0;border:2px solid #e7e5e4;'
                + 'border-radius:12px;background:#fff;overflow:hidden;cursor:pointer;';
            button.appendChild(img);

            var label = document.createElement('b');
            label.textContent = image.name;
            button.appendChild(label);

            var check = document.createElement('span');
            check.className = 'mf-pk-check';
            check.setAttribute('role', 'checkbox');
            check.setAttribute('aria-checked', isMarked ? 'true' : 'false');
            check.setAttribute('title', image.name);
            var tick = document.createElement('span');
            tick.className = 'material-symbols-outlined';
            tick.textContent = 'check';
            check.appendChild(tick);
            check.addEventListener('click', function (event) {
                event.preventDefault();
                event.stopPropagation();
                var at = marked.indexOf(image.path);
                if (at === -1) { marked.push(image.path); } else { marked.splice(at, 1); }
                render();
            });
            button.appendChild(check);

            button.addEventListener('click', function () {
                selected = image;
                useBtn.disabled = false;
                nameEl.textContent = image.name;
                infoEl.textContent = image.type + ' · ' + image.size + ' · ' + image.date;
                previewEl.textContent = '';
                var picture = document.createElement('img');
                picture.src = image.url;
                picture.alt = image.name;
                previewEl.appendChild(picture);
                render();
            });

            grid.appendChild(button);
        });

        updateTools();
    }

    function resetPanel() {
        useBtn.disabled = true;
        nameEl.textContent = '';
        infoEl.textContent = '';
        previewEl.textContent = text.none;
    }

    function load(force) {
        if (images !== null && !force) {
            render();
            return;
        }
        setStatus(text.loading);
        fetch(endpoint, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then(function (response) {
                if (!response.ok) { throw new Error('HTTP ' + response.status); }
                return response.json();
            })
            .then(function (data) {
                images = Array.isArray(data.images) ? data.images : [];
                populateDates();
                render();
            })
            .catch(function () {
                setStatus(text.failed);
            });
    }

    function open(input) {
        target = input;
        selected = null;
        marked = [];
        searchEl.value = '';
        resetPanel();
        note('');
        dialog.showModal();
        load();
    }

    selectAllBtn.addEventListener('click', function () {
        var visible = visibleImages();
        var allMarked = visible.length > 0 && visible.every(function (image) {
            return marked.indexOf(image.path) !== -1;
        });
        if (allMarked) {
            marked = marked.filter(function (path) {
                return !visible.some(function (image) { return image.path === path; });
            });
        } else {
            visible.forEach(function (image) {
                if (marked.indexOf(image.path) === -1) { marked.push(image.path); }
            });
        }
        note('');
        render();
    });

    deleteBtn.addEventListener('click', async function () {
        if (marked.length === 0) { return; }
        if (typeof window.mfConfirm !== 'function') {
            note(text.deleteErr, true);
            return;
        }
        deleteBtn.disabled = true;
        var confirmed = await window.mfConfirm(text.confirm);
        if (!confirmed) {
            deleteBtn.disabled = marked.length === 0;
            return;
        }

        var paths = marked.slice();
        var body = new FormData();
        body.append('_token', csrf);
        paths.forEach(function (path) { body.append('image_path[]', path); });

        fetch(deleteEndpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            body: body
        })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                images = (images || []).filter(function (image) {
                    return paths.indexOf(image.path) === -1;
                });
                marked = [];
                if (selected && paths.indexOf(selected.path) !== -1) {
                    selected = null;
                    resetPanel();
                }
                render();
                var removed = data && typeof data.deleted !== 'undefined' ? Number(data.deleted) : paths.length;
                note((data && data.message) || text.deleted.replace('{n}', removed), removed === 0);
                deleteBtn.disabled = true;
            })
            .catch(function () {
                deleteBtn.disabled = false;
                note(text.deleteErr, true);
            });
    });

    useBtn.addEventListener('click', function () {
        if (!selected || !target) { return; }
        useBtn.disabled = true;
        fetch(selected.url, { credentials: 'same-origin' })
            .then(function (response) {
                if (!response.ok) { throw new Error('HTTP ' + response.status); }
                return response.blob();
            })
            .then(function (blob) {
                var file = new File([blob], selected.name, { type: blob.type || 'image/jpeg', lastModified: Date.now() });
                var transfer = new DataTransfer();
                transfer.items.add(file);
                target.files = transfer.files;
                target.dispatchEvent(new Event('change', { bubbles: true }));
                dialog.close();
            })
            .catch(function () {
                useBtn.disabled = false;
                infoEl.textContent = text.failed;
            });
    });

    searchEl.addEventListener('input', render);
    folderSel.addEventListener('change', render);
    dateSel.addEventListener('change', render);

    uploadBtn.addEventListener('click', function () { fileInput.click(); });
    fileInput.addEventListener('change', function () {
        if (!fileInput.files || !fileInput.files.length) { return; }
        uploadBtn.disabled = true;
        var label = uploadBtn.innerHTML;
        uploadBtn.innerHTML = text.uploading;
        var body = new FormData();
        body.append('_token', csrf);
        Array.prototype.forEach.call(fileInput.files, function (file) {
            body.append('files[]', file);
        });
        fetch(uploadEndpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            body: body
        })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                fileInput.value = '';
                uploadBtn.disabled = false;
                uploadBtn.innerHTML = label;
                if (data && data.ok) {
                    note((data.message || text.uploaded).replace('{n}', data.uploaded || 0));
                    images = null;
                    load(true);
                } else {
                    note((data && data.message) || text.uploadErr, true);
                }
            })
            .catch(function () {
                fileInput.value = '';
                uploadBtn.disabled = false;
                uploadBtn.innerHTML = label;
                note(text.uploadErr, true);
            });
    });

    dialog.querySelectorAll('[data-mf-pk-close]').forEach(function (button) {
        button.addEventListener('click', function () { dialog.close(); });
    });
    dialog.addEventListener('click', function (event) {
        if (event.target === dialog) { dialog.close(); }
    });

    function enhance(input) {
        if (input.dataset.mfMediaReady === '1' || input.multiple) { return; }
        if (input.hasAttribute('data-no-media-picker')) { return; }
        var accept = (input.getAttribute('accept') || '').toLowerCase();
        if (accept !== '' && accept.indexOf('image') === -1) { return; }
        input.dataset.mfMediaReady = '1';

        var wrap = document.createElement('div');
        wrap.className = 'mf-pk-field';
        input.parentNode.insertBefore(wrap, input);
        wrap.appendChild(input);
        input.style.flex = '1 1 12rem';
        input.style.width = 'auto';
        input.style.minWidth = '0';

        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'mf-pk-open';
        var icon = document.createElement('span');
        icon.className = 'material-symbols-outlined';
        icon.textContent = 'perm_media';
        var label = document.createElement('span');
        label.textContent = text.button;
        button.appendChild(icon);
        button.appendChild(label);
        button.addEventListener('click', function () { open(input); });

        wrap.appendChild(button);
    }

    function scan() {
        document.querySelectorAll('input[type="file"]').forEach(enhance);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', scan);
    } else {
        scan();
    }
})();
</script>
