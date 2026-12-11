<?php
/**
 * Housekeeping that the administrator can run from Settings.
 *
 * Both jobs are safe to run as often as you like: they check what is already
 * in place and only do the work that is missing.
 */

require_once __DIR__ . '/functions.php';

/**
 * The indexes the site's queries rely on. Fresh installs get these from
 * schema.sql; this list exists so a database created by an earlier version
 * can catch up without being rebuilt.
 */
function wanted_indexes(): array
{
    return [
        'products'       => [
            'status_created' => ['status', 'created_at'],
            'status_price'   => ['status', 'price'],
            'status_sold'    => ['status', 'sold'],
            'status_cat'     => ['status', 'category_id'],
            'status_seller'  => ['status', 'seller_id'],
        ],
        'product_images' => [
            'product_sort'   => ['product_id', 'sort'],
        ],
        'cart_items'     => [
            'user_product'    => ['user_id', 'product_id'],
            'session_product' => ['session_key', 'product_id'],
        ],
        'orders'         => [
            'user_created'   => ['user_id', 'created_at'],
            'status_created' => ['status', 'created_at'],
        ],
        'order_items'    => [
            'seller_status'  => ['seller_id', 'status'],
        ],
        'reviews'        => [
            'product_status' => ['product_id', 'status'],
        ],
        'properties'     => [
            'status_sort'     => ['status', 'sort'],
            'status_type'     => ['status', 'listing_type'],
            'status_price'    => ['status', 'price'],
            'status_featured' => ['status', 'featured'],
        ],
        'property_images' => [
            'property_sort'  => ['property_id', 'sort'],
        ],
    ];
}

/** Add any missing index. Returns one log line per action taken. */
function ensure_indexes(): array
{
    $log = [];

    foreach (wanted_indexes() as $table => $indexes) {
        if (!table_exists($table)) {
            $log[] = "Skipped `$table` — the table is not there.";
            continue;
        }

        // Which index names does this table already carry?
        $have = [];
        foreach (all("SHOW INDEX FROM `$table`") as $row) {
            $have[$row['Key_name']] = true;
        }

        foreach ($indexes as $name => $columns) {
            if (isset($have[$name])) {
                continue;
            }
            $cols = '`' . implode('`,`', $columns) . '`';
            try {
                q("ALTER TABLE `$table` ADD INDEX `$name` ($cols)");
                $log[] = "Added index `$name` on `$table` ($cols).";
            } catch (Throwable $e) {
                $log[] = "Could not add `$name` on `$table`: " . $e->getMessage();
            }
        }
    }

    return $log ?: ['Every index the site needs is already in place.'];
}

/**
 * Create the small copies of pictures uploaded before resizing existed, and
 * shrink any original that is still larger than the configured maximum.
 *
 * @param int $limit How many files to touch in one run, so a big library does
 *                   not run into the server's time limit.
 */
function rebuild_thumbnails(int $limit = 400): array
{
    if (!function_exists('imagecreatetruecolor')) {
        return ['This server has no GD image library, so thumbnails cannot be made. '
              . 'Full-size pictures are shown instead.'];
    }

    $jobs = [];
    foreach (all('SELECT file FROM product_images ORDER BY id') as $r) {
        $jobs[] = ['products', $r['file']];
    }
    foreach (all("SELECT logo FROM sellers WHERE logo IS NOT NULL AND logo<>''") as $r) {
        $jobs[] = ['shops', $r['logo']];
    }
    foreach (all("SELECT banner FROM sellers WHERE banner IS NOT NULL AND banner<>''") as $r) {
        $jobs[] = ['shops', $r['banner']];
    }
    foreach (all('SELECT file FROM property_images ORDER BY id') as $r) {
        $jobs[] = ['properties', $r['file']];
    }
    if (table_exists('team_members')) {
        foreach (all("SELECT photo FROM team_members WHERE photo IS NOT NULL AND photo<>''") as $r) {
            $jobs[] = ['team', $r['photo']];
        }
    }

    $made = $shrunk = $missing = $skipped = 0;

    foreach ($jobs as $i => [$folder, $file]) {
        if ($i >= $limit) {
            $skipped++;
            continue;
        }

        $base = rtrim(UPLOAD_DIR, '/') . '/' . $folder;
        $path = $base . '/' . basename($file);

        if (!is_file($path)) {
            $missing++;
            continue;
        }

        $size = @getimagesize($path);
        if ($size && max($size[0], $size[1]) > IMAGE_MAX_PX) {
            if (resize_in_place($path, IMAGE_MAX_PX)) {
                $shrunk++;
            }
        }

        if (!is_file($base . '/thumb/' . basename($file))
            && make_thumbnail($path, $folder, basename($file))) {
            $made++;
        }
    }

    $log = [];
    $log[] = count($jobs) . ' picture(s) on record.';
    $log[] = $made ? "$made thumbnail(s) created." : 'No new thumbnails were needed.';
    if ($shrunk) {
        $log[] = "$shrunk oversized original(s) scaled down to " . IMAGE_MAX_PX . 'px.';
    }
    if ($missing) {
        $log[] = "$missing file(s) are listed in the database but not on the server.";
    }
    if ($skipped) {
        $log[] = "$skipped left for the next run — press the button again to continue.";
    }

    return $log;
}

/** Remove uploaded files no row points at any more. */
function prune_orphan_uploads(): array
{
    // Each folder, with the query that says which of its files are still in use.
    $folders = [
        'products'   => 'SELECT file FROM product_images',
        'properties' => 'SELECT file FROM property_images',
    ];
    if (table_exists('team_members')) {
        $folders['team'] = "SELECT photo AS file FROM team_members WHERE photo IS NOT NULL AND photo<>''";
    }

    $removed = 0;
    $looked  = 0;

    foreach ($folders as $folder => $sql) {
        $dir = rtrim(UPLOAD_DIR, '/') . '/' . $folder;
        if (!is_dir($dir)) {
            continue;
        }
        $looked++;

        $known = [];
        foreach (all($sql) as $r) {
            $known[basename($r['file'])] = true;
        }

        foreach ((array) glob($dir . '/*.{jpg,jpeg,png,webp,gif}', GLOB_BRACE) as $path) {
            if (!isset($known[basename($path)])) {
                @unlink($path);
                $thumb = $dir . '/thumb/' . basename($path);
                if (is_file($thumb)) {
                    @unlink($thumb);
                }
                $removed++;
            }
        }
    }

    if (!$looked) {
        return ['There are no uploaded pictures yet.'];
    }

    return [$removed
        ? "$removed file(s) that nothing referred to were deleted."
        : 'No leftover files were found.'];
}
