<?php
/**
 * Reviews: approve, reject or delete what buyers have written.
 */

require __DIR__ . '/_nav.php';

if (is_post()) {
    csrf_check();

    $id = (int) input('id');
    $r  = $id ? one('SELECT r.*, p.name AS product_name FROM reviews r
                       JOIN products p ON p.id=r.product_id WHERE r.id=?', [$id]) : null;

    if (!$r) {
        flash('We could not find that review.', 'error');

    } else {
        switch (input('action')) {
            case 'approve':
                update('reviews', ['status' => 'approved'], 'id=?', [$id]);
                flash('That review is now visible on the product page.', 'success');
                break;

            case 'reject':
                update('reviews', ['status' => 'rejected'], 'id=?', [$id]);
                flash('That review has been rejected and stays hidden.', 'success');
                break;

            case 'delete':
                q('DELETE FROM reviews WHERE id=?', [$id]);
                flash('That review has been deleted.', 'success');
                break;
        }
    }

    redirect('admin/reviews.php' . (input('status') ? '?status=' . urlencode(input('status')) : ''));
}

$status = input('status');
$page   = max(1, (int) input('page', 1));
$per    = 25;

$where  = ['1=1'];
$params = [];

if (in_array($status, ['pending', 'approved', 'rejected'], true)) {
    $where[]  = 'r.status = ?';
    $params[] = $status;
}

$base = ' FROM reviews r
          JOIN products p ON p.id = r.product_id
          LEFT JOIN users u   ON u.id = r.user_id
          LEFT JOIN sellers s ON s.id = p.seller_id
         WHERE ' . implode(' AND ', $where);

$total = (int) val('SELECT COUNT(*)' . $base, $params, 0);
[$limit, $offset, $pages, $page] = paginate($total, $per, $page);

$rows = all(
    'SELECT r.*, p.name AS product_name, p.slug AS product_slug,
            u.name AS user_name, u.email AS user_email, s.shop_name'
    . $base . " ORDER BY FIELD(r.status,'pending','approved','rejected'), r.id DESC"
    . ' LIMIT ' . $limit . ' OFFSET ' . $offset,
    $params
);

$counts = [];
foreach (all('SELECT status, COUNT(*) n FROM reviews GROUP BY status') as $c) {
    $counts[$c['status']] = (int) $c['n'];
}
$counts['all'] = array_sum($counts);

$dashTitle = 'Reviews';
$dashSub   = $total . ' ' . ($total === 1 ? 'review' : 'reviews');

require __DIR__ . '/../includes/dash-header.php';
?>

<div class="dash-tabs">
  <?php foreach ([
      ''         => 'All',
      'pending'  => 'Awaiting a decision',
      'approved' => 'Published',
      'rejected' => 'Rejected',
  ] as $key => $label):
      $n = $key === '' ? ($counts['all'] ?? 0) : ($counts[$key] ?? 0);
  ?>
    <a class="<?= $status === $key ? 'active' : '' ?>"
       href="<?= e(url('admin/reviews.php' . ($key ? '?status=' . $key : ''))) ?>">
      <?= e($label) ?> <span class="n">(<?= $n ?>)</span>
    </a>
  <?php endforeach; ?>
</div>

<div class="dash-card">
  <div class="dash-card-head">
    <h3>What buyers have written<small>Only approved reviews appear on the site</small></h3>
  </div>

  <?php if ($rows): ?>
    <div class="dash-card-body">
      <?php foreach ($rows as $r): ?>
        <div class="review" style="align-items:flex-start">
          <span class="avatar">
            <?= e(strtoupper(mb_substr($r['user_name'] ?: $r['author'] ?: 'A', 0, 1))) ?>
          </span>

          <div style="flex:1;min-width:0">
            <div class="review-head">
              <strong><?= e($r['user_name'] ?: $r['author'] ?: 'Guest') ?></strong>
              <?= stars((float) $r['rating']) ?>
              <?= status_badge($r['status']) ?>
              <time><?= e(datetime_nice($r['created_at'])) ?></time>
            </div>

            <p class="small muted" style="margin:0 0 .5rem">
              on
              <a href="<?= e(url('product.php?slug=' . urlencode($r['product_slug']))) ?>"
                 target="_blank" rel="noopener"><?= e($r['product_name']) ?></a>
              <?php if ($r['shop_name']): ?>
                · sold by <?= e($r['shop_name']) ?>
              <?php endif; ?>
              <?php if ($r['user_email']): ?>
                · <?= e($r['user_email']) ?>
              <?php endif; ?>
            </p>

            <p style="margin:0 0 .7rem;font-size:.93rem;background:var(--bg-soft);
                      padding:12px 14px;border-radius:var(--radius-sm)">
              <?= nl2br(e($r['comment'])) ?>
            </p>

            <div class="row-actions">
              <?php if ($r['status'] !== 'approved'): ?>
                <form method="post">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="approve">
                  <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                  <input type="hidden" name="status" value="<?= e($status) ?>">
                  <button class="btn btn-sm" type="submit">
                    <i class="fa fa-check"></i> Publish
                  </button>
                </form>
              <?php endif; ?>

              <?php if ($r['status'] !== 'rejected'): ?>
                <form method="post">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="reject">
                  <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                  <input type="hidden" name="status" value="<?= e($status) ?>">
                  <button class="btn btn-sm btn-outline" type="submit">
                    <i class="fa fa-ban"></i> Reject
                  </button>
                </form>
              <?php endif; ?>

              <form method="post" data-confirm="Delete this review for good?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                <input type="hidden" name="status" value="<?= e($status) ?>">
                <button class="act act-bad" type="submit" title="Delete">
                  <i class="fa fa-trash-o"></i>
                </button>
              </form>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <?php if ($pages > 1): ?>
      <div class="dash-card-foot"><?= pagination_links($pages, $page) ?></div>
    <?php endif; ?>

  <?php else: ?>
    <div class="dash-empty">
      <i class="fa fa-star-o"></i>
      <h4>No reviews<?= $status ? ' with that status' : ' yet' ?></h4>
      <p>Buyers can review a product from its page. Reviews wait here for your decision before
         they are published.</p>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/dash-footer.php'; ?>
