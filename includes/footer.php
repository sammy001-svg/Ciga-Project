<?php
/**
 * Public site footer: contact strip, link columns, newsletter, chatbot widget.
 */

$footProperties = $navProperties ?? nav_properties(6);
$footServices = $navServices ?? all("SELECT slug,title FROM pages WHERE kind='service' AND status='active' ORDER BY sort,id");
?>
</main>

<footer class="site-footer">

  <!-- contact strip -->
  <div class="footer-contact">
    <div class="wrap">
      <div class="grid grid-3">
        <div class="fc-item">
          <i class="fa fa-phone"></i>
          <div>
            <strong>Call us: <?= e(setting('phone', '')) ?></strong>
            <span>(Mon&nbsp;-&nbsp;Sat)</span>
          </div>
        </div>
        <div class="fc-item">
          <i class="fa fa-envelope-o"></i>
          <div>
            <strong>Mail us for any help:</strong>
            <span><a href="mailto:<?= e(setting('email', '')) ?>"><?= e(setting('email', '')) ?></a></span>
          </div>
        </div>
        <div class="fc-item">
          <i class="fa fa-clock-o"></i>
          <div>
            <strong>Opening time:</strong>
            <span><?= e(setting('open_hours', '')) ?></span>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- main columns -->
  <div class="footer-main">
    <div class="wrap">
      <div class="footer-grid">

        <div class="footer-col">
          <img class="footer-logo" src="<?= e(asset('img/logo-main.png')) ?>" alt="<?= e(SITE_SHORT) ?>">
          <p><?= e(setting('site_about', 'We are a diversified and fully integrated conglomerate. The Group’s interests cut across a range of sectors in Liberia and across Africa.')) ?></p>
          <div class="social">
            <?php
            $socials = ['facebook' => 'facebook', 'twitter' => 'twitter',
                        'linkedin' => 'linkedin', 'instagram' => 'instagram'];
            $any = false;
            foreach ($socials as $key => $icon):
                if ($link = setting($key)): $any = true; ?>
                  <a href="<?= e($link) ?>" target="_blank" rel="noopener noreferrer"
                     aria-label="<?= e(ucfirst($key)) ?>"><i class="fa fa-<?= e($icon) ?>"></i></a>
            <?php endif; endforeach; ?>
            <?php if (!$any): ?>
              <a href="mailto:<?= e(setting('email', '')) ?>" aria-label="Email"><i class="fa fa-envelope"></i></a>
              <a href="tel:<?= e(preg_replace('/\s+/', '', setting('phone', ''))) ?>" aria-label="Phone"><i class="fa fa-phone"></i></a>
            <?php endif; ?>
          </div>
        </div>

        <div class="footer-col">
          <h5>Marketplace</h5>
          <ul>
            <li><a href="<?= e(url('marketplace.php')) ?>"><i class="fa fa-angle-right"></i> All products</a></li>
            <li><a href="<?= e(url('sellers.php')) ?>"><i class="fa fa-angle-right"></i> Our sellers</a></li>
            <li><a href="<?= e(url('become-seller.php')) ?>"><i class="fa fa-angle-right"></i> Sell with us</a></li>
            <?php if (subs_enabled()): ?>
              <li><a href="<?= e(url('pricing.php')) ?>"><i class="fa fa-angle-right"></i> Seller packages</a></li>
            <?php endif; ?>
            <li><a href="<?= e(url('cart.php')) ?>"><i class="fa fa-angle-right"></i> Your cart</a></li>
            <li><a href="<?= e(url('my-orders.php')) ?>"><i class="fa fa-angle-right"></i> Track an order</a></li>
            <li><a href="<?= e(url('contact.php')) ?>"><i class="fa fa-angle-right"></i> Help &amp; support</a></li>
          </ul>
        </div>

        <div class="footer-col">
          <h5>Real Estate</h5>
          <ul>
            <li><a href="<?= e(url('properties.php?type=sale')) ?>">
              <i class="fa fa-angle-right"></i> Property for sale</a></li>
            <li><a href="<?= e(url('properties.php?type=rent')) ?>">
              <i class="fa fa-angle-right"></i> Property to let</a></li>
            <?php foreach (array_slice($footProperties, 0, 6) as $pr): ?>
              <li><a href="<?= e(url('property.php?slug=' . urlencode($pr['slug']))) ?>">
                <i class="fa fa-angle-right"></i> <?= e($pr['title']) ?></a></li>
            <?php endforeach; ?>
          </ul>
        </div>

        <div class="footer-col">
          <h5>Newsletter</h5>
          <p>Subscribe to our newsletter for our latest updates and news.</p>
          <form class="newsletter" method="post" action="<?= e(url('subscribe.php')) ?>">
            <?= csrf_field() ?>
            <label class="sr-only" for="nlEmail">Email address</label>
            <input id="nlEmail" type="email" name="email" placeholder="Your email address" required>
            <button type="submit" aria-label="Subscribe"><i class="fa fa-paper-plane"></i></button>
          </form>

          <h5 style="margin-top:2rem">Official info:</h5>
          <ul>
            <li><?= e(setting('company_legal', '')) ?></li>
            <li><?= e(setting('address', '')) ?></li>
            <li><a href="tel:<?= e(preg_replace('/\s+/', '', setting('phone', ''))) ?>"><?= e(setting('phone', '')) ?></a></li>
            <?php if ($alt = setting('phone_alt')): ?>
              <li><a href="tel:<?= e(preg_replace('/\s+/', '', $alt)) ?>"><?= e($alt) ?></a></li>
            <?php endif; ?>
          </ul>
        </div>

      </div>
    </div>
  </div>

  <div class="wrap">
    <div class="footer-bottom">
      <span>&copy; <?= date('Y') ?> All rights reserved by <?= e(setting('company_legal', SITE_NAME)) ?></span>
      <ul>
        <li><a href="<?= e(url('about.php')) ?>">About</a></li>
        <li><a href="<?= e(url('contact.php')) ?>">Contact</a></li>
        <li><a href="<?= e(url('terms.php')) ?>">Terms</a></li>
        <li><a href="<?= e(url('privacy.php')) ?>">Privacy</a></li>
      </ul>
    </div>
  </div>
</footer>

<button class="to-top" id="toTop" type="button" aria-label="Back to top">
  <i class="fa fa-angle-up"></i>
</button>

<?php require __DIR__ . '/chatbot.php'; ?>

<script src="<?= e(asset('js/site.js')) ?>?v=1.0"></script>
<script>window.CIGA = { base: <?= json_encode(base_url()) ?>, token: <?= json_encode(csrf_token()) ?> };</script>
<?php if (setting('chatbot_enabled', '1') === '1'): ?>
  <script src="<?= e(asset('js/chatbot.js')) ?>?v=1.0"></script>
<?php endif; ?>
</body>
</html>
