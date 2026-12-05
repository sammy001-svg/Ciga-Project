<?php
/**
 * Earnings and payouts for the signed-in seller.
 */

require __DIR__ . '/_nav.php';

$rate = (float) ($seller['commission_rate'] ?: setting('commission_rate', (string) DEFAULT_COMMISSION));

/* -------------------------------------------------------------- aggregates */

$gross = (float) val(
    "SELECT COALESCE(SUM(oi.subtotal),0) FROM order_items oi
      JOIN orders o ON o.id=oi.order_id
     WHERE oi.seller_id=? AND o.status<>'cancelled'", [$sellerId], 0
);
$fees = (float) val(
    "SELECT COALESCE(SUM(oi.commission),0) FROM order_items oi
      JOIN orders o ON o.id=oi.order_id
     WHERE oi.seller_id=? AND o.status<>'cancelled'", [$sellerId], 0
);

// Only delivered lines are available to pay out.
$earned = (float) val(
    "SELECT COALESCE(SUM(oi.subtotal - oi.commission),0) FROM order_items oi
     WHERE oi.seller_id=? AND oi.status='delivered'", [$sellerId], 0
);
$inTransit = (float) val(
    "SELECT COALESCE(SUM(oi.subtotal - oi.commission),0) FROM order_items oi
     WHERE oi.seller_id=? AND oi.status IN ('accepted','shipped')", [$sellerId], 0
);

$paid    = (float) val("SELECT COALESCE(SUM(amount),0) FROM payouts
                         WHERE seller_id=? AND status='paid'", [$sellerId], 0);
$pending = (float) val("SELECT COALESCE(SUM(amount),0) FROM payouts
                         WHERE seller_id=? AND status='pending'", [$sellerId], 0);

$available = max(0, $earned - $paid - $pending);

$payouts = all('SELECT * FROM payouts WHERE seller_id=? ORDER BY id DESC LIMIT 40', [$sellerId]);

/* ------------------------------------------------------------ month table */

$months = all(
    "SELECT DATE_FORMAT(o.created_at,'%M %Y') AS label,
            DATE_FORMAT(o.created_at,'%Y-%m') AS ym,
            COUNT(DISTINCT o.id)              AS orders,
            COALESCE(SUM(oi.subtotal),0)      AS gross,
            COALESCE(SUM(oi.commission),0)    AS fees
       FROM order_items oi
       JOIN orders o ON o.id=oi.order_id
      WHERE oi.seller_id=? AND o.status<>'cancelled'
      GROUP BY ym, label ORDER BY ym DESC LIMIT 12",
    [$sellerId]
);

$dashTitle = 'Earnings & payouts';
$dashSub   = $seller['shop_name'];

require __DIR__ . '/../includes/dash-header.php';
?>

<div class="tiles">
  <div class="tile">
    <span class="tile-icon"><i class="fa fa-line-chart"></i></span>
    <span>
      <span class="tile-value"><?= e(money($gross)) ?></span>
      <span class="tile-label">Gross sales, all time</span>
    </span>
  </div>
  <div class="tile tile-dark">
    <span class="tile-icon"><i class="fa fa-percent"></i></span>
    <span>
      <span class="tile-value">&minus;<?= e(money($fees)) ?></span>
      <span class="tile-label">Commission at <?= e(number_format($rate, 1)) ?>%</span>
    </span>
  </div>
  <div class="tile tile-gold">
    <span class="tile-icon"><i class="fa fa-wallet fa-money"></i></span>
    <span>
      <span class="tile-value"><?= e(money($available)) ?></span>
      <span class="tile-label">Available to pay out</span>
      <span class="tile-note" style="color:var(--muted)">
        <?= e(money($inTransit)) ?> still in transit
      </span>
    </span>
  </div>
  <div class="tile tile-info">
    <span class="tile-icon"><i class="fa fa-check-circle"></i></span>
    <span>
      <span class="tile-value"><?= e(money($paid)) ?></span>
      <span class="tile-label">Paid to you so far</span>
      <?php if ($pending > 0): ?>
        <span class="tile-note"><?= e(money($pending)) ?> being processed</span>
      <?php endif; ?>
    </span>
  </div>
</div>

<div class="dash-grid dash-grid-wide">
  <div>
    <!-- ---------------------------------------------------- month by month -->
    <div class="dash-card">
      <div class="dash-card-head">
        <h3>Month by month<small>Cancelled orders are left out</small></h3>
      </div>

      <?php if ($months): ?>
        <div class="dash-card-body flush table-wrap">
          <table class="table">
            <thead>
              <tr><th>Month</th><th class="num">Orders</th><th class="num">Gross</th>
                  <th class="num">Commission</th><th class="num">Net to you</th></tr>
            </thead>
            <tbody>
              <?php foreach ($months as $m): ?>
                <tr>
                  <td><strong><?= e($m['label']) ?></strong></td>
                  <td class="num"><?= (int) $m['orders'] ?></td>
                  <td class="num"><?= e(money($m['gross'])) ?></td>
                  <td class="num"><span class="muted">&minus;<?= e(money($m['fees'])) ?></span></td>
                  <td class="num">
                    <strong style="color:var(--green)">
                      <?= e(money((float) $m['gross'] - (float) $m['fees'])) ?>
                    </strong>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php else: ?>
        <div class="dash-empty">
          <i class="fa fa-line-chart"></i>
          <h4>No sales recorded yet</h4>
          <p>Your monthly earnings will be broken down here once you start selling.</p>
        </div>
      <?php endif; ?>
    </div>

    <!-- ------------------------------------------------------ payout history -->
    <div class="dash-card">
      <div class="dash-card-head"><h3>Payout history</h3></div>

      <?php if ($payouts): ?>
        <div class="dash-card-body flush table-wrap">
          <table class="table">
            <thead>
              <tr><th>Date</th><th class="num">Amount</th><th>Method</th>
                  <th>Reference</th><th>Status</th></tr>
            </thead>
            <tbody>
              <?php foreach ($payouts as $p): ?>
                <tr>
                  <td><?= e(date_nice($p['paid_at'] ?: $p['created_at'])) ?></td>
                  <td class="num"><strong><?= e(money($p['amount'])) ?></strong></td>
                  <td><?= e(ucwords(str_replace('_', ' ', (string) $p['method'])) ?: '—') ?></td>
                  <td><span class="small"><?= e($p['reference'] ?: '—') ?></span>
                    <?php if ($p['note']): ?>
                      <div class="small muted"><?= e($p['note']) ?></div>
                    <?php endif; ?>
                  </td>
                  <td><?= status_badge($p['status']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php else: ?>
        <div class="dash-empty">
          <i class="fa fa-money"></i>
          <h4>No payouts yet</h4>
          <p>Our finance team records each payment to you here, with its reference.</p>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- --------------------------------------------------------- how it works -->
  <div>
    <div class="dash-card">
      <div class="dash-card-head"><h3>How you get paid</h3></div>
      <div class="dash-card-body">
        <ul class="timeline">
          <li><i style="font-style:normal;font-weight:700">1</i>
            <span style="flex:1;font-size:.87rem">A buyer orders and pays, or agrees to pay on
              delivery.</span></li>
          <li><i style="font-style:normal;font-weight:700">2</i>
            <span style="flex:1;font-size:.87rem">You accept the order, deliver it, and mark it
              <strong>delivered</strong>.</span></li>
          <li><i style="font-style:normal;font-weight:700">3</i>
            <span style="flex:1;font-size:.87rem">The value, less
              <?= e(number_format($rate, 1)) ?>% commission, moves into
              <strong>available to pay out</strong>.</span></li>
          <li><i style="font-style:normal;font-weight:700">4</i>
            <span style="flex:1;font-size:.87rem">Our finance team pays it to your registered
              account and records the reference here.</span></li>
        </ul>

        <hr style="margin:1.3rem 0">

        <h4 style="font-size:.9rem;margin-bottom:.5rem">Your payout account</h4>
        <div class="summary-row">
          <span>Method</span>
          <span><?= e(ucwords(str_replace('_', ' ', (string) $seller['payout_method'])) ?: 'Not set') ?></span>
        </div>
        <div class="summary-row">
          <span>Details</span>
          <span><?= e($seller['payout_details'] ?: 'Not set') ?></span>
        </div>

        <a class="btn btn-sm btn-outline btn-block mt-2" href="<?= e(url('seller/profile.php')) ?>">
          <i class="fa fa-pencil"></i> Update payout details
        </a>

        <?php if ($available > 0): ?>
          <div class="alert alert-info mt-3" style="margin-bottom:0">
            <i class="fa fa-info-circle"></i>
            <span>You have <strong><?= e(money($available)) ?></strong> available.
              Payouts are made on request — email
              <a href="mailto:<?= e(setting('email', '')) ?>"><?= e(setting('email', '')) ?></a>
              or call <?= e(setting('phone', '')) ?>.</span>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../includes/dash-footer.php'; ?>
