<?php
/**
 * Shared product form helpers and cascading admin delete helpers for
 * products, sellers and user accounts.
 */

require_once __DIR__ . '/functions.php';

/** Allowed selling units for marketplace products. */
function product_units(): array
{
    return [
        'piece', 'kg', 'tonne', 'bag', 'litre', 'metre', 'box', 'carton',
        'bundle', 'head', 'dozen', 'pack', 'set', 'hour', 'day', 'service',
    ];
}

/** Default form values for creating or editing a product. */
function product_form_defaults(?array $product = null, string $defaultLocation = ''): array
{
    return [
        'name'        => $product['name']        ?? '',
        'category_id' => $product['category_id'] ?? '',
        'sku'         => $product['sku']         ?? '',
        'short_desc'  => $product['short_desc']  ?? '',
        'description' => $product['description'] ?? '',
        'price'       => $product['price']       ?? '',
        'sale_price'  => (float) ($product['sale_price'] ?? 0) > 0 ? $product['sale_price'] : '',
        'unit'        => $product['unit']        ?? 'piece',
        'stock'       => $product['stock']       ?? '',
        'min_order'   => $product['min_order']   ?? 1,
        'location'    => $product['location']    ?? $defaultLocation,
        'status'      => $product['status']      ?? 'approved',
        'featured'    => !empty($product['featured']) ? '1' : '0',
    ];
}

/**
 * Validate product form fields and store any uploaded images.
 * On validation failure, newly uploaded files are removed from disk.
 *
 * @return array{0: array<string,string>, 1: string[]} [$errors, $newFiles]
 */
function product_validate_and_upload(array $v, bool $requirePhoto = false): array
{
    $errors = [];

    if (mb_strlen(trim((string) $v['name'])) < 3) {
        $errors['name'] = 'Give the product a clear name.';
    }
    if (!is_numeric($v['price']) || (float) $v['price'] <= 0) {
        $errors['price'] = 'Give a price greater than zero.';
    }
    if ($v['sale_price'] !== '') {
        if (!is_numeric($v['sale_price']) || (float) $v['sale_price'] < 0) {
            $errors['sale_price'] = 'Sale price cannot be negative.';
        } elseif ((float) $v['sale_price'] >= (float) $v['price']) {
            $errors['sale_price'] = 'The sale price must be below the normal price.';
        }
    }
    if ($v['stock'] === '' || !is_numeric($v['stock']) || (int) $v['stock'] < 0) {
        $errors['stock'] = 'Give the quantity you have available.';
    }
    if (mb_strlen(trim((string) $v['short_desc'])) < 10) {
        $errors['short_desc'] = 'Write a one-line summary buyers will see in the listing.';
    }

    $newFiles = [];
    foreach (files_list('images') as $f) {
        $imgErr = null;
        $stored = save_image($f, 'products', $imgErr);
        if (!$stored) {
            $errors['images'] = $imgErr;
            break;
        }
        $newFiles[] = $stored;
    }

    if ($requirePhoto && !$newFiles && !isset($errors['images'])) {
        $errors['images'] = 'Please add at least one photo — listings with a photo sell far better.';
    }

    if ($errors) {
        foreach ($newFiles as $f) {
            delete_upload($f, 'products');
        }
        return [$errors, []];
    }

    return [[], $newFiles];
}

/** Normalize validated input into the columns stored on `products`. */
function product_build_payload(array $v): array
{
    $units = product_units();

    return [
        'category_id' => $v['category_id'] !== '' ? (int) $v['category_id'] : null,
        'name'        => mb_substr(trim((string) $v['name']), 0, 200),
        'sku'         => mb_substr(trim((string) $v['sku']), 0, 80) ?: null,
        'short_desc'  => mb_substr(trim((string) $v['short_desc']), 0, 400),
        'description' => mb_substr((string) $v['description'], 0, 20000),
        'price'       => round((float) $v['price'], 2),
        'sale_price'  => $v['sale_price'] !== '' ? round((float) $v['sale_price'], 2) : 0,
        'unit'        => in_array($v['unit'], $units, true) ? $v['unit'] : 'piece',
        'stock'       => max(0, (int) $v['stock']),
        'min_order'   => max(1, (int) $v['min_order']),
        'location'    => mb_substr(trim((string) $v['location']), 0, 140),
        'updated_at'  => date('Y-m-d H:i:s'),
    ];
}

/** Attach uploaded image filenames to a product preserving existing order. */
function product_attach_images(int $productId, array $files): void
{
    if (!$files) {
        return;
    }
    $sort = (int) val('SELECT COALESCE(MAX(sort),0) FROM product_images WHERE product_id=?', [$productId], 0);
    foreach ($files as $f) {
        insert('product_images', [
            'product_id' => $productId,
            'file'       => $f,
            'sort'       => ++$sort,
        ]);
    }
}

/**
 * Delete a product, its uploaded images, and detach historical order items.
 */
function delete_product_record(int $productId): void
{
    $images = all('SELECT file FROM product_images WHERE product_id=?', [$productId]);

    $pdo = db();
    $own = !$pdo->inTransaction();
    if ($own) {
        $pdo->beginTransaction();
    }
    try {
        q('UPDATE order_items SET product_id=NULL WHERE product_id=?', [$productId]);
        q('DELETE FROM products WHERE id=?', [$productId]);
        if ($own) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($own && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    foreach ($images as $img) {
        delete_upload($img['file'], 'products');
    }
}

/**
 * Delete a seller shop, all of its products and uploaded images, and keep past
 * order lines intact by detaching deleted product/seller foreign references.
 *
 * @return array<int, array{0: string, 1: string}> List of [folder, filename] pairs deleted or to delete.
 */
function delete_seller_record(int $sellerId, bool $deleteFiles = true): array
{
    $seller = one('SELECT id, logo, banner FROM sellers WHERE id=?', [$sellerId]);
    if (!$seller) {
        return [];
    }

    $prodImgs = all(
        'SELECT pi.file FROM product_images pi JOIN products p ON p.id=pi.product_id WHERE p.seller_id=?',
        [$sellerId]
    );

    $pdo = db();
    $own = !$pdo->inTransaction();
    if ($own) {
        $pdo->beginTransaction();
    }
    try {
        q('UPDATE order_items oi JOIN products p ON p.id=oi.product_id SET oi.product_id=NULL WHERE p.seller_id=?', [$sellerId]);
        q('UPDATE order_items SET seller_id=NULL WHERE seller_id=?', [$sellerId]);
        q('DELETE FROM sellers WHERE id=?', [$sellerId]);
        if ($own) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($own && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $files = [];
    if (!empty($seller['logo'])) {
        $files[] = ['shops', $seller['logo']];
    }
    if (!empty($seller['banner'])) {
        $files[] = ['shops', $seller['banner']];
    }
    foreach ($prodImgs as $img) {
        $files[] = ['products', $img['file']];
    }

    if ($deleteFiles) {
        foreach ($files as [$folder, $file]) {
            delete_upload($file, $folder);
        }
    }
    return $files;
}

/**
 * Delete a user account (buyer, seller, or non-last admin). Cleans up any
 * owned shop/products first and detaches non-cascading historical references.
 */
function delete_user_record(int $userId): void
{
    $shop        = one('SELECT id FROM sellers WHERE user_id=?', [$userId]);
    $sellerFiles = [];

    $pdo = db();
    $own = !$pdo->inTransaction();
    if ($own) {
        $pdo->beginTransaction();
    }
    try {
        if ($shop) {
            $sellerFiles = delete_seller_record((int) $shop['id'], false);
        }
        q('UPDATE orders SET user_id=NULL WHERE user_id=?', [$userId]);
        q('UPDATE reviews SET user_id=NULL WHERE user_id=?', [$userId]);
        q('UPDATE chat_sessions SET user_id=NULL WHERE user_id=?', [$userId]);
        q('UPDATE activity_log SET user_id=NULL WHERE user_id=?', [$userId]);
        if (table_exists('subscriptions')) {
            q('UPDATE subscriptions SET verified_by=NULL WHERE verified_by=?', [$userId]);
        }
        q('DELETE FROM users WHERE id=?', [$userId]);
        if ($own) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($own && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    foreach ($sellerFiles as [$folder, $file]) {
        delete_upload($file, $folder);
    }
}
