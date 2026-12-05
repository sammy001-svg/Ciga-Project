<?php
/**
 * Payouts to sellers: see what each one is owed, record a payment, mark it paid.
 */

require __DIR__ . '/_nav.php';

if (is_post()) {
    csrf_check();

    switch (input('action')) {

        case 'create':
            $sid    = (int) input('seller_id');
            $amount = round((float) input('amount'), 2);
            $seller = $sid ? one('SELECT s.*, u.name, u.email FROM sellers s
                                   JOIN users u ON u.id=s.user_id WHERE s.id=?', [$sid]) : null;

            if (!$seller) {
                flash('Choose the seller you are paying.', 'error');
            } elseif ($amount <= 0) {
                flash('Enter an amount greater than zero.', 'error');
            } else {
                $markPaid = input('mark_paid') === '1';

                insert('payouts', [
                    'seller_id'  => $sid,
                    'amount'     => $amount,
                    'method'     => mb_substr(input('method') ?: (string) $seller['payout_method'], 0, 60),
                    'reference'  => mb_substr(input('reference'), 0, 120) ?: null,
                    'note'       => mb_substr(input('note'), 0, 255) ?: null,
                    'status'     => $markPaid ? 'paid' : 'pending',
                    'created_at' => date('Y-m-d H:i:s'),
                    'paid_at'    => $markPaid ? date('Y-m-d H:i:s') : null,
                ]);

                if ($markPaid) {
                    send_mail(
                        $seller['email'],
                        'Payout of ' . money($amount) . ' — ' . SITE_SHORT,
                        '<p>Hello ' . e($seller['name']) . ',</p>'
                        . '<p>We have paid <strong>' . e(money($amount)) . '</strong> to '
                        . e($seller['shop_name']) . '.</p>'
                        . (input('reference')
                            ? '<p>Reference: <strong>' . e(input('reference')) . '</strong></p>' : '')
                        . '<p>You can see every payout under <strong>Earnings &amp; payouts</strong> '
                        . 'in your seller dashboard.</p>'
                    );
                }

                log_activity('payout_create', money($amount) . ' to ' . $seller['shop_name']);
                flash('Payout of ' . money($amount) . ' recorded for ' . $seller['shop_name'] . '.',
                      'success');
            }
            break;

        case 'mark_paid':
            $id = (int) input('id');
            $p  = $id ? one('SELECT p.*, s.shop_name, u.name, u.email FROM payouts p
                              JOIN sellers s ON s.id=p.seller_id
                              JOIN users u   ON u.id=s.user_id WHERE p.id=?', [$id]) : null;
            if ($p) {
                update('payouts', [
                    'status'  => 'paid',
                    'paid_at' => date('Y-m-d H:i:s'),
                ], 'id=?', [$id]);

                send_mail(
                    $p['email'],
                    'Payout of ' . money($p['amount']) . ' — ' . SITE_SHORT,
                    '<p>Hello ' . e($p['name']) . ',</p>'
                    . '<p>We have paid <strong>' . e(money($p['amount'])) . '</strong> to '
                    . e($p['shop_name']) . '.</p>'
                    . ($p['reference']
                        ? '<p>Reference: <strong>' . e($p['reference']) . '</strong></p>' : '')
                );
                flash('That payout is marked paid and the seller has been emailed.', 'success');
            }
            break;

        case 'fail':
            $id = (int) input('id');
            update('payouts', ['status' => 'failed'], 'id=?', [$id]);
            flash('That payout is marked as failed.', 'success');
            break;

        case 'delete':
            q('DELETE FROM payouts WHERE id=?', [(int) input('id')]);
            flash('That payout record has been deleted.', 'success');
            break;
    }

    redirect('admin/payouts.php' . (input('status') ? '?status=' . urlencode(input('status')) : ''));
}

/* ------------------------------------------------- what each seller is owed */

$owed = all(
    "SELECT s.id, s.shop_name, s.payout_method, s.payout_details, s.city,
            COALESCE(d.earned, 0) AS earned,
            COALESCE(pd.paid, 0)  AS paid,
            COALESCE(pp.pend, 0)  AS pending
       FROM sellers s
       LEFT JOIN (SELECT seller_id, SUM(subtotal - commission) AS earned
                    FROM order_items WHERE status='delivered' GROUP BY seller_id) d
              ON d.seller_id = s.id
       LEFT JOIN (SELECT seller_id, SUM(amount) AS paid
                    FROM payouts WHERE status='paid' GROUP BY seller_id) pd
              ON pd.seller_id = s.id
       LEFT JOIN (SELECT seller_id, SUM(amount) AS pend
                    FROM payouts WHERE status='pending' GROUP BY seller_id) pp
              ON pp.seller_id = s.id
      WHERE s.status = 'approved'
      ORDER BY (COALESCE(d.earned,0) - COALESCE(pd.paid,0) - COALESCE(pp.pend,0)) DESC"
);

$totalOwed = 0.0;
foreach ($owed as $o) {
    $totalOwed += max(0, (float) $o['earned'] - (float) $o['paid'] - (float) $o['pending']);
}

$totalPaid    = (float) val("SELECT COALESCE(SUM(amount),0) FROM payouts WHERE status='paid'", [], 0);
$totalPending = (float) val("SELECT COALESCE(SUM(amount),0) FROM payouts WHERE status='pending'", [], 0);

/* ------------------------------------------------------------ payout history */

$status = input('status');
$page   = max(1, (int) input('page', 1));
$per    = 25;

$where  = ['1=1'];
$params = [];
if (in_array($status, ['pending', 'paid', 'failed'], true)) {
    $where[]  = 'p.status = ?';
    $params[] = $status;
}

$base  = ' FROM payouts p JOIN sellers s ON s.id=p.seller_id WHERE ' . implode(' AND ', $where);
$total = (int) val('SELECT COUNT(*)' . $base, $params, 0);
[$limit, $offset, $pages, $page] = paginate($total, $per, $page);

$history = all(
    'SELECT p.*, s.shop_name' . $base
    . " ORDER BY FIELD(p.status,'pending','paid','failed'), p.id DESC"
    . ' LIMIT ' . $limit . ' OFFSET ' . $offset,
    $params
);

$dashTitle = 'Payouts';
$dashSub   = money($totalOwed) . ' currently owed to sellers';

require __DIR__ . '/../includes/dash-header.php';
?>

<div class="tiles">
  <div class="tile tile-gold">
    <span class="tile-icon"><i class="fa fa-balance-scale"></i></span>
    <span>
      <span class="tile-value"><?= e(money($totalOwed)) ?></span>
      <span class="tile-label">Owed to sellers now</span>
    </span>
  </div>
  <div class="tile">
    <span class="tile-icon"><i class="fa fa-check-circle"></i></span>
    <span>
      <span class="tile-value"><?= e(money($totalPaid)) ?></span>
      <span class="tile-label">Paid out all time</span>
    </span>
  </div>
  <div class="tile tile-info">
    <span class="tile-icon"><i class="fa fa-hourglass-half"></i></span>
    <span>
      <span class="tile-value"><?= e(money($totalPending)) ?></span>
      <span class="tile-label">Recorded but not yet paid</span>
    </span>
  </div>
</div>

<div class="dash-grid dash-grid-wide">
  <div>
    <!-- --------------------------------------------------- balances -->
    <div class="dash-card">
      <div class="dash-card-head">
        <h3>Seller balances<small>Only delivered orders count towards a balance</small></h3>
      </div>

      <?php if ($owed): ?>
        <div class="dash-card-body flush table-wrap">
          <table class="table">
            <thead>
              <tr><th>Shop</th><th>Payout account</th><th class="num">Earned</th>
                  <th class="num">Paid</th><th class="num">Owed</th><th></th></tr>
            </thead>
            <tbody>
              <?php foreach ($owed as $o):
                  $balance = max(0, (float) $o['earned'] - (float) $o['paid'] - (float) $o['pending']);
              ?>
                <tr>
                  <td><strong><?= e($o['shop_name']) ?></strong>
                    <div class="small muted"><?= e($o['city'] ?: '—') ?></div></td>
                  <td>
                    <span class="small">
                      <?= e(ucwords(str_replace('_', ' ', (string) $o['payout_method'])) ?: 'Not set') ?>
                    </span>
                    <div class="small muted"><?= e($o['payout_details'] ?: '—') ?></div>
                  </td>
                  <td class="num"><?= e(money($o['earned'])) ?></td>
                  <td class="num"><span class="muted"><?= e(money($o['paid'])) ?></span></td>
                  <td class="num">
                    <strong style="color:<?= $balance > 0 ? 'var(--green)' : 'var(--muted)' ?>">
                      <?= e(money($balance)) ?>
                    </strong>
                    <?php if ((float) $o['pending'] > 0): ?>
                      <div class="small muted"><?= e(money($o['pending'])) ?> queued</div>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php if ($balance > 0): ?>
                      <a class="btn btn-sm"
                         href="<?= e(url('admin/payouts.php?pay=' . (int) $o['id'])) ?>">Pay</a>
                    <?php else: ?>
                      <span class="small muted">—</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php else: ?>
        <div class="dash-empty">
          <i class="fa fa-money"></i>
          <h4>No approved sellers yet</h4>
          <p>Balances appear here once sellers are approved and start delivering orders.</p>
        </div>
      <?php endif; ?>
    </div>

    <!-- --------------------------------------------------- history -->
    <div class="dash-card">
      <div class="dash-card-head">
        <h3>Payout history</h3>
        <div class="right">
          <?php foreach (['' => 'All', 'pending' => 'Queued', 'paid' => 'Paid',
                          'failed' => 'Failed'] as $k => $label): ?>
            <a class="btn btn-sm <?= $status === $k ? '' : 'btn-outline' ?>"
               href="<?= e(url('admin/payouts.php' . ($k ? '?status=' . $k : ''))) ?>">
              <?= e($label) ?></a>
          <?php endforeach; ?>
        </div>
      </div>

      <?php if ($history): ?>
        <div class="dash-card-body flush table-wrap">
          <table class="table">
            <thead>
              <tr><th>Date</th><th>Shop</th><th class="num">Amount</th><th>Method</th>
                  <th>Reference</th><th>Status</th><th></th></tr>
            </thead>
            <tbody>
              <?php foreach ($history as $p): ?>
                <tr>
                  <td><span class="small"><?= e(date_nice($p['paid_at'] ?: $p['created_at'])) ?></span></td>
                  <td><?= e($p['shop_name']) ?></td>
                  <td class="num"><strong><?= e(money($p['amount'])) ?></strong></td>
                  <td><span class="small">
                    <?= e(ucwords(str_replace('_', ' ', (string) $p['method'])) ?: '—') ?></span></td>
                  <td><span class="small"><?= e($p['reference'] ?: '—') ?></span>
                    <?php if ($p['note']): ?>
                      <div class="small muted"><?= e(excerpt($p['note'], 40)) ?></div>
                    <?php endif; ?></td>
                  <td><?= status_badge($p['status']) ?></td>
                  <td>
                    <div class="row-actions">
                      <?php if ($p['status'] === 'pending'): ?>
                        <form method="post">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="mark_paid">
                          <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                          <input type="hidden" name="status" value="<?= e($status) ?>">
                          <button class="act act-ok" type="submit" title="Mark as paid">
                            <i class="fa fa-check"></i></button>
                        </form>
                        <form method="post">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="fail">
                          <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                          <input type="hidden" name="status" value="<?= e($status) ?>">
                          <button class="act act-bad" type="submit" title="Mark as failed">
                            <i class="fa fa-times"></i></button>
                        </form>
                      <?php endif; ?>
                      <form method="post" data-confirm="Delete this payout record?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                        <input type="hidden" name="status" value="<?= e($status) ?>">
                        <button class="act act-bad" type="submit" title="Delete">
                          <i class="fa fa-trash-o"></i></button>
                      </form>
                    </div>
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
          <i class="fa fa-history"></i>
          <h4>No payouts recorded</h4>
          <p>Record each payment to a seller here so both sides have the same record.</p>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- -------------------------------------------------------- record a payout -->
  <div>
    <?php
    $payId  = (int) input('pay');
    $payFor = $payId ? one('SELECT * FROM sellers WHERE id=?', [$payId]) : null;
    $suggest = 0.0;
    if ($payFor) {
        foreach ($owed as $o) {
            if ((int) $o['id'] === $payId) {
                $suggest = max(0, (float) $o['earned'] - (float) $o['paid'] - (float) $o['pending']);
            }
        }
    }
    ?>
    <div class="dash-card">
      <div class="dash-card-head">
        <h3>Record a payout</h3>
        <?php if ($payFor): ?>
          <div class="right">
            <a class="btn btn-sm btn-outline" href="<?= e(url('admin/payouts.php')) ?>">Clear</a>
          </div>
        <?php endif; ?>
      </div>
      <div class="dash-card-body">
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="create">

          <div class="field">
            <label for="seller_id">Seller</label>
            <select id="seller_id" name="seller_id" required>
              <option value="">Choose a seller…</option>
              <?php foreach ($owed as $o):
                  $bal = max(0, (float) $o['earned'] - (float) $o['paid'] - (float) $o['pending']);
              ?>
                <option value="<?= (int) $o['id'] ?>" <?= $payId === (int) $o['id'] ? 'selected' : '' ?>>
                  <?= e($o['shop_name']) ?> — <?= e(money($bal)) ?> owed
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="field">
            <label for="amount">Amount (<?= e(CURRENCY) ?>)</label>
            <input id="amount" name="amount" type="number" min="0.01" step="0.01" required
                   value="<?= $suggest > 0 ? e(number_format($suggest, 2, '.', '')) : '' ?>">
          </div>

          <div class="field">
            <label for="method">Method</label>
            <select id="method" name="method">
              <?php foreach (['mobile_money' => 'Mobile money', 'bank' => 'Bank transfer',
                              'cash' => 'Cash'] as $k => $label): ?>
                <option value="<?= e($k) ?>"
                  <?= ($payFor['payout_method'] ?? '') === $k ? 'selected' : '' ?>>
                  <?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
            <?php if ($payFor && $payFor['payout_details']): ?>
              <p class="hint">On file: <?= e($payFor['payout_details']) ?></p>
            <?php endif; ?>
          </div>

          <div class="field">
            <label for="reference">Reference</label>
            <input id="reference" name="reference" placeholder="Transaction or cheque number">
          </div>

          <div class="field">
            <label for="note">Note</label>
            <input id="note" name="note" placeholder="Optional, kept on the record">
          </div>

          <label class="check mb-2">
            <input type="checkbox" name="mark_paid" value="1" checked>
            <span>The money has already gone out — mark it paid and email the seller.</span>
          </label>

          <button class="btn btn-block" type="submit">
            <i class="fa fa-money"></i> Record this payout
          </button>
        </form>
      </div>
    </div>

    <div class="dash-card">
      <div class="dash-card-head"><h3>How balances are worked out</h3></div>
      <div class="dash-card-body">
        <ul class="timeline">
          <li><i class="fa fa-check"></i>
            <span style="flex:1;font-size:.86rem">Only order lines marked
              <strong>delivered</strong> count as earned.</span></li>
          <li><i class="fa fa-percent"></i>
            <span style="flex:1;font-size:.86rem">Commission is deducted at the rate on the
              seller's own profile.</span></li>
          <li><i class="fa fa-minus"></i>
            <span style="flex:1;font-size:.86rem">Anything already paid or queued is subtracted
              from the balance.</span></li>
          <li><i class="fa fa-envelope-o"></i>
            <span style="flex:1;font-size:.86rem">Marking a payout paid emails the seller the
              amount and reference.</span></li>
        </ul>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../includes/dash-footer.php'; ?>
