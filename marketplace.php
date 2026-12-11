<?php
/**
 * Marketplace listing with search, category / seller filters, price range
 * and sorting.
 */

require_once __DIR__ . '/includes/cart.php';

$filters = [
    'q'        => input('q'),
    'category' => input('category'),
    'seller'   => input('seller'),
    'ciga'     => input('ciga'),
    'min'      => input('min'),
    'max'      => input('max'),
    'sort'     => input('sort', 'newest'),
    'page'     => (int) input('page', 1),
];

[$products, $total, $pages, $page] = find_products($filters);

$cats = active_categories();

$shop = $filters['seller']
    ? one('SELECT * FROM sellers s WHERE s.slug=? AND ' . seller_live_sql('s'),
          [$filters['seller']])
    : null;

$activeCat = $filters['category']
    ? one('SELECT * FROM categories WHERE slug=?', [$filters['category']])
    : null;

$barTitle = $shop
    ? $shop['shop_name']
    : ($filters['ciga'] ? SITE_SHORT . ' Products' : ($activeCat ? $activeCat['name'] : 'Marketplace'));
$crumbs   = $shop || $activeCat || $filters['ciga']
    ? ['Marketplace' => 'marketplace.php', $barTitle => null]
    : ['Marketplace' => null];
$barImage = 'mining.jpg';

$pageTitle = $barTitle . ' — ' . SITE_SHORT . ' Marketplace';
$metaDesc  = $shop ? ($shop['description'] ?: $shop['shop_name'])
                   : 'Browse verified suppliers across agriculture, mining, construction, '
                     . 'energy, water and logistics on the ' . SITE_SHORT . ' marketplace.';

/** Build a URL that keeps the current filters but changes some of them. */
function filter_url(array $changes): string
{
    $qs = array_filter(array_merge($_GET, $changes), fn($v) => $v !== '' && $v !== null);
    unset($qs['page']);
    return url('marketplace.php' . ($qs ? '?' . http_build_query($qs) : ''));
}

require __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="wrap">

    <?= flash_render() ?>

    <?php if ($shop): ?>
      <div class="card card-pad mb-3" style="display:flex;gap:20px;align-items:center;flex-wrap:wrap">
        <?php if ($shop['logo']): ?>
          <img src="<?= e(thumb_url($shop['logo'], 'shops')) ?>" alt="<?= e($shop['shop_name']) ?>"
               style="width:72px;height:72px;border-radius:50%;object-fit:cover">
        <?php else: ?>
          <div style="width:72px;height:72px;border-radius:50%;background:var(--grad-green);
                      color:#fff;display:grid;place-items:center;font-family:var(--head);
                      font-weight:700;font-size:1.5rem">
            <?= e(strtoupper(mb_substr($shop['shop_name'], 0, 1))) ?>
          </div>
        <?php endif; ?>
        <div style="flex:1;min-width:220px">
          <h3 style="margin-bottom:.2rem"><?= e($shop['shop_name']) ?>
            <span class="badge badge-ok" style="vertical-align:middle">
              <i class="fa fa-check"></i> Verified</span>
          </h3>
          <p class="small muted mb-1">
            <i class="fa fa-map-marker"></i>
            <?= e(place_line($shop)) ?>
            <?php if ($shop['sector']): ?> &nbsp;·&nbsp; <?= e($shop['sector']) ?><?php endif; ?>
            &nbsp;·&nbsp; Selling since <?= e(date('M Y', strtotime($shop['created_at']))) ?>
          </p>
          <?php if ($shop['description']): ?>
            <p style="font-size:.93rem;margin:0"><?= e(excerpt($shop['description'], 220)) ?></p>
          <?php endif; ?>
        </div>
        <?php if ($shop['phone']): ?>
          <a class="btn btn-outline btn-sm" href="tel:<?= e(preg_replace('/\s+/', '', $shop['phone'])) ?>">
            <i class="fa fa-phone"></i> Contact the seller
          </a>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <div class="grid-sidebar grid">

      <!-- ------------------------------------------------------ filters -->
      <aside>
        <form class="filters" method="get" action="<?= e(url('marketplace.php')) ?>">
          <h4><i class="fa fa-sliders"></i> Refine your search</h4>

          <div class="filter-group">
            <label class="label" for="fq">Keyword</label>
            <div class="input-group">
              <input id="fq" class="input" name="q" placeholder="Search products…"
                     value="<?= e($filters['q']) ?>">
              <button class="btn" type="submit" aria-label="Search"><i class="fa fa-search"></i></button>
            </div>
          </div>

          <?php if ($filters['seller']): ?>
            <input type="hidden" name="seller" value="<?= e($filters['seller']) ?>">
          <?php endif; ?>
          <?php if ($filters['ciga']): ?>
            <input type="hidden" name="ciga" value="<?= e($filters['ciga']) ?>">
          <?php endif; ?>

          <div class="filter-group">
            <label class="label">Category</label>
            <ul class="filter-list">
              <li>
                <a class="<?= $filters['category'] === '' ? 'active' : '' ?>"
                   href="<?= e(filter_url(['category' => null])) ?>">
                  All categories <span class="count"><?= number_format($total) ?></span>
                </a>
              </li>
              <?php foreach ($cats as $c): ?>
                <li>
                  <a class="<?= $filters['category'] === $c['slug'] ? 'active' : '' ?>"
                     href="<?= e(filter_url(['category' => $c['slug']])) ?>">
                    <?= e($c['name']) ?>
                    <span class="count"><?= (int) $c['product_count'] ?></span>
                  </a>
                </li>
              <?php endforeach; ?>
            </ul>
          </div>

          <div class="filter-group">
            <label class="label">Price range (<?= e(CURRENCY) ?>)</label>
            <div class="field-row" style="gap:10px">
              <input class="input" type="number" name="min" min="0" step="0.01" placeholder="From"
                     value="<?= e($filters['min']) ?>">
              <input class="input" type="number" name="max" min="0" step="0.01" placeholder="To"
                     value="<?= e($filters['max']) ?>">
            </div>
            <button class="btn btn-sm btn-block mt-2" type="submit">Apply filters</button>
            <?php if (array_filter([$filters['q'], $filters['category'], $filters['min'], $filters['max']])): ?>
              <a class="btn btn-sm btn-outline btn-block mt-1" href="<?= e(url('marketplace.php')) ?>">
                Clear all
              </a>
            <?php endif; ?>
          </div>

          <div class="filter-group">
            <label class="label">Need something listed?</label>
            <p class="small muted mb-2">Register your business and post your own products.</p>
            <a class="btn btn-gold btn-sm btn-block" href="<?= e(url('become-seller.php')) ?>">
              <i class="fa fa-plus-circle"></i> Become a seller
            </a>
          </div>
        </form>
      </aside>

      <!-- ----------------------------------------------------- results -->
      <div>
        <div class="toolbar">
          <p>
            <?php if ($total): ?>
              Showing <strong><?= number_format(min($total, ($page - 1) * PRODUCTS_PER_PAGE + 1)) ?>–<?=
                number_format(min($total, $page * PRODUCTS_PER_PAGE)) ?></strong>
              of <strong><?= number_format($total) ?></strong>
              <?= $total === 1 ? 'product' : 'products' ?>
              <?php if ($filters['q']): ?> for “<strong><?= e($filters['q']) ?></strong>”<?php endif; ?>
            <?php else: ?>
              No products matched your search
            <?php endif; ?>
          </p>

          <form class="toolbar-right" method="get" action="<?= e(url('marketplace.php')) ?>">
            <?php foreach (['q', 'category', 'seller', 'ciga', 'min', 'max'] as $keep): ?>
              <?php if ($filters[$keep] !== ''): ?>
                <input type="hidden" name="<?= e($keep) ?>" value="<?= e($filters[$keep]) ?>">
              <?php endif; ?>
            <?php endforeach; ?>
            <label class="sr-only" for="sortBy">Sort by</label>
            <select id="sortBy" name="sort" data-auto-submit style="width:auto;min-width:175px">
              <?php foreach ([
                  'newest'   => 'Newest first',
                  'popular'  => 'Most popular',
                  'cheapest' => 'Price: low to high',
                  'dearest'  => 'Price: high to low',
                  'name'     => 'Name: A to Z',
              ] as $v => $label): ?>
                <option value="<?= e($v) ?>" <?= $filters['sort'] === $v ? 'selected' : '' ?>>
                  <?= e($label) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </form>
        </div>

        <?php if ($products): ?>
          <div class="product-grid">
            <?php foreach ($products as $p) product_card($p); ?>
          </div>
          <?= pagination_links($pages, $page) ?>
        <?php else: ?>
          <div class="empty">
            <i class="fa fa-search"></i>
            <h3>Nothing matched that search</h3>
            <p>Try a different keyword, widen the price range, or browse a category from the
               list on the left.</p>
            <a class="btn btn-outline" href="<?= e(url('marketplace.php')) ?>">
              Show every product
            </a>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
