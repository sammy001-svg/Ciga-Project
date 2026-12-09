<?php
/**
 * Seller's product list: filter by status, edit, enable/disable, delete.
 */

require __DIR__ . '/_nav.php';

/* ----------------------------------------------------------------- actions */

if (is_post()) {
    csrf_check();

    $id = (int) input('id');
    $p  = $id ? one('SELECT * FROM products WHERE id=? AND seller_id=?', [$id, $sellerId]) : null;

    if (!$p) {
        flash('We could not find that product in your shop.', 'error');

    } else {
        switch (input('action')) {
            case 'disable':
                update('products', ['status' => 'disabled', 'updated_at' => date('Y-m-d H:i:s')],
                       'id=?', [$id]);
                flash('“' . $p['name'] . '” has been taken off the marketplace.', 'success');
                break;

            case 'enable':
                // Back to pending, so an administrator re-checks it.
                $auto = setting('auto_approve_products', '0') === '1';
                update('products', [
                    'status'     => $auto ? 'approved' : 'pending',
                    'updated_at' => date('Y-m-d H:i:s'),
                ], 'id=?', [$id]);
                flash($auto
                    ? '“' . $p['name'] . '” is live again.'
                    : '“' . $p['name'] . '” has been sent for approval.', 'success');
                break;

            case 'delete':
                foreach (all('SELECT file FROM product_images WHERE product_id=?', [$id]) as $img) {
                    delete_upload($img['file'], 'products');
                }
                q('DELETE FROM products WHERE id=? AND seller_id=?', [$id, $sellerId]);
                log_activity('product_delete', 'Deleted product "' . $p['name'] . '"');
                flash('“' . $p['name'] . '” has been deleted.', 'success');
                break;

            case 'stock':
                $stock = max(0, (int) input('stock'));
                update('products', ['stock' => $stock, 'updated_at' => date('Y-m-d H:i:s')],
                       'id=?', [$id]);
                flash('Stock for “' . $p['name'] . '” is now ' . $stock . '.', 'success');
                break;
        }
    }
    redirect('seller/products.php' . (input('status') ? '?status=' . urlencode(input('status')) : ''));
}

/* ------------------------------------------------------------------ listing */

$status = input('status');
$search = input('q');
$page   = max(1, (int) input('page', 1));
$per    = 15;

$where  = ['p.seller_id = ?'];
$params = [$sellerId];

if (in_array($status, ['pending', 'approved', 'rejected', 'disabled'], true)) {
    $where[]  = 'p.status = ?';
    $params[] = $status;
}
if ($search !== '') {
    $where[]  = '(p.name LIKE ? OR p.sku LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}

$sql   = ' FROM products p LEFT JOIN categories c ON c.id=p.category_id WHERE ' . implode(' AND ', $where);
$total = (int) val('SELECT COUNT(*)' . $sql, $params, 0);

[$limit, $offset, $pages, $page] = paginate($total, $per, $page);

$rows = all(
    'SELECT p.*, c.name AS category_name,
            (SELECT file FROM product_images WHERE product_id=p.id ORDER BY sort,id LIMIT 1) AS image,
            (SELECT COALESCE(ROUND(AVG(rating),1),0) FROM reviews
              WHERE product_id=p.id AND status=\'approved\') AS rating'
    . $sql . ' ORDER BY p.id DESC LIMIT ' . $limit . ' OFFSET ' . $offset,
    $params
);

/* Tab counts. */
$counts = [];
foreach (all("SELECT status, COUNT(*) n FROM products WHERE seller_id=? GROUP BY status",
             [$sellerId]) as $c) {
    $counts[$c['status']] = (int) $c['n'];
}
$counts['all'] = array_sum($counts);

$dashTitle = 'My products';
$dashSub   = $total . ' ' . ($total === 1 ? 'listing' : 'listings');

// Say how much of the package allowance is used, so nobody is surprised by
// the posting form turning them away.
$listingCap = seller_product_limit($seller);
if ($listingCap > 0) {
    $dashSub .= ' · ' . seller_product_count($sellerId) . ' of ' . $listingCap
              . ' allowed by your package';
}

require __DIR__ . '/../includes/dash-header.php';
?>

<div class="dash-tabs">
  <?php foreach ([
      ''         => 'All',
      'approved' => 'Live',
      'pending'  => 'Awaiting approval',
      'rejected' => 'Needs changes',
      'disabled' => 'Hidden',
  ] as $key => $label):
      $n = $key === '' ? ($counts['all'] ?? 0) : ($counts[$key] ?? 0);
  ?>
    <a class="<?= $status === $key ? 'active' : '' ?>"
       href="<?= e(url('seller/products.php' . ($key ? '?status=' . $key : ''))) ?>">
      <?= e($label) ?> <span class="n">(<?= $n ?>)</span>
    </a>
  <?php endforeach; ?>
</div>

<form class="dash-filters" method="get">
  <?php if ($status !== ''): ?>
    <input type="hidden" name="status" value="<?= e($status) ?>">
  <?php endif; ?>
  <div class="field">
    <label for="q">Search your products</label>
    <input id="q" name="q" placeholder="Name or reference…" value="<?= e($search) ?>">
  </div>
  <div class="actions">
    <button class="btn btn-sm" type="submit"><i class="fa fa-search"></i> Search</button>
    <?php if ($search !== ''): ?>
      <a class="btn btn-sm btn-outline" href="<?= e(url('seller/products.php')) ?>">Clear</a>
    <?php endif; ?>
  </div>
</form>

<div class="dash-card">
  <div class="dash-card-head">
    <h3>Your listings</h3>
    <div class="right">
      <a class="btn btn-sm" href="<?= e(url('seller/product-form.php')) ?>">
        <i class="fa fa-plus"></i> Post a product
      </a>
    </div>
  </div>

  <?php if ($rows): ?>
    <div class="dash-card-body flush table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Product</th>
            <th class="num">Price</th>
            <th style="width:135px">Stock</th>
            <th class="num">Sold</th>
            <th>Status</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $p): ?>
            <tr>
              <td>
                <div class="cell-product">
                  <img class="thumb" src="<?= e(thumb_url($p['image'])) ?>" alt="">
                  <div>
                    <strong><?= e($p['name']) ?></strong>
                    <span>
                      <?= e($p['category_name'] ?: 'No category') ?>
                      <?php if ($p['sku']): ?> · <?= e($p['sku']) ?><?php endif; ?>
                      <?php if ((float) $p['rating'] > 0): ?>
                        · <?= e($p['rating']) ?>★
                      <?php endif; ?>
                    </span>
                    <?php if ($p['status'] === 'rejected' && $p['reject_reason']): ?>
                      <span style="color:#c62828;display:block;margin-top:2px">
                        <i class="fa fa-info-circle"></i> <?= e($p['reject_reason']) ?>
                      </span>
                    <?php endif; ?>
                  </div>
                </div>
              </td>

              <td class="num">
                <strong><?= e(money(effective_price($p))) ?></strong>
                <?php if ((float) $p['sale_price'] > 0 && (float) $p['sale_price'] < (float) $p['price']): ?>
                  <div class="small muted"><del><?= e(money($p['price'])) ?></del></div>
                <?php endif; ?>
                <div class="small muted">per <?= e($p['unit'] ?: 'piece') ?></div>
              </td>

              <td>
                <form method="post" class="flex gap-2 items-center" style="gap:6px">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="stock">
                  <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                  <input type="hidden" name="status" value="<?= e($status) ?>">
                  <label class="sr-only" for="st<?= (int) $p['id'] ?>">Stock</label>
                  <input id="st<?= (int) $p['id'] ?>" name="stock" type="number" min="0"
                         value="<?= (int) $p['stock'] ?>"
                         style="width:78px;padding:.4rem .5rem;text-align:center">
                  <button class="act act-ok" type="submit" title="Save the stock level">
                    <i class="fa fa-check"></i>
                  </button>
                </form>
                <?php if ((int) $p['stock'] <= 3): ?>
                  <span class="small" style="color:var(--gold)">Running low</span>
                <?php endif; ?>
              </td>

              <td class="num"><?= number_format((int) $p['sold']) ?>
                <div class="small muted"><?= number_format((int) $p['views']) ?> views</div>
              </td>

              <td><?= status_badge($p['status']) ?></td>

              <td>
                <div class="row-actions">
                  <?php if ($p['status'] === 'approved'): ?>
                    <a class="act" title="View on the site" target="_blank" rel="noopener"
                       href="<?= e(url('product.php?slug=' . urlencode($p['slug']))) ?>">
                      <i class="fa fa-external-link"></i>
                    </a>
                  <?php endif; ?>

                  <a class="act" title="Edit"
                     href="<?= e(url('seller/product-form.php?id=' . (int) $p['id'])) ?>">
                    <i class="fa fa-pencil"></i>
                  </a>

                  <?php if ($p['status'] === 'disabled' || $p['status'] === 'rejected'): ?>
                    <form method="post">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="enable">
                      <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                      <input type="hidden" name="status" value="<?= e($status) ?>">
                      <button class="act act-ok" type="submit" title="Put it back on the marketplace">
                        <i class="fa fa-eye"></i>
                      </button>
                    </form>
                  <?php else: ?>
                    <form method="post">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="disable">
                      <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                      <input type="hidden" name="status" value="<?= e($status) ?>">
                      <button class="act" type="submit" title="Hide it from the marketplace">
                        <i class="fa fa-eye-slash"></i>
                      </button>
                    </form>
                  <?php endif; ?>

                  <form method="post"
                        data-confirm="Delete “<?= e($p['name']) ?>” for good? This cannot be undone.">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                    <input type="hidden" name="status" value="<?= e($status) ?>">
                    <button class="act act-bad" type="submit" title="Delete">
                      <i class="fa fa-trash-o"></i>
                    </button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($pages > 1): ?>
      <div class="dash-card-foot">
        <?= pagination_links($pages, $page) ?>
      </div>
    <?php endif; ?>

  <?php else: ?>
    <div class="dash-empty">
      <i class="fa fa-cube"></i>
      <h4><?= $status || $search ? 'Nothing matches that filter' : 'You have not posted a product yet' ?></h4>
      <p><?= $status || $search
            ? 'Try a different status or clear the search.'
            : 'Add your first listing — name, price, stock and a photo or two is all it takes.' ?></p>
      <a class="btn btn-sm" href="<?= e(url('seller/product-form.php')) ?>">
        <i class="fa fa-plus"></i> Post a product
      </a>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/dash-footer.php'; ?>
