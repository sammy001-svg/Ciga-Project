<?php
/**
 * Real estate listings: create, edit and photograph the properties that
 * appear under Real Estate in the main menu.
 */

require __DIR__ . '/_nav.php';
require_once __DIR__ . '/../includes/realestate.php';

if (is_post()) {
    csrf_check();

    switch (input('action')) {

        /* ------------------------------------------------ create or edit */
        case 'save':
            $id   = (int) input('id');
            $row  = $id ? one('SELECT * FROM properties WHERE id=?', [$id]) : null;
            $title = trim(mb_substr(input('title'), 0, 200));

            if (mb_strlen($title) < 3) {
                flash('The listing needs a title.', 'error');
                break;
            }

            $kind = in_array(input('property_kind'), property_kinds(), true)
                  ? input('property_kind') : 'House';

            $data = [
                'title'         => $title,
                'subtitle'      => mb_substr(input('subtitle'), 0, 255),
                'listing_type'  => input('listing_type') === 'rent' ? 'rent' : 'sale',
                'price'         => max(0, (float) input('price')),
                'rent_period'   => mb_substr(input('rent_period') ?: 'month', 0, 20),
                'bedrooms'      => input('bedrooms')  === '' ? null : max(0, (int) input('bedrooms')),
                'bathrooms'     => input('bathrooms') === '' ? null : max(0, (int) input('bathrooms')),
                'size_sqm'      => input('size_sqm')  === '' ? null : max(0, (int) input('size_sqm')),
                'plot_sqm'      => input('plot_sqm')  === '' ? null : max(0, (int) input('plot_sqm')),
                'property_kind' => $kind,
                'location'      => mb_substr(input('location'), 0, 190),
                'city'          => mb_substr(input('city'), 0, 120),
                'country'       => mb_substr(input('country') ?: 'Liberia', 0, 120),
                'intro'         => mb_substr(input('intro'), 0, 2000),
                'body'          => mb_substr(input('body'), 0, 40000),
                'features'      => mb_substr(input('features'), 0, 4000),
                'reference'     => mb_substr(input('reference'), 0, 60),
                'featured'      => input('featured') ? 1 : 0,
                'sort'          => (int) input('sort'),
                'status'        => in_array(input('status'), ['active', 'disabled', 'sold'], true)
                                 ? input('status') : 'active',
                'updated_at'    => date('Y-m-d H:i:s'),
            ];

            if ($row) {
                update('properties', $data, 'id=?', [$id]);
                $propertyId = $id;
                flash('“' . $title . '” has been saved.', 'success');
            } else {
                $data['slug']       = unique_slug('properties', input('slug') ?: $title);
                $data['created_at'] = date('Y-m-d H:i:s');
                $propertyId = insert('properties', $data);
                flash('“' . $title . '” has been created.', 'success');
            }

            /* Photographs */
            $sort = (int) val('SELECT COALESCE(MAX(sort),0) FROM property_images WHERE property_id=?',
                              [$propertyId], 0);
            $added = $failed = 0;

            foreach (($_FILES['photos']['name'] ?? []) as $i => $name) {
                $one = [
                    'name'     => $name,
                    'type'     => $_FILES['photos']['type'][$i]     ?? '',
                    'tmp_name' => $_FILES['photos']['tmp_name'][$i] ?? '',
                    'error'    => $_FILES['photos']['error'][$i]    ?? UPLOAD_ERR_NO_FILE,
                    'size'     => $_FILES['photos']['size'][$i]     ?? 0,
                ];
                if ($one['error'] === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $err  = null;
                $file = save_image($one, 'properties', $err);
                if ($file) {
                    insert('property_images', [
                        'property_id' => $propertyId,
                        'file'        => $file,
                        'sort'        => ++$sort,
                    ]);
                    $added++;
                } else {
                    $failed++;
                }
            }
            if ($added)  { flash("$added photograph(s) added.", 'success'); }
            if ($failed) { flash("$failed file(s) were not images and were ignored.", 'error'); }

            log_activity('property_save', $title);
            redirect('admin/properties.php?edit=' . $propertyId);
            break;

        /* ------------------------------------------------ photo actions */
        case 'photo_delete':
            $img = one('SELECT * FROM property_images WHERE id=?', [(int) input('image_id')]);
            if ($img) {
                delete_upload($img['file'], 'properties');
                q('DELETE FROM property_images WHERE id=?', [$img['id']]);
                flash('Photograph removed.', 'success');
            }
            redirect('admin/properties.php?edit=' . (int) input('id'));
            break;

        case 'photo_move':
            $img = one('SELECT * FROM property_images WHERE id=?', [(int) input('image_id')]);
            if ($img) {
                $dir  = input('dir') === 'up' ? -1 : 1;
                $near = one('SELECT * FROM property_images
                              WHERE property_id=? AND sort ' . ($dir < 0 ? '<' : '>') . ' ?
                              ORDER BY sort ' . ($dir < 0 ? 'DESC' : 'ASC') . ' LIMIT 1',
                            [$img['property_id'], $img['sort']]);
                if ($near) {
                    q('UPDATE property_images SET sort=? WHERE id=?', [$near['sort'], $img['id']]);
                    q('UPDATE property_images SET sort=? WHERE id=?', [$img['sort'], $near['id']]);
                }
            }
            redirect('admin/properties.php?edit=' . (int) input('id'));
            break;

        case 'photo_caption':
            q('UPDATE property_images SET caption=? WHERE id=?',
              [mb_substr(input('caption'), 0, 190), (int) input('image_id')]);
            flash('Caption saved.', 'success');
            redirect('admin/properties.php?edit=' . (int) input('id'));
            break;

        /* --------------------------------------------------- the listing */
        case 'status':
            $new = in_array(input('status'), ['active', 'disabled', 'sold'], true)
                 ? input('status') : 'active';
            q('UPDATE properties SET status=?, updated_at=? WHERE id=?',
              [$new, date('Y-m-d H:i:s'), (int) input('id')]);
            flash('Listing status updated.', 'success');
            redirect('admin/properties.php');
            break;

        case 'feature':
            q('UPDATE properties SET featured = 1 - featured WHERE id=?', [(int) input('id')]);
            redirect('admin/properties.php');
            break;

        case 'delete':
            $row = one('SELECT * FROM properties WHERE id=?', [(int) input('id')]);
            if ($row) {
                foreach (property_photos((int) $row['id']) as $ph) {
                    delete_upload($ph['file'], 'properties');
                }
                q('DELETE FROM properties WHERE id=?', [$row['id']]);
                log_activity('property_delete', $row['title']);
                flash('“' . $row['title'] . '” has been deleted.', 'success');
            }
            redirect('admin/properties.php');
            break;
    }
}

/* ------------------------------------------------------------- the screen */

$editId = (int) input('edit');
$isNew  = input('edit') === 'new';
$edit   = $editId ? one('SELECT * FROM properties WHERE id=?', [$editId]) : null;
$photos = $edit ? property_photos((int) $edit['id']) : [];

$statusWanted = input('status');
$where = in_array($statusWanted, ['active', 'disabled', 'sold'], true) ? 'WHERE status=?' : '';
$rows  = all("SELECT p.*,
                     (SELECT file FROM property_images WHERE property_id=p.id
                       ORDER BY sort,id LIMIT 1) AS image,
                     (SELECT COUNT(*) FROM property_images WHERE property_id=p.id) AS photo_count
                FROM properties p $where ORDER BY p.featured DESC, p.sort, p.id",
             $where ? [$statusWanted] : []);

$counts = ['all' => (int) val('SELECT COUNT(*) FROM properties', [], 0)];
foreach (all('SELECT status, COUNT(*) n FROM properties GROUP BY status') as $c) {
    $counts[$c['status']] = (int) $c['n'];
}

$dashTitle   = 'Real estate';
$dashSub     = 'Listings shown under Real Estate in the main menu';
$dashActions = '<a class="btn btn-sm" href="' . e(url('admin/properties.php?edit=new'))
             . '"><i class="fa fa-plus"></i> New listing</a>';

require __DIR__ . '/../includes/dash-header.php';
?>

<?php if ($edit || $isNew): ?>
  <?php
  $v = $edit ?: [
      'title' => '', 'subtitle' => '', 'listing_type' => 'sale', 'price' => '',
      'rent_period' => 'month', 'bedrooms' => '', 'bathrooms' => '', 'size_sqm' => '',
      'plot_sqm' => '', 'property_kind' => 'House', 'location' => '', 'city' => '',
      'country' => 'Liberia', 'intro' => '', 'body' => '', 'features' => '',
      'reference' => '', 'featured' => 0, 'sort' => 0, 'status' => 'active', 'slug' => '',
  ];
  ?>
  <div class="dash-card mb-3">
    <div class="dash-card-head">
      <h3><?= $edit ? 'Edit listing' : 'New listing' ?><small>Everything here shows on the public page</small></h3>
      <?php if ($edit): ?>
        <div class="right">
          <a class="btn btn-sm btn-outline" target="_blank"
             href="<?= e(url('property.php?slug=' . urlencode($edit['slug']))) ?>">
            <i class="fa fa-external-link"></i> View on the site
          </a>
        </div>
      <?php endif; ?>
    </div>

    <div class="dash-card-body">
    <form method="post" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">

      <div class="grid grid-2">
        <div class="field">
          <label class="label" for="title">Title</label>
          <input id="title" name="title" required value="<?= e($v['title']) ?>"
                 placeholder="Four-bedroom villa with pool, Sinkor">
        </div>
        <div class="field">
          <label class="label" for="subtitle">One-line summary</label>
          <input id="subtitle" name="subtitle" value="<?= e($v['subtitle']) ?>"
                 placeholder="Walled compound, standby generator and borehole">
        </div>
      </div>

      <div class="grid grid-4">
        <div class="field">
          <label class="label" for="listing_type">Listing</label>
          <select id="listing_type" name="listing_type">
            <option value="sale" <?= $v['listing_type'] === 'sale' ? 'selected' : '' ?>>For sale</option>
            <option value="rent" <?= $v['listing_type'] === 'rent' ? 'selected' : '' ?>>To let</option>
          </select>
        </div>
        <div class="field">
          <label class="label" for="price">Price (US$)</label>
          <input id="price" name="price" type="number" min="0" step="any" value="<?= e((string) $v['price']) ?>">
        </div>
        <div class="field">
          <label class="label" for="rent_period">Rent period</label>
          <input id="rent_period" name="rent_period" value="<?= e((string) $v['rent_period']) ?>"
                 placeholder="month">
          <span class="hint">Only used on a rental.</span>
        </div>
        <div class="field">
          <label class="label" for="property_kind">Property type</label>
          <select id="property_kind" name="property_kind">
            <?php foreach (property_kinds() as $k): ?>
              <option value="<?= e($k) ?>" <?= $v['property_kind'] === $k ? 'selected' : '' ?>>
                <?= e($k) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="grid grid-4">
        <div class="field">
          <label class="label" for="bedrooms">Bedrooms</label>
          <input id="bedrooms" name="bedrooms" type="number" min="0" value="<?= e((string) $v['bedrooms']) ?>">
        </div>
        <div class="field">
          <label class="label" for="bathrooms">Bathrooms</label>
          <input id="bathrooms" name="bathrooms" type="number" min="0" value="<?= e((string) $v['bathrooms']) ?>">
        </div>
        <div class="field">
          <label class="label" for="size_sqm">Floor area (m²)</label>
          <input id="size_sqm" name="size_sqm" type="number" min="0" value="<?= e((string) $v['size_sqm']) ?>">
        </div>
        <div class="field">
          <label class="label" for="plot_sqm">Plot (m²)</label>
          <input id="plot_sqm" name="plot_sqm" type="number" min="0" value="<?= e((string) $v['plot_sqm']) ?>">
        </div>
      </div>

      <div class="grid grid-4">
        <div class="field">
          <label class="label" for="location">Street / area</label>
          <input id="location" name="location" value="<?= e((string) $v['location']) ?>">
        </div>
        <div class="field">
          <label class="label" for="city">Town</label>
          <input id="city" name="city" value="<?= e((string) $v['city']) ?>">
        </div>
        <div class="field">
          <label class="label" for="country">Country</label>
          <input id="country" name="country" value="<?= e((string) $v['country']) ?>">
        </div>
        <div class="field">
          <label class="label" for="reference">Reference</label>
          <input id="reference" name="reference" value="<?= e((string) $v['reference']) ?>"
                 placeholder="CR-1001">
        </div>
      </div>

      <div class="field">
        <label class="label" for="intro">Opening paragraph</label>
        <textarea id="intro" name="intro" rows="2"><?= e((string) $v['intro']) ?></textarea>
      </div>

      <div class="field">
        <label class="label" for="body">Full description</label>
        <textarea id="body" name="body" rows="8"><?= e((string) $v['body']) ?></textarea>
        <span class="hint">Leave a blank line between paragraphs.</span>
      </div>

      <div class="field">
        <label class="label" for="features">What the property offers</label>
        <textarea id="features" name="features" rows="6"><?= e((string) $v['features']) ?></textarea>
        <span class="hint">One per line.</span>
      </div>

      <div class="grid grid-4">
        <div class="field">
          <label class="label" for="status">Status</label>
          <select id="status" name="status">
            <?php foreach (['active' => 'Live', 'sold' => 'Sold / let', 'disabled' => 'Hidden'] as $k => $l): ?>
              <option value="<?= e($k) ?>" <?= $v['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label class="label" for="sort">Menu order</label>
          <input id="sort" name="sort" type="number" value="<?= (int) $v['sort'] ?>">
        </div>
        <div class="field">
          <label class="label" for="featured">Featured</label>
          <label class="check">
            <input id="featured" type="checkbox" name="featured" value="1"
                   <?= !empty($v['featured']) ? 'checked' : '' ?>>
            <span>Show first, and on the home page</span>
          </label>
        </div>
        <div class="field">
          <label class="label" for="photos">Add photographs</label>
          <input id="photos" name="photos[]" type="file" accept="image/*" multiple>
          <span class="hint">JPEG, PNG or WebP. The first is the cover.</span>
        </div>
      </div>

      <div class="flex gap-2">
        <button class="btn" type="submit"><i class="fa fa-save"></i> Save listing</button>
        <a class="btn btn-outline" href="<?= e(url('admin/properties.php')) ?>">Cancel</a>
      </div>
    </form>
    </div>
  </div>

  <?php if ($photos): ?>
    <div class="dash-card mb-3">
      <div class="dash-card-head">
        <h3>Photographs<small>The first one is the cover used in the grids</small></h3>
        <div class="right"><span class="badge badge-muted"><?= count($photos) ?></span></div>
      </div>
      <div class="dash-card-body">
      <div class="grid grid-4">
        <?php foreach ($photos as $i => $ph): ?>
          <div class="dash-card" style="overflow:hidden">
            <img src="<?= e(property_thumb_url($ph['file'])) ?>" alt=""
                 style="width:100%;aspect-ratio:3/2;object-fit:cover;display:block">
            <div class="dash-card-body" style="padding:12px">
              <?php if ($i === 0): ?><span class="badge badge-ok mb-2">Cover</span><?php endif; ?>

              <form method="post" class="mb-2">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="photo_caption">
                <input type="hidden" name="id" value="<?= (int) $edit['id'] ?>">
                <input type="hidden" name="image_id" value="<?= (int) $ph['id'] ?>">
                <input name="caption" value="<?= e((string) $ph['caption']) ?>"
                       placeholder="Caption (optional)" style="font-size:.82rem">
              </form>

              <div class="flex gap-2">
                <?php foreach ([['up', 'fa-arrow-up', $i > 0],
                                ['down', 'fa-arrow-down', $i < count($photos) - 1]] as [$d, $icon, $can]): ?>
                  <?php if ($can): ?>
                    <form method="post">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="photo_move">
                      <input type="hidden" name="id" value="<?= (int) $edit['id'] ?>">
                      <input type="hidden" name="image_id" value="<?= (int) $ph['id'] ?>">
                      <input type="hidden" name="dir" value="<?= e($d) ?>">
                      <button class="act" type="submit" title="Move <?= e($d) ?>">
                        <i class="fa <?= e($icon) ?>"></i></button>
                    </form>
                  <?php endif; ?>
                <?php endforeach; ?>

                <form method="post" data-confirm="Delete this photograph?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="photo_delete">
                  <input type="hidden" name="id" value="<?= (int) $edit['id'] ?>">
                  <input type="hidden" name="image_id" value="<?= (int) $ph['id'] ?>">
                  <button class="act act-bad" type="submit" title="Delete">
                    <i class="fa fa-trash"></i></button>
                </form>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      </div>
    </div>
  <?php endif; ?>
<?php endif; ?>

<!-- ------------------------------------------------------------- the list -->
<div class="dash-tabs">
  <?php foreach ([
      ''         => 'All listings',
      'active'   => 'Live',
      'sold'     => 'Sold / let',
      'disabled' => 'Hidden',
  ] as $key => $label):
      $n = $key === '' ? ($counts['all'] ?? 0) : ($counts[$key] ?? 0);
  ?>
    <a class="<?= $statusWanted === $key ? 'active' : '' ?>"
       href="<?= e(url('admin/properties.php' . ($key ? '?status=' . $key : ''))) ?>">
      <?= e($label) ?> <span class="n">(<?= (int) $n ?>)</span>
    </a>
  <?php endforeach; ?>
</div>

<div class="dash-card">
  <div class="dash-card-head">
    <h3>Property listings<small>Ordered by featured first, then menu order</small></h3>
  </div>
  <div class="dash-card-body flush table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th>Listing</th><th>Type</th><th class="num">Price</th>
          <th>Where</th><th class="num">Photos</th><th>Status</th><th></th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="7">
            <div class="empty" style="padding:40px 10px">
              <i class="fa fa-building-o"></i>
              <h3>No listings yet</h3>
              <p>Add your first property and it will appear under Real Estate in the menu.</p>
              <a class="btn" href="<?= e(url('admin/properties.php?edit=new')) ?>">New listing</a>
            </div>
          </td></tr>
        <?php endif; ?>

        <?php foreach ($rows as $p): ?>
          <tr>
            <td>
              <div class="cell-product">
                <img class="thumb" src="<?= e(property_thumb_url($p['image'])) ?>" alt="">
                <div>
                  <strong><?= e($p['title']) ?></strong>
                  <span><?= e($p['property_kind']) ?>
                    <?php if (!empty($p['reference'])): ?> · <?= e($p['reference']) ?><?php endif; ?>
                    <?php if (!empty($p['featured'])): ?>
                      · <span style="color:var(--gold)">Featured</span>
                    <?php endif; ?>
                  </span>
                </div>
              </div>
            </td>
            <td><span class="badge badge-<?= $p['listing_type'] === 'rent' ? 'info' : 'ok' ?>">
                  <?= $p['listing_type'] === 'rent' ? 'To let' : 'For sale' ?></span></td>
            <td class="num"><strong><?= e(property_price($p)) ?></strong></td>
            <td><span class="small"><?= e(property_where($p)) ?></span></td>
            <td class="num"><?= (int) $p['photo_count'] ?></td>
            <td><?= status_badge($p['status'] === 'active' ? 'approved'
                     : ($p['status'] === 'sold' ? 'processing' : 'disabled')) ?></td>
            <td>
              <div class="row-actions">
                <a class="act" title="Edit"
                   href="<?= e(url('admin/properties.php?edit=' . (int) $p['id'])) ?>">
                  <i class="fa fa-pencil"></i></a>

                <a class="act" title="View" target="_blank"
                   href="<?= e(url('property.php?slug=' . urlencode($p['slug']))) ?>">
                  <i class="fa fa-eye"></i></a>

                <form method="post">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="feature">
                  <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                  <button class="act" type="submit"
                          title="<?= !empty($p['featured']) ? 'Remove from featured' : 'Make featured' ?>">
                    <i class="fa fa-star<?= !empty($p['featured']) ? '' : '-o' ?>"></i></button>
                </form>

                <form method="post" data-confirm="Delete “<?= e($p['title']) ?>” and its photographs?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                  <button class="act act-bad" type="submit" title="Delete">
                    <i class="fa fa-trash"></i></button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require __DIR__ . '/../includes/dash-footer.php'; ?>
