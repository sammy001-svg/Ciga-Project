<?php
/**
 * Admin dashboard: the numbers that matter, what is waiting for a decision,
 * and recent activity.
 */

require __DIR__ . '/_nav.php';

/* ------------------------------------------------------------------ totals */

$revenue = (float) val("SELECT COALESCE(SUM(total),0) FROM orders WHERE status<>'cancelled'", [], 0);
$fees    = (float) val("SELECT COALESCE(SUM(oi.commission),0) FROM order_items oi
                         JOIN orders o ON o.id=oi.order_id WHERE o.status<>'cancelled'", [], 0);

$orderCount   = (int) val("SELECT COUNT(*) FROM orders WHERE status<>'cancelled'", [], 0);
$sellerCount  = (int) val("SELECT COUNT(*) FROM sellers WHERE status='approved'", [], 0);
$productCount = (int) val("SELECT COUNT(*) FROM products WHERE status='approved'", [], 0);
$userCount    = (int) val('SELECT COUNT(*) FROM users', [], 0);

$monthRevenue = (float) val(
    "SELECT COALESCE(SUM(total),0) FROM orders
      WHERE status<>'cancelled' AND created_at >= DATE_FORMAT(NOW(),'%Y-%m-01')", [], 0
);
$lastRevenue = (float) val(
    "SELECT COALESCE(SUM(total),0) FROM orders
      WHERE status<>'cancelled'
        AND created_at >= DATE_FORMAT(NOW() - INTERVAL 1 MONTH,'%Y-%m-01')
        AND created_at <  DATE_FORMAT(NOW(),'%Y-%m-01')", [], 0
);
$change = $lastRevenue > 0 ? round((($monthRevenue - $lastRevenue) / $lastRevenue) * 100) : null;

$avgOrder = $orderCount > 0 ? $revenue / $orderCount : 0;

/* --------------------------------------------------------- 6-month chart */

$chart = all(
    "SELECT DATE_FORMAT(created_at,'%b') AS label,
            DATE_FORMAT(created_at,'%Y-%m') AS ym,
            COALESCE(SUM(total),0) AS total,
            COUNT(*) AS n
       FROM orders
      WHERE status<>'cancelled' AND created_at >= (NOW() - INTERVAL 6 MONTH)
      GROUP BY ym, label ORDER BY ym"
);
$chartMax = max(1, max(array_map(fn($r) => (float) $r['total'], $chart ?: [['total' => 0]])));

/* ------------------------------------------------------------ queues etc. */

$recentOrders = all(
    "SELECT o.*, COUNT(oi.id) AS item_count
       FROM orders o LEFT JOIN order_items oi ON oi.order_id=o.id
      GROUP BY o.id ORDER BY o.id DESC LIMIT 7"
);

$awaitingProducts = all(
    "SELECT p.id, p.name, p.price, p.created_at, s.shop_name,
            (SELECT file FROM product_images WHERE product_id=p.id ORDER BY sort,id LIMIT 1) AS image
       FROM products p LEFT JOIN sellers s ON s.id=p.seller_id
      WHERE p.status='pending' ORDER BY p.id ASC LIMIT 5"
);

$awaitingSellers = all(
    "SELECT s.id, s.shop_name, s.city, s.sector, s.created_at, u.name, u.email
       FROM sellers s JOIN users u ON u.id=s.user_id
      WHERE s.status='pending' ORDER BY s.id ASC LIMIT 5"
);

$topSellers = all(
    "SELECT s.id, s.shop_name, s.city,
            COALESCE(SUM(oi.subtotal),0) AS gross,
            COUNT(DISTINCT oi.order_id)  AS orders
       FROM sellers s
       LEFT JOIN order_items oi ON oi.seller_id = s.id
       LEFT JOIN orders o ON o.id = oi.order_id AND o.status<>'cancelled'
      WHERE s.status='approved'
      GROUP BY s.id ORDER BY gross DESC LIMIT 5"
);

$activity = all(
    "SELECT a.*, u.name AS user_name FROM activity_log a
       LEFT JOIN users u ON u.id=a.user_id
      ORDER BY a.id DESC LIMIT 8"
);

$actionIcons = [
    'login'          => 'fa-sign-in',   'logout'        => 'fa-sign-out',
    'product_create' => 'fa-plus',      'product_update'=> 'fa-pencil',
    'product_delete' => 'fa-trash-o',   'seller_apply'  => 'fa-shopping-bag',
    'seller_approve' => 'fa-check',     'seller_reject' => 'fa-ban',
    'seller_delete'  => 'fa-trash-o',   'user_delete'   => 'fa-trash-o',
    'product_approve'=> 'fa-check',     'product_reject'=> 'fa-ban',
    'shop_update'    => 'fa-pencil',    'password_change'=> 'fa-key',
    'password_reset' => 'fa-key',       'settings_save' => 'fa-cog',
];

$dashTitle = 'Dashboard';
$dashSub   = 'The whole marketplace at a glance';

require __DIR__ . '/../includes/dash-header.php';
?>

<!-- ------------------------------------------------------------- to do -->
<?php
$todo = [];
if ($pendingSellers)  $todo[] = [$pendingSellers,  'seller application',  'sellers.php?status=pending'];
if ($pendingProducts) $todo[] = [$pendingProducts, 'product listing',     'products.php?status=pending'];
if ($newOrders)       $todo[] = [$newOrders,       'new order',           'orders.php?status=pending'];
if ($pendingReviews)  $todo[] = [$pendingReviews,  'review',              'reviews.php?status=pending'];
if ($newInquiries)    $todo[] = [$newInquiries,    'enquiry',             'inquiries.php?status=new'];
if ($duePayouts)      $todo[] = [$duePayouts,      'payout',              'payouts.php?status=pending'];
?>
<?php if (!subs_ready()): ?>
  <!--
    The first page an administrator lands on, so this is where the one
    outstanding job after an upload belongs. Until it is done the marketplace
    is trading as it did before subscriptions existed, which is safe but is
    not what was intended.
  -->
  <div class="alert alert-warn">
    <i class="fa fa-wrench"></i>
    <span>
      <strong>The database needs upgrading.</strong>
      The subscription tables are not there yet, so nobody is being charged and no
      shop is locked out — the marketplace is trading normally. One button finishes
      it, and every shop already approved gets a complimentary period so nothing
      disappears.
      <form method="post" action="<?= e(url('admin/settings.php')) ?>"
            style="display:inline-block;margin-left:.5rem">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="subs">
        <button class="btn btn-sm">Upgrade the database now</button>
      </form>
    </span>
  </div>
<?php endif; ?>

<?php if ($todo): ?>
  <div class="alert alert-warn">
    <i class="fa fa-bell-o"></i>
    <span>
      <strong>Waiting for you:</strong>
      <?php $parts = [];
      foreach ($todo as [$n, $label, $href]) {
          $parts[] = '<a href="' . e(url('admin/' . $href)) . '"><strong>' . $n . '</strong> '
                   . e($label) . ($n === 1 ? '' : 's') . '</a>';
      }
      echo implode(' &nbsp;·&nbsp; ', $parts); ?>
    </span>
  </div>
<?php endif; ?>

<!-- ------------------------------------------------------------- tiles -->
<div class="tiles">
  <div class="tile">
    <span class="tile-icon"><i class="fa fa-line-chart"></i></span>
    <span>
      <span class="tile-value"><?= e(money($revenue)) ?></span>
      <span class="tile-label">Marketplace turnover</span>
      <?php if ($change !== null): ?>
        <span class="tile-note <?= $change < 0 ? 'down' : '' ?>">
          <i class="fa fa-<?= $change < 0 ? 'arrow-down' : 'arrow-up' ?>"></i>
          <?= abs($change) ?>% this month
        </span>
      <?php endif; ?>
    </span>
  </div>

  <div class="tile tile-gold">
    <span class="tile-icon"><i class="fa fa-percent"></i></span>
    <span>
      <span class="tile-value"><?= e(money($fees)) ?></span>
      <span class="tile-label">Commission earned</span>
      <span class="tile-note" style="color:var(--muted)">
        at <?= e(setting('commission_rate', (string) DEFAULT_COMMISSION)) ?>% of each sale
      </span>
    </span>
  </div>

  <div class="tile tile-info">
    <span class="tile-icon"><i class="fa fa-shopping-cart"></i></span>
    <span>
      <span class="tile-value"><?= number_format($orderCount) ?></span>
      <span class="tile-label">Orders placed</span>
      <span class="tile-note" style="color:var(--muted)">
        <?= e(money($avgOrder)) ?> average
      </span>
    </span>
  </div>

  <div class="tile tile-dark">
    <span class="tile-icon"><i class="fa fa-shopping-bag"></i></span>
    <span>
      <span class="tile-value"><?= number_format($sellerCount) ?></span>
      <span class="tile-label">Approved sellers</span>
      <span class="tile-note" style="color:var(--muted)">
        <?= number_format($productCount) ?> live products
      </span>
    </span>
  </div>

  <div class="tile">
    <span class="tile-icon"><i class="fa fa-users"></i></span>
    <span>
      <span class="tile-value"><?= number_format($userCount) ?></span>
      <span class="tile-label">Registered users</span>
    </span>
  </div>
</div>

<div class="dash-grid dash-grid-wide">
  <div>
    <!-- turnover chart -->
    <div class="dash-card">
      <div class="dash-card-head">
        <h3>Turnover, last six months<small>Cancelled orders excluded</small></h3>
        <div class="right">
          <span class="badge badge-ok">This month: <?= e(money($monthRevenue)) ?></span>
          <a class="btn btn-sm btn-outline" href="<?= e(url('admin/reports.php')) ?>">Full reports</a>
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
                <span class="chart-label"><?= e($c['label']) ?>
                  <span class="muted">(<?= (int) $c['n'] ?>)</span></span>
              </div>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <div class="dash-empty">
            <i class="fa fa-bar-chart"></i>
            <h4>No orders yet</h4>
            <p>Turnover appears here as soon as buyers start ordering.</p>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- recent orders -->
    <div class="dash-card">
      <div class="dash-card-head">
        <h3>Latest orders</h3>
        <div class="right">
          <a class="btn btn-sm btn-outline" href="<?= e(url('admin/orders.php')) ?>">All orders</a>
        </div>
      </div>

      <?php if ($recentOrders): ?>
        <div class="dash-card-body flush table-wrap">
          <table class="table">
            <thead>
              <tr><th>Order</th><th>Buyer</th><th>Placed</th><th class="num">Total</th>
                  <th>Payment</th><th>Status</th><th></th></tr>
            </thead>
            <tbody>
              <?php foreach ($recentOrders as $o): ?>
                <tr>
                  <td><strong><?= e($o['order_no']) ?></strong>
                    <div class="small muted"><?= (int) $o['item_count'] ?>
                      <?= (int) $o['item_count'] === 1 ? 'item' : 'items' ?></div></td>
                  <td><?= e($o['buyer_name']) ?>
                    <div class="small muted"><?= e($o['city'] ?: '—') ?></div></td>
                  <td><span class="small"><?= e(time_ago($o['created_at'])) ?></span></td>
                  <td class="num"><strong><?= e(money($o['total'])) ?></strong></td>
                  <td><?= status_badge($o['payment_status']) ?></td>
                  <td><?= status_badge($o['status']) ?></td>
                  <td>
                    <a class="act" title="Open"
                       href="<?= e(url('admin/order-view.php?id=' . (int) $o['id'])) ?>">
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
          <p>Orders from the marketplace will be listed here.</p>
        </div>
      <?php endif; ?>
    </div>

    <!-- top sellers -->
    <?php if ($topSellers && (float) $topSellers[0]['gross'] > 0): ?>
      <div class="dash-card">
        <div class="dash-card-head">
          <h3>Best-performing sellers</h3>
          <div class="right">
            <a class="btn btn-sm btn-outline" href="<?= e(url('admin/sellers.php')) ?>">All sellers</a>
          </div>
        </div>
        <div class="dash-card-body flush table-wrap">
          <table class="table">
            <thead>
              <tr><th>Shop</th><th class="num">Orders</th><th class="num">Gross sales</th><th></th></tr>
            </thead>
            <tbody>
              <?php foreach ($topSellers as $s): ?>
                <tr>
                  <td><strong><?= e($s['shop_name']) ?></strong>
                    <div class="small muted"><?= e($s['city'] ?: '—') ?></div></td>
                  <td class="num"><?= (int) $s['orders'] ?></td>
                  <td class="num"><strong><?= e(money($s['gross'])) ?></strong></td>
                  <td>
                    <a class="act" title="Open"
                       href="<?= e(url('admin/sellers.php?id=' . (int) $s['id'])) ?>">
                      <i class="fa fa-eye"></i>
                    </a>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif; ?>
  </div>

  <!-- ------------------------------------------------------- right column -->
  <div>
    <!-- sellers awaiting approval -->
    <div class="dash-card">
      <div class="dash-card-head">
        <h3>Seller applications<small>Waiting for a decision</small></h3>
      </div>
      <?php if ($awaitingSellers): ?>
        <div class="dash-card-body">
          <?php foreach ($awaitingSellers as $s): ?>
            <div style="padding:.75rem 0;border-bottom:1px solid var(--line)">
              <strong style="color:var(--ink);font-family:var(--head);font-size:.92rem">
                <?= e($s['shop_name']) ?>
              </strong>
              <div class="small muted">
                <?= e($s['name']) ?> · <?= e($s['city'] ?: '—') ?>
                <?php if ($s['sector']): ?> · <?= e($s['sector']) ?><?php endif; ?>
              </div>
              <div class="small muted"><?= e(time_ago($s['created_at'])) ?></div>
              <a class="btn btn-sm btn-outline mt-1"
                 href="<?= e(url('admin/sellers.php?id=' . (int) $s['id'])) ?>">Review</a>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="dash-card-foot">
          <a class="btn btn-sm btn-block" href="<?= e(url('admin/sellers.php?status=pending')) ?>">
            See all <?= $pendingSellers ?> application<?= $pendingSellers === 1 ? '' : 's' ?>
          </a>
        </div>
      <?php else: ?>
        <div class="dash-empty" style="padding:34px 18px">
          <i class="fa fa-check-circle"></i>
          <h4>Nothing waiting</h4>
          <p>Every seller application has been dealt with.</p>
        </div>
      <?php endif; ?>
    </div>

    <!-- products awaiting approval -->
    <div class="dash-card">
      <div class="dash-card-head">
        <h3>Listings to review</h3>
      </div>
      <?php if ($awaitingProducts): ?>
        <div class="dash-card-body">
          <?php foreach ($awaitingProducts as $p): ?>
            <div class="flex items-center gap-2" style="padding:.7rem 0;border-bottom:1px solid var(--line)">
              <img class="thumb" style="width:44px;height:44px"
                   src="<?= e(thumb_url($p['image'])) ?>" alt="">
              <div style="flex:1;min-width:0">
                <strong style="font-size:.88rem;display:block;color:var(--ink)">
                  <?= e(excerpt($p['name'], 30)) ?>
                </strong>
                <span class="small muted">
                  <?= e($p['shop_name'] ?: SITE_SHORT . ' (CIGA)') ?> · <?= e(money($p['price'])) ?>
                </span>
              </div>
              <a class="act" title="Review"
                 href="<?= e(url('admin/products.php?id=' . (int) $p['id'])) ?>">
                <i class="fa fa-eye"></i>
              </a>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="dash-card-foot">
          <a class="btn btn-sm btn-block" href="<?= e(url('admin/products.php?status=pending')) ?>">
            See all <?= $pendingProducts ?> listing<?= $pendingProducts === 1 ? '' : 's' ?>
          </a>
        </div>
      <?php else: ?>
        <div class="dash-empty" style="padding:34px 18px">
          <i class="fa fa-check-circle"></i>
          <h4>Nothing waiting</h4>
          <p>No listings need approval right now.</p>
        </div>
      <?php endif; ?>
    </div>

    <!-- activity -->
    <div class="dash-card">
      <div class="dash-card-head"><h3>Recent activity</h3></div>
      <div class="dash-card-body">
        <?php if ($activity): ?>
          <ul class="timeline">
            <?php foreach ($activity as $a): ?>
              <li>
                <i class="fa <?= e($actionIcons[$a['action']] ?? 'fa-circle-o') ?>"></i>
                <div style="flex:1;min-width:0">
                  <strong><?= e($a['user_name'] ?: 'System') ?></strong>
                  <span style="font-size:.86rem"> — <?= e(excerpt($a['detail'] ?: $a['action'], 70)) ?></span>
                  <time><?= e(time_ago($a['created_at'])) ?></time>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php else: ?>
          <p class="muted small" style="margin:0">Nothing recorded yet.</p>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../includes/dash-footer.php'; ?>
