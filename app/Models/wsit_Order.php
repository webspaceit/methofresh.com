<?php

namespace App\Models;

use App\Core\wsit_Model;

class wsit_Order extends wsit_Model
{
    protected string $table = 'orders';
    private string $itemsTable;
    private string $usersTable;

    public function __construct()
    {
        parent::__construct();
        $this->itemsTable = table('order_items');
        $this->usersTable = table('users');
    }

    /** Persist the Steadfast parcel details returned by the merchant API. */
    public function saveSteadfast(int $id, array $data): void
    {
        $this->updateRecord($this->table, $data, ['id' => $id]);
    }

    public function create(array $data): int
    {
        return (int)$this->insertRecord($this->table, $data);
    }

    public function findWithItems(int $id, int|null $userId = null): ?array
    {
        $sql = "SELECT * FROM {$this->table} WHERE id = ?";
        $params = [$id];
        if ($userId !== null) {
            $sql .= ' AND user_id = ?';
            $params[] = $userId;
        }
        $order = $this->fetch($sql, $params);
        if ($order === null) {
            return null;
        }
        $order['items'] = $this->fetchAll("SELECT * FROM {$this->itemsTable} WHERE order_id = ?", [$id]);
        error_log('[ORDER_MODEL] findWithItems(' . $id . '): found ' . count($order['items']) . ' items', 0);
        return $order;
    }

    public function findByNumber(string $number): ?array
    {
        return $this->fetch("SELECT * FROM {$this->table} WHERE order_number = ?", [$number]);
    }

    /**
     * Latest order for a phone number. Stored numbers are local format
     * (01712345678) while messaging channels use E.164 (8801712345678),
     * so match on the last 10 digits.
     */
    public function latestByPhone(string $phone): ?array
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        $last10 = substr($digits, -10);
        if (strlen($last10) < 10) {
            return null;
        }

        return $this->fetch(
            "SELECT * FROM {$this->table} WHERE shipping_phone LIKE ? ORDER BY id DESC LIMIT 1",
            ['%' . $last10]
        );
    }

    /**
     * Find an order by its order_number and hydrate its line items.
     * Used by the order-success page so the Facebook Pixel Purchase event
     * can fire with the full contents list.
     */
    public function findWithItemsByNumber(string $number): ?array
    {
        $order = $this->findByNumber($number);
        if ($order === null) {
            return null;
        }
        $order['items'] = $this->fetchAll(
            "SELECT * FROM {$this->itemsTable} WHERE order_id = ?",
            [(int)$order['id']]
        );
        return $order;
    }

    public function history(int $userId, int $limit = 20): array
    {
        return $this->fetchAll(
            "SELECT * FROM {$this->table} WHERE user_id = ? ORDER BY created_at DESC LIMIT {$limit}",
            [$userId]
        );
    }

    /**
     * Attach guest orders to a newly created account.
     *
     * Guest checkout stores only the e-mail in shipping_email and leaves
     * user_id NULL, so those orders never show up in the customer's order
     * history. When the customer finally registers (or the owner creates
     * the account for them) we link the matching guest orders so the whole
     * history follows the account.
     *
     * Returns the number of orders linked.
     */
    public function linkGuestOrders(int $userId, string $email): int
    {
        $email = trim($email);
        if ($userId <= 0 || $email === '') {
            return 0;
        }
        // Collation is utf8mb4_unicode_ci, so this match is already
        // case-insensitive and can use idx_orders_shipping_email.
        return (int)$this->query(
            "UPDATE {$this->table} SET user_id = ?
             WHERE user_id IS NULL AND shipping_email = ?",
            [$userId, $email]
        )->rowCount();
    }

    public function generateNumber(): string
    {
        return 'MF-' . date('ymd') . '-' . strtoupper(substr(uniqid('', true), -6));
    }

    public function all(string $status = '', string $search = '', int $perPage = 20, int $offset = 0): array
    {
        $sql = "SELECT o.*, u.name AS user_name FROM {$this->table} o
                LEFT JOIN {$this->usersTable} u ON u.id = o.user_id
                WHERE 1 = 1";
        $params = [];
        if ($status !== '' && $status !== 'all') {
            $sql .= ' AND o.status = ?';
            $params[] = $status;
        }
        if ($search !== '') {
            $sql .= ' AND (o.order_number LIKE ? OR o.shipping_name LIKE ? OR o.shipping_phone LIKE ?)';
            $like = "%{$search}%";
            array_push($params, $like, $like, $like);
        }
        $sql .= ' ORDER BY o.created_at DESC LIMIT ? OFFSET ?';
        $params[] = $perPage;
        $params[] = $offset;
        $orders = $this->fetchAll($sql, $params);
        $this->attachOrderItemsSummary($orders);
        return $orders;
    }

    /**
     * Lightweight results for the admin header live-search dropdown.
     * Matches the same fields the orders page search uses, newest first.
     */
    public function searchLight(string $q, int $limit = 8): array
    {
        $q     = trim($q);
        $like  = "%{$q}%";
        $limit = max(1, (int)$limit);
        return $this->fetchAll(
            "SELECT o.id, o.order_number, o.shipping_name, o.shipping_phone,
                    o.shipping_city, o.total, o.status, o.created_at
             FROM {$this->table} o
             WHERE o.order_number LIKE ? OR o.shipping_name LIKE ? OR o.shipping_phone LIKE ?
             ORDER BY o.created_at DESC
             LIMIT {$limit}",
            [$like, $like, $like]
        );
    }

    /**
     * Bulk-attach an `items_summary` string to a list of orders so the
     * admin orders table can show which products each order contains
     * without an N+1 query per row.
     */
    private function attachOrderItemsSummary(array &$orders): void
    {
        if (empty($orders)) {
            return;
        }

        $orderIds = [];
        foreach ($orders as $o) {
            $orderIds[] = (int)$o['id'];
        }
        $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
        $items = $this->fetchAll(
            "SELECT * FROM {$this->itemsTable} WHERE order_id IN ({$placeholders}) ORDER BY order_id, id",
            $orderIds
        );

        $productIds = [];
        foreach ($items as $it) {
            if (!empty($it['product_id'])) {
                $productIds[(int)$it['product_id']] = true;
            }
        }
        $products = [];
        if ($productIds) {
            $pPlaceholders = implode(',', array_fill(0, count($productIds), '?'));
            $rows = $this->fetchAll(
                "SELECT id, name_en, name_bn FROM " . table('products') . " WHERE id IN ({$pPlaceholders})",
                array_keys($productIds)
            );
            foreach ($rows as $r) {
                $products[(int)$r['id']] = $r;
            }
        }

        $byOrder = [];
        foreach ($items as $it) {
            $byOrder[(int)$it['order_id']][] = $it;
        }

        $locale = app_locale();
        foreach ($orders as &$order) {
            $oid = (int)$order['id'];
            $names = [];
            foreach ($byOrder[$oid] ?? [] as $item) {
                $pid = (int)($item['product_id'] ?? 0);
                $product = $pid > 0 ? ($products[$pid] ?? null) : null;
                [$primary] = order_item_names($item, $product, $locale);
                $qty = (int)($item['quantity'] ?? 1);
                if ($qty > 1) {
                    // Bengali lines must not mix Latin digits into the text.
                    $names[] = $locale === 'bn'
                        ? $primary . ' (' . format_number($qty) . 'টি)'
                        : $primary . ' (×' . $qty . ')';
                } else {
                    $names[] = $primary;
                }
            }
            $order['items_summary'] = implode(', ', $names);
        }
        unset($order);
    }

    public function countAll(string $status = ''): int
    {
        $sql = "SELECT COUNT(*) FROM {$this->table}";
        $params = [];
        if ($status !== '' && $status !== 'all') {
            $sql .= ' WHERE status = ?';
            $params[] = $status;
        }
        return (int)$this->fetchColumn($sql, $params);
    }

    public function updateStatus(int $id, string $status): void
    {
        $this->updateRecord($this->table, ['status' => $status], ['id' => $id]);
    }

    /**
     * Delete one or more orders (and their line items) by id.
     */
    public function deleteByIds(array $ids): int
    {
        $ids = array_values(array_filter(array_map('intval', $ids), static fn($v) => $v > 0));
        if (empty($ids)) {
            return 0;
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $this->beginTransaction();
        try {
            $this->query("DELETE FROM {$this->itemsTable} WHERE order_id IN ({$placeholders})", $ids);
            $stmt = $this->query("DELETE FROM {$this->table} WHERE id IN ({$placeholders})", $ids);
            $count = $stmt->rowCount();
            $this->commit();
            return $count;
        } catch (\Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }

    /**
     * Update one order line's unit price and quantity, recomputing its total.
     */
    public function updateItemPrice(int $itemId, float $price, int $quantity): void
    {
        $total = round($price * $quantity, 2);
        $this->updateRecord($this->itemsTable, [
            'price'    => $price,
            'quantity' => $quantity,
            'total'    => $total,
        ], ['id' => $itemId]);
    }

    /** Update only the stored shipping method label of one order. */
    public function updateShippingMethod(int $id, ?string $method): void
    {
        $this->updateRecord($this->table, ['shipping_method' => $method], ['id' => $id]);
    }

    /**
     * Update the shipping (delivery) details of one order.
     */
    public function updateShippingAddress(int $id, array $data): void
    {
        $this->updateRecord($this->table, [
            'shipping_name'    => $data['shipping_name'],
            'shipping_email'   => $data['shipping_email'],
            'shipping_phone'   => $data['shipping_phone'],
            'shipping_address' => $data['shipping_address'],
            'shipping_city'    => $data['shipping_city'],
            'shipping_postal'  => $data['shipping_postal'],
        ], ['id' => $id]);
    }

    /**
     * Recompute an order's subtotal/total from its (possibly edited) line
     * items, applying the given shipping and discount.
     */
    public function recalcOrderTotals(int $orderId, float $shipping, float $discount): void
    {
        $rows = $this->fetchAll(
            "SELECT COALESCE(SUM(total), 0) AS subtotal FROM {$this->itemsTable} WHERE order_id = ?",
            [$orderId]
        );
        $subtotal = (float)($rows[0]['subtotal'] ?? 0);
        $total = round($subtotal - $discount + $shipping, 2);
        if ($total < 0) {
            $total = 0;
        }
        $this->updateRecord($this->table, [
            'subtotal' => $subtotal,
            'shipping' => $shipping,
            'discount' => $discount,
            'total'    => $total,
        ], ['id' => $orderId]);
    }

    /**
     * Orders awaiting delivery that have not received a delivery reminder in
     * the last 20 hours — used by the daily messaging cron.
     */
    public function deliveryReminderCandidates(int $limit = 50): array
    {
        $logs  = table('message_logs');
        $limit = max(1, $limit);

        return $this->fetchAll(
            "SELECT o.* FROM {$this->table} o
             WHERE o.status IN ('processing', 'shipped')
               AND o.created_at <= NOW()
               AND NOT EXISTS (
                   SELECT 1 FROM {$logs} l
                   WHERE l.order_id = o.id
                     AND l.template = 'delivery_reminder'
                     AND l.direction = 'outbound'
                     AND l.created_at >= DATE_SUB(NOW(), INTERVAL 20 HOUR)
               )
             ORDER BY o.created_at ASC
             LIMIT {$limit}"
        );
    }

    public function cancelPendingForUser(int $id, int $userId): ?array
    {
        $this->beginTransaction();
        try {
            $order = $this->fetch(
                "SELECT * FROM {$this->table} WHERE id = ? AND user_id = ? AND status = 'pending' AND (payment_method = 'cod' OR transaction_id IS NULL) FOR UPDATE",
                [$id, $userId]
            );
            if ($order === null) {
                $this->rollBack();
                return null;
            }
            $items = $this->fetchAll("SELECT product_id, quantity FROM {$this->itemsTable} WHERE order_id = ?", [$id]);
            $this->updateRecord($this->table, ['status' => 'cancelled'], ['id' => $id]);
            $productsTable = table('products');
            foreach ($items as $item) {
                if (!empty($item['product_id'])) {
                    $this->query(
                        "UPDATE {$productsTable} SET stock = stock + ?, sold = GREATEST(0, sold - ?) WHERE id = ?",
                        [(int)$item['quantity'], (int)$item['quantity'], (int)$item['product_id']]
                    );
                }
            }
            $order['items'] = $this->fetchAll("SELECT * FROM {$this->itemsTable} WHERE order_id = ?", [$id]);
            $this->commit();
            return $order;
        } catch (\Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }

    public function revenue(): float
    {
        return (float)$this->fetchColumn(
            "SELECT COALESCE(SUM(total), 0) FROM {$this->table} WHERE status NOT IN ('cancelled')"
        );
    }

    public function recent(int $limit = 6): array
    {
        return $this->fetchAll(
            "SELECT o.*, u.name AS user_name, u.name_bn AS user_name_bn FROM {$this->table} o
             LEFT JOIN {$this->usersTable} u ON u.id = o.user_id
             ORDER BY o.created_at DESC LIMIT {$limit}"
        );
    }

    /**
     * Recent orders, each carrying a ready-to-print 'items_summary' built from
     * the localized order_items rows (e.g. "খেজুরের গুড় (২টি), পাটালি (১টি)").
     */
    public function recentWithItems(int $limit = 6): array
    {
        $orders = $this->recent($limit);
        // Reuse the locale-aware summary (live product titles fill in the
        // missing language) so the English storefront does not show Bengali
        // product names in the popup, or the other way round.
        $this->attachOrderItemsSummary($orders);

        return $orders;
    }

    /**
     * Sum of order totals (excluding cancelled) recorded at/after $from.
     * When $to is provided it acts as an exclusive upper bound.
     */
    public function revenueBetween(string $from, string $to = ''): float
    {
        $sql = "SELECT COALESCE(SUM(total), 0) FROM {$this->table}
                WHERE status NOT IN ('cancelled') AND created_at >= ?";
        $params = [$from];
        if ($to !== '') {
            $sql .= ' AND created_at < ?';
            $params[] = $to;
        }
        return (float)$this->fetchColumn($sql, $params);
    }

    /**
     * Number of orders created at/after $from.
     */
    public function countBetween(string $from): int
    {
        return (int)$this->fetchColumn(
            "SELECT COUNT(*) FROM {$this->table} WHERE created_at >= ?",
            [$from]
        );
    }

    /**
     * Average order value across non-cancelled orders (0 when none exist).
     */
    public function averageOrderValue(): float
    {
        return (float)$this->fetchColumn(
            "SELECT COALESCE(AVG(total), 0) FROM {$this->table} WHERE status NOT IN ('cancelled')"
        );
    }

    /**
     * Delivery completion stats: ['delivered' => n, 'total' => n, 'rate' => 0-100].
     * 'total' counts every non-cancelled order; 'rate' is delivered / total.
     */
    public function deliveryRate(): array
    {
        $row = $this->fetch(
            "SELECT
                COALESCE(SUM(status = 'delivered'), 0) AS delivered,
                COALESCE(SUM(status <> 'cancelled'), 0) AS total
             FROM {$this->table}"
        );
        $delivered = (int)($row['delivered'] ?? 0);
        $total     = (int)($row['total'] ?? 0);
        $rate = $total > 0 ? round(($delivered / $total) * 100, 1) : 0.0;

        return ['delivered' => $delivered, 'total' => $total, 'rate' => $rate];
    }

    /**
     * Per-day revenue + order counts for the trailing $days (including today).
     * Days without orders are filled with zeroes so chart series stay aligned.
     */
    public function dailySeries(int $days = 7): array
    {
        $rows = $this->fetchAll(
            "SELECT DATE(created_at) AS d,
                    COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN total END), 0) AS revenue,
                    COALESCE(SUM(status <> 'cancelled'), 0) AS orders
             FROM {$this->table}
             WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
             GROUP BY DATE(created_at)
             ORDER BY d ASC",
            [$days - 1]
        );

        $byDate = [];
        foreach ($rows as $row) {
            $byDate[$row['d']] = $row;
        }

        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime('-' . $i . ' days'));
            $out[] = [
                'date'    => $d,
                'revenue' => (float)($byDate[$d]['revenue'] ?? 0),
                'orders'  => (int)($byDate[$d]['orders'] ?? 0),
            ];
        }
        return $out;
    }

    /**
     * Revenue & non-cancelled order counts bucketed over the last $buckets
     * units of a period (daily / weekly / monthly / yearly). Gaps are filled
     * with zeros so charts always have a full series.
     *
     * Each row: ['bucket' => 'Y-m-d' canonical bucket start, 'revenue' => float, 'orders' => int]
     */
    public function timeSeries(string $period = 'daily', int $buckets = 7): array
    {
        $buckets = max(1, $buckets);
        if (!in_array($period, ['daily', 'weekly', 'monthly', 'yearly'], true)) {
            $period = 'daily';
        }

        switch ($period) {
            case 'weekly':
                $expr  = 'DATE(DATE_SUB(created_at, INTERVAL WEEKDAY(created_at) DAY))';
                $limit = "DATE_SUB(CURDATE(), INTERVAL {$buckets} WEEK)";
                break;
            case 'monthly':
                $expr  = "DATE_FORMAT(created_at, '%Y-%m-01')";
                $limit = "DATE_SUB(CURDATE(), INTERVAL {$buckets} MONTH)";
                break;
            case 'yearly':
                $expr  = "DATE_FORMAT(created_at, '%Y-01-01')";
                $limit = "DATE_SUB(CURDATE(), INTERVAL {$buckets} YEAR)";
                break;
            default:
                $expr  = 'DATE(created_at)';
                $limit = 'DATE_SUB(CURDATE(), INTERVAL ' . ($buckets - 1) . ' DAY)';
                break;
        }

        $rows = $this->fetchAll(
            "SELECT {$expr} AS bucket,
                    COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN total END), 0) AS revenue,
                    COALESCE(SUM(status <> 'cancelled'), 0) AS orders
             FROM {$this->table}
             WHERE created_at >= {$limit} AND created_at < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
             GROUP BY bucket
             ORDER BY bucket ASC"
        );
        $byBucket = [];
        foreach ($rows as $row) {
            $byBucket[(string)$row['bucket']] = $row;
        }

        $out = [];
        for ($i = $buckets - 1; $i >= 0; $i--) {
            if ($period === 'weekly') {
                $bucket = date('Y-m-d', strtotime('monday this week', strtotime('-' . $i . ' weeks')));
            } elseif ($period === 'monthly') {
                $bucket = date('Y-m-01', strtotime('-' . $i . ' months'));
            } elseif ($period === 'yearly') {
                $bucket = date('Y-01-01', strtotime('-' . $i . ' years'));
            } else {
                $bucket = date('Y-m-d', strtotime('-' . $i . ' days'));
            }
            $row = $byBucket[$bucket] ?? null;
            $out[] = [
                'bucket'  => $bucket,
                'revenue' => $row !== null ? (float)$row['revenue'] : 0.0,
                'orders'  => $row !== null ? (int)$row['orders'] : 0,
            ];
        }
        return $out;
    }

    /**
     * Payment method totals across non-cancelled orders.
     * Returns rows of ['method' => string, 'count' => int, 'total' => float].
     */
    public function paymentMethodTotals(): array
    {
        $rows = $this->fetchAll(
            "SELECT payment_method AS method,
                    COUNT(*) AS cnt,
                    COALESCE(SUM(total), 0) AS total
             FROM {$this->table}
             WHERE status NOT IN ('cancelled')
             GROUP BY payment_method
             ORDER BY cnt DESC"
        );

        return array_map(static function (array $row): array {
            return [
                'method' => (string)$row['method'],
                'count'  => (int)$row['cnt'],
                'total'  => (float)$row['total'],
            ];
        }, $rows);
    }

    /**
     * Counts of orders per status (zeroes for statuses without orders).
     */
    public function statusCounts(): array
    {
        $base = ['pending' => 0, 'processing' => 0, 'shipped' => 0, 'delivered' => 0, 'cancelled' => 0];
        $rows = $this->fetchAll(
            "SELECT status, COUNT(*) AS cnt FROM {$this->table} GROUP BY status"
        );
        foreach ($rows as $row) {
            $status = (string)$row['status'];
            if (array_key_exists($status, $base)) {
                $base[$status] = (int)$row['cnt'];
            }
        }
        return $base;
    }

    // -----------------------------------------------------------------------
    // Customer analytics (guest orders + registered users are both "customers",
    // identified by COALESCE(shipping_email, shipping_phone)).
    // -----------------------------------------------------------------------

    private function customerKeyExpr(): string
    {
        return "COALESCE(NULLIF(shipping_email, ''), shipping_phone)";
    }

    /**
     * Cohort summary: total customers, new this month, repeat customers,
     * order count, revenue and average spend per customer (non-cancelled).
     */
    public function customerMetrics(): array
    {
        $key = $this->customerKeyExpr();

        $row = $this->fetch(
            "SELECT
                COUNT(DISTINCT {$key}) AS customers,
                COALESCE(SUM(status <> 'cancelled'), 0) AS orders,
                COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN total END), 0) AS revenue
             FROM {$this->table}"
        );

        $customers = (int)($row['customers'] ?? 0);
        $orders    = (int)($row['orders'] ?? 0);
        $revenue   = (float)($row['revenue'] ?? 0);

        $groups = $this->fetchAll(
            "SELECT {$key} AS ck, COUNT(*) AS cnt
             FROM {$this->table}
             WHERE status <> 'cancelled'
             GROUP BY {$key}"
        );
        $repeat = 0;
        foreach ($groups as $group) {
            if ((int)$group['cnt'] > 1) {
                $repeat++;
            }
        }

        $newThisMonth = (int)$this->fetchColumn(
            "SELECT COUNT(DISTINCT {$key}) FROM {$this->table}
             WHERE created_at >= ? AND status <> 'cancelled'",
            [date('Y-m-01 00:00:00')]
        );

        return [
            'total'          => $customers,
            'new_this_month' => $newThisMonth,
            'repeat'         => $repeat,
            'orders'         => $orders,
            'revenue'        => $revenue,
            'avg_spend'      => $customers > 0 ? round($revenue / $customers, 2) : 0.0,
        ];
    }

    /**
     * Highest-spending customers: name, contact, city, order count, revenue.
     */
    public function topCustomers(int $limit = 8): array
    {
        $key = $this->customerKeyExpr();
        return $this->fetchAll(
            "SELECT {$key} AS customer_key,
                    MAX(NULLIF(shipping_name, '')) AS name,
                    MAX(NULLIF(shipping_email, '')) AS email,
                    MAX(NULLIF(shipping_phone, '')) AS phone,
                    MAX(NULLIF(shipping_city, '')) AS city,
                    COUNT(*) AS orders,
                    COALESCE(SUM(total), 0) AS revenue
             FROM {$this->table}
             WHERE status <> 'cancelled'
             GROUP BY {$key}
             ORDER BY revenue DESC, orders DESC
             LIMIT ?",
            [$limit]
        );
    }

    /**
     * Customer/order/revenue distribution grouped by shipping city.
     */
    public function customersByCity(int $limit = 8): array
    {
        $key = $this->customerKeyExpr();
        return $this->fetchAll(
            "SELECT NULLIF(shipping_city, '') AS city,
                    COUNT(DISTINCT {$key}) AS customers,
                    COUNT(*) AS orders,
                    COALESCE(SUM(total), 0) AS revenue
             FROM {$this->table}
             WHERE status <> 'cancelled' AND shipping_city <> ''
             GROUP BY shipping_city
             ORDER BY customers DESC, revenue DESC
             LIMIT ?",
            [$limit]
        );
    }

    // -----------------------------------------------------------------------
    // Delivery tracking
    // -----------------------------------------------------------------------

    /**
     * Shipments still awaiting delivery — pending first (highest priority),
     * then processing, then in transit; oldest first within each group.
     */
    public function deliveryQueue(int $limit = 15): array
    {
        return $this->fetchAll(
            "SELECT * FROM {$this->table}
             WHERE status IN ('pending', 'processing', 'shipped')
             ORDER BY FIELD(status, 'pending', 'processing', 'shipped'), created_at ASC
             LIMIT ?",
            [$limit]
        );
    }

    /**
     * Most recently delivered orders.
     */
    public function recentlyDelivered(int $limit = 15): array
    {
        return $this->fetchAll(
            "SELECT * FROM {$this->table}
             WHERE status = 'delivered'
             ORDER BY created_at DESC
             LIMIT ?",
            [$limit]
        );
    }

    /**
     * Parcel counts per delivery region (non-cancelled orders grouped by
     * shipping city into the mockup's four regions).
     *
     * @return array{ dhaka: array{parcels:int,delivered:int}, chittagong: array{parcels:int,delivered:int}, sylhet_rajshahi: array{parcels:int,delivered:int}, other: array{parcels:int,delivered:int} }
     */
    public function regionBreakdown(): array
    {
        $rows = $this->fetchAll(
            "SELECT
                CASE
                    WHEN shipping_city LIKE '%ঢাকা%' OR shipping_city LIKE '%dhaka%'
                         OR shipping_city LIKE '%গাজীপুর%' OR shipping_city LIKE '%gazipur%'
                         OR shipping_city LIKE '%নারায়ণগঞ্জ%' OR shipping_city LIKE '%narayanganj%'
                         OR shipping_city LIKE '%সাভার%' OR shipping_city LIKE '%savar%'
                    THEN 'dhaka'
                    WHEN shipping_city LIKE '%চট্টগ্রাম%' OR shipping_city LIKE '%চাটগাঁ%' OR shipping_city LIKE '%চিটাগং%'
                         OR shipping_city LIKE '%chattogram%' OR shipping_city LIKE '%chittagong%' OR shipping_city LIKE '%chitagong%'
                         OR shipping_city LIKE '%কক্সবাজার%' OR shipping_city LIKE '%cox%'
                         OR shipping_city LIKE '%কুমিল্লা%' OR shipping_city LIKE '%cumilla%'
                    THEN 'chittagong'
                    WHEN shipping_city LIKE '%সিলেট%' OR shipping_city LIKE '%sylhet%'
                         OR shipping_city LIKE '%রাজশাহী%' OR shipping_city LIKE '%rajshahi%'
                    THEN 'sylhet_rajshahi'
                    ELSE 'other'
                END AS region,
                COUNT(*) AS parcels,
                COALESCE(SUM(status = 'delivered'), 0) AS delivered
             FROM {$this->table}
             WHERE status <> 'cancelled' AND shipping_city <> ''
             GROUP BY region"
        );

        $base = [
            'dhaka'          => ['parcels' => 0, 'delivered' => 0],
            'chittagong'     => ['parcels' => 0, 'delivered' => 0],
            'sylhet_rajshahi'=> ['parcels' => 0, 'delivered' => 0],
            'other'          => ['parcels' => 0, 'delivered' => 0],
        ];
        foreach ($rows as $row) {
            $key = (string)($row['region'] ?? 'other');
            if (!array_key_exists($key, $base)) {
                $key = 'other';
            }
            $base[$key]['parcels']   = (int)$row['parcels'];
            $base[$key]['delivered'] = (int)$row['delivered'];
        }
        return $base;
    }
}
