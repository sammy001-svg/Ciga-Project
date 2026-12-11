<?php
/**
 * Shopping cart. Rows live in `cart_items`, keyed by user_id for signed-in
 * shoppers and by a random session key for guests, so a cart survives a
 * sign-in without being lost.
 */

require_once __DIR__ . '/auth.php';

/** Key for the current visitor's cart. */
function cart_owner(): array
{
    if ($id = user_id()) {
        return ['user_id=?', [$id]];
    }
    if (empty($_SESSION['cart_key'])) {
        $_SESSION['cart_key'] = bin2hex(random_bytes(16));
    }
    return ['session_key=?', [$_SESSION['cart_key']]];
}

/** Rows in the cart, joined to live product data. */
function cart_items(): array
{
    [$where, $params] = cart_owner();
    // A line whose shop has lapsed reads as unavailable, which the cart and
    // checkout pages already know how to show.
    $live = seller_live_sql('s');

    return all(
        "SELECT ci.id AS cart_id, ci.qty,
                p.id, p.name, p.slug, p.price, p.sale_price, p.stock, p.unit,
                CASE WHEN p.status='approved' AND (s.id IS NULL OR $live)
                     THEN p.status ELSE 'unavailable' END AS status,
                p.seller_id,
                s.shop_name, s.slug AS shop_slug,
                (SELECT file FROM product_images WHERE product_id=p.id ORDER BY sort,id LIMIT 1) AS image
           FROM cart_items ci
           JOIN products p ON p.id = ci.product_id
           LEFT JOIN sellers s ON s.id = p.seller_id
          WHERE ci.$where
          ORDER BY ci.id",
        $params
    );
}

/** Price actually charged for a product row. */
function effective_price(array $p): float
{
    $sale = (float) ($p['sale_price'] ?? 0);
    return $sale > 0 && $sale < (float) $p['price'] ? $sale : (float) $p['price'];
}

/** Totals for the current cart: subtotal, shipping, total, count. */
function cart_totals(?array $items = null): array
{
    $items    = $items ?? cart_items();
    $subtotal = 0.0;
    $count    = 0;

    foreach ($items as $it) {
        if ($it['status'] !== 'approved') {
            continue;                                  // withdrawn while in the cart
        }
        $subtotal += effective_price($it) * (int) $it['qty'];
        $count    += (int) $it['qty'];
    }

    $flat = (float) setting('shipping_flat', '0');
    $free = (float) setting('shipping_free_over', '0');
    $ship = ($flat > 0 && $count > 0 && !($free > 0 && $subtotal >= $free)) ? $flat : 0.0;

    return [
        'subtotal' => $subtotal,
        'shipping' => $ship,
        'total'    => $subtotal + $ship,
        'count'    => $count,
    ];
}

/** Number of units in the cart — used by the header badge. */
function cart_count(): int
{
    [$where, $params] = cart_owner();
    return (int) val("SELECT COALESCE(SUM(qty),0) FROM cart_items WHERE $where", $params, 0);
}

/**
 * Add a product. Returns an error message, or null on success.
 */
function cart_add(int $productId, int $qty = 1): ?string
{
    $p = one("SELECT id, stock, min_order, status FROM products WHERE id=?", [$productId]);
    if (!$p || $p['status'] !== 'approved') {
        return 'That product is no longer available.';
    }

    $qty = max(1, $qty);
    $min = max(1, (int) $p['min_order']);
    if ($qty < $min) {
        $qty = $min;
    }

    [$where, $params] = cart_owner();
    $existing = one("SELECT id, qty FROM cart_items WHERE $where AND product_id=?",
                    array_merge($params, [$productId]));

    $wanted = $qty + (int) ($existing['qty'] ?? 0);
    if ((int) $p['stock'] > 0 && $wanted > (int) $p['stock']) {
        $wanted = (int) $p['stock'];
        if ($wanted <= (int) ($existing['qty'] ?? 0)) {
            return 'There is no more stock available for that product.';
        }
    }

    if ($existing) {
        update('cart_items', ['qty' => $wanted], 'id=?', [$existing['id']]);
    } else {
        insert('cart_items', [
            'user_id'     => user_id(),
            'session_key' => user_id() ? null : ($_SESSION['cart_key'] ?? null),
            'product_id'  => $productId,
            'qty'         => $wanted,
            'created_at'  => date('Y-m-d H:i:s'),
        ]);
    }
    return null;
}

/** Set the quantity of a cart row (0 removes it). */
function cart_set_qty(int $cartId, int $qty): void
{
    [$where, $params] = cart_owner();
    $row = one("SELECT ci.id, p.stock FROM cart_items ci JOIN products p ON p.id=ci.product_id
                 WHERE ci.$where AND ci.id=?", array_merge($params, [$cartId]));
    if (!$row) {
        return;
    }
    if ($qty < 1) {
        cart_remove($cartId);
        return;
    }
    if ((int) $row['stock'] > 0) {
        $qty = min($qty, (int) $row['stock']);
    }
    update('cart_items', ['qty' => $qty], 'id=?', [$cartId]);
}

function cart_remove(int $cartId): void
{
    [$where, $params] = cart_owner();
    q("DELETE FROM cart_items WHERE $where AND id=?", array_merge($params, [$cartId]));
}

function cart_clear(): void
{
    [$where, $params] = cart_owner();
    q("DELETE FROM cart_items WHERE $where", $params);
}

/* ------------------------------------------------------------------ orders */

/**
 * Turn the cart into an order. Returns [orderId, null] or [null, error].
 * Runs in a transaction and decrements stock.
 */
function place_order(array $buyer): array
{
    $items = cart_items();
    $live  = array_values(array_filter($items, fn($i) => $i['status'] === 'approved'));

    if (!$live) {
        return [null, 'Your cart is empty.'];
    }

    $totals = cart_totals($live);
    $pdo    = db();

    try {
        $pdo->beginTransaction();

        // Re-check stock inside the transaction.
        foreach ($live as $it) {
            $stock = (int) val('SELECT stock FROM products WHERE id=? FOR UPDATE', [$it['id']], 0);
            if ($stock > 0 && (int) $it['qty'] > $stock) {
                $pdo->rollBack();
                return [null, 'Only ' . $stock . ' of "' . $it['name'] . '" remain. Please adjust your cart.'];
            }
        }

        $orderId = insert('orders', [
            'order_no'       => order_number(),
            'user_id'        => user_id(),
            'buyer_name'     => $buyer['name'],
            'buyer_email'    => $buyer['email'],
            'buyer_phone'    => $buyer['phone'],
            'address'        => $buyer['address'],
            'city'           => $buyer['city'],
            'country_code'   => $buyer['country_code'] ?? null,
            'country'        => $buyer['country']      ?? null,
            'region_code'    => $buyer['region_code']  ?? null,
            'region'         => $buyer['region']       ?? null,
            'notes'          => $buyer['notes'] ?? '',
            'subtotal'       => $totals['subtotal'],
            'shipping'       => $totals['shipping'],
            'total'          => $totals['total'],
            'payment_method' => $buyer['payment_method'],
            'payment_status' => 'unpaid',
            'status'         => 'pending',
            'created_at'     => date('Y-m-d H:i:s'),
        ]);

        $rate = (float) setting('commission_rate', (string) DEFAULT_COMMISSION);

        foreach ($live as $it) {
            $price = effective_price($it);
            $qty   = (int) $it['qty'];
            $sub   = $price * $qty;

            insert('order_items', [
                'order_id'   => $orderId,
                'product_id' => $it['id'],
                'seller_id'  => $it['seller_id'],
                'name'       => $it['name'],
                'price'      => $price,
                'qty'        => $qty,
                'subtotal'   => $sub,
                'commission' => !empty($it['seller_id']) ? round($sub * $rate / 100, 2) : 0.00,
                'status'     => 'pending',
            ]);

            q('UPDATE products SET stock = GREATEST(stock - ?, 0), sold = sold + ?
                WHERE id=? AND stock > 0', [$qty, $qty, $it['id']]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('place_order: ' . $e->getMessage());
        return [null, 'We could not complete the order. Please try again.'];
    }

    cart_clear();
    notify_order($orderId);
    return [$orderId, null];
}

/** Email the buyer, each seller and the admin about a new order. */
function notify_order(int $orderId): void
{
    $order = one('SELECT * FROM orders WHERE id=?', [$orderId]);
    if (!$order) {
        return;
    }
    $items = all('SELECT * FROM order_items WHERE order_id=?', [$orderId]);

    $rows = '';
    foreach ($items as $i) {
        $rows .= '<tr><td style="padding:6px 0">' . e($i['name']) . ' &times; ' . (int) $i['qty']
               . '</td><td style="padding:6px 0;text-align:right">' . money($i['subtotal']) . '</td></tr>';
    }
    $table = '<table style="width:100%;border-collapse:collapse">' . $rows
           . '<tr><td style="padding-top:10px;border-top:1px solid #ddd"><strong>Total</strong></td>'
           . '<td style="padding-top:10px;border-top:1px solid #ddd;text-align:right"><strong>'
           . money($order['total']) . '</strong></td></tr></table>';

    send_mail(
        $order['buyer_email'],
        'Order ' . $order['order_no'] . ' received',
        '<p>Hello ' . e($order['buyer_name']) . ',</p>'
        . '<p>Thank you for your order. We have passed it to the seller and will be in touch '
        . 'as soon as it is on its way.</p><p><strong>Order ' . e($order['order_no'])
        . '</strong></p>' . $table
        . '<p>Payment method: ' . e(ucwords(str_replace('_', ' ', $order['payment_method']))) . '</p>'
    );

    send_mail(
        MAIL_ADMIN,
        'New order ' . $order['order_no'] . ' (' . money($order['total']) . ')',
        '<p>A new order has been placed by ' . e($order['buyer_name']) . ' ('
        . e($order['buyer_email']) . ', ' . e($order['buyer_phone']) . ').</p>' . $table
        . '<p>Deliver to: ' . e(trim($order['address'] . ', ' . place_line($order), ', ')) . '</p>'
    );

    // One note per seller involved.
    $sellerIds = array_unique(array_filter(array_column($items, 'seller_id'), fn($v) => $v !== null));
    foreach ($sellerIds as $sid) {
        $seller = one('SELECT s.shop_name, u.email, u.name FROM sellers s
                        JOIN users u ON u.id=s.user_id WHERE s.id=?', [$sid]);
        if (!$seller) {
            continue;
        }
        $mine = array_filter($items, fn($i) => (int) $i['seller_id'] === (int) $sid);
        $list = '';
        foreach ($mine as $i) {
            $list .= '<li>' . e($i['name']) . ' &times; ' . (int) $i['qty']
                   . ' — ' . money($i['subtotal']) . '</li>';
        }
        send_mail(
            $seller['email'],
            'You have a new order — ' . $order['order_no'],
            '<p>Hello ' . e($seller['name']) . ',</p><p>You have received an order for '
            . e($seller['shop_name']) . ':</p><ul>' . $list . '</ul>'
            . '<p>Sign in to your seller dashboard to confirm and arrange delivery.</p>'
        );
    }
}

/* -------------------------------------------------------------- catalogue */

/**
 * Query approved products with filters.
 * $f keys: q, category, seller, min, max, sort, featured, page, per
 * Returns [rows, total, pages, page].
 */
function find_products(array $f = []): array
{
    $where  = ["p.status='approved'", '(' . seller_live_sql('s') . ' OR s.id IS NULL)'];
    $params = [];

    // Search every word separately, so "palm oil 5 litre" still finds the
    // jerrycan. A phrase match would need the words in exactly that order.
    $words = search_words($f['q'] ?? '');
    foreach ($words as $w) {
        $where[] = '(p.name LIKE ? OR p.short_desc LIKE ? OR p.description LIKE ?'
                 . ' OR p.sku LIKE ? OR s.shop_name LIKE ? OR c.name LIKE ?)';
        $like    = '%' . $w . '%';
        array_push($params, $like, $like, $like, $like, $like, $like);
    }
    if (!empty($f['category'])) {
        $where[]  = '(c.slug = ? OR c.id = ?)';
        array_push($params, $f['category'], (int) $f['category']);
    }
    if (!empty($f['seller'])) {
        $where[]  = '(s.slug = ? OR s.id = ?)';
        array_push($params, $f['seller'], (int) $f['seller']);
    }
    if (!empty($f['ciga'])) {
        $where[] = 'p.seller_id IS NULL';
    }
    if (!empty($f['min'])) {
        $where[]  = 'COALESCE(NULLIF(p.sale_price,0), p.price) >= ?';
        $params[] = (float) $f['min'];
    }
    if (!empty($f['max'])) {
        $where[]  = 'COALESCE(NULLIF(p.sale_price,0), p.price) <= ?';
        $params[] = (float) $f['max'];
    }
    if (!empty($f['featured'])) {
        $where[] = 'p.featured = 1';
    }

    $sql = ' FROM products p
             LEFT JOIN sellers s    ON s.id = p.seller_id
             LEFT JOIN categories c ON c.id = p.category_id
             WHERE ' . implode(' AND ', $where);

    $total = (int) val('SELECT COUNT(*)' . $sql, $params, 0);

    $orders = [
        'newest'    => 'p.created_at DESC',
        'oldest'    => 'p.created_at ASC',
        'cheapest'  => 'COALESCE(NULLIF(p.sale_price,0), p.price) ASC',
        'dearest'   => 'COALESCE(NULLIF(p.sale_price,0), p.price) DESC',
        'popular'   => 'p.sold DESC, p.views DESC',
        'name'      => 'p.name ASC',
    ];
    // When somebody has typed a search, the best match should come first
    // unless they picked an ordering of their own.
    $relevance = '';
    $relParams = [];
    if ($words) {
        $score = [];
        foreach ($words as $w) {
            $score[] = '(CASE WHEN p.name LIKE ? THEN 10'
                     . ' WHEN p.short_desc LIKE ? THEN 4'
                     . ' WHEN c.name LIKE ? THEN 3'
                     . ' WHEN s.shop_name LIKE ? THEN 2 ELSE 0 END)';
            $like = '%' . $w . '%';
            array_push($relParams, $like, $like, $like, $like);
        }
        $relevance = '(' . implode(' + ', $score) . ') DESC';
    }

    $chosen = $f['sort'] ?? '';
    if (isset($orders[$chosen])) {
        // Their chosen ordering leads; relevance only breaks ties.
        $order = $relevance === '' ? $orders[$chosen] : $orders[$chosen] . ', ' . $relevance;
    } else {
        $order = $relevance === '' ? $orders['newest'] : $relevance . ', ' . $orders['newest'];
    }

    $per  = (int) ($f['per'] ?? PRODUCTS_PER_PAGE);
    [$limit, $offset, $pages, $page] = paginate($total, $per, (int) ($f['page'] ?? 1));

    $rows = all(
        'SELECT p.*, c.name AS category_name, c.slug AS category_slug,
                s.shop_name, s.slug AS shop_slug, s.city AS shop_city,
                (SELECT file FROM product_images WHERE product_id=p.id ORDER BY sort,id LIMIT 1) AS image,
                (SELECT ROUND(AVG(rating),1) FROM reviews WHERE product_id=p.id AND status=\'approved\') AS rating,
                (SELECT COUNT(*) FROM reviews WHERE product_id=p.id AND status=\'approved\') AS review_count'
        . $sql . ' ORDER BY ' . $order . ' LIMIT ' . $limit . ' OFFSET ' . $offset,
        // ORDER BY comes after WHERE in the statement, so its placeholders bind last.
        array_merge($params, $relParams)
    );

    return [$rows, $total, $pages, $page];
}

/** One product with its seller, category, images and reviews. */
function get_product($idOrSlug): ?array
{
    // Only ask for the subscription date when the database has that column:
    // the files can be newer than the schema for the minutes between uploading
    // them and running the upgrade, and a product page must not die meanwhile.
    $ends = subs_enabled() ? ', s.subscription_ends_on AS shop_ends_on' : '';

    $p = one(
        'SELECT p.*, c.name AS category_name, c.slug AS category_slug,
                s.shop_name, s.slug AS shop_slug, s.city AS shop_city, s.country AS shop_country,
                s.logo AS shop_logo, s.description AS shop_desc, s.status AS shop_status,
                s.id AS shop_id, s.created_at AS shop_since' . $ends . '
           FROM products p
           LEFT JOIN sellers s    ON s.id = p.seller_id
           LEFT JOIN categories c ON c.id = p.category_id
          WHERE (p.slug=? OR p.id=?) LIMIT 1',
        [(string) $idOrSlug, (int) $idOrSlug]
    );
    if (!$p) {
        return null;
    }
    $p['images'] = all('SELECT * FROM product_images WHERE product_id=? ORDER BY sort,id', [$p['id']]);
    $p['reviews'] = all(
        'SELECT r.*, u.name AS user_name FROM reviews r
          LEFT JOIN users u ON u.id=r.user_id
         WHERE r.product_id=? AND r.status=\'approved\' ORDER BY r.created_at DESC',
        [$p['id']]
    );
    $p['rating'] = (float) val(
        'SELECT COALESCE(ROUND(AVG(rating),1),0) FROM reviews WHERE product_id=? AND status=\'approved\'',
        [$p['id']], 0
    );
    return $p;
}

/** Star rating markup. */
function stars(float $rating, int $count = -1): string
{
    $out = '<span class="stars" title="' . number_format($rating, 1) . ' out of 5">';
    for ($i = 1; $i <= 5; $i++) {
        $cls = $rating >= $i ? 'fa-star' : ($rating >= $i - 0.5 ? 'fa-star-half-o' : 'fa-star-o');
        $out .= '<i class="fa ' . $cls . '"></i>';
    }
    $out .= '</span>';
    if ($count >= 0) {
        $out .= '<span class="rating-count">(' . $count . ')</span>';
    }
    return $out;
}

/** Categories that currently hold approved products. */
function active_categories(): array
{
    return all(
        "SELECT c.*, COUNT(p.id) AS product_count
           FROM categories c
           LEFT JOIN products p ON p.category_id=c.id AND p.status='approved'
          WHERE c.status='active'
          GROUP BY c.id
          ORDER BY c.sort, c.name"
    );
}
