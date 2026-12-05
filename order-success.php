<?php
/**
 * Order confirmation. Shows the order number, the lines and — where the buyer
 * chose a transfer — the payment details they need in order to pay.
 */

require_once __DIR__ . '/includes/cart.php';

$id = (int) input('id');

// A buyer may see their own order; a guest may see the one they just placed.
$order = $id ? one('SELECT * FROM orders WHERE id=?', [$id]) : null;

$mayView = $order && (
       (user_id() && (int) $order['user_id'] === user_id())
    || is_admin()
    || (int) ($_SESSION['last_order'] ?? 0) === (int) $order['id']
);

if (!$mayView) {
    http_response_code(404);
    flash('We could not find that order.', 'error');
    redirect('index.php');
}

$lines = all('SELECT oi.*, p.slug FROM order_items oi
               LEFT JOIN products p ON p.id = oi.product_id
              WHERE oi.order_id=?', [$order['id']]);

$pageTitle  = 'Order ' . $order['order_no'] . ' — ' . SITE_SHORT;
$noIndex  = true;   // a personal page: keep it out of search results
$barTitle   = 'Order confirmed';
$crumbs     = ['Marketplace' => 'marketplace.php', 'Order confirmed' => null];
$barImage   = 'mining.jpg';

require __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="wrap">
    <?php checkout_steps('done'); ?>

    <div class="confirm">
      <div class="confirm-icon"><i class="fa fa-check"></i></div>
      <h2>Thank you, <?= e(explode(' ', $order['buyer_name'])[0]) ?> — your order is in.</h2>
      <p>We have sent a confirmation to <strong><?= e($order['buyer_email']) ?></strong>.
         The seller will be in touch to arrange delivery.</p>

      <div class="order-no">
        Order number: <?= e($order['order_no']) ?>
      </div>
    </div>

    <div class="cart-layout grid mt-3" style="margin-top:40px">
      <div>
        <div class="card">
          <div class="card-pad" style="padding-bottom:0">
            <h4>What you ordered</h4>
          </div>
          <div class="table-wrap">
            <table class="table">
              <thead>
                <tr><th>Product</th><th class="num">Price</th><th class="num">Qty</th><th class="num">Subtotal</th></tr>
              </thead>
              <tbody>
                <?php foreach ($lines as $l): ?>
                  <tr>
                    <td>
                      <?php if ($l['slug']): ?>
                        <a href="<?= e(url('product.php?slug=' . urlencode($l['slug']))) ?>"
                           style="color:var(--ink);font-weight:600"><?= e($l['name']) ?></a>
                      <?php else: ?>
                        <strong><?= e($l['name']) ?></strong>
                      <?php endif; ?>
                    </td>
                    <td class="num"><?= e(money($l['price'])) ?></td>
                    <td class="num"><?= (int) $l['qty'] ?></td>
                    <td class="num"><strong><?= e(money($l['subtotal'])) ?></strong></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>

        <!-- payment instructions -->
        <?php if ($order['payment_method'] === 'bank_transfer' && setting('bank_details')): ?>
          <div class="card card-pad mt-3">
            <h4><i class="fa fa-university"></i> Bank transfer details</h4>
            <p class="small muted">Please quote your order number
               <strong><?= e($order['order_no']) ?></strong> as the payment reference.</p>
            <pre style="background:var(--bg-soft);padding:16px;border-radius:var(--radius-sm);
                        font-family:var(--text);font-size:.9rem;white-space:pre-wrap;margin:0"><?=
              e(setting('bank_details')) ?></pre>
          </div>
        <?php elseif ($order['payment_method'] === 'mobile_money' && setting('mobile_money_details')): ?>
          <div class="card card-pad mt-3">
            <h4><i class="fa fa-mobile"></i> Mobile money details</h4>
            <p class="small muted">Please quote your order number
               <strong><?= e($order['order_no']) ?></strong> in the payment reference.</p>
            <pre style="background:var(--bg-soft);padding:16px;border-radius:var(--radius-sm);
                        font-family:var(--text);font-size:.9rem;white-space:pre-wrap;margin:0"><?=
              e(setting('mobile_money_details')) ?></pre>
          </div>
        <?php else: ?>
          <div class="alert alert-info mt-3">
            <i class="fa fa-money"></i>
            <span>You chose <strong>cash on delivery</strong>. Please have
                  <?= e(money($order['total'])) ?> ready when your order arrives.</span>
          </div>
        <?php endif; ?>

        <div class="flex gap-2 wrap-flex mt-3">
          <a class="btn" href="<?= e(url('marketplace.php')) ?>">
            <i class="fa fa-th-large"></i> Continue shopping
          </a>
          <?php if (logged_in()): ?>
            <a class="btn btn-outline" href="<?= e(url('my-orders.php')) ?>">
              <i class="fa fa-file-text-o"></i> Track my orders
            </a>
          <?php else: ?>
            <a class="btn btn-outline" href="<?= e(url('register.php')) ?>">
              Create an account to track orders
            </a>
          <?php endif; ?>
          <button class="btn btn-sm btn-outline" type="button" onclick="window.print()">
            <i class="fa fa-print"></i> Print
          </button>
        </div>
      </div>

      <aside>
        <div class="summary">
          <h4>Summary</h4>
          <div class="summary-row"><span>Subtotal</span><span><?= e(money($order['subtotal'])) ?></span></div>
          <div class="summary-row"><span>Delivery</span>
            <span><?= (float) $order['shipping'] > 0 ? e(money($order['shipping'])) : 'With seller' ?></span></div>
          <div class="summary-row"><span>Payment</span>
            <span><?= e(ucwords(str_replace('_', ' ', $order['payment_method']))) ?></span></div>
          <div class="summary-row"><span>Payment status</span>
            <span><?= status_badge($order['payment_status']) ?></span></div>
          <div class="summary-row"><span>Order status</span>
            <span><?= status_badge($order['status']) ?></span></div>
          <div class="summary-total"><span>Total</span><strong><?= e(money($order['total'])) ?></strong></div>

          <hr style="margin:1.4rem 0">

          <h4 style="border:0;padding:0;margin-bottom:.7rem;font-size:.95rem">Delivering to</h4>
          <p class="small" style="margin:0">
            <strong><?= e($order['buyer_name']) ?></strong><br>
            <?= e($order['address']) ?><br>
            <?= e(trim($order['city'] . ', ' . $order['country'], ', ')) ?><br>
            <?= e($order['buyer_phone']) ?>
          </p>

          <p class="small muted mt-3" style="margin-bottom:0">
            Questions about this order? Call <?= e(setting('phone', '')) ?> or email
            <a href="mailto:<?= e(setting('email', '')) ?>"><?= e(setting('email', '')) ?></a>,
            quoting <?= e($order['order_no']) ?>.
          </p>
        </div>
      </aside>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
