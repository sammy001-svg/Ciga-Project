<?php
/**
 * Shown to a seller whose shop is awaiting approval or has been suspended.
 */

require_once __DIR__ . '/includes/auth.php';
require_login();

$s = current_seller();
if (!$s) {
    redirect('become-seller.php');
}
if ($s['status'] === 'approved') {
    redirect(subscription_ok($s) ? 'seller/index.php' : 'subscription.php');
}
// A shop waiting on its first subscription payment belongs on that page, not
// here: here it would be told to wait for a review that is not what is due.
if ($s['status'] === 'pending' && subs_enabled() && active_packages()) {
    redirect('subscription.php');
}

$pageTitle = 'Your shop — ' . SITE_SHORT;
$noIndex  = true;   // a personal page: keep it out of search results
$barTitle  = 'Your shop';
$crumbs    = ['Seller' => null];

require __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="wrap">
    <div class="auth-wrap">
      <div class="auth-card text-center">

        <?php if ($s['status'] === 'pending'): ?>
          <div class="confirm-icon" style="background:var(--grad-gold)">
            <i class="fa fa-clock-o"></i>
          </div>
          <h2>We are reviewing your shop</h2>
          <p class="lead">
            <strong><?= e($s['shop_name']) ?></strong> was submitted on
            <?= e(date_nice($s['created_at'])) ?>. Our team checks every seller before their
            products go live — usually within one working day.
          </p>
          <p class="muted">We will email <strong><?= e(current_user()['email']) ?></strong> as
             soon as it is approved. If you need to change anything in the meantime, or it has
             been longer than that, just get in touch.</p>

        <?php else: ?>
          <div class="confirm-icon" style="background:#c62828">
            <i class="fa fa-ban"></i>
          </div>
          <h2>Your shop has been suspended</h2>
          <p class="lead"><strong><?= e($s['shop_name']) ?></strong> is not currently visible on
             the marketplace.</p>
          <?php if ($s['reject_reason']): ?>
            <div class="alert alert-warn" style="text-align:left">
              <i class="fa fa-exclamation-circle"></i>
              <span><strong>Reason given:</strong> <?= e($s['reject_reason']) ?></span>
            </div>
          <?php endif; ?>
          <p class="muted">Please contact our team to sort it out.</p>
        <?php endif; ?>

        <div class="flex gap-2 wrap-flex mt-3" style="justify-content:center">
          <a class="btn" href="<?= e(url('contact.php')) ?>">
            <i class="fa fa-envelope-o"></i> Contact the team
          </a>
          <a class="btn btn-outline" href="tel:<?= e(preg_replace('/\s+/', '', setting('phone', ''))) ?>">
            <i class="fa fa-phone"></i> <?= e(setting('phone', '')) ?>
          </a>
        </div>

        <div class="auth-foot">
          Meanwhile you can <a href="<?= e(url('marketplace.php')) ?>">browse the marketplace</a>
          as a buyer.
        </div>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
