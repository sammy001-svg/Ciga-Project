<?php
/**
 * Products: approve, reject, feature, hide, delete; review one in detail.
 */

require __DIR__ . '/_nav.php';

/* ----------------------------------------------------------------- actions */

if (is_post()) {
    csrf_check();

    $id = (int) input('id');
    $p  = $id ? one('SELECT p.*, s.shop_name, u.email AS seller_email, u.name AS seller_name
                       FROM products p
                       LEFT JOIN sellers s ON s.id=p.seller_id
                       LEFT JOIN users u   ON u.id=s.user_id
                      WHERE p.id=?', [$id]) : null;

    if (!$p) {
        flash('We could not find that product.', 'error');

    } else {
        switch (input('action')) {

            case 'approve':
                update('products', [
                    'status'        => 'approved',
                    'reject_reason' => null,
                    'updated_at'    => date('Y-m-d H:i:s'),
                ], 'id=?', [$id]);
                log_activity('product_approve', 'Approved the listing "' . $p['name'] . '"');

                if ($p['seller_email']) {
                    send_mail(
                        $p['seller_email'],
                        'Your listing is live — ' . $p['name'],
                        '<p>Hello ' . e($p['seller_name']) . ',</p>'
                        . '<p>Your listing <strong>' . e($p['name']) . '</strong> has been '
                        . 'approved and is now visible on the marketplace.</p>'
                    );
                }
                flash('“' . excerpt($p['name'], 40) . '” is live on the marketplace.', 'success');
                break;

            case 'reject':
                $reason = mb_substr(input('reason'), 0, 255);
                update('products', [
                    'status'        => 'rejected',
                    'reject_reason' => $reason ?: 'The listing needs more detail before it can go live.',
                    'updated_at'    => date('Y-m-d H:i:s'),
                ], 'id=?', [$id]);
                log_activity('product_reject', 'Rejected the listing "' . $p['name'] . '"');

                if ($p['seller_email']) {
                    send_mail(
                        $p['seller_email'],
                        'Your listing needs a change — ' . $p['name'],
                        '<p>Hello ' . e($p['seller_name']) . ',</p>'
                        . '<p>We cannot publish <strong>' . e($p['name']) . '</strong> as it '
                        . 'stands.</p>'
                        . ($reason ? '<p><strong>What needs changing:</strong> ' . e($reason) . '</p>' : '')
                        . '<p>Edit the listing in your seller dashboard and it will come back to '
                        . 'us for another look.</p>'
                    );
                }
                flash('That listing has been sent back to the seller with your note.', 'success');
                break;

            case 'feature':
                update('products', ['featured' => $p['featured'] ? 0 : 1], 'id=?', [$id]);
                flash($p['featured']
                    ? 'Removed from the featured row.'
                    : '“' . excerpt($p['name'], 36) . '” now appears in the featured row.', 'success');
                break;

            case 'disable':
                update('products', ['status' => 'disabled', 'updated_at' => date('Y-m-d H:i:s')],
                       'id=?', [$id]);
                flash('That listing is hidden from the marketplace.', 'success');
                break;

            case 'delete':
                delete_product_record($id);
                log_activity('product_delete', 'Deleted the listing "' . $p['name'] . '"');
                flash('That listing has been deleted.', 'success');
                redirect('admin/products.php' . (input('back') ? '?' . input('back') : ''));
                break;
        }
    }

    redirect('admin/products.php' . (input('back') ? '?' . input('back') : ''));
}

/* ------------------------------------------------------------- detail view */

$viewId = (int) input('id');

if ($viewId) {
    $p = one('SELECT p.*, c.name AS category_name,
                     s.shop_name, s.slug AS shop_slug, s.city AS shop_city, s.status AS shop_status,
                     s.id AS shop_id, u.name AS seller_name, u.email AS seller_email
                FROM products p
                LEFT JOIN categories c ON c.id=p.category_id
                LEFT JOIN sellers s    ON s.id=p.seller_id
                LEFT JOIN users u      ON u.id=s.user_id
               WHERE p.id=?', [$viewId]);

    if (!$p) {
        flash('We could not find that product.', 'error');
        redirect('admin/products.php');
    }

    $images = all('SELECT * FROM product_images WHERE product_id=? ORDER BY sort,id', [$viewId]);

    $dashTitle   = 'Review listing';
    $dashSub     = $p['name'];
    $dashActions = '<a class="btn btn-sm" href="' . e(url('admin/product-form.php?id=' . $viewId))
                 . '"><i class="fa fa-pencil"></i> Edit</a> '
                 . '<a class="btn btn-sm btn-outline" href="' . e(url('admin/products.php'))
                 . '"><i class="fa fa-arrow-left"></i> All products</a>';

    require __DIR__ . '/../includes/dash-header.php';
    ?>

    <div class="dash-grid dash-grid-wide">
      <div>
        <div class="dash-card">
          <div class="dash-card-head">
            <h3>As the buyer will see it</h3>
            <div class="right"><?= status_badge($p['status']) ?></div>
          </div>
          <div class="dash-card-body">

            <?php if ($images): ?>
              <div class="img-manager mb-3">
                <?php foreach ($images as $i => $img): ?>
                  <div class="img-chip">
                    <img src="<?= e(thumb_url($img['file'])) ?>" alt="">
                    <?php if ($i === 0): ?><span class="img-main">Main</span><?php endif; ?>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php else: ?>
              <div class="alert alert-warn">
                <i class="fa fa-exclamation-circle"></i>
                <span>This listing has no photograph. Consider asking the seller to add one
                      before you approve it.</span>
              </div>
            <?php endif; ?>

            <h2 style="font-size:1.4rem;margin-bottom:.4rem"><?= e($p['name']) ?></h2>
            <p class="lead" style="font-size:1rem"><?= e($p['short_desc']) ?></p>

            <div class="detail-price" style="font-size:1.6rem">
              <?= e(money(effective_price($p))) ?>
              <?php if ((float) $p['sale_price'] > 0 && (float) $p['sale_price'] < (float) $p['price']): ?>
                <del><?= e(money($p['price'])) ?></del>
              <?php endif; ?>
              <span class="product-unit" style="font-size:.9rem">per <?= e($p['unit']) ?></span>
            </div>

            <?php if (trim((string) $p['description']) !== ''): ?>
              <div class="prose mt-3" style="font-size:.95rem">
                <?php foreach (preg_split('/\n\s*\n/', trim($p['description'])) as $para): ?>
                  <p><?= nl2br(e(trim($para))) ?></p>
                <?php endforeach; ?>
              </div>
            <?php else: ?>
              <p class="muted small mt-2">No long description supplied.</p>
            <?php endif; ?>

            <table class="table table-mini mt-3">
              <tbody>
                <tr><th>Category</th><td><?= e($p['category_name'] ?: 'Not set') ?></td></tr>
                <tr><th>Reference</th><td><?= e($p['sku'] ?: '—') ?></td></tr>
                <tr><th>Stock</th><td><?= (int) $p['stock'] ?> <?= e($p['unit']) ?></td></tr>
                <tr><th>Minimum order</th><td><?= (int) $p['min_order'] ?></td></tr>
                <tr><th>Held in</th><td><?= e($p['location'] ?: '—') ?></td></tr>
                <tr><th>Web address</th><td><code>/<?= e($p['slug']) ?></code></td></tr>
                <tr><th>Posted</th><td><?= e(datetime_nice($p['created_at'])) ?></td></tr>
                <tr><th>Last edited</th><td><?= e($p['updated_at'] ? datetime_nice($p['updated_at']) : '—') ?></td></tr>
                <tr><th>Views / sold</th><td><?= (int) $p['views'] ?> / <?= (int) $p['sold'] ?></td></tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- --------------------------------------------------------- actions -->
      <div>
        <div class="dash-card">
          <div class="dash-card-head"><h3>The seller</h3></div>
          <div class="dash-card-body">
            <?php if ($p['shop_name']): ?>
              <h4 style="margin-bottom:.2rem;font-size:1rem"><?= e($p['shop_name']) ?></h4>
              <p class="small muted">
                <?= e($p['seller_name']) ?> ·
                <a href="mailto:<?= e($p['seller_email']) ?>"><?= e($p['seller_email']) ?></a><br>
                <?= e($p['shop_city'] ?: '—') ?> · shop status: <?= status_badge($p['shop_status']) ?>
              </p>
              <a class="btn btn-sm btn-outline btn-block mt-2"
                 href="<?= e(url('admin/sellers.php?id=' . (int) $p['shop_id'])) ?>">
                <i class="fa fa-shopping-bag"></i> Open the seller profile
              </a>
            <?php else: ?>
              <p style="margin-bottom:.6rem">
                <span class="badge badge-ok"><i class="fa fa-shield"></i> CIGA Product</span>
              </p>
              <p class="muted small">Official <?= e(SITE_SHORT) ?> product added from the admin
                portal (no external seller or commission).</p>
            <?php endif; ?>
          </div>
        </div>

        <div class="dash-card">
          <div class="dash-card-head"><h3>Decision</h3></div>
          <div class="dash-card-body">

            <?php if ($p['reject_reason']): ?>
              <div class="alert alert-warn">
                <i class="fa fa-exclamation-circle"></i>
                <span><strong>Last note sent:</strong> <?= e($p['reject_reason']) ?></span>
              </div>
            <?php endif; ?>

            <?php if ($p['status'] !== 'approved'): ?>
              <form method="post" class="mb-3">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="approve">
                <input type="hidden" name="id" value="<?= $viewId ?>">
                <input type="hidden" name="back" value="id=<?= $viewId ?>">
                <button class="btn btn-block" type="submit">
                  <i class="fa fa-check"></i> Approve and publish
                </button>
              </form>
            <?php else: ?>
              <div class="alert alert-success" style="margin-bottom:1rem">
                <i class="fa fa-check-circle"></i>
                <span>This listing is live on the marketplace.</span>
              </div>
              <a class="btn btn-sm btn-outline btn-block mb-2" target="_blank" rel="noopener"
                 href="<?= e(url('product.php?slug=' . urlencode($p['slug']))) ?>">
                <i class="fa fa-external-link"></i> View it on the site
              </a>
            <?php endif; ?>

            <a class="btn btn-sm btn-outline btn-block mb-2"
               href="<?= e(url('admin/product-form.php?id=' . $viewId)) ?>">
              <i class="fa fa-pencil"></i> Edit product details
            </a>

            <form method="post" class="mb-2">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="feature">
              <input type="hidden" name="id" value="<?= $viewId ?>">
              <input type="hidden" name="back" value="id=<?= $viewId ?>">
              <button class="btn btn-sm <?= $p['featured'] ? 'btn-outline' : 'btn-gold' ?> btn-block"
                      type="submit">
                <i class="fa fa-star<?= $p['featured'] ? '' : '-o' ?>"></i>
                <?= $p['featured'] ? 'Remove from featured' : 'Add to the featured row' ?>
              </button>
            </form>

            <?php if ($p['status'] === 'approved'): ?>
              <form method="post" class="mb-2" data-confirm="Hide this listing from the marketplace?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="disable">
                <input type="hidden" name="id" value="<?= $viewId ?>">
                <input type="hidden" name="back" value="id=<?= $viewId ?>">
                <button class="btn btn-sm btn-outline btn-block" type="submit">
                  <i class="fa fa-eye-slash"></i> Hide this listing
                </button>
              </form>
            <?php endif; ?>

            <hr style="margin:1.2rem 0">

            <form method="post">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="reject">
              <input type="hidden" name="id" value="<?= $viewId ?>">
              <div class="field">
                <label for="reason">Send it back with a note</label>
                <textarea id="reason" name="reason" style="min-height:90px"
                          placeholder="Tell the seller exactly what to change — this is emailed to them."></textarea>
              </div>
              <button class="btn btn-sm btn-outline btn-block" type="submit">
                <i class="fa fa-reply"></i> Send back for changes
              </button>
            </form>

            <form method="post" class="mt-3"
                  data-confirm="Delete this listing for good? This cannot be undone.">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= $viewId ?>">
              <button class="btn btn-sm btn-danger btn-block" type="submit">
                <i class="fa fa-trash-o"></i> Delete this listing
              </button>
            </form>
          </div>
        </div>
      </div>
    </div>

    <?php
    require __DIR__ . '/../includes/dash-footer.php';
    exit;
}

/* ------------------------------------------------------------------ listing */

$status   = input('status');
$search   = input('q');
$sellerId = (int) input('seller');
$catId    = (int) input('category');
$page     = max(1, (int) input('page', 1));
$per      = 20;

$where  = ['1=1'];
$params = [];

if (in_array($status, ['pending', 'approved', 'rejected', 'disabled'], true)) {
    $where[]  = 'p.status = ?';
    $params[] = $status;
}
if ($status === 'featured') {
    $where[] = 'p.featured = 1';
}
if ($status === 'ciga') {
    $where[] = 'p.seller_id IS NULL';
}
if ($sellerId) {
    $where[]  = 'p.seller_id = ?';
    $params[] = $sellerId;
}
if ($catId) {
    $where[]  = 'p.category_id = ?';
    $params[] = $catId;
}
if ($search !== '') {
    $where[]  = '(p.name LIKE ? OR p.sku LIKE ? OR COALESCE(s.shop_name, ?) LIKE ?)';
    $like     = '%' . $search . '%';
    array_push($params, $like, $like, SITE_SHORT . ' CIGA', $like);
}

$base = ' FROM products p
          LEFT JOIN sellers s    ON s.id = p.seller_id
          LEFT JOIN categories c ON c.id = p.category_id
         WHERE ' . implode(' AND ', $where);

$total = (int) val('SELECT COUNT(*)' . $base, $params, 0);
[$limit, $offset, $pages, $page] = paginate($total, $per, $page);

$rows = all(
    'SELECT p.*, s.shop_name, s.id AS shop_id, c.name AS category_name,
            (SELECT file FROM product_images WHERE product_id=p.id ORDER BY sort,id LIMIT 1) AS image'
    . $base . " ORDER BY FIELD(p.status,'pending','rejected','approved','disabled'), p.id DESC"
    . ' LIMIT ' . $limit . ' OFFSET ' . $offset,
    $params
);

$counts = [];
foreach (all('SELECT status, COUNT(*) n FROM products GROUP BY status') as $c) {
    $counts[$c['status']] = (int) $c['n'];
}
$counts['all']      = array_sum($counts);
$counts['featured'] = (int) val('SELECT COUNT(*) FROM products WHERE featured=1', [], 0);
$counts['ciga']     = (int) val('SELECT COUNT(*) FROM products WHERE seller_id IS NULL', [], 0);

$cats = all("SELECT id,name FROM categories ORDER BY sort,name");

$dashTitle   = 'Products';
$dashSub     = $total . ' ' . ($total === 1 ? 'listing' : 'listings');
$dashActions = '<a class="btn btn-sm" href="' . e(url('admin/product-form.php'))
             . '"><i class="fa fa-plus"></i> Add CIGA product</a>';

require __DIR__ . '/../includes/dash-header.php';
?>

<div class="dash-tabs">
  <?php foreach ([
      ''          => 'All',
      'ciga'      => 'CIGA products',
      'pending'   => 'Awaiting approval',
      'approved'  => 'Live',
      'rejected'  => 'Sent back',
      'disabled'  => 'Hidden',
      'featured'  => 'Featured',
  ] as $key => $label):
      $n = $key === '' ? ($counts['all'] ?? 0) : ($counts[$key] ?? 0);
  ?>
    <a class="<?= $status === $key ? 'active' : '' ?>"
       href="<?= e(url('admin/products.php' . ($key ? '?status=' . $key : ''))) ?>">
      <?= e($label) ?> <span class="n">(<?= $n ?>)</span>
    </a>
  <?php endforeach; ?>
</div>

<form class="dash-filters" method="get">
  <?php if ($status !== ''): ?>
    <input type="hidden" name="status" value="<?= e($status) ?>">
  <?php endif; ?>
  <div class="field">
    <label for="q">Search</label>
    <input id="q" name="q" placeholder="Product, reference or shop…" value="<?= e($search) ?>">
  </div>
  <div class="field">
    <label for="category">Category</label>
    <select id="category" name="category">
      <option value="">Every category</option>
      <?php foreach ($cats as $c): ?>
        <option value="<?= (int) $c['id'] ?>" <?= $catId === (int) $c['id'] ? 'selected' : '' ?>>
          <?= e($c['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="actions">
    <button class="btn btn-sm" type="submit"><i class="fa fa-search"></i> Filter</button>
    <?php if ($search !== '' || $catId || $sellerId): ?>
      <a class="btn btn-sm btn-outline" href="<?= e(url('admin/products.php')) ?>">Clear</a>
    <?php endif; ?>
  </div>
</form>

<div class="dash-card">
  <div class="dash-card-head"><h3>Listings</h3></div>

  <?php if ($rows): ?>
    <div class="dash-card-body flush table-wrap">
      <table class="table">
        <thead>
          <tr><th>Product</th><th>Seller</th><th class="num">Price</th><th class="num">Stock</th>
              <th class="num">Sold</th><th>Status</th><th></th></tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $p): ?>
            <tr>
              <td>
                <div class="cell-product">
                  <img class="thumb" src="<?= e(thumb_url($p['image'])) ?>" alt="">
                  <div>
                    <strong><?= e(excerpt($p['name'], 52)) ?>
                      <?php if ($p['featured']): ?>
                        <i class="fa fa-star" style="color:var(--gold);font-size:.75rem"
                           title="Featured"></i>
                      <?php endif; ?>
                    </strong>
                    <span><?= e($p['category_name'] ?: 'No category') ?>
                      · <?= e(time_ago($p['created_at'])) ?></span>
                  </div>
                </div>
              </td>
              <td>
                <?php if ($p['shop_name']): ?>
                  <a href="<?= e(url('admin/sellers.php?id=' . (int) $p['shop_id'])) ?>">
                    <?= e(excerpt($p['shop_name'], 24)) ?></a>
                <?php else: ?>
                  <span class="badge badge-ok"><i class="fa fa-shield"></i> CIGA Product</span>
                <?php endif; ?>
              </td>
              <td class="num"><strong><?= e(money(effective_price($p))) ?></strong>
                <div class="small muted">per <?= e($p['unit']) ?></div></td>
              <td class="num"><?= (int) $p['stock'] ?></td>
              <td class="num"><?= (int) $p['sold'] ?></td>
              <td><?= status_badge($p['status']) ?></td>
              <td>
                <div class="row-actions">
                  <a class="act" title="Review"
                     href="<?= e(url('admin/products.php?id=' . (int) $p['id'])) ?>">
                    <i class="fa fa-eye"></i></a>
                  <a class="act" title="Edit"
                     href="<?= e(url('admin/product-form.php?id=' . (int) $p['id'])) ?>">
                    <i class="fa fa-pencil"></i></a>

                  <?php if ($p['status'] !== 'approved'): ?>
                    <form method="post">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="approve">
                      <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                      <input type="hidden" name="back" value="status=<?= e($status) ?>">
                      <button class="act act-ok" type="submit" title="Approve">
                        <i class="fa fa-check"></i></button>
                    </form>
                  <?php else: ?>
                    <form method="post">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="feature">
                      <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                      <input type="hidden" name="back" value="status=<?= e($status) ?>">
                      <button class="act" type="submit"
                              title="<?= $p['featured'] ? 'Remove from featured' : 'Feature this' ?>">
                        <i class="fa fa-star<?= $p['featured'] ? '' : '-o' ?>"></i></button>
                    </form>
                    <form method="post" data-confirm="Hide this listing?">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="disable">
                      <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                      <input type="hidden" name="back" value="status=<?= e($status) ?>">
                      <button class="act" type="submit" title="Hide">
                        <i class="fa fa-eye-slash"></i></button>
                    </form>
                  <?php endif; ?>

                  <form method="post"
                        data-confirm="Delete “<?= e($p['name']) ?>” for good? This cannot be undone.">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                    <input type="hidden" name="back" value="status=<?= e($status) ?>">
                    <button class="act act-bad" type="submit" title="Delete">
                      <i class="fa fa-trash-o"></i></button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($pages > 1): ?>
      <div class="dash-card-foot"><?= pagination_links($pages, $page) ?></div>
    <?php endif; ?>

  <?php else: ?>
    <div class="dash-empty">
      <i class="fa fa-cube"></i>
      <h4>No listings match that filter</h4>
      <p>Change the status or category, or clear the search.</p>
      <a class="btn btn-sm btn-outline" href="<?= e(url('admin/products.php')) ?>">Show everything</a>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/dash-footer.php'; ?>
