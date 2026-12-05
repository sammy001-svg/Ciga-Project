<?php
/**
 * Reviews left on this seller's products.
 */

require __DIR__ . '/_nav.php';

$page = max(1, (int) input('page', 1));
$per  = 20;

$base = " FROM reviews r
          JOIN products p ON p.id = r.product_id
          LEFT JOIN users u ON u.id = r.user_id
         WHERE p.seller_id = ? AND r.status = 'approved'";

$total = (int) val('SELECT COUNT(*)' . $base, [$sellerId], 0);
[$limit, $offset, $pages, $page] = paginate($total, $per, $page);

$reviews = all(
    'SELECT r.*, p.name AS product_name, p.slug AS product_slug, u.name AS user_name'
    . $base . ' ORDER BY r.id DESC LIMIT ' . $limit . ' OFFSET ' . $offset,
    [$sellerId]
);

$avg = (float) val('SELECT COALESCE(ROUND(AVG(r.rating),2),0)' . $base, [$sellerId], 0);

/* Rating spread, 5 down to 1. */
$spread = array_fill(1, 5, 0);
foreach (all('SELECT r.rating, COUNT(*) n' . $base . ' GROUP BY r.rating', [$sellerId]) as $s) {
    $spread[(int) $s['rating']] = (int) $s['n'];
}

$dashTitle = 'Reviews';
$dashSub   = $total . ' published ' . ($total === 1 ? 'review' : 'reviews');

require __DIR__ . '/../includes/dash-header.php';
?>

<div class="dash-grid dash-grid-wide">
  <div>
    <div class="dash-card">
      <div class="dash-card-head">
        <h3>What buyers say<small>Only reviews our team has approved appear here and on the site</small></h3>
      </div>

      <?php if ($reviews): ?>
        <div class="dash-card-body">
          <?php foreach ($reviews as $r): ?>
            <div class="review">
              <span class="avatar">
                <?= e(strtoupper(mb_substr($r['user_name'] ?: $r['author'] ?: 'A', 0, 1))) ?>
              </span>
              <div style="flex:1">
                <div class="review-head">
                  <strong><?= e($r['user_name'] ?: $r['author'] ?: 'Verified buyer') ?></strong>
                  <?= stars((float) $r['rating']) ?>
                  <time><?= e(date_nice($r['created_at'])) ?></time>
                </div>
                <p class="small muted" style="margin:0 0 .4rem">
                  on <a href="<?= e(url('product.php?slug=' . urlencode($r['product_slug']))) ?>"
                        target="_blank" rel="noopener"><?= e($r['product_name']) ?></a>
                </p>
                <p style="margin:0;font-size:.93rem"><?= nl2br(e($r['comment'])) ?></p>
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
          <h4>No reviews yet</h4>
          <p>Buyers can review a product after they have bought it. Reviews build trust faster
             than anything else on the marketplace, so it is worth asking for one.</p>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div>
    <div class="dash-card">
      <div class="dash-card-head"><h3>Your rating</h3></div>
      <div class="dash-card-body">
        <div class="text-center mb-3">
          <div style="font-family:var(--head);font-size:3rem;font-weight:700;color:var(--ink);
                      line-height:1">
            <?= $avg ? number_format($avg, 1) : '—' ?>
          </div>
          <?= stars($avg) ?>
          <p class="small muted mt-1" style="margin-bottom:0">
            from <?= number_format($total) ?> <?= $total === 1 ? 'review' : 'reviews' ?>
          </p>
        </div>

        <?php for ($star = 5; $star >= 1; $star--):
            $n   = $spread[$star];
            $pct = $total > 0 ? round($n / $total * 100) : 0;
        ?>
          <div class="flex items-center gap-2 mb-1" style="gap:10px">
            <span class="small nowrap" style="width:42px"><?= $star ?> <i class="fa fa-star"
                  style="color:var(--gold);font-size:.75rem"></i></span>
            <span class="meter gold" style="flex:1"><span style="width:<?= $pct ?>%"></span></span>
            <span class="small muted" style="width:28px;text-align:right"><?= $n ?></span>
          </div>
        <?php endfor; ?>
      </div>
    </div>

    <div class="dash-card">
      <div class="dash-card-head"><h3>Getting good reviews</h3></div>
      <div class="dash-card-body">
        <ul class="timeline">
          <?php foreach ([
              ['fa-check',     'Describe goods exactly as they are — no surprises on delivery.'],
              ['fa-truck',     'Deliver inside the window you quoted.'],
              ['fa-phone',     'Pick up when a buyer calls.'],
              ['fa-comment-o', 'Ask the buyer for a review once they are happy.'],
          ] as [$icon, $tip]): ?>
            <li><i class="fa <?= e($icon) ?>"></i>
              <span style="flex:1;font-size:.86rem"><?= e($tip) ?></span></li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../includes/dash-footer.php'; ?>
