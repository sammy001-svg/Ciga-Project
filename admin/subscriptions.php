<?php
/**
 * Seller subscriptions: verify the payments sellers have sent, see who is
 * paid up, who is about to run out, and who has lapsed.
 *
 * Verifying a payment is what starts a period and puts a shop live, so this
 * page is the one that decides whether a shop trades.
 */

require __DIR__ . '/_nav.php';

if (subs_upgrade_needed('Verifying subscription payments')) {
    return;
}

expire_subscriptions();

if (is_post()) {
    csrf_check();

    $id = (int) input('id');

    switch (input('action')) {

        case 'verify':
            [$ok, $msg] = activate_subscription($id, (int) current_user()['id']);
            if ($ok) {
                log_activity('subscription_verify', $msg);
            }
            flash($msg, $ok ? 'success' : 'error');
            break;

        case 'reject':
            [$ok, $msg] = reject_subscription($id, input('reason'), (int) current_user()['id']);
            if ($ok) {
                log_activity('subscription_reject', 'Turned down subscription #' . $id);
            }
            flash($msg, $ok ? 'success' : 'error');
            break;

        case 'cancel':
            [$ok, $msg] = cancel_subscription($id, (int) current_user()['id']);
            if ($ok) {
                log_activity('subscription_cancel', 'Cancelled subscription #' . $id);
            }
            flash($msg, $ok ? 'success' : 'error');
            break;

        case 'grant':
            $days = (int) input('days');
            if ($days < 1 || $days > 1095) {
                flash('Give a number of days between 1 and 1095.', 'error');
                break;
            }
            [$ok, $msg] = grant_subscription((int) input('seller_id'), $days,
                                             input('note') ?: 'Granted by an administrator',
                                             (int) current_user()['id']);
            if ($ok) {
                log_activity('subscription_grant', $msg);
            }
            flash($msg, $ok ? 'success' : 'error');
            break;
    }

    redirect('admin/subscriptions.php' . ($_GET ? '?' . http_build_query($_GET) : ''));
}

/* ------------------------------------------------------------------ listing */

$status = input('status');
$search = input('q');
$page   = max(1, (int) input('page', 1));
$per    = 25;

$valid  = ['awaiting_payment', 'active', 'expired', 'rejected', 'cancelled'];
$where  = ['1=1'];
$params = [];

if (in_array($status, $valid, true)) {
    $where[]  = 'sub.status = ?';
    $params[] = $status;
}
if ($search !== '') {
    $where[] = '(s.shop_name LIKE ? OR sub.payment_reference LIKE ? OR sub.package_name LIKE ?)';
    $like    = '%' . $search . '%';
    array_push($params, $like, $like, $like);
}

$sql = ' FROM subscriptions sub
         JOIN sellers s ON s.id = sub.seller_id
         LEFT JOIN users u ON u.id = s.user_id
         WHERE ' . implode(' AND ', $where);

$total = (int) val('SELECT COUNT(*)' . $sql, $params, 0);
[$limit, $offset, $pages, $page] = paginate($total, $per, $page);

$rows = all(
    "SELECT sub.*, s.shop_name, s.slug AS shop_slug, s.status AS shop_status,
            s.subscription_ends_on, u.name AS owner_name, u.email AS owner_email,
            v.name AS verified_name"
    . ' FROM subscriptions sub
        JOIN sellers s ON s.id = sub.seller_id
        LEFT JOIN users u ON u.id = s.user_id
        LEFT JOIN users v ON v.id = sub.verified_by
        WHERE ' . implode(' AND ', $where)
    . ' ORDER BY FIELD(sub.status, \'awaiting_payment\') DESC, sub.id DESC
        LIMIT ' . $limit . ' OFFSET ' . $offset,
    $params
);

$counts = ['all' => (int) val('SELECT COUNT(*) FROM subscriptions', [], 0)];
foreach (all('SELECT status, COUNT(*) n FROM subscriptions GROUP BY status') as $c) {
    $counts[$c['status']] = (int) $c['n'];
}

/* The headline figures. */
$waiting = (int) val("SELECT COUNT(*) FROM subscriptions WHERE status='awaiting_payment'", [], 0);
$money   = (float) val("SELECT COALESCE(SUM(amount),0) FROM subscriptions
                         WHERE status='awaiting_payment'", [], 0);
$live    = (int) val("SELECT COUNT(*) FROM sellers
                       WHERE status='approved' AND subscription_ends_on >= '" . today() . "'", [], 0);
$lapsed  = (int) val("SELECT COUNT(*) FROM sellers
                       WHERE status='approved'
                         AND (subscription_ends_on IS NULL OR subscription_ends_on < '" . today() . "')",
                     [], 0);
$soon    = (int) val("SELECT COUNT(*) FROM sellers
                       WHERE status='approved' AND subscription_ends_on >= '" . today() . "'
                         AND subscription_ends_on <= DATE_ADD('" . today() . "', INTERVAL ? DAY)",
                     [(int) setting('subscription_warn_days', '7')], 0);
$earned  = (float) val("SELECT COALESCE(SUM(amount),0) FROM subscriptions
                         WHERE status IN ('active','expired')", [], 0);

/* Shops that are off the marketplace, so they can be put right from here. */
$offline = all("SELECT s.id, s.shop_name, s.slug, s.subscription_ends_on, u.name, u.email
                  FROM sellers s LEFT JOIN users u ON u.id = s.user_id
                 WHERE s.status='approved'
                   AND (s.subscription_ends_on IS NULL OR s.subscription_ends_on < '" . today() . "')
                 ORDER BY s.subscription_ends_on IS NULL DESC, s.subscription_ends_on DESC
                 LIMIT 25");

$periods = billing_periods();

$dashTitle = 'Subscriptions';
$dashSub   = $waiting
    ? $waiting . ' payment' . ($waiting === 1 ? '' : 's') . ' to verify · '
      . e(money($money)) . ' waiting'
    : $live . ' shop' . ($live === 1 ? '' : 's') . ' paid up';
$dashActions = '<a class="btn btn-sm btn-outline" href="' . e(url('admin/packages.php')) . '">'
             . '<i class="fa fa-tags"></i> Packages</a>';

require __DIR__ . '/../includes/dash-header.php';
?>

<?php if (!subs_enabled()): ?>
  <div class="alert alert-info">
    <i class="fa fa-info-circle"></i>
    <span>Subscriptions are switched off, so nothing here is being enforced — every approved
      shop trades freely. Turn them on under
      <a href="<?= e(url('admin/settings.php')) ?>">Settings → Seller subscriptions</a>.</span>
  </div>
<?php endif; ?>

<div class="tiles">
  <?php foreach ([
      ['To verify',           (string) $waiting, 'fa-hourglass-half', 'tile-gold'],
      ['Paid up',             (string) $live,    'fa-check-circle',   ''],
      ['Due within ' . (int) setting('subscription_warn_days', '7') . ' days',
                              (string) $soon,    'fa-clock-o',        'tile-gold'],
      ['Off the marketplace', (string) $lapsed,  'fa-pause-circle',   'tile-bad'],
      ['Taken to date',       money($earned),    'fa-money',          'tile-dark'],
  ] as [$label, $figure, $icon, $tone]): ?>
    <div class="tile <?= e($tone) ?>">
      <span class="tile-icon"><i class="fa <?= e($icon) ?>"></i></span>
      <span>
        <span class="tile-value"><?= e($figure) ?></span>
        <span class="tile-label"><?= e($label) ?></span>
      </span>
    </div>
  <?php endforeach; ?>
</div>

<!-- ============================================ shops that are off the air -->
<?php if ($offline && subs_enabled()): ?>
  <div class="dash-card">
    <div class="dash-card-head">
      <h3>Off the marketplace<small>Approved shops with no paid-up subscription — their
        listings are hidden</small>
        <span class="n">(<?= count($offline) ?>)</span></h3>
    </div>
    <div class="dash-card-body flush table-wrap">
      <table class="table">
        <thead>
          <tr><th>Shop</th><th>Owner</th><th>Ran out</th><th></th></tr>
        </thead>
        <tbody>
          <?php foreach ($offline as $o): ?>
            <tr>
              <td><strong><?= e($o['shop_name']) ?></strong></td>
              <td><span class="small"><?= e($o['name'] ?: '—') ?><br>
                <a href="mailto:<?= e($o['email']) ?>"><?= e($o['email'] ?: '') ?></a></span></td>
              <td><?= $o['subscription_ends_on']
                    ? e(date_nice($o['subscription_ends_on']))
                    : '<span class="muted">never subscribed</span>' ?></td>
              <td>
                <form method="post" class="flex gap-2" style="align-items:flex-end"
                      data-confirm="Give <?= e($o['shop_name']) ?> a free period without a payment?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="grant">
                  <input type="hidden" name="seller_id" value="<?= (int) $o['id'] ?>">
                  <input name="days" type="number" min="1" max="1095" value="30"
                         style="width:84px" aria-label="Days to grant">
                  <input name="note" placeholder="Why (optional)" style="min-width:150px"
                         aria-label="Reason">
                  <button class="btn btn-sm btn-outline" type="submit">
                    <i class="fa fa-gift"></i> Grant days
                  </button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<!-- ======================================================== the subscriptions -->
<div class="dash-tabs">
  <?php foreach ([
      ''                 => 'All',
      'awaiting_payment' => 'To verify',
      'active'           => 'Active',
      'expired'          => 'Expired',
      'rejected'         => 'Turned down',
      'cancelled'        => 'Cancelled',
  ] as $key => $label):
      $n = $key === '' ? ($counts['all'] ?? 0) : ($counts[$key] ?? 0);
  ?>
    <a class="<?= $status === $key ? 'active' : '' ?>"
       href="<?= e(url('admin/subscriptions.php' . ($key ? '?status=' . $key : ''))) ?>">
      <?= e($label) ?> <span class="n">(<?= $n ?>)</span>
    </a>
  <?php endforeach; ?>
</div>

<form class="dash-filters" method="get">
  <?php if ($status !== ''): ?>
    <input type="hidden" name="status" value="<?= e($status) ?>">
  <?php endif; ?>
  <div class="field">
    <label for="q">Find a subscription</label>
    <input id="q" name="q" placeholder="Shop, package or payment reference…"
           value="<?= e($search) ?>">
  </div>
  <div class="actions">
    <button class="btn btn-sm" type="submit"><i class="fa fa-search"></i> Search</button>
    <?php if ($search !== ''): ?>
      <a class="btn btn-sm btn-outline"
         href="<?= e(url('admin/subscriptions.php' . ($status ? '?status=' . $status : ''))) ?>">
        Clear</a>
    <?php endif; ?>
  </div>
</form>

<div class="dash-card">
  <div class="dash-card-head">
    <h3>Subscriptions<small>Verifying a payment starts the period and puts the shop live</small></h3>
  </div>

  <?php if ($rows): ?>
    <div class="dash-card-body flush table-wrap">
      <table class="table">
        <thead>
          <tr><th>Shop</th><th>Package</th><th class="num">Amount</th>
              <th>How they paid</th><th>Covers</th><th>Status</th><th></th></tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td>
                <strong><?= e($r['shop_name']) ?></strong>
                <span class="small muted" style="display:block">
                  <?= e($r['owner_name'] ?: '—') ?> ·
                  <a href="mailto:<?= e($r['owner_email']) ?>"><?= e($r['owner_email'] ?: '') ?></a>
                </span>
                <span class="small muted" style="display:block">
                  asked <?= e(datetime_nice($r['created_at'])) ?>
                </span>
              </td>
              <td><?= e($r['package_name']) ?>
                <span class="small muted" style="display:block">
                  <?= e($periods[$r['period']][0] ?? ucfirst($r['period'])) ?> ·
                  <?= (int) $r['product_limit'] > 0
                      ? (int) $r['product_limit'] . ' listings' : 'unlimited' ?>
                </span>
              </td>
              <td class="num"><?= (float) $r['amount'] > 0
                  ? '<strong>' . e(money($r['amount'])) . '</strong>'
                  : '<span class="muted">free</span>' ?></td>
              <td>
                <?= e($r['payment_method'] ?: '—') ?>
                <?php if ($r['payment_reference']): ?>
                  <span class="small" style="display:block">
                    <code><?= e($r['payment_reference']) ?></code></span>
                <?php endif; ?>
                <?php if ($r['payment_note']): ?>
                  <span class="small muted" style="display:block">
                    “<?= e($r['payment_note']) ?>”</span>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($r['starts_on']): ?>
                  <?= e(date_nice($r['starts_on'])) ?><br>
                  <span class="small">to <?= e(date_nice($r['ends_on'])) ?></span>
                <?php else: ?>
                  <span class="muted">not started</span>
                <?php endif; ?>
              </td>
              <td>
                <?= subscription_badge($r['status']) ?>
                <?php if ($r['verified_name']): ?>
                  <span class="small muted" style="display:block">
                    by <?= e($r['verified_name']) ?></span>
                <?php endif; ?>
                <?php if ($r['reject_reason']): ?>
                  <span class="small muted" style="display:block">
                    <?= e($r['reject_reason']) ?></span>
                <?php endif; ?>
              </td>
              <td style="min-width:200px">
                <?php if ($r['status'] === 'awaiting_payment'): ?>
                  <form method="post" class="mb-1"
                        data-confirm="Confirm you have received <?= e(money($r['amount'])) ?> from <?= e($r['shop_name']) ?>?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="verify">
                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                    <button class="btn btn-sm btn-block" type="submit">
                      <i class="fa fa-check"></i> Payment received
                    </button>
                  </form>
                  <form method="post" class="flex gap-2">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="reject">
                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                    <input name="reason" placeholder="Why not?" style="min-width:120px"
                           aria-label="Reason it was turned down">
                    <button class="btn btn-sm btn-outline" type="submit">
                      <i class="fa fa-times"></i>
                    </button>
                  </form>

                <?php elseif ($r['status'] === 'active'): ?>
                  <form method="post"
                        data-confirm="Cancel this subscription? <?= e($r['shop_name']) ?> comes off the marketplace unless another period covers it.">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="cancel">
                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                    <button class="btn btn-sm btn-outline" type="submit">
                      <i class="fa fa-ban"></i> Cancel
                    </button>
                  </form>

                <?php else: ?>
                  <a class="btn btn-sm btn-outline"
                     href="<?= e(url('admin/sellers.php?id=' . (int) $r['seller_id'])) ?>">
                    <i class="fa fa-shopping-bag"></i> The shop
                  </a>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($pages > 1): ?>
      <div class="dash-card-body">
        <?= pagination_links($pages, $page,
              array_filter(['status' => $status, 'q' => $search])) ?>
      </div>
    <?php endif; ?>

  <?php else: ?>
    <div class="dash-empty">
      <i class="fa fa-file-text-o"></i>
      <h4>Nothing here</h4>
      <p><?= $search !== '' || $status !== ''
            ? 'No subscription matches that. Try the All tab.'
            : 'No seller has subscribed yet. Sellers are asked to choose a package at the end of registering.' ?></p>
      <?php if ($search !== '' || $status !== ''): ?>
        <a class="btn btn-sm btn-outline" href="<?= e(url('admin/subscriptions.php')) ?>">
          Show everything</a>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/dash-footer.php'; ?>
