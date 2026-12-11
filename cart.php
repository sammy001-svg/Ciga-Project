<?php
/**
 * Shopping cart: review the lines, change quantities, move on to checkout.
 */

require_once __DIR__ . '/includes/cart.php';

if (is_post()) {
    csrf_check();

    switch (input('action')) {
        case 'update':
            cart_set_qty((int) input('cart_id'), (int) input('qty', 1));
            flash('Your cart has been updated.', 'success');
            break;

        case 'remove':
            cart_remove((int) input('cart_id'));
            flash('That item has been removed from your cart.', 'success');
            break;

        case 'clear':
            cart_clear();
            flash('Your cart is now empty.', 'success');
            break;
    }
    redirect('cart.php');
}

$items  = cart_items();
$totals = cart_totals($items);

$pageTitle = 'Your cart — ' . SITE_SHORT . ' Marketplace';
$noIndex  = true;   // a personal page: keep it out of search results
$barTitle  = 'Your cart';
$crumbs    = ['Marketplace' => 'marketplace.php', 'Cart' => null];
$barImage  = 'mining.jpg';

require __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="wrap">
    <?php checkout_steps('cart'); ?>
    <?= flash_render() ?>

    <?php if (!$items): ?>
      <div class="empty">
        <i class="fa fa-shopping-cart"></i>
        <h3>Your cart is empty</h3>
        <p>Browse the marketplace and add the products you need. Your cart is kept even if you
           leave and come back.</p>
        <a class="btn" href="<?= e(url('marketplace.php')) ?>">
          <i class="fa fa-th-large"></i> Browse the marketplace
        </a>
      </div>
    <?php else: ?>

      <div class="cart-layout grid">

        <!-- ----------------------------------------------- cart lines -->
        <div>
          <div class="card">
            <div class="table-wrap">
              <table class="table">
                <thead>
                  <tr>
                    <th>Product</th>
                    <th class="num">Price</th>
                    <th style="width:150px">Quantity</th>
                    <th class="num">Subtotal</th>
                    <th></th>
                  </tr>
                </thead>
                <tbody>
                <?php foreach ($items as $it):
                    $withdrawn = $it['status'] !== 'approved';
                    $unit      = effective_price($it);
                    $line      = $unit * (int) $it['qty'];
                    $overStock = (int) $it['stock'] > 0 && (int) $it['qty'] > (int) $it['stock'];
                ?>
                  <tr<?= $withdrawn ? ' style="opacity:.55"' : '' ?>>
                    <td>
                      <div class="cell-product">
                        <img class="thumb" src="<?= e(thumb_url($it['image'])) ?>"
                             alt="<?= e($it['name']) ?>">
                        <div>
                          <strong>
                            <a href="<?= e(url('product.php?slug=' . urlencode($it['slug']))) ?>"
                               style="color:var(--ink)"><?= e($it['name']) ?></a>
                          </strong>
                          <span>
                            <?php if ($it['shop_name']): ?>
                              <i class="fa fa-shopping-bag"></i> <?= e($it['shop_name']) ?>
                            <?php else: ?>
                              <i class="fa fa-shield"></i> <?= e(SITE_SHORT) ?> (CIGA Product)
                            <?php endif; ?>
                          </span>
                          <?php if ($withdrawn): ?>
                            <span class="badge badge-bad mt-1">No longer available</span>
                          <?php elseif ($overStock): ?>
                            <span class="badge badge-warn mt-1">
                              Only <?= (int) $it['stock'] ?> in stock</span>
                          <?php endif; ?>
                        </div>
                      </div>
                    </td>

                    <td class="num">
                      <?= e(money($unit)) ?>
                      <div class="small muted">per <?= e($it['unit'] ?: 'piece') ?></div>
                    </td>

                    <td>
                      <form method="post" class="cart-qty">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="cart_id" value="<?= (int) $it['cart_id'] ?>">
                        <div class="qty">
                          <button type="button" data-step="down" aria-label="Fewer">&minus;</button>
                          <label class="sr-only" for="q<?= (int) $it['cart_id'] ?>">Quantity</label>
                          <input id="q<?= (int) $it['cart_id'] ?>" name="qty" type="number"
                                 value="<?= (int) $it['qty'] ?>" min="1"
                                 max="<?= (int) $it['stock'] ?>">
                          <button type="button" data-step="up" aria-label="More">+</button>
                        </div>
                        <noscript><button class="btn btn-sm mt-1" type="submit">Update</button></noscript>
                      </form>
                    </td>

                    <td class="num"><strong style="color:var(--green)"><?= e(money($line)) ?></strong></td>

                    <td>
                      <form method="post" data-confirm="Remove this item from your cart?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="remove">
                        <input type="hidden" name="cart_id" value="<?= (int) $it['cart_id'] ?>">
                        <button class="icon-btn" type="submit" aria-label="Remove"
                                style="width:34px;height:34px;font-size:.85rem">
                          <i class="fa fa-trash-o"></i>
                        </button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>

          <div class="flex between wrap-flex gap-2 mt-3">
            <a class="btn btn-outline" href="<?= e(url('marketplace.php')) ?>">
              <i class="fa fa-arrow-left"></i> Continue shopping
            </a>
            <form method="post" data-confirm="Empty your whole cart?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="clear">
              <button class="btn btn-sm btn-outline" type="submit">
                <i class="fa fa-times"></i> Empty the cart
              </button>
            </form>
          </div>
        </div>

        <!-- -------------------------------------------------- summary -->
        <aside>
          <div class="summary">
            <h4>Order summary</h4>

            <div class="summary-row">
              <span><?= (int) $totals['count'] ?>
                <?= $totals['count'] === 1 ? 'item' : 'items' ?></span>
              <span><?= e(money($totals['subtotal'])) ?></span>
            </div>

            <div class="summary-row">
              <span>Delivery</span>
              <span>
                <?= $totals['shipping'] > 0 ? e(money($totals['shipping'])) : 'Arranged with seller' ?>
              </span>
            </div>

            <?php if ((float) setting('shipping_free_over', '0') > 0
                      && $totals['subtotal'] < (float) setting('shipping_free_over')): ?>
              <p class="small muted">
                Spend <?= e(money((float) setting('shipping_free_over') - $totals['subtotal'])) ?>
                more for free delivery.
              </p>
            <?php endif; ?>

            <div class="summary-total">
              <span>Total</span>
              <strong><?= e(money($totals['total'])) ?></strong>
            </div>

            <a class="btn btn-lg btn-block mt-3" href="<?= e(url('checkout.php')) ?>">
              Proceed to checkout <i class="fa fa-arrow-right"></i>
            </a>

            <p class="small muted mt-2" style="text-align:center">
              <i class="fa fa-lock"></i> You can pay on delivery, by bank transfer or mobile money.
            </p>
          </div>
        </aside>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
