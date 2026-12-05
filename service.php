<?php
/**
 * A service / division page. Copy comes from the `pages` table.
 */

require_once __DIR__ . '/includes/cart.php';

$slug = input('slug');
$page = $slug !== ''
    ? one("SELECT * FROM pages WHERE slug=? AND kind='service' AND status='active'", [$slug])
    : null;

if (!$page) {
    http_response_code(404);
    $pageTitle = 'Service not found — ' . SITE_SHORT;
    $barTitle  = 'Not found';
    $crumbs    = ['Services' => null];
    require __DIR__ . '/includes/header.php';
    ?>
    <section class="section">
      <div class="wrap">
        <div class="empty">
          <i class="fa fa-unlink"></i>
          <h3>We could not find that page</h3>
          <p>The link may be out of date. Pick a division from the Services menu above.</p>
          <a class="btn" href="<?= e(url('index.php')) ?>">Back to the home page</a>
        </div>
      </div>
    </section>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

$others   = all("SELECT slug,title,intro,icon,image FROM pages
                  WHERE kind='service' AND status='active' AND id<>? ORDER BY sort,id", [$page['id']]);
$features = array_filter(array_map('trim', explode("\n", (string) $page['features'])));

// Marketplace products in a category that matches this division, if any.
[$related] = find_products(['q' => $page['title'], 'per' => 4]);

$pageTitle = $page['title'] . ' — ' . SITE_NAME;
$metaDesc  = $page['intro'];
$barTitle  = $page['title'];
$crumbs    = ['Services' => null, $page['title'] => null];
$barImage  = $page['image'] ?: 'hero.jpg';

require __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="wrap">
    <div class="split">
      <div class="split-img">
        <img src="<?= e(asset('img/' . ($page['image'] ?: 'hero.jpg'))) ?>"
             alt="<?= e($page['title']) ?>" loading="lazy">
      </div>

      <div class="prose">
        <span class="eyebrow"><?= e($page['subtitle']) ?></span>
        <h2><?= e($page['title']) ?></h2>

        <?php if ($page['intro']): ?>
          <p class="lead"><?= e($page['intro']) ?></p>
        <?php endif; ?>

        <?php foreach (preg_split('/\n\s*\n/', trim((string) $page['body'])) as $para): ?>
          <?php if (trim($para) !== ''): ?>
            <p><?= nl2br(e(trim($para))) ?></p>
          <?php endif; ?>
        <?php endforeach; ?>

        <div class="flex gap-2 wrap-flex mt-3">
          <a class="btn" href="<?= e(url('contact.php?subject=' . urlencode($page['title']))) ?>">
            <i class="fa fa-envelope-o"></i> Enquire about this division
          </a>
          <a class="btn btn-outline" href="<?= e(url('marketplace.php')) ?>">
            Browse the marketplace
          </a>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- --------------------------------------------------------- what we do -->
<?php if ($features): ?>
<section class="section section-soft">
  <div class="wrap">
    <div class="sec-head">
      <span class="eyebrow"><?= e($page['title']) ?></span>
      <h2>What this division does</h2>
    </div>
    <div class="cap-grid">
      <?php foreach ($features as $f): ?>
        <div class="cap-item"><i class="fa fa-check-circle"></i> <?= e($f) ?></div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- ------------------------------------------------- related marketplace -->
<?php if ($related): ?>
<section class="section">
  <div class="wrap">
    <div class="sec-head">
      <span class="eyebrow">On the marketplace</span>
      <h2>Related products from our sellers</h2>
    </div>
    <div class="product-grid">
      <?php foreach ($related as $p) product_card($p); ?>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- ------------------------------------------------------ other services -->
<?php if ($others): ?>
<section class="section<?= $related ? ' section-soft' : '' ?>">
  <div class="wrap">
    <div class="sec-head">
      <span class="eyebrow">The Group</span>
      <h2>Our other divisions</h2>
    </div>

    <div class="grid grid-3">
      <?php foreach ($others as $o): ?>
        <article class="card card-hover">
          <a href="<?= e(url('service.php?slug=' . urlencode($o['slug']))) ?>"
             style="display:block;aspect-ratio:16/10;overflow:hidden;background:var(--bg-soft)">
            <img src="<?= e(asset('img/' . ($o['image'] ?: 'hero.jpg'))) ?>" alt="<?= e($o['title']) ?>"
                 style="width:100%;height:100%;object-fit:cover" loading="lazy">
          </a>
          <div class="card-pad">
            <h4 style="margin-bottom:.4rem">
              <a href="<?= e(url('service.php?slug=' . urlencode($o['slug']))) ?>"
                 style="color:var(--ink)"><?= e($o['title']) ?></a>
            </h4>
            <p style="font-size:.92rem"><?= e(excerpt($o['intro'], 110)) ?></p>
            <a class="feature-link" href="<?= e(url('service.php?slug=' . urlencode($o['slug']))) ?>">
              Read more <i class="fa fa-long-arrow-right"></i>
            </a>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="cta-band">
  <div class="wrap">
    <div class="cta-inner">
      <div>
        <h2>Let us quote for your project</h2>
        <p>Tell us what you need from <?= e($page['title']) ?> and we will come back with a
           practical proposal and a price.</p>
      </div>
      <div class="flex gap-2 wrap-flex">
        <a class="btn btn-light btn-lg" href="<?= e(url('contact.php')) ?>">Get in touch</a>
        <a class="btn btn-ghost btn-lg" href="tel:<?= e(preg_replace('/\s+/', '', setting('phone', ''))) ?>">
          <?= e(setting('phone', '')) ?>
        </a>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
