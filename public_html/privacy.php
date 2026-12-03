<?php
/**
 * Privacy policy. Starting wording — edit from Admin > Pages (slug: privacy).
 */

require_once __DIR__ . '/includes/cart.php';

$page = one("SELECT * FROM pages WHERE slug='privacy'");

$pageTitle = 'Privacy policy — ' . SITE_NAME;
$barTitle  = $page['title'] ?? 'Privacy policy';
$crumbs    = ['Privacy' => null];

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
          <span>This is standard starting wording. Please have it reviewed, then edit it under
                <strong>Admin &rarr; Pages</strong>.</span>
        </div>

        <p class="lead">This policy explains what personal information
           <?= e(setting('company_legal', SITE_NAME)) ?> collects through this website, why we
           collect it, and what you can ask us to do with it.</p>

        <h2>What we collect</h2>
        <ul>
          <li><strong>Account details</strong> — your name, email address, phone number and, if
              you give it, your address.</li>
          <li><strong>Seller details</strong> — your shop name, description, business
              registration number and payout details.</li>
          <li><strong>Order details</strong> — what you ordered, the delivery address, the
              payment method and the order history.</li>
          <li><strong>Messages</strong> — enquiries you send us through the contact form or the
              chat assistant.</li>
          <li><strong>Technical data</strong> — your IP address and the pages you visit, used to
              keep the site secure and working.</li>
        </ul>

        <h2>Why we use it</h2>
        <p>To run your account, process and deliver orders, pay sellers, answer your questions,
           keep the marketplace safe, and meet our legal and tax obligations.</p>

        <h2>Who we share it with</h2>
        <p>When you place an order, the seller receives the details they need in order to fulfil
           and deliver it — your name, phone number and delivery address. We also share data
           with our hosting provider and, where you pay by transfer, with the relevant bank or
           mobile money operator.</p>
        <p>We do not sell your personal information to anyone.</p>

        <h2>The chat assistant</h2>
        <p>Conversations with the assistant on this site are stored so that we can answer
           follow-up questions and improve the answers it gives. Please do not type passwords or
           payment card details into it — we will never ask for them there. If the AI option is
           switched on, the text of your question is sent to our AI provider to generate the
           reply.</p>

        <h2>Cookies</h2>
        <p>We use a session cookie to keep you signed in and to remember what is in your cart.
           It is necessary for the site to work, and it carries no advertising identifier.</p>

        <h2>How long we keep it</h2>
        <p>Account and order records are kept while your account is open and afterwards for as
           long as tax and accounting rules require. Chat transcripts and enquiries are kept for
           up to two years.</p>

        <h2>Your choices</h2>
        <p>You can see and correct your details on your account page. Write to
           <?= e(setting('email', '')) ?> to ask for a copy of your data, to have it corrected,
           or to have your account closed. We will respond within a reasonable period.</p>

        <h2>Security</h2>
        <p>Passwords are stored hashed, never in plain text. Access to the administration area
           is restricted to authorised staff. No system is perfectly secure, so please use a
           strong, unique password and tell us if you notice anything unusual.</p>

        <h2>Contact</h2>
        <p><?= e(setting('company_legal', SITE_NAME)) ?><br>
           <?= e(setting('address', '')) ?><br>
           <?= e(setting('email', '')) ?> &middot; <?= e(setting('phone', '')) ?></p>

        <p class="muted small">Last updated <?= e(date('j F Y')) ?>.</p>
      <?php endif; ?>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
