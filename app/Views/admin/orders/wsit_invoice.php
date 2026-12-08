<?php
$isBn = app_locale() === 'bn';
$statusLabels = [
    'pending'    => trans('status_pending'),
    'processing' => trans('status_processing'),
    'shipped'    => trans('status_shipped'),
    'delivered'  => trans('status_delivered'),
    'cancelled'  => trans('status_cancelled'),
];
?>
<!DOCTYPE html>
<html lang="<?= e(app_locale()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e(trans('invoice')) ?> #<?= e($order['order_number']) ?></title>
<style>
body{font-family:<?= $isBn ? "'Noto Sans Bengali',sans-serif" : "Inter,sans-serif" ?>;color:#1c1917;margin:0;padding:24px;background:#f5f5f4}
.invoice{max-width:820px;margin:0 auto;background:#fff;border:1px solid #e7e5e4;border-radius:12px;padding:32px;box-shadow:0 4px 24px rgba(0,0,0,.06)}
h1{font-size:22px;margin:0 0 4px}
.muted{color:#78716c;font-size:12px}
.row{display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap}
.box{background:#fafaf9;border:1px solid #e7e5e4;border-radius:8px;padding:12px 14px}
.table{width:100%;border-collapse:collapse;margin-top:16px}
.table th,.table td{padding:8px 6px;border-bottom:1px solid #e7e5e4;font-size:13px}
.table th{text-align:left;font-size:11px;text-transform:uppercase;color:#78716c}
.table td.num,.table th.num{text-align:right}
.totals{margin-top:16px;margin-left:auto;width:280px}
.totals div{display:flex;justify-content:space-between;padding:4px 0;font-size:13px}
.totals .grand{font-weight:700;font-size:15px;border-top:1px solid #1c1917;padding-top:8px;margin-top:4px}
.btn{display:inline-block;padding:8px 14px;border-radius:8px;background:#194224;color:#fff;text-decoration:none;font-size:13px;font-weight:600;border:0;cursor:pointer}
.btn.secondary{background:#fff;color:#1c1917;border:1px solid #d6d3d1}
@media print{body{background:#fff;padding:0}.invoice{box-shadow:none;border:0;padding:0}.no-print{display:none!important}}
.badge{display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:700;background:#e7e5e4}
</style>
</head>
<body>
<div class="invoice">
  <div class="row" style="margin-bottom:20px">
    <div>
      <?php $logo = site_logo_url(); ?>
      <?php if ($logo !== ''): ?>
        <img src="<?= e($logo) ?>" alt="<?= e(trans('site_name')) ?>" style="<?= e(site_logo_style()) ?>;margin-bottom:6px;">
      <?php else: ?>
        <span style="display:inline-flex;align-items:center;justify-content:center;width:48px;height:48px;border-radius:12px;background:#194224;color:#fff;font-weight:800;font-size:20px;margin-bottom:6px;"><?= e(mb_substr(trans('site_name'), 0, 1)) ?></span>
      <?php endif; ?>
      <h1><?= e(trans('site_name')) ?></h1>
      <p class="muted"><?= e(site_setting('footer_address_' . app_locale(), '')) ?></p>
      <p class="muted"><?= e(site_setting('contact_email', '')) ?> · <?= e(site_setting('footer_email', '')) ?></p>
    </div>
    <div style="text-align:right">
      <h1><?= e(trans('invoice')) ?></h1>
      <p class="muted">#<?= e($order['order_number']) ?></p>
      <p class="muted"><?= e(format_date($order['created_at'])) ?></p>
      <p class="muted"><?= e(trans('status')) ?>: <span class="badge"><?= e($statusLabels[$order['status']] ?? $order['status']) ?></span></p>
    </div>
  </div>

  <div class="row" style="margin-bottom:20px">
    <div class="box" style="flex:1">
      <strong style="font-size:12px;text-transform:uppercase;color:#78716c"><?= e(trans('shipping_address')) ?></strong>
      <p style="margin:6px 0 0;font-weight:600"><?= e(customer_display_name($order['shipping_name'], $order['shipping_email'] ?? null)) ?></p>
      <p class="muted"><?= e($order['shipping_address']) ?></p>
      <p class="muted"><?= e($order['shipping_city']) ?><?= $order['shipping_postal'] ? ', ' . e($order['shipping_postal']) : '' ?></p>
      <p class="muted">📞 <?= e($order['shipping_phone']) ?> · ✉ <?= e($order['shipping_email']) ?></p>
    </div>
    <div class="box" style="flex:1">
      <strong style="font-size:12px;text-transform:uppercase;color:#78716c"><?= e(trans('payment')) ?></strong>
      <p style="margin:6px 0 0"><?= e(payment_method_label($order['payment_method'])) ?></p>
      <?php if (!empty($order['transaction_id'])): ?>
        <p class="muted"><?= e(trans('payment_trx_id')) ?>: <?= e($order['transaction_id']) ?></p>
      <?php endif; ?>
      <p class="muted"><?= e(trans('shipping')) ?>: <?= (float)$order['shipping'] > 0 ? e(format_price((float)$order['shipping'])) : e(trans('shipping_free')) ?><?php if (($order['shipping_method_label'] ?? '') !== ''): ?> (<?= e($order['shipping_method_label']) ?>)<?php endif; ?></p>
    </div>
  </div>

  <?php if ($order['notes']): ?>
    <div class="box" style="margin-bottom:16px">
      <strong style="font-size:12px;text-transform:uppercase;color:#78716c"><?= e(trans('notes')) ?></strong>
      <p style="margin:6px 0 0;font-size:13px"><?= e($order['notes']) ?></p>
    </div>
  <?php endif; ?>

  <table class="table">
    <thead>
      <tr>
        <th><?= e(trans('order_items')) ?></th>
        <th class="num"><?= e(trans('unit_price')) ?></th>
        <th class="num"><?= e(trans('quantity')) ?></th>
        <th class="num"><?= e(trans('total')) ?></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($order['items'] as $item): ?>
        <tr>
          <td>
            <p style="margin:0;font-weight:600"><?= e($item['name_primary'] ?? $item['product_name']) ?></p>
            <?php if (($item['name_secondary'] ?? '') !== ''): ?>
              <p class="muted" style="margin:2px 0 0"><?= e($item['name_secondary']) ?></p>
            <?php endif; ?>
          </td>
          <td class="num"><?= e(format_price((float)$item['price'])) ?></td>
          <td class="num"><?= e(format_number((int)$item['quantity'])) ?></td>
          <td class="num"><?= e(format_price((float)$item['total'])) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <div class="totals">
    <div><span><?= e(trans('subtotal')) ?></span><span><?= e(format_price((float)$order['subtotal'])) ?></span></div>
    <?php if ((float)$order['discount'] > 0): ?>
      <div><span><?= e(trans('discount')) ?></span><span>-<?= e(format_price((float)$order['discount'])) ?></span></div>
    <?php endif; ?>
    <div><span><?= e(trans('shipping')) ?></span><span><?= (float)$order['shipping'] > 0 ? e(format_price((float)$order['shipping'])) : e(trans('shipping_free')) ?></span></div>
    <div class="grand"><span><?= e(trans('grand_total')) ?></span><span><?= e(format_price((float)$order['total'])) ?></span></div>
  </div>

  <div class="no-print" style="margin-top:24px;display:flex;gap:8px">
    <button class="btn" onclick="window.print()"><?= e(trans('print')) ?></button>
    <a class="btn secondary" href="<?= e(locale_url('/mf-dashboard/orders/' . $order['id'])) ?>"><?= e(trans('admin_back')) ?></a>
  </div>
</div>
</body>
</html>