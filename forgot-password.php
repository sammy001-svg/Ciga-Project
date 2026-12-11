<?php
/**
 * Password reset: request a link, then set a new password with the token.
 */

require_once __DIR__ . '/includes/auth.php';

$token = input('token');
$stage = $token !== '' ? 'reset' : 'request';
$user  = null;

if ($stage === 'reset') {
    $user = one('SELECT * FROM users WHERE reset_token=? AND reset_expires > NOW()', [$token]);
    if (!$user) {
        flash('That reset link has expired or has already been used. Please ask for a new one.', 'error');
        $stage = 'request';
    }
}

if (is_post()) {
    csrf_check();

    /* ---------------------------------------------------- ask for a link */
    if (input('action') === 'request') {
        $email = strtolower(input('email'));
        $found = filter_var($email, FILTER_VALIDATE_EMAIL)
               ? one('SELECT * FROM users WHERE email=?', [$email])
               : null;

        if ($found) {
            $newToken = bin2hex(random_bytes(32));
            update('users', [
                'reset_token'   => $newToken,
                'reset_expires' => date('Y-m-d H:i:s', time() + 3600),
            ], 'id=?', [$found['id']]);

            $link = url('forgot-password.php?token=' . $newToken);
            send_mail(
                $found['email'],
                'Reset your ' . SITE_SHORT . ' password',
                '<p>Hello ' . e($found['name']) . ',</p>'
                . '<p>Use the button below to set a new password. The link works for one hour.</p>'
                . '<p><a href="' . e($link) . '" style="display:inline-block;background:#09a223;'
                . 'color:#fff;padding:12px 22px;border-radius:6px;text-decoration:none;'
                . 'font-weight:600">Set a new password</a></p>'
                . '<p style="color:#888;font-size:13px">If you did not ask for this, you can '
                . 'ignore this email and nothing will change.</p>'
            );
        }

        // The same message either way, so the form cannot be used to find accounts.
        flash('If that email address has an account with us, a reset link is on its way. '
            . 'Please check your inbox and spam folder.', 'success');
        redirect('login.php');
    }

    /* ------------------------------------------------- set the password */
    if (input('action') === 'reset' && $user) {
        $new     = $_POST['password'] ?? '';
        $confirm = $_POST['confirm']  ?? '';

        if (strlen($new) < 8) {
            flash('Your new password must be at least 8 characters long.', 'error');
        } elseif ($new !== $confirm) {
            flash('The two passwords do not match.', 'error');
        } else {
            update('users', [
                'password'      => password_hash($new, PASSWORD_DEFAULT),
                'reset_token'   => null,
                'reset_expires' => null,
            ], 'id=?', [$user['id']]);

            q('DELETE FROM login_attempts WHERE email=?', [$user['email']]);
            log_activity('password_reset', 'Reset their password', (int) $user['id']);

            flash('Your password has been changed. You can sign in now.', 'success');
            redirect('login.php');
        }
    }
}

$pageTitle = 'Reset your password — ' . SITE_SHORT;
$noIndex  = true;   // a personal page: keep it out of search results
$barTitle  = 'Reset your password';
$crumbs    = ['Password' => null];

require __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="wrap">
    <div class="auth-wrap">
      <div class="auth-card">

        <?= flash_render() ?>

        <?php if ($stage === 'request'): ?>
          <h2>Forgot your password?</h2>
          <p class="lead">Give us the email address on your account and we will send you a link
             to set a new password.</p>

          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="request">
            <div class="field">
              <label for="email">Email address</label>
              <input id="email" name="email" type="email" required autofocus autocomplete="email">
            </div>
            <button class="btn btn-lg btn-block" type="submit">
              <i class="fa fa-paper-plane"></i> Send me a reset link
            </button>
          </form>

        <?php else: ?>
          <h2>Choose a new password</h2>
          <p class="lead">You are resetting the password for
             <strong><?= e($user['email']) ?></strong>.</p>

          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reset">
            <input type="hidden" name="token" value="<?= e($token) ?>">

            <div class="field">
              <label for="password">New password</label>
              <?= password_input('password', 'password', [
                  'minlength'    => 8,
                  'required'     => true,
                  'autofocus'    => true,
                  'autocomplete' => 'new-password',
              ]) ?>
              <p class="hint">At least 8 characters.</p>
            </div>

            <div class="field">
              <label for="confirm">Repeat the new password</label>
              <?= password_input('confirm', 'confirm', [
                  'minlength'    => 8,
                  'required'     => true,
                  'autocomplete' => 'new-password',
                  'data-match'   => '#password',
              ]) ?>
            </div>

            <button class="btn btn-lg btn-block" type="submit">
              <i class="fa fa-key"></i> Save my new password
            </button>
          </form>
        <?php endif; ?>

        <div class="auth-foot">
          <a href="<?= e(url('login.php')) ?>">Back to sign in</a>
        </div>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
