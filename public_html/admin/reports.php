<?php
/**
 * Reports: turnover over a chosen period, by category, by seller and by
 * payment method, with a CSV export of the orders behind the figures.
 */

require __DIR__ . '/_nav.php';

/* ------------------------------------------------------------ date window */

$presets = [
    '7'   => 'Last 7 days',
    '30'  => 'Last 30 days',
    '90'  => 'Last 3 months',
    '365' => 'Last 12 months',
    'all' => 'Everything',
];

$range = input('range') ?: '30';
if (!isset($presets[$range])) {
    $range = '30';
}

$from = input('from');
$to   = input('to');
$custom = $from !== '' && $to !== '';

if ($custom) {
    $fromSql = $from . ' 00:00:00';
    $toSql   = $to . ' 23:59:59';
    $label   = date_nice($from) . ' to ' . date_nice($to);
} elseif ($range === 'all') {
    $fromSql = '1970-01-01 00:00:00';
    $toSql   = date('Y-m-d H:i:s');
    $label   = 'all time';
} else {
    $fromSql = date('Y-m-d 00:00:00', strtotime('-' . ((int) $range - 1) . ' days'));
    $toSql   = date('Y-m-d H:i:s');
    $label   = strtolower($presets[$range]);
}

$window = [$fromSql, $toSql];

/* ------------------------------------------------------------- CSV export */

if (input('export') === 'csv') {
    $rows = all(
        "SELECT o.order_no, o.created_at, o.buyer_name, o.buyer_email, o.buyer_phone,
                o.city, o.country, o.payment_method, o.payment_status, o.status,
                o.subtotal, o.shipping, o.total
           FROM orders o
          WHERE o.created_at BETWEEN ? AND ?
          ORDER BY o.id DESC", $window
    );

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="ciga-orders-' . date('Y-m-d') . '.csv"');
    header('X-Content-Type-Options: nosniff');

    $out = fopen('php://output', 'w');
    fprintf($out, "\xEF\xBB\xBF");                       // BOM, so Excel reads accents
    fputcsv($out, ['Order number', 'Date', 'Buyer', 'Email', 'Phone', 'Town', 'Country',
                   'Payment method', 'Payment status', 'Order status',
                   'Subtotal', 'Delivery', 'Total']);
    foreach ($rows as $r) {
        fputcsv($out, array_values($r));
    }
    fclose($out);
    exit;
}

/* ------------------------------------------------------------------ totals */

$head = one(
    "SELECT COUNT(*) AS orders,
            COALESCE(SUM(total),0)    AS revenue,
            COALESCE(SUM(shipping),0) AS delivery,
            COALESCE(AVG(total),0)    AS average
       FROM orders
      WHERE created_at BETWEEN ? AND ? AND status<>'cancelled'", $window
) ?: ['orders' => 0, 'revenue' => 0, 'delivery' => 0, 'average' => 0];

$commission = (float) val(
    "SELECT COALESCE(SUM(oi.commission),0) FROM order_items oi
      JOIN orders o ON o.id=oi.order_id
     WHERE o.created_at BETWEEN ? AND ? AND o.status<>'cancelled'", $window, 0
);

$cancelled = (int) val(
    "SELECT COUNT(*) FROM orders
      WHERE created_at BETWEEN ? AND ? AND status='cancelled'", $window, 0
);

$newUsers = (int) val('SELECT COUNT(*) FROM users WHERE created_at BETWEEN ? AND ?', $window, 0);
$newShops = (int) val('SELECT COUNT(*) FROM sellers WHERE created_at BETWEEN ? AND ?', $window, 0);
$newItems = (int) val('SELECT COUNT(*) FROM products WHERE created_at BETWEEN ? AND ?', $window, 0);

/* ------------------------------------------------------------ daily chart */

$daily = all(
    "SELECT DATE(created_at) AS d, COALESCE(SUM(total),0) AS total, COUNT(*) AS n
       FROM orders
      WHERE created_at BETWEEN ? AND ? AND status<>'cancelled'
      GROUP BY d ORDER BY d", $window
);
// Show the last 30 points at most, so the bars stay readable.
$daily    = array_slice($daily, -30);
$dailyMax = max(1, max(array_map(fn($r) => (float) $r['total'], $daily ?: [['total' => 0]])));

/* ------------------------------------------------------------- breakdowns */

$byCategory = all(
    "SELECT COALESCE(c.name,'Uncategorised') AS label,
            COUNT(oi.id) AS item_count,
            COALESCE(SUM(oi.subtotal),0) AS total
       FROM order_items oi
       JOIN orders o     ON o.id = oi.order_id
       LEFT JOIN products p   ON p.id = oi.product_id
       LEFT JOIN categories c ON c.id = p.category_id
      WHERE o.created_at BETWEEN ? AND ? AND o.status<>'cancelled'
      GROUP BY label ORDER BY total DESC LIMIT 12", $window
);

$bySeller = all(
    "SELECT COALESCE(s.shop_name,'Unassigned') AS label, s.id AS seller_id,
            COUNT(DISTINCT oi.order_id) AS orders,
            COALESCE(SUM(oi.subtotal),0) AS total,
            COALESCE(SUM(oi.commission),0) AS fees
       FROM order_items oi
       JOIN orders o      ON o.id = oi.order_id
       LEFT JOIN sellers s ON s.id = oi.seller_id
      WHERE o.created_at BETWEEN ? AND ? AND o.status<>'cancelled'
      GROUP BY label, s.id ORDER BY total DESC LIMIT 15", $window
);

$byPayment = all(
    "SELECT payment_method AS label, COUNT(*) AS n, COALESCE(SUM(total),0) AS total
       FROM orders
      WHERE created_at BETWEEN ? AND ? AND status<>'cancelled'
      GROUP BY payment_method ORDER BY total DESC", $window
);

$byStatus = all(
    "SELECT status AS label, COUNT(*) AS n, COALESCE(SUM(total),0) AS total
       FROM orders WHERE created_at BETWEEN ? AND ?
      GROUP BY status ORDER BY n DESC", $window
);

$topProducts = all(
    "SELECT oi.name AS label, p.slug,
            SUM(oi.qty) AS units,
            COALESCE(SUM(oi.subtotal),0) AS total
       FROM order_items oi
       JOIN orders o ON o.id = oi.order_id
       LEFT JOIN products p ON p.id = oi.product_id
      WHERE o.created_at BETWEEN ? AND ? AND o.status<>'cancelled'
      GROUP BY oi.name, p.slug ORDER BY total DESC LIMIT 12", $window
);

$catMax  = max(1, max(array_map(fn($r) => (float) $r['total'], $byCategory ?: [['total' => 0]])));
$sellMax = max(1, max(array_map(fn($r) => (float) $r['total'], $bySeller   ?: [['total' => 0]])));

$dashTitle   = 'Reports';
$dashSub     = 'Figures for ' . $label;
$dashActions = '<a class="btn btn-sm btn-outline" href="'
             . e(url('admin/reports.php?' . http_build_query(array_merge($_GET, ['export' => 'csv']))))
             . '"><i class="fa fa-download"></i> Export orders (CSV)</a>';

require __DIR__ . '/../includes/dash-header.php';
?>

<form class="dash-filters" method="get">
  <div class="field">
    <label for="range">Period</label>
    <select id="range" name="range">
      <?php foreach ($presets as $k => $lbl): ?>
        <option value="<?= e($k) ?>" <?= !$custom && $range === $k ? 'selected' : '' ?>>
          <?= e($lbl) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="field">
    <label for="from">Or from</label>
    <input id="from" name="from" type="date" value="<?= e($from) ?>">
  </div>
  <div class="field">
    <label for="to">to</label>
    <input id="to" name="to" type="date" value="<?= e($to) ?>">
  </div>
  <div class="actions">
    <button class="btn btn-sm" type="submit"><i class="fa fa-refresh"></i> Show</button>
    <a class="btn btn-sm btn-outline" href="<?= e(url('admin/reports.php')) ?>">Reset</a>
  </div>
</form>

<div class="tiles">
  <div class="tile">
    <span class="tile-icon"><i class="fa fa-line-chart"></i></span>
    <span>
      <span class="tile-value"><?= e(money($head['revenue'])) ?></span>
      <span class="tile-label">Turnover</span>
    </span>
  </div>
  <div class="tile tile-gold">
    <span class="tile-icon"><i class="fa fa-percent"></i></span>
    <span>
      <span class="tile-value"><?= e(money($commission)) ?></span>
      <span class="tile-label">Our commission</span>
    </span>
  </div>
  <div class="tile tile-info">
    <span class="tile-icon"><i class="fa fa-shopping-cart"></i></span>
    <span>
      <span class="tile-value"><?= number_format((int) $head['orders']) ?></span>
      <span class="tile-label">Orders</span>
      <?php if ($cancelled): ?>
        <span class="tile-note down"><?= $cancelled ?> cancelled</span>
      <?php endif; ?>
    </span>
  </div>
  <div class="tile tile-dark">
    <span class="tile-icon"><i class="fa fa-calculator"></i></span>
    <span>
      <span class="tile-value"><?= e(money($head['average'])) ?></span>
      <span class="tile-label">Average order</span>
    </span>
  </div>
  <div class="tile">
    <span class="tile-icon"><i class="fa fa-users"></i></span>
    <span>
      <span class="tile-value"><?= number_format($newUsers) ?></span>
      <span class="tile-label">New registrations</span>
      <span class="tile-note" style="color:var(--muted)">
        <?= $newShops ?> shops · <?= $newItems ?> listings
      </span>
    </span>
  </div>
</div>

<!-- --------------------------------------------------------- daily chart -->
<div class="dash-card">
  <div class="dash-card-head">
    <h3>Turnover by day<small><?= count($daily) ?> day(s) shown, most recent on the right</small></h3>
  </div>
  <div class="dash-card-body">
    <?php if ($daily): ?>
      <div class="chart">
        <?php foreach ($daily as $d): ?>
          <div class="chart-col" title="<?= e(date_nice($d['d'])) ?> — <?= e(money($d['total'])) ?>">
            <div class="chart-bar"
                 style="height:<?= max(3, round(((float) $d['total'] / $dailyMax) * 100)) ?>%">
              <span><?= (int) $d['n'] ?></span>
            </div>
            <span class="chart-label"><?= e(date('j M', strtotime($d['d']))) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
      <p class="small muted mt-2" style="margin-bottom:0">
        The number above each bar is how many orders were placed that day.
      </p>
    <?php else: ?>
      <div class="dash-empty">
        <i class="fa fa-bar-chart"></i>
        <h4>No orders in this period</h4>
        <p>Choose a longer period, or come back once the marketplace has its first sales.</p>
      </div>
    <?php endif; ?>
  </div>
</div>

<div class="dash-grid dash-grid-2">

  <!-- ---------------------------------------------------- by category -->
  <div class="dash-card">
    <div class="dash-card-head"><h3>Sales by category</h3></div>
    <div class="dash-card-body">
      <?php if ($byCategory): ?>
        <?php foreach ($byCategory as $c): ?>
          <div class="mb-2">
            <div class="flex between items-center" style="margin-bottom:5px">
              <span style="font-size:.88rem;color:var(--ink)"><?= e($c['label']) ?></span>
              <span class="small"><strong><?= e(money($c['total'])) ?></strong>
                <span class="muted">· <?= (int) $c['item_count'] ?> lines</span></span>
            </div>
            <span class="meter">
              <span style="width:<?= max(2, round(((float) $c['total'] / $catMax) * 100)) ?>%"></span>
            </span>
          </div>
        <?php endforeach; ?>
      <?php else: ?>
        <p class="muted small" style="margin:0">Nothing sold in this period.</p>
      <?php endif; ?>
    </div>
  </div>

  <!-- ------------------------------------------------------ by seller -->
  <div class="dash-card">
    <div class="dash-card-head"><h3>Sales by seller</h3></div>
    <div class="dash-card-body">
      <?php if ($bySeller): ?>
        <?php foreach ($bySeller as $s): ?>
          <div class="mb-2">
            <div class="flex between items-center" style="margin-bottom:5px">
              <span style="font-size:.88rem;color:var(--ink)">
                <?php if ($s['seller_id']): ?>
                  <a href="<?= e(url('admin/sellers.php?id=' . (int) $s['seller_id'])) ?>">
                    <?= e($s['label']) ?></a>
                <?php else: ?>
                  <?= e($s['label']) ?>
                <?php endif; ?>
              </span>
              <span class="small"><strong><?= e(money($s['total'])) ?></strong>
                <span class="muted">· <?= (int) $s['orders'] ?> orders</span></span>
            </div>
            <span class="meter gold">
              <span style="width:<?= max(2, round(((float) $s['total'] / $sellMax) * 100)) ?>%"></span>
            </span>
          </div>
        <?php endforeach; ?>
      <?php else: ?>
        <p class="muted small" style="margin:0">No seller made a sale in this period.</p>
      <?php endif; ?>
    </div>
  </div>

  <!-- ----------------------------------------------------- by payment -->
  <div class="dash-card">
    <div class="dash-card-head"><h3>How buyers paid</h3></div>
    <div class="dash-card-body flush table-wrap">
      <?php if ($byPayment): ?>
        <table class="table">
          <thead><tr><th>Method</th><th class="num">Orders</th><th class="num">Value</th></tr></thead>
          <tbody>
            <?php foreach ($byPayment as $p): ?>
              <tr>
                <td><?= e(ucwords(str_replace('_', ' ', $p['label']))) ?></td>
                <td class="num"><?= (int) $p['n'] ?></td>
                <td class="num"><strong><?= e(money($p['total'])) ?></strong></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php else: ?>
        <p class="muted small" style="padding:20px;margin:0">No payments in this period.</p>
      <?php endif; ?>
    </div>
  </div>

  <!-- ------------------------------------------------------ by status -->
  <div class="dash-card">
    <div class="dash-card-head"><h3>Where orders stand</h3></div>
    <div class="dash-card-body flush table-wrap">
      <?php if ($byStatus): ?>
        <table class="table">
          <thead><tr><th>Status</th><th class="num">Orders</th><th class="num">Value</th></tr></thead>
          <tbody>
            <?php foreach ($byStatus as $s): ?>
              <tr>
                <td><?= status_badge($s['label']) ?></td>
                <td class="num"><?= (int) $s['n'] ?></td>
                <td class="num"><?= e(money($s['total'])) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php else: ?>
        <p class="muted small" style="padding:20px;margin:0">No orders in this period.</p>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- -------------------------------------------------------- top products -->
<div class="dash-card">
  <div class="dash-card-head">
    <h3>Best-selling products<small>By value, over <?= e($label) ?></small></h3>
  </div>

  <?php if ($topProducts): ?>
    <div class="dash-card-body flush table-wrap">
      <table class="table">
        <thead>
          <tr><th style="width:52px">#</th><th>Product</th><th class="num">Units</th>
              <th class="num">Value</th></tr>
        </thead>
        <tbody>
          <?php foreach ($topProducts as $i => $p): ?>
            <tr>
              <td class="num muted"><?= $i + 1 ?></td>
              <td>
                <?php if ($p['slug']): ?>
                  <a href="<?= e(url('product.php?slug=' . urlencode($p['slug']))) ?>"
                     target="_blank" rel="noopener" style="color:var(--ink);font-weight:600">
                    <?= e($p['label']) ?></a>
                <?php else: ?>
                  <strong><?= e($p['label']) ?></strong>
                  <span class="small muted">(no longer listed)</span>
                <?php endif; ?>
              </td>
              <td class="num"><?= number_format((int) $p['units']) ?></td>
              <td class="num"><strong><?= e(money($p['total'])) ?></strong></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="dash-card-foot">
      <span class="small muted">
        <i class="fa fa-download"></i>
        Use <strong>Export orders (CSV)</strong> at the top of this page to open the underlying
        orders in Excel.
      </span>
    </div>
  <?php else: ?>
    <div class="dash-empty">
      <i class="fa fa-trophy"></i>
      <h4>Nothing sold in this period</h4>
      <p>Pick a longer period to see what has been selling.</p>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/dash-footer.php'; ?>
