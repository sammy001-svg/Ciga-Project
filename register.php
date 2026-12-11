<?php
/**
 * Create a buyer account. Sellers continue from here to become-seller.php.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/partials.php';

if (logged_in()) {
    redirect(home_for_role());
}

$v = [
    'name'         => '',
    'email'        => '',
    'phone'        => '',
    'country_code' => DEFAULT_COUNTRY,
    'region_code'  => '',
    'intent'       => input('as') === 'seller' ? 'seller' : 'buyer',
];

if (is_post()) {
    csrf_check();

    foreach (['name', 'email', 'phone', 'country_code', 'region_code'] as $k) {
        $v[$k] = input($k);
    }
    $v['intent'] = input('intent') === 'seller' ? 'seller' : 'buyer';

    if (empty($_POST['agree'])) {
        flash('Please accept the terms to create an account.', 'error');
    } else {
        [$id, $err] = create_user([
            'name'             => $v['name'],
            'email'            => $v['email'],
            'phone'            => $v['phone'],
            'password'         => $_POST['password'] ?? '',
            'password_confirm' => $_POST['password_confirm'] ?? '',
            'country_code'     => $v['country_code'],
            'region_code'      => $v['region_code'],
            'place_required'   => true,
        ], 'buyer');

        if ($err) {
            flash($err, 'error');
        } else {
            login_as($id);

            send_mail(
                $v['email'],
                'Welcome to the ' . SITE_SHORT . ' marketplace',
                '<p>Hello ' . e($v['name']) . ',</p>'
                . '<p>Your account is ready. You can now buy from any seller on the marketplace, '
                . 'and track your orders from your account page.</p>'
                . '<p>If you run a business and would like to sell with us, open '
                . '<strong>Become a Seller</strong> on the site — listing is free.</p>'
            );

            if ($v['intent'] === 'seller') {
                flash('Your account is ready. Now tell us about your business.', 'success');
                redirect('become-seller.php');
            }
            flash('Welcome to ' . SITE_SHORT . '. Your account is ready.', 'success');
            redirect('account.php');
        }
    }
}

$pageTitle = 'Create an account — ' . SITE_SHORT . ' Marketplace';
$noIndex  = true;   // a personal page: keep it out of search results
$barTitle  = 'Create an account';
$crumbs    = ['Register' => null];

require __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="wrap">
    <div class="auth-wrap">
      <div class="auth-card">

        <div class="tabs">
          <a href="<?= e(url('login.php')) ?>">Sign in</a>
          <a class="active" href="<?= e(url('register.php')) ?>">Create an account</a>
        </div>

        <h2>Join the marketplace</h2>
        <p class="lead">One free account lets you buy from any seller — and open your own shop
           whenever you are ready.</p>

        <?= flash_render() ?>

        <form method="post">
          <?= csrf_field() ?>

          <div class="field">
            <label for="name">Full name <span class="req">*</span></label>
            <input id="name" name="name" required autocomplete="name" value="<?= e($v['name']) ?>" autofocus>
          </div>

          <div class="field-row">
            <div class="field">
              <label for="email">Email address <span class="req">*</span></label>
              <input id="email" name="email" type="email" required autocomplete="email"
                     value="<?= e($v['email']) ?>">
            </div>
            <div class="field">
              <label for="phone">Phone number</label>
              <input id="phone" name="phone" type="tel" autocomplete="tel"
                     placeholder="+231…" value="<?= e($v['phone']) ?>">
            </div>
          </div>

          <?php place_fields($v); ?>
          <p class="hint">We use this to show you sellers and delivery options near you.</p>

          <div class="field">
            <label for="password">Password <span class="req">*</span></label>
            <?= password_input('password', 'password', [
                'minlength'    => 8,
                'required'     => true,
                'autocomplete' => 'new-password',
            ]) ?>
            <p class="hint">At least 8 characters. Use something you do not use elsewhere.</p>
          </div>

          <div class="field">
            <label for="password_confirm">Confirm password <span class="req">*</span></label>
            <?= password_input('password_confirm', 'password_confirm', [
                'minlength'    => 8,
                'required'     => true,
                'autocomplete' => 'new-password',
                'data-match'   => '#password',
            ]) ?>
          </div>

          <div class="field">
            <label>What brings you here?</label>
            <label class="pay-option <?= $v['intent'] === 'buyer' ? 'selected' : '' ?>">
              <input type="radio" name="intent" value="buyer" <?= $v['intent'] === 'buyer' ? 'checked' : '' ?>>
              <i class="fa fa-shopping-cart" style="font-size:1.2rem;color:var(--green)"></i>
              <span><strong>I want to buy</strong><p>Browse and order from verified sellers.</p></span>
            </label>
            <label class="pay-option <?= $v['intent'] === 'seller' ? 'selected' : '' ?>">
              <input type="radio" name="intent" value="seller" <?= $v['intent'] === 'seller' ? 'checked' : '' ?>>
              <i class="fa fa-shopping-bag" style="font-size:1.2rem;color:var(--gold)"></i>
              <span><strong>I want to sell</strong><p>Post products and reach buyers across the region.</p></span>
            </label>
          </div>

          <label class="check mb-2">
            <input type="checkbox" name="agree" value="1" required>
            <span>I accept the <a href="<?= e(url('terms.php')) ?>" target="_blank">terms of use</a>
                  and <a href="<?= e(url('privacy.php')) ?>" target="_blank">privacy policy</a>.</span>
          </label>

          <button class="btn btn-lg btn-block" type="submit">
            <i class="fa fa-user-plus"></i> Create my account
          </button>
        </form>

        <div class="auth-foot">
          Already registered? <a href="<?= e(url('login.php')) ?>">Sign in instead</a>
        </div>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
