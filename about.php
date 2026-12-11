<?php
/**
 * About Us. Copy is held in the `pages` table so it can be edited from
 * Admin > Pages without touching this file.
 */

require_once __DIR__ . '/includes/partials.php';
require_once __DIR__ . '/includes/realestate.php';
require_once __DIR__ . '/includes/team.php';

$page = one("SELECT * FROM pages WHERE slug='about-us' AND status='active'");

$services = all("SELECT * FROM pages WHERE kind='service' AND status='active' ORDER BY sort,id");
$aboutProperties = featured_properties(4);

$pageTitle = ($page['title'] ?? 'About us') . ' — ' . SITE_NAME;
$metaDesc  = $page['intro'] ?? '';
$barTitle  = $page['title'] ?? 'About us';
$crumbs    = ['About us' => null];
$barImage  = $page['image'] ?? 'agriworld.jpg';

require __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="wrap">
    <div class="split">
      <div class="split-img">
        <img src="<?= e(asset('img/' . ($page['image'] ?? 'agriworld.jpg'))) ?>"
             alt="<?= e(SITE_NAME) ?>" loading="lazy">
      </div>

      <div class="prose">
        <span class="eyebrow"><?= e($page['subtitle'] ?? 'Who We Are') ?></span>
        <h2><?= e($page['title'] ?? 'About us') ?></h2>

        <?php if (!empty($page['intro'])): ?>
          <p class="lead"><?= e($page['intro']) ?></p>
        <?php endif; ?>

        <?php foreach (preg_split('/\n\s*\n/', trim((string) ($page['body'] ?? ''))) as $para): ?>
          <?php if (trim($para) !== ''): ?>
            <p><?= nl2br(e(trim($para))) ?></p>
          <?php endif; ?>
        <?php endforeach; ?>

        <div class="flex gap-2 wrap-flex mt-3">
          <a class="btn" href="<?= e(url('marketplace.php')) ?>">Visit the marketplace</a>
          <a class="btn btn-outline" href="<?= e(url('contact.php')) ?>">Talk to us</a>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- --------------------------------------------------------- highlights -->
<?php if (!empty($page['features'])): ?>
<section class="section-tight section-soft">
  <div class="wrap">
    <div class="cap-grid">
      <?php foreach (array_filter(array_map('trim', explode("\n", $page['features']))) as $f): ?>
        <div class="cap-item"><i class="fa fa-check-circle"></i> <?= e($f) ?></div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- ------------------------------------------------------------ numbers -->
<section class="stat-strip">
  <div class="wrap">
    <div class="grid grid-4">
      <div>
        <strong><?= e(setting('years_badge', '15')) ?>+</strong>
        <span>Golden years we’ve passed</span>
      </div>
      <div>
        <strong><?= count($services) ?></strong>
        <span>Operating divisions</span>
      </div>
      <div>
        <strong><?= number_format((int) val("SELECT COUNT(*) FROM properties WHERE status<>'disabled'", [], 0)) ?></strong>
        <span>Properties listed</span>
      </div>
      <div>
        <strong><?= number_format((int) val("SELECT COUNT(*) FROM sellers WHERE status='approved'", [], 0)) ?>+</strong>
        <span>Verified sellers</span>
      </div>
    </div>
  </div>
</section>

<!-- ----------------------------------------------------------- divisions -->
<?php if ($services): ?>
<section class="section">
  <div class="wrap">
    <div class="sec-head">
      <span class="eyebrow">Our divisions</span>
      <h2>The fields in which we give services</h2>
      <p>Each division is run as a business in its own right, and each one draws on the others.</p>
    </div>

    <div class="grid grid-3">
      <?php foreach ($services as $s): ?>
        <a class="feature-card" href="<?= e(url('service.php?slug=' . urlencode($s['slug']))) ?>">
          <span class="feature-icon"><i class="fa <?= e($s['icon'] ?: 'fa-briefcase') ?>"></i></span>
          <h4><?= e($s['title']) ?></h4>
          <p><?= e(excerpt($s['intro'], 110)) ?></p>
          <span class="feature-link">Read more <i class="fa fa-long-arrow-right"></i></span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- -------------------------------------------------------- real estate -->
<?php if ($aboutProperties): ?>
<section class="section section-soft">
  <div class="wrap">
    <div class="sec-head">
      <span class="eyebrow">Ciga Realty</span>
      <h2>Property across Liberia</h2>
      <p>Our property arm acquires, develops and manages residential and
         commercial buildings, and lists what is available for sale or to let.</p>
    </div>

    <div class="property-grid">
      <?php foreach ($aboutProperties as $pr) property_card($pr); ?>
    </div>

    <div class="text-center mt-3">
      <a class="btn btn-outline" href="<?= e(url('properties.php')) ?>">
        Browse all listings <i class="fa fa-long-arrow-right"></i>
      </a>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- ---------------------------------------------------------------- team -->
<?php $teamPreview = active_team_members(null, 4); ?>
<section class="section">
  <div class="wrap">
    <div class="sec-head">
      <span class="eyebrow">Leadership</span>
      <h2>Our expert team members will assist you</h2>
    </div>

    <?php if ($teamPreview): ?>
      <div class="grid team-grid">
        <?php foreach ($teamPreview as $m) render_team_card($m, false); ?>
      </div>
    <?php else: ?>
      <div class="grid grid-2" style="max-width:720px;margin:0 auto">
        <div class="team-card">
          <img src="<?= e(asset('img/team-1.jpg')) ?>" alt="Maliki B. Konneh" loading="lazy">
          <h4>Maliki B. Konneh</h4>
          <span class="role"><?= e(setting('company_legal', SITE_NAME)) ?></span>
        </div>
        <div class="team-card">
          <img src="<?= e(asset('img/team-2.jpg')) ?>" alt="Dedeh Freeman" loading="lazy">
          <h4>Dedeh Freeman</h4>
          <span class="role"><?= e(setting('company_legal', SITE_NAME)) ?></span>
        </div>
      </div>
    <?php endif; ?>

    <div class="text-center mt-3">
      <a class="btn btn-outline" href="<?= e(url('team.php')) ?>">
        Meet our Board &amp; Staff <i class="fa fa-long-arrow-right"></i>
      </a>
    </div>
  </div>
</section>

<!-- ----------------------------------------------------------------- cta -->
<section class="cta-band">
  <div class="wrap">
    <div class="cta-inner">
      <div>
        <h2>Work with us</h2>
        <p>Sell on the marketplace, supply one of our divisions, or put one of our monitoring
           platforms to work in your own supply chain.</p>
      </div>
      <div class="flex gap-2 wrap-flex">
        <a class="btn btn-light btn-lg" href="<?= e(url('become-seller.php')) ?>">Become a seller</a>
        <a class="btn btn-ghost btn-lg" href="<?= e(url('contact.php')) ?>">Contact us</a>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
