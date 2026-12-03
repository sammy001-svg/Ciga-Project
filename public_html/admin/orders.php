<?php
/**
 * Orders: filter, update status and payment status, open one in detail.
 */

require __DIR__ . '/_nav.php';

/* ----------------------------------------------------------------- actions */

if (is_post()) {
    csrf_check();

    $id    = (int) input('id');
    $order = $id ? one('SELECT * FROM orders WHERE id=?', [$id]) : null;

    if (!$order) {
        flash('We could not find that order.', 'error');

    } else {
        switch (input('action')) {

            case 'payment':
                $new = input('payment_status');
                if (in_array($new, ['unpaid', 'paid', 'refunded', 'failed'], true)) {
                    update('orders', [
                        'payment_status' => $new,
                        'payment_ref'    => mb_substr(input('payment_ref', $order['payment_ref'] ?? ''), 0, 120) ?: null,
                        'updated_at'     => date('Y-m-d H:i:s'),
                    ], 'id=?', [$id]);

                    if ($new === 'paid') {
                        send_mail(
                            $order['buyer_email'],
                            'Payment received for order ' . $order['order_no'],
                            '<p>Hello ' . e($order['buyer_name']) . ',</p>'
                            . '<p>We have received your payment of '
                            . e(money($order['total'])) . ' for order <strong>'
                            . e($order['order_no']) . '</strong>. The seller will now prepare '
                            . 'your delivery.</p>'
                        );
                    }
                    flash('Payment for ' . $order['order_no'] . ' is marked ' . $new . '.', 'success');
                }
                break;

            case 'status':
                $new = input('order_status');
                if (in_array($new, ['pending', 'processing', 'shipped', 'delivered', 'cancelled'], true)) {

                    // Cancelling an order puts the stock back.
                    if ($new === 'cancelled' && $order['status'] !== 'cancelled') {
                        foreach (all('SELECT product_id, qty FROM order_items WHERE order_id=?',
                                     [$id]) as $l) {
                            if ($l['product_id']) {
                                q('UPDATE products SET stock = stock + ?, sold = GREATEST(sold - ?, 0)
                                    WHERE id=?', [$l['qty'], $l['qty'], $l['product_id']]);
                            }
                        }
                        q("UPDATE order_items SET status='cancelled' WHERE order_id=?", [$id]);
                    }
                    if ($new === 'delivered') {
                        q("UPDATE order_items SET status='delivered'
                            WHERE order_id=? AND status<>'cancelled'", [$id]);
                    }

                    update('orders', [
                        'status'     => $new,
                        'updated_at' => date('Y-m-d H:i:s'),
                    ], 'id=?', [$id]);

                    send_mail(
                        $order['buyer_email'],
                        'Order ' . $order['order_no'] . ' is now ' . $new,
                        '<p>Hello ' . e($order['buyer_name']) . ',</p>'
                        . '<p>Your order <strong>' . e($order['order_no']) . '</strong> has been '
                        . 'marked <strong>' . e($new) . '</strong>.</p>'
                        . ($new === 'cancelled'
                            ? '<p>If you have already paid, our team will arrange a refund. '
                              . 'Please contact ' . e(setting('email', '')) . ' if you have a question.</p>'
                            : '')
                    );
                    flash('Order ' . $order['order_no'] . ' is now ' . $new . '.', 'success');
                }
                break;

            case 'note':
                update('orders', [
                    'admin_note' => mb_substr(input('note'), 0, 4000),
                    'updated_at' => date('Y-m-d H:i:s'),
                ], 'id=?', [$id]);
                flash('Your note has been saved against the order.', 'success');
                break;
        }
    }

    redirect(input('back') === 'view'
        ? 'admin/order-view.php?id=' . $id
        : 'admin/orders.php' . (input('status') ? '?status=' . urlencode(input('status')) : ''));
}

/* ------------------------------------------------------------------ listing */

$status  = input('status');
$payment = input('payment');
$search  = input('q');
$page    = max(1, (int) input('page', 1));
$per     = 25;

$where  = ['1=1'];
$params = [];

if (in_array($status, ['pending', 'processing', 'shipped', 'delivered', 'cancelled'], true)) {
    $where[]  = 'o.status = ?';
    $params[] = $status;
}
if (in_array($payment, ['unpaid', 'paid', 'refunded', 'failed'], true)) {
    $where[]  = 'o.payment_status = ?';
    $params[] = $payment;
}
if ($search !== '') {
    $where[]  = '(o.order_no LIKE ? OR o.buyer_name LIKE ? OR o.buyer_email LIKE ? OR o.buyer_phone LIKE ?)';
    $like     = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
}

$base  = ' FROM orders o WHERE ' . implode(' AND ', $where);
$total = (int) val('SELECT COUNT(*)' . $base, $params, 0);
$sum   = (float) val('SELECT COALESCE(SUM(o.total),0)' . $base, $params, 0);

[$limit, $offset, $pages, $page] = paginate($total, $per, $page);

$rows = all(
    'SELECT o.*, (SELECT COUNT(*) FROM order_items WHERE order_id=o.id) AS item_count'
    . $base . ' ORDER BY o.id DESC LIMIT ' . $limit . ' OFFSET ' . $offset,
    $params
);

$counts = [];
foreach (all('SELECT status, COUNT(*) n FROM orders GROUP BY status') as $c) {
    $counts[$c['status']] = (int) $c['n'];
}
$counts['all'] = array_sum($counts);

$dashTitle = 'Orders';
$dashSub   = $total . ' ' . ($total === 1 ? 'order' : 'orders') . ' · ' . money($sum);

require __DIR__ . '/../includes/dash-header.php';
?>

<div class="dash-tabs">
  <?php foreach ([
      ''           => 'All',
      'pending'    => 'New',
      'processing' => 'Being prepared',
      'shipped'    => 'On the way',
      'delivered'  => 'Delivered',
      'cancelled'  => 'Cancelled',
  ] as $key => $label):
      $n = $key === '' ? ($counts['all'] ?? 0) : ($counts[$key] ?? 0);
  ?>
    <a class="<?= $status === $key ? 'active' : '' ?>"
       href="<?= e(url('admin/orders.php' . ($key ? '?status=' . $key : ''))) ?>">
      <?= e($label) ?> <span class="n">(<?= $n ?>)</span>
    </a>
  <?php endforeach; ?>
</div>

<form class="dash-filters" method="get">
  <div class="field">
    <label for="q">Find an order</label>
    <input id="q" name="q" placeholder="Order number, buyer, email or phone…" value="<?= e($search) ?>">
  </div>
  <div class="field">
    <label for="status">Order status</label>
    <select id="status" name="status">
      <option value="">Any status</option>
      <?php foreach (['pending', 'processing', 'shipped', 'delivered', 'cancelled'] as $s): ?>
        <option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="field">
    <label for="payment">Payment</label>
    <select id="payment" name="payment">
      <option value="">Any</option>
      <?php foreach (['unpaid', 'paid', 'refunded', 'failed'] as $s): ?>
        <option value="<?= e($s) ?>" <?= $payment === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="actions">
    <button class="btn btn-sm" type="submit"><i class="fa fa-search"></i> Filter</button>
    <a class="btn btn-sm btn-outline" href="<?= e(url('admin/orders.php')) ?>">Clear</a>
  </div>
</form>

<div class="dash-card">
  <div class="dash-card-head">
    <h3>Orders<small>Total value shown: <?= e(money($sum)) ?></small></h3>
  </div>

  <?php if ($rows): ?>
    <div class="dash-card-body flush table-wrap">
      <table class="table">
        <thead>
          <tr><th>Order</th><th>Buyer</th><th>Placed</th><th class="num">Total</th>
              <th>Payment</th><th>Status</th><th>Set status</th><th></th></tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $o): ?>
            <tr>
              <td><strong><?= e($o['order_no']) ?></strong>
                <div class="small muted"><?= (int) $o['item_count'] ?>
                  <?= (int) $o['item_count'] === 1 ? 'item' : 'items' ?></div></td>
              <td><?= e($o['buyer_name']) ?>
                <div class="small muted"><?= e($o['buyer_phone']) ?>
                  <?php if ($o['city']): ?> · <?= e($o['city']) ?><?php endif; ?></div></td>
              <td><span class="small"><?= e(date_nice($o['created_at'])) ?></span>
                <div class="small muted"><?= e(time_ago($o['created_at'])) ?></div></td>
              <td class="num"><strong><?= e(money($o['total'])) ?></strong></td>
              <td>
                <form method="post" class="flex gap-2 items-center" style="gap:5px">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="payment">
                  <input type="hidden" name="id" value="<?= (int) $o['id'] ?>">
                  <input type="hidden" name="status" value="<?= e($status) ?>">
                  <label class="sr-only" for="pay<?= (int) $o['id'] ?>">Payment status</label>
                  <select id="pay<?= (int) $o['id'] ?>" name="payment_status"
                          style="padding:.35rem .5rem;font-size:.8rem;width:auto;min-width:96px">
                    <?php foreach (['unpaid', 'paid', 'refunded', 'failed'] as $s): ?>
                      <option value="<?= e($s) ?>"
                        <?= $o['payment_status'] === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <button class="act act-ok" type="submit" title="Save the payment status">
                    <i class="fa fa-check"></i></button>
                </form>
                <div class="small muted"><?= e(ucwords(str_replace('_', ' ', $o['payment_method']))) ?></div>
              </td>
              <td><?= status_badge($o['status']) ?></td>
              <td>
                <form method="post" class="flex gap-2 items-center" style="gap:5px">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="status">
                  <input type="hidden" name="id" value="<?= (int) $o['id'] ?>">
                  <input type="hidden" name="status" value="<?= e($status) ?>">
                  <label class="sr-only" for="st<?= (int) $o['id'] ?>">Order status</label>
                  <select id="st<?= (int) $o['id'] ?>" name="order_status"
                          style="padding:.35rem .5rem;font-size:.8rem;width:auto;min-width:112px">
                    <?php foreach (['pending', 'processing', 'shipped', 'delivered', 'cancelled'] as $s): ?>
                      <option value="<?= e($s) ?>"
                        <?= $o['status'] === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <button class="act act-ok" type="submit" title="Save the order status">
                    <i class="fa fa-check"></i></button>
                </form>
              </td>
              <td>
                <a class="act" title="Open"
                   href="<?= e(url('admin/order-view.php?id=' . (int) $o['id'])) ?>">
                  <i class="fa fa-eye"></i></a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($pages > 1): ?>
      <div class="dash-card-foot"><?= pagination_links($pages, $page) ?></div>
    <?php endif; ?>

  <?php else: ?>
    <div class="dash-empty">
      <i class="fa fa-shopping-cart"></i>
      <h4>No orders match that filter</h4>
      <p>Change the status or clear the search to see everything.</p>
      <a class="btn btn-sm btn-outline" href="<?= e(url('admin/orders.php')) ?>">Show all orders</a>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/dash-footer.php'; ?>
