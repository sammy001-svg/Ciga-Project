<?php
/**
 * One order in full: lines by seller, buyer details, status controls and the
 * internal note.
 */

require __DIR__ . '/_nav.php';

$id    = (int) input('id');
$order = $id ? one('SELECT o.*, u.name AS account_name FROM orders o
                     LEFT JOIN users u ON u.id=o.user_id WHERE o.id=?', [$id]) : null;

if (!$order) {
    flash('We could not find that order.', 'error');
    redirect('admin/orders.php');
}

$lines = all(
    'SELECT oi.*, p.slug, s.shop_name, s.id AS shop_id, s.phone AS shop_phone,
            (SELECT file FROM product_images WHERE product_id=p.id ORDER BY sort,id LIMIT 1) AS image
       FROM order_items oi
       LEFT JOIN products p ON p.id = oi.product_id
       LEFT JOIN sellers  s ON s.id = oi.seller_id
      WHERE oi.order_id = ? ORDER BY s.shop_name, oi.id',
    [$id]
);

/* Group the lines by seller, because fulfilment is per seller. */
$bySeller = [];
foreach ($lines as $l) {
    $key = $l['shop_name']
        ?: (!$l['seller_id'] && $l['product_id'] ? SITE_SHORT . ' (CIGA Product)' : 'Unassigned');
    $bySeller[$key][] = $l;
}

$commission = array_sum(array_map(fn($l) => (float) $l['commission'], $lines));
$toSellers  = array_sum(array_map(
    fn($l) => $l['seller_id'] ? ((float) $l['subtotal'] - (float) $l['commission']) : 0.0,
    $lines
));

$dashTitle   = 'Order ' . $order['order_no'];
$dashSub     = 'Placed ' . datetime_nice($order['created_at']);
$dashActions = '<button class="btn btn-sm btn-outline" type="button" onclick="window.print()">'
             . '<i class="fa fa-print"></i> Print</button> '
             . '<a class="btn btn-sm btn-outline" href="' . e(url('admin/orders.php'))
             . '"><i class="fa fa-arrow-left"></i> All orders</a>';

require __DIR__ . '/../includes/dash-header.php';
?>

<div class="order-head">
  <div><span>Order</span><strong><?= e($order['order_no']) ?></strong></div>
  <div><span>Value</span><strong style="color:var(--green)"><?= e(money($order['total'])) ?></strong></div>
  <div><span>Our commission</span><strong><?= e(money($commission)) ?></strong></div>
  <div><span>Payment</span><strong><?= e(ucwords(str_replace('_', ' ', $order['payment_method']))) ?></strong></div>
  <div><span>Payment status</span><strong><?= status_badge($order['payment_status']) ?></strong></div>
  <div><span>Order status</span><strong><?= status_badge($order['status']) ?></strong></div>
</div>

<div class="dash-grid dash-grid-wide">
  <div>
    <!-- ------------------------------------------------------ order lines -->
    <?php foreach ($bySeller as $shopName => $items): ?>
      <div class="dash-card">
        <div class="dash-card-head">
          <h3><?= e($shopName) ?>
            <small>
              <?= count($items) ?> <?= count($items) === 1 ? 'item' : 'items' ?>
              <?php if (!empty($items[0]['shop_phone'])): ?>
                · <?= e($items[0]['shop_phone']) ?>
              <?php endif; ?>
            </small>
          </h3>
          <?php if (!empty($items[0]['shop_id'])): ?>
            <div class="right">
              <a class="btn btn-sm btn-outline"
                 href="<?= e(url('admin/sellers.php?id=' . (int) $items[0]['shop_id'])) ?>">
                Open the seller
              </a>
            </div>
          <?php endif; ?>
        </div>

        <div class="dash-card-body flush table-wrap">
          <table class="table">
            <thead>
              <tr><th>Item</th><th class="num">Price</th><th class="num">Qty</th>
                  <th class="num">Subtotal</th><th class="num">Commission</th>
                  <th>Status</th><th>Tracking</th></tr>
            </thead>
            <tbody>
              <?php foreach ($items as $l): ?>
                <tr>
                  <td>
                    <div class="cell-product">
                      <img class="thumb" src="<?= e(thumb_url($l['image'])) ?>" alt="">
                      <div>
                        <strong>
                          <?php if ($l['slug']): ?>
                            <a href="<?= e(url('product.php?slug=' . urlencode($l['slug']))) ?>"
                               target="_blank" rel="noopener"><?= e($l['name']) ?></a>
                          <?php else: ?>
                            <?= e($l['name']) ?>
                          <?php endif; ?>
                        </strong>
                        <?php if (!$l['product_id']): ?>
                          <span class="muted">Product since deleted</span>
                        <?php endif; ?>
                      </div>
                    </div>
                  </td>
                  <td class="num"><?= e(money($l['price'])) ?></td>
                  <td class="num"><?= (int) $l['qty'] ?></td>
                  <td class="num"><strong><?= e(money($l['subtotal'])) ?></strong></td>
                  <td class="num"><span class="muted"><?= e(money($l['commission'])) ?></span></td>
                  <td><?= status_badge($l['status']) ?></td>
                  <td><span class="small"><?= e($l['tracking'] ?: '—') ?></span></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endforeach; ?>

    <!-- internal note -->
    <div class="dash-card">
      <div class="dash-card-head">
        <h3>Internal note<small>Only administrators see this</small></h3>
      </div>
      <div class="dash-card-body">
        <form method="post" action="<?= e(url('admin/orders.php')) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="note">
          <input type="hidden" name="id" value="<?= $id ?>">
          <input type="hidden" name="back" value="view">
          <div class="field">
            <label class="sr-only" for="note">Internal note</label>
            <textarea id="note" name="note" style="min-height:110px"
                      placeholder="Payment confirmations, phone calls, anything the next person should know."><?= e($order['admin_note']) ?></textarea>
          </div>
          <button class="btn btn-sm" type="submit"><i class="fa fa-save"></i> Save the note</button>
        </form>
      </div>
    </div>
  </div>

  <!-- --------------------------------------------------------- side panel -->
  <div>
    <div class="dash-card">
      <div class="dash-card-head"><h3>Buyer</h3></div>
      <div class="dash-card-body">
        <p style="margin-bottom:.8rem">
          <strong style="color:var(--ink);font-family:var(--head)"><?= e($order['buyer_name']) ?></strong><br>
          <?= e($order['address']) ?><br>
          <?= e(place_line($order)) ?>
        </p>

        <div class="summary-row"><span>Phone</span>
          <span><a href="tel:<?= e(preg_replace('/\s+/', '', $order['buyer_phone'])) ?>">
            <?= e($order['buyer_phone']) ?></a></span></div>
        <div class="summary-row"><span>Email</span>
          <span><a href="mailto:<?= e($order['buyer_email']) ?>">
            <?= e(excerpt($order['buyer_email'], 22)) ?></a></span></div>
        <div class="summary-row"><span>Account</span>
          <span><?= $order['user_id']
                    ? '<a href="' . e(url('admin/users.php?id=' . (int) $order['user_id'])) . '">'
                      . e($order['account_name']) . '</a>'
                    : 'Guest checkout' ?></span></div>

        <?php if ($order['notes']): ?>
          <hr style="margin:1.1rem 0">
          <h4 style="font-size:.88rem;margin-bottom:.4rem">Delivery notes from the buyer</h4>
          <p class="small" style="margin:0;background:var(--bg-soft);padding:12px;
                                  border-radius:var(--radius-sm)"><?= nl2br(e($order['notes'])) ?></p>
        <?php endif; ?>
      </div>
    </div>

    <div class="dash-card">
      <div class="dash-card-head"><h3>Money</h3></div>
      <div class="dash-card-body">
        <div class="summary-row"><span>Subtotal</span><span><?= e(money($order['subtotal'])) ?></span></div>
        <div class="summary-row"><span>Delivery</span><span><?= e(money($order['shipping'])) ?></span></div>
        <div class="summary-row"><span>Commission to us</span><span><?= e(money($commission)) ?></span></div>
        <div class="summary-row"><span>To sellers</span>
          <span><?= e(money($toSellers)) ?></span></div>
        <div class="summary-total"><span>Order total</span>
          <strong><?= e(money($order['total'])) ?></strong></div>

        <?php if ($order['payment_ref']): ?>
          <p class="small muted mt-2" style="margin-bottom:0">
            Payment reference: <strong><?= e($order['payment_ref']) ?></strong>
          </p>
        <?php endif; ?>
      </div>
    </div>

    <!-- status controls -->
    <div class="dash-card">
      <div class="dash-card-head"><h3>Update this order</h3></div>
      <div class="dash-card-body">

        <form method="post" action="<?= e(url('admin/orders.php')) ?>" class="mb-3">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="payment">
          <input type="hidden" name="id" value="<?= $id ?>">
          <input type="hidden" name="back" value="view">

          <div class="field">
            <label for="payment_status">Payment status</label>
            <select id="payment_status" name="payment_status">
              <?php foreach (['unpaid', 'paid', 'refunded', 'failed'] as $s): ?>
                <option value="<?= e($s) ?>"
                  <?= $order['payment_status'] === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label for="payment_ref">Payment reference</label>
            <input id="payment_ref" name="payment_ref" value="<?= e($order['payment_ref']) ?>"
                   placeholder="Transfer or mobile money reference">
          </div>
          <button class="btn btn-sm btn-block" type="submit">
            <i class="fa fa-save"></i> Save the payment
          </button>
          <p class="hint">Marking it paid emails the buyer a confirmation.</p>
        </form>

        <hr style="margin:1.2rem 0">

        <form method="post" action="<?= e(url('admin/orders.php')) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="status">
          <input type="hidden" name="id" value="<?= $id ?>">
          <input type="hidden" name="back" value="view">

          <div class="field">
            <label for="order_status">Order status</label>
            <select id="order_status" name="order_status">
              <?php foreach (['pending', 'processing', 'shipped', 'delivered', 'cancelled'] as $s): ?>
                <option value="<?= e($s) ?>"
                  <?= $order['status'] === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option>
              <?php endforeach; ?>
            </select>
            <p class="hint">Cancelling returns the stock to each seller and emails the buyer.</p>
          </div>
          <button class="btn btn-sm btn-block" type="submit">
            <i class="fa fa-save"></i> Save the status
          </button>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../includes/dash-footer.php'; ?>
