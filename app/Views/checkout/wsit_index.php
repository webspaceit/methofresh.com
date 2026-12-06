<?php
$grandTotal = $subtotal - $discount + $shipping;

// Details the visitor typed before being asked to sign in win over the saved
// profile, so the form is not thrown away. The e-mail always comes from the
// account once signed in — it is the customer's identity.
$pending = $pending ?? [];
$pendingVal = static function (string $key) use ($pending): string {
    $v = trim((string)($pending[$key] ?? ''));
    return $v;
};
$defaultName = $pendingVal('name') !== ''
    ? $pendingVal('name')
    : ($user ? user_display_name($user) : '');
$defaultEmail = $user['email'] ?? '';
$defaultPhone = $pendingVal('phone') !== '' ? $pendingVal('phone') : (string)($user['phone'] ?? '');
$defaultAddress = $pendingVal('address') !== '' ? $pendingVal('address') : (string)($user['address'] ?? '');
$defaultPostal = $pendingVal('postal_code') !== '' ? $pendingVal('postal_code') : (string)($user['postal_code'] ?? '');
$defaultNotes = $pendingVal('notes');
$cities = checkout_cities(); // [] (cleared in dashboard) = text-input fallback

// The saved city is stored in the spelling the customer used last time, while
// the <select> options follow the current locale. Translate "Dhaka" ↔ "ঢাকা"
// before matching, otherwise the stored English value is appended to a Bengali
// list as a second, Latin option (and shipped options/handlers had to guess).
//
// Priority: an in-progress form value beats everything (the customer is mid
// correction), then the saved profile city, then a best-effort guess from the
// visitor's IP so a first-time customer lands on their own district.
$enteredCity = $pendingVal('city') !== '' ? $pendingVal('city') : (string)($user['city'] ?? '');
if ($enteredCity === '') {
    $enteredCity = checkout_city_from_ip();
}
$defaultCity = checkout_city_label($enteredCity);

// ---- Delivery methods (conditional by locality + cart weight) -------------
// The payload below drives a client-side preview (availability per city,
// charge = first kg + per_kg × extra kg); the POST handler recomputes everything
// server-side and is authoritative.
$shippingCfg = $shippingCfg ?? shipping_config();
$shippingWeight = $shippingWeight ?? cart_total_weight();
$shipJsMethods = [];
$shipInitialId = '';
if (!empty($shippingCfg['enabled'])) {
    foreach ((array)$shippingCfg['methods'] as $sm) {
        if (empty($sm['enabled'])) {
            continue;
        }
        if ($shipInitialId === '') {
            $shipInitialId = $sm['id'];
        }
        $shipJsMethods[] = [
            'id'      => $sm['id'],
            'name'    => shipping_method_name($sm),
            'base'    => (float)$sm['base'],
            'perKg'   => (float)$sm['per_kg'],
            'areas'   => (string)$sm['areas'],
            'exclude' => (string)$sm['exclude'],
        ];
    }
}
// Per-line state for the quantity steppers in the order summary: the price and
// unit weight of each cart line let the preview recompute subtotal and cart
// weight after a quantity change without reloading (which would throw away
// whatever the customer already typed into the form).
$lineQuantities = [];
$linePrices = [];
$lineWeights = [];
$lineStocks = [];
$lineVariants = [];
$lineVariantIds = [];
foreach ((array)$cart as $cartKey => $cartItem) {
    $k = (string)($cartItem['key'] ?? $cartKey);
    $lineQuantities[$k] = max(1, (int)($cartItem['quantity'] ?? 1));
    $linePrices[$k] = (float)($cartItem['current_price'] ?? 0);
    $lineWeights[$k] = (float)($cartItem['weight'] ?? 0);
    $lineStocks[$k] = (int)($cartItem['stock'] ?? 0);
    $lineVariantIds[$k] = (int)($cartItem['variant_id'] ?? 0);
    // Sizes of this line's product, for the summary's size picker.
    $lineVariants[$k] = array_map(
        static fn(array $size): array => [
            'id'    => (int)$size['id'],
            'label' => variant_label($size),
            'price' => format_price((float)price_display($size)['current']),
        ],
        product_sizes((int)($cartItem['product_id'] ?? 0))
    );
}

$shipPayload = [
    'enabled'     => $shipJsMethods !== [],
    'methods'     => $shipJsMethods,
    'freeOver'    => (float)$shippingCfg['free_over'],
    'subtotal'    => (float)$subtotal,
    'discount'    => (float)$discount,
    'weight'      => (float)$shippingWeight,
    'initialId'   => $shipInitialId,
    'initialCity' => (string)$defaultCity,
    'initialAddress' => (string)$defaultAddress,
    'cityAlts'    => checkout_city_alts(),
    'isBn'        => app_locale() === 'bn',
    'freeText'    => trans('shipping_free'),
    // Breakdown wording + the pieces the summary needs to stay in sync.
    'firstKg'       => trans('ship_first_kg'),
    'kgUnit'        => trans('ship_kg'),
    'discountRatio' => (float)$subtotal > 0 ? round((float)$discount / (float)$subtotal, 6) : 0.0,
    'quantities'    => $lineQuantities,
    'itemPrices'    => $linePrices,
    'itemWeights'   => $lineWeights,
    'itemStocks'    => $lineStocks,
    'variants'      => $lineVariants,
    'variantIds'    => $lineVariantIds,
    'updateUrl'     => locale_url('/cart/update'),
    'variantUrl'    => locale_url('/cart/variant'),
    'csrf'          => csrf_token(),
];
$shipJson = json_encode($shipPayload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$shipSection = $shipJsMethods !== [];
$pixelCurrency = app_locale() === 'bn' ? 'BDT' : 'USD';
?>
<?php if (facebook_pixel_enabled() && facebook_pixel_event_enabled('initiate_checkout')): ?>
<script>
(function () {
    if (typeof fbq !== 'function') return;
    const items = [];
    <?php foreach ($cart as $item): ?>
    items.push({
        id: '<?= e($item['product_id']) ?>',
        name: '<?= e($item['name']) ?>',
        quantity: <?= (int)$item['quantity'] ?>,
        price: <?= (float)$item['current_price'] ?>,
    });
    <?php endforeach; ?>
    fbq('track', 'InitiateCheckout', {
        currency: '<?= e($pixelCurrency) ?>',
        value: <?= (float)($subtotal - $discount + $shipping) ?>,
        content_type: 'product',
        contents: items.map(i => ({ id: String(i.id), quantity: i.price > 0 ? i.quantity : 1 })),
    });
})();
</script>
<?php endif; ?>
<script>
// Checkout delivery-method state: city-aware availability + charge preview,
// mirroring shipping_city_matches()/shipping_method_charge() on the server.
function checkoutShip(p) {
    const bnDigits = '০১২৩৪৫৬৭৮৯';
    return {
        loading: false,
        shipCity: p.initialCity || '',
        shipSel: p.initialId || '',
        shipNone: false,
        // Address text as typed by the customer. When the city changes, the
        // old city label is stripped from the end (if we appended it earlier)
        // and the new city is appended, so the address always names the
        // delivery city without duplicating it.
        addrValue: p.initialAddress || '',
        _addrCity: p.initialCity || '',
        // Order-summary state: quantity per cart line, plus the money it feeds.
        quantities: Object.assign({}, p.quantities || {}),
        // Chosen size per cart line, so a size switch keeps its menu in sync.
        variantSel: Object.assign({}, p.variantIds || {}),
        subtotal: Number(p.subtotal) || 0,
        discount: Number(p.discount) || 0,
        qtyBusy: false,
        init() {
            // A city change re-picks the best method for the new locality;
            // manual radio clicks keep their choice until the city changes.
            this.$watch('shipCity', () => { this.shipRecalc(true); this.syncAddressCity(); });
            this.$watch('shipSel', () => this.shipRecalc());
            this.shipRecalc(true);
            this.syncAddressCity();
        },
        // Keep the address ending with the selected city.
        syncAddressCity() {
            const city = String(this.shipCity || '').trim();
            let addr = String(this.addrValue || '').trim();
            const prev = String(this._addrCity || '').trim();

            // Remove a previously auto-appended city from the tail.
            if (prev !== '' && addr.toLowerCase().endsWith(prev.toLowerCase())) {
                addr = addr.slice(0, addr.length - prev.length).replace(/[,،\s]+$/, '').trim();
            }

            // Append the new city (unless it already appears in the address).
            if (city !== '' && addr.toLowerCase().indexOf(city.toLowerCase()) === -1) {
                addr = addr === '' ? city : addr + ', ' + city;
            } else if (city !== '') {
                addr = addr === '' ? city : addr;
            }

            this.addrValue = addr;
            this._addrCity = city;
        },
        _kw(s) {
            return String(s || '').split(',').map(x => x.trim().toLowerCase()).filter(Boolean);
        },
        _mById(id) {
            return p.methods.find(m => m.id === id) || null;
        },
        shipAvail(id) {
            const m = this._mById(id);
            if (!m || !p.enabled) return false;
            // Keywords match the selected city AND its counterpart spelling
            // from the dropdown list — a "ঢাকা" area keyword hits city "Dhaka".
            const alts = (p.cityAlts && p.cityAlts[this.shipCity]) || [];
            const hay = [String(this.shipCity || '').trim()].concat(alts).join(' ').toLowerCase();
            const areas = this._kw(m.areas);
            const excl = this._kw(m.exclude);
            if (areas.length && !areas.some(k => hay.indexOf(k) !== -1)) return false;
            if (excl.length && excl.some(k => hay.indexOf(k) !== -1)) return false;
            return true;
        },
        // Cart weight from the live quantities — mirrors cart_total_weight():
        // unit weight × quantity, a line counting at least once.
        weightKg() {
            let w = 0;
            for (const key in this.quantities) {
                const unit = Number((p.itemWeights && p.itemWeights[key]) || 0);
                const qty = Math.max(1, Number(this.quantities[key]) || 1);
                w += unit * qty;
            }
            return Math.round(w * 1000) / 1000;
        },
        lineTotal(key) {
            const price = Number((p.itemPrices && p.itemPrices[key]) || 0);
            return Math.round(price * (Number(this.quantities[key]) || 0) * 100) / 100;
        },
        // Plain number in the current locale's digits (no currency).
        fmtQty(v) {
            const s = String(Math.round(Number(v) * 100) / 100);
            return p.isBn ? s.replace(/[0-9]/g, (d) => bnDigits[Number(d)]) : s;
        },
        // Currency for the breakdown line — "১২০ টাকা" / "৳120", matching
        // shipping_breakdown() on the server.
        shipMoney(v) {
            const s = String(Math.round(Number(v) * 100) / 100);
            return p.isBn ? this.fmtQty(v) + ' টাকা' : '৳' + s;
        },
        // "প্রথম কেজি ১২০ টাকা + ৩ কেজি × ২০ টাকা" — why the option costs what
        // it costs. Empty when the free-delivery threshold applies.
        shipBreakdown(id) {
            const m = this._mById(id);
            if (!m) return '';
            if (p.freeOver > 0 && this.subtotal >= p.freeOver) return '';
            let out = p.firstKg + ' ' + this.shipMoney(m.base);
            const extra = Math.max(0, this.weightKg() - 1);
            if (extra > 0) {
                out += ' + ' + this.fmtQty(extra) + ' ' + p.kgUnit + ' × ' + this.shipMoney(m.perKg);
            }
            return out;
        },
        // Quantity stepper: posts one line's new quantity and keeps the page
        // (and everything already typed into the form) in place. The plain form
        // submit is the no-JS fallback, so the markup works either way.
        setQty(key, qty) {
            qty = Math.max(1, Math.round(Number(qty) || 1));
            const stock = Number((p.itemStocks && p.itemStocks[key]) || 0);
            if (stock > 0) qty = Math.min(qty, stock);
            if (this.qtyBusy || qty === Number(this.quantities[key] || 0)) return;
            this.qtyBusy = true;

            const body = new FormData();
            body.append('_token', p.csrf || '');
            body.append('return_to', 'checkout');
            body.append('quantity[' + key + ']', String(qty));

            fetch(p.updateUrl, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body,
                credentials: 'same-origin',
            })
                .then(r => r.json())
                .then(data => {
                    if (!data || !data.ok) return;
                    this.applyCart(data.cart);
                })
                .catch(() => {})
                .finally(() => { this.qtyBusy = false; });
        },
        // Size switch on a summary line: the server re-prices the line and
        // this page updates in place, so the billing form keeps its values.
        setVariant(key, variantId) {
            variantId = Number(variantId) || 0;
            if (this.qtyBusy || !variantId) return;
            this.qtyBusy = true;

            const body = new FormData();
            body.append('_token', p.csrf || '');
            body.append('key', key);
            body.append('variant_id', String(variantId));

            fetch(p.variantUrl, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body,
                credentials: 'same-origin',
            })
                .then(r => r.json())
                .then(data => {
                    if (!data || !data.ok) {
                        this.notify(false, data && data.message);
                        return;
                    }
                    // Every line comes back re-priced: update the flat maps the
                    // summary reads (unit price, weight, stock) before
                    // applyCart() recomputes totals, discount and shipping.
                    (data.cart.items || []).forEach((it) => {
                        p.itemPrices[it.key] = Number(it.price) || 0;
                        p.itemWeights[it.key] = Number(it.weight) || 0;
                        p.itemStocks[it.key] = Number(it.stock) || 0;
                        this.variantSel[it.key] = Number(it.variant_id) || 0;
                    });
                    this.applyCart(data.cart);
                })
                .catch(() => {})
                .finally(() => { this.qtyBusy = false; });
        },
        // A line's unit price as last returned by the cart endpoints.
        linePrice(key) {
            return this.shipFmt(Number((p.itemPrices && p.itemPrices[key]) || 0));
        },
        // Storefront toast, used when a size switch is refused.
        notify(ok, message) {
            if (!message || !window.Alpine || typeof window.Alpine.$data !== 'function') return;
            try { window.Alpine.$data(document.body).showToast(ok, message); } catch (e) {}
        },
        applyCart(cart) {
            if (!cart) return;
            const next = {};
            (cart.items || []).forEach((it) => { next[it.key] = Number(it.quantity) || 1; });
            this.quantities = next;
            this.subtotal = Number(cart.subtotal) || 0;
            this.discount = Math.round(this.subtotal * Number(p.discountRatio || 0) * 100) / 100;
            this.shipRecalc(true);
            // Header badge / drawer live in the page-wide store component.
            if (window.Alpine && typeof window.Alpine.$data === 'function') {
                try { window.Alpine.$data(document.body).applyCart(cart); } catch (e) {}
            }
        },
        shipCharge(m) {
            if (!m) return 0;
            if (p.freeOver > 0 && this.subtotal >= p.freeOver) return 0;
            const v = Math.round((Number(m.base) + Number(m.perKg) * Math.max(0, this.weightKg() - 1)) * 100) / 100;
            return v < 0 ? 0 : v;
        },
        shipFmt(v) {
            const s = Number(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            if (p.isBn) return s.replace(/[0-9]/g, (d) => bnDigits[Number(d)]) + ' টাকা';
            return '৳' + s;
        },
        shipLabel(id) {
            const c = this.shipCharge(this._mById(id));
            return c > 0 ? this.shipFmt(c) : p.freeText;
        },
        // The option names the customer's own district ("মানিকগঞ্জ") rather
        // than the admin's zone label ("ঢাকা শহরের বাইরে"), which reads as a
        // wrong address to someone ordering outside Dhaka. Until a district is
        // chosen the zone name is the only thing there is to show.
        shipOptionLabel(id) {
            const city = String(this.shipCity || '').trim();
            if (city !== '') return city;
            const m = this._mById(id);
            return m ? m.name : '';
        },
        // Most specific available method for the current city: methods
        // positively targeted at a locality (areas match) win, then methods
        // filtered with exclude, then "everywhere" methods; ties keep config
        // order. With no city chosen yet, an "everywhere" method wins.
        _bestMethod(avail) {
            const known = String(this.shipCity || '').trim() !== '';
            const rank = (m) => {
                const targeted = this._kw(m.areas).length > 0;
                const filtered = this._kw(m.exclude).length > 0;
                if (!known) return (!targeted && !filtered) ? 1 : 0;
                if (targeted) return 2;
                if (filtered) return 1;
                return 0;
            };
            let best = avail[0];
            let bestRank = -1;
            for (const m of avail) {
                const r = rank(m);
                if (r > bestRank) {
                    best = m;
                    bestRank = r;
                }
            }
            return best;
        },
        shipRecalc(reselect) {
            const avail = p.methods.filter(m => this.shipAvail(m.id));
            this.shipNone = p.enabled && p.methods.length > 0 && avail.length === 0;
            if (reselect || !avail.some(m => m.id === this.shipSel)) {
                this.shipSel = avail.length ? this._bestMethod(avail).id : '';
            }
            const charge = avail.length ? this.shipCharge(this._mById(this.shipSel)) : 0;

            const shipEl = document.getElementById('sum-ship');
            if (shipEl) {
                shipEl.textContent = charge > 0 ? this.shipFmt(charge) : p.freeText;
                shipEl.className = charge > 0 ? 'font-semibold' : 'font-semibold text-green-600';
            }
            const totalEl = document.getElementById('sum-total');
            if (totalEl) {
                totalEl.textContent = this.shipFmt(this.subtotal - this.discount + charge);
            }
        }
    };
}
</script>
<section class="max-w-7xl mx-auto px-4 py-8">
    <nav class="text-xs text-stone-400 mb-6">
        <a href="<?= e(locale_url('/')) ?>" class="hover:text-brand-700"><?= e(trans('nav_home')) ?></a>
        <span> / </span>
        <a href="<?= e(locale_url('/cart')) ?>" class="hover:text-brand-700"><?= e(trans('nav_cart')) ?></a>
        <span> / </span>
        <span class="text-stone-600"><?= e(trans('checkout')) ?></span>
    </nav>

    <h1 class="text-2xl sm:text-3xl font-extrabold text-brand-800 mb-6"><?= e(trans('checkout')) ?></h1>

    <!-- One Alpine component spans the form and the summary, so the quantity
         steppers can recompute the totals and the delivery charge in place. -->
    <div class="grid lg:grid-cols-[1fr,380px] gap-8 items-start" x-data='checkoutShip(<?= $shipJson ?>)'>

        <!-- Billing form -->
        <form method="post" action="<?= e(locale_url('/checkout')) ?>" @submit="loading = true" class="bg-card rounded-2xl border border-honey-600/15 p-5 sm:p-6">
            <?= csrf_field() ?>

            <h2 class="font-bold text-lg mb-4"><?= e(trans('billing_details')) ?></h2>

            <div class="grid sm:grid-cols-2 gap-4">
                <div class="sm:col-span-2">
                    <label class="text-xs font-semibold text-stone-500"><?= e(trans('full_name')) ?> *</label>
                    <input type="text" name="name" value="<?= e($defaultName) ?>" required
                           class="mt-1 w-full rounded-xl border border-honey-600/15 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
                </div>
                <div>
                    <label class="text-xs font-semibold text-stone-500"><?= e(trans('email')) ?> *</label>
                    <?php if ($user): ?>
                    <input type="email" name="email" value="<?= e($defaultEmail) ?>" required readonly
                           class="mt-1 w-full rounded-xl border border-honey-600/15 bg-stone-50 px-3.5 py-2.5 text-sm text-stone-600 cursor-not-allowed">
                    <p class="mt-1 text-xs text-stone-500"><?= e(trans('checkout_email_from_account')) ?></p>
                    <?php else: ?>
                    <input type="email" name="email" value="<?= e($defaultEmail) ?>" required
                           class="mt-1 w-full rounded-xl border border-honey-600/15 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
                    <p class="mt-1 text-xs text-stone-500">
                        <?= e(trans('checkout_have_account')) ?>
                        <a href="<?= e(locale_url('/login?redirect=' . urlencode('/checkout'))) ?>"
                           class="font-semibold text-brand-700 hover:underline"><?= e(trans('sign_in')) ?></a>
                    </p>
                    <?php endif; ?>
                </div>
                <div>
                    <label class="text-xs font-semibold text-stone-500"><?= e(trans('phone')) ?> *</label>
                    <input type="tel" name="phone" value="<?= e($defaultPhone) ?>" required placeholder="+8801XXXXXXXXX"
                           class="mt-1 w-full rounded-xl border border-honey-600/15 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
                </div>
                <div class="sm:col-span-2">
                    <label class="text-xs font-semibold text-stone-500"><?= e(trans('address')) ?> *</label>
                    <input type="text" name="address" value="<?= e($defaultAddress) ?>" required
                           x-model="addrValue" x-ref="addrInput"
                           class="mt-1 w-full rounded-xl border border-honey-600/15 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
                    <p class="mt-1 text-xs text-stone-400"><?= e(trans('address_city_hint')) ?></p>
                </div>
                <div>
                    <label class="text-xs font-semibold text-stone-500"><?= e(trans('city')) ?> *</label>
                    <?php if ($cities !== []): ?>
                    <?php
                    // Option values follow the current locale; a stored profile
                    // city outside the list is appended so its saved value
                    // still shows as selected.
                    $cityOptions = [];
                    foreach ($cities as $c) {
                        $v = app_locale() === 'bn' ? (string)$c['name_bn'] : (string)$c['name_en'];
                        if ($v === '') {
                            $v = (string)$c['name_bn'] !== '' ? (string)$c['name_bn'] : (string)$c['name_en'];
                        }
                        if ($v !== '') {
                            $cityOptions[] = $v;
                        }
                    }
                    $cityExtra = ($defaultCity !== '' && !in_array($defaultCity, $cityOptions, true)) ? $defaultCity : null;
                    ?>
                    <select name="city" required x-model="shipCity"
                            class="mt-1 w-full rounded-xl border border-honey-600/15 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
                        <option value="" disabled <?= $defaultCity === '' ? 'selected' : '' ?>><?= e(trans('city_placeholder')) ?></option>
                        <?php foreach ($cityOptions as $cv): ?>
                        <option value="<?= e($cv) ?>" <?= $defaultCity === $cv ? 'selected' : '' ?>><?= e($cv) ?></option>
                        <?php endforeach; ?>
                        <?php if ($cityExtra !== null): ?>
                        <option value="<?= e($cityExtra) ?>" selected><?= e($cityExtra) ?></option>
                        <?php endif; ?>
                    </select>
                    <?php else: ?>
                    <!-- Dashboard list cleared = free-text fallback -->
                    <input type="text" name="city" value="<?= e($defaultCity) ?>" required x-model="shipCity"
                           class="mt-1 w-full rounded-xl border border-honey-600/15 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
                    <?php endif; ?>
                </div>
                <div>
                    <label class="text-xs font-semibold text-stone-500"><?= e(trans('postal_code')) ?></label>
                    <input type="text" name="postal_code" value="<?= e($defaultPostal) ?>"
                           class="mt-1 w-full rounded-xl border border-honey-600/15 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none">
                </div>
                <div class="sm:col-span-2">
                    <label class="text-xs font-semibold text-stone-500"><?= e(trans('order_notes')) ?></label>
                    <textarea name="notes" rows="3" placeholder="<?= e(trans('notes_placeholder')) ?>"
                              class="mt-1 w-full rounded-xl border border-honey-600/15 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-brand-500 focus:outline-none"><?= e($defaultNotes) ?></textarea>
                </div>
<?php if ($shipSection): ?>
                <!-- Delivery method: availability + charge depend on the city
                     above and the cart weight; recomputed live, re-validated
                     server-side on submit. -->
                <div class="sm:col-span-2">
                    <label class="text-xs font-semibold text-stone-500 mb-2 block"><?= e(trans('delivery_method')) ?></label>
                    <div class="grid sm:grid-cols-2 gap-3">
                        <?php foreach ($shipJsMethods as $sm):
                            $smAlways = trim($sm['areas']) === '' && trim($sm['exclude']) === '';
                            $smFreeOver = (float)$shippingCfg['free_over'];
                            $smCharge = ($smFreeOver > 0 && (float)$subtotal >= $smFreeOver)
                                ? 0.0
                                : round(max(0.0, (float)$sm['base'] + (float)$sm['perKg'] * max(0.0, (float)$shippingWeight - 1)), 2);
                            $smBreak = shipping_breakdown(
                                ['base' => $sm['base'], 'per_kg' => $sm['perKg']],
                                (float)$shippingWeight,
                                (float)$subtotal,
                                $smFreeOver
                            );
                        ?>
                        <label @click="shipSel = '<?= e($sm['id']) ?>'"
                               <?php if (!$smAlways): ?>x-show="shipAvail('<?= e($sm['id']) ?>')" <?php endif; ?>
                               class="flex items-center gap-3 rounded-xl border p-3.5 cursor-pointer transition relative"
                               :class="shipSel === '<?= e($sm['id']) ?>' ? 'border-brand-600 bg-brand-50/60 ring-2 ring-brand-500/20 shadow-xs' : 'border-honey-600/15 bg-card hover:border-brand-400'">
                            <input type="radio" name="shipping_method" value="<?= e($sm['id']) ?>"
                                   x-model="shipSel" <?= $sm['id'] === $shipInitialId ? 'checked' : '' ?>
                                   class="accent-brand-600 shrink-0">
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="min-w-0 truncate text-sm font-bold text-brand-800 leading-tight"
                                       x-text="shipOptionLabel('<?= e($sm['id']) ?>')"><?= e($defaultCity !== '' ? $defaultCity : $sm['name']) ?></p>
                                    <span class="text-sm font-bold text-stone-700 whitespace-nowrap"
                                          x-text="shipLabel('<?= e($sm['id']) ?>')"><?= e($smCharge > 0 ? format_price($smCharge) : trans('shipping_free')) ?></span>
                                </div>
                                <!-- Breakdown as a soft pill: reads as a detail of
                                     the option rather than a second paragraph. -->
                                <span class="mt-1.5 inline-flex max-w-full flex-wrap items-center rounded-full bg-honey-100/60 px-2 py-0.5 text-xs font-medium leading-snug text-stone-700"
                                      x-show="shipBreakdown('<?= e($sm['id']) ?>') !== ''"
                                      x-text="shipBreakdown('<?= e($sm['id']) ?>')"><?= e($smBreak) ?></span>
                            </div>
                        </label>
                        <?php endforeach; ?>
                    </div>
                    <p x-show="shipNone" x-cloak class="text-xs font-semibold text-red-600 mt-2"><?= e(trans('delivery_method_none')) ?></p>
                </div>
<?php endif; ?>
<?php
$paymentMethods = $paymentMethods ?? active_payment_methods();
if (empty($paymentMethods)) {
    $paymentMethods = [
        'cod' => [
            'key' => 'cod',
            'enabled' => true,
            'icon' => '💵',
            'title' => trans('payment_cod'),
            'desc' => '',
            'require_trx' => false,
        ]
    ];
}
$firstMethodKey = array_key_first($paymentMethods);
?>
                <div class="sm:col-span-2" x-data="{ 
                    selectedMethod: '<?= e($firstMethodKey) ?>',
                    copied: false,
                    copyAccount(text) {
                        navigator.clipboard.writeText(text);
                        this.copied = true;
                        setTimeout(() => { this.copied = false }, 2000);
                    }
                }">
                    <label class="text-xs font-semibold text-stone-500 mb-2 block"><?= e(trans('payment_method')) ?> *</label>
                    <div class="grid sm:grid-cols-2 gap-3">
                        <?php foreach ($paymentMethods as $key => $method): ?>
                        <label @click="selectedMethod = '<?= e($key) ?>'"
                               class="flex items-center gap-3 rounded-xl border p-3.5 cursor-pointer transition relative"
                               :class="selectedMethod === '<?= e($key) ?>' ? 'border-brand-600 bg-brand-50/60 ring-2 ring-brand-500/20 shadow-xs' : 'border-honey-600/15 bg-card hover:border-brand-400'">
                            <input type="radio" name="payment_method" value="<?= e($key) ?>"
                                   x-model="selectedMethod"
                                   class="accent-brand-600 shrink-0">
                            <?php $pmIcon = payment_method_icon($method); ?>
                            <?php if ($pmIcon['type'] === 'img'): ?>
                            <img src="<?= e($pmIcon['src']) ?>" alt="<?= e($method['title'] ?? '') ?>" class="w-8 h-8 object-contain shrink-0">
                            <?php else: ?>
                            <span class="text-2xl shrink-0" aria-hidden="true"><?= e($pmIcon['src']) ?></span>
                            <?php endif; ?>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-bold text-brand-800 leading-tight"><?= e($method['title']) ?></p>
                                <?php if (!empty($method['account_type']) && in_array($key, ['bkash', 'nagad', 'rocket'])): ?>
                                    <span class="inline-block mt-0.5 px-2 py-0.5 text-[10px] font-semibold uppercase rounded-md bg-honey-100/40 text-stone-600">
                                        <?= e(trans('type_' . $method['account_type']) ?? $method['account_type']) ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </label>
                        <?php endforeach; ?>
                    </div>

                    <!-- Dynamic Payment Instructions & TrxID Input -->
                    <?php foreach ($paymentMethods as $key => $method): ?>
                    <div x-show="selectedMethod === '<?= e($key) ?>'" x-cloak class="mt-4 rounded-xl border border-honey-600/15 bg-cream/70 p-4 space-y-3 transition">
                        <?php if ($key === 'cod'): ?>
                            <!-- The name is already on the card above, so the
                                 panel only carries the explanation. -->
                            <p class="text-xs text-stone-600 leading-relaxed"><?= e(!empty($method['desc']) ? $method['desc'] : 'Pay with cash upon delivery of your order.') ?></p>
                        <?php elseif (in_array($key, ['bkash', 'nagad', 'rocket'])): ?>
                            <div class="space-y-2.5 text-xs text-stone-600">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <span class="text-xs font-bold text-stone-800"><?= e(trans('payment_send_money_to')) ?></span>
                                    </div>
                                    <?php if (!empty($method['account_no'])): ?>
                                    <div class="flex items-center gap-1.5 bg-card border border-honey-600/15 px-2.5 py-1 rounded-lg">
                                        <span class="font-mono font-bold text-sm text-stone-900 select-all"><?= e($method['account_no']) ?></span>
                                        <button type="button" @click="copyAccount('<?= e($method['account_no']) ?>')" class="text-brand-600 hover:text-brand-800 font-semibold text-[11px] ml-1">
                                            <span x-show="!copied">Copy</span>
                                            <span x-show="copied" class="text-green-600 font-bold" x-cloak>Copied!</span>
                                        </button>
                                    </div>
                                    <?php endif; ?>
                                </div>

                                <?php if (!empty($method['desc'])): ?>
                                <p class="text-xs text-stone-600 bg-card/60 p-2.5 rounded-lg border border-honey-600/15/60 leading-relaxed whitespace-pre-line"><?= e($method['desc']) ?></p>
                                <?php endif; ?>

                                <div class="pt-1">
                                    <label class="block text-xs font-semibold text-stone-700 mb-1">
                                        <?= e(trans('payment_trx_id')) ?> <?= !empty($method['require_trx']) ? '<span class="text-red-500">*</span>' : '<span class="text-stone-400 font-normal">(' . e(trans('optional') ?? 'Optional') . ')</span>' ?>
                                    </label>
                                    <input type="text" name="trx_id"
                                           :disabled="selectedMethod !== '<?= e($key) ?>'"
                                           placeholder="<?= e(trans('payment_trx_id_placeholder')) ?>"
                                           class="w-full rounded-xl border border-honey-600/15 bg-card px-3.5 py-2.5 text-sm font-mono focus:ring-2 focus:ring-brand-500 focus:outline-none">
                                    <p class="text-[11px] text-stone-400 mt-1"><?= e(trans('payment_trx_id_help')) ?></p>
                                </div>
                            </div>
                        <?php elseif ($key === 'bank'): ?>
                            <div class="space-y-3 text-xs text-stone-600">
                                <div class="grid sm:grid-cols-2 gap-2 bg-card p-3 rounded-xl border border-honey-600/15 text-xs">
                                    <?php if (!empty($method['bank_name'])): ?>
                                    <div><span class="text-stone-400 block"><?= e(trans('payment_bank_name')) ?>:</span> <span class="font-bold text-stone-800"><?= e($method['bank_name']) ?></span></div>
                                    <?php endif; ?>
                                    <?php if (!empty($method['account_name'])): ?>
                                    <div><span class="text-stone-400 block"><?= e(trans('payment_account_name')) ?>:</span> <span class="font-bold text-stone-800"><?= e($method['account_name']) ?></span></div>
                                    <?php endif; ?>
                                    <?php if (!empty($method['account_no'])): ?>
                                    <div><span class="text-stone-400 block"><?= e(trans('payment_account_number')) ?>:</span> <span class="font-mono font-bold text-stone-900"><?= e($method['account_no']) ?></span></div>
                                    <?php endif; ?>
                                    <?php if (!empty($method['branch_name'])): ?>
                                    <div><span class="text-stone-400 block"><?= e(trans('payment_branch_name')) ?>:</span> <span class="font-bold text-stone-800"><?= e($method['branch_name']) ?></span></div>
                                    <?php endif; ?>
                                    <?php if (!empty($method['routing_no'])): ?>
                                    <div><span class="text-stone-400 block"><?= e(trans('payment_routing_number')) ?>:</span> <span class="font-mono font-bold text-stone-900"><?= e($method['routing_no']) ?></span></div>
                                    <?php endif; ?>
                                </div>

                                <?php if (!empty($method['desc'])): ?>
                                <p class="text-xs text-stone-600 bg-card/60 p-2.5 rounded-lg border border-honey-600/15/60 leading-relaxed whitespace-pre-line"><?= e($method['desc']) ?></p>
                                <?php endif; ?>

                                <div class="pt-1">
                                    <label class="block text-xs font-semibold text-stone-700 mb-1">
                                        <?= e(trans('payment_trx_id')) ?> <?= !empty($method['require_trx']) ? '<span class="text-red-500">*</span>' : '<span class="text-stone-400 font-normal">(' . e(trans('optional') ?? 'Optional') . ')</span>' ?>
                                    </label>
                                    <input type="text" name="trx_id"
                                           :disabled="selectedMethod !== '<?= e($key) ?>'"
                                           placeholder="<?= e(trans('payment_trx_id_placeholder')) ?>"
                                           class="w-full rounded-xl border border-honey-600/15 bg-card px-3.5 py-2.5 text-sm font-mono focus:ring-2 focus:ring-brand-500 focus:outline-none">
                                    <p class="text-[11px] text-stone-400 mt-1"><?= e(trans('payment_trx_id_help')) ?></p>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <p class="mt-4 text-[11px] text-stone-400"><?= e(trans('terms_note')) ?></p>

            <button type="submit"
                    :disabled="loading || shipNone"
                    class="mt-4 w-full rounded-xl bg-brand-600 hover:bg-brand-700 disabled:bg-stone-300 text-white font-bold px-6 py-3.5 text-sm transition shadow-lg shadow-brand-600/20 cursor-pointer disabled:cursor-not-allowed">
                <span x-show="!loading"><?= e(trans('place_order')) ?> →</span>
                <span x-show="loading" x-cloak><?= e(trans('place_order_loading')) ?>...</span>
            </button>
        </form>

        <!-- Summary -->
        <aside class="bg-card rounded-2xl border border-honey-600/15 p-5 lg:sticky lg:top-24">
            <h2 class="font-bold text-lg mb-4"><?= e(trans('order_summary')) ?></h2>
            <div class="space-y-3 max-h-[40vh] overflow-y-auto pr-1">
                <?php foreach ($cart as $cartKey => $item):
                    $cRawKey = (string)($item['key'] ?? $cartKey);
                    $ck = e($cRawKey);
                    $cq = max(1, (int)$item['quantity']);
                    $cStock = (int)($item['stock'] ?? 0);
                    $cSizes = $lineVariants[$cRawKey] ?? [];
                ?>
                <!-- A line merged away by a size switch loses its quantity and hides. -->
                <div class="flex items-center gap-3" x-show="(quantities['<?= $ck ?>'] || 0) > 0">
                    <div class="relative w-14 h-14 rounded-xl overflow-hidden bg-honey-100/40 shrink-0">
                        <img src="<?= e(image_url($item['image'] ?? '', $item['name'] ?? '', 100)) ?>" alt="" class="w-full h-full object-cover">
                        <span class="absolute -top-0 -right-0 inline-flex h-5 w-5 items-center justify-center rounded-full bg-brand-700 text-white text-[9px] font-bold"
                              x-text="fmtQty(quantities['<?= $ck ?>'])"><?= e(format_number($cq)) ?></span>
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-semibold text-stone-800 line-clamp-1"><?= e($item['name']) ?></p>
                        <?php if (count($cSizes) > 1): ?>
                        <!-- Switching the size here re-prices the line without
                             reloading, so the billing form keeps its values. -->
                        <select x-model.number="variantSel['<?= $ck ?>']"
                                @change="setVariant('<?= $ck ?>', variantSel['<?= $ck ?>'])"
                                aria-label="<?= e(trans('choose_size')) ?>"
                                class="mt-0.5 w-full max-w-[12rem] rounded-lg border border-honey-600/20 bg-cream px-2 py-1 text-[11px] font-semibold text-stone-700 focus:border-brand-600 focus:outline-none">
                            <?php foreach ($cSizes as $size): ?>
                            <option value="<?= (int)$size['id'] ?>"><?= e($size['label'] . ' — ' . $size['price']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php elseif (!empty($item['variant_label'])): ?>
                        <p class="text-[11px] font-semibold text-brand-700"><?= e($item['variant_label']) ?></p>
                        <?php endif; ?>
                        <p class="text-xs text-stone-500">
                            <span x-text="linePrice('<?= $ck ?>')"><?= e(format_price((float)$item['current_price'])) ?></span><span
                                x-show="quantities['<?= $ck ?>'] > 1"
                                x-text="' × ' + fmtQty(quantities['<?= $ck ?>'])"
                                <?= $cq > 1 ? '' : 'x-cloak' ?>></span>
                        </p>
                        <!-- Quantity stepper: one line at a time, posted in the
                             background so the billing form keeps its values. -->
                        <form method="post" action="<?= e(locale_url('/cart/update')) ?>"
                              class="mt-1 inline-flex items-center rounded-lg border border-honey-600/20 bg-cream overflow-hidden">
                            <?= csrf_field() ?>
                            <input type="hidden" name="return_to" value="checkout">
                            <button type="submit" name="quantity[<?= $ck ?>]" value="<?= $cq - 1 ?>"
                                    aria-label="−"
                                    :disabled="qtyBusy || quantities['<?= $ck ?>'] <= 1"
                                    @click.prevent="setQty('<?= $ck ?>', quantities['<?= $ck ?>'] - 1)"
                                    class="h-7 w-7 inline-flex items-center justify-center text-stone-500 hover:bg-honey-100/40 hover:text-brand-700 disabled:bg-stone-300 disabled:cursor-not-allowed cursor-pointer text-base leading-none">−</button>
                            <span class="w-7 text-center text-xs font-bold text-stone-700"
                                  x-text="fmtQty(quantities['<?= $ck ?>'])"><?= e(format_number($cq)) ?></span>
                            <button type="submit" name="quantity[<?= $ck ?>]" value="<?= $cq + 1 ?>"
                                    aria-label="+"
                                    :disabled="qtyBusy || quantities['<?= $ck ?>'] >= <?= $cStock > 0 ? $cStock : 9999 ?>"
                                    @click.prevent="setQty('<?= $ck ?>', quantities['<?= $ck ?>'] + 1)"
                                    class="h-7 w-7 inline-flex items-center justify-center text-stone-500 hover:bg-honey-100/40 hover:text-brand-700 disabled:bg-stone-300 disabled:cursor-not-allowed cursor-pointer text-base leading-none">+</button>
                        </form>
                    </div>
                    <span class="text-sm font-bold whitespace-nowrap"
                          x-text="shipFmt(lineTotal('<?= $ck ?>'))"><?= e(format_price((float)$item['current_price'] * $cq)) ?></span>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="space-y-2 text-sm border-t border-honey-600/15 mt-4 pt-4">
                <div class="flex justify-between"><span class="text-stone-500"><?= e(trans('subtotal')) ?></span><span class="font-semibold" id="sum-sub" x-text="shipFmt(subtotal)"><?= e(format_price($subtotal)) ?></span></div>
                <div class="flex justify-between" x-show="discount > 0" <?= $discount > 0 ? '' : 'x-cloak' ?>>
                    <span class="text-green-600"><?= e(trans('discount')) ?></span>
                    <span class="font-semibold text-green-600" x-text="'-' + shipFmt(discount)">-<?= e(format_price($discount)) ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-stone-500"><?= e(trans('shipping')) ?></span>
                    <?php if ($shipping > 0): ?>
                    <span class="font-semibold" id="sum-ship"><?= e(format_price($shipping)) ?></span>
                    <?php else: ?>
                    <span class="font-semibold text-green-600" id="sum-ship"><?= e(trans('shipping_free')) ?></span>
                    <?php endif; ?>
                </div>
                <div class="flex justify-between border-t border-honey-600/15 pt-3 text-base">
                    <span class="font-bold"><?= e(trans('grand_total')) ?></span>
                    <span class="font-extrabold text-brand-700" id="sum-total"><?= e(format_price($grandTotal)) ?></span>
                </div>
            </div>
        </aside>
    </div>
</section>