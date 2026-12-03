<?php
/**
 * Terms of use. The text is a starting point — have it reviewed before launch
 * and edit it from Admin > Pages (slug: terms).
 */

require_once __DIR__ . '/includes/cart.php';

$page = one("SELECT * FROM pages WHERE slug='terms'");

$pageTitle = 'Terms of use — ' . SITE_NAME;
$barTitle  = $page['title'] ?? 'Terms of use';
$crumbs    = ['Terms' => null];

require __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="wrap">
    <div class="prose" style="max-width:820px;margin:0 auto">

      <?php if (!empty($page['body'])): ?>
        <?php foreach (preg_split('/\n\s*\n/', trim($page['body'])) as $para): ?>
          <p><?= nl2br(e(trim($para))) ?></p>
        <?php endforeach; ?>

      <?php else: ?>
        <div class="alert alert-info">
          <i class="fa fa-info-circle"></i>
          <span>This is standard starting wording. Please have it reviewed by a legal adviser,
                then edit it under <strong>Admin &rarr; Pages</strong>.</span>
        </div>

        <p class="lead">These terms govern the use of the <?= e(SITE_NAME) ?> website and
           marketplace. By creating an account or placing an order you accept them.</p>

        <h2>1. Who we are</h2>
        <p><?= e(setting('company_legal', SITE_NAME)) ?>, of
           <?= e(setting('address', '')) ?>, operates this website and the marketplace on it.
           You can reach us at <?= e(setting('email', '')) ?> or
           <?= e(setting('phone', '')) ?>.</p>

        <h2>2. Accounts</h2>
        <p>You must give accurate details when you register, keep your password to yourself and
           tell us promptly if you believe someone else has used your account. You are
           responsible for what happens under your account.</p>
        <p>We may suspend an account that breaks these terms, is used to mislead buyers, or is
           used for anything unlawful.</p>

        <h2>3. Selling on the marketplace</h2>
        <p>Sellers are independent businesses, not our employees or agents. If you sell here you
           agree that:</p>
        <ul>
          <li>you have the right to sell what you list, and the listing describes it accurately;</li>
          <li>your prices, units, stock levels and delivery terms are kept up to date;</li>
          <li>you will fulfil accepted orders, or tell the buyer promptly if you cannot;</li>
          <li>you hold any licence or permit that the goods or services require;</li>
          <li>you will not list anything prohibited by law or by our published category rules.</li>
        </ul>
        <p>We review shops and listings before they appear, but that review is not a guarantee
           of quality. We may decline, edit or remove a listing.</p>

        <h2>4. Commission and payouts</h2>
        <p>Listing is free. We charge commission on completed sales at the rate shown in your
           seller dashboard — currently
           <?= e(setting('commission_rate', (string) DEFAULT_COMMISSION)) ?>%. Commission is
           deducted from your payout. Payouts are made to the account you give us, after the
           buyer has received the goods and any dispute period has passed.</p>

        <h2>5. Buying on the marketplace</h2>
        <p>Your contract for the goods is with the seller. We provide the platform, hold the
           order record, and help resolve problems between the two sides.</p>
        <p>Report a damaged or incorrect item within 48 hours of delivery, through
           <strong>My orders</strong> or by replying to your order email, and we will take it up
           with the seller. Where a seller is at fault we will press for a replacement or a
           refund.</p>

        <h2>6. Payment and delivery</h2>
        <p>Payment methods are shown at checkout. Where you pay by transfer, your order moves
           forward once payment is confirmed. Delivery is arranged by the seller; timescales
           quoted on the site are estimates, not guarantees.</p>

        <h2>7. Prohibited use</h2>
        <p>You may not use this site to post anything unlawful, misleading or infringing; to
           collect other users' data; to attempt to breach its security; or to interfere with
           its operation.</p>

        <h2>8. Our liability</h2>
        <p>We provide the marketplace with reasonable care, but we do not warrant that it will
           be uninterrupted or error-free. Nothing in these terms limits liability that cannot
           be limited by law.</p>

        <h2>9. Changes</h2>
        <p>We may update these terms. The version on this page is the one that applies, and we
           will give notice of material changes to registered users.</p>

        <h2>10. Governing law</h2>
        <p>These terms are governed by the laws of the Republic of Liberia, and disputes are
           subject to the jurisdiction of its courts.</p>

        <p class="muted small">Last updated <?= e(date('j F Y')) ?>.</p>
      <?php endif; ?>

      <hr>
      <p>Questions about these terms? Email
        <a href="mailto:<?= e(setting('email', '')) ?>"><?= e(setting('email', '')) ?></a>
        or call <?= e(setting('phone', '')) ?>.</p>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
