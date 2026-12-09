<?php
/**
 * Seller dashboard overview: earnings, orders, stock warnings and recent activity.
 */

require __DIR__ . '/_nav.php';

$rate = (float) ($seller['commission_rate'] ?: setting('commission_rate', (string) DEFAULT_COMMISSION));

/* ------------------------------------------------------------------ totals */

$row = one(
    "SELECT COALESCE(SUM(oi.subtotal),0)   AS gross,
            COALESCE(SUM(oi.commission),0) AS fees,
            COUNT(*)                       AS line_count,
            COUNT(DISTINCT oi.order_id)    AS order_count
       FROM order_items oi
       JOIN orders o ON o.id = oi.order_id
      WHERE oi.seller_id = ? AND o.status <> 'cancelled'",
    [$sellerId]
) ?: ['gross' => 0, 'fees' => 0, 'line_count' => 0, 'order_count' => 0];

$delivered = (float) val(
    "SELECT COALESCE(SUM(oi.subtotal - oi.commission),0) FROM order_items oi
      JOIN orders o ON o.id = oi.order_id
     WHERE oi.seller_id=? AND oi.status='delivered'",
    [$sellerId], 0
);
$paidOut = (float) val("SELECT COALESCE(SUM(amount),0) FROM payouts
                         WHERE seller_id=? AND status='paid'", [$sellerId], 0);

$thisMonth = (float) val(
    "SELECT COALESCE(SUM(oi.subtotal),0) FROM order_items oi
      JOIN orders o ON o.id = oi.order_id
     WHERE oi.seller_id=? AND o.status<>'cancelled'
       AND o.created_at >= DATE_FORMAT(NOW(), '%Y-%m-01')",
    [$sellerId], 0
);
$lastMonth = (float) val(
    "SELECT COALESCE(SUM(oi.subtotal),0) FROM order_items oi
      JOIN orders o ON o.id = oi.order_id
     WHERE oi.seller_id=? AND o.status<>'cancelled'
       AND o.created_at >= DATE_FORMAT(NOW() - INTERVAL 1 MONTH, '%Y-%m-01')
       AND o.created_at <  DATE_FORMAT(NOW(), '%Y-%m-01')",
    [$sellerId], 0
);
$change = $lastMonth > 0 ? round((($thisMonth - $lastMonth) / $lastMonth) * 100) : null;

$productCount = (int) val('SELECT COUNT(*) FROM products WHERE seller_id=?', [$sellerId], 0);
$liveCount    = (int) val("SELECT COUNT(*) FROM products WHERE seller_id=? AND status='approved'", [$sellerId], 0);
$views        = (int) val('SELECT COALESCE(SUM(views),0) FROM products WHERE seller_id=?', [$sellerId], 0);
$avgRating    = (float) val(
    "SELECT COALESCE(ROUND(AVG(r.rating),1),0) FROM reviews r
      JOIN products p ON p.id=r.product_id
     WHERE p.seller_id=? AND r.status='approved'", [$sellerId], 0
);

/* ------------------------------------------------------- six-month chart */

$chart = all(
    "SELECT DATE_FORMAT(o.created_at,'%b') AS label,
            DATE_FORMAT(o.created_at,'%Y-%m') AS ym,
            COALESCE(SUM(oi.subtotal),0) AS total
       FROM order_items oi
       JOIN orders o ON o.id = oi.order_id
      WHERE oi.seller_id=? AND o.status<>'cancelled'
        AND o.created_at >= (NOW() - INTERVAL 6 MONTH)
      GROUP BY ym, label ORDER BY ym",
    [$sellerId]
);
$chartMax = max(1, max(array_map(fn($r) => (float) $r['total'], $chart ?: [['total' => 0]])));

/* ------------------------------------------------------------ recent data */

$recentOrders = all(
    "SELECT o.id, o.order_no, o.created_at, o.status AS order_status, o.buyer_name,
            SUM(oi.subtotal) AS my_total, COUNT(oi.id) AS item_count
       FROM order_items oi
       JOIN orders o ON o.id = oi.order_id
      WHERE oi.seller_id=?
      GROUP BY o.id
      ORDER BY o.id DESC LIMIT 6",
    [$sellerId]
);

$topProducts = all(
    "SELECT p.id, p.name, p.slug, p.sold, p.views, p.stock, p.price, p.sale_price, p.status,
            (SELECT file FROM product_images WHERE product_id=p.id ORDER BY sort,id LIMIT 1) AS image
       FROM products p WHERE p.seller_id=?
      ORDER BY p.sold DESC, p.views DESC LIMIT 5",
    [$sellerId]
);

$lowStockList = all(
    "SELECT id, name, slug, stock FROM products
      WHERE seller_id=? AND status='approved' AND stock <= 3
      ORDER BY stock ASC LIMIT 5",
    [$sellerId]
);

$dashTitle = 'Dashboard';
$dashSub   = $seller['shop_name'];

$limitWhy = null;
if (subs_enabled() && !can_post_product($seller, $why) && subscription_ok($seller)) {
    $limitWhy = $why;             // paid up, but out of listing allowance
}

require __DIR__ . '/../includes/dash-header.php';
?>

<!-- -------------------------------------------------------- subscription -->
<?php if (subs_enabled() && $subState !== 'off'): ?>
  <?php
  $sub   = active_subscription($sellerId);
  $limit = seller_product_limit($seller);
  $used  = seller_product_count($sellerId);
  ?>
  <div class="sub-state sub-state-<?= $subState === 'due' ? 'due' : 'ok' ?>">
    <i class="fa fa-<?= $subState === 'due' ? 'exclamation-triangle' : 'id-card-o' ?>"></i>
    <div style="flex:1 1 auto;min-width:0">
      <h4><?= e($sub['package_name'] ?? 'Your subscription') ?>
        <?php if ($limit > 0): ?>
          <span class="badge badge-<?= $used >= $limit ? 'warn' : 'ok' ?>">
            <?= $used ?> of <?= $limit ?> listings used</span>
        <?php else: ?>
          <span class="badge badge-ok">Unlimited listings</span>
        <?php endif; ?>
      </h4>
      <p>
        Paid up to <strong><?= e(date_nice($seller['subscription_ends_on'])) ?></strong>
        — <?= $subDays === 0 ? 'the last day is today'
             : $subDays . ' day' . ($subDays === 1 ? '' : 's') . ' left' ?>.
        <?php if ($subState === 'due'): ?>
          <strong>Renew now</strong> to keep your listings on the marketplace — a new period
          starts the day after this one ends, so you lose nothing.
        <?php endif; ?>
        <a href="<?= e(url('subscription.php')) ?>"><?= $subState === 'due'
            ? 'Renew now' : 'Manage your subscription' ?></a>.
      </p>
    </div>
  </div>
<?php endif; ?>

<?php if (subs_enabled() && ($limitWhy ?? null)): ?>
  <div class="alert alert-warn">
    <i class="fa fa-exclamation-circle"></i>
    <span><?= e($limitWhy) ?>
      <a href="<?= e(url('pricing.php')) ?>">Compare the packages</a>.</span>
  </div>
<?php endif; ?>

<!-- ---------------------------------------------------------- shop status -->
<?php if ($productCount === 0): ?>
  <div class="alert alert-info">
    <i class="fa fa-lightbulb-o"></i>
    <span><strong>Your shop is live but empty.</strong> Post your first product and it will
      appear on the marketplace as soon as our team approves it — usually within a few hours.
      <a href="<?= e(url('seller/product-form.php')) ?>">Post a product now</a>.</span>
  </div>
<?php endif; ?>

<?php if ($pendingProducts > 0): ?>
  <div class="alert alert-warn">
    <i class="fa fa-clock-o"></i>
    <span><?= $pendingProducts ?> of your
      <?= $pendingProducts === 1 ? 'listing is' : 'listings are' ?> waiting for approval.
      <a href="<?= e(url('seller/products.php?status=pending')) ?>">See which</a>.</span>
  </div>
<?php endif; ?>

<!-- ---------------------------------------------------------------- tiles -->
<div class="tiles">
  <div class="tile">
    <span class="tile-icon"><i class="fa fa-money"></i></span>
    <span>
      <span class="tile-value"><?= e(money($row['gross'])) ?></span>
      <span class="tile-label">Gross sales, all time</span>
      <?php if ($change !== null): ?>
        <span class="tile-note <?= $change < 0 ? 'down' : '' ?>">
          <i class="fa fa-<?= $change < 0 ? 'arrow-down' : 'arrow-up' ?>"></i>
          <?= abs($change) ?>% vs last month
        </span>
      <?php endif; ?>
    </span>
  </div>

  <div class="tile tile-gold">
    <span class="tile-icon"><i class="fa fa-bank"></i></span>
    <span>
      <span class="tile-value"><?= e(money(max(0, $delivered - $paidOut))) ?></span>
      <span class="tile-label">Available to pay out</span>
      <span class="tile-note" style="color:var(--muted)">
        <?= e(money($paidOut)) ?> already paid
      </span>
    </span>
  </div>

  <div class="tile tile-info">
    <span class="tile-icon"><i class="fa fa-shopping-cart"></i></span>
    <span>
      <span class="tile-value"><?= number_format((int) $row['order_count']) ?></span>
      <span class="tile-label">Orders received</span>
      <?php if ($newOrders): ?>
        <span class="tile-note"><?= $newOrders ?> awaiting your action</span>
      <?php endif; ?>
    </span>
  </div>

  <div class="tile tile-dark">
    <span class="tile-icon"><i class="fa fa-cubes"></i></span>
    <span>
      <span class="tile-value"><?= number_format($liveCount) ?></span>
      <span class="tile-label">Live listings</span>
      <span class="tile-note" style="color:var(--muted)">
        <?= number_format($views) ?> views · <?= $avgRating ?: '—' ?>★ average
      </span>
    </span>
  </div>
</div>

<div class="dash-grid dash-grid-wide">

  <!-- --------------------------------------------------------- left column -->
  <div>
    <!-- sales chart -->
    <div class="dash-card">
      <div class="dash-card-head">
        <h3>Sales over the last six months<small>Gross value of orders, cancellations excluded</small></h3>
        <div class="right">
          <span class="badge badge-ok">This month: <?= e(money($thisMonth)) ?></span>
        </div>
      </div>
      <div class="dash-card-body">
        <?php if ($chart): ?>
          <div class="chart">
            <?php foreach ($chart as $c): ?>
              <div class="chart-col">
                <div class="chart-bar"
                     style="height:<?= max(3, round(((float) $c['total'] / $chartMax) * 100)) ?>%">
                  <span><?= e(money($c['total'])) ?></span>
                </div>
                <span class="chart-label"><?= e($c['label']) ?></span>
              </div>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <div class="dash-empty">
            <i class="fa fa-bar-chart"></i>
            <h4>No sales yet</h4>
            <p>Once buyers start ordering, your monthly totals appear here.</p>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- recent orders -->
    <div class="dash-card">
      <div class="dash-card-head">
        <h3>Recent orders</h3>
        <div class="right">
          <a class="btn btn-sm btn-outline" href="<?= e(url('seller/orders.php')) ?>">See all orders</a>
        </div>
      </div>

      <?php if ($recentOrders): ?>
        <div class="dash-card-body flush table-wrap">
          <table class="table">
            <thead>
              <tr><th>Order</th><th>Buyer</th><th>Date</th><th class="num">Your share</th>
                  <th>Status</th><th></th></tr>
            </thead>
            <tbody>
              <?php foreach ($recentOrders as $o): ?>
                <tr>
                  <td><strong><?= e($o['order_no']) ?></strong>
                      <div class="small muted"><?= (int) $o['item_count'] ?>
                        <?= (int) $o['item_count'] === 1 ? 'item' : 'items' ?></div></td>
                  <td><?= e($o['buyer_name']) ?></td>
                  <td><span class="small"><?= e(time_ago($o['created_at'])) ?></span></td>
                  <td class="num"><strong><?= e(money($o['my_total'])) ?></strong></td>
                  <td><?= status_badge($o['order_status']) ?></td>
                  <td>
                    <a class="act" title="Open this order"
                       href="<?= e(url('seller/order-view.php?id=' . (int) $o['id'])) ?>">
                      <i class="fa fa-eye"></i>
                    </a>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php else: ?>
        <div class="dash-empty">
          <i class="fa fa-shopping-cart"></i>
          <h4>No orders yet</h4>
          <p>When a buyer orders from your shop you will see it here, and we will email you.</p>
          <a class="btn btn-sm" href="<?= e(url('seller/product-form.php')) ?>">Post a product</a>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- -------------------------------------------------------- right column -->
  <div>
    <!-- commission -->
    <div class="dash-card">
      <div class="dash-card-head"><h3>Your terms</h3></div>
      <div class="dash-card-body">
        <div class="summary-row"><span>Commission rate</span><span><?= e(number_format($rate, 1)) ?>%</span></div>
        <div class="summary-row"><span>Gross sales</span><span><?= e(money($row['gross'])) ?></span></div>
        <div class="summary-row"><span>Commission charged</span><span>&minus;<?= e(money($row['fees'])) ?></span></div>
        <div class="summary-total">
          <span>Net earned</span>
          <strong style="font-size:1.2rem"><?= e(money((float) $row['gross'] - (float) $row['fees'])) ?></strong>
        </div>
        <a class="btn btn-sm btn-outline btn-block mt-3" href="<?= e(url('seller/payouts.php')) ?>">
          <i class="fa fa-money"></i> Earnings &amp; payouts
        </a>
      </div>
    </div>

    <!-- low stock -->
    <?php if ($lowStockList): ?>
      <div class="dash-card">
        <div class="dash-card-head">
          <h3>Running low<small>Three or fewer left</small></h3>
        </div>
        <div class="dash-card-body">
          <ul class="timeline">
            <?php foreach ($lowStockList as $p): ?>
              <li>
                <i class="fa fa-exclamation" style="color:var(--gold)"></i>
                <div style="flex:1">
                  <strong><?= e(excerpt($p['name'], 36)) ?></strong>
                  <time><?= (int) $p['stock'] ?> left in stock</time>
                </div>
                <a class="act" title="Edit"
                   href="<?= e(url('seller/product-form.php?id=' . (int) $p['id'])) ?>">
                  <i class="fa fa-pencil"></i>
                </a>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      </div>
    <?php endif; ?>

    <!-- top products -->
    <div class="dash-card">
      <div class="dash-card-head">
        <h3>Your best listings</h3>
        <div class="right">
          <a class="small" href="<?= e(url('seller/products.php')) ?>">All products</a>
        </div>
      </div>

      <?php if ($topProducts): ?>
        <div class="dash-card-body">
          <?php foreach ($topProducts as $p): ?>
            <div class="flex items-center gap-2" style="padding:.7rem 0;border-bottom:1px solid var(--line)">
              <img class="thumb" style="width:44px;height:44px"
                   src="<?= e(thumb_url($p['image'])) ?>" alt="">
              <div style="flex:1;min-width:0">
                <strong style="font-size:.88rem;display:block;color:var(--ink)">
                  <?= e(excerpt($p['name'], 32)) ?>
                </strong>
                <span class="small muted">
                  <?= (int) $p['sold'] ?> sold · <?= (int) $p['views'] ?> views
                </span>
              </div>
              <?= status_badge($p['status']) ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <div class="dash-empty" style="padding:30px 18px">
          <i class="fa fa-cube"></i>
          <h4>Nothing listed yet</h4>
          <p>Your products will be ranked here by sales.</p>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../includes/dash-footer.php'; ?>
