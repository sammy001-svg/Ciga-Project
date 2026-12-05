<?php
/**
 * Real estate listings from Ciga Realty, with search, filters and sorting.
 */

require_once __DIR__ . '/includes/partials.php';
require_once __DIR__ . '/includes/realestate.php';

$filters = [
    'q'    => input('q'),
    'type' => input('type'),
    'kind' => input('kind'),
    'city' => input('city'),
    'min'  => input('min'),
    'max'  => input('max'),
    'beds' => input('beds'),
    'sort' => input('sort', ''),
    'page' => (int) input('page', 1),
];

[$listings, $total, $pages, $page] = find_properties($filters);

$cities = property_cities();

$barTitle = match ($filters['type']) {
    'sale' => 'Property for sale',
    'rent' => 'Property to let',
    default => 'Real estate',
};
$crumbs    = $filters['type'] ? ['Real estate' => 'properties.php', $barTitle => null]
                              : ['Real estate' => null];
$barImage  = 'realty.jpg';
$pageTitle = $barTitle . ' — ' . SITE_SHORT;
$metaDesc  = 'Houses, apartments, offices, warehouses and land for sale and to let '
           . 'across Liberia, listed and managed by Ciga Realty.';

/** A URL that keeps the current filters but changes some of them. */
function property_filter_url(array $changes): string
{
    $qs = array_filter(array_merge($_GET, $changes),
                       fn($v) => $v !== '' && $v !== null);
    unset($qs['page']);
    return url('properties.php' . ($qs ? '?' . http_build_query($qs) : ''));
}

require __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="wrap">

    <!-- quick switch between buying and renting -->
    <div class="prop-switch">
      <a class="<?= $filters['type'] === '' ? 'active' : '' ?>"
         href="<?= e(property_filter_url(['type' => null])) ?>">All listings</a>
      <a class="<?= $filters['type'] === 'sale' ? 'active' : '' ?>"
         href="<?= e(property_filter_url(['type' => 'sale'])) ?>">For sale</a>
      <a class="<?= $filters['type'] === 'rent' ? 'active' : '' ?>"
         href="<?= e(property_filter_url(['type' => 'rent'])) ?>">To let</a>
    </div>

    <div class="grid-sidebar grid">

      <!-- ------------------------------------------------------- filters -->
      <aside class="filters">
        <form method="get" action="<?= e(url('properties.php')) ?>">
          <?php if ($filters['type'] !== ''): ?>
            <input type="hidden" name="type" value="<?= e($filters['type']) ?>">
          <?php endif; ?>

          <div class="filter-group">
            <label class="label" for="q">Search</label>
            <input id="q" type="search" name="q" value="<?= e($filters['q']) ?>"
                   placeholder="Area, type or reference">
          </div>

          <div class="filter-group">
            <label class="label" for="kind">Property type</label>
            <select id="kind" name="kind">
              <option value="">Any type</option>
              <?php foreach (property_kinds() as $k): ?>
                <option value="<?= e($k) ?>" <?= $filters['kind'] === $k ? 'selected' : '' ?>>
                  <?= e($k) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <?php if ($cities): ?>
            <div class="filter-group">
              <label class="label" for="city">Town</label>
              <select id="city" name="city">
                <option value="">Anywhere</option>
                <?php foreach ($cities as $c): ?>
                  <option value="<?= e($c['city']) ?>"
                    <?= $filters['city'] === $c['city'] ? 'selected' : '' ?>>
                    <?= e($c['city']) ?> (<?= (int) $c['n'] ?>)
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
          <?php endif; ?>

          <div class="filter-group">
            <label class="label" for="beds">Bedrooms</label>
            <select id="beds" name="beds">
              <option value="">Any</option>
              <?php foreach ([1, 2, 3, 4, 5] as $b): ?>
                <option value="<?= $b ?>" <?= (string) $filters['beds'] === (string) $b ? 'selected' : '' ?>>
                  <?= $b ?>+ bedrooms
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="filter-group">
            <label class="label">Price range (US$)</label>
            <div class="flex gap-2">
              <input type="number" name="min" min="0" step="any" placeholder="Min"
                     value="<?= e($filters['min']) ?>">
              <input type="number" name="max" min="0" step="any" placeholder="Max"
                     value="<?= e($filters['max']) ?>">
            </div>
          </div>

          <button class="btn btn-block" type="submit"><i class="fa fa-filter"></i> Apply</button>
          <a class="btn btn-outline btn-block mt-2" href="<?= e(url('properties.php')) ?>">Clear</a>

          <div class="filter-group mt-3" style="border-top:1px solid var(--line);padding-top:16px">
            <label class="label">Looking to sell or let?</label>
            <p class="small muted mb-2">
              Ciga Realty handles valuation, marketing and the paperwork.
            </p>
            <a class="btn btn-gold btn-sm btn-block" href="<?= e(url('contact.php')) ?>">
              <i class="fa fa-paper-plane"></i> Talk to our team
            </a>
          </div>
        </form>
      </aside>

      <!-- ------------------------------------------------------- results -->
      <div>
        <div class="toolbar">
          <p>
            <?php if ($total): ?>
              Showing <strong><?= number_format(min($total, ($page - 1) * PROPERTIES_PER_PAGE + 1)) ?>–<?=
                number_format(min($total, $page * PROPERTIES_PER_PAGE)) ?></strong>
              of <strong><?= number_format($total) ?></strong>
              <?= $total === 1 ? 'listing' : 'listings' ?>
              <?php if ($filters['q']): ?> for “<strong><?= e($filters['q']) ?></strong>”<?php endif; ?>
            <?php else: ?>
              No listings matched your search
            <?php endif; ?>
          </p>

          <form class="toolbar-right" method="get" action="<?= e(url('properties.php')) ?>">
            <?php foreach (['q', 'type', 'kind', 'city', 'min', 'max', 'beds'] as $keep): ?>
              <?php if ($filters[$keep] !== ''): ?>
                <input type="hidden" name="<?= e($keep) ?>" value="<?= e($filters[$keep]) ?>">
              <?php endif; ?>
            <?php endforeach; ?>
            <label class="sr-only" for="sortBy">Sort by</label>
            <select id="sortBy" name="sort" data-auto-submit style="width:auto;min-width:185px">
              <?php foreach ([
                  ''         => 'Featured first',
                  'newest'   => 'Newest first',
                  'cheapest' => 'Price: low to high',
                  'dearest'  => 'Price: high to low',
                  'biggest'  => 'Largest first',
                  'name'     => 'Name: A to Z',
              ] as $v => $label): ?>
                <option value="<?= e($v) ?>" <?= $filters['sort'] === $v ? 'selected' : '' ?>>
                  <?= e($label) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </form>
        </div>

        <?php if ($listings): ?>
          <div class="property-grid">
            <?php foreach ($listings as $p) property_card($p); ?>
          </div>
          <?= pagination_links($pages, $page) ?>
        <?php else: ?>
          <div class="empty">
            <i class="fa fa-building-o"></i>
            <h3>Nothing to show here yet</h3>
            <p>Try a wider price range, or clear the filters to see everything we have.</p>
            <a class="btn" href="<?= e(url('properties.php')) ?>">Show all listings</a>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
