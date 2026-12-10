<?php
/**
 * Contact page: enquiry form, contact details and office hours.
 */

require_once __DIR__ . '/includes/auth.php';

$me = current_user();
$v  = [
    'name'    => $me['name']  ?? '',
    'email'   => $me['email'] ?? '',
    'phone'   => $me['phone'] ?? '',
    'subject' => '',
    'message' => '',
];
$errors = [];

if (is_post()) {
    csrf_check();

    foreach (array_keys($v) as $k) {
        $v[$k] = mb_substr(input($k), 0, $k === 'message' ? 4000 : 200);
    }

    if (mb_strlen($v['name']) < 2)                            $errors['name']    = 'Please give your name.';
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL))      $errors['email']   = 'Please give a valid email address.';
    if (mb_strlen($v['message']) < 10)                        $errors['message'] = 'Please tell us a little more.';

    if (!$errors) {
        $id = insert('inquiries', [
            'name'       => $v['name'],
            'email'      => $v['email'],
            'phone'      => $v['phone'],
            'subject'    => $v['subject'] ?: 'Website enquiry',
            'message'    => $v['message'],
            'source'     => 'contact',
            'status'     => 'new',
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        send_mail(
            MAIL_ADMIN,
            '[Contact] ' . ($v['subject'] ?: 'Website enquiry'),
            '<p><strong>' . e($v['name']) . '</strong> (' . e($v['email'])
            . ($v['phone'] ? ', ' . e($v['phone']) : '') . ') wrote:</p>'
            . '<blockquote style="border-left:3px solid #09a223;padding-left:12px;color:#444">'
            . nl2br(e($v['message'])) . '</blockquote>'
            . '<p style="color:#888;font-size:13px">Enquiry #' . $id . '</p>'
        );

        send_mail(
            $v['email'],
            'We have your message — ' . SITE_SHORT,
            '<p>Hello ' . e($v['name']) . ',</p>'
            . '<p>Thank you for getting in touch. Your message has reached our team and we will '
            . 'reply as soon as we can, usually within one working day.</p>'
            . '<p>If it is urgent, call <strong>' . e(setting('phone', '')) . '</strong> during '
            . 'office hours (' . e(setting('open_hours', '')) . ').</p>'
        );

        flash('Thank you — your message is with our team and we will reply shortly.', 'success');
        redirect('contact.php');
    }

    flash('Please check the highlighted fields below.', 'error');
}

$pageTitle = 'Contact us — ' . SITE_NAME;
$metaDesc  = 'Get in touch with ' . SITE_NAME . ' in ' . address_inline()
           . '. Call ' . setting('phone', '') . ' or email ' . setting('email', '') . '.';
$barTitle  = 'Contact';
$crumbs    = ['Contact' => null];
$barImage  = 'logistics.jpg';

require __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="wrap">
    <?php $addrParts = address_parts(); ?>
    <?= flash_render() ?>

    <div class="grid" style="grid-template-columns:1fr 380px;gap:44px;align-items:start">

      <!-- ------------------------------------------------------- form -->
      <div>
        <span class="eyebrow">Get in touch</span>
        <h2>How can we help?</h2>
        <p>Whether it is a question about a listing, an order, selling with us or one of our
           monitoring platforms, send us a message and the right person will come back to you.</p>

        <form method="post" class="mt-3">
          <?= csrf_field() ?>

          <div class="field-row">
            <div class="field">
              <label for="name">Your name <span class="req">*</span></label>
              <input id="name" name="name" required
                     class="<?= isset($errors['name']) ? 'input-error' : '' ?>"
                     value="<?= e($v['name']) ?>">
              <?php if (isset($errors['name'])): ?>
                <div class="error-text"><?= e($errors['name']) ?></div>
              <?php endif; ?>
            </div>
            <div class="field">
              <label for="phone">Phone number</label>
              <input id="phone" name="phone" type="tel" value="<?= e($v['phone']) ?>">
            </div>
          </div>

          <div class="field-row">
            <div class="field">
              <label for="email">Email address <span class="req">*</span></label>
              <input id="email" name="email" type="email" required
                     class="<?= isset($errors['email']) ? 'input-error' : '' ?>"
                     value="<?= e($v['email']) ?>">
              <?php if (isset($errors['email'])): ?>
                <div class="error-text"><?= e($errors['email']) ?></div>
              <?php endif; ?>
            </div>
            <div class="field">
              <label for="subject">What is it about?</label>
              <select id="subject" name="subject">
                <?php foreach ([
                    '', 'A product or order', 'Selling on the marketplace',
                    'Real estate and property', 'Partnership or supply',
                    'Something else',
                ] as $opt): ?>
                  <option value="<?= e($opt) ?>" <?= $v['subject'] === $opt ? 'selected' : '' ?>>
                    <?= $opt === '' ? 'Choose a topic…' : e($opt) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div class="field">
            <label for="message">Your message <span class="req">*</span></label>
            <textarea id="message" name="message" required
                      class="<?= isset($errors['message']) ? 'input-error' : '' ?>"
                      placeholder="Tell us what you need and we will point you to the right person."><?= e($v['message']) ?></textarea>
            <?php if (isset($errors['message'])): ?>
              <div class="error-text"><?= e($errors['message']) ?></div>
            <?php endif; ?>
          </div>

          <button class="btn btn-lg" type="submit">
            <i class="fa fa-paper-plane"></i> Send the message
          </button>
          <p class="hint">We reply to most messages within one working day.</p>
        </form>
      </div>

      <!-- ---------------------------------------------------- details -->
      <aside>
        <div class="summary">
          <h4>Our details</h4>

          <div class="fc-item mb-3" style="color:var(--body)">
            <i class="fa fa-map-marker" style="background:rgba(9,162,35,.1);color:var(--green)"></i>
            <div>
              <strong style="color:var(--ink);font-family:var(--head);display:block">Office</strong>
              <span style="font-size:.88rem"><?= address_html() ?></span>
            </div>
          </div>

          <div class="fc-item mb-3" style="color:var(--body)">
            <i class="fa fa-phone" style="background:rgba(9,162,35,.1);color:var(--green)"></i>
            <div>
              <strong style="color:var(--ink);font-family:var(--head);display:block">Phone</strong>
              <span style="font-size:.88rem">
                <a href="tel:<?= e(preg_replace('/\s+/', '', setting('phone', ''))) ?>">
                  <?= e(setting('phone', '')) ?></a>
                <?php if ($alt = setting('phone_alt')): ?>
                  <br><a href="tel:<?= e(preg_replace('/\s+/', '', $alt)) ?>"><?= e($alt) ?></a>
                <?php endif; ?>
              </span>
            </div>
          </div>

          <div class="fc-item mb-3" style="color:var(--body)">
            <i class="fa fa-envelope-o" style="background:rgba(9,162,35,.1);color:var(--green)"></i>
            <div>
              <strong style="color:var(--ink);font-family:var(--head);display:block">Email</strong>
              <span style="font-size:.88rem">
                <a href="mailto:<?= e(setting('email', '')) ?>"><?= e(setting('email', '')) ?></a>
              </span>
            </div>
          </div>

          <div class="fc-item" style="color:var(--body)">
            <i class="fa fa-clock-o" style="background:rgba(9,162,35,.1);color:var(--green)"></i>
            <div>
              <strong style="color:var(--ink);font-family:var(--head);display:block">Open hours</strong>
              <span style="font-size:.88rem"><?= e(setting('open_hours', '')) ?></span>
            </div>
          </div>

          <hr style="margin:1.5rem 0">

          <h4 style="border:0;padding:0;font-size:.95rem">Quicker options</h4>
          <p class="small muted">Our assistant at the bottom-right of the screen answers most
             common questions straight away — about orders, delivery, payment and selling.</p>

          <a class="btn btn-gold btn-block mt-2" href="<?= e(url('become-seller.php')) ?>">
            <i class="fa fa-shopping-bag"></i> Sell with us
          </a>
          <a class="btn btn-outline btn-block mt-2" href="<?= e(url('marketplace.php')) ?>">
            <i class="fa fa-th-large"></i> Browse the marketplace
          </a>
        </div>
      </aside>
    </div>

    <!-- ----------------------------------------------------------- the map -->
    <?php if (map_enabled()): ?>
      <div class="map-block mt-4">
        <div class="map-head">
          <div>
            <span class="eyebrow">Find us</span>
            <!-- Derived, not typed: moving office should not need a code change. -->
            <h3><?= e($addrParts['city'] !== '' ? $addrParts['city'] : SITE_SHORT) ?></h3>
            <p class="small muted" style="margin:0"><?= address_html() ?></p>
          </div>
          <div class="map-actions">
            <a class="btn btn-sm" href="<?= e(map_directions_url()) ?>"
               target="_blank" rel="noopener noreferrer">
              <i class="fa fa-location-arrow"></i> Get directions
            </a>
            <a class="btn btn-sm btn-outline" href="<?= e(map_link_url()) ?>"
               target="_blank" rel="noopener noreferrer">
              <i class="fa fa-external-link"></i> Open in Google Maps
            </a>
          </div>
        </div>

        <!--
          The keyless Google embed: no API key to buy or renew. It is loaded
          lazily so it costs nothing until somebody scrolls down to it, and the
          link above it works whether or not the frame loads at all.
        -->
        <div class="map-frame">
          <iframe
            src="<?= e(map_embed_url()) ?>"
            title="Map showing the <?= e(SITE_SHORT) ?> office at <?= e(address_inline()) ?>"
            loading="lazy"
            referrerpolicy="no-referrer-when-downgrade"
            allowfullscreen></iframe>
        </div>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
