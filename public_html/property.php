<?php
/**
 * One real estate listing: photo carousel, the figures, the description and
 * an enquiry form that reaches the Ciga Realty desk.
 */

require_once __DIR__ . '/includes/partials.php';
require_once __DIR__ . '/includes/realestate.php';

$slug     = input('slug');
$property = $slug !== '' ? find_property($slug) : null;

if (!$property) {
    http_response_code(404);
    $pageTitle = 'Listing not found — ' . SITE_SHORT;
    $barTitle  = 'Not found';
    $crumbs    = ['Real estate' => 'properties.php', 'Not found' => null];
    $noIndex   = true;
    require __DIR__ . '/includes/header.php';
    ?>
    <section class="section">
      <div class="wrap">
        <div class="empty">
          <i class="fa fa-building-o"></i>
          <h3>We could not find that listing</h3>
          <p>It may have been sold or taken off the market. Everything we have
             available is on the listings page.</p>
          <a class="btn" href="<?= e(url('properties.php')) ?>">See all listings</a>
        </div>
      </div>
    </section>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

$photos = property_photos((int) $property['id']);

/* ------------------------------------------------------------- enquiry */
$me = current_user();
$v  = [
    'name'    => $me['name']  ?? '',
    'email'   => $me['email'] ?? '',
    'phone'   => $me['phone'] ?? '',
    'message' => '',
];
$errors = [];
$sent   = false;

if (is_post()) {
    csrf_check();

    foreach (array_keys($v) as $k) {
        $v[$k] = mb_substr(input($k), 0, $k === 'message' ? 4000 : 200);
    }
    if (mb_strlen($v['name']) < 2)                       $errors['name']    = 'Please give your name.';
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $errors['email']   = 'Please give a valid email address.';
    if (mb_strlen($v['message']) < 10)                   $errors['message'] = 'Please tell us a little more.';

    if (!$errors) {
        $ref     = $property['reference'] ?: ('#' . (int) $property['id']);
        $subject = 'Property enquiry: ' . $property['title'] . ' (' . $ref . ')';

        insert('inquiries', [
            'name'       => $v['name'],
            'email'      => $v['email'],
            'phone'      => $v['phone'],
            'subject'    => mb_substr($subject, 0, 200),
            'message'    => $v['message'] . "\n\n—\nListing: " . $property['title']
                          . "\n" . url('property.php?slug=' . urlencode($property['slug'])),
            'source'     => 'property',
            'status'     => 'new',
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        send_mail(
            MAIL_ADMIN,
            '[Property] ' . $subject,
            '<p><strong>' . e($v['name']) . '</strong> (' . e($v['email'])
            . ($v['phone'] ? ', ' . e($v['phone']) : '') . ') asked about '
            . '<strong>' . e($property['title']) . '</strong>:</p>'
            . '<p>' . nl2br(e($v['message'])) . '</p>'
        );

        flash('Thank you — our property team will be in touch shortly.', 'success');
        $sent = true;
        $v['message'] = '';
    }
}

q('UPDATE properties SET views = views + 1 WHERE id=?', [$property['id']]);

$features = array_filter(array_map('trim', explode("\n", (string) $property['features'])));
$others   = all("SELECT p.*,
                        (SELECT file FROM property_images WHERE property_id=p.id
                          ORDER BY sort,id LIMIT 1) AS image,
                        (SELECT COUNT(*) FROM property_images WHERE property_id=p.id) AS photo_count
                   FROM properties p
                  WHERE p.status <> 'disabled' AND p.id <> ?
                  ORDER BY p.featured DESC, RAND() LIMIT 3", [$property['id']]);

$where     = property_where($property);
$barTitle  = $property['title'];
$crumbs    = ['Real estate' => 'properties.php', $property['title'] => null];
$barImage  = 'realty.jpg';
$pageTitle = $property['title'] . ' — ' . SITE_SHORT;
$metaDesc  = $property['subtitle'] ?: mb_substr(strip_tags((string) $property['intro']), 0, 155);
$ogImage   = $photos ? property_image_url($photos[0]['file']) : asset('img/realty.jpg');

$jsonLd = [
    '@context' => 'https://schema.org',
    '@type'    => $property['listing_type'] === 'rent' ? 'RentAction' : 'Residence',
    'name'     => $property['title'],
    'url'      => current_url(true),
    'description' => strip_tags((string) ($property['intro'] ?: $property['subtitle'])),
];
if ($where !== '') {
    $jsonLd['address'] = [
        '@type'           => 'PostalAddress',
        'streetAddress'   => $property['location'] ?: '',
        'addressLocality' => $property['city'] ?: '',
        'addressCountry'  => $property['country'] ?: 'Liberia',
    ];
}
if ($photos) {
    $jsonLd['image'] = array_map(fn($p) => property_image_url($p['file']), $photos);
}

require __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="wrap">
    <div class="prop-layout">

      <!-- ------------------------------------------------------- gallery -->
      <div class="prop-main">
        <?php property_carousel($photos, $property['title']); ?>

        <div class="prop-head">
          <div>
            <span class="badge <?= $property['listing_type'] === 'rent' ? 'badge-info' : 'badge-ok' ?>">
              <?= e(property_status_label($property)) ?>
            </span>
            <span class="badge badge-muted"><?= e($property['property_kind'] ?: 'Property') ?></span>
            <?php if (!empty($property['reference'])): ?>
              <span class="badge badge-muted">Ref <?= e($property['reference']) ?></span>
            <?php endif; ?>

            <h2><?= e($property['title']) ?></h2>
            <?php if ($where !== ''): ?>
              <p class="prop-where"><i class="fa fa-map-marker"></i> <?= e($where) ?></p>
            <?php endif; ?>
          </div>
          <div class="prop-price-big"><?= e(property_price($property)) ?></div>
        </div>

        <?php
        $facts = array_filter([
            'Bedrooms'  => !empty($property['bedrooms'])  ? (int) $property['bedrooms'] : null,
            'Bathrooms' => !empty($property['bathrooms']) ? (int) $property['bathrooms'] : null,
            'Floor area' => !empty($property['size_sqm'])
                ? number_format((int) $property['size_sqm']) . ' m²' : null,
            'Plot'      => !empty($property['plot_sqm'])
                ? number_format((int) $property['plot_sqm']) . ' m²' : null,
        ], fn($x) => $x !== null);
        ?>
        <?php if ($facts): ?>
          <ul class="prop-facts">
            <?php foreach ($facts as $label => $value): ?>
              <li>
                <strong><?= e((string) $value) ?></strong>
                <span><?= e($label) ?></span>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>

        <?php if (!empty($property['intro'])): ?>
          <p class="lead"><?= e($property['intro']) ?></p>
        <?php endif; ?>

        <?php if (!empty($property['body'])): ?>
          <div class="prose">
            <?php foreach (preg_split('/
\s*
/', trim((string) $property['body'])) as $para): ?>
              <?php if (trim($para) !== ''): ?>
                <p><?= nl2br(e(trim($para))) ?></p>
              <?php endif; ?>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <?php if ($features): ?>
          <h3 class="mt-3">What this property offers</h3>
          <ul class="prop-features">
            <?php foreach ($features as $f): ?>
              <li><i class="fa fa-check"></i> <?= e($f) ?></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>

      <!-- ------------------------------------------------------- enquiry -->
      <aside class="prop-side">
        <div class="card card-pad prop-enquiry">
          <h4>Arrange a viewing</h4>
          <p class="small muted">
            Send us a note and the Ciga Realty desk will come back to you,
            usually the same working day.
          </p>

          <form method="post" novalidate>
            <?= csrf_field() ?>

            <div class="field">
              <label class="label" for="name">Your name</label>
              <input id="name" name="name" value="<?= e($v['name']) ?>"
                     class="<?= isset($errors['name']) ? 'input-error' : '' ?>" required>
              <?php if (isset($errors['name'])): ?>
                <div class="error-text"><?= e($errors['name']) ?></div>
              <?php endif; ?>
            </div>

            <div class="field">
              <label class="label" for="email">Email</label>
              <input id="email" type="email" name="email" value="<?= e($v['email']) ?>"
                     class="<?= isset($errors['email']) ? 'input-error' : '' ?>" required>
              <?php if (isset($errors['email'])): ?>
                <div class="error-text"><?= e($errors['email']) ?></div>
              <?php endif; ?>
            </div>

            <div class="field">
              <label class="label" for="phone">Phone (optional)</label>
              <input id="phone" name="phone" value="<?= e($v['phone']) ?>">
            </div>

            <div class="field">
              <label class="label" for="message">Message</label>
              <textarea id="message" name="message" rows="4" required
                        class="<?= isset($errors['message']) ? 'input-error' : '' ?>"
                        placeholder="I would like to view this property…"><?= e($v['message']) ?></textarea>
              <?php if (isset($errors['message'])): ?>
                <div class="error-text"><?= e($errors['message']) ?></div>
              <?php endif; ?>
            </div>

            <button class="btn btn-block" type="submit">
              <i class="fa fa-paper-plane"></i> Send enquiry
            </button>
          </form>

          <div class="prop-call">
            <span class="small muted">Or call us</span>
            <a href="tel:<?= e(preg_replace('~[^0-9+]~', '', setting('site_phone', '+231886514348'))) ?>">
              <i class="fa fa-phone"></i> <?= e(setting('site_phone', '+231 886 514 348')) ?>
            </a>
          </div>
        </div>
      </aside>
    </div>

    <!-- ------------------------------------------------------- others -->
    <?php if ($others): ?>
      <div class="sec-head mt-3">
        <span class="eyebrow">Also available</span>
        <h2>Other listings you may like</h2>
      </div>
      <div class="property-grid">
        <?php foreach ($others as $o) property_card($o); ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
