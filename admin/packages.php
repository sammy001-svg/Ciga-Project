<?php
/**
 * Subscription packages: what sellers can buy, and what each one includes.
 */

require __DIR__ . '/_nav.php';

if (subs_upgrade_needed('Managing packages')) {
    return;
}

$editId = (int) input('edit');
$edit   = $editId ? one('SELECT * FROM packages WHERE id=?', [$editId]) : null;

if (is_post()) {
    csrf_check();

    switch (input('action')) {

        case 'save':
            $id   = (int) input('id');
            $name = trim(mb_substr(input('name'), 0, 80));

            if (mb_strlen($name) < 2) {
                flash('Give the package a name.', 'error');
                break;
            }

            $rate = trim(input('commission_rate'));

            $data = [
                'name'            => $name,
                'tagline'         => mb_substr(input('tagline'), 0, 160),
                'price_monthly'   => max(0, (float) input('price_monthly')),
                'price_quarterly' => max(0, (float) input('price_quarterly')),
                'price_yearly'    => max(0, (float) input('price_yearly')),
                'product_limit'   => max(0, (int) input('product_limit')),
                // Blank means "use the site's own commission rate".
                'commission_rate' => $rate === '' ? null : max(0, min(100, (float) $rate)),
                'perks'           => mb_substr(input('perks'), 0, 2000),
                'is_popular'      => input('is_popular') === '1' ? 1 : 0,
                'sort'            => (int) input('sort'),
                'status'          => input('status') === 'hidden' ? 'hidden' : 'active',
            ];

            if ($data['price_monthly'] <= 0 && $data['price_quarterly'] <= 0
                && $data['price_yearly'] <= 0) {
                flash('Give the package a price for at least one billing period, '
                    . 'otherwise nobody can buy it.', 'error');
                break;
            }

            // Only one package wears the "most chosen" flag.
            if ($data['is_popular']) {
                q('UPDATE packages SET is_popular=0' . ($id ? ' WHERE id<>?' : ''),
                  $id ? [$id] : []);
            }

            if ($id) {
                $data['slug'] = unique_slug('packages', $name, $id);
                update('packages', $data, 'id=?', [$id]);
                log_activity('package_save', 'Saved the "' . $name . '" package');
                flash('“' . $name . '” has been saved.', 'success');
            } else {
                $data['slug']       = unique_slug('packages', $name);
                $data['created_at'] = date('Y-m-d H:i:s');
                insert('packages', $data);
                log_activity('package_save', 'Added the "' . $name . '" package');
                flash('“' . $name . '” has been added.', 'success');
            }
            break;

        case 'toggle':
            $p = one('SELECT * FROM packages WHERE id=?', [(int) input('id')]);
            if ($p) {
                update('packages',
                       ['status' => $p['status'] === 'active' ? 'hidden' : 'active'],
                       'id=?', [$p['id']]);
                flash('“' . $p['name'] . '” is now '
                    . ($p['status'] === 'active'
                        ? 'hidden, so no new seller can choose it. Shops already on it keep '
                          . 'their subscription until it ends.'
                        : 'on offer again.'), 'success');
            }
            break;

        case 'delete':
            $id = (int) input('id');
            $p  = one('SELECT * FROM packages WHERE id=?', [$id]);
            if ($p) {
                $onIt = (int) val('SELECT COUNT(*) FROM sellers WHERE package_id=?', [$id], 0);
                // Subscriptions keep their own copy of the name and price, so
                // the history survives this; the foreign key nulls the link.
                q('DELETE FROM packages WHERE id=?', [$id]);
                log_activity('package_delete', 'Deleted the "' . $p['name'] . '" package');
                flash($onIt > 0
                    ? '“' . $p['name'] . '” has been deleted. ' . $onIt . ' shop(s) were on it '
                      . 'and keep their current period, but will need a new package to renew.'
                    : '“' . $p['name'] . '” has been deleted.',
                    $onIt > 0 ? 'warn' : 'success');
            }
            break;
    }

    redirect('admin/packages.php');
}

$rows = all(
    "SELECT p.*,
            (SELECT COUNT(*) FROM sellers s
              WHERE s.package_id = p.id
                AND s.subscription_ends_on >= '" . today() . "')                       AS shops,
            (SELECT COALESCE(SUM(sb.amount),0) FROM subscriptions sb
              WHERE sb.package_id = p.id AND sb.status IN ('active','expired')) AS earned
       FROM packages p ORDER BY p.sort, p.price_monthly, p.id"
);

$periods = billing_periods();

$dashTitle   = 'Packages';
$dashSub     = count($rows) . ' ' . (count($rows) === 1 ? 'package' : 'packages')
             . ' · ' . (subs_enabled() ? 'subscriptions are on' : 'subscriptions are switched off');
$dashActions = '<a class="btn btn-sm" href="' . e(url('admin/packages.php?edit=new')) . '">'
             . '<i class="fa fa-plus"></i> New package</a>'
             . ' <a class="btn btn-sm btn-outline" target="_blank" rel="noopener" href="'
             . e(url('pricing.php')) . '"><i class="fa fa-external-link"></i> View pricing page</a>';

require __DIR__ . '/../includes/dash-header.php';
?>

<?php if (!subs_enabled()): ?>
  <div class="alert alert-warn">
    <i class="fa fa-exclamation-circle"></i>
    <span>Subscriptions are switched off, so no seller is asked to pay and every approved shop
      trades freely. Turn them on under
      <a href="<?= e(url('admin/settings.php')) ?>">Settings → Seller subscriptions</a>.</span>
  </div>
<?php elseif (!array_filter($rows, fn($r) => $r['status'] === 'active')): ?>
  <div class="alert alert-warn">
    <i class="fa fa-exclamation-circle"></i>
    <span>No package is on offer, so nobody can subscribe and no new shop can go live.
      Add one below.</span>
  </div>
<?php endif; ?>

<div class="dash-grid dash-grid-wide">
  <div>
    <div class="dash-card">
      <div class="dash-card-head">
        <h3>Subscription packages<small>These are what sellers see on the pricing page
          and at the end of registering</small></h3>
      </div>

      <?php if ($rows): ?>
        <div class="dash-card-body flush table-wrap">
          <table class="table">
            <thead>
              <tr><th style="width:52px">Order</th><th>Package</th>
                  <th class="num">Monthly</th><th class="num">Quarterly</th>
                  <th class="num">Yearly</th><th class="num">Listings</th>
                  <th class="num">Shops</th><th class="num">Taken</th>
                  <th>Status</th><th></th></tr>
            </thead>
            <tbody>
              <?php foreach ($rows as $p): ?>
                <tr>
                  <td class="num muted"><?= (int) $p['sort'] ?></td>
                  <td>
                    <strong><?= e($p['name']) ?></strong>
                    <?php if ($p['is_popular']): ?>
                      <span class="badge badge-ok">Most chosen</span>
                    <?php endif; ?>
                    <span style="display:block" class="small muted">
                      <code>/<?= e($p['slug']) ?></code>
                      <?php if ($p['tagline']): ?> — <?= e($p['tagline']) ?><?php endif; ?>
                      <?php if ($p['commission_rate'] !== null): ?>
                        · commission <?= e(rtrim(rtrim(number_format((float) $p['commission_rate'], 2), '0'), '.')) ?>%
                      <?php endif; ?>
                    </span>
                  </td>
                  <?php foreach (['price_monthly', 'price_quarterly', 'price_yearly'] as $col): ?>
                    <td class="num"><?= (float) $p[$col] > 0
                        ? e(money($p[$col]))
                        : '<span class="muted">—</span>' ?></td>
                  <?php endforeach; ?>
                  <td class="num"><?= (int) $p['product_limit'] > 0
                      ? (int) $p['product_limit'] : '∞' ?></td>
                  <td class="num"><?= (int) $p['shops'] ?></td>
                  <td class="num"><?= e(money($p['earned'])) ?></td>
                  <td><?= status_badge($p['status']) ?></td>
                  <td>
                    <div class="row-actions">
                      <a class="act" title="Edit"
                         href="<?= e(url('admin/packages.php?edit=' . (int) $p['id'])) ?>">
                        <i class="fa fa-pencil"></i></a>

                      <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="toggle">
                        <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                        <button class="act" type="submit"
                                title="<?= $p['status'] === 'active' ? 'Take off offer' : 'Put on offer' ?>">
                          <i class="fa fa-eye<?= $p['status'] === 'active' ? '-slash' : '' ?>"></i>
                        </button>
                      </form>

                      <form method="post"
                            data-confirm="Delete “<?= e($p['name']) ?>”?<?= (int) $p['shops'] > 0
                              ? ' ' . (int) $p['shops'] . ' shop(s) are on it and will need a new package to renew.'
                              : '' ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                        <button class="act act-bad" type="submit" title="Delete">
                          <i class="fa fa-trash-o"></i></button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php else: ?>
        <div class="dash-empty">
          <i class="fa fa-tags"></i>
          <h4>No packages yet</h4>
          <p>Sellers cannot subscribe until there is at least one package on offer.</p>
          <a class="btn btn-sm" href="<?= e(url('admin/packages.php?edit=new')) ?>">
            <i class="fa fa-plus"></i> Add the first package
          </a>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- ------------------------------------------------------------- the form -->
  <div>
    <div class="dash-card">
      <div class="dash-card-head">
        <h3><?= $edit ? 'Edit package' : 'New package' ?>
          <?php if ($edit): ?>
            <small><?= e($edit['name']) ?></small>
          <?php else: ?>
            <small>Name it, price it, say what it includes</small>
          <?php endif; ?>
        </h3>
      </div>
      <div class="dash-card-body">
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save">
          <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">

          <div class="field">
            <label for="name">Name <span class="req">*</span></label>
            <input id="name" name="name" required maxlength="80"
                   placeholder="Starter, Business, Enterprise…"
                   value="<?= e($edit['name'] ?? '') ?>">
          </div>

          <div class="field">
            <label for="tagline">One line about who it suits</label>
            <input id="tagline" name="tagline" maxlength="160"
                   placeholder="For a new shop finding its first buyers"
                   value="<?= e($edit['tagline'] ?? '') ?>">
          </div>

          <h4 style="font-size:.95rem;margin-top:1.4rem">Price per period</h4>
          <p class="small muted">Leave a period at 0 to not sell it that way.
             <?= e(CURRENCY) ?>.</p>

          <div class="field-row">
            <div class="field">
              <label for="price_monthly">Monthly</label>
              <input id="price_monthly" name="price_monthly" type="number" step="0.01" min="0"
                     value="<?= e(number_format((float) ($edit['price_monthly'] ?? 0), 2, '.', '')) ?>">
            </div>
            <div class="field">
              <label for="price_quarterly">Quarterly</label>
              <input id="price_quarterly" name="price_quarterly" type="number" step="0.01" min="0"
                     value="<?= e(number_format((float) ($edit['price_quarterly'] ?? 0), 2, '.', '')) ?>">
            </div>
          </div>

          <div class="field-row">
            <div class="field">
              <label for="price_yearly">Yearly</label>
              <input id="price_yearly" name="price_yearly" type="number" step="0.01" min="0"
                     value="<?= e(number_format((float) ($edit['price_yearly'] ?? 0), 2, '.', '')) ?>">
            </div>
            <div class="field">
              <label for="product_limit">Listings allowed</label>
              <input id="product_limit" name="product_limit" type="number" step="1" min="0"
                     value="<?= (int) ($edit['product_limit'] ?? 0) ?>">
              <p class="hint">0 means no limit.</p>
            </div>
          </div>

          <div class="field">
            <label for="commission_rate">Commission on sales (%)</label>
            <input id="commission_rate" name="commission_rate" type="number" step="0.01"
                   min="0" max="100" placeholder="<?= e(setting('commission_rate', (string) DEFAULT_COMMISSION)) ?>"
                   value="<?= $edit && $edit['commission_rate'] !== null
                       ? e(number_format((float) $edit['commission_rate'], 2, '.', '')) : '' ?>">
            <p class="hint">Leave blank to use the site rate
               (<?= e(setting('commission_rate', (string) DEFAULT_COMMISSION)) ?>%). Set it lower
               here to make a dearer package worth having.</p>
          </div>

          <div class="field">
            <label for="perks">What it includes</label>
            <textarea id="perks" name="perks" style="min-height:150px"
                      placeholder="One per line:&#10;Verified seller badge&#10;Priority placement in search&#10;Shop banner and logo"><?=
                      e($edit['perks'] ?? '') ?></textarea>
            <p class="hint">One per line. These are the ticks on the pricing page. The listing
               allowance and the commission rate are added for you.</p>
          </div>

          <div class="field-row">
            <div class="field">
              <label for="sort">Order on the page</label>
              <input id="sort" name="sort" type="number" step="1"
                     value="<?= (int) ($edit['sort'] ?? count($rows)) ?>">
            </div>
            <div class="field">
              <label for="status">Status</label>
              <select id="status" name="status">
                <option value="active" <?= ($edit['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>
                  On offer</option>
                <option value="hidden" <?= ($edit['status'] ?? '') === 'hidden' ? 'selected' : '' ?>>
                  Hidden</option>
              </select>
            </div>
          </div>

          <label class="check mb-2">
            <input type="checkbox" name="is_popular" value="1"
                   <?= !empty($edit['is_popular']) ? 'checked' : '' ?>>
            <span>Mark this one “Most chosen” — it is highlighted on the pricing page.
                  Only one package can carry it.</span>
          </label>

          <button class="btn btn-block" type="submit">
            <i class="fa fa-save"></i> <?= $edit ? 'Save this package' : 'Add this package' ?>
          </button>

          <?php if ($edit): ?>
            <a class="btn btn-outline btn-block mt-2" href="<?= e(url('admin/packages.php')) ?>">
              Cancel and start a new one
            </a>
          <?php endif; ?>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../includes/dash-footer.php'; ?>
