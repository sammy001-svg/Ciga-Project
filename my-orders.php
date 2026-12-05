<?php
/**
 * A buyer's own orders, with the option to cancel one that has not shipped
 * and to report a problem with one that has been delivered.
 */

require_once __DIR__ . '/includes/auth.php';
require_login();

$me = current_user();

if (is_post()) {
    csrf_check();
    $orderId = (int) input('order_id');
    $order   = one('SELECT * FROM orders WHERE id=? AND user_id=?', [$orderId, $me['id']]);

    if (!$order) {
        flash('We could not find that order.', 'error');

    } elseif (input('action') === 'cancel') {
        if (!in_array($order['status'], ['pending', 'processing'], true)) {
            flash('That order has already been dispatched, so it cannot be cancelled here. '
                . 'Please contact us instead.', 'error');
        } else {
            update('orders', [
                'status'     => 'cancelled',
                'updated_at' => date('Y-m-d H:i:s'),
            ], 'id=?', [$orderId]);
            q("UPDATE order_items SET status='cancelled' WHERE order_id=?", [$orderId]);

            // Put the stock back.
            foreach (all('SELECT product_id, qty FROM order_items WHERE order_id=?', [$orderId]) as $l) {
                if ($l['product_id']) {
                    q('UPDATE products SET stock = stock + ?, sold = GREATEST(sold - ?, 0) WHERE id=?',
                      [$l['qty'], $l['qty'], $l['product_id']]);
                }
            }

            send_mail(MAIL_ADMIN, 'Order cancelled — ' . $order['order_no'],
                '<p>' . e($me['name']) . ' cancelled order <strong>' . e($order['order_no'])
                . '</strong> (' . e(money($order['total'])) . ').</p>');

            flash('Order ' . $order['order_no'] . ' has been cancelled.', 'success');
        }

    } elseif (input('action') === 'report') {
        $note = mb_substr(input('message'), 0, 2000);
        if (mb_strlen($note) < 10) {
            flash('Please describe the problem so we can help.', 'error');
        } else {
            insert('inquiries', [
                'name'       => $me['name'],
                'email'      => $me['email'],
                'phone'      => $me['phone'],
                'subject'    => 'Problem with order ' . $order['order_no'],
                'message'    => $note,
                'source'     => 'contact',
                'status'     => 'new',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            send_mail(MAIL_ADMIN, 'Problem reported — ' . $order['order_no'],
                '<p><strong>' . e($me['name']) . '</strong> reported a problem with order '
                . e($order['order_no']) . ':</p><blockquote style="border-left:3px solid #09a223;'
                . 'padding-left:12px">' . nl2br(e($note)) . '</blockquote>');
            flash('Thank you — our team will look into it and come back to you.', 'success');
        }
    }
    redirect('my-orders.php');
}

$orders = all('SELECT * FROM orders WHERE user_id=? ORDER BY id DESC', [$me['id']]);

$lines = [];
if ($orders) {
    $ids = implode(',', array_map('intval', array_column($orders, 'id')));
    foreach (all("SELECT oi.*, p.slug,
                         (SELECT file FROM product_images WHERE product_id=p.id ORDER BY sort,id LIMIT 1) AS image
                    FROM order_items oi
                    LEFT JOIN products p ON p.id = oi.product_id
                   WHERE oi.order_id IN ($ids)") as $l) {
        $lines[$l['order_id']][] = $l;
    }
}

$pageTitle = 'My orders — ' . SITE_SHORT;
$noIndex  = true;   // a personal page: keep it out of search results
$barTitle  = 'My orders';
$crumbs    = ['My orders' => null];

require __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="wrap">
    <?= flash_render() ?>

    <?php if (!$orders): ?>
      <div class="empty">
        <i class="fa fa-file-text-o"></i>
        <h3>You have not placed an order yet</h3>
        <p>Once you order from a seller, it will appear here with its delivery status.</p>
        <a class="btn" href="<?= e(url('marketplace.php')) ?>">Browse the marketplace</a>
      </div>
    <?php else: ?>

      <?php foreach ($orders as $o): ?>
        <article class="card mb-3">
          <div class="card-pad" style="border-bottom:1px solid var(--line)">
            <div class="flex between items-center wrap-flex" style="gap:14px">
              <div>
                <h4 style="margin-bottom:.2rem"><?= e($o['order_no']) ?></h4>
                <p class="small muted" style="margin:0">
                  Placed <?= e(datetime_nice($o['created_at'])) ?>
                  &nbsp;·&nbsp; <?= count($lines[$o['id']] ?? []) ?>
                  <?= count($lines[$o['id']] ?? []) === 1 ? 'item' : 'items' ?>
                  &nbsp;·&nbsp; <?= e(ucwords(str_replace('_', ' ', $o['payment_method']))) ?>
                </p>
              </div>
              <div class="flex gap-2 items-center wrap-flex">
                <?= status_badge($o['payment_status']) ?>
                <?= status_badge($o['status']) ?>
                <strong style="color:var(--green);font-family:var(--head);font-size:1.15rem">
                  <?= e(money($o['total'])) ?>
                </strong>
              </div>
            </div>
          </div>

          <div class="card-pad" style="padding-bottom:0">
            <?= order_track($o['status']) ?>
          </div>

          <div class="table-wrap">
            <table class="table table-mini">
              <tbody>
                <?php foreach ($lines[$o['id']] ?? [] as $l): ?>
                  <tr>
                    <td>
                      <div class="cell-product">
                        <img class="thumb" src="<?= e(thumb_url($l['image'])) ?>" alt="">
                        <div>
                          <strong>
                            <?php if ($l['slug']): ?>
                              <a href="<?= e(url('product.php?slug=' . urlencode($l['slug']))) ?>"
                                 style="color:var(--ink)"><?= e($l['name']) ?></a>
                            <?php else: ?>
                              <?= e($l['name']) ?>
                            <?php endif; ?>
                          </strong>
                          <span><?= e(money($l['price'])) ?> &times; <?= (int) $l['qty'] ?></span>
                        </div>
                      </div>
                    </td>
                    <td><?= status_badge($l['status']) ?></td>
                    <td>
                      <?php if ($l['tracking']): ?>
                        <span class="small muted">Tracking: <?= e($l['tracking']) ?></span>
                      <?php endif; ?>
                    </td>
                    <td class="num"><strong><?= e(money($l['subtotal'])) ?></strong></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>

          <div class="card-pad" style="background:var(--bg-soft);display:flex;gap:10px;
                                        flex-wrap:wrap;align-items:center">
            <a class="btn btn-sm btn-outline"
               href="<?= e(url('order-success.php?id=' . (int) $o['id'])) ?>">
              <i class="fa fa-eye"></i> Full details
            </a>

            <?php if (in_array($o['status'], ['pending', 'processing'], true)): ?>
              <form method="post" data-confirm="Cancel order <?= e($o['order_no']) ?>?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="cancel">
                <input type="hidden" name="order_id" value="<?= (int) $o['id'] ?>">
                <button class="btn btn-sm btn-outline" type="submit">
                  <i class="fa fa-times"></i> Cancel this order
                </button>
              </form>
            <?php endif; ?>

            <?php if ($o['status'] === 'delivered'): ?>
              <details style="flex:1;min-width:260px">
                <summary style="cursor:pointer;font-size:.86rem;color:var(--green);
                                font-family:var(--head);font-weight:600">
                  Report a problem with this order
                </summary>
                <form method="post" class="mt-2">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="report">
                  <input type="hidden" name="order_id" value="<?= (int) $o['id'] ?>">
                  <textarea name="message" required style="min-height:80px"
                            placeholder="What went wrong? Please include as much detail as you can."></textarea>
                  <button class="btn btn-sm mt-1" type="submit">Send to our team</button>
                </form>
              </details>
            <?php endif; ?>

            <span class="small muted" style="margin-left:auto">
              Deliver to: <?= e(trim($o['address'] . ', ' . $o['city'], ', ')) ?>
            </span>
          </div>
        </article>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
