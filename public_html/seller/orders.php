<?php
/**
 * Orders containing this seller's products.
 */

require __DIR__ . '/_nav.php';

$status = input('status');
$search = input('q');
$page   = max(1, (int) input('page', 1));
$per    = 15;

$where  = ['oi.seller_id = ?'];
$params = [$sellerId];

if (in_array($status, ['pending', 'accepted', 'shipped', 'delivered', 'cancelled'], true)) {
    $where[]  = 'oi.status = ?';
    $params[] = $status;
}
if ($search !== '') {
    $where[]  = '(o.order_no LIKE ? OR o.buyer_name LIKE ? OR o.buyer_phone LIKE ?)';
    $like     = '%' . $search . '%';
    array_push($params, $like, $like, $like);
}

$base = ' FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE '
      . implode(' AND ', $where);

$total = (int) val('SELECT COUNT(DISTINCT o.id)' . $base, $params, 0);

[$limit, $offset, $pages, $page] = paginate($total, $per, $page);

$orders = all(
    'SELECT o.id, o.order_no, o.buyer_name, o.buyer_phone, o.city, o.created_at,
            o.status AS order_status, o.payment_method, o.payment_status,
            SUM(oi.subtotal)   AS my_total,
            SUM(oi.commission) AS my_fees,
            COUNT(oi.id)       AS item_count,
            MIN(oi.status)     AS item_status'
    . $base . ' GROUP BY o.id ORDER BY o.id DESC LIMIT ' . $limit . ' OFFSET ' . $offset,
    $params
);

$counts = [];
foreach (all("SELECT status, COUNT(DISTINCT order_id) n FROM order_items
               WHERE seller_id=? GROUP BY status", [$sellerId]) as $c) {
    $counts[$c['status']] = (int) $c['n'];
}
$counts['all'] = (int) val('SELECT COUNT(DISTINCT order_id) FROM order_items WHERE seller_id=?',
                           [$sellerId], 0);

$dashTitle = 'Orders';
$dashSub   = $total . ' ' . ($total === 1 ? 'order' : 'orders');

require __DIR__ . '/../includes/dash-header.php';
?>

<div class="dash-tabs">
  <?php foreach ([
      ''          => 'All',
      'pending'   => 'Needs your action',
      'accepted'  => 'Accepted',
      'shipped'   => 'On the way',
      'delivered' => 'Delivered',
      'cancelled' => 'Cancelled',
  ] as $key => $label):
      $n = $key === '' ? ($counts['all'] ?? 0) : ($counts[$key] ?? 0);
  ?>
    <a class="<?= $status === $key ? 'active' : '' ?>"
       href="<?= e(url('seller/orders.php' . ($key ? '?status=' . $key : ''))) ?>">
      <?= e($label) ?> <span class="n">(<?= $n ?>)</span>
    </a>
  <?php endforeach; ?>
</div>

<form class="dash-filters" method="get">
  <?php if ($status !== ''): ?>
    <input type="hidden" name="status" value="<?= e($status) ?>">
  <?php endif; ?>
  <div class="field">
    <label for="q">Find an order</label>
    <input id="q" name="q" placeholder="Order number, buyer name or phone…" value="<?= e($search) ?>">
  </div>
  <div class="actions">
    <button class="btn btn-sm" type="submit"><i class="fa fa-search"></i> Search</button>
    <?php if ($search !== ''): ?>
      <a class="btn btn-sm btn-outline" href="<?= e(url('seller/orders.php')) ?>">Clear</a>
    <?php endif; ?>
  </div>
</form>

<div class="dash-card">
  <div class="dash-card-head">
    <h3>Orders for <?= e($seller['shop_name']) ?><small>Only your own lines are shown</small></h3>
  </div>

  <?php if ($orders): ?>
    <div class="dash-card-body flush table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Order</th><th>Buyer</th><th>Placed</th>
            <th class="num">Your share</th><th class="num">Commission</th>
            <th>Payment</th><th>Status</th><th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($orders as $o): ?>
            <tr>
              <td>
                <strong><?= e($o['order_no']) ?></strong>
                <div class="small muted"><?= (int) $o['item_count'] ?>
                  <?= (int) $o['item_count'] === 1 ? 'item' : 'items' ?></div>
              </td>
              <td>
                <?= e($o['buyer_name']) ?>
                <div class="small muted">
                  <?= e($o['buyer_phone']) ?>
                  <?php if ($o['city']): ?> · <?= e($o['city']) ?><?php endif; ?>
                </div>
              </td>
              <td><span class="small"><?= e(date_nice($o['created_at'])) ?></span>
                  <div class="small muted"><?= e(time_ago($o['created_at'])) ?></div></td>
              <td class="num"><strong><?= e(money($o['my_total'])) ?></strong></td>
              <td class="num"><span class="muted">&minus;<?= e(money($o['my_fees'])) ?></span></td>
              <td>
                <?= status_badge($o['payment_status']) ?>
                <div class="small muted"><?= e(ucwords(str_replace('_', ' ', $o['payment_method']))) ?></div>
              </td>
              <td><?= status_badge($o['item_status']) ?></td>
              <td>
                <a class="btn btn-sm btn-outline"
                   href="<?= e(url('seller/order-view.php?id=' . (int) $o['id'])) ?>">
                  <?= $o['item_status'] === 'pending' ? 'Action' : 'View' ?>
                </a>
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
      <h4><?= $status || $search ? 'No orders match that filter' : 'No orders yet' ?></h4>
      <p><?= $status || $search
            ? 'Try a different status, or clear the search.'
            : 'When a buyer orders one of your products it will appear here, and we will email you straight away.' ?></p>
      <?php if (!$status && !$search): ?>
        <a class="btn btn-sm" href="<?= e(url('seller/product-form.php')) ?>">Post a product</a>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/dash-footer.php'; ?>
