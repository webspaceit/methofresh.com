/*
 * Storefront runtime — extracted verbatim from the inline <script> that used to
 * live in app/Views/partials/wsit_head.php (~13 KB on every page load).
 *
 * It is now a static, cacheable file. The values that were previously injected
 * per-request by PHP (CSRF token + endpoint URLs) arrive through the tiny
 * window.MF_CONFIG object rendered in the head partial.
 *
 * Loaded with `defer` BEFORE alpine.min.js so the `alpine:init` listener below
 * is registered before Alpine boots.
 */
(function () {
    'use strict';

    var CFG = window.MF_CONFIG || {};

    // Badge in the Bengali store counts in Bengali digits ("১"), like the rest
    // of the site; English keeps Latin digits.
    var BN_DIGITS = '০১২৩৪৫৬৭৮৯';

    // Alpine store — global cart counter that updates after add-to-cart.
    function store(initial) {
        return {
            cartCount: (initial && initial.cartCount) ? initial.cartCount : 0,
            itemsLabel: (initial && initial.itemsLabel) ? initial.itemsLabel : ':count items',
            isBn: !!(initial && initial.isBn),
            openMobile: false,
            cartOpen: false,
            cartItems: [],
            cartSubtotal: '',
            cartLoaded: false,
            toast: { show: false, type: 'success', message: '' },

            // Number in the store's digits: "১" for bn, "1" otherwise.
            bnNum(value) {
                var s = String(value === undefined || value === null ? '' : value);
                return this.isBn ? s.replace(/[0-9]/g, function (d) { return BN_DIGITS.charAt(Number(d)); }) : s;
            },
            cartBadge(value) {
                return this.bnNum(value);
            },

            // Merge a cart payload (from any cart endpoint) into the drawer.
            applyCart(cart) {
                if (!cart) return;
                this.cartItems = Array.isArray(cart.items) ? cart.items : [];
                this.cartSubtotal = cart.subtotal_display || '';
                if (cart.cart_count !== undefined) {
                    this.cartCount = cart.cart_count;
                }
                this.cartLoaded = true;
            },
            showToast(ok, message) {
                if (!message) return;
                this.toast = { show: true, type: ok === false ? 'error' : 'success', message: message };
            },

            addToCart(productId, quantity = 1, variantId = null) {
                const form = new FormData();
                form.append('_token', CFG.csrf || '');
                form.append('product_id', productId);
                form.append('quantity', quantity);
                if (variantId) {
                    form.append('variant_id', variantId);
                }
                fetch(CFG.cartAdd, { method: 'POST', body: form, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                    .then(r => r.json())
                    .then(data => {
                        if (data.cart_count !== undefined) {
                            this.cartCount = data.cart_count;
                        }
                        this.applyCart(data.cart);
                        this.showToast(data.ok, data.message);
                        if (data.ok) {
                            // Slide the cart in once the flying image lands.
                            setTimeout(() => { this.cartOpen = true; }, 650);
                        }
                    })
                    .catch(() => {
                        window.location.reload();
                    });
            },

            // -- Cart drawer ---------------------------------------------------
            openCart() {
                this.cartOpen = true;
                if (!this.cartLoaded) {
                    this.loadCart();
                }
            },
            closeCart() {
                this.cartOpen = false;
            },
            loadCart() {
                fetch(CFG.cartItems, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                    .then(r => r.json())
                    .then(data => this.applyCart(data))
                    .catch(() => {});
            },
            cartAction(url, form) {
                form.append('_token', CFG.csrf || '');
                return fetch(url, { method: 'POST', body: form, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                    .then(r => r.json())
                    .then(data => {
                        this.applyCart(data.cart);
                        this.showToast(data.ok, data.message);
                    })
                    .catch(() => {});
            },
            // A cart line is keyed "productId" or "productId:variantId".
            setQty(cartKey, quantity) {
                if (quantity < 1) {
                    this.removeItem(cartKey);
                    return;
                }
                const form = new FormData();
                form.append('quantity[' + cartKey + ']', quantity);
                this.cartAction(CFG.cartUpdate, form);
            },
            // Switch a cart line to another size of the same product; the
            // server re-prices the line and answers with the whole cart.
            setVariant(cartKey, variantId) {
                const form = new FormData();
                form.append('key', cartKey);
                form.append('variant_id', variantId);
                this.cartAction(CFG.cartVariant, form);
            },
            removeItem(cartKey) {
                const form = new FormData();
                form.append('key', cartKey);
                this.cartAction(CFG.cartRemove, form);
            },
            clearCart() {
                this.cartAction(CFG.cartClear, new FormData());
            },
            // Fire a Facebook Pixel AddToCart event when an item is added.
            // Best-effort: never blocks the add-to-cart flow.
            trackAddToCart(productId, quantity = 1, name = '', price = 0, currency = 'USD') {
                if (typeof fbq !== 'function') return;
                try {
                    fbq('track', 'AddToCart', {
                        content_ids: [String(productId)],
                        content_name: String(name || ''),
                        content_type: 'product',
                        currency: String(currency || 'USD'),
                        value: Number(price || 0),
                        quantity: Number(quantity || 1),
                    });
                } catch (e) { /* ignore */ }
            }
        };
    }
    window.store = store;

    // Fly a product image to the header cart icon as add-to-cart feedback.
    // Adapted from the pharmacy project's flyToCart utility.
    function flyToCart(event, imgSrc) {
        try {
            if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                return;
            }

            const btn = (event && (event.currentTarget || event.target)) || document.body;

            // Nearest product image inside the clicked card (or an explicit URL).
            let sourceImg = null;
            for (let node = btn; node && node !== document.body; node = node.parentElement) {
                if (node.tagName === 'IMG') { sourceImg = node; break; }
                const inner = node.querySelector ? node.querySelector('img') : null;
                if (inner) { sourceImg = inner; break; }
            }

            const startRect = (sourceImg || btn).getBoundingClientRect();

            // Land on the header cart icon; fall back to the top-right corner
            // when it is missing or scrolled out of view.
            const cartEl = document.getElementById('cart-icon');
            let cartRect = null;
            if (cartEl) {
                const r = cartEl.getBoundingClientRect();
                if (r.bottom > 0 && r.top < window.innerHeight && r.right > 0 && r.left < window.innerWidth) {
                    cartRect = r;
                }
            }
            if (!cartRect) {
                cartRect = { left: window.innerWidth - 56, top: 20, width: 44, height: 44 };
            }

            const src = (sourceImg && sourceImg.src) || imgSrc || '';
            let flyer;
            if (src) {
                flyer = document.createElement('img');
                flyer.src = src;
                flyer.alt = '';
                flyer.style.objectFit = 'cover';
            } else {
                flyer = document.createElement('div');
                flyer.style.background = 'linear-gradient(135deg, #142e1c, #2D6A4F)';
                flyer.textContent = '✓';
                flyer.style.color = '#f2a635';
                flyer.style.display = 'flex';
                flyer.style.alignItems = 'center';
                flyer.style.justifyContent = 'center';
                flyer.style.fontSize = '20px';
                flyer.style.fontWeight = '700';
            }
            Object.assign(flyer.style, {
                position: 'fixed',
                left: startRect.left + 'px',
                top: startRect.top + 'px',
                width: Math.max(startRect.width, 24) + 'px',
                height: Math.max(startRect.height, 24) + 'px',
                borderRadius: '12px',
                boxShadow: '0 10px 25px rgba(0, 0, 0, .28)',
                zIndex: '9999',
                pointerEvents: 'none',
                opacity: '0.95',
                willChange: 'transform, opacity',
                transformOrigin: 'center center',
                transform: 'translate(0, 0) scale(1)',
            });
            document.body.appendChild(flyer);

            const destX = (cartRect.left + cartRect.width / 2) - (startRect.left + startRect.width / 2);
            const destY = (cartRect.top + cartRect.height / 2) - (startRect.top + startRect.height / 2);
            const duration = 650;

            const cleanup = () => { if (flyer.parentNode) flyer.parentNode.removeChild(flyer); };

            const startTime = performance.now();
            const tick = (now) => {
                const p = Math.min((now - startTime) / duration, 1);
                const eased = 1 - Math.pow(1 - p, 3);
                flyer.style.transform = `translate(${destX * eased}px, ${destY * eased}px) scale(${1 - eased * 0.76})`;
                flyer.style.opacity = (0.95 - eased * 0.75).toFixed(3);
                if (p < 1) {
                    requestAnimationFrame(tick);
                } else {
                    cleanup();
                    if (cartEl) {
                        cartEl.classList.remove('cart-bump');
                        void cartEl.offsetWidth;
                        cartEl.classList.add('cart-bump');
                        setTimeout(() => cartEl.classList.remove('cart-bump'), 450);
                    }
                }
            };
            requestAnimationFrame(tick);
            setTimeout(cleanup, 900);
        } catch (e) {
            console.warn('flyToCart error', e);
        }
    }
    window.flyToCart = flyToCart;

    // Alpine component — product card size picker. A product sold in sizes has
    // a price per size, so the card quotes the selected size and "Order now"
    // adds that exact size; the price on the card is the price in the cart.
    function cardBuy(options, base, initialId) {
        return {
            variant: initialId || 0,
            options: options || {},
            base: base || {},
            get sel() {
                return this.options[this.variant] || this.base;
            }
        };
    }
    window.cardBuy = cardBuy;

    // Alpine component — live search suggestions dropdown.
    function liveSearch(initialQuery = '') {
        const suggestUrl = CFG.searchSuggest;
        const resultsUrl = CFG.searchResults;
        const logUrl = CFG.searchLog;
        return {
            query: initialQuery || '',
            open: false,
            ready: false,
            active: -1,
            results: [],
            controller: null,
            resultsUrl: resultsUrl,
            runSearch() {
                if (this.controller) {
                    this.controller.abort();
                }
                const q = (this.query || '').trim();
                if (q.length < 2) {
                    this.results = [];
                    this.ready = false;
                    this.open = false;
                    this.active = -1;
                    return;
                }
                this.controller = new AbortController();
                const url = suggestUrl + '?q=' + encodeURIComponent(q);
                fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal: this.controller.signal })
                    .then(r => r.json())
                    .then(data => {
                        this.results = Array.isArray(data.results) ? data.results : [];
                        this.active = -1;
                        this.ready = true;
                        this.open = this.results.length > 0 || q.length >= 2;
                    })
                    .catch(() => {
                        if (this.controller && this.controller.signal.aborted) {
                            return;
                        }
                        this.results = [];
                        this.active = -1;
                        this.ready = true;
                        this.open = false;
                    });
            },
            move(dir) {
                if (!this.results || this.results.length === 0) {
                    return;
                }
                this.active = (this.active + dir + this.results.length) % this.results.length;
            },
            go() {
                const target = (this.open && this.active >= 0 && this.results && this.results[this.active]) ? this.results[this.active] : null;
                if (target && target.url) {
                    // Tell the server which exact product this search led to,
                    // so the dashboard records the product name instead of
                    // the typed fragments. Best-effort: never blocks navigation.
                    try {
                        const fd = new FormData();
                        fd.append('product_id', String(target.id || 0));
                        if (navigator.sendBeacon) {
                            navigator.sendBeacon(logUrl, fd);
                        } else {
                            fetch(logUrl, { method: 'POST', body: fd, keepalive: true }).catch(() => {});
                        }
                    } catch (e) { /* ignore */ }
                    window.location.href = target.url;
                } else {
                    this.submit();
                }
            },
            submit() {
                const form = (this.$el && this.$el.tagName === 'FORM') ? this.$el : (this.$el ? this.$el.closest('form') : null);
                if (form) {
                    HTMLFormElement.prototype.submit.call(form);
                } else {
                    window.location.href = resultsUrl + '?q=' + encodeURIComponent((this.query || '').trim());
                }
            }
        };
    }
    window.liveSearch = liveSearch;

    // -----------------------------------------------------------------------
    // Mobile app (PWA) install controller
    //
    // Chrome/Edge/Android fire `beforeinstallprompt` only when the page is
    // served over HTTPS with a service worker and an *installable* manifest
    // (display: standalone). The event is held so the footer button can open
    // the real install dialog later. Safari/iOS never fires it, so those
    // visitors get the "Share → Add to Home Screen" instructions instead.
    // -----------------------------------------------------------------------
    var deferredPrompt = null;
    var didInstall = false;

    function isStandalone() {
        try {
            if (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) {
                return true;
            }
            if (window.matchMedia && window.matchMedia('(display-mode: minimal-ui)').matches) {
                return true;
            }
        } catch (e) { /* older browsers */ }
        return window.navigator.standalone === true;
    }

    function appPlatform() {
        var ua = navigator.userAgent || '';
        if (/iPhone|iPad|iPod/i.test(ua)) {
            return 'ios';
        }
        if (/Android/i.test(ua)) {
            return 'android';
        }
        // iPadOS 13+ reports a desktop Safari user agent.
        if (navigator.maxTouchPoints > 1 && /Macintosh/i.test(ua)) {
            return 'ios';
        }
        return 'desktop';
    }

    function inAppBrowser() {
        // Facebook, Instagram, Messenger, Line, WeChat and generic Android
        // WebViews cannot install a PWA — the visitor has to reopen the shop
        // in Chrome or Safari first.
        return /FBAN|FBAV|FB_IAB|Instagram|Line\/|MicroMessenger|; wv\)|WebView/i.test(navigator.userAgent || '');
    }

    function emit(name) {
        try {
            document.dispatchEvent(new CustomEvent(name));
        } catch (e) { /* very old browsers */ }
    }

    // -----------------------------------------------------------------------
    // Bottom "Install the app" notification
    //
    // Same pattern as the native prompt: card above the bottom edge with the
    // icon, one line of copy, Install and a close button. Shown a few seconds
    // after the page settles, hidden for two weeks once dismissed, and never
    // shown on checkout (it would sit on top of the place-order button).
    // -----------------------------------------------------------------------
    var BANNER_KEY = 'mf-app-banner-dismissed';
    var BANNER_SNOOZE_MS = 14 * 24 * 60 * 60 * 1000;

    function bannerAllowed() {
        if (!document.getElementById('mf-app-banner')) {
            return false;
        }
        if (isStandalone() || didInstall) {
            return false;
        }
        if (/\/checkout(\/|$)/.test(window.location.pathname)) {
            return false;
        }
        try {
            var dismissedAt = parseInt(window.localStorage.getItem(BANNER_KEY) || '0', 10);
            if (dismissedAt && (Date.now() - dismissedAt) < BANNER_SNOOZE_MS) {
                return false;
            }
        } catch (e) { /* storage blocked — still allowed */ }
        return true;
    }

    var MFPwa = {
        platform: appPlatform,
        inAppBrowser: inAppBrowser,
        isStandalone: isStandalone,
        isInstalled() {
            return didInstall || isStandalone();
        },
        canPrompt() {
            return !!deferredPrompt;
        },
        /**
         * Resolves to 'installed' | 'dismissed' | 'manual'.
         * 'manual' means no install dialog is available, so the caller should
         * show the platform instructions.
         */
        install() {
            if (this.isInstalled()) {
                return Promise.resolve('installed');
            }
            if (!deferredPrompt) {
                return Promise.resolve('manual');
            }
            var promptEvent = deferredPrompt;
            deferredPrompt = null;
            emit('mf:pwa-prompt-used');
            try {
                promptEvent.prompt();
            } catch (e) {
                return Promise.resolve('manual');
            }
            var choice = promptEvent.userChoice;
            if (!choice || typeof choice.then !== 'function') {
                return Promise.resolve('manual');
            }
            return choice.then(function (result) {
                var accepted = result && result.outcome === 'accepted';
                if (accepted) {
                    didInstall = true;
                    emit('mf:pwa-installed');
                }
                return accepted ? 'installed' : 'dismissed';
            }).catch(function () {
                return 'manual';
            });
        },
        /** Bottom notification: show/hide without persisting a dismissal. */
        showBanner() {
            var banner = document.getElementById('mf-app-banner');
            if (!banner || !bannerAllowed()) {
                return;
            }
            banner.hidden = false;
            // Next frame so the transition runs instead of snapping in.
            window.requestAnimationFrame(function () {
                banner.classList.add('is-visible');
            });
            document.body.classList.add('mf-app-banner-open');
        },
        hideBanner(persist) {
            var banner = document.getElementById('mf-app-banner');
            if (!banner) {
                return;
            }
            banner.classList.remove('is-visible');
            document.body.classList.remove('mf-app-banner-open');
            window.setTimeout(function () {
                if (!banner.classList.contains('is-visible')) {
                    banner.hidden = true;
                }
            }, 320);
            if (persist) {
                try {
                    window.localStorage.setItem(BANNER_KEY, String(Date.now()));
                } catch (e) { /* storage blocked */ }
            }
        },
        /** Close button: hide and stay quiet for BANNER_SNOOZE_MS. */
        dismissBanner() {
            this.hideBanner(true);
        },

        /** Open the "how to install" dialog rendered by the footer partial. */
        openHelp() {
            // The instruction dialog replaces the notification.
            this.hideBanner(false);
            var dialog = document.getElementById('mf-app-help');
            if (!dialog) {
                return;
            }
            var platform = appPlatform();
            dialog.setAttribute('data-platform', inAppBrowser() ? 'webview' : platform);
            dialog.hidden = false;
            dialog.classList.add('is-open');
            document.body.style.overflow = 'hidden';
            var close = dialog.querySelector('[data-mf-app-close]');
            if (close) {
                close.focus();
            }
        },
        closeHelp() {
            var dialog = document.getElementById('mf-app-help');
            if (!dialog) {
                return;
            }
            dialog.hidden = true;
            dialog.classList.remove('is-open');
            document.body.style.overflow = '';
        }
    };
    window.MFPwa = MFPwa;

    window.addEventListener('beforeinstallprompt', function (event) {
        event.preventDefault();
        deferredPrompt = event;
        emit('mf:pwa-ready');
    });

    window.addEventListener('appinstalled', function () {
        didInstall = true;
        deferredPrompt = null;
        emit('mf:pwa-installed');
    });

    // Footer buttons: try the native install dialog, otherwise explain how.
    document.addEventListener('click', function (event) {
        var trigger = event.target && event.target.closest ? event.target.closest('[data-mf-app-install]') : null;
        if (trigger) {
            event.preventDefault();
            MFPwa.install().then(function (result) {
                if (result === 'manual') {
                    MFPwa.openHelp();
                }
            });
            return;
        }
        if (event.target && event.target.closest && event.target.closest('[data-mf-app-banner-close]')) {
            event.preventDefault();
            MFPwa.dismissBanner();
            return;
        }
        if (event.target && event.target.closest && event.target.closest('[data-mf-app-close]')) {
            event.preventDefault();
            MFPwa.closeHelp();
            return;
        }
        var dialog = document.getElementById('mf-app-help');
        if (dialog && !dialog.hidden && event.target === dialog) {
            MFPwa.closeHelp();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') {
            return;
        }
        var dialog = document.getElementById('mf-app-help');
        if (dialog && !dialog.hidden) {
            MFPwa.closeHelp();
        }
    });

    function syncInstallUi() {
        var installed = MFPwa.isInstalled();
        var nodes = document.querySelectorAll('[data-mf-app-install]');
        for (var i = 0; i < nodes.length; i++) {
            var node = nodes[i];
            var defaultLabel = node.getAttribute('data-mf-app-label') || '';
            var readyLabel = node.getAttribute('data-mf-app-ready-label') || defaultLabel;
            node.hidden = installed;
            var label = node.querySelector('[data-mf-app-label-target]');
            if (label) {
                label.textContent = MFPwa.canPrompt() ? readyLabel : defaultLabel;
            }
        }
        var installedNotes = document.querySelectorAll('[data-mf-app-installed]');
        for (var j = 0; j < installedNotes.length; j++) {
            installedNotes[j].hidden = !installed;
        }
        if (installed) {
            MFPwa.hideBanner(true);
        }
    }

    // Let the page settle, then raise the bottom notification.
    function scheduleBanner() {
        if (!bannerAllowed()) {
            return;
        }
        window.setTimeout(function () {
            MFPwa.showBanner();
        }, 3000);
    }

    function bootInstallUi() {
        syncInstallUi();
        scheduleBanner();
    }

    document.addEventListener('mf:pwa-ready', syncInstallUi);
    document.addEventListener('mf:pwa-installed', syncInstallUi);
    document.addEventListener('mf:pwa-prompt-used', syncInstallUi);
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bootInstallUi);
    } else {
        bootInstallUi();
    }

    document.addEventListener('alpine:init', () => {
        if (window.Alpine) {
            Alpine.data('liveSearch', liveSearch);
            Alpine.data('store', store);
        }
    });
})();
