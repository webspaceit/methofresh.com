<?php

namespace App\Controllers;

use App\Core\wsit_App;
use App\Core\wsit_Controller;
use App\Core\wsit_Request;
use App\Models\wsit_CheckoutVisit;
use App\Models\wsit_ContactMessage;
use App\Models\wsit_NewsletterSubscriber;
use App\Models\wsit_Order;
use App\Models\wsit_Product;
use App\Models\wsit_SearchLog;
use App\Models\wsit_Setting;
use App\Models\wsit_User;
use App\Services\Messaging\HttpTls;

class wsit_AdminController extends wsit_Controller
{
    private wsit_Order $orderModel;
    private wsit_Product $productModel;
    private wsit_User $userModel;
    private wsit_Setting $settingModel;
    private wsit_SearchLog $searchLogModel;
    private wsit_CheckoutVisit $checkoutVisitModel;
    private wsit_ContactMessage $contactMessageModel;
    private wsit_NewsletterSubscriber $newsletterModel;

    protected function before(): void
    {
        $this->requireAdmin();
    }

    public function __construct()
    {
        parent::__construct();
        $this->orderModel   = new wsit_Order();
        $this->productModel = new wsit_Product();
        $this->userModel    = new wsit_User();
        $this->settingModel = new wsit_Setting();
        $this->searchLogModel = new wsit_SearchLog();
        $this->checkoutVisitModel = new wsit_CheckoutVisit();
        $this->contactMessageModel = new wsit_ContactMessage();
        $this->newsletterModel = new wsit_NewsletterSubscriber();
    }

    public function dashboard(wsit_Request $request): string
    {
        $period = (string)$request->query('period', 'daily');
        if (!in_array($period, ['daily', 'weekly', 'monthly', 'yearly'], true)) {
            $period = 'daily';
        }

        $monthStart = date('Y-m-01 00:00:00');
        $prevStart  = date('Y-m-01 00:00:00', strtotime('first day of last month'));
        $todayStart = date('Y-m-d 00:00:00');
        $yesterday  = date('Y-m-d 00:00:00', strtotime('-1 day'));

        $statusCounts = $this->orderModel->statusCounts();

        $monthRevenue = $this->orderModel->revenueBetween($monthStart);
        $prevRevenue  = $this->orderModel->revenueBetween($prevStart, $monthStart);
        $revenueChange = $prevRevenue > 0 ? round((($monthRevenue - $prevRevenue) / $prevRevenue) * 100, 1) : 0.0;

        $todayOrders = $this->orderModel->countBetween($todayStart);
        $yesterdayOrders = $this->orderModel->countBetween($yesterday);
        $todayChange = $yesterdayOrders > 0 ? round((($todayOrders - $yesterdayOrders) / $yesterdayOrders) * 100, 1) : 0.0;

        // Storefront search widget — paginated, 10 terms per page.
        $searchPerPage = 10;
        $searchPage = max(1, (int)$request->query('search_page', 1));
        $searchTermsTotal = $this->searchLogModel->countTerms(30);
        $searchPages = max(1, (int)ceil($searchTermsTotal / $searchPerPage));
        if ($searchPage > $searchPages) {
            $searchPage = $searchPages;
        }

        return $this->view('admin/wsit_dashboard', [
            'pageTitle'       => trans('admin_dashboard') . ' | ' . trans('admin'),
            'revenue'         => $this->orderModel->revenue(),
            'ordersCount'     => $this->orderModel->countAll(),
            'productsCount'   => $this->productModel->countAll(),
            'customers'       => $this->userModel->count(),
            'monthRevenue'    => $monthRevenue,
            'revenueChange'   => $revenueChange,
            'todayOrders'     => $todayOrders,
            'yesterdayOrders' => $yesterdayOrders,
            'todayChange'     => $todayChange,
            'aov'             => $this->orderModel->averageOrderValue(),
            'delivery'        => $this->orderModel->deliveryRate(),
            'daily'           => $this->orderModel->dailySeries(7),
            'chart'           => [
                'period' => $period,
                'daily'   => $this->orderModel->timeSeries('daily', 7),
                'weekly'  => $this->orderModel->timeSeries('weekly', 8),
                'monthly' => $this->orderModel->timeSeries('monthly', 12),
                'yearly'  => $this->orderModel->timeSeries('yearly', 5),
            ],
            'payRaw'          => $this->orderModel->paymentMethodTotals(),
            'statusCounts'    => $statusCounts,
            'topProducts'     => $this->productModel->topSellers(5),
            'regions'         => $this->orderModel->regionBreakdown(),
            'growth'          => $this->productModel->topCategoryGrowth(30),
            'searchStats'     => $this->searchLogModel->topTerms(30, $searchPerPage, ($searchPage - 1) * $searchPerPage),
            'searchCount30'   => $this->searchLogModel->countSearches(30),
            'searchCountToday'=> $this->searchLogModel->countSince(date('Y-m-d 00:00:00')),
            'searchPage'      => $searchPage,
            'searchPages'     => $searchPages,
            'searchPerPage'   => $searchPerPage,
            'searchTermsTotal'=> $searchTermsTotal,
            'checkoutFunnel'  => $this->checkoutVisitModel->funnel(),
            'checkoutGuests'  => $this->checkoutVisitModel->recentGuests(6),
            'recentOrders'    => $this->orderModel->recentWithItems(6),
            'totalOrders'     => (int)($statusCounts['pending'] + $statusCounts['processing'] + $statusCounts['shipped'] + $statusCounts['delivered'] + $statusCounts['cancelled']),
            'pendingCount'    => (int)$statusCounts['pending'],
        ], 'wsit_admin_material');
    }

    public function orders(wsit_Request $request): string
    {
        $status = (string)$request->query('status', 'all');
        $search = trim((string)$request->query('q', ''));
        $perPage = 20;
        $page = max(1, (int)$request->query('page', 1));
        $offset = ($page - 1) * $perPage;

        $orders = $this->orderModel->all($status, $search, $perPage, $offset);
        $total = $this->orderModel->countAll($status);
        $pages = max(1, (int)ceil($total / $perPage));

        return $this->view('admin/orders/wsit_index', [
            'pageTitle' => trans('admin_orders') . ' | ' . trans('admin'),
            'orders'    => $orders,
            'status'    => $status,
            'search'    => $search,
            'page'      => $page,
            'pages'     => $pages,
            'total'     => $total,
        ], 'wsit_admin_material');
    }

    public function orderShow(int $id): string
    {
        $order = $this->orderModel->findWithItems($id);

        if ($order === null) {
            $this->flash('error', trans('order_not_found'));
            $this->redirect('/mf-dashboard/orders');
        }

        // Product and shipping labels follow the dashboard language, not the
        // language the order happened to be placed in.
        foreach ($order['items'] as $index => $item) {
            $productId = (int)($item['product_id'] ?? 0);
            $product = $productId > 0 ? $this->productModel->find($productId) : null;
            [$primary, $secondary] = order_item_names($item, $product);
            $order['items'][$index]['name_primary'] = $primary;
            $order['items'][$index]['name_secondary'] = $secondary;
        }
        $order['shipping_method_label'] = shipping_method_label($order['shipping_method'] ?? '');

        $user = current_user();
        $priceEditor = is_array($user)
            && strtolower(trim((string)($user['email'] ?? ''))) === 'sazedulsazu94@gmail.com'
            && (int)($user['is_admin'] ?? 0) === 1;

        return $this->view('admin/orders/wsit_show', [
            'pageTitle'      => trans('admin_orders') . ' #' . $order['order_number'],
            'steadfastReady' => steadfast_configured(),
            'order'          => $order,
            'priceEditor'    => $priceEditor,
        ], 'wsit_admin_material');
    }

    public function orderInvoice(int $id): string
    {
        $order = $this->orderModel->findWithItems($id);

        if ($order === null) {
            $this->flash('error', trans('order_not_found'));
            $this->redirect('/mf-dashboard/orders');
        }

        foreach ($order['items'] as $index => $item) {
            $productId = (int)($item['product_id'] ?? 0);
            $product = $productId > 0 ? $this->productModel->find($productId) : null;
            [$primary, $secondary] = order_item_names($item, $product);
            $order['items'][$index]['name_primary'] = $primary;
            $order['items'][$index]['name_secondary'] = $secondary;
        }
        $order['shipping_method_label'] = shipping_method_label($order['shipping_method'] ?? '');

        return $this->render('admin/orders/wsit_invoice', [
            'pageTitle' => trans('invoice') . ' #' . $order['order_number'],
            'order'     => $order,
        ]);
    }

    public function deleteOrdersBulk(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/orders');
        }

        $ids = $request->input('ids', []);
        if (!is_array($ids)) {
            $ids = [$ids];
        }
        $count = $this->orderModel->deleteByIds($ids);
        $this->flash('success', trans('admin_deleted') . ' (' . format_number($count) . ')');
        $this->redirect('/mf-dashboard/orders');
    }

    public function ordersJson(wsit_Request $request): void
    {
        $status = (string)$request->query('status', 'all');
        $search = trim((string)$request->query('q', ''));
        $orders = $this->orderModel->all($status, $search, 100, 0);
        $count = count($orders);
        $html = $this->render('admin/orders/wsit__rows', ['orders' => $orders]);

        $this->json([
            'count'       => $count,
            'count_label' => format_number($count) . ' ' . trans('admin_orders_count'),
            'html'        => $html,
        ]);
    }

    /**
     * JSON for the admin header live-search dropdown. Returns locale-ready
     * (label/badge/price already formatted) lightweight order results.
     */
    public function searchJson(wsit_Request $request): void
    {
        $q = trim((string)$request->query('q', ''));

        $statusBadges = [
            'pending'    => 'bg-amber-100 text-amber-700',
            'processing' => 'bg-sky-100 text-sky-700',
            'shipped'    => 'bg-indigo-100 text-indigo-700',
            'delivered'  => 'bg-green-100 text-green-700',
            'cancelled'  => 'bg-red-100 text-red-700',
        ];
        $statusLabels = [
            'pending'    => trans('status_pending'),
            'processing' => trans('status_processing'),
            'shipped'    => trans('status_shipped'),
            'delivered'  => trans('status_delivered'),
            'cancelled'  => trans('status_cancelled'),
        ];

        $results = [];
        if ($q !== '') {
            foreach ($this->orderModel->searchLight($q, 8) as $row) {
                $results[] = [
                    'id'            => (int)$row['id'],
                    'order_number'  => (string)$row['order_number'],
                    'shipping_name' => (string)($row['shipping_name'] ?? ''),
                    'shipping_phone'=> (string)($row['shipping_phone'] ?? ''),
                    'total_label'   => '৳ ' . format_number((float)($row['total'] ?? 0)),
                    'status'        => (string)$row['status'],
                    'status_label'  => $statusLabels[$row['status']] ?? (string)$row['status'],
                    'status_badge'  => $statusBadges[$row['status']] ?? 'bg-surface-container text-on-surface-variant',
                ];
            }
        }

        $this->json(['results' => $results]);
    }

    public function updateStatus(wsit_Request $request, int $id): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/orders/' . $id);
        }

        $allowed = ['pending', 'processing', 'shipped', 'delivered', 'cancelled'];
        $status = $request->input('status');

        if (in_array($status, $allowed, true)) {
            $order = $this->orderModel->findWithItems($id);
            $oldStatus = $order ? ($order['status'] ?? '') : '';

            $this->orderModel->updateStatus($id, $status);

            if ($oldStatus === 'pending' && $oldStatus !== $status && $order !== null) {
                send_order_status_email($order, $oldStatus, $status);
            }

            // WhatsApp / Messenger status update (deferred, best effort).
            if ($oldStatus !== $status && $order !== null) {
                try {
                    $updatedOrder = $this->orderModel->findWithItems($id);
                    if ($updatedOrder !== null) {
                        \App\Services\Messaging\MessagingDispatcher::defer(static function () use ($updatedOrder, $oldStatus, $status): void {
                            (new \App\Services\Messaging\MessagingDispatcher())
                                ->onStatusChanged($updatedOrder, $oldStatus, $status);
                        });
                    }
                } catch (\Throwable) {
                }
            }

            $message  = trans('admin_updated');
            $flashKey = 'success';

            // The admin chooses on the status form whether this update also
            // books the parcel. The Settings switch only says if the box starts
            // ticked. Nothing goes to Steadfast when the box is clear.
            $sendSteadfast = $request->input('send_steadfast') === '1';

            if ($order !== null && $status !== 'cancelled') {
                if ($sendSteadfast) {
                    if (!empty($order['steadfast_consignment_id'])) {
                        $message .= ' ' . trans('admin_steadfast_already');
                    } elseif (!steadfast_configured()) {
                        $message .= ' ' . trans('admin_steadfast_not_sent_not_ready');
                    } else {
                        $result = $this->bookSteadfast($id, $order);
                        if ($result['ok']) {
                            $message .= ' ' . trans('admin_steadfast_sent', ['code' => $this->steadfastCode($result)]);
                        } else {
                            $flashKey = 'error';
                            $message .= ' ' . trans('admin_steadfast_failed') . ' ' . steadfast_error_text($result['error']);
                        }
                    }
                } elseif (steadfast_configured()) {
                    // Auto-submit was not chosen: nothing goes to Steadfast.
                    // Tell the admin either way so the outcome is clear.
                    if (!empty($order['steadfast_consignment_id'])) {
                        $message .= ' ' . trans('admin_steadfast_already');
                    } else {
                        $message .= ' ' . trans('admin_steadfast_not_sent_unticked');
                    }
                }
            }

            $this->flash($flashKey, $message);
        }

        $this->redirect('/mf-dashboard/orders/' . $id);
    }

    /** Build the Steadfast create_order payload for one order. */
    private function steadfastPayload(array $order): array
    {
        $items = array_map(static fn(array $item): string => (string)$item['product_name'], $order['items'] ?? []);
        $description = implode(', ', array_slice($items, 0, 3));
        if (count($items) > 3) {
            $description .= ' +' . (count($items) - 3);
        }

        $address = trim(implode(', ', array_filter([
            trim((string)($order['shipping_address'] ?? '')),
            trim((string)($order['shipping_city'] ?? '')),
            trim((string)($order['shipping_postal'] ?? '')),
        ])));

        $payload = [
            'invoice'           => (string)$order['order_number'],
            'recipient_name'    => (string)$order['shipping_name'],
            'recipient_phone'   => preg_replace('/\D+/', '', (string)$order['shipping_phone']),
            'recipient_address' => $address,
            'cod_amount'        => strtolower((string)$order['payment_method']) === 'cod' ? (float)$order['total'] : 0,
            'item_description'  => mb_substr($description, 0, 250),
        ];

        $email = trim((string)($order['shipping_email'] ?? ''));
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $payload['recipient_email'] = $email;
        }
        $note = trim((string)($order['notes'] ?? ''));
        if ($note !== '') {
            $payload['note'] = mb_substr($note, 0, 250);
        }

        return $payload;
    }

    /**
     * Book one order with Steadfast and store the returned parcel ids.
     *
     * @return array{ok: bool, error: string, data: array}
     */
    private function bookSteadfast(int $orderId, array $order): array
    {
        $service = new \App\Services\Courier\SteadfastService();
        if (!$service->isConfigured()) {
            return ['ok' => false, 'error' => 'not_configured', 'data' => []];
        }

        $response = $service->createOrder($this->steadfastPayload($order));
        if (!$response['ok']) {
            return ['ok' => false, 'error' => $response['error'], 'data' => []];
        }

        $consignment = is_array($response['data']['consignment'] ?? null) ? $response['data']['consignment'] : [];
        $consignmentId = trim((string)($consignment['consignment_id'] ?? ''));
        if ($consignmentId === '') {
            return ['ok' => false, 'error' => trans('admin_steadfast_no_consignment'), 'data' => []];
        }

        $trackingCode = trim((string)($consignment['tracking_code'] ?? ''));
        $status       = trim((string)($consignment['status'] ?? 'in_review'));

        $this->orderModel->saveSteadfast($orderId, [
            'steadfast_consignment_id' => $consignmentId,
            'steadfast_tracking_code'  => $trackingCode,
            'steadfast_status'         => mb_substr($status, 0, 50),
            'steadfast_sent_at'        => date('Y-m-d H:i:s'),
        ]);

        return ['ok' => true, 'error' => '', 'data' => [
            'consignment_id' => $consignmentId,
            'tracking_code'  => $trackingCode,
            'status'         => $status,
        ]];
    }

    /** Tracking code, or the consignment id when no code came back. */
    private function steadfastCode(array $result): string
    {
        $data = $result['data'] ?? [];
        $code = trim((string)($data['tracking_code'] ?? ''));
        return $code !== '' ? $code : (string)($data['consignment_id'] ?? '');
    }

    /**
     * Let the designated admin (sazedulsazu94@gmail.com) edit the prices of
     * an order's line items (and shipping/discount) and recompute totals.
     */
    public function updateOrderPrice(wsit_Request $request, int $id): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/orders/' . $id);
        }

        $user = current_user();
        $allowed = is_array($user)
            && strtolower(trim((string)($user['email'] ?? ''))) === 'sazedulsazu94@gmail.com'
            && (int)($user['is_admin'] ?? 0) === 1;
        if (!$allowed) {
            $this->flash('error', trans('admin_not_found'));
            $this->redirect('/mf-dashboard/orders/' . $id);
        }

        $order = $this->orderModel->findWithItems($id);
        if ($order === null) {
            $this->flash('error', trans('order_not_found'));
            $this->redirect('/mf-dashboard/orders');
        }

        $itemIds   = (array)$request->input('item_id', []);
        $prices    = (array)$request->input('item_price', []);
        $quantities= (array)$request->input('item_qty', []);

        $shipping  = (float)$request->input('shipping', $order['shipping'] ?? 0);
        $discount  = (float)$request->input('discount', $order['discount'] ?? 0);
        if ($shipping < 0) { $shipping = 0; }
        if ($discount < 0) { $discount = 0; }

        $this->orderModel->beginTransaction();
        try {
            foreach ($itemIds as $i => $rawId) {
                $itemId = (int)$rawId;
                if ($itemId <= 0) {
                    continue;
                }
                $price = isset($prices[$i]) ? (float)$prices[$i] : 0;
                $qty   = isset($quantities[$i]) ? (int)$quantities[$i] : 1;
                if ($price < 0) { $price = 0; }
                if ($qty < 1) { $qty = 1; }
                $this->orderModel->updateItemPrice($itemId, $price, $qty);
            }
            $this->orderModel->recalcOrderTotals($id, $shipping, $discount);
            $this->orderModel->commit();
        } catch (\Throwable $e) {
            $this->orderModel->rollBack();
            $this->flash('error', trans('admin_updated') . ': ' . $e->getMessage());
            $this->redirect('/mf-dashboard/orders/' . $id);
        }

        $this->flash('success', trans('admin_updated'));
        $this->redirect('/mf-dashboard/orders/' . $id);
    }

    /** Update the shipping (delivery) address of one order. */
    public function updateShippingAddress(wsit_Request $request, int $id): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/orders/' . $id);
        }

        $order = $this->orderModel->findWithItems($id);
        if ($order === null) {
            $this->flash('error', trans('order_not_found'));
            $this->redirect('/mf-dashboard/orders');
        }

        $name    = trim((string)$request->input('shipping_name', ''));
        $email   = strtolower(trim((string)$request->input('shipping_email', '')));
        $phone   = trim((string)$request->input('shipping_phone', ''));
        $address = trim((string)$request->input('shipping_address', ''));
        $city    = trim((string)$request->input('shipping_city', ''));
        $postal  = trim((string)$request->input('shipping_postal', ''));

        if ($name === '' || $address === '' || $phone === '') {
            $this->flash('error', trans('admin_user_invalid'));
            $this->redirect('/mf-dashboard/orders/' . $id);
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->flash('error', trans('admin_user_invalid'));
            $this->redirect('/mf-dashboard/orders/' . $id);
        }

        $this->orderModel->updateShippingAddress($id, [
            'shipping_name'    => $name,
            'shipping_email'   => $email !== '' ? $email : null,
            'shipping_phone'   => $phone,
            'shipping_address' => $address,
            'shipping_city'    => $city !== '' ? $city : null,
            'shipping_postal'  => $postal !== '' ? $postal : null,
        ]);

        // Recompute the delivery charge for the new city, mirroring the
        // checkout calculation (city + product weight × quantity).
        $weight = 0.0;
        $variantModel = new \App\Models\wsit_ProductVariant();
        foreach ($order['items'] as $item) {
            $productId = (int)($item['product_id'] ?? 0);
            $product = $productId > 0 ? $this->productModel->find($productId) : null;
            $itemWeight = (float)($product['weight'] ?? 0);
            if ($product !== null) {
                foreach ($variantModel->forProduct($productId, false) as $variant) {
                    $variantPrice = (float)($variant['sale_price'] ?? 0) > 0
                        ? (float)$variant['sale_price']
                        : (float)($variant['price'] ?? 0);
                    if (abs($variantPrice - (float)($item['price'] ?? 0)) < 0.001) {
                        $itemWeight = (float)($variant['weight'] ?? 0);
                        break;
                    }
                }
            }
            $weight += $itemWeight * max(1, (int)($item['quantity'] ?? 1));
        }
        $weight = round($weight, 3);

        $shipCfg = shipping_config();
        $newShipping = (float)($order['shipping'] ?? 0);
        $newMethod   = $order['shipping_method'] ?? null;
        if (!empty($shipCfg['enabled'])) {
            $cityForLookup = $city !== '' ? $city : null;
            $available = shipping_available_methods($cityForLookup);
            $global = shipping_available_methods(null);
            if ($available === [] && $global !== []) {
                // City not served: keep the previous charge and method.
            } elseif ($available === [] && $global === []) {
                $newShipping = 0.0;
                $newMethod = null;
            } else {
                $chosen = null;
                $stored = trim((string)($order['shipping_method'] ?? ''));
                foreach ($available as $candidate) {
                    $en = shipping_method_name($candidate);
                    $bn = shipping_method_name($candidate, 'bn');
                    if ($stored !== '' && (mb_strtolower($en) === mb_strtolower($stored) || mb_strtolower($bn) === mb_strtolower($stored))) {
                        $chosen = $candidate;
                        break;
                    }
                }
                if ($chosen === null) {
                    $chosen = $available[0];
                }
                $newShipping = shipping_method_charge($chosen, (float)($order['subtotal'] ?? 0), $weight, $shipCfg['free_over']);
                $newMethod = shipping_method_name($chosen);
            }
        } else {
            $newShipping = 0.0;
            $newMethod = null;
        }

        $this->orderModel->recalcOrderTotals($id, $newShipping, (float)($order['discount'] ?? 0));
        $this->orderModel->updateShippingMethod($id, $newMethod);

        // Notify both the customer and the shop owner about the updated
        // delivery address (best effort; never blocks the redirect).
        $updatedOrder = $this->orderModel->findWithItems($id);
        if (is_array($updatedOrder)) {
            send_customer_order_confirmation_email($updatedOrder);
            send_admin_new_order_email($updatedOrder);
        }

        $this->flash('success', trans('admin_updated'));
        $this->redirect('/mf-dashboard/orders/' . $id);
    }

    /** Book this order with Steadfast from the order page. */
    public function steadfastSubmit(wsit_Request $request, int $id): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/orders/' . $id);
        }

        $order = $this->orderModel->findWithItems($id);
        if ($order === null) {
            $this->flash('error', trans('order_not_found'));
            $this->redirect('/mf-dashboard/orders');
        }
        if (!empty($order['steadfast_consignment_id'])) {
            $this->flash('success', trans('admin_steadfast_already'));
            $this->redirect('/mf-dashboard/orders/' . $id);
        }
        if ((string)$order['status'] === 'cancelled') {
            $this->flash('error', trans('admin_steadfast_cancelled'));
            $this->redirect('/mf-dashboard/orders/' . $id);
        }

        $result = $this->bookSteadfast($id, $order);
        if ($result['ok']) {
            $this->flash('success', trans('admin_steadfast_sent', ['code' => $this->steadfastCode($result)]));
        } else {
            $this->flash('error', trans('admin_steadfast_failed') . ' ' . steadfast_error_text($result['error']));
        }
        $this->redirect('/mf-dashboard/orders/' . $id);
    }

    /** Pull the current Steadfast delivery status for a booked parcel. */
    public function steadfastSync(wsit_Request $request, int $id): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/orders/' . $id);
        }

        $order = $this->orderModel->findWithItems($id);
        $consignmentId = $order !== null ? trim((string)($order['steadfast_consignment_id'] ?? '')) : '';
        if ($consignmentId === '') {
            $this->flash('error', trans('admin_steadfast_not_sent'));
            $this->redirect('/mf-dashboard/orders/' . $id);
        }

        $response = (new \App\Services\Courier\SteadfastService())->statusByConsignment($consignmentId);
        if (!$response['ok']) {
            $this->flash('error', trans('admin_steadfast_sync_failed') . ' ' . steadfast_error_text($response['error']));
            $this->redirect('/mf-dashboard/orders/' . $id);
        }

        $status = trim((string)($response['data']['delivery_status'] ?? ''));
        if ($status !== '') {
            $this->orderModel->saveSteadfast($id, ['steadfast_status' => mb_substr($status, 0, 50)]);
        }

        $this->flash('success', trans('admin_steadfast_synced') . ' ' . steadfast_status_label($status));
        $this->redirect('/mf-dashboard/orders/' . $id);
    }

    /** Save the Steadfast merchant API credentials and booking behaviour. */
    public function updateSteadfastSettings(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/settings');
        }

        $current = steadfast_settings();
        $enabled = $request->input('steadfast_enabled') === '1' ? '1' : '0';
        $auto    = $request->input('steadfast_auto_submit') === '1' ? '1' : '0';
        // Keys are pasted with stray spaces now and then; they are not part of
        // the value.
        $apiKey  = preg_replace('/\s+/', '', (string)$request->input('steadfast_api_key'));
        $secret  = preg_replace('/\s+/', '', (string)$request->input('steadfast_secret_key'));

        $effectiveKey    = $apiKey !== '' ? $apiKey : $current['api_key'];
        $effectiveSecret = $secret !== '' ? $secret : $current['secret_key'];
        if ($enabled === '1' && ($effectiveKey === '' || $effectiveSecret === '')) {
            $this->flash('error', trans('admin_steadfast_credentials_invalid'));
            $this->redirect('/mf-dashboard/settings');
        }

        $this->settingModel->set('steadfast_enabled', $enabled);
        $this->settingModel->set('steadfast_auto_submit', $auto);
        if ($apiKey !== '') {
            $this->settingModel->set('steadfast_api_key', $apiKey);
        }
        if ($secret !== '') {
            $this->settingModel->set('steadfast_secret_key', $secret);
        }

        $this->flash('success', trans('admin_steadfast_saved'));
        $this->redirect('/mf-dashboard/settings');
    }

    public function customers(): string
    {
        $metrics = $this->orderModel->customerMetrics();

        return $this->view('admin/wsit_customers', [
            'pageTitle'    => trans('admin_customer_analytics') . ' | ' . trans('admin'),
            'metrics'      => $metrics,
            'topCustomers' => $this->orderModel->topCustomers(8),
            'cities'       => $this->orderModel->customersByCity(8),
        ], 'wsit_admin_material');
    }

    public function deliveryTracking(wsit_Request $request): string
    {
        $filter = (string)$request->query('filter', 'queue');
        if (!in_array($filter, ['queue', 'delivered', 'all'], true)) {
            $filter = 'queue';
        }

        $queue = ($filter === 'queue' || $filter === 'all')
            ? $this->orderModel->deliveryQueue(15)
            : [];
        $delivered = ($filter === 'delivered' || $filter === 'all')
            ? $this->orderModel->recentlyDelivered(15)
            : [];

        // The courier panel is the source of truth for parcel state, so each
        // load asks Steadfast for the parcels shown here. The saved value stays
        // when the API is off, unreachable, or the parcel is finished.
        $steadfastReady = steadfast_configured();
        $sync = $steadfastReady
            ? $this->syncSteadfastRows(array_merge($queue, $delivered))
            : ['checked' => 0, 'failed' => 0];

        if ($sync['checked'] > 0) {
            $queue = ($filter === 'queue' || $filter === 'all')
                ? $this->orderModel->deliveryQueue(15)
                : [];
            $delivered = ($filter === 'delivered' || $filter === 'all')
                ? $this->orderModel->recentlyDelivered(15)
                : [];
        }

        return $this->view('admin/wsit_delivery-tracking', [
            'pageTitle'      => trans('admin_delivery_tracking') . ' | ' . trans('admin'),
            'filter'         => $filter,
            'queue'          => $queue,
            'delivered'      => $delivered,
            'statusCounts'   => $this->orderModel->statusCounts(),
            'delivery'       => $this->orderModel->deliveryRate(),
            'steadfastReady' => $steadfastReady,
            'sync'           => $sync,
        ], 'wsit_admin_material');
    }

    /**
     * Read the current Steadfast state of the parcels on the tracking page.
     *
     * @param array<int,array<string,mixed>> $orders
     * @return array{checked:int, failed:int}
     */
    private function syncSteadfastRows(array $orders): array
    {
        $service = new \App\Services\Courier\SteadfastService();
        $finished = ['delivered', 'partial_delivered', 'cancelled', 'hold'];
        $seen = [];
        $checked = 0;
        $failed = 0;

        foreach ($orders as $order) {
            $consignment = trim((string)($order['steadfast_consignment_id'] ?? ''));
            if ($consignment === '' || isset($seen[$consignment])) {
                continue;
            }
            $seen[$consignment] = true;
            if (in_array(strtolower((string)($order['steadfast_status'] ?? '')), $finished, true)) {
                continue;
            }
            // Keep one page load quick even when many parcels are in flight.
            if ($checked >= 15) {
                break;
            }

            $checked++;
            $response = $service->statusByConsignment($consignment);
            if (!$response['ok']) {
                $failed++;
                continue;
            }

            $fields = [];
            $status = strtolower(trim((string)($response['data']['delivery_status'] ?? '')));
            // "unknown" means Steadfast has no state for the parcel yet; keep
            // the saved label instead of overwriting it with nothing useful.
            if ($status !== '' && $status !== 'unknown') {
                $fields['steadfast_status'] = mb_substr($status, 0, 50);
            }
            $tracking = trim((string)($response['data']['tracking_code'] ?? ''));
            if ($tracking !== '') {
                $fields['steadfast_tracking_code'] = mb_substr($tracking, 0, 60);
            }
            if ($fields !== []) {
                $this->orderModel->saveSteadfast((int)$order['id'], $fields);
            }
        }

        return ['checked' => $checked, 'failed' => $failed];
    }

    public function support(): string
    {
        return $this->view('admin/wsit_support', [
            'pageTitle'    => trans('admin_support') . ' | ' . trans('admin'),
            'contactEmail' => $this->settingModel->get('contact_email', 'support@methofresh.com'),
            'phone'        => $this->settingModel->get('footer_phone', '+880 1711-111111'),
            'address'      => $this->settingModel->get(
                app_locale() === 'bn' ? 'footer_address_bn' : 'footer_address_en',
                $this->settingModel->get(app_locale() === 'bn' ? 'footer_address_en' : 'footer_address_bn', '')
            ),
        ], 'wsit_admin_material');
    }

    public function contactMessages(wsit_Request $request): string
    {
        $perPage = 30;
        $page    = max(1, (int)$request->query('page', 1));
        $offset  = ($page - 1) * $perPage;

        return $this->view('admin/wsit_messages', [
            'pageTitle' => trans('admin_messages') . ' | ' . trans('admin'),
            'messages'  => $this->contactMessageModel->all($perPage, $offset),
            'total'     => $this->contactMessageModel->countAll(),
            'unread'    => $this->contactMessageModel->unreadCount(),
            'page'      => $page,
            'perPage'   => $perPage,
        ], 'wsit_admin_material');
    }

    public function markContactMessageRead(wsit_Request $request, int $id): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/messages');
        }

        $this->contactMessageModel->markAsRead($id);
        $this->flash('success', trans('admin_message_marked_read'));
        $this->redirect('/mf-dashboard/messages');
    }

    public function deleteContactMessage(wsit_Request $request, int $id): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/messages');
        }

        $this->contactMessageModel->deleteById($id);
        $this->flash('success', trans('admin_deleted'));
        $this->redirect('/mf-dashboard/messages');
    }

    public function newsletterSubscribers(wsit_Request $request): string
    {
        $perPage = 30;
        $page    = max(1, (int)$request->query('page', 1));
        $offset  = ($page - 1) * $perPage;

        return $this->view('admin/wsit_subscribers', [
            'pageTitle'   => trans('admin_subscribers') . ' | ' . trans('admin'),
            'subscribers' => $this->newsletterModel->all($perPage, $offset),
            'total'       => $this->newsletterModel->countAll(),
            'active'      => $this->newsletterModel->countActive(),
            'page'        => $page,
            'perPage'     => $perPage,
        ], 'wsit_admin_material');
    }

    public function deleteNewsletterSubscriber(wsit_Request $request, int $id): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/subscribers');
        }

        $this->newsletterModel->deleteById($id);
        $this->flash('success', trans('admin_deleted'));
        $this->redirect('/mf-dashboard/subscribers');
    }

    // ------------------------------------------------------------------
    // User management (registered customers + staff accounts).
    // ------------------------------------------------------------------

    public function users(wsit_Request $request): string
    {
        $search   = trim((string)$request->query('q', ''));
        $perPage  = 20;
        $page     = max(1, (int)$request->query('page', 1));
        $offset   = ($page - 1) * $perPage;
        $total    = $this->userModel->countAll($search);
        $guestOrders = $this->userModel->guestOrderEmails();

        return $this->view('admin/wsit_users', [
            'pageTitle'   => trans('admin_users') . ' | ' . trans('admin'),
            'users'       => $this->userModel->allPaginated($search, $perPage, $offset),
            'total'       => $total,
            'customers'   => $this->userModel->count(),
            'admins'      => $this->userModel->countAdmins(),
            'search'      => $search,
            'page'        => $page,
            'perPage'     => $perPage,
            'guestOrders' => $guestOrders,
        ], 'wsit_admin_material');
    }

    public function createUserForm(): string
    {
        return $this->view('admin/wsit_user_form', [
            'pageTitle' => trans('admin_user_create') . ' | ' . trans('admin'),
            'user'      => null,
        ], 'wsit_admin_material');
    }

    public function createUser(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/users/create');
        }

        $name    = trim((string)$request->input('name', ''));
        $nameBn  = trim((string)$request->input('name_bn', ''));
        $email   = strtolower(trim((string)$request->input('email', '')));
        $phone   = trim((string)$request->input('phone', ''));
        $city    = trim((string)$request->input('city', ''));
        $pass    = (string)$request->input('password', '');
        $isAdmin = (int)$request->input('is_admin', 0) === 1;

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 6) {
            $this->flash('error', trans('admin_user_invalid'));
            $this->redirect('/mf-dashboard/users/create');
        }
        if ($this->userModel->findByEmail($email)) {
            $this->flash('error', trans('admin_user_email_taken'));
            $this->redirect('/mf-dashboard/users/create');
        }

        $newId = $this->userModel->create([
            'name'     => $name,
            'name_bn'  => $nameBn !== '' ? $nameBn : null,
            'email'    => $email,
            'phone'    => $phone,
            'city'     => $city,
            'password' => $pass,
            'is_admin' => $isAdmin ? 1 : 0,
        ]);

        // Guest orders placed with this e-mail now belong to this account,
        // so they show up in the customer's order history.
        try {
            $this->orderModel->linkGuestOrders($newId, $email);
        } catch (\Throwable) {
        }

        $this->flash('success', trans('admin_created'));
        $this->redirect('/mf-dashboard/users');
    }

    public function editUserForm(int $id): string
    {
        $user = $this->userModel->find($id);
        if (!$user) {
            $this->flash('error', trans('admin_not_found'));
            $this->redirect('/mf-dashboard/users');
        }

        return $this->view('admin/wsit_user_form', [
            'pageTitle' => trans('admin_user_edit') . ' | ' . trans('admin'),
            'user'      => $user,
        ], 'wsit_admin_material');
    }

    public function updateUser(wsit_Request $request, int $id): void
    {
        $back = '/mf-dashboard/users/' . $id . '/edit';
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect($back);
        }

        $user = $this->userModel->find($id);
        if (!$user) {
            $this->flash('error', trans('admin_not_found'));
            $this->redirect('/mf-dashboard/users');
        }

        $name    = trim((string)$request->input('name', ''));
        $nameBn  = trim((string)$request->input('name_bn', ''));
        $email   = strtolower(trim((string)$request->input('email', '')));
        $phone   = trim((string)$request->input('phone', ''));
        $city    = trim((string)$request->input('city', ''));
        $pass    = (string)$request->input('password', '');
        $isAdmin = (int)$request->input('is_admin', 0) === 1;
        $current = current_user();

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->flash('error', trans('admin_user_invalid'));
            $this->redirect($back);
        }
        if ($this->userModel->findByEmailExcluding($email, $id)) {
            $this->flash('error', trans('admin_user_email_taken'));
            $this->redirect($back);
        }
        // Never let the last admin (or anyone) demote their own account —
        // otherwise the dashboard could end up with no way back in.
        if ((int)$user['is_admin'] === 1 && (!$isAdmin || ($current && (int)$current['id'] === $id))) {
            if ($this->userModel->countAdmins() <= 1) {
                $this->flash('error', trans('admin_user_last_admin'));
                $this->redirect($back);
            }
        }

        $data = [
            'name'     => $name,
            'name_bn'  => $nameBn !== '' ? $nameBn : null,
            'email'    => $email,
            'phone'    => $phone,
            'city'     => $city,
            'is_admin' => $isAdmin ? 1 : 0,
        ];
        if ($pass !== '') {
            if (strlen($pass) < 6) {
                $this->flash('error', trans('admin_user_invalid'));
                $this->redirect($back);
            }
            $data['password'] = password_hash($pass, PASSWORD_DEFAULT);
            // A real password means the account is no longer waiting for
            // the customer to pick one (it may have been created for them
            // automatically at checkout).
            $this->userModel->markPasswordSet($id);
        }

        $this->userModel->updateProfile($id, $data);
        $this->flash('success', trans('admin_saved'));
        $this->redirect('/mf-dashboard/users');
    }

    public function deleteUser(wsit_Request $request, int $id): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/users');
        }

        $current = current_user();
        if ($current && (int)$current['id'] === $id) {
            $this->flash('error', trans('admin_user_cannot_delete_self'));
            $this->redirect('/mf-dashboard/users');
        }

        $user = $this->userModel->find($id);
        if (!$user) {
            $this->flash('error', trans('admin_not_found'));
            $this->redirect('/mf-dashboard/users');
        }
        if ((int)$user['is_admin'] === 1 && $this->userModel->countAdmins() <= 1) {
            $this->flash('error', trans('admin_user_last_admin'));
            $this->redirect('/mf-dashboard/users');
        }

        $this->userModel->deleteById($id);
        $this->flash('success', trans('admin_deleted'));
        $this->redirect('/mf-dashboard/users');
    }

    /**
     * Create the missing accounts for guest orders.
     *
     * Guest checkout creates the account automatically now, but orders that
     * were placed before that (or imported) are still floating with no
     * customer behind them. This creates an account for every such e-mail
     * and links the orders to it.
     */
    public function createGuestAccounts(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/users');
        }

        $created = 0;
        $linked  = 0;

        foreach ($this->userModel->guestOrderEmails() as $row) {
            $email = strtolower(trim((string)($row['email'] ?? '')));
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            // An account that already exists just needs the orders attached.
            $existing = $this->userModel->findByEmail($email);
            if ($existing !== null) {
                $linked += $this->orderModel->linkGuestOrders((int)$existing['id'], $email);
                continue;
            }
            $id = $this->userModel->createForGuestOrder([
                'email'   => $email,
                'name'    => (string)($row['name'] ?? ''),
                'phone'   => (string)($row['phone'] ?? ''),
                'address' => (string)($row['address'] ?? ''),
                'city'    => (string)($row['city'] ?? ''),
            ]);
            if ($id > 0) {
                $created++;
                $linked += $this->orderModel->linkGuestOrders($id, $email);
            }
        }

        if ($created === 0 && $linked === 0) {
            $this->flash('info', trans('admin_users_no_guest_orders'));
        } else {
            $this->flash('success', trans('admin_users_guest_orders_done', [
                'created' => $created,
                'linked'  => $linked,
            ]));
        }
        $this->redirect('/mf-dashboard/users');
    }

    public function settings(): string
    {
        $frontendLocale = $this->settingModel->get('default_locale_frontend', default_locale('frontend'));
        $dashboardLocale = $this->settingModel->get('default_locale_dashboard', default_locale('dashboard'));

        return $this->view('admin/wsit_settings', [
            'pageTitle'       => trans('admin_settings') . ' | ' . trans('admin'),
            'frontendLocale'  => $frontendLocale,
            'dashboardLocale' => $dashboardLocale,
            // The dashboard always renders in its default locale now, so the
            // "switch to that URL" hint can never be out of date.
            'globalLocale'    => $dashboardLocale,
            'contactEmail'    => $this->settingModel->get('contact_email', 'support@methofresh.com'),
            'autoAccount'     => auto_create_account_on_order(),
            'requireLogin'    => require_login_for_existing_account(),
            'steadfast'       => steadfast_settings(),
        ], 'wsit_admin_material');
    }

    /**
     * Central Media Library: every image stored under assets/img.
     */
    public function mediaLibrary(wsit_Request $request): string
    {
        $files = server_images();
        $totalSize = 0;
        foreach ($files as $file) {
            $totalSize += (int)($file['size'] ?? 0);
        }

        return $this->view('admin/wsit_media', [
            'pageTitle' => trans('admin_media') . ' | ' . trans('admin'),
            'files'     => $files,
            'totalSize' => $totalSize,
            'pick'      => (string)$request->query('pick', ''),
        ], 'wsit_admin_material');
    }

    /**
     * JSON image list for the Media Library picker buttons that sit next to
     * every image upload field in the dashboard.
     */
    public function mediaList(wsit_Request $request): void
    {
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

        $images = [];
        foreach (server_images() as $file) {
            $mtime = (int)($file['mtime'] ?? 0);
            $path  = (string)$file['path'];
            $images[] = [
                'name'   => (string)$file['name'],
                'url'    => (string)$file['url'],
                'path'   => $path,
                'type'   => strtoupper(pathinfo((string)$file['name'], PATHINFO_EXTENSION)),
                'size'   => format_file_size((int)($file['size'] ?? 0)),
                'date'   => date('M j, Y', $mtime),
                'month'  => date('Y-m', $mtime),
                'folder' => $folderOf($path),
            ];
        }

        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(['images' => $images], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    public function uploadMedia(wsit_Request $request): void
    {
        $isAjax = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
            || str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');

        if (!verify_csrf($request->input('_token'))) {
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(403);
                echo json_encode(['ok' => false, 'error' => trans('validate_token')]);
                exit;
            }
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/media');
        }

        $uploads = $_FILES['files'] ?? null;
        if (!is_array($uploads) || !is_array($uploads['name'] ?? null)) {
            $this->flash('error', trans('admin_media_upload_error'));
            $this->redirect('/mf-dashboard/media');
        }

        $dir = public_path('assets/img/uploads');
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            $this->flash('error', trans('admin_media_upload_error'));
            $this->redirect('/mf-dashboard/media');
        }

        $allowed = [
            'image/jpeg'    => 'jpg',
            'image/png'     => 'png',
            'image/gif'     => 'gif',
            'image/webp'    => 'webp',
            'image/svg+xml' => 'svg',
        ];
        $saved = 0;
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $limit = min(count($uploads['name']), 10);

        for ($i = 0; $i < $limit; $i++) {
            if ((int)($uploads['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                continue;
            }
            if ((int)($uploads['size'][$i] ?? 0) > 2 * 1024 * 1024) {
                continue;
            }

            $tmpName = (string)($uploads['tmp_name'][$i] ?? '');
            if ($tmpName === '' || !is_uploaded_file($tmpName)) {
                continue;
            }
            $mime = $finfo->file($tmpName) ?: '';
            $ext  = $allowed[$mime] ?? null;
            if ($ext === null) {
                continue;
            }

            $name = 'media-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
            if (move_uploaded_file($tmpName, $dir . DIRECTORY_SEPARATOR . $name)) {
                $saved++;
            }
        }

        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            echo json_encode([
                'ok'       => $saved > 0,
                'uploaded' => $saved,
                'message'  => $saved > 0
                    ? trans('admin_media_uploaded', ['n' => $saved])
                    : trans('admin_media_upload_error'),
            ], JSON_UNESCAPED_SLASHES);
            exit;
        }

        if ($saved > 0) {
            $this->flash('success', trans('admin_media_uploaded', ['n' => $saved]));
        } else {
            $this->flash('error', trans('admin_media_upload_error'));
        }
        $this->redirect('/mf-dashboard/media');
    }

    public function deleteMedia(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/media');
        }

        $paths = $request->input('image_path', []);
        if (!is_array($paths)) {
            $paths = [$paths];
        }

        $deleted = 0;
        $blocked = 0;

        foreach ($paths as $path) {
            $path = trim((string)$path);
            $valid = str_starts_with($path, 'assets/img/')
                && !str_contains($path, '..')
                && preg_match('/\.(jpe?g|png|gif|webp|svg|ico)$/i', $path)
                && is_file(public_path($path));

            if (!$valid || !media_image_deletable($path)) {
                $blocked++;
                continue;
            }

            if (!@unlink(public_path($path))) {
                $blocked++;
                continue;
            }

            // If the logo, favicon or sidebar logo also uses this file, give
            // each of them its own copy so they survive this deletion.
            $this->detachSharedImage($path);

            // Remove its generated watermark copies too.
            $name = basename($path);
            foreach (array_merge(
                glob(public_path('assets/img/wm/' . $name)) ?: [],
                glob(public_path('assets/img/wm/*/' . $name)) ?: []
            ) as $derived) {
                if (is_file($derived)) {
                    @unlink($derived);
                }
            }

            $deleted++;
        }

        // The Media Library picker dialog asks for JSON and stays open.
        $wantsJson = stripos((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''), 'xmlhttprequest') !== false
            || stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;
        if ($wantsJson) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            echo json_encode([
                'deleted' => $deleted,
                'blocked' => $blocked,
                'message' => $deleted > 0
                    ? trans('admin_media_bulk_deleted', ['n' => $deleted])
                    : trans('admin_media_delete_error'),
            ], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            exit;
        }

        if ($deleted > 0) {
            $this->flash('success', trans('admin_media_bulk_deleted', ['n' => $deleted]));
        } elseif ($blocked > 0) {
            $this->flash('error', trans('admin_media_delete_error'));
        }

        $this->redirect('/mf-dashboard/media');
    }

    /**
     * How accounts behave when a customer orders.
     */
    public function updateAccountSettings(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/settings');
        }

        $this->settingModel->set(
            'auto_create_account_on_order',
            (int)$request->input('auto_create_account_on_order', 0) === 1 ? '1' : '0'
        );
        $this->settingModel->set(
            'require_login_for_existing_account',
            (int)$request->input('require_login_for_existing_account', 0) === 1 ? '1' : '0'
        );

        $this->flash('success', trans('admin_settings_saved'));
        $this->redirect('/mf-dashboard/settings');
    }

    public function updateRecentOrderPopupSettings(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/settings');
        }

        $this->settingModel->set(
            'recent_order_popup_enabled',
            (int)$request->input('recent_order_popup_enabled', 0) === 1 ? '1' : '0'
        );

        $show = (int)$request->input('recent_order_popup_show_seconds', 5);
        $show = max(3, min(15, $show));
        $this->settingModel->set('recent_order_popup_show_seconds', (string)$show);

        $interval = (int)$request->input('recent_order_popup_interval_seconds', 4);
        $interval = max(2, min(20, $interval));
        $this->settingModel->set('recent_order_popup_interval_seconds', (string)$interval);

        $this->flash('success', trans('admin_settings_saved'));
        $this->redirect('/mf-dashboard/settings');
    }

    public function seoSettings(): string
    {
        return $this->view('admin/wsit_seo', [
            'pageTitle' => trans('admin_seo') . ' | ' . trans('admin'),
        ], 'wsit_admin_material');
    }

    public function updateSeoSettings(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/seo');
        }

        $fields = [
            'seo_og_image',
            'seo_org_name',
            'seo_twitter_handle',
            'seo_default_description',
        ];

        foreach ($fields as $field) {
            $value = trim((string)$request->input($field, ''));
            $this->settingModel->set($field, $value);
        }

        $this->flash('success', trans('admin_settings_saved'));
        $this->redirect('/mf-dashboard/seo');
    }

    public function updateSettings(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/settings');
        }

        $frontend  = (string)$request->input('locale_frontend', '');
        $dashboard = (string)$request->input('locale_dashboard', '');
        $changed   = false;

        if (is_locale($frontend)) {
            $this->settingModel->set('default_locale_frontend', $frontend);
            $changed = true;
        }
        if (is_locale($dashboard)) {
            $this->settingModel->set('default_locale_dashboard', $dashboard);
            $changed = true;
        }

        if ($changed) {
            $this->flash('success', trans('admin_settings_saved'));
        }
        $this->redirect('/mf-dashboard/settings');
    }

    public function updateLogo(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/settings');
        }

        // Pick an already-uploaded image from the server.
        $selectLogo = trim((string)$request->input('select_logo', ''));
        if ($selectLogo !== '') {
            if (str_starts_with($selectLogo, 'assets/img/uploads/') && is_file(public_path($selectLogo))) {
                $this->settingModel->set('site_logo', $selectLogo);
                $this->flash('success', trans('admin_logo_saved'));
            } else {
                $this->flash('error', trans('admin_logo_upload_error'));
            }
            $this->redirect('/mf-dashboard/settings');
        }

        // Remove the current logo.
        if ($request->input('remove_logo') === '1') {
            $this->removeStoredLogo();
            $this->flash('success', trans('admin_logo_removed'));
            $this->redirect('/mf-dashboard/settings');
        }

        // Always save dimensions — admin can resize without re-uploading.
        $h = max(10, min(200, (int)$request->input('logo_height', '40')));
        $w = max(0,  min(600, (int)$request->input('logo_width',  '0')));
        $this->settingModel->set('logo_height', (string)$h);
        $this->settingModel->set('logo_width',  (string)$w);

        $file = $request->file('logo');
        $hasFile = $file !== null && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK;

        if (!$hasFile) {
            // No file chosen — dimensions saved, redirect back.
            $this->flash('success', trans('admin_logo_saved'));
            $this->redirect('/mf-dashboard/settings');
        }

        $allowed = [
            'image/jpeg'    => 'jpg',
            'image/png'     => 'png',
            'image/gif'     => 'gif',
            'image/webp'    => 'webp',
            'image/svg+xml' => 'svg',
        ];
        $tmpName = (string)($file['tmp_name'] ?? '');
        $finfo   = new \finfo(FILEINFO_MIME_TYPE);
        $mime    = $finfo->file($tmpName) ?: (string)($file['type'] ?? '');
        $ext     = $allowed[$mime] ?? null;

        if ($ext === null || (int)($file['size'] ?? 0) > 2 * 1024 * 1024) {
            $this->flash('error', trans('admin_logo_upload_error'));
            $this->redirect('/mf-dashboard/settings');
        }

        $dir = public_path('assets/img/uploads');
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            $this->flash('error', trans('admin_logo_upload_error'));
            $this->redirect('/mf-dashboard/settings');
        }

        $name = 'logo-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
        $dest = $dir . DIRECTORY_SEPARATOR . $name;

        if (!move_uploaded_file($tmpName, $dest)) {
            $this->flash('error', trans('admin_logo_upload_error'));
            $this->redirect('/mf-dashboard/settings');
        }

        $this->removeStoredLogo();
        $this->settingModel->set('site_logo', 'assets/img/uploads/' . $name);
        $this->flash('success', trans('admin_logo_saved'));
        $this->redirect('/mf-dashboard/settings');
    }

    public function updateSidebarLogo(wsit_Request $request): void
    {
        $returnTo = $request->input('return_to') === 'media'
            ? '/mf-dashboard/media'
            : '/mf-dashboard/settings';

        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect($returnTo);
        }

        // Pick an image already stored on the server (uploads, product
        // photos, category artwork, etc.).
        $selectLogo = trim((string)$request->input('select_logo', ''));
        if ($selectLogo !== '') {
            $validImage = str_starts_with($selectLogo, 'assets/img/')
                && !str_contains($selectLogo, '..')
                && preg_match('/\.(jpe?g|png|gif|webp|svg|ico)$/i', $selectLogo)
                && is_file(public_path($selectLogo));
            if ($validImage) {
                $this->settingModel->set('sidebar_logo', $selectLogo);
                $this->flash('success', trans('admin_sidebar_logo_saved'));
            } else {
                $this->flash('error', trans('admin_logo_upload_error'));
            }
            $this->redirect($returnTo);
        }

        // Remove the current sidebar logo.
        if ($request->input('remove_sidebar_logo') === '1') {
            $this->removeStoredSidebarLogo();
            $this->flash('success', trans('admin_sidebar_logo_removed'));
            $this->redirect($returnTo);
        }

        $file = $request->file('sidebar_logo');
        $hasFile = $file !== null && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK;

        if (!$hasFile) {
            $this->flash('success', trans('admin_settings_saved'));
            $this->redirect($returnTo);
        }

        $allowed = [
            'image/jpeg'    => 'jpg',
            'image/png'     => 'png',
            'image/gif'     => 'gif',
            'image/webp'    => 'webp',
            'image/svg+xml' => 'svg',
        ];
        $tmpName = (string)($file['tmp_name'] ?? '');
        $finfo   = new \finfo(FILEINFO_MIME_TYPE);
        $mime    = $finfo->file($tmpName) ?: (string)($file['type'] ?? '');
        $ext     = $allowed[$mime] ?? null;

        if ($ext === null || (int)($file['size'] ?? 0) > 2 * 1024 * 1024) {
            $this->flash('error', trans('admin_logo_upload_error'));
            $this->redirect($returnTo);
        }

        $dir = public_path('assets/img/uploads');
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            $this->flash('error', trans('admin_logo_upload_error'));
            $this->redirect($returnTo);
        }

        $name = 'sidebar-logo-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
        $dest = $dir . DIRECTORY_SEPARATOR . $name;

        if (!move_uploaded_file($tmpName, $dest)) {
            $this->flash('error', trans('admin_logo_upload_error'));
            $this->redirect($returnTo);
        }

        $this->removeStoredSidebarLogo();
        $this->settingModel->set('sidebar_logo', 'assets/img/uploads/' . $name);
        $this->flash('success', trans('admin_sidebar_logo_saved'));
        $this->redirect($returnTo);
    }

    public function deleteUploadedImage(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/settings');
        }

        $path = trim((string)$request->input('image_path', ''));
        if ($path === '' || !str_starts_with($path, 'assets/img/uploads/') || !is_file(public_path($path))) {
            $this->flash('error', trans('admin_logo_upload_error'));
            $this->redirect('/mf-dashboard/settings');
        }

        // Another image setting may use the same file; keep its own copy.
        // The form says which block the delete button belongs to.
        $section = (string)$request->input('section', 'logo');
        $keepKey = $section === 'favicon'
            ? 'site_favicon'
            : ($section === 'sidebar' ? 'sidebar_logo' : 'site_logo');
        $this->detachSharedImage($path, $keepKey);

        // Keep the setting consistent if the deleted file was in use.
        if ($this->settingModel->get('site_logo', '') === $path) {
            $this->settingModel->set('site_logo', '');
        }
        if ($this->settingModel->get('site_favicon', '') === $path) {
            $this->settingModel->set('site_favicon', '');
        }
        if ($this->settingModel->get('sidebar_logo', '') === $path) {
            $this->settingModel->set('sidebar_logo', '');
        }

        @unlink(public_path($path));
        $this->flash('success', trans('admin_deleted'));
        $this->redirect('/mf-dashboard/settings');
    }

    /**
     * Image settings (site logo, favicon, sidebar logo) can point to the same
     * uploaded file. Before that file is deleted, every other setting that
     * uses it gets its own copy, so deleting one image never removes another.
     */
    private function detachSharedImage(string $path, string $keepKey = ''): void
    {
        $map = [
            'site_logo'    => 'logo',
            'site_favicon' => 'favicon',
            'sidebar_logo' => 'sidebar-logo',
        ];

        foreach ($map as $key => $prefix) {
            if ($key === $keepKey) {
                continue;
            }
            if ($this->settingModel->get($key, '') !== $path) {
                continue;
            }

            $copy = $this->copyUploadedImage($path, $prefix);
            if ($copy !== '') {
                $this->settingModel->set($key, $copy);
            }
        }
    }

    private function copyUploadedImage(string $path, string $prefix): string
    {
        $source = public_path($path);
        if (!is_file($source)) {
            return '';
        }

        $dir = public_path('assets/img/uploads');
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            return '';
        }

        $ext = strtolower(pathinfo($source, PATHINFO_EXTENSION)) ?: 'png';
        $name = $prefix . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
        $dest = $dir . DIRECTORY_SEPARATOR . $name;

        return @copy($source, $dest) ? 'assets/img/uploads/' . $name : '';
    }

    private function removeStoredLogo(): void
    {
        $current = $this->settingModel->get('site_logo', '');
        if ($current !== '' && str_starts_with($current, 'assets/img/uploads/')) {
            $this->detachSharedImage($current, 'site_logo');
            $file = public_path($current);
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $this->settingModel->set('site_logo', '');
    }

    private function removeStoredSidebarLogo(): void
    {
        $current = $this->settingModel->get('sidebar_logo', '');
        if ($current !== '' && str_starts_with($current, 'assets/img/uploads/')) {
            $this->detachSharedImage($current, 'sidebar_logo');
            $file = public_path($current);
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $this->settingModel->set('sidebar_logo', '');
    }

    public function updateFavicon(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/settings');
        }

        // Pick an already-uploaded image from the server.
        $selectFavicon = trim((string)$request->input('select_favicon', ''));
        if ($selectFavicon !== '') {
            if (str_starts_with($selectFavicon, 'assets/img/uploads/') && is_file(public_path($selectFavicon))) {
                $this->settingModel->set('site_favicon', $selectFavicon);
                $this->flash('success', trans('admin_favicon_saved'));
            } else {
                $this->flash('error', trans('admin_favicon_upload_error'));
            }
            $this->redirect('/mf-dashboard/settings');
        }

        // Remove the current favicon (same endpoint, form button).
        if ($request->input('remove_favicon') === '1') {
            $this->removeStoredFavicon();
            $this->flash('success', trans('admin_favicon_removed'));
            $this->redirect('/mf-dashboard/settings');
        }

        $file = $request->file('favicon');
        $hasFile = $file !== null && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK;

        if (!$hasFile) {
            $this->flash('error', trans('admin_favicon_upload_error'));
            $this->redirect('/mf-dashboard/settings');
        }

        $allowed = [
            'image/jpeg'               => 'jpg',
            'image/png'                => 'png',
            'image/gif'                => 'gif',
            'image/webp'               => 'webp',
            'image/svg+xml'            => 'svg',
            'image/x-icon'             => 'ico',
            'image/vnd.microsoft.icon' => 'ico',
        ];
        // Use finfo for real MIME detection — browser-supplied type is unreliable on Windows.
        $tmpName = (string)($file['tmp_name'] ?? '');
        $finfo   = new \finfo(FILEINFO_MIME_TYPE);
        $mime    = $finfo->file($tmpName) ?: (string)($file['type'] ?? '');
        // .ico files may be detected as application/octet-stream by finfo; fall back to browser MIME.
        if (!isset($allowed[$mime])) {
            $mime = (string)($file['type'] ?? '');
        }
        $ext = $allowed[$mime] ?? null;

        if ($ext === null || (int)($file['size'] ?? 0) > 1024 * 1024) {
            $this->flash('error', trans('admin_favicon_upload_error'));
            $this->redirect('/mf-dashboard/settings');
        }

        $dir = public_path('assets/img/uploads');
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            $this->flash('error', trans('admin_favicon_upload_error'));
            $this->redirect('/mf-dashboard/settings');
        }

        $name = 'favicon-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
        $dest = $dir . DIRECTORY_SEPARATOR . $name;

        if (!move_uploaded_file($tmpName, $dest)) {
            $this->flash('error', trans('admin_favicon_upload_error'));
            $this->redirect('/mf-dashboard/settings');
        }

        $this->removeStoredFavicon();
        $this->settingModel->set('site_favicon', 'assets/img/uploads/' . $name);
        $this->flash('success', trans('admin_favicon_saved'));
        $this->redirect('/mf-dashboard/settings');
    }

    private function removeStoredFavicon(): void
    {
        $current = $this->settingModel->get('site_favicon', '');
        if ($current !== '' && str_starts_with($current, 'assets/img/uploads/')) {
            $this->detachSharedImage($current, 'site_favicon');
            $file = public_path($current);
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $this->settingModel->set('site_favicon', '');
    }

    public function updateContactCaptcha(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/settings');
        }

        $enabled = $request->input('contact_captcha') === '1' ? '1' : '0';
        $this->settingModel->set('contact_captcha', $enabled);
        $this->flash('success', trans('admin_contact_captcha_saved'));
        $this->redirect('/mf-dashboard/settings');
    }

    public function updateContactEmail(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/settings');
        }

        $email = trim((string)$request->input('contact_email'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->flash('error', trans('admin_contact_email_invalid'));
            $this->redirect('/mf-dashboard/settings');
        }

        $this->settingModel->set('contact_email', $email);
        $this->flash('success', trans('admin_contact_email_saved'));
        $this->redirect('/mf-dashboard/settings');
    }

    /**
     * Outgoing mail (SMTP) settings.
     *
     * The host's default sendmail relay accepts mail from PHP and then drops
     * it, so order and contact notifications need an authenticated mailbox to
     * submit through.
     */
    public function updateMailSettings(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/settings');
        }

        $enabled  = $request->input('smtp_enabled') === '1' ? '1' : '0';
        $host     = trim((string)$request->input('smtp_host'));
        $port     = (int)$request->input('smtp_port', mf_smtp_default_port());
        $secure   = strtolower(trim((string)$request->input('smtp_secure', 'ssl')));
        $username = trim((string)$request->input('smtp_username'));
        // App Passwords are shown with spaces; they are not part of the value.
        $password = preg_replace('/\s+/', '', (string)$request->input('smtp_password'));

        if (!in_array($secure, ['ssl', 'tls', 'none'], true)) {
            $secure = 'ssl';
        }
        if ($port < 1 || $port > 65535) {
            $port = mf_smtp_default_port();
        }

        // The browser password manager can fill these boxes after the page has
        // loaded, so the form marks each one until the admin actually types in
        // it; an untouched box must never replace the saved credentials.
        if ($request->input('smtp_username_locked') === '1') {
            $username = mf_smtp_settings()['username'];
        }
        if ($request->input('smtp_password_locked') === '1') {
            $password = '';
        }

        // A blank password field keeps the stored one, so the form can be
        // re-saved without revealing the secret.
        $hasPassword = $password !== '' || mf_smtp_settings()['password'] !== '';
        if ($enabled === '1' && (!filter_var($username, FILTER_VALIDATE_EMAIL) || !$hasPassword)) {
            $this->flash('error', trans('admin_mail_credentials_invalid'));
            $this->redirect('/mf-dashboard/settings');
        }

        // Store alerts can go to a Gmail inbox while the storefront keeps its
        // own public contact address.
        $notify = trim((string)$request->input('notify_email'));
        if ($notify !== '' && !filter_var($notify, FILTER_VALIDATE_EMAIL)) {
            $this->flash('error', trans('admin_mail_notify_invalid'));
            $this->redirect('/mf-dashboard/settings');
        }

        $this->settingModel->set('notify_email', $notify);
        $this->settingModel->set('smtp_enabled', $enabled);
        $this->settingModel->set('smtp_host', $host !== '' ? $host : 'smtp.gmail.com');
        $this->settingModel->set('smtp_port', (string)$port);
        $this->settingModel->set('smtp_secure', $secure);
        $this->settingModel->set('smtp_username', $username);
        if ($password !== '') {
            $this->settingModel->set('smtp_password', $password);
        }

        $this->flash('success', trans('admin_mail_saved'));
        $this->redirect('/mf-dashboard/settings');
    }

    /** Send one message with the current mail settings, reporting any reply. */
    public function sendTestMail(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/settings');
        }

        $to = trim((string)$request->input('test_email'));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->flash('error', trans('admin_contact_email_invalid'));
            $this->redirect('/mf-dashboard/settings');
        }

        $problem = null;
        $sent = mf_send_mail(
            $to,
            app_name() . ' test email',
            '',
            'If you can read this, ' . app_name() . ' can send email.',
            '',
            '',
            null,
            true,
            $problem
        );

        if ($sent) {
            $this->flash('success', trans('admin_mail_test_sent') . ': ' . $to);
        } else {
            $message = trans('admin_mail_test_failed') . ': ' . ($problem ?? 'unknown error');
            if (preg_match('/5\.7\.9|Application-specific password/i', (string)$problem)) {
                $message .= ' ' . trans('admin_mail_app_password_hint');
            }
            $this->flash('error', $message);
        }
        $this->redirect('/mf-dashboard/settings');
    }

    public function updateCoupon(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/settings');
        }

        // Codes are typed into the cart uppercased, so store them that way and
        // keep them to letters, digits, dash and underscore.
        $code = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', (string) $request->input('coupon_code', '')));
        $percent = (float) $request->input('coupon_percent', 0);

        if ($code === '' || $percent <= 0 || $percent > 100) {
            $this->flash('error', trans('admin_coupon_invalid'));
            $this->redirect('/mf-dashboard/settings');
        }

        $this->settingModel->set('coupon_enabled', $request->input('coupon_enabled') === '1' ? '1' : '0');
        $this->settingModel->set('coupon_code', $code);
        $this->settingModel->set('coupon_percent', coupon_percent_label($percent));
        $this->flash('success', trans('admin_coupon_saved'));
        $this->redirect('/mf-dashboard/settings');
    }

    public function updateAnnouncement(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/settings');
        }

        $offers = [];
        foreach ($request->inputArray('offers') as $row) {
            if (!is_array($row)) {
                continue;
            }
            $item = [];
            foreach (['offer_en', 'offer_bn', 'coupon_en', 'coupon_bn', 'code'] as $field) {
                $item[$field] = trim((string)($row[$field] ?? ''));
            }
            if (implode('', $item) === '') {
                continue; // skip rows with nothing in them
            }
            $offers[] = $item;
        }

        $this->settingModel->set('ann_offers', json_encode($offers, JSON_UNESCAPED_UNICODE));
        $this->flash('success', trans('admin_announcement_saved'));
        $this->redirect('/mf-dashboard/settings');
    }

    /**
     * Storefront intro popup: enable switch, texts, one image or one video and
     * how often a visitor sees it again. Media files are uploaded here; the
     * texts live in the settings table.
     */
    public function updateIntroPopup(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/settings');
        }

        $this->settingModel->set('intro_enabled', $request->input('intro_enabled') === '1' ? '1' : '0');
        $this->settingModel->set('intro_media_type', $request->input('intro_media_type') === 'video' ? 'video' : 'image');

        foreach ([ 'intro_title_en', 'intro_title_bn', 'intro_text_en', 'intro_text_bn', 'intro_cta_label_en', 'intro_cta_label_bn' ] as $key) {
            $this->settingModel->set($key, mb_substr(trim((string)$request->input($key, '')), 0, 400));
        }

        $this->settingModel->set('intro_cta_url', mb_substr(trim((string)$request->input('intro_cta_url', '')), 0, 300));
        $this->settingModel->set('intro_delay', (string)max(0, min(10, (int)$request->input('intro_delay', 1))));
        $this->settingModel->set('intro_repeat_days', (string)max(0, min(365, (int)$request->input('intro_repeat_days', 1))));

        if ($request->input('remove_intro_image') === '1') {
            $this->settingModel->set('intro_image', '');
        }
        if ($request->input('remove_intro_video') === '1') {
            $this->settingModel->set('intro_video', '');
        }

        $error = '';

        // PHP drops a file that is larger than upload_max_filesize; say so
        // instead of reporting a save that did not happen.
        foreach ([$request->file('intro_image'), $request->file('intro_video')] as $upload) {
            $code = (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
                $error = 'That file is larger than this server accepts. Use a smaller image (under 2 MB) or a short compressed video.';
            }
        }

        $image = $request->file('intro_image');
        if ($error === '' && $image !== null && ($image['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $path = $this->storeIntroMedia($image, 'image');
            if ($path === '') {
                $error = 'The intro image was not saved. Use JPG, PNG, WebP or GIF, max 5 MB.';
            } else {
                $this->settingModel->set('intro_image', $path);
            }
        }

        $video = $request->file('intro_video');
        if ($error === '' && $video !== null && ($video['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $path = $this->storeIntroMedia($video, 'video');
            if ($path === '') {
                $error = 'The intro video was not saved. Use MP4 or WebM, max 25 MB.';
            } else {
                $this->settingModel->set('intro_video', $path);
            }
        }

        if ($error !== '') {
            $this->flash('error', $error);
        } else {
            $this->flash('success', 'Intro popup saved.');
        }
        $this->redirect('/mf-dashboard/settings');
    }

    /**
     * Store one intro image or video in public/assets and return its path
     * relative to public/ ('' when the file is rejected).
     */
    private function storeIntroMedia(array $file, string $kind): string
    {
        $tmp = (string)($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            return '';
        }

        if ($kind === 'image') {
            $allowed = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/gif'  => 'gif',
                'image/webp' => 'webp',
            ];
            $limit   = 5 * 1024 * 1024;
            $folder  = 'assets/img/uploads';
            $prefix  = 'intro-';
        } else {
            $allowed = [
                'video/mp4'       => 'mp4',
                'video/webm'      => 'webm',
                'video/quicktime' => 'mov',
            ];
            $limit  = 25 * 1024 * 1024;
            $folder = 'assets/video';
            $prefix = 'intro-';
        }

        if ((int)($file['size'] ?? 0) > $limit) {
            return '';
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime  = $finfo->file($tmp) ?: '';
        $ext   = $allowed[$mime] ?? null;
        if ($ext === null) {
            return '';
        }

        $dir = public_path($folder);
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            return '';
        }

        $name = $prefix . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.' . $ext;
        if (!move_uploaded_file($tmp, $dir . DIRECTORY_SEPARATOR . $name)) {
            return '';
        }

        return $folder . '/' . $name;
    }

    public function updateCheckoutCities(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/settings');
        }

        $cities = [];
        foreach ($request->inputArray('cities') as $row) {
            if (!is_array($row)) {
                continue;
            }
            $en = trim((string)($row['name_en'] ?? ''));
            $bn = trim((string)($row['name_bn'] ?? ''));
            if ($en === '' && $bn === '') {
                continue; // rows with nothing in them are not stored
            }
            $cities[] = ['name_en' => $en, 'name_bn' => $bn];
        }

        $this->settingModel->set('checkout_cities', json_encode($cities, JSON_UNESCAPED_UNICODE));
        $this->flash('success', trans('admin_cities_saved'));
        $this->redirect('/mf-dashboard/settings');
    }

    public function homepage(): string
    {
        return $this->view('admin/wsit_homepage', [
            'pageTitle' => trans('admin_homepage') . ' | ' . trans('admin'),
            'blocks'    => homepage_blocks(),
            'heroSlides'=> hero_slides(),
        ], 'wsit_admin_material');
    }

    public function updateHomepage(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/homepage');
        }

        $this->saveHeroSlides($request);
        $this->saveStoryImage($request);

        $this->settingModel->set('hero_speed', (string)hero_carousel_speed_clamped((string)$request->input('hero_speed', '5500')));
        $this->settingModel->set('hero_height', (string)hero_carousel_height_clamped((string)$request->input('hero_height', '540')));
        $this->settingModel->set('hero_hide_mobile', $request->input('hero_hide_mobile') === '1' ? '1' : '0');

        $this->settingModel->set('tagline_en', trim((string)$request->input('tagline_en', '')));
        $this->settingModel->set('tagline_bn', trim((string)$request->input('tagline_bn', '')));

        foreach (homepage_blocks() as $key => $block) {
            $payload = [
                'visible'  => $request->input($key . '_visible') === '1' ? 1 : 0,
                'order'    => max(1, (int)$request->input($key . '_order', 1)),
                'title_en' => trim((string)$request->input($key . '_title_en', '')),
                'title_bn' => trim((string)$request->input($key . '_title_bn', '')),
            ];
            if (array_key_exists('limit', $block)) {
                $payload['limit'] = max(1, min(48, (int)$request->input($key . '_limit', 8)));
            }
            $this->settingModel->set(
                'home_block_' . $key,
                json_encode($payload, JSON_UNESCAPED_UNICODE)
            );
        }

        $homeContent = $request->inputArray('home_content');
        $allowedKeys = array_merge(
            ...array_values(array_map(fn($s) => $s['fields'], homepage_sections()['sections']))
        );
        $cleanContent = [];
        foreach ($homeContent as $fieldKey => $value) {
            if (!in_array($fieldKey, $allowedKeys, true) || !is_array($value)) {
                continue;
            }
            $en = trim((string)($value['en'] ?? ''));
            $bn = trim((string)($value['bn'] ?? ''));
            $cleanContent[$fieldKey] = ['en' => $en, 'bn' => $bn];
        }
        if (array_key_exists('home_content', $request->all())) {
            $this->settingModel->set('home_content', json_encode($cleanContent, JSON_UNESCAPED_UNICODE));
        }

        $this->flash('success', trans('admin_saved'));
        $this->redirect('/mf-dashboard/homepage');
    }

    /**
     * Persist the hero slides array (title/subtitle/button text per language,
     * emoji, order, visibility) including optional per-slide image uploads,
     * image removal and slide deletion.
     */
    private function saveHeroSlides(wsit_Request $request): void
    {
        $rawSlides = $request->inputArray('hero_slides');
        $slides = [];

        foreach ($rawSlides as $key => $raw) {
            if (!is_array($raw)) {
                continue;
            }

            $currentImage = trim((string)($raw['image'] ?? ''));

            if (!empty($raw['delete'])) {
                $this->removeHeroImage($currentImage);
                continue;
            }

            $image = $currentImage;
            $upload = $this->heroSlideUpload((string)$key);

            if ($upload !== null) {
                // New upload replaces any existing image.
                $this->removeHeroImage($image);
                $image = $upload;
            } elseif (!empty($raw['remove_image'])) {
                $this->removeHeroImage($image);
                $image = '';
            }

            $slides[] = [
                'id'            => (int)($raw['id'] ?? 0),
                'enabled'       => !empty($raw['enabled']) ? 1 : 0,
                'order'         => max(1, (int)($raw['order'] ?? 1)),
                'emoji'         => trim((string)($raw['emoji'] ?? '')),
                'title_en'      => trim((string)($raw['title_en'] ?? '')),
                'title_bn'      => trim((string)($raw['title_bn'] ?? '')),
                'subtitle_en'   => trim((string)($raw['subtitle_en'] ?? '')),
                'subtitle_bn'   => trim((string)($raw['subtitle_bn'] ?? '')),
                'btn1_text_en'  => trim((string)($raw['btn1_text_en'] ?? '')),
                'btn1_text_bn'  => trim((string)($raw['btn1_text_bn'] ?? '')),
                'btn1_link'     => trim((string)($raw['btn1_link'] ?? '/products')),
                'btn2_text_en'  => trim((string)($raw['btn2_text_en'] ?? '')),
                'btn2_text_bn'  => trim((string)($raw['btn2_text_bn'] ?? '')),
                'btn2_link'     => trim((string)($raw['btn2_link'] ?? '/categories')),
                'image'         => $image,
            ];
        }

        $this->settingModel->set('hero_slides', json_encode($slides, JSON_UNESCAPED_UNICODE));
    }

    /**
     * Pull the uploaded file for hero_slides[<index>][image_file] out of PHP's
     * nested $_FILES structure. Returns the move-ready descriptor or null.
     */
    private function heroSlideUpload(string $index): ?string
    {
        $files = $_FILES['hero_slides'] ?? null;
        if (!is_array($files)) {
            return null;
        }

        $item = [];
        foreach (['name', 'type', 'tmp_name', 'error', 'size'] as $field) {
            $item[$field] = $files[$field][$index]['image_file'] ?? null;
        }

        if (($item['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return null;
        }

        $allowed = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/gif'  => 'gif',
            'image/webp' => 'webp',
        ];
        $tmpName = (string)($item['tmp_name'] ?? '');
        $finfo   = new \finfo(FILEINFO_MIME_TYPE);
        $mime    = $finfo->file($tmpName) ?: (string)($item['type'] ?? '');
        $ext     = $allowed[$mime] ?? null;

        if ($ext === null || (int)($item['size'] ?? 0) > 4 * 1024 * 1024) {
            return null;
        }

        $dir = public_path('assets/img/uploads');
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            return null;
        }

        $name = 'hero-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
        $dest = $dir . DIRECTORY_SEPARATOR . $name;

        if (!move_uploaded_file($tmpName, $dest)) {
            return null;
        }

        return 'assets/img/uploads/' . $name;
    }

    /**
     * Handle the dedicated "Our Story" section image upload and removal.
     */
    private function saveStoryImage(wsit_Request $request): void
    {
        // Explicit removal requested.
        if ($request->input('remove_story_image') === '1') {
            $this->removeStoryImage();
            return;
        }

        $file = $_FILES['story_image_file'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return; // No upload — leave existing setting untouched.
        }

        $allowed = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/gif'  => 'gif',
            'image/webp' => 'webp',
        ];
        $tmpName = (string)($file['tmp_name'] ?? '');
        $finfo   = new \finfo(FILEINFO_MIME_TYPE);
        $mime    = $finfo->file($tmpName) ?: (string)($file['type'] ?? '');
        $ext     = $allowed[$mime] ?? null;

        if ($ext === null || (int)($file['size'] ?? 0) > 4 * 1024 * 1024) {
            $this->flash('error', trans('admin_story_image_upload_error'));
            return;
        }

        $dir = public_path('assets/img/uploads');
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            return;
        }

        $name = 'story-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
        $dest = $dir . DIRECTORY_SEPARATOR . $name;

        if (!move_uploaded_file($tmpName, $dest)) {
            return;
        }

        $this->removeStoryImage(); // Delete old file before saving new path.
        $this->settingModel->set('story_image', 'assets/img/uploads/' . $name);
    }

    /**
     * Delete the uploaded story image file and clear its setting.
     * Only removes files stored under assets/img/uploads/story-*.
     */
    private function removeStoryImage(): void
    {
        $current = $this->settingModel->get('story_image', '');
        if ($current !== '' && str_starts_with($current, 'assets/img/uploads/story-')) {
            $file = public_path($current);
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $this->settingModel->set('story_image', '');
    }

    /**
     * Delete an uploaded hero image. Only removes files we uploaded ourselves
     * (assets/img/uploads/hero-*) and ignores everything else.
     */
    private function removeHeroImage(string $path): void
    {
        $path = trim($path);
        if ($path === '' || !str_starts_with($path, 'assets/img/uploads/hero-')) {
            return;
        }
        $file = public_path($path);
        if (is_file($file)) {
            @unlink($file);
        }
    }

    public function footer(): string
    {
        return $this->view('admin/wsit_footer', [
            'pageTitle' => trans('admin_footer') . ' | ' . trans('admin'),
        ], 'wsit_admin_material');
    }

    public function updateFooter(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/footer');
        }

        $keys = [
            'footer_brand_en', 'footer_brand_bn',
            'footer_about_en', 'footer_about_bn',
            'footer_email', 'footer_phone',
            'footer_address_en', 'footer_address_bn',
            'copyright_en', 'copyright_bn',
            'footer_heading_links_en', 'footer_heading_links_bn',
            'footer_heading_contact_en', 'footer_heading_contact_bn',
            'footer_heading_delivery_en', 'footer_heading_delivery_bn',
            'footer_heading_social_en', 'footer_heading_social_bn',
            'footer_delivery_text_en', 'footer_delivery_text_bn',
            'footer_payments_label_en', 'footer_payments_label_bn',
            'footer_payments_text_en', 'footer_payments_text_bn',
            'footer_app_title_en', 'footer_app_title_bn',
            'footer_app_desc_en', 'footer_app_desc_bn',
        ];
        foreach ($keys as $key) {
            $this->settingModel->set($key, trim((string)$request->input($key, '')));
        }

        // Mobile app store listings — only http(s) URLs are stored, so a
        // pasted "javascript:" value can never reach the storefront link.
        foreach (['footer_app_play_url', 'footer_app_ios_url'] as $key) {
            $url = trim((string)$request->input($key, ''));
            if ($url !== '' && !preg_match('#^https?://#i', $url)) {
                $url = '';
            }
            $this->settingModel->set($key, $url);
        }

        // Appearance — colours accept only a hex value; sizes are clamped.
        $colorKeys = [
            'footer_bg_color', 'footer_heading_color', 'footer_text_color',
            'footer_link_color', 'footer_link_hover_color', 'footer_border_color',
        ];
        foreach ($colorKeys as $key) {
            $val = trim((string)$request->input($key, ''));
            if ($val !== '' && preg_match('/^#[0-9a-fA-F]{3,8}$/', $val)) {
                $this->settingModel->set($key, $val);
            }
        }

        $numRanges = [
            'footer_font_size'    => [11, 22],
            'footer_heading_size' => [11, 26],
            'footer_padding'      => [12, 72],
        ];
        foreach ($numRanges as $key => $range) {
            $val = (int)$request->input($key, 0);
            if ($val > 0) {
                $this->settingModel->set($key, (string)max($range[0], min($range[1], $val)));
            }
        }

        // Visibility toggles — unchecked checkboxes are absent from the request.
        foreach ([
            'footer_show_brand', 'footer_show_links', 'footer_show_contact',
            'footer_show_delivery', 'footer_show_lang', 'footer_show_social', 'footer_show_payments',
            'footer_show_app', 'footer_show_pages_bar', 'footer_show_brand_name',
        ] as $key) {
            $this->settingModel->set($key, $request->input($key) ? '1' : '0');
        }

        $this->saveFooterBlockOrder($request);
        $this->saveFooterQuickLinks($request);
        $this->saveFooterSocialLinks($request);
        $this->saveCopyrightBarMenu($request);

        $this->flash('success', trans('admin_saved'));
        $this->redirect('/mf-dashboard/footer');
    }

    public function header(): string
    {
        return $this->view('admin/wsit_header', [
            'pageTitle' => trans('admin_header') . ' | ' . trans('admin'),
        ], 'wsit_admin_material');
    }

    public function updateHeader(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/header');
        }

        // Appearance — colours accept only a hex value; sizes are clamped.
        $colorKeys = [
            'header_bg_color', 'header_text_color', 'header_text_hover_color',
            'nav_bg_color', 'nav_text_color', 'nav_accent_color',
            'ann_bg_color', 'ann_text_color',
        ];
        foreach ($colorKeys as $key) {
            $val = trim((string)$request->input($key, ''));
            if ($val !== '' && preg_match('/^#[0-9a-fA-F]{3,8}$/', $val)) {
                $this->settingModel->set($key, $val);
            }
        }

        $numRanges = [
            'nav_font_size'     => [11, 20],
            'header_label_size' => [9, 16],
            'header_padding'    => [6, 28],
            'nav_padding'       => [4, 24],
        ];
        foreach ($numRanges as $key => $range) {
            $val = (int)$request->input($key, 0);
            if ($val > 0) {
                $this->settingModel->set($key, (string)max($range[0], min($range[1], $val)));
            }
        }

        // Visibility toggles — unchecked checkboxes are absent from the request.
        foreach (['header_show_announcement', 'header_show_nav'] as $key) {
            $this->settingModel->set($key, $request->input($key) ? '1' : '0');
        }

        $this->flash('success', trans('admin_saved'));
        $this->redirect('/mf-dashboard/header');
    }

    private function saveFooterSocialLinks(wsit_Request $request): void
    {
        $raw     = $request->inputArray('social_links', []);
        $removes = $request->inputArray('social_links_remove', []);
        $allowed = ['facebook', 'instagram', 'youtube', 'twitter', 'x', 'whatsapp', 'tiktok', 'linkedin'];
        $links   = [];

        foreach ($raw as $key => $item) {
            if (!is_array($item)) {
                continue;
            }
            if (!empty($removes[$key])) {
                continue;
            }
            $url = trim((string)($item['url'] ?? ''));
            if ($url === '') {
                continue;
            }
            $platform = trim((string)($item['platform'] ?? ''));
            if (!in_array($platform, $allowed, true)) {
                $platform = 'facebook';
            }
            $links[] = [
                'platform' => $platform,
                'url'      => $url,
                'enabled'  => empty($item['enabled']) ? 0 : 1,
            ];
        }

        $this->settingModel->set('footer_social_links', json_encode($links, JSON_UNESCAPED_UNICODE));
    }

    private function saveFooterQuickLinks(wsit_Request $request): void
    {
        $raw     = $request->inputArray('quick_links', []);
        $removes = $request->inputArray('quick_links_remove', []);
        $links   = [];

        foreach ($raw as $key => $item) {
            if (!is_array($item)) {
                continue;
            }
            if (!empty($removes[$key])) {
                continue;
            }
            $labelEn = trim((string)($item['label_en'] ?? ''));
            $labelBn = trim((string)($item['label_bn'] ?? ''));
            $url     = trim((string)($item['url'] ?? ''));
            if ($labelEn === '' && $labelBn === '' && $url === '') {
                continue;
            }
            $links[] = [
                'label_en' => $labelEn,
                'label_bn' => $labelBn,
                'url'      => $url,
                'enabled'  => empty($item['enabled']) ? 0 : 1,
            ];
        }

        $this->settingModel->set('footer_quick_links', json_encode($links, JSON_UNESCAPED_UNICODE));
    }

    /**
     * Links for the bottom (copyright) bar, managed in Dashboard → Footer.
     * New rows, edits and removals all arrive with the footer form.
     */
    private function saveCopyrightBarMenu(wsit_Request $request): void
    {
        $raw     = $request->inputArray('copyright_menu', []);
        $removes = $request->inputArray('copyright_menu_remove', []);
        $items   = [];

        foreach ($raw as $key => $item) {
            if (!is_array($item)) {
                continue;
            }
            if (!empty($removes[$key])) {
                continue;
            }
            $labelEn = trim((string)($item['label_en'] ?? ''));
            $labelBn = trim((string)($item['label_bn'] ?? ''));
            $url     = trim((string)($item['url'] ?? ''));
            if ($labelEn === '' && $labelBn === '' && $url === '') {
                continue;
            }
            $items[] = [
                'label_en' => $labelEn,
                'label_bn' => $labelBn,
                'url'      => $url,
                'target'   => empty($item['target']) ? 0 : 1,
                'enabled'  => empty($item['enabled']) ? 0 : 1,
                'order'    => max(0, (int)($item['order'] ?? 0)),
            ];
        }

        usort($items, static fn(array $a, array $b): int => $a['order'] <=> $b['order']);

        $this->settingModel->set('copyright_menu', json_encode($items, JSON_UNESCAPED_UNICODE));
    }

    private function saveFooterBlockOrder(wsit_Request $request): void
    {
        // Handle new column-based layout
        $layoutJson = $request->input('footer_column_layout', '[]');
        $layout = json_decode($layoutJson, true);
        $known = footer_block_keys();
        $cleanLayout = [];
        $usedKeys = [];

        // Validate and clean the layout structure
        if (is_array($layout)) {
            foreach ($layout as $columnIndex => $column) {
                if (!is_array($column)) {
                    continue;
                }
                
                $cleanColumn = [];
                foreach ($column as $key) {
                    $key = trim((string)$key);
                    if (!in_array($key, $known, true)) {
                        continue;
                    }
                    if (!in_array($key, $usedKeys, true)) {
                        $cleanColumn[] = $key;
                        $usedKeys[] = $key;
                    }
                }
                
                // Only keep non-empty columns
                if (!empty($cleanColumn)) {
                    $cleanLayout[] = $cleanColumn;
                }
            }
        }

        // Ensure all known keys are present (append missing ones to the last column)
        foreach ($known as $key) {
            if (!in_array($key, $usedKeys, true)) {
                if (empty($cleanLayout)) {
                    $cleanLayout[] = [$key];
                } else {
                    $cleanLayout[count($cleanLayout) - 1][] = $key;
                }
            }
        }

        // Ensure at least one column exists
        if (empty($cleanLayout)) {
            $cleanLayout = [['brand'], ['links'], ['contact'], ['social'], ['delivery'], ['payments']];
        }

        $this->settingModel->set('footer_column_layout', json_encode($cleanLayout, JSON_UNESCAPED_UNICODE));
    }

    public function updateNavMenu(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/settings');
        }

        $raw     = $request->inputArray('nav_menu', []);
        $removes = $request->inputArray('nav_menu_remove', []);
        $items   = [];

        foreach ($raw as $key => $item) {
            if (!is_array($item)) {
                continue;
            }
            if (!empty($removes[$key])) {
                continue;
            }
            $labelEn = trim((string)($item['label_en'] ?? ''));
            $labelBn = trim((string)($item['label_bn'] ?? ''));
            $url     = trim((string)($item['url'] ?? ''));
            if ($labelEn === '' && $labelBn === '' && $url === '') {
                continue;
            }
            $icon = trim((string)($item['icon'] ?? ''));
            if ($icon !== '' && !nav_icon_valid($icon)) {
                $icon = '';
            }
            $items[] = [
                'label_en' => $labelEn,
                'label_bn' => $labelBn,
                'url'      => $url,
                'icon'     => $icon,
                'target'   => empty($item['target']) ? 0 : 1,
                'enabled'  => empty($item['enabled']) ? 0 : 1,
                'order'    => max(0, (int)($item['order'] ?? 0)),
            ];
        }

        // Stable sort by the admin-set order number.
        usort($items, static fn(array $a, array $b): int => $a['order'] <=> $b['order']);

        $this->settingModel->set('nav_menu', json_encode($items, JSON_UNESCAPED_UNICODE));

        $this->flash('success', trans('admin_saved'));
        $this->redirect('/mf-dashboard/settings');
    }

    public function translate(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->json(['ok' => false, 'error' => trans('validate_token')]);
        }

        $text   = trim((string)$request->input('text', ''));
        $target = trim((string)$request->input('target', 'bn'));

        if ($text === '') {
            $this->json(['ok' => false, 'error' => trans('admin_translate_empty')]);
        }

        if (mb_strlen($text) > 4000) {
            $this->json(['ok' => false, 'error' => trans('admin_translate_failed')]);
        }

        if (!is_locale($target)) {
            $target = 'bn';
        }

        $translated = trim($this->translateText($text, 'en', $target));

        if ($translated === '') {
            $this->json(['ok' => false, 'error' => trans('admin_translate_failed')]);
        }

        $this->json(['ok' => true, 'translated' => $translated]);
    }

    private function translateText(string $text, string $source, string $target): string
    {
        // Successful translations are cached for 30 days, keyed by the exact
        // text. The free APIs limit per client IP and a shared server IP is
        // what runs out first, so caching is what keeps a repeated product /
        // heading / payment label from spending the daily allowance again.
        $cached = $this->translationCacheGet($text, $source, $target);
        if ($cached !== null) {
            return $cached;
        }

        // Protect placeholder tokens such as {year} / {site_name} from the
        // translator (Google turns "{year}" into "{বছর}"). Each token is
        // swapped for a numbered marker that survives translation, then the
        // originals are restored afterwards.
        $tokens = [];
        $masked = preg_replace_callback(
            '/\{[^{}\r\n]{1,40}\}/u',
            static function (array $m) use (&$tokens): string {
                $tokens[] = $m[0];
                return '{{' . (count($tokens) - 1) . '}}';
            },
            $text
        );
        if (!is_string($masked) || $masked === '') {
            $masked = $text;
            $tokens = [];
        }

        // Provider chain: Google's keyless endpoints first (two hosts), then
        // MyMemory. Every provider fails silently, so one blocked or
        // rate-limited API cannot break the translate button.
        $result = $this->googleTranslate($masked, $source, $target);
        if ($result === '') {
            $result = $this->googleTranslateBatch($masked, $source, $target);
        }
        if ($result === '') {
            $result = $this->mymemoryTranslate($masked, $source, $target);
        }

        if ($result === '') {
            return '';
        }

        $result = $tokens ? $this->restorePlaceholders($result, $tokens) : $result;
        $this->translationCachePut($text, $source, $target, $result);

        return $result;
    }

    /**
     * Put the original {tokens} back in place of their {{n}} markers. Tolerant
     * of the translator dropping / adding a brace or spacing, and of it
     * localising the marker digits (e.g. 0 -> ০).
     *
     * @param string[] $tokens
     */
    private function restorePlaceholders(string $text, array $tokens): string
    {
        return (string) preg_replace_callback(
            '/\{+\s*([0-9০-৯]+)\s*\}+/u',
            static function (array $m) use ($tokens): string {
                $digits = strtr($m[1], [
                    '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
                    '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
                ]);
                $idx = (int) $digits;
                return $tokens[$idx] ?? $m[0];
            },
            $text
        );
    }

    /**
     * Google's keyless gtx endpoint. $host may be translate.googleapis.com or
     * translate.google.com; both answer with the same JSON shape.
     */
    private function googleTranslate(string $text, string $source, string $target, string $host = 'translate.googleapis.com'): string
    {
        if (!function_exists('curl_init')) {
            return '';
        }

        $url = 'https://' . $host . '/translate_a/single'
            . '?client=gtx&sl=' . urlencode($source)
            . '&tl=' . urlencode($target)
            . '&dt=t&q=' . urlencode($text);

        $ch = curl_init($url);
        curl_setopt_array($ch, HttpTls::apply([
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
            CURLOPT_HTTPHEADER     => [
                'Accept: application/json',
                'Accept-Language: en-US,en;q=0.9',
            ],
        ]));
        $response = curl_exec($ch);

        if (!is_string($response) || $response === '') {
            return '';
        }

        $data = json_decode($response, true);
        if (!is_array($data) || empty($data[0]) || !is_array($data[0])) {
            return '';
        }

        $out = '';
        foreach ($data[0] as $segment) {
            if (isset($segment[0]) && is_string($segment[0])) {
                $out .= $segment[0];
            }
        }
        $out = trim($out);

        return $this->isRealTranslation($out) ? $out : '';
    }

    /**
     * Second keyless Google endpoint (the one the Chrome translation helper
     * uses). It answers with a flat list of translated strings instead of the
     * nested translate_a/single shape, so it is parsed separately.
     */
    private function googleTranslateBatch(string $text, string $source, string $target): string
    {
        if (!function_exists('curl_init')) {
            return '';
        }

        $url = 'https://clients5.google.com/translate_a/t'
            . '?client=dict-chrome-ex&sl=' . urlencode($source)
            . '&tl=' . urlencode($target)
            . '&q=' . urlencode($text);

        $ch = curl_init($url);
        curl_setopt_array($ch, HttpTls::apply([
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
            CURLOPT_HTTPHEADER     => [
                'Accept: application/json',
                'Accept-Language: en-US,en;q=0.9',
            ],
        ]));
        $response = curl_exec($ch);

        if (!is_string($response) || $response === '') {
            return '';
        }

        $data = json_decode($response, true);
        if (!is_array($data)) {
            return '';
        }

        $lines = [];
        foreach ($data as $line) {
            if (is_string($line) && trim($line) !== '') {
                $lines[] = trim($line);
            }
        }
        $out = implode("\n", $lines);

        return $this->isRealTranslation($out) ? $out : '';
    }

    /**
     * Free endpoints signal quota exhaustion or a rejected request by
     * returning a notice as the "translation" (MyMemory: "MYMEMORY WARNING:
     * YOU USED ALL AVAILABLE FREE TRANSLATIONS FOR TODAY..."). Pasting such a
     * notice into an editor field is worse than a plain failure, so it counts
     * as "no translation" and the next provider is tried instead.
     */
    private function isRealTranslation(string $text): bool
    {
        if ($text === '') {
            return false;
        }

        // MyMemory delivers the quota notice with a 200 status, so it can only
        // be caught by its text. Longer queries / invalid requests come back
        // with a 403 status, which the callers check separately.
        return !preg_match(
            '/MYMEMORY\s+WARNING|ALL\s+AVAILABLE\s+FREE\s+TRANSLATIONS/i',
            $text
        );
    }

    /**
     * MyMemory free fallback. Its daily allowance is per client IP, not per
     * site, so shared hosting traffic can spend it; a registered email raises
     * it (set the MF_MYMEMORY_EMAIL server environment variable, like the
     * existing MF_MESSAGING_* ones, to send the email as "de").
     */
    private function mymemoryTranslate(string $text, string $source, string $target): string
    {
        if (!function_exists('curl_init')) {
            return '';
        }

        $url = 'https://api.mymemory.translated.net/get'
            . '?q=' . urlencode($text)
            . '&langpair=' . urlencode($source . '|' . $target);

        $email = trim((string)(getenv('MF_MYMEMORY_EMAIL') ?: ''));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $url .= '&de=' . urlencode($email);
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, HttpTls::apply([
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)',
        ]));
        $response = curl_exec($ch);

        if (!is_string($response) || $response === '') {
            return '';
        }

        $data = json_decode($response, true);
        if (!is_array($data) || empty($data['responseData']['translatedText'])) {
            return '';
        }

        $status = (int)($data['responseStatus'] ?? 0);
        $quota  = !empty($data['quotaFinished']);
        $out    = trim((string)$data['responseData']['translatedText']);

        if ($status !== 200 || $quota || !$this->isRealTranslation($out)) {
            return '';
        }

        return $out;
    }

    private function translationCacheGet(string $text, string $source, string $target): ?string
    {
        $file = $this->translationCacheFile($text, $source, $target);
        if ($file === '' || !is_file($file)) {
            return null;
        }

        // Expired entries are dropped so an old translation never wins over a
        // re-worded source text.
        if ((int)@filemtime($file) < time() - 30 * 86400) {
            @unlink($file);
            return null;
        }

        $json  = @file_get_contents($file);
        $data  = is_string($json) ? json_decode($json, true) : null;
        $value = is_array($data) ? trim((string)($data['t'] ?? '')) : '';

        return $value !== '' ? $value : null;
    }

    private function translationCachePut(string $text, string $source, string $target, string $translated): void
    {
        $file = $this->translationCacheFile($text, $source, $target);
        if ($file === '') {
            return;
        }

        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return;
        }

        @file_put_contents($file, json_encode(['t' => $translated], JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    private function translationCacheFile(string $text, string $source, string $target): string
    {
        if ($text === '') {
            return '';
        }

        return base_path('storage/cache/translate') . DIRECTORY_SEPARATOR
            . hash('sha1', $source . '|' . $target . '|' . $text) . '.json';
    }

    public function paymentMethods(): string
    {
        return $this->view('admin/wsit_payment-methods', [
            'pageTitle' => trans('admin_payment_methods') . ' | ' . trans('admin'),
            'methods'   => payment_methods_config(),
        ], 'wsit_admin_material');
    }

    public function updatePaymentMethods(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/payment-methods');
        }

        // These are nested arrays (methods[cod][enabled], remove_icon[cod]),
        // so they have to be read with inputArray() - input() casts to a
        // string and would turn every method off.
        $inputMethods = $request->inputArray('methods');
        $defaults = payment_methods_config();
        $cleaned = [];
        $removeIcons = $request->inputArray('remove_icon');
        $uploadDir = public_path('assets/img/uploads/payment-methods');

        // Ensure upload directory exists
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        foreach ($defaults as $key => $def) {
            $in = $inputMethods[$key] ?? [];
            $enabled = !empty($in['enabled']);

            // Handle icon removal
            $customIcon = $def['custom_icon'] ?? '';
            if (!empty($removeIcons[$key]) && $customIcon) {
                $iconPath = public_path($customIcon);
                if (file_exists($iconPath)) {
                    unlink($iconPath);
                }
                $customIcon = '';
            }

            // Handle icon upload
            $files = $_FILES['icons'] ?? [];
            if (!empty($files['name'][$key]) && $files['error'][$key] === UPLOAD_ERR_OK) {
                $file = [
                    'name' => $files['name'][$key],
                    'type' => $files['type'][$key],
                    'tmp_name' => $files['tmp_name'][$key],
                    'error' => $files['error'][$key],
                    'size' => $files['size'][$key],
                ];

                // Validate file type
                $allowedTypes = ['image/jpeg', 'image/png', 'image/svg+xml', 'image/webp'];
                if (in_array($file['type'], $allowedTypes)) {
                    // Delete old custom icon if exists
                    if ($customIcon) {
                        $oldIconPath = public_path($customIcon);
                        if (file_exists($oldIconPath)) {
                            unlink($oldIconPath);
                        }
                    }

                    // Generate unique filename
                    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
                    $filename = $key . '-' . time() . '.' . $ext;
                    $destination = $uploadDir . DIRECTORY_SEPARATOR . $filename;

                    // Move uploaded file
                    if (move_uploaded_file($file['tmp_name'], $destination)) {
                        $customIcon = 'assets/img/uploads/payment-methods/' . $filename;
                    }
                }
            }

            $cleaned[$key] = [
                'key'         => $key,
                'enabled'     => $enabled,
                'icon'        => $def['icon'] ?? '',
                'custom_icon' => $customIcon,
                'title_en'    => trim((string)($in['title_en'] ?? $def['title_en'] ?? '')),
                'title_bn'    => trim((string)($in['title_bn'] ?? $def['title_bn'] ?? '')),
                'desc_en'     => trim((string)($in['desc_en'] ?? '')),
                'desc_bn'     => trim((string)($in['desc_bn'] ?? '')),
                'account_no'  => trim((string)($in['account_no'] ?? '')),
                'account_type'=> trim((string)($in['account_type'] ?? '')),
                'require_trx' => !empty($in['require_trx']),
                'bank_name'   => trim((string)($in['bank_name'] ?? '')),
                'account_name'=> trim((string)($in['account_name'] ?? '')),
                'branch_name' => trim((string)($in['branch_name'] ?? '')),
                'routing_no'  => trim((string)($in['routing_no'] ?? '')),
            ];
        }

        $this->settingModel->set('payment_methods', json_encode($cleaned, JSON_UNESCAPED_UNICODE));

        // Say it out loud when a method is switched on but will stay hidden at
        // checkout because it has no merchant number yet - otherwise it looks
        // like the toggle did not work.
        $hidden = [];
        foreach (['bkash', 'nagad', 'rocket'] as $wallet) {
            if (!empty($cleaned[$wallet]['enabled']) && trim((string)($cleaned[$wallet]['account_no'] ?? '')) === '') {
                $hidden[] = trans('payment_method_' . $wallet);
            }
        }
        if ($hidden) {
            $this->flash('info', trans('payment_hidden_body', ['methods' => implode(', ', $hidden)]));
        } else {
            $this->flash('success', trans('payment_methods_saved'));
        }
        $this->redirect('/mf-dashboard/payment-methods');
    }

    public function shippingMethods(): string
    {
        return $this->view('admin/wsit_shipping', [
            'pageTitle' => trans('admin_shipping_methods') . ' | ' . trans('admin'),
            'shipping'  => shipping_config(),
        ], 'wsit_admin_material');
    }

    public function updateShippingMethods(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/shipping');
        }

        $cleaned = [];
        foreach ((array)$request->inputArray('methods') as $row) {
            if (!is_array($row)) {
                continue;
            }
            $nameEn = trim((string)($row['name_en'] ?? ''));
            $nameBn = trim((string)($row['name_bn'] ?? ''));
            $base   = trim((string)($row['base'] ?? ''));
            $perKg  = trim((string)($row['per_kg'] ?? ''));
            $areas  = trim((string)($row['areas'] ?? ''));
            $exclude = trim((string)($row['exclude'] ?? ''));

            // Rows the admin left completely blank (the "add" template) are
            // not stored — same rule as the announcement-offer rows.
            if ($nameEn === '' && $nameBn === '' && $base === '' && $perKg === ''
                && $areas === '' && $exclude === '') {
                continue;
            }

            $cleaned[] = [
                'id'      => trim((string)($row['id'] ?? '')) !== '' ? trim((string)$row['id']) : ('m' . uniqid()),
                'name_en' => $nameEn,
                'name_bn' => $nameBn,
                'enabled' => !empty($row['enabled']),
                'base'    => max(0.0, (float)$base),
                'per_kg'  => max(0.0, (float)$perKg),
                'areas'   => $areas,
                'exclude' => $exclude,
            ];
        }

        $this->settingModel->set('shipping_config', json_encode([
            'enabled'   => $request->input('shipping_enabled') ? 1 : 0,
            'free_over' => max(0.0, (float)$request->input('free_over', 500)),
            'methods'   => $cleaned,
        ], JSON_UNESCAPED_UNICODE));

        $this->flash('success', trans('admin_shipping_saved'));
        $this->redirect('/mf-dashboard/shipping');
    }

    /**
     * Persist the Facebook Pixel configuration (pixel ID, master switch,
     * test mode and per-event toggles) using the dedicated model.
     */
    public function updateFacebookPixel(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/settings');
        }

        $pixelModel = new \App\Models\wsit_FacebookPixel();
        $pixelModel->save([
            'pixel_id'  => $request->input('facebook_pixel_id', ''),
            'enabled'   => $request->input('facebook_pixel_enabled', '0') === '1' ? '1' : '0',
            'test_mode' => $request->input('facebook_pixel_test_mode', '0') === '1' ? '1' : '0',
            'events'    => [
                'view_content'      => $request->input('facebook_pixel_event_view_content', '0') === '1' ? '1' : '0',
                'add_to_cart'       => $request->input('facebook_pixel_event_add_to_cart', '0') === '1' ? '1' : '0',
                'initiate_checkout' => $request->input('facebook_pixel_event_initiate_checkout', '0') === '1' ? '1' : '0',
                'purchase'          => $request->input('facebook_pixel_event_purchase', '0') === '1' ? '1' : '0',
            ],
        ]);

        $this->flash('success', trans('admin_facebook_pixel_saved'));
        $this->redirect('/mf-dashboard/settings');
    }
}