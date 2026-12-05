<?php
/**
 * One order, from the seller's point of view: accept it, mark it shipped,
 * add a tracking note, mark it delivered.
 */

require __DIR__ . '/_nav.php';

$id    = (int) input('id');
$order = $id ? one('SELECT * FROM orders WHERE id=?', [$id]) : null;

// The seller may only open an order that contains one of their own lines.
$mine = $order
    ? all('SELECT * FROM order_items WHERE order_id=? AND seller_id=? ORDER BY id',
          [$id, $sellerId])
    : [];

if (!$order || !$mine) {
    flash('We could not find that order in your shop.', 'error');
    redirect('seller/orders.php');
}

/* ----------------------------------------------------------------- actions */

if (is_post()) {
    csrf_check();

    $itemId = (int) input('item_id');
    $item   = $itemId
        ? one('SELECT * FROM order_items WHERE id=? AND order_id=? AND seller_id=?',
              [$itemId, $id, $sellerId])
        : null;

    $flow = ['pending' => 'accepted', 'accepted' => 'shipped', 'shipped' => 'delivered'];

    switch (input('action')) {

        case 'advance':
            if ($item && isset($flow[$item['status']])) {
                $next = $flow[$item['status']];
                update('order_items', [
                    'status'   => $next,
                    'tracking' => mb_substr(input('tracking', $item['tracking'] ?? ''), 0, 120) ?: null,
                ], 'id=?', [$itemId]);

                sync_order_status($id);

                send_mail(
                    $order['buyer_email'],
                    'Update on order ' . $order['order_no'],
                    '<p>Hello ' . e($order['buyer_name']) . ',</p>'
                    . '<p><strong>' . e($item['name']) . '</strong> from '
                    . e($seller['shop_name']) . ' is now marked <strong>' . e($next)
                    . '</strong>.</p>'
                    . ($next === 'shipped' && input('tracking')
                        ? '<p>Tracking note: ' . e(input('tracking')) . '</p>' : '')
                    . '<p>You can follow the order under <strong>My orders</strong> on the site.</p>'
                );

                flash('“' . excerpt($item['name'], 40) . '” is now marked ' . $next . '.', 'success');
            }
            break;

        case 'cancel_item':
            if ($item && !in_array($item['status'], ['delivered', 'cancelled'], true)) {
                update('order_items', ['status' => 'cancelled'], 'id=?', [$itemId]);

                if ($item['product_id']) {
                    q('UPDATE products SET stock = stock + ?, sold = GREATEST(sold - ?, 0) WHERE id=?',
                      [$item['qty'], $item['qty'], $item['product_id']]);
                }
                sync_order_status($id);

                send_mail(
                    $order['buyer_email'],
                    'An item in order ' . $order['order_no'] . ' was cancelled',
                    '<p>Hello ' . e($order['buyer_name']) . ',</p>'
                    . '<p>We are sorry — <strong>' . e($item['name']) . '</strong> has been '
                    . 'cancelled by the seller. If you paid for it, our team will arrange a '
                    . 'refund. Please contact ' . e(setting('email', '')) . ' with your order '
                    . 'number if you have any question.</p>'
                );
                flash('That item has been cancelled and the buyer notified.', 'success');
            }
            break;

        case 'tracking':
            if ($item) {
                update('order_items', [
                    'tracking' => mb_substr(input('tracking'), 0, 120) ?: null,
                ], 'id=?', [$itemId]);
                flash('The tracking note has been saved.', 'success');
            }
            break;
    }

    redirect('seller/order-view.php?id=' . $id);
}

/**
 * Keep the parent order's status in step with its lines.
 */
function sync_order_status(int $orderId): void
{
    $states = array_column(all('SELECT status FROM order_items WHERE order_id=?', [$orderId]), 'status');
    $live   = array_values(array_filter($states, fn($s) => $s !== 'cancelled'));

    if (!$live) {
        $next = 'cancelled';
    } elseif (count(array_filter($live, fn($s) => $s === 'delivered')) === count($live)) {
        $next = 'delivered';
    } elseif (array_filter($live, fn($s) => in_array($s, ['shipped', 'delivered'], true))) {
        $next = 'shipped';
    } elseif (array_filter($live, fn($s) => $s === 'accepted')) {
        $next = 'processing';
    } else {
        $next = 'pending';
    }

    update('orders', ['status' => $next, 'updated_at' => date('Y-m-d H:i:s')], 'id=?', [$orderId]);
}

$myTotal = array_sum(array_map(fn($i) => (float) $i['subtotal'],   $mine));
$myFees  = array_sum(array_map(fn($i) => (float) $i['commission'], $mine));

$otherLines = (int) val('SELECT COUNT(*) FROM order_items WHERE order_id=? AND seller_id<>?',
                        [$id, $sellerId], 0);

$dashTitle   = 'Order ' . $order['order_no'];
$dashSub     = 'Placed ' . datetime_nice($order['created_at']);
$dashActions = '<a class="btn btn-sm btn-outline" href="' . e(url('seller/orders.php'))
             . '"><i class="fa fa-arrow-left"></i> All orders</a>';

require __DIR__ . '/../includes/dash-header.php';
?>

<div class="order-head">
  <div><span>Order number</span><strong><?= e($order['order_no']) ?></strong></div>
  <div><span>Your share</span><strong style="color:var(--green)"><?= e(money($myTotal)) ?></strong></div>
  <div><span>Commission</span><strong>&minus;<?= e(money($myFees)) ?></strong></div>
  <div><span>You receive</span><strong style="color:var(--green)"><?= e(money($myTotal - $myFees)) ?></strong></div>
  <div><span>Payment</span><strong><?= e(ucwords(str_replace('_', ' ', $order['payment_method']))) ?>
       <?= status_badge($order['payment_status']) ?></strong></div>
  <div><span>Order status</span><strong><?= status_badge($order['status']) ?></strong></div>
</div>

<?php if ($order['payment_status'] === 'unpaid' && $order['payment_method'] !== 'cash_on_delivery'): ?>
  <div class="alert alert-warn">
    <i class="fa fa-exclamation-circle"></i>
    <span>This order has not been marked paid yet. Our team confirms transfers before you
          dispatch — check with us if you are unsure.</span>
  </div>
<?php endif; ?>

<div class="dash-grid dash-grid-wide">
  <div>
    <!-- ------------------------------------------------------- your lines -->
    <div class="dash-card">
      <div class="dash-card-head">
        <h3>Your items in this order</h3>
        <?php if ($otherLines): ?>
          <div class="right">
            <span class="badge badge-muted"><?= $otherLines ?> item(s) from other sellers</span>
          </div>
        <?php endif; ?>
      </div>

      <div class="dash-card-body flush table-wrap">
        <table class="table">
          <thead>
            <tr><th>Item</th><th class="num">Price</th><th class="num">Qty</th>
                <th class="num">Subtotal</th><th>Status</th><th>Next step</th></tr>
          </thead>
          <tbody>
            <?php
            $labels = [
                'pending'   => ['Accept this order',  'fa-check'],
                'accepted'  => ['Mark as shipped',    'fa-truck'],
                'shipped'   => ['Mark as delivered',  'fa-check-circle'],
            ];
            foreach ($mine as $it): ?>
              <tr>
                <td><strong><?= e($it['name']) ?></strong>
                  <?php if ($it['tracking']): ?>
                    <div class="small muted">Tracking: <?= e($it['tracking']) ?></div>
                  <?php endif; ?>
                </td>
                <td class="num"><?= e(money($it['price'])) ?></td>
                <td class="num"><?= (int) $it['qty'] ?></td>
                <td class="num"><strong><?= e(money($it['subtotal'])) ?></strong></td>
                <td><?= status_badge($it['status']) ?></td>
                <td>
                  <?php if (isset($labels[$it['status']])): ?>
                    <form method="post" class="flex gap-2 items-center wrap-flex" style="gap:6px">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="advance">
                      <input type="hidden" name="item_id" value="<?= (int) $it['id'] ?>">
                      <?php if ($it['status'] === 'accepted'): ?>
                        <label class="sr-only" for="trk<?= (int) $it['id'] ?>">Tracking note</label>
                        <input id="trk<?= (int) $it['id'] ?>" name="tracking"
                               placeholder="Driver / waybill (optional)"
                               value="<?= e($it['tracking']) ?>"
                               style="width:180px;padding:.4rem .6rem;font-size:.84rem">
                      <?php endif; ?>
                      <button class="btn btn-sm" type="submit">
                        <i class="fa <?= e($labels[$it['status']][1]) ?>"></i>
                        <?= e($labels[$it['status']][0]) ?>
                      </button>
                    </form>

                    <form method="post" class="mt-1"
                          data-confirm="Cancel this item? The buyer will be told.">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="cancel_item">
                      <input type="hidden" name="item_id" value="<?= (int) $it['id'] ?>">
                      <button class="btn btn-sm btn-outline" type="submit">
                        <i class="fa fa-times"></i> Cannot supply
                      </button>
                    </form>
                  <?php elseif ($it['status'] === 'delivered'): ?>
                    <span class="small muted"><i class="fa fa-check"></i> Complete</span>
                  <?php else: ?>
                    <span class="small muted">—</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <div class="dash-card-foot">
        <span class="small muted">
          <i class="fa fa-info-circle"></i>
          Accept the order first, then mark it shipped when it leaves you, and delivered once the
          buyer has it. The buyer is emailed at each step.
        </span>
      </div>
    </div>
  </div>

  <!-- ------------------------------------------------------------- buyer -->
  <div>
    <div class="dash-card">
      <div class="dash-card-head"><h3>Deliver to</h3></div>
      <div class="dash-card-body">
        <p style="margin-bottom:.8rem">
          <strong style="color:var(--ink);font-family:var(--head)"><?= e($order['buyer_name']) ?></strong><br>
          <?= e($order['address']) ?><br>
          <?= e(trim($order['city'] . ', ' . $order['country'], ', ')) ?>
        </p>

        <div class="summary-row"><span>Phone</span>
          <span><a href="tel:<?= e(preg_replace('/\s+/', '', $order['buyer_phone'])) ?>">
            <?= e($order['buyer_phone']) ?></a></span></div>
        <div class="summary-row"><span>Email</span>
          <span><a href="mailto:<?= e($order['buyer_email']) ?>">
            <?= e(excerpt($order['buyer_email'], 22)) ?></a></span></div>

        <?php if ($order['notes']): ?>
          <hr style="margin:1.2rem 0">
          <h4 style="font-size:.9rem;margin-bottom:.4rem">Delivery notes from the buyer</h4>
          <p class="small" style="margin:0;background:var(--bg-soft);padding:12px;
                                  border-radius:var(--radius-sm)">
            <?= nl2br(e($order['notes'])) ?>
          </p>
        <?php endif; ?>

        <a class="btn btn-sm btn-block mt-3"
           href="tel:<?= e(preg_replace('/\s+/', '', $order['buyer_phone'])) ?>">
          <i class="fa fa-phone"></i> Call the buyer
        </a>
        <button class="btn btn-sm btn-outline btn-block mt-2" type="button" onclick="window.print()">
          <i class="fa fa-print"></i> Print this page
        </button>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../includes/dash-footer.php'; ?>
