<?php

namespace App\Controllers;

use App\Core\wsit_Controller;
use App\Core\wsit_Request;
use App\Models\wsit_Product;
use App\Models\wsit_ProductVariant;

class wsit_CartController extends wsit_Controller
{
    private wsit_Product $productModel;
    private wsit_ProductVariant $variantModel;

    public function __construct()
    {
        parent::__construct();
        $this->productModel = new wsit_Product();
        $this->variantModel = new wsit_ProductVariant();
    }

    public function index(): string
    {
        $cart = $this->hydratedCart();

        $subtotal = 0.0;
        foreach ($cart as &$item) {
            $subtotal += (float)$item['current_price'] * (int)$item['quantity'];
        }
        unset($item);

        $discount = $this->couponDiscount($subtotal);
        $shipping = $this->shippingFor($subtotal);

        return $this->view('cart/wsit_index', [
            'pageTitle' => trans('cart'),
            'cart'      => $cart,
            'subtotal'  => $subtotal,
            'discount'  => $discount,
            'shipping'  => $shipping,
            'total'     => $subtotal - $discount + $shipping,
        ]);
    }

    public function add(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token') . '');
            $this->json(['ok' => false, 'message' => trans('validate_token')]);
        }

        $productId = (int)$request->input('product_id');
        $variantId = (int)$request->input('variant_id', 0);
        $quantity = max(1, (int)$request->input('quantity', 1));

        $product = $this->productModel->find($productId);
        if ($product === null || (int)$product['active'] !== 1) {
            $this->flash('error', trans('out_of_stock_msg'));
            $this->json(['ok' => false, 'message' => trans('out_of_stock_msg')]);
        }

        // Sizes: an explicit size must belong to this product; otherwise the
        // first size is used, so "add to cart" on a product card still works.
        $variant = null;
        if ($variantId > 0) {
            $variant = $this->variantModel->find($variantId);
            if ($variant === null
                || (int)$variant['product_id'] !== $productId
                || (int)$variant['active'] !== 1) {
                $variant = null;
                $variantId = 0;
            }
        }
        if ($variant === null) {
            $sizes = $this->variantModel->forProduct($productId);
            if ($sizes !== []) {
                $variant = $sizes[0];
                $variantId = (int)$variant['id'];
            }
        }

        $priceInfo = $variant !== null ? price_display($variant) : price_display($product);
        $stock = (int)$product['stock'];

        // A cart line keeps its key when the customer switches its size (the
        // checkout summary binds to it), so look for an existing line by the
        // product+size pair instead of trusting the key format.
        $cart = guest_cart();
        $cartKey = $variantId > 0 ? $productId . ':' . $variantId : (string)$productId;
        foreach ($cart as $existingKey => $existing) {
            if ((int)($existing['product_id'] ?? 0) === $productId
                && (int)($existing['variant_id'] ?? 0) === $variantId) {
                $cartKey = (string)$existingKey;
                break;
            }
        }
        $existingQty = (int)($cart[$cartKey]['quantity'] ?? 0);
        $newQty = $existingQty + $quantity;

        if ($newQty > $stock) {
            $this->flash('error', trans('stock_insufficient'));
            $this->json(['ok' => false, 'message' => trans('stock_insufficient')]);
        }

        $cart[$cartKey] = [
            'product_id'      => $productId,
            'variant_id'      => $variantId > 0 ? $variantId : null,
            'variant_label_en'=> $variant !== null ? ($variant['label_en'] ?? '') : '',
            'variant_label_bn'=> $variant !== null ? ($variant['label_bn'] ?? '') : '',
            'variant_weight'  => $variant !== null ? (float)$variant['weight'] : 0.0,
            'name'            => $this->productModel->name($product),
            'slug'            => $product['slug'],
            'image'           => $product['image'],
            'stock'           => $stock,
            'unit_price'      => $variant !== null ? (float)$variant['price'] : (float)$product['price'],
            'current_price'   => $priceInfo['current'],
            'sale_price'      => $priceInfo['sale'],
            'quantity'        => $newQty,
        ];
        $_SESSION['cart'] = $cart;

        $this->flash('success', trans('cart_added'));

        // AJAX (add from product cards) → return JSON with the updated cart.
        if ($this->isAjax($request)) {
            $this->cartJsonResponse(trans('cart_added'));
        }

        $referrer = $request->server('HTTP_REFERER');
        $this->redirect($referrer ? str_replace(base_url_path(), '', parse_url($referrer, PHP_URL_PATH)) : '/cart');
    }

    public function update(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', 'Invalid token.');
            $this->redirect('/cart');
        }

        $cart = guest_cart();
        $quantities = $request->inputArray('quantity');

        foreach ($cart as $key => $item) {
            $qty = (int)($quantities[$key] ?? $item['quantity']);
            if ($qty <= 0) {
                unset($cart[$key]);
                continue;
            }
            if ($qty > (int)$item['stock']) {
                $qty = (int)$item['stock'];
            }
            $cart[$key]['quantity'] = $qty;
        }

        $_SESSION['cart'] = $cart;
        if ($this->isAjax($request)) {
            $this->cartJsonResponse(trans('cart_updated'));
        }
        $this->flash('success', trans('cart_updated'));
        // The checkout summary's steppers post here; without JS they must come
        // back to checkout (with the billing details) instead of the cart page.
        $this->redirect((string)$request->input('return_to', '') === 'checkout' ? '/checkout' : '/cart');
    }

    /**
     * POST /cart/variant — switch one cart line to another size of the same
     * product. The line's price comes from the size, so its total changes.
     * Switching to a size already in the cart merges the two lines.
     */
    public function changeVariant(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->json(['ok' => false, 'message' => trans('validate_token')]);
        }

        $key = (string)$request->input('key', '');
        $variantId = (int)$request->input('variant_id', 0);
        $cart = guest_cart();
        $item = $cart[$key] ?? null;

        if ($item === null) {
            $this->flash('error', trans('cart_empty'));
            $this->json(['ok' => false, 'message' => trans('cart_empty')]);
        }

        $productId = (int)($item['product_id'] ?? 0);
        $product = $this->productModel->find($productId);
        $variant = $variantId > 0 ? $this->variantModel->find($variantId) : null;

        // Only a live size of this same, still-active product may replace the
        // line — never a variant id supplied from another product.
        if ($product === null || (int)$product['active'] !== 1
            || $variant === null
            || (int)$variant['product_id'] !== $productId
            || (int)$variant['active'] !== 1) {
            $this->flash('error', trans('size_unavailable'));
            $this->json(['ok' => false, 'message' => trans('size_unavailable')]);
        }

        // The line keeps its key: the checkout summary binds its price and
        // quantity to that key, so re-keying on every size change would leave
        // a dead row on the page. Only when another line already holds the
        // same size do the two merge into that line.
        $targetKey = $key;
        foreach ($cart as $otherKey => $other) {
            if ((string)$otherKey === $key) {
                continue;
            }
            if ((int)($other['product_id'] ?? 0) === $productId
                && (int)($other['variant_id'] ?? 0) === (int)$variant['id']) {
                $targetKey = (string)$otherKey;
                break;
            }
        }

        $quantity = max(1, (int)$item['quantity']);
        if ($targetKey !== $key) {
            $quantity += max(1, (int)($cart[$targetKey]['quantity'] ?? 0));
            unset($cart[$key]);
        }

        $stock = (int)$product['stock'];
        if ($stock > 0 && $quantity > $stock) {
            $quantity = $stock;
        }

        $priceInfo = price_display($variant);
        $cart[$targetKey] = [
            'product_id'       => $productId,
            'variant_id'       => (int)$variant['id'],
            'variant_label_en' => (string)($variant['label_en'] ?? ''),
            'variant_label_bn' => (string)($variant['label_bn'] ?? ''),
            'variant_weight'   => (float)($variant['weight'] ?? 0),
            'name'             => $this->productModel->name($product),
            'slug'             => $product['slug'],
            'image'            => $product['image'],
            'stock'            => $stock,
            'unit_price'       => (float)$variant['price'],
            'current_price'    => $priceInfo['current'],
            'sale_price'       => $priceInfo['sale'],
            'quantity'         => $quantity,
        ];
        $_SESSION['cart'] = $cart;

        $this->cartJsonResponse(trans('cart_updated'));
    }

    public function remove(wsit_Request $request): void
    {
        // Cart lines are keyed "productId" or "productId:variantId".
        $key = (string)$request->input('key', '');
        if ($key === '') {
            $key = (string)$request->input('product_id', '');
        }
        $cart = guest_cart();
        if ($key !== '' && isset($cart[$key])) {
            unset($cart[$key]);
            $_SESSION['cart'] = $cart;
        }
        if ($this->isAjax($request)) {
            $this->cartJsonResponse(trans('cart_removed'));
        }
        $this->flash('success', trans('cart_removed'));
        $this->redirect('/cart');
    }

    public function destroy(wsit_Request $request): void
    {
        $_SESSION['cart'] = [];
        if ($this->isAjax($request)) {
            $this->cartJsonResponse(trans('cart_cleared'));
        }
        $this->flash('success', trans('cart_cleared'));
        $this->redirect('/cart');
    }

    /**
     * GET /cart/items — JSON snapshot used by the slide-in cart drawer.
     */
    public function items(): void
    {
        $this->json($this->cartJson());
    }

    public function applyCoupon(wsit_Request $request): void
    {
        $code = strtoupper(trim($request->input('code', '')));
        $cart = guest_cart();

        $coupon = coupon_config();
        if (coupon_active() && $code !== '' && $code === $coupon['code']) {
            $_SESSION['cart_coupon'] = ['code' => $coupon['code'], 'percent' => $coupon['percent']];
            $this->flash('success', trans('coupon_applied'));
        } else {
            unset($_SESSION['cart_coupon']);
            $this->flash('error', trans('coupon_invalid'));
        }
        $this->redirect('/cart');
    }

    // -- Helpers (used by checkout too) ------------------------------------

    /**
     * JSON-friendly snapshot of the cart for the slide-in cart drawer.
     * Images and prices are pre-formatted so the front-end needs no formatting.
     */
    public function cartJson(): array
    {
        $cart = $this->hydratedCart();
        $items = [];
        $subtotal = 0.0;

        foreach ($cart as $key => $item) {
            $qty = (int)$item['quantity'];
            $line = (float)$item['current_price'] * $qty;
            $subtotal += $line;

            $items[] = [
                'key'           => (string)$key,
                'product_id'    => (int)($item['product_id'] ?? $key),
                'variant_id'    => (int)($item['variant_id'] ?? 0),
                // Every size of the product, so the cart drawer can switch the
                // line without leaving the page.
                'variant_options' => array_map(
                    static fn(array $size): array => [
                        'id'            => (int)$size['id'],
                        'label'         => variant_label($size),
                        'price_display' => format_price((float)price_display($size)['current']),
                    ],
                    product_sizes((int)($item['product_id'] ?? $key))
                ),
                'variant_label' => (string)($item['variant_label'] ?? ''),
                'name'          => $item['name'],
                'slug'          => $item['slug'],
                'url'           => locale_url('/products/' . $item['slug']),
                'image'         => image_url($item['image'] ?? null, $item['name'], 160),
                'price'         => (float)$item['current_price'],
                'weight'        => (float)($item['weight'] ?? 0),
                'price_display' => format_price((float)$item['current_price']),
                'line_display'  => format_price($line),
                'quantity'      => $qty,
                'stock'         => (int)$item['stock'],
            ];
        }

        return [
            'items'            => $items,
            'cart_count'       => guest_cart_count(),
            'subtotal'         => $subtotal,
            'subtotal_display' => format_price($subtotal),
        ];
    }

    private function isAjax(wsit_Request $request): bool
    {
        return strtolower((string)$request->server('HTTP_X_REQUESTED_WITH')) === 'xmlhttprequest';
    }

    private function cartJsonResponse(string $message, bool $ok = true): void
    {
        $cart = $this->cartJson();
        $this->json([
            'ok'         => $ok,
            'message'    => $message,
            'cart_count' => $cart['cart_count'],
            'cart'       => $cart,
        ]);
    }

    public function hydratedCart(): array
    {
        $cart = guest_cart();
        foreach ($cart as $key => &$item) {
            $productId = (int)($item['product_id'] ?? $key);
            $product = $this->productModel->find($productId);
            if ($product === null) {
                unset($cart[$key]);
                continue;
            }

            // A chosen size carries its own price and weight; a deleted size
            // falls back to the product's own price rather than breaking.
            $variant = null;
            $variantId = (int)($item['variant_id'] ?? 0);
            if ($variantId > 0) {
                $variant = $this->variantModel->find($variantId);
                if ($variant !== null && ((int)$variant['active'] !== 1
                    || (int)$variant['product_id'] !== $productId)) {
                    $variant = null;
                }
            }

            $item['key'] = (string)$key;
            $item['name'] = $this->productModel->name($product);
            $item['slug'] = $product['slug'];
            $item['image'] = $product['image'];
            $item['stock'] = (int)$product['stock'];

            if ($variant !== null) {
                $priceInfo = price_display($variant);
                $item['variant_id'] = (int)$variant['id'];
                $item['variant_label'] = variant_label($variant);
                $item['variant_label_bn'] = variant_label($variant, 'bn');
                $item['variant_label_en'] = variant_label($variant, 'en');
                $item['weight'] = (float)($variant['weight'] ?? 0);
                $item['unit_price'] = (float)$variant['price'];
            } else {
                $priceInfo = price_display($product);
                $item['variant_id'] = null;
                $item['variant_label'] = '';
                $item['variant_label_bn'] = '';
                $item['variant_label_en'] = '';
                $item['weight'] = (float)($product['weight'] ?? 0);
                $item['unit_price'] = (float)$product['price'];
            }

            $item['current_price'] = $priceInfo['current'];
            $item['sale_price'] = $priceInfo['sale'];
            if ((int)$item['quantity'] > (int)$product['stock']) {
                $item['quantity'] = max(1, (int)$product['stock']);
            }
        }
        unset($item);
        $_SESSION['cart'] = $cart;
        return $_SESSION['cart'];
    }

    public function coupon(): ?array
    {
        if (!coupon_active()) {
            unset($_SESSION['cart_coupon']);
            return null;
        }

        $coupon = $_SESSION['cart_coupon'] ?? null;
        if ($coupon === null) {
            return null;
        }

        // Percent always comes from the current settings, so switching it off
        // or changing it in the dashboard applies to carts already holding the
        // code, never the value captured when it was entered.
        return ['code' => $coupon['code'], 'percent' => (float) coupon_config()['percent']];
    }

    public function couponDiscount(float $subtotal): float
    {
        $coupon = $this->coupon();
        if ($coupon === null) {
            return 0.0;
        }
        return round($subtotal * ((float)$coupon['percent'] / 100), 2);
    }

    /**
     * Shipping estimate/charge from the admin configuration.
     *
     * $city null     → locality unknown (cart page) — first active method.
     * $methodId given → that method when it serves the city, else the first.
     *
     * Falls back to the original hardcoded behaviour (৳60, free at ৳500)
     * until a configuration is saved, and returns 0 when charges are off or
     * no method applies.
     */
    public function shippingFor(float $subtotal, ?string $city = null, ?string $methodId = null): float
    {
        $cfg = shipping_config();
        if (!$cfg['enabled']) {
            return 0.0;
        }
        $methods = shipping_available_methods($city);
        if ($methods === []) {
            return 0.0;
        }

        $method = $methods[0];
        if ($methodId !== null && $methodId !== '') {
            foreach ($methods as $candidate) {
                if ($candidate['id'] === $methodId) {
                    $method = $candidate;
                    break;
                }
            }
        }

        return shipping_method_charge($method, $subtotal, cart_total_weight(), $cfg['free_over']);
    }
}