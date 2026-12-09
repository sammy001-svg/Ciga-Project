<?php
/**
 * The seller's subscription page: the last step of registering, and the page
 * they come back to when a period is running out.
 *
 * Deliberately outside seller/, because require_seller() sends a seller here
 * when their subscription has lapsed. Locking somebody out of the page they
 * pay on would be a trap.
 */

require_once __DIR__ . '/includes/cart.php';
require_once __DIR__ . '/includes/partials.php';
require_login();

$me     = current_user();
$seller = current_seller();

if (!$seller) {
    flash('Register your business first, then choose a package.', 'info');
    redirect('become-seller.php');
}
if (!subs_enabled()) {
    redirect($seller['status'] === 'approved' ? 'seller/index.php' : 'seller-pending.php');
}

$packages = active_packages();
$periods  = billing_periods();
$current  = active_subscription((int) $seller['id']);
$pending  = pending_subscription((int) $seller['id']);
$state    = subscription_state($seller);
$daysLeft = subscription_days_left($seller);
$history  = subscription_history((int) $seller['id'], 12);

/**
 * Orders this shop has not finished yet.
 *
 * A lapsed seller is kept out of the dashboard on purpose, but somebody has
 * already paid them for these - so the list is shown here, read only, rather
 * than disappearing until they renew. They can see what is owed and who to
 * ring; working the orders needs the subscription back.
 */
$openOrders = [];
if (in_array($state, ['lapsed', 'awaiting', 'none'], true)) {
    $openOrders = all(
        "SELECT o.order_no, o.buyer_name, o.buyer_phone, o.created_at,
                COUNT(oi.id)     AS item_count,
                SUM(oi.subtotal) AS my_total,
                MIN(oi.status)   AS item_status
           FROM order_items oi
           JOIN orders o ON o.id = oi.order_id
          WHERE oi.seller_id = ?
            AND oi.status IN ('pending','accepted','shipped')
          GROUP BY o.id
          ORDER BY o.id DESC
          LIMIT 10",
        [(int) $seller['id']]
    );
}
$lastBad  = one("SELECT * FROM subscriptions WHERE seller_id=? AND status='rejected'
                 ORDER BY id DESC LIMIT 1", [(int) $seller['id']]);

/* Payment methods the administrator accepts, reused from the checkout list. */
$methods = [];
if (setting('payment_bank', '1') === '1') {
    $methods['bank_transfer'] = ['Bank transfer', 'fa-university', setting('bank_details', '')];
}
if (setting('payment_mobile', '1') === '1') {
    $methods['mobile_money'] = ['Mobile money', 'fa-mobile', setting('mobile_money_details', '')];
}
$methods['cash'] = ['Cash at our office', 'fa-money', setting('address', '')];

/* What they came to buy, from the pricing page or their own choice. */
$chosen = get_package(input('package'));
if ($chosen && $chosen['status'] !== 'active') {
    $chosen = null;
}
$period = input('period');
if (!isset($periods[$period])) {
    $period = 'monthly';
}

$errors = [];

/* ------------------------------------------------------------- submission */

if (is_post()) {
    csrf_check();

    $pkg    = get_package(input('package_id'));
    $period = input('period');

    if (!$pkg || $pkg['status'] !== 'active') {
        $errors['package_id'] = 'Please choose one of the packages.';
    }
    if (!isset($periods[$period])) {
        $errors['period'] = 'Please choose how often you would like to pay.';
    }
    $method = input('payment_method');
    if (!isset($methods[$method])) {
        $errors['payment_method'] = 'Please tell us how you paid.';
    }
    $reference = mb_substr(input('payment_reference'), 0, 120);
    if (mb_strlen(trim($reference)) < 3) {
        $errors['payment_reference'] = 'Please give the transfer or transaction reference, '
                                     . 'so our team can find your payment.';
    }

    if (!$errors) {
        [$subId, $err] = request_subscription($seller, $pkg, $period, [
            'method'    => $methods[$method][0],
            'reference' => $reference,
            'note'      => input('payment_note'),
        ]);

        if ($err) {
            flash($err, 'error');
        } else {
            $sub = one('SELECT * FROM subscriptions WHERE id=?', [$subId]);
            notify_subscription_requested($seller, $sub, $me);
            log_activity('subscription_request',
                         'Submitted a ' . $period . ' payment for the ' . $pkg['name'] . ' package');

            flash('Thank you. Our team is checking your payment and you will have an email as '
                . 'soon as it is confirmed.', 'success');
            redirect('subscription.php');
        }
    } else {
        flash('Please check the highlighted fields below.', 'error');
        $chosen = $pkg ?: $chosen;
    }
}

$pageTitle = 'Your subscription — ' . SITE_SHORT;
$noIndex   = true;   // a personal page: keep it out of search results
$barTitle  = 'Your subscription';
$crumbs    = ['Seller' => null, 'Subscription' => null];

require __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="wrap">

    <?= flash_render() ?>

    <!-- ============================================== where this shop stands -->
    <?php if ($state === 'ok' || $state === 'due'): ?>
      <?php
      $months = $periods[$current['period'] ?? 'monthly'][4] ?? 1;
      $span   = max(1, $months * 30);
      $pct    = max(0, min(100, (int) round(($daysLeft / $span) * 100)));
      ?>
      <div class="sub-state sub-state-<?= $state === 'due' ? 'due' : 'ok' ?>">
        <i class="fa fa-<?= $state === 'due' ? 'exclamation-triangle' : 'check-circle' ?>"></i>
        <div style="flex:1 1 auto;min-width:0">
          <h4><?= e($seller['shop_name']) ?> is live on the marketplace</h4>
          <p>
            <strong><?= e($current['package_name'] ?? 'Your package') ?></strong>,
            paid <?= e(strtolower($periods[$current['period'] ?? 'monthly'][0] ?? '')) ?>,
            covered until <strong><?= e(date_nice($seller['subscription_ends_on'])) ?></strong>
            — <?= $daysLeft === 0 ? 'the last day is today'
                 : $daysLeft . ' day' . ($daysLeft === 1 ? '' : 's') . ' left' ?>.
          </p>
          <div class="sub-meter<?= $state === 'due' ? ' sub-meter-low' : '' ?>">
            <span style="width:<?= $pct ?>%"></span>
          </div>
          <?php if ($state === 'due'): ?>
            <p class="mt-1"><strong>Renew now</strong> and the new period starts the day after
               this one ends, so you lose nothing.</p>
          <?php endif; ?>
        </div>
      </div>

    <?php elseif ($state === 'awaiting'): ?>
      <div class="sub-state sub-state-info">
        <i class="fa fa-hourglass-half"></i>
        <div>
          <h4>We are checking your payment</h4>
          <p>You submitted <strong><?= e(money($pending['amount'])) ?></strong> for the
             <strong><?= e($pending['package_name']) ?></strong> package
             (<?= e($pending['payment_method'] ?: 'payment') ?>, reference
             <strong><?= e($pending['payment_reference'] ?: '—') ?></strong>) on
             <?= e(date_nice($pending['created_at'])) ?>. Our team usually confirms within one
             working day, and you will have an email the moment it is done.</p>
        </div>
      </div>

    <?php elseif ($state === 'lapsed'): ?>
      <div class="sub-state sub-state-bad">
        <i class="fa fa-pause-circle"></i>
        <div>
          <h4>Your subscription ran out on <?= e(date_nice($seller['subscription_ends_on'])) ?></h4>
          <p><strong><?= e($seller['shop_name']) ?></strong> and its listings are off the
             marketplace, and your seller dashboard is on hold. <strong>Nothing has been
             deleted</strong> — your products, orders and reviews are all waiting. Renew below
             and they go straight back up.</p>
        </div>
      </div>

    <?php else: ?>
      <div class="sub-state sub-state-info">
        <i class="fa fa-flag-checkered"></i>
        <div>
          <h4>One step left</h4>
          <p><strong><?= e($seller['shop_name']) ?></strong> is registered. Choose a package and
             a billing period below, send the payment, and we will put your shop live as soon as
             we have confirmed it.</p>
        </div>
      </div>
    <?php endif; ?>

    <?php if ($lastBad && !$pending && $state !== 'ok' && $state !== 'due'): ?>
      <div class="alert alert-warn">
        <i class="fa fa-exclamation-circle"></i>
        <span><strong>Your last payment could not be confirmed.</strong>
          <?= $lastBad['reject_reason'] ? e($lastBad['reject_reason']) : '' ?>
          Please check the reference and submit it again below.</span>
      </div>
    <?php endif; ?>

    <?php if (!$packages): ?>
      <div class="empty">
        <i class="fa fa-tags"></i>
        <h3>No packages are on offer yet</h3>
        <p>Our team is setting the seller packages up. Please get in touch and we will sort
           your shop out directly.</p>
        <a class="btn" href="<?= e(url('contact.php')) ?>">
          <i class="fa fa-envelope-o"></i> Talk to our team
        </a>
      </div>

    <?php elseif ($pending): ?>
      <!-- Nothing to do while a payment is being checked. -->
      <div class="card card-pad text-center">
        <p class="muted">While you wait you can finish your
          <a href="<?= e(url('seller/profile.php')) ?>">shop profile</a> text and pictures, or
          <a href="<?= e(url('marketplace.php')) ?>">browse the marketplace</a> as a buyer.</p>
        <p class="small muted mt-2">Paid by a different method, or need to correct the
           reference? <a href="<?= e(url('contact.php')) ?>">Tell us</a> and we will update it.</p>
      </div>

    <?php else: ?>

      <form method="post" id="subscribeForm">
        <?= csrf_field() ?>

        <!-- ------------------------------------------------- 1. the package -->
        <h3 style="font-size:1.1rem">1. Choose your package</h3>
        <p class="small muted mb-2">Every package can be changed later.
          <a href="<?= e(url('pricing.php')) ?>">Compare them side by side</a>.</p>

        <?php if (isset($errors['package_id'])): ?>
          <div class="error-text mb-2"><?= e($errors['package_id']) ?></div>
        <?php endif; ?>

        <div class="plan-grid mb-3">
          <?php foreach ($packages as $pkg): ?>
            <?php
            $isChosen = $chosen
                ? (int) $chosen['id'] === (int) $pkg['id']
                : ($current
                    ? (int) ($seller['package_id'] ?? 0) === (int) $pkg['id']
                    : (bool) $pkg['is_popular']);
            ?>
            <label class="plan<?= $pkg['is_popular'] ? ' plan-featured' : '' ?>"
                   style="cursor:pointer">
              <?php if ($pkg['is_popular']): ?>
                <span class="plan-flag">Most chosen</span>
              <?php endif; ?>

              <span class="flex gap-2" style="align-items:flex-start">
                <input type="radio" name="package_id" value="<?= (int) $pkg['id'] ?>"
                       data-plan-radio
                       data-monthly="<?= e(number_format((float) $pkg['price_monthly'], 2, '.', '')) ?>"
                       data-quarterly="<?= e(number_format((float) $pkg['price_quarterly'], 2, '.', '')) ?>"
                       data-yearly="<?= e(number_format((float) $pkg['price_yearly'], 2, '.', '')) ?>"
                       style="width:18px;height:18px;accent-color:var(--green);margin-top:.3em;
                              flex:0 0 auto"
                       <?= $isChosen ? 'checked' : '' ?> required>
                <span style="min-width:0">
                  <strong class="plan-name" style="display:block"><?= e($pkg['name']) ?></strong>
                  <?php if ($pkg['tagline']): ?>
                    <span class="plan-tagline" style="display:block;min-height:0">
                      <?= e($pkg['tagline']) ?></span>
                  <?php endif; ?>
                </span>
              </span>

              <span class="plan-price" style="display:block">
                <?php foreach ($periods as $k => [$pLabel, , $unit]): ?>
                  <?php $amt = package_price($pkg, $k); ?>
                  <span class="plan-equiv" data-price-for="<?= e($k) ?>"
                        style="<?= $k === $period ? '' : 'display:none' ?>">
                    <?php if ($amt > 0): ?>
                      <strong style="font-size:1.5rem;font-family:var(--head);color:var(--ink)">
                        <?= e(money($amt)) ?></strong>
                      per <?= e($unit) ?>
                    <?php else: ?>
                      <strong>Not sold <?= e($unit) ?>ly</strong> — talk to us
                    <?php endif; ?>
                  </span>
                <?php endforeach; ?>
              </span>

              <span class="plan-perks" style="display:block">
                <span style="display:flex;gap:10px;padding:.4rem 0;font-size:.88rem">
                  <i class="fa fa-check" style="color:var(--green);font-size:.8rem;margin-top:.28em"></i>
                  <strong style="color:var(--ink)"><?= e(package_limit_label($pkg)) ?></strong>
                </span>
                <?php foreach (array_slice(package_perks($pkg), 0, 4) as $perk): ?>
                  <span style="display:flex;gap:10px;padding:.4rem 0;font-size:.88rem">
                    <i class="fa fa-check" style="color:var(--green);font-size:.8rem;margin-top:.28em"></i>
                    <?= e($perk) ?>
                  </span>
                <?php endforeach; ?>
              </span>
            </label>
          <?php endforeach; ?>
        </div>

        <!-- ------------------------------------------------- 2. the period -->
        <h3 style="font-size:1.1rem">2. How often would you like to pay?</h3>
        <p class="small muted mb-2">A longer period costs less per month, and you can still
           change package before it ends.</p>

        <?php if (isset($errors['period'])): ?>
          <div class="error-text mb-2"><?= e($errors['period']) ?></div>
        <?php endif; ?>

        <div class="field">
          <?php foreach ($periods as $k => [$pLabel, , $unit, , $months]): ?>
            <?php
            $save = 0;
            foreach ($packages as $p) { $save = max($save, package_saving($p, $k)); }
            ?>
            <label class="pay-option <?= $k === $period ? 'selected' : '' ?>">
              <input type="radio" name="period" value="<?= e($k) ?>" data-period-radio
                     <?= $k === $period ? 'checked' : '' ?> required>
              <i class="fa fa-calendar" style="font-size:1.2rem;color:var(--green)"></i>
              <span>
                <strong><?= e($pLabel) ?>
                  <?php if ($save > 0): ?>
                    <span class="badge badge-warn">save up to <?= (int) $save ?>%</span>
                  <?php endif; ?>
                </strong>
                <p>Paid every <?= $months === 1 ? 'month' : $months . ' months' ?>.
                  <?php if ($current): ?>
                    Starts <?= e(date_nice(date('Y-m-d',
                      strtotime($seller['subscription_ends_on'] . ' +1 day')))) ?>,
                    when your current period ends.
                  <?php endif; ?>
                </p>
              </span>
            </label>
          <?php endforeach; ?>
        </div>

        <!-- ------------------------------------------------- 3. the payment -->
        <h3 class="mt-3" style="font-size:1.1rem">3. Pay, then tell us the reference</h3>
        <p class="small muted mb-2">We confirm every payment by hand, usually the same working
           day. Your shop goes live the moment it is confirmed.</p>

        <div class="grid grid-sidebar">
          <div>
            <div class="card card-pad">
              <h4 style="font-size:.98rem">Amount due</h4>
              <p class="plan-amount" data-total data-symbol="<?= e(CURRENCY_SYMBOL) ?>"
                 style="font-size:1.9rem">—</p>
              <p class="small muted" data-total-note></p>
              <noscript>
                <p class="small muted">The amount is the price shown on the package you pick,
                   for the period you pick.</p>
              </noscript>
            </div>
          </div>

          <div>
            <div class="field">
              <label>How did you pay? <span class="req">*</span></label>
              <?php if (isset($errors['payment_method'])): ?>
                <div class="error-text"><?= e($errors['payment_method']) ?></div>
              <?php endif; ?>
              <?php $first = true; foreach ($methods as $key => [$label, $icon, $detail]): ?>
                <label class="pay-option <?= $first ? 'selected' : '' ?>">
                  <input type="radio" name="payment_method" value="<?= e($key) ?>"
                         <?= $first ? 'checked' : '' ?> required>
                  <i class="fa <?= e($icon) ?>" style="font-size:1.2rem;color:var(--green)"></i>
                  <span>
                    <strong><?= e($label) ?></strong>
                    <?php if (trim((string) $detail) !== ''): ?>
                      <p style="white-space:pre-wrap"><?= e(trim($detail)) ?></p>
                    <?php endif; ?>
                  </span>
                </label>
              <?php $first = false; endforeach; ?>
            </div>

            <div class="field">
              <label for="payment_reference">Payment reference <span class="req">*</span></label>
              <input id="payment_reference" name="payment_reference" required
                     class="<?= isset($errors['payment_reference']) ? 'input-error' : '' ?>"
                     placeholder="Transfer reference, mobile money transaction id, or receipt number"
                     value="<?= e(input('payment_reference')) ?>">
              <?php if (isset($errors['payment_reference'])): ?>
                <div class="error-text"><?= e($errors['payment_reference']) ?></div>
              <?php else: ?>
                <p class="hint">Please quote <strong><?= e($seller['shop_name']) ?></strong> on
                   the payment itself, so our team can match it to your shop.</p>
              <?php endif; ?>
            </div>

            <div class="field">
              <label for="payment_note">Anything we should know? <span class="muted">(optional)</span></label>
              <textarea id="payment_note" name="payment_note" style="min-height:80px"
                        placeholder="Paid from a different account, part payment, the date you sent it…"><?=
                        e(input('payment_note')) ?></textarea>
            </div>

            <button class="btn btn-lg" type="submit">
              <i class="fa fa-paper-plane"></i>
              <?= $current ? 'Submit my renewal' : 'Submit my payment for checking' ?>
            </button>
          </div>
        </div>
      </form>

    <?php endif; ?>

    <!-- ===================================================== orders still open -->
    <?php if ($openOrders): ?>
      <div class="card mt-4">
        <div class="card-pad" style="padding-bottom:0">
          <h3 style="font-size:1.05rem;margin:0 0 .35rem">
            <i class="fa fa-shopping-basket" style="color:var(--green)"></i>
            <?= count($openOrders) === 1 ? 'One order is' : count($openOrders) . ' orders are' ?>
            still waiting on you
          </h3>
          <p class="hint" style="margin:0">
            These were placed before your subscription lapsed and they have not been
            cancelled. Renew and they are back in your dashboard, ready to work.
            Nothing here has been lost.
          </p>
        </div>
        <div class="table-wrap">
          <table class="table">
            <thead>
              <tr><th>Order</th><th>Buyer</th><th>Placed</th>
                  <th class="num">Items</th><th class="num">Your share</th><th>Stage</th></tr>
            </thead>
            <tbody>
              <?php foreach ($openOrders as $o): ?>
                <tr>
                  <td><strong><?= e($o['order_no']) ?></strong></td>
                  <td><?= e($o['buyer_name']) ?><br>
                      <span class="hint"><?= e($o['buyer_phone']) ?></span></td>
                  <td><?= e(date_nice($o['created_at'])) ?></td>
                  <td class="num"><?= (int) $o['item_count'] ?></td>
                  <td class="num"><?= e(money($o['my_total'])) ?></td>
                  <td><?= status_badge($o['item_status']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif; ?>

    <!-- ===================================================== what we have had -->
    <?php if ($history): ?>
      <div class="card mt-4">
        <div class="card-pad" style="padding-bottom:0">
          <h3 style="font-size:1.05rem;margin:0">Your subscription history</h3>
        </div>
        <div class="table-wrap">
          <table class="table">
            <thead>
              <tr><th>Package</th><th>Period</th><th class="num">Amount</th>
                  <th>Covers</th><th>Status</th></tr>
            </thead>
            <tbody>
              <?php foreach ($history as $h): ?>
                <tr>
                  <td><strong><?= e($h['package_name']) ?></strong>
                    <?php if ($h['payment_reference']): ?>
                      <span class="small muted" style="display:block">
                        <?= e($h['payment_method'] ?: 'Payment') ?> ·
                        <?= e($h['payment_reference']) ?></span>
                    <?php endif; ?>
                  </td>
                  <td><?= e($periods[$h['period']][0] ?? ucfirst($h['period'])) ?></td>
                  <td class="num"><?= (float) $h['amount'] > 0 ? e(money($h['amount'])) : '—' ?></td>
                  <td><?= $h['starts_on']
                        ? e(date_nice($h['starts_on'])) . ' – ' . e(date_nice($h['ends_on']))
                        : '<span class="muted">not started</span>' ?></td>
                  <td><?= subscription_badge($h['status']) ?>
                    <?php if ($h['status'] === 'rejected' && $h['reject_reason']): ?>
                      <span class="small muted" style="display:block">
                        <?= e($h['reject_reason']) ?></span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif; ?>

  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
