<?php
/**
 * Sign in.
 */

require_once __DIR__ . '/includes/auth.php';

if (logged_in()) {
    redirect(home_for_role());
}

$email = '';

if (is_post()) {
    csrf_check();
    $email = strtolower(input('email'));
    $error = attempt_login($email, $_POST['password'] ?? '');

    if ($error) {
        flash($error, 'error');
    } else {
        $to = $_SESSION['after_login'] ?? '';
        unset($_SESSION['after_login']);
        flash('Welcome back, ' . explode(' ', current_user()['name'])[0] . '.', 'success');
        redirect($to ?: home_for_role());
    }
}

$pageTitle = 'Sign in — ' . SITE_SHORT . ' Marketplace';
$noIndex  = true;   // a personal page: keep it out of search results
$barTitle  = 'Sign in';
$crumbs    = ['Sign in' => null];

require __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="wrap">
    <div class="auth-wrap">
      <div class="auth-card">

        <div class="tabs">
          <a class="active" href="<?= e(url('login.php')) ?>">Sign in</a>
          <a href="<?= e(url('register.php')) ?>">Create an account</a>
        </div>

        <h2>Welcome back</h2>
        <p class="lead">Sign in to buy, to manage your shop, or to track an order.</p>

        <?= flash_render() ?>

        <form method="post">
          <?= csrf_field() ?>

          <div class="field">
            <label for="email">Email address</label>
            <input id="email" name="email" type="email" required autocomplete="email"
                   value="<?= e($email) ?>" autofocus>
          </div>

          <div class="field">
            <label for="password">Password</label>
            <?= password_input('password', 'password', [
                'required'     => true,
                'autocomplete' => 'current-password',
            ]) ?>
          </div>

          <div class="flex between items-center mb-2 wrap-flex" style="gap:10px">
            <label class="check">
              <input type="checkbox" name="remember" value="1">
              <span>Keep me signed in</span>
            </label>
            <a class="small" href="<?= e(url('forgot-password.php')) ?>">Forgot your password?</a>
          </div>

          <button class="btn btn-lg btn-block" type="submit">
            <i class="fa fa-sign-in"></i> Sign in
          </button>
        </form>

        <div class="auth-foot">
          New here? <a href="<?= e(url('register.php')) ?>">Create a free account</a>
          &nbsp;·&nbsp;
          <a href="<?= e(url('become-seller.php')) ?>">Sell with us</a>
        </div>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
