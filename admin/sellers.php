<?php
/**
 * Sellers: approve, reject, suspend, set commission, view one in detail.
 */

require __DIR__ . '/_nav.php';

/* ----------------------------------------------------------------- actions */

if (is_post()) {
    csrf_check();

    $id     = (int) input('id');
    $seller = $id ? one('SELECT s.*, u.name AS user_name, u.email AS user_email
                           FROM sellers s JOIN users u ON u.id=s.user_id WHERE s.id=?', [$id]) : null;

    if (!$seller) {
        flash('We could not find that seller.', 'error');

    } else {
        switch (input('action')) {

            case 'approve':
                update('sellers', [
                    'status'        => 'approved',
                    'reject_reason' => null,
                    'approved_at'   => date('Y-m-d H:i:s'),
                ], 'id=?', [$id]);
                update('users', ['role' => 'seller'], 'id=?', [$seller['user_id']]);
                log_activity('seller_approve', 'Approved the shop "' . $seller['shop_name'] . '"');

                send_mail(
                    $seller['user_email'],
                    'Your shop is live — ' . SITE_SHORT,
                    '<p>Hello ' . e($seller['user_name']) . ',</p>'
                    . '<p>Good news — <strong>' . e($seller['shop_name']) . '</strong> has been '
                    . 'approved and is now live on the marketplace.</p>'
                    . '<p>Sign in to your seller dashboard to post your first products. Listing '
                    . 'is free, and commission of '
                    . e(number_format((float) $seller['commission_rate'], 1))
                    . '% applies only to completed sales.</p>'
                );
                flash('“' . $seller['shop_name'] . '” is approved and the seller has been emailed.', 'success');
                break;

            case 'reject':
                $reason = mb_substr(input('reason'), 0, 255);
                update('sellers', [
                    'status'        => 'suspended',
                    'reject_reason' => $reason ?: 'The application did not meet our requirements.',
                ], 'id=?', [$id]);
                log_activity('seller_reject', 'Declined the shop "' . $seller['shop_name'] . '"');

                send_mail(
                    $seller['user_email'],
                    'About your seller application — ' . SITE_SHORT,
                    '<p>Hello ' . e($seller['user_name']) . ',</p>'
                    . '<p>Thank you for applying to sell on the marketplace. We are not able to '
                    . 'approve <strong>' . e($seller['shop_name']) . '</strong> at this stage.</p>'
                    . ($reason ? '<p><strong>Reason:</strong> ' . e($reason) . '</p>' : '')
                    . '<p>If you can address this, please reply to this email and we will look '
                    . 'at the application again.</p>'
                );
                flash('That application has been declined and the applicant emailed.', 'success');
                break;

            case 'suspend':
                update('sellers', [
                    'status'        => 'suspended',
                    'reject_reason' => mb_substr(input('reason'), 0, 255) ?: null,
                ], 'id=?', [$id]);
                q("UPDATE products SET status='disabled' WHERE seller_id=? AND status='approved'", [$id]);
                log_activity('seller_suspend', 'Suspended the shop "' . $seller['shop_name'] . '"');
                flash('“' . $seller['shop_name'] . '” is suspended and its listings hidden.', 'success');
                break;

            case 'reinstate':
                update('sellers', [
                    'status'        => 'approved',
                    'reject_reason' => null,
                    'approved_at'   => $seller['approved_at'] ?: date('Y-m-d H:i:s'),
                ], 'id=?', [$id]);
                log_activity('seller_reinstate', 'Reinstated the shop "' . $seller['shop_name'] . '"');
                flash('“' . $seller['shop_name'] . '” is active again. Its listings stay hidden '
                    . 'until you approve them.', 'success');
                break;

            case 'commission':
                $rate = max(0, min(50, (float) input('rate')));
                update('sellers', ['commission_rate' => $rate], 'id=?', [$id]);
                flash('Commission for “' . $seller['shop_name'] . '” is now '
                    . number_format($rate, 1) . '%.', 'success');
                break;

            case 'delete':
                delete_seller_record($id);
                $owner = one('SELECT id, role, email FROM users WHERE id=?', [(int) $seller['user_id']]);
                if ($owner) {
                    if (str_ends_with($owner['email'], '@sample.invalid') && $owner['role'] !== 'admin') {
                        delete_user_record((int) $owner['id']);
                    } elseif ($owner['role'] === 'seller') {
                        update('users', ['role' => 'buyer'], 'id=?', [(int) $owner['id']]);
                    }
                }
                log_activity('seller_delete', 'Deleted the shop "' . $seller['shop_name'] . '"');
                flash('“' . $seller['shop_name'] . '” and all of its products have been deleted.', 'success');
                redirect('admin/sellers.php' . (input('back') ? '?' . input('back') : ''));
                break;
        }
    }

    redirect('admin/sellers.php' . (input('back') ? '?' . input('back') : ''));
}

/* ------------------------------------------------------------ detail view */

$viewId = (int) input('id');

if ($viewId) {
    $s = one('SELECT s.*, u.name AS user_name, u.email AS user_email, u.phone AS user_phone,
                     u.created_at AS joined, u.last_login
                FROM sellers s JOIN users u ON u.id=s.user_id WHERE s.id=?', [$viewId]);

    if (!$s) {
        flash('We could not find that seller.', 'error');
        redirect('admin/sellers.php');
    }

    $stats = one(
        "SELECT COUNT(DISTINCT oi.order_id)    AS orders,
                COALESCE(SUM(oi.subtotal),0)   AS gross,
                COALESCE(SUM(oi.commission),0) AS fees
           FROM order_items oi
           JOIN orders o ON o.id=oi.order_id
          WHERE oi.seller_id=? AND o.status<>'cancelled'", [$viewId]
    ) ?: ['orders' => 0, 'gross' => 0, 'fees' => 0];

    $prodCounts = [];
    foreach (all('SELECT status, COUNT(*) n FROM products WHERE seller_id=? GROUP BY status',
                 [$viewId]) as $r) {
        $prodCounts[$r['status']] = (int) $r['n'];
    }

    $paidOut = (float) val("SELECT COALESCE(SUM(amount),0) FROM payouts
                             WHERE seller_id=? AND status='paid'", [$viewId], 0);

    $recent = all(
        "SELECT p.id, p.name, p.price, p.stock, p.status, p.sold, p.created_at,
                (SELECT file FROM product_images WHERE product_id=p.id ORDER BY sort,id LIMIT 1) AS image
           FROM products p WHERE p.seller_id=? ORDER BY p.id DESC LIMIT 10", [$viewId]
    );

    $dashTitle   = $s['shop_name'];
    $dashSub     = 'Seller profile and performance';
    $dashActions = '<a class="btn btn-sm btn-outline" href="' . e(url('admin/sellers.php'))
                 . '"><i class="fa fa-arrow-left"></i> All sellers</a>';

    require __DIR__ . '/../includes/dash-header.php';
    ?>

    <div class="dash-grid dash-grid-wide">
      <div>
        <div class="dash-card">
          <div class="dash-card-head">
            <h3>Shop details</h3>
            <div class="right"><?= status_badge($s['status']) ?></div>
          </div>
          <div class="dash-card-body">
            <div class="flex gap-2 items-center wrap-flex mb-3" style="gap:16px">
              <?php if ($s['logo']): ?>
                <img src="<?= e(thumb_url($s['logo'], 'shops')) ?>" alt=""
                     style="width:78px;height:78px;border-radius:50%;object-fit:cover">
              <?php else: ?>
                <div style="width:78px;height:78px;border-radius:50%;background:var(--grad-green);
                            color:#fff;display:grid;place-items:center;font-family:var(--head);
                            font-weight:700;font-size:1.7rem">
                  <?= e(strtoupper(mb_substr($s['shop_name'], 0, 1))) ?>
                </div>
              <?php endif; ?>
              <div>
                <h3 style="margin:0 0 .2rem"><?= e($s['shop_name']) ?></h3>
                <p class="small muted" style="margin:0">
                  /<?= e($s['slug']) ?> · applied <?= e(date_nice($s['created_at'])) ?>
                </p>
              </div>
            </div>

            <?php if ($s['description']): ?>
              <p style="background:var(--bg-soft);padding:14px;border-radius:var(--radius-sm);
                        font-size:.93rem"><?= nl2br(e($s['description'])) ?></p>
            <?php endif; ?>

            <?php if ($s['reject_reason']): ?>
              <div class="alert alert-warn">
                <i class="fa fa-exclamation-circle"></i>
                <span><strong>Note on file:</strong> <?= e($s['reject_reason']) ?></span>
              </div>
            <?php endif; ?>

            <table class="table table-mini mt-2">
              <tbody>
                <tr><th>Account holder</th><td><?= e($s['user_name']) ?></td></tr>
                <tr><th>Email</th><td><a href="mailto:<?= e($s['user_email']) ?>"><?= e($s['user_email']) ?></a></td></tr>
                <tr><th>Phone</th><td><?= e($s['phone'] ?: $s['user_phone'] ?: '—') ?></td></tr>
                <tr><th>WhatsApp</th><td><?= e($s['whatsapp'] ?: '—') ?></td></tr>
                <tr><th>Address</th><td><?= e(trim(($s['address'] ?: '') . ', ' . place_line($s)
                                           . ', ' . ($s['country'] ?: ''), ', ') ?: '—') ?></td></tr>
                <tr><th>Sector</th><td><?= e($s['sector'] ?: '—') ?></td></tr>
                <tr><th>Business registration</th><td><?= e($s['business_reg'] ?: 'Not supplied') ?></td></tr>
                <tr><th>Payout method</th>
                    <td><?= e(ucwords(str_replace('_', ' ', (string) $s['payout_method'])) ?: '—') ?>
                        <?php if ($s['payout_details']): ?>
                          <div class="small muted"><?= e($s['payout_details']) ?></div>
                        <?php endif; ?></td></tr>
                <tr><th>Member since</th><td><?= e(date_nice($s['joined'])) ?></td></tr>
                <tr><th>Last signed in</th><td><?= e($s['last_login'] ? datetime_nice($s['last_login']) : 'Never') ?></td></tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- their products -->
        <div class="dash-card">
          <div class="dash-card-head">
            <h3>Their listings</h3>
            <div class="right">
              <a class="btn btn-sm btn-outline"
                 href="<?= e(url('admin/products.php?seller=' . $viewId)) ?>">All their products</a>
            </div>
          </div>

          <?php if ($recent): ?>
            <div class="dash-card-body flush table-wrap">
              <table class="table">
                <thead>
                  <tr><th>Product</th><th class="num">Price</th><th class="num">Stock</th>
                      <th class="num">Sold</th><th>Status</th><th></th></tr>
                </thead>
                <tbody>
                  <?php foreach ($recent as $p): ?>
                    <tr>
                      <td>
                        <div class="cell-product">
                          <img class="thumb" src="<?= e(thumb_url($p['image'])) ?>" alt="">
                          <div><strong><?= e(excerpt($p['name'], 46)) ?></strong>
                            <span><?= e(date_nice($p['created_at'])) ?></span></div>
                        </div>
                      </td>
                      <td class="num"><?= e(money($p['price'])) ?></td>
                      <td class="num"><?= (int) $p['stock'] ?></td>
                      <td class="num"><?= (int) $p['sold'] ?></td>
                      <td><?= status_badge($p['status']) ?></td>
                      <td>
                        <a class="act" title="Review"
                           href="<?= e(url('admin/products.php?id=' . (int) $p['id'])) ?>">
                          <i class="fa fa-eye"></i></a>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php else: ?>
            <div class="dash-empty" style="padding:34px 18px">
              <i class="fa fa-cube"></i>
              <h4>No listings yet</h4>
              <p>This seller has not posted a product.</p>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- ------------------------------------------------------- decisions -->
      <div>
        <div class="dash-card">
          <div class="dash-card-head"><h3>Performance</h3></div>
          <div class="dash-card-body">
            <div class="summary-row"><span>Orders</span><span><?= (int) $stats['orders'] ?></span></div>
            <div class="summary-row"><span>Gross sales</span><span><?= e(money($stats['gross'])) ?></span></div>
            <div class="summary-row"><span>Commission to us</span><span><?= e(money($stats['fees'])) ?></span></div>
            <div class="summary-row"><span>Paid out</span><span><?= e(money($paidOut)) ?></span></div>
            <div class="summary-row"><span>Live products</span><span><?= $prodCounts['approved'] ?? 0 ?></span></div>
            <div class="summary-row"><span>Awaiting approval</span><span><?= $prodCounts['pending'] ?? 0 ?></span></div>
          </div>
        </div>

        <div class="dash-card">
          <div class="dash-card-head"><h3>Commission rate</h3></div>
          <div class="dash-card-body">
            <form method="post">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="commission">
              <input type="hidden" name="id" value="<?= $viewId ?>">
              <input type="hidden" name="back" value="id=<?= $viewId ?>">
              <div class="field">
                <label for="rate">Rate for this seller (%)</label>
                <input id="rate" name="rate" type="number" min="0" max="50" step="0.1"
                       value="<?= e(number_format((float) $s['commission_rate'], 1)) ?>">
                <p class="hint">The platform default is
                   <?= e(setting('commission_rate', (string) DEFAULT_COMMISSION)) ?>%.</p>
              </div>
              <button class="btn btn-sm btn-block" type="submit">
                <i class="fa fa-save"></i> Save the rate
              </button>
            </form>
          </div>
        </div>

        <div class="dash-card">
          <div class="dash-card-head"><h3>Decision</h3></div>
          <div class="dash-card-body">

            <?php if ($s['status'] === 'pending'): ?>
              <form method="post" class="mb-3">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="approve">
                <input type="hidden" name="id" value="<?= $viewId ?>">
                <button class="btn btn-block" type="submit">
                  <i class="fa fa-check"></i> Approve this shop
                </button>
              </form>

              <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reject">
                <input type="hidden" name="id" value="<?= $viewId ?>">
                <div class="field">
                  <label for="reason">Reason for declining</label>
                  <textarea id="reason" name="reason" style="min-height:80px"
                            placeholder="This is sent to the applicant, so keep it clear and fair."></textarea>
                </div>
                <button class="btn btn-sm btn-outline btn-block" type="submit">
                  <i class="fa fa-ban"></i> Decline the application
                </button>
              </form>

            <?php elseif ($s['status'] === 'approved'): ?>
              <p class="small muted">This shop is live. Suspending it hides the shop and every
                 one of its listings straight away.</p>
              <form method="post"
                    data-confirm="Suspend this shop and hide all of its listings?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="suspend">
                <input type="hidden" name="id" value="<?= $viewId ?>">
                <input type="hidden" name="back" value="id=<?= $viewId ?>">
                <div class="field">
                  <label for="reason">Reason (kept on file)</label>
                  <input id="reason" name="reason" placeholder="Optional">
                </div>
                <button class="btn btn-danger btn-sm btn-block" type="submit">
                  <i class="fa fa-ban"></i> Suspend this shop
                </button>
              </form>

            <?php else: ?>
              <p class="small muted">This shop is suspended. Reinstating it makes the shop
                 visible again; its listings stay hidden until you approve them.</p>
              <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reinstate">
                <input type="hidden" name="id" value="<?= $viewId ?>">
                <input type="hidden" name="back" value="id=<?= $viewId ?>">
                <button class="btn btn-block" type="submit">
                  <i class="fa fa-check"></i> Reinstate this shop
                </button>
              </form>
            <?php endif; ?>

            <?php if ($s['status'] === 'approved'): ?>
              <a class="btn btn-sm btn-outline btn-block mt-2" target="_blank" rel="noopener"
                 href="<?= e(url('shop.php?slug=' . urlencode($s['slug']))) ?>">
                <i class="fa fa-external-link"></i> View the public shop page
              </a>
            <?php endif; ?>

            <hr style="margin:1.2rem 0">
            <form method="post"
                  data-confirm="Delete “<?= e($s['shop_name']) ?>” and all of its products? Past orders stay on record, and this cannot be undone.">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= $viewId ?>">
              <button class="btn btn-sm btn-danger btn-block" type="submit">
                <i class="fa fa-trash-o"></i> Delete this seller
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

$status = input('status');
$search = input('q');
$page   = max(1, (int) input('page', 1));
$per    = 20;

$where  = ['1=1'];
$params = [];

if (in_array($status, ['pending', 'approved', 'suspended'], true)) {
    $where[]  = 's.status = ?';
    $params[] = $status;
}
if ($search !== '') {
    $where[]  = '(s.shop_name LIKE ? OR s.city LIKE ? OR u.name LIKE ? OR u.email LIKE ?)';
    $like     = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
}

$base  = ' FROM sellers s JOIN users u ON u.id=s.user_id WHERE ' . implode(' AND ', $where);
$total = (int) val('SELECT COUNT(*)' . $base, $params, 0);

[$limit, $offset, $pages, $page] = paginate($total, $per, $page);

$rows = all(
    'SELECT s.*, u.name AS user_name, u.email AS user_email,
            (SELECT COUNT(*) FROM products p WHERE p.seller_id=s.id) AS products,
            (SELECT COALESCE(SUM(oi.subtotal),0) FROM order_items oi
               JOIN orders o ON o.id=oi.order_id
              WHERE oi.seller_id=s.id AND o.status<>\'cancelled\') AS gross'
    . $base . ' ORDER BY FIELD(s.status, \'pending\', \'approved\', \'suspended\'), s.id DESC'
    . ' LIMIT ' . $limit . ' OFFSET ' . $offset,
    $params
);

$counts = [];
foreach (all('SELECT status, COUNT(*) n FROM sellers GROUP BY status') as $c) {
    $counts[$c['status']] = (int) $c['n'];
}
$counts['all'] = array_sum($counts);

$dashTitle = 'Sellers';
$dashSub   = $total . ' ' . ($total === 1 ? 'shop' : 'shops');

require __DIR__ . '/../includes/dash-header.php';
?>

<div class="dash-tabs">
  <?php foreach ([
      ''          => 'All',
      'pending'   => 'Awaiting approval',
      'approved'  => 'Live',
      'suspended' => 'Suspended',
  ] as $key => $label):
      $n = $key === '' ? ($counts['all'] ?? 0) : ($counts[$key] ?? 0);
  ?>
    <a class="<?= $status === $key ? 'active' : '' ?>"
       href="<?= e(url('admin/sellers.php' . ($key ? '?status=' . $key : ''))) ?>">
      <?= e($label) ?> <span class="n">(<?= $n ?>)</span>
    </a>
  <?php endforeach; ?>
</div>

<form class="dash-filters" method="get">
  <?php if ($status !== ''): ?>
    <input type="hidden" name="status" value="<?= e($status) ?>">
  <?php endif; ?>
  <div class="field">
    <label for="q">Find a seller</label>
    <input id="q" name="q" placeholder="Shop, town, owner name or email…" value="<?= e($search) ?>">
  </div>
  <div class="actions">
    <button class="btn btn-sm" type="submit"><i class="fa fa-search"></i> Search</button>
    <?php if ($search !== ''): ?>
      <a class="btn btn-sm btn-outline" href="<?= e(url('admin/sellers.php')) ?>">Clear</a>
    <?php endif; ?>
  </div>
</form>

<div class="dash-card">
  <div class="dash-card-head"><h3>Registered shops</h3></div>

  <?php if ($rows): ?>
    <div class="dash-card-body flush table-wrap">
      <table class="table">
        <thead>
          <tr><th>Shop</th><th>Owner</th><th>Location</th><th class="num">Products</th>
              <th class="num">Gross sales</th><th class="num">Rate</th><th>Status</th><th></th></tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $s): ?>
            <tr>
              <td>
                <div class="cell-product">
                  <?php if ($s['logo']): ?>
                    <img class="thumb" style="border-radius:50%"
                         src="<?= e(thumb_url($s['logo'], 'shops')) ?>" alt="">
                  <?php else: ?>
                    <div class="thumb" style="border-radius:50%;background:var(--grad-green);
                         color:#fff;display:grid;place-items:center;font-family:var(--head);
                         font-weight:700">
                      <?= e(strtoupper(mb_substr($s['shop_name'], 0, 1))) ?>
                    </div>
                  <?php endif; ?>
                  <div>
                    <strong><?= e($s['shop_name']) ?></strong>
                    <span><?= e($s['sector'] ?: 'No sector') ?>
                      · joined <?= e(date_nice($s['created_at'])) ?></span>
                  </div>
                </div>
              </td>
              <td><?= e($s['user_name']) ?>
                <div class="small muted"><?= e(excerpt($s['user_email'], 26)) ?></div></td>
              <td><span class="small"><?= e(place_line($s) ?: '—') ?></span></td>
              <td class="num"><?= (int) $s['products'] ?></td>
              <td class="num"><strong><?= e(money($s['gross'])) ?></strong></td>
              <td class="num"><?= e(number_format((float) $s['commission_rate'], 1)) ?>%</td>
              <td><?= status_badge($s['status']) ?></td>
              <td>
                <div class="row-actions">
                  <a class="act" title="Open" href="<?= e(url('admin/sellers.php?id=' . (int) $s['id'])) ?>">
                    <i class="fa fa-eye"></i></a>

                  <?php if ($s['status'] === 'pending'): ?>
                    <form method="post">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="approve">
                      <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                      <input type="hidden" name="back" value="status=<?= e($status) ?>">
                      <button class="act act-ok" type="submit" title="Approve"><i class="fa fa-check"></i></button>
                    </form>
                  <?php elseif ($s['status'] === 'approved'): ?>
                    <form method="post" data-confirm="Suspend this shop and hide its listings?">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="suspend">
                      <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                      <input type="hidden" name="back" value="status=<?= e($status) ?>">
                      <button class="act act-bad" type="submit" title="Suspend"><i class="fa fa-ban"></i></button>
                    </form>
                  <?php else: ?>
                    <form method="post">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="reinstate">
                      <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                      <input type="hidden" name="back" value="status=<?= e($status) ?>">
                      <button class="act act-ok" type="submit" title="Reinstate"><i class="fa fa-undo"></i></button>
                    </form>
                  <?php endif; ?>

                  <form method="post"
                        data-confirm="Delete “<?= e($s['shop_name']) ?>” and all of its products? Past orders stay on record, and this cannot be undone.">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                    <input type="hidden" name="back" value="status=<?= e($status) ?>">
                    <button class="act act-bad" type="submit" title="Delete seller">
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
      <i class="fa fa-shopping-bag"></i>
      <h4><?= $status || $search ? 'No shops match that filter' : 'No sellers have registered yet' ?></h4>
      <p><?= $status || $search
            ? 'Try another status or clear the search.'
            : 'Shops appear here as soon as businesses apply through the site.' ?></p>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/dash-footer.php'; ?>
