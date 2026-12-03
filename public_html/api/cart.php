<?php
/**
 * Cart endpoint for the "Add to cart" buttons.
 *
 * POST product_id, qty, _token  ->  { ok, message, count }
 */

require_once __DIR__ . '/../includes/cart.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if (!is_post()) {
    http_response_code(405);
    exit(json_encode(['ok' => false, 'message' => 'POST only']));
}

csrf_check();

$productId = (int) input('product_id');
$qty       = max(1, (int) input('qty', 1));
$action    = input('action', 'add');

if ($productId < 1) {
    exit(json_encode(['ok' => false, 'message' => 'No product was given.', 'count' => cart_count()]));
}

switch ($action) {
    case 'remove':
        cart_remove($productId);                 // here product_id carries the cart row id
        $ok  = true;
        $msg = 'Removed from your cart.';
        break;

    case 'update':
        cart_set_qty($productId, $qty);
        $ok  = true;
        $msg = 'Cart updated.';
        break;

    default:
        $err = cart_add($productId, $qty);
        $ok  = $err === null;
        $msg = $ok ? 'Added to your cart.' : $err;
}

echo json_encode([
    'ok'      => $ok,
    'message' => $msg,
    'count'   => cart_count(),
]);
