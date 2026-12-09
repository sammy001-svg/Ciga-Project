<?php
/**
 * Checkout: delivery details, payment method, place the order.
 */

require_once __DIR__ . '/includes/cart.php';
require_once __DIR__ . '/includes/partials.php';

$items  = cart_items();
$live   = array_values(array_filter($items, fn($i) => $i['status'] === 'approved'));
$totals = cart_totals($live);

if (!$live) {
    flash('Your cart is empty, so there is nothing to check out.', 'info');
    redirect('cart.php');
}

$me = current_user();

/** Payment methods the administrator has switched on. */
$methods = [];
if (setting('payment_cod', '1') === '1') {
    $methods['cash_on_delivery'] = [
        'Cash on delivery',
        'Pay the seller in cash when your order is delivered.',
        'fa-money',
    ];
}
if (setting('payment_bank', '1') === '1') {
    $methods['bank_transfer'] = [
        'Bank transfer',
        'We send you the account details and confirm the order once the transfer lands.',
        'fa-university',
    ];
}
if (setting('payment_mobile', '1') === '1') {
    $methods['mobile_money'] = [
        'Mobile money',
        'Pay by Orange Money or Lonestar MTN Mobile Money using the details we send you.',
        'fa-mobile',
    ];
}
if (!$methods) {
    $methods['cash_on_delivery'] = ['Cash on delivery', 'Pay when your order arrives.', 'fa-money'];
}

$values = [
    'name'    => $me['name']    ?? '',
    'email'   => $me['email']   ?? '',
    'phone'   => $me['phone']   ?? '',
    'address' => $me['address'] ?? '',
    'city'    => $me['city']    ?? '',
    'country_code' => ($me['country_code'] ?? '') ?: DEFAULT_COUNTRY,
    'region_code'  => $me['region_code'] ?? '',
    'notes'   => '',
    'payment_method' => array_key_first($methods),
];
$errors = [];

/* ------------------------------------------------------------- submission */

if (is_post()) {
    csrf_check();

    foreach (array_keys($values) as $k) {
        $values[$k] = mb_substr(input($k), 0, $k === 'notes' ? 1000 : 255);
    }

    if (mb_strlen($values['name']) < 2)                                  $errors['name']    = 'Please give the name for the delivery.';
    if (!filter_var($values['email'], FILTER_VALIDATE_EMAIL))            $errors['email']   = 'Please give a valid email address.';
    if (mb_strlen(preg_replace('/\D/', '', $values['phone'])) < 7)       $errors['phone']   = 'Please give a phone number the seller can reach you on.';
    if (mb_strlen($values['address']) < 5)                               $errors['address'] = 'Please give the delivery address.';
    if (mb_strlen($values['city']) < 2)                                  $errors['city']    = 'Please give the town or city.';

    [$cc, $cName, $rc, $rName] = resolve_place($values['country_code'], $values['region_code']);
    if (!$cc)      $errors['country_code'] = 'Please choose the delivery country.';
    elseif (!$rc)  $errors['region_code']  = 'Please choose the delivery ' . strtolower(region_label($cc)) . '.';

    if (!isset($methods[$values['payment_method']]))                     $errors['payment_method'] = 'Please choose how you would like to pay.';

    if (!$errors) {
        [$orderId, $err] = place_order($values + [
            'country' => $cName, 'region' => $rName, 'region_code' => $rc, 'country_code' => $cc,
        ]);

        if ($err) {
            flash($err, 'error');
        } else {
            // Remember the buyer's details for next time.
            if ($me) {
                update('users', [
                    'phone'        => $values['phone'],
                    'address'      => $values['address'],
                    'city'         => $values['city'],
                    'country_code' => $cc,
                    'country'      => $cName,
                    'region_code'  => $rc,
                    'region'       => $rName,
                ], 'id=?', [$me['id']]);
            }
            $_SESSION['last_order'] = $orderId;
            redirect('order-success.php?id=' . $orderId);
        }
    } else {
        flash('Please check the highlighted fields below.', 'error');
    }
}

$pageTitle = 'Checkout — ' . SITE_SHORT . ' Marketplace';
$noIndex  = true;   // a personal page: keep it out of search results
$barTitle  = 'Checkout';
$crumbs    = ['Marketplace' => 'marketplace.php', 'Cart' => 'cart.php', 'Checkout' => null];
$barImage  = 'mining.jpg';

require __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="wrap">
    <?php checkout_steps('checkout'); ?>
    <?= flash_render() ?>

    <?php if (count($items) > count($live)): ?>
      <div class="alert alert-warn">
        <i class="fa fa-exclamation-circle"></i>
        <span>One or more items were withdrawn by their seller and have been left out of this
              order. <a href="<?= e(url('cart.php')) ?>">Review your cart</a>.</span>
      </div>
    <?php endif; ?>

    <form method="post">
      <?= csrf_field() ?>

      <div class="cart-layout grid">
        <div>

          <!-- ------------------------------------------ delivery details -->
          <div class="card card-pad">
            <h3 style="font-size:1.25rem">Delivery details</h3>

            <?php if (!$me): ?>
              <div class="alert alert-info">
                <i class="fa fa-info-circle"></i>
                <span>You are checking out as a guest.
                  <a href="<?= e(url('login.php')) ?>">Sign in</a> or
                  <a href="<?= e(url('register.php')) ?>">create an account</a>
                  to track this order later.</span>
              </div>
            <?php endif; ?>

            <div class="field-row">
              <div class="field">
                <label for="name">Full name <span class="req">*</span></label>
                <input id="name" name="name" required
                       class="<?= isset($errors['name']) ? 'input-error' : '' ?>"
                       value="<?= e($values['name']) ?>">
                <?php if (isset($errors['name'])): ?>
                  <div class="error-text"><?= e($errors['name']) ?></div>
                <?php endif; ?>
              </div>
              <div class="field">
                <label for="phone">Phone number <span class="req">*</span></label>
                <input id="phone" name="phone" type="tel" required
                       class="<?= isset($errors['phone']) ? 'input-error' : '' ?>"
                       placeholder="+231…" value="<?= e($values['phone']) ?>">
                <?php if (isset($errors['phone'])): ?>
                  <div class="error-text"><?= e($errors['phone']) ?></div>
                <?php endif; ?>
              </div>
            </div>

            <div class="field">
              <label for="email">Email address <span class="req">*</span></label>
              <input id="email" name="email" type="email" required
                     class="<?= isset($errors['email']) ? 'input-error' : '' ?>"
                     value="<?= e($values['email']) ?>">
              <p class="hint">Your order number and updates are sent here.</p>
              <?php if (isset($errors['email'])): ?>
                <div class="error-text"><?= e($errors['email']) ?></div>
              <?php endif; ?>
            </div>

            <div class="field">
              <label for="address">Delivery address <span class="req">*</span></label>
              <input id="address" name="address" required
                     class="<?= isset($errors['address']) ? 'input-error' : '' ?>"
                     placeholder="Street, building, landmark" value="<?= e($values['address']) ?>">
              <?php if (isset($errors['address'])): ?>
                <div class="error-text"><?= e($errors['address']) ?></div>
              <?php endif; ?>
            </div>

            <?php place_fields($values, $errors); ?>

            <div class="field">
              <label for="city">Town / city <span class="req">*</span></label>
              <input id="city" name="city" required
                     class="<?= isset($errors['city']) ? 'input-error' : '' ?>"
                     value="<?= e($values['city']) ?>">
              <?php if (isset($errors['city'])): ?>
                <div class="error-text"><?= e($errors['city']) ?></div>
              <?php endif; ?>
            </div>

            <div class="field">
              <label for="notes">Delivery notes <span class="muted">(optional)</span></label>
              <textarea id="notes" name="notes" style="min-height:90px"
                        placeholder="Directions, preferred delivery time, anything the seller should know."><?= e($values['notes']) ?></textarea>
            </div>
          </div>

          <!-- ------------------------------------------------- payment -->
          <div class="card card-pad mt-3">
            <h3 style="font-size:1.25rem">How would you like to pay?</h3>

            <?php foreach ($methods as $key => [$label, $desc, $icon]): ?>
              <label class="pay-option <?= $values['payment_method'] === $key ? 'selected' : '' ?>">
                <input type="radio" name="payment_method" value="<?= e($key) ?>"
                       <?= $values['payment_method'] === $key ? 'checked' : '' ?>>
                <i class="fa <?= e($icon) ?>" style="font-size:1.3rem;color:var(--green);
                   margin-top:.1em"></i>
                <span>
                  <strong><?= e($label) ?></strong>
                  <p><?= e($desc) ?></p>
                </span>
              </label>
            <?php endforeach; ?>

            <?php if (isset($errors['payment_method'])): ?>
              <div class="error-text"><?= e($errors['payment_method']) ?></div>
            <?php endif; ?>

            <label class="check mt-3">
              <input type="checkbox" required>
              <span>I have read and accept the
                <a href="<?= e(url('terms.php')) ?>" target="_blank">terms of sale</a>, and I
                understand that delivery is arranged directly with the seller.</span>
            </label>
          </div>
        </div>

        <!-- ------------------------------------------------- summary -->
        <aside>
          <div class="summary">
            <h4>Your order</h4>

            <?php foreach ($live as $it): ?>
              <div class="summary-row" style="align-items:flex-start">
                <span style="flex:1">
                  <?= e(excerpt($it['name'], 46)) ?>
                  <span class="muted">&times; <?= (int) $it['qty'] ?></span>
                </span>
                <span><?= e(money(effective_price($it) * (int) $it['qty'])) ?></span>
              </div>
            <?php endforeach; ?>

            <hr style="margin:1rem 0">

            <div class="summary-row">
              <span>Subtotal</span><span><?= e(money($totals['subtotal'])) ?></span>
            </div>
            <div class="summary-row">
              <span>Delivery</span>
              <span><?= $totals['shipping'] > 0 ? e(money($totals['shipping'])) : 'With seller' ?></span>
            </div>

            <div class="summary-total">
              <span>Total</span><strong><?= e(money($totals['total'])) ?></strong>
            </div>

            <button class="btn btn-lg btn-block mt-3" type="submit">
              <i class="fa fa-check-circle"></i> Place the order
            </button>

            <a class="btn btn-sm btn-outline btn-block mt-2" href="<?= e(url('cart.php')) ?>">
              Back to the cart
            </a>
          </div>
        </aside>
      </div>
    </form>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
