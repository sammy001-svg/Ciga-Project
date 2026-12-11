<?php
/**
 * Buyer account page: profile details and password change.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/partials.php';
require_login();

$me = current_user();

if (is_post()) {
    csrf_check();

    if (input('action') === 'profile') {
        $name  = mb_substr(input('name'), 0, 150);
        $phone = mb_substr(input('phone'), 0, 40);
        $email = strtolower(input('email'));

        if (mb_strlen($name) < 2) {
            flash('Please give your full name.', 'error');
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('Please give a valid email address.', 'error');
        } elseif (one('SELECT id FROM users WHERE email=? AND id<>?', [$email, $me['id']])) {
            flash('Another account already uses that email address.', 'error');
        } else {
            [$cc, $cName, $rc, $rName] = resolve_place(input('country_code'), input('region_code'));

            update('users', [
                'name'         => $name,
                'email'        => $email,
                'phone'        => $phone,
                'address'      => mb_substr(input('address'), 0, 255),
                'city'         => mb_substr(input('city'), 0, 100),
                'country_code' => $cc,
                'country'      => $cName,
                'region_code'  => $rc,
                'region'       => $rName,
            ], 'id=?', [$me['id']]);
            flash('Your details have been saved.', 'success');
        }
        redirect('account.php');
    }

    if (input('action') === 'password') {
        $current = $_POST['current'] ?? '';
        $new     = $_POST['new'] ?? '';
        $confirm = $_POST['confirm'] ?? '';

        if (!password_verify($current, $me['password'])) {
            flash('Your current password is not correct.', 'error');
        } elseif (strlen($new) < 8) {
            flash('Your new password must be at least 8 characters long.', 'error');
        } elseif ($new !== $confirm) {
            flash('The two new passwords do not match.', 'error');
        } else {
            update('users', ['password' => password_hash($new, PASSWORD_DEFAULT)], 'id=?', [$me['id']]);
            log_activity('password_change', 'Changed their password');
            flash('Your password has been changed.', 'success');
        }
        redirect('account.php');
    }
}

$orderCount = (int) val('SELECT COUNT(*) FROM orders WHERE user_id=?', [$me['id']], 0);
$spent      = (float) val("SELECT COALESCE(SUM(total),0) FROM orders
                            WHERE user_id=? AND status<>'cancelled'", [$me['id']], 0);
$inProgress = (int) val("SELECT COUNT(*) FROM orders
                          WHERE user_id=? AND status IN ('pending','processing','shipped')",
                        [$me['id']], 0);
$delivered  = (int) val("SELECT COUNT(*) FROM orders WHERE user_id=? AND status='delivered'",
                        [$me['id']], 0);

$recent = all(
    'SELECT o.*,
            (SELECT COUNT(*) FROM order_items WHERE order_id=o.id) AS item_count,
            (SELECT oi.name FROM order_items oi WHERE oi.order_id=o.id ORDER BY oi.id LIMIT 1)
              AS first_item
       FROM orders o WHERE o.user_id=? ORDER BY o.id DESC LIMIT 4',
    [$me['id']]
);

/* How complete the account is — a nudge towards details checkout needs. */
$missing = [];
if (!trim((string) $me['phone']))   { $missing['phone']   = 'a phone number'; }
if (!trim((string) $me['address'])) { $missing['address'] = 'a delivery address'; }
if (!trim((string) $me['city']))    { $missing['city']    = 'your town or city'; }
if (!trim((string) ($me['region'] ?? ''))) {
    $missing['region'] = ($me['country_code'] ?? '')
        ? 'your ' . strtolower(region_label($me['country_code']))
        : 'the country and county you are in';
}

/* The shop, if this account also sells. */
$myShop = $me['role'] === 'seller'
    ? one('SELECT shop_name, slug, status FROM sellers WHERE user_id=?', [$me['id']])
    : null;

$pageTitle = 'My account — ' . SITE_SHORT;
$noIndex  = true;   // a personal page: keep it out of search results
$barTitle  = 'My account';
$crumbs    = ['My account' => null];

require __DIR__ . '/includes/header.php';
?>

<!-- ------------------------------------------------------------ hero band -->
<section class="acct-hero">
  <div class="wrap">
    <div class="acct-hero-inner">
      <span class="acct-avatar"><?= e(strtoupper(mb_substr($me['name'], 0, 1))) ?></span>

      <div class="acct-id">
        <h1><?= e($me['name']) ?></h1>
        <p class="acct-email"><i class="fa fa-envelope-o"></i> <?= e($me['email']) ?></p>
        <div class="acct-chips">
          <span class="acct-chip"><i class="fa fa-user-o"></i>
            <?= e($me['role'] === 'buyer' ? 'Buyer' : ucfirst($me['role'])) ?> account</span>
          <span class="acct-chip"><i class="fa fa-calendar-o"></i>
            Member since <?= e(date('F Y', strtotime($me['created_at']))) ?></span>
          <?php if (!empty($me['last_login'])): ?>
            <span class="acct-chip"><i class="fa fa-clock-o"></i>
              Last signed in <?= e(date_nice($me['last_login'])) ?></span>
          <?php endif; ?>
        </div>
      </div>

      <div class="acct-hero-actions">
        <?php if ($me['role'] === 'admin'): ?>
          <a class="btn btn-light" href="<?= e(url('admin/index.php')) ?>">
            <i class="fa fa-tachometer"></i> Admin dashboard</a>
        <?php elseif ($myShop): ?>
          <a class="btn btn-light" href="<?= e(url('seller/index.php')) ?>">
            <i class="fa fa-dashboard"></i> Seller dashboard</a>
          <?php if ($myShop['status'] === 'approved'): ?>
            <a class="btn btn-ghost" href="<?= e(url('shop.php?slug=' . urlencode($myShop['slug']))) ?>">
              <i class="fa fa-external-link"></i> View my shop</a>
          <?php endif; ?>
        <?php else: ?>
          <a class="btn btn-gold" href="<?= e(url('become-seller.php')) ?>">
            <i class="fa fa-shopping-bag"></i> Start selling</a>
        <?php endif; ?>
        <a class="btn btn-ghost" href="<?= e(url('marketplace.php')) ?>">
          <i class="fa fa-th-large"></i> Browse the marketplace</a>
      </div>
    </div>
  </div>
</section>

<section class="section section-tight">
  <div class="wrap">
    <?= flash_render() ?>

    <!-- ----------------------------------------------------------- figures -->
    <div class="acct-stats">
      <div class="acct-stat">
        <span class="acct-stat-icon"><i class="fa fa-shopping-basket"></i></span>
        <span>
          <strong><?= number_format($orderCount) ?></strong>
          <small><?= $orderCount === 1 ? 'Order placed' : 'Orders placed' ?></small>
        </span>
      </div>
      <div class="acct-stat">
        <span class="acct-stat-icon gold"><i class="fa fa-money"></i></span>
        <span>
          <strong><?= e(money($spent)) ?></strong>
          <small>Spent with our sellers</small>
        </span>
      </div>
      <div class="acct-stat">
        <span class="acct-stat-icon blue"><i class="fa fa-truck"></i></span>
        <span>
          <strong><?= number_format($inProgress) ?></strong>
          <small>On the way to you</small>
        </span>
      </div>
      <div class="acct-stat">
        <span class="acct-stat-icon green"><i class="fa fa-check-circle"></i></span>
        <span>
          <strong><?= number_format($delivered) ?></strong>
          <small>Delivered</small>
        </span>
      </div>
    </div>

    <?php if ($missing): ?>
      <div class="alert alert-warn">
        <i class="fa fa-info-circle"></i>
        <span>
          Checkout will be quicker once we have <?= e(sentence_list($missing)) ?>.
          <a href="#details" data-go-panel="details"><strong>Add it now</strong></a>.
        </span>
      </div>
    <?php endif; ?>

    <!-- -------------------------------------------------------------- tabs -->
    <div class="panel-tabs" id="accountTabs">
      <button type="button" class="active" data-panel="overview">
        <i class="fa fa-home"></i> Overview</button>
      <button type="button" data-panel="details">
        <i class="fa fa-user-o"></i> My details</button>
      <button type="button" data-panel="security">
        <i class="fa fa-lock"></i> Security</button>
    </div>

    <!-- ===================================================== overview pane -->
    <div class="panel active" id="overview">
      <div class="acct-grid">

        <div>
          <div class="card">
            <div class="card-pad" style="padding-bottom:0">
              <div class="flex between items-center wrap-flex">
                <h3 style="font-size:1.15rem;margin:0">Recent orders</h3>
                <?php if ($recent): ?>
                  <a class="small" href="<?= e(url('my-orders.php')) ?>">See all orders &rarr;</a>
                <?php endif; ?>
              </div>
            </div>

            <?php if ($recent): ?>
              <div class="card-pad">
                <?php foreach ($recent as $o): ?>
                  <article class="order-row">
                    <div class="order-row-head">
                      <div>
                        <a class="order-no" href="<?= e(url('order-success.php?id=' . (int) $o['id'])) ?>">
                          <?= e($o['order_no']) ?></a>
                        <p class="order-sub">
                          <?= e(date_nice($o['created_at'])) ?> ·
                          <?= (int) $o['item_count'] ?>
                          <?= (int) $o['item_count'] === 1 ? 'item' : 'items' ?>
                          <?php if ($o['first_item']): ?>
                            · <?= e(excerpt($o['first_item'], 34)) ?>
                          <?php endif; ?>
                        </p>
                      </div>
                      <div class="order-row-right">
                        <span class="order-total"><?= e(money($o['total'])) ?></span>
                        <?= status_badge($o['status']) ?>
                      </div>
                    </div>
                    <?= order_track($o['status']) ?>
                  </article>
                <?php endforeach; ?>
              </div>
            <?php else: ?>
              <div class="card-pad">
                <div class="acct-empty">
                  <i class="fa fa-shopping-basket"></i>
                  <h4>No orders yet</h4>
                  <p>When you buy from one of our sellers, the order and its progress show up
                     here.</p>
                  <a class="btn" href="<?= e(url('marketplace.php')) ?>">
                    <i class="fa fa-search"></i> Find something to buy</a>
                </div>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <aside class="acct-side">
          <!-- delivery address -->
          <div class="card card-pad">
            <h4 class="acct-side-title"><i class="fa fa-map-marker"></i> Delivery address</h4>
            <?php if (trim((string) $me['address'])): ?>
              <address class="acct-address">
                <strong><?= e($me['name']) ?></strong><br>
                <?= nl2br(e($me['address'])) ?><br>
                <?= e(place_line($me)) ?>
                <?php if ($me['phone']): ?><br><?= e($me['phone']) ?><?php endif; ?>
              </address>
            <?php else: ?>
              <p class="small muted">No address saved yet. Adding one makes checkout faster.</p>
            <?php endif; ?>
            <button class="btn btn-sm btn-outline btn-block" type="button" data-go-panel="details">
              <i class="fa fa-pencil"></i>
              <?= trim((string) $me['address']) ? 'Change it' : 'Add an address' ?>
            </button>
          </div>

          <!-- shortcuts -->
          <div class="card card-pad">
            <h4 class="acct-side-title"><i class="fa fa-bolt"></i> Quick links</h4>
            <a class="acct-link" href="<?= e(url('my-orders.php')) ?>">
              <i class="fa fa-file-text-o"></i> <span>All my orders</span>
              <?php if ($inProgress): ?><em><?= $inProgress ?> active</em><?php endif; ?>
            </a>
            <a class="acct-link" href="<?= e(url('marketplace.php')) ?>">
              <i class="fa fa-th-large"></i> <span>Browse the marketplace</span>
            </a>
            <a class="acct-link" href="<?= e(url('sellers.php')) ?>">
              <i class="fa fa-users"></i> <span>Our sellers</span>
            </a>
            <a class="acct-link" href="<?= e(url('contact.php')) ?>">
              <i class="fa fa-life-ring"></i> <span>Get help</span>
            </a>
          </div>

          <?php if (!$myShop && $me['role'] === 'buyer'): ?>
            <div class="card card-pad acct-sell">
              <h4><i class="fa fa-shopping-bag"></i> Sell on the marketplace</h4>
              <p class="small">Have produce, materials or a service to offer? Open a shop and
                 reach buyers across Liberia.</p>
              <a class="btn btn-gold btn-sm btn-block"
                 href="<?= e(url('become-seller.php')) ?>">Apply to sell</a>
            </div>
          <?php endif; ?>
        </aside>
      </div>
    </div>

    <!-- ====================================================== details pane -->
    <div class="panel" id="details">
      <div class="card card-pad acct-form">
        <h3 style="font-size:1.15rem">Your details</h3>
        <p class="muted small" style="margin-top:-.4rem">
          We use these to deliver your orders. Only the seller handling an order of yours
          ever sees them.
        </p>

        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="profile">

          <div class="field-row">
            <div class="field">
              <label for="name">Full name <span class="req">*</span></label>
              <input id="name" name="name" required value="<?= e($me['name']) ?>">
            </div>
            <div class="field">
              <label for="phone">Phone number</label>
              <input id="phone" name="phone" type="tel" value="<?= e($me['phone']) ?>"
                     placeholder="+231 ...">
              <p class="hint">The seller calls this number to arrange delivery.</p>
            </div>
          </div>

          <div class="field">
            <label for="email">Email address <span class="req">*</span></label>
            <input id="email" name="email" type="email" required value="<?= e($me['email']) ?>">
            <p class="hint">Order confirmations and updates are sent here.</p>
          </div>

          <hr>

          <div class="field">
            <label for="address">Delivery address</label>
            <input id="address" name="address" value="<?= e($me['address']) ?>"
                   placeholder="House number, street, district">
          </div>

          <?php place_fields($me, [], false); ?>

          <div class="field">
            <label for="city">Town / city</label>
            <input id="city" name="city" value="<?= e($me['city']) ?>">
          </div>

          <button class="btn" type="submit"><i class="fa fa-save"></i> Save my details</button>
        </form>
      </div>
    </div>

    <!-- ===================================================== security pane -->
    <div class="panel" id="security">
      <div class="acct-grid">
        <div class="card card-pad acct-form">
          <h3 style="font-size:1.15rem">Change your password</h3>
          <p class="muted small" style="margin-top:-.4rem">
            Pick something you do not use anywhere else. Eight characters or more.
          </p>

          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="password">

            <div class="field">
              <label for="current">Current password</label>
              <?= password_input('current', 'current', [
                  'required'     => true,
                  'autocomplete' => 'current-password',
              ]) ?>
            </div>

            <div class="field-row">
              <div class="field">
                <label for="new">New password</label>
                <?= password_input('new', 'new', [
                    'minlength'    => 8,
                    'required'     => true,
                    'autocomplete' => 'new-password',
                ]) ?>
              </div>
              <div class="field">
                <label for="confirm">Repeat the new password</label>
                <?= password_input('confirm', 'confirm', [
                    'minlength'    => 8,
                    'required'     => true,
                    'autocomplete' => 'new-password',
                    'data-match'   => '#new',
                ]) ?>
              </div>
            </div>

            <button class="btn btn-dark" type="submit">
              <i class="fa fa-key"></i> Change password</button>
          </form>
        </div>

        <aside class="acct-side">
          <div class="card card-pad">
            <h4 class="acct-side-title"><i class="fa fa-shield"></i> This account</h4>
            <div class="summary-row"><span>Account type</span>
              <span><?= e(ucfirst($me['role'])) ?></span></div>
            <div class="summary-row"><span>Opened</span>
              <span><?= e(date('j M Y', strtotime($me['created_at']))) ?></span></div>
            <?php if (!empty($me['last_login'])): ?>
              <div class="summary-row"><span>Last sign-in</span>
                <span><?= e(date('j M Y', strtotime($me['last_login']))) ?></span></div>
            <?php endif; ?>
            <div class="summary-row"><span>Status</span>
              <span><?= status_badge($me['status'] ?? 'active') ?></span></div>
          </div>

          <div class="card card-pad">
            <h4 class="acct-side-title"><i class="fa fa-lightbulb-o"></i> Staying safe</h4>
            <ul class="acct-tips">
              <li>We will never ask for your password by email or on the phone.</li>
              <li>Pay only through the methods shown at checkout.</li>
              <li>If an offer seems too good, tell us before you pay.</li>
            </ul>
            <a class="btn btn-sm btn-outline btn-block" href="<?= e(url('contact.php')) ?>">
              <i class="fa fa-flag"></i> Report a problem</a>
          </div>
        </aside>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
