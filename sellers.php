<?php
/**
 * Directory of approved sellers.
 */

require_once __DIR__ . '/includes/cart.php';

$search = input('q');
$page   = max(1, (int) input('page', 1));
$per    = 12;

$where  = [seller_live_sql('s')];
$params = [];

if ($search !== '') {
    $where[]  = '(s.shop_name LIKE ? OR s.description LIKE ? OR s.city LIKE ?
                  OR s.region LIKE ? OR s.country LIKE ? OR s.sector LIKE ?)';
    $like     = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like, $like, $like);
}

$sql   = ' FROM sellers s WHERE ' . implode(' AND ', $where);
$total = (int) val('SELECT COUNT(*)' . $sql, $params, 0);

[$limit, $offset, $pages, $page] = paginate($total, $per, $page);

$shops = all(
    "SELECT s.*,
            (SELECT COUNT(*) FROM products p WHERE p.seller_id=s.id AND p.status='approved')
              AS product_count"
    . $sql . ' ORDER BY product_count DESC, s.shop_name ASC LIMIT ' . $limit . ' OFFSET ' . $offset,
    $params
);

$pageTitle = 'Our sellers — ' . SITE_SHORT . ' Marketplace';
$metaDesc  = 'Browse the verified businesses selling on the ' . SITE_SHORT . ' marketplace.';
$barTitle  = 'Our sellers';
$crumbs    = ['Marketplace' => 'marketplace.php', 'Sellers' => null];
$barImage  = 'logistics.jpg';

require __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="wrap">
    <?= flash_render() ?>

    <div class="sec-head">
      <span class="eyebrow">Verified businesses</span>
      <h2>The people you are buying from</h2>
      <p>Every shop on the marketplace is checked by our team before it goes live, so you can
         see who you are dealing with.</p>
    </div>

    <form method="get" class="hero-search" style="margin:0 auto 40px;box-shadow:var(--shadow)">
      <label class="sr-only" for="shopQ">Search sellers</label>
      <input id="shopQ" name="q" placeholder="Search by name, sector or town…" value="<?= e($search) ?>">
      <button class="btn" type="submit"><i class="fa fa-search"></i> Search</button>
    </form>

    <?php if ($shops): ?>
      <p class="muted small mb-3">
        <?= number_format($total) ?> <?= $total === 1 ? 'seller' : 'sellers' ?>
        <?php if ($search !== ''): ?> matching “<strong><?= e($search) ?></strong>”<?php endif; ?>
      </p>

      <div class="grid" style="grid-template-columns:repeat(auto-fill,minmax(250px,1fr))">
        <?php foreach ($shops as $s) seller_card($s); ?>
      </div>

      <?= pagination_links($pages, $page) ?>

    <?php else: ?>
      <div class="empty">
        <i class="fa fa-shopping-bag"></i>
        <h3><?= $search !== '' ? 'No sellers matched that search' : 'No sellers have been approved yet' ?></h3>
        <p><?= $search !== ''
              ? 'Try a different name, sector or town.'
              : 'Shops appear here once our team has approved them. If you run a business, you could be the first.' ?></p>
        <?php if ($search !== ''): ?>
          <a class="btn btn-outline" href="<?= e(url('sellers.php')) ?>">Show every seller</a>
        <?php else: ?>
          <a class="btn" href="<?= e(url('become-seller.php')) ?>">Open a shop</a>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<section class="cta-band">
  <div class="wrap">
    <div class="cta-inner">
      <div>
        <h2>Add your business to this list</h2>
        <p>Registration is free, approval usually takes one working day, and you only pay
           commission when you make a sale.</p>
      </div>
      <a class="btn btn-light btn-lg" href="<?= e(url('become-seller.php')) ?>">
        <i class="fa fa-plus-circle"></i> Open a shop
      </a>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
