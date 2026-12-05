<?php
/**
 * Marketplace categories: add, rename, reorder, enable, delete.
 */

require __DIR__ . '/_nav.php';

$editId = (int) input('edit');
$edit   = $editId ? one('SELECT * FROM categories WHERE id=?', [$editId]) : null;

/* A short list of Font Awesome 4 icons that suit these sectors. */
$icons = ['fa-leaf', 'fa-paw', 'fa-diamond', 'fa-building', 'fa-tint', 'fa-bolt', 'fa-truck',
          'fa-home', 'fa-cogs', 'fa-briefcase', 'fa-cube', 'fa-tree', 'fa-ship', 'fa-wrench',
          'fa-flask', 'fa-medkit', 'fa-shopping-basket', 'fa-industry', 'fa-tractor fa-cog',
          'fa-fire', 'fa-shield', 'fa-globe', 'fa-cutlery', 'fa-laptop'];

if (is_post()) {
    csrf_check();

    switch (input('action')) {

        case 'save':
            $name = mb_substr(input('name'), 0, 120);
            $id   = (int) input('id');

            if (mb_strlen(trim($name)) < 2) {
                flash('Give the category a name.', 'error');
                break;
            }

            $data = [
                'name'        => trim($name),
                'icon'        => mb_substr(input('icon', 'fa-cube'), 0, 60),
                'description' => mb_substr(input('description'), 0, 255),
                'sort'        => (int) input('sort'),
                'status'      => input('status') === 'disabled' ? 'disabled' : 'active',
            ];

            if ($id) {
                $data['slug'] = unique_slug('categories', $data['name'], $id);
                update('categories', $data, 'id=?', [$id]);
                flash('“' . $data['name'] . '” has been saved.', 'success');
            } else {
                if (one('SELECT id FROM categories WHERE name=?', [$data['name']])) {
                    flash('A category with that name already exists.', 'error');
                    break;
                }
                $data['slug'] = unique_slug('categories', $data['name']);
                insert('categories', $data);
                flash('“' . $data['name'] . '” has been added.', 'success');
            }
            break;

        case 'toggle':
            $c = one('SELECT * FROM categories WHERE id=?', [(int) input('id')]);
            if ($c) {
                update('categories',
                       ['status' => $c['status'] === 'active' ? 'disabled' : 'active'],
                       'id=?', [$c['id']]);
                flash('“' . $c['name'] . '” is now '
                    . ($c['status'] === 'active' ? 'hidden' : 'visible') . '.', 'success');
            }
            break;

        case 'delete':
            $id = (int) input('id');
            $c  = one('SELECT * FROM categories WHERE id=?', [$id]);
            if ($c) {
                $inUse = (int) val('SELECT COUNT(*) FROM products WHERE category_id=?', [$id], 0);
                q('DELETE FROM categories WHERE id=?', [$id]);
                flash($inUse > 0
                    ? '“' . $c['name'] . '” has been deleted. ' . $inUse
                      . ' product(s) are now uncategorised — please reassign them.'
                    : '“' . $c['name'] . '” has been deleted.', $inUse > 0 ? 'warn' : 'success');
            }
            break;
    }

    redirect('admin/categories.php');
}

$rows = all(
    "SELECT c.*,
            (SELECT COUNT(*) FROM products p WHERE p.category_id=c.id) AS products,
            (SELECT COUNT(*) FROM products p WHERE p.category_id=c.id AND p.status='approved') AS live
       FROM categories c ORDER BY c.sort, c.name"
);

$uncategorised = (int) val('SELECT COUNT(*) FROM products WHERE category_id IS NULL', [], 0);

$dashTitle = 'Categories';
$dashSub   = count($rows) . ' ' . (count($rows) === 1 ? 'category' : 'categories');

require __DIR__ . '/../includes/dash-header.php';
?>

<?php if ($uncategorised > 0): ?>
  <div class="alert alert-warn">
    <i class="fa fa-exclamation-circle"></i>
    <span><?= $uncategorised ?> product<?= $uncategorised === 1 ? '' : 's' ?>
      <?= $uncategorised === 1 ? 'has' : 'have' ?> no category.
      <a href="<?= e(url('admin/products.php')) ?>">Open products</a> to assign them.</span>
  </div>
<?php endif; ?>

<div class="dash-grid dash-grid-wide">
  <div>
    <div class="dash-card">
      <div class="dash-card-head">
        <h3>Marketplace categories<small>These appear in the menu, the home page and the
          seller's posting form</small></h3>
      </div>

      <?php if ($rows): ?>
        <div class="dash-card-body flush table-wrap">
          <table class="table">
            <thead>
              <tr><th style="width:52px">Order</th><th>Category</th>
                  <th class="num">Products</th><th class="num">Live</th>
                  <th>Status</th><th></th></tr>
            </thead>
            <tbody>
              <?php foreach ($rows as $c): ?>
                <tr>
                  <td class="num muted"><?= (int) $c['sort'] ?></td>
                  <td>
                    <div class="cell-product">
                      <span class="thumb" style="display:grid;place-items:center;
                            background:rgba(9,162,35,.1);color:var(--green);font-size:1rem;
                            width:40px;height:40px">
                        <i class="fa <?= e($c['icon'] ?: 'fa-cube') ?>"></i>
                      </span>
                      <div>
                        <strong><?= e($c['name']) ?></strong>
                        <span><code>/<?= e($c['slug']) ?></code>
                          <?php if ($c['description']): ?>
                            — <?= e(excerpt($c['description'], 60)) ?>
                          <?php endif; ?>
                        </span>
                      </div>
                    </div>
                  </td>
                  <td class="num"><?= (int) $c['products'] ?></td>
                  <td class="num"><?= (int) $c['live'] ?></td>
                  <td><?= status_badge($c['status']) ?></td>
                  <td>
                    <div class="row-actions">
                      <a class="act" title="Edit"
                         href="<?= e(url('admin/categories.php?edit=' . (int) $c['id'])) ?>">
                        <i class="fa fa-pencil"></i></a>

                      <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="toggle">
                        <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                        <button class="act" type="submit"
                                title="<?= $c['status'] === 'active' ? 'Hide' : 'Show' ?>">
                          <i class="fa fa-eye<?= $c['status'] === 'active' ? '-slash' : '' ?>"></i>
                        </button>
                      </form>

                      <form method="post"
                            data-confirm="Delete “<?= e($c['name']) ?>”?<?= (int) $c['products'] > 0
                              ? ' Its ' . (int) $c['products'] . ' product(s) will lose their category.' : '' ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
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
          <h4>No categories yet</h4>
          <p>Add the first one using the form beside this list. Sellers choose a category when
             they post a product.</p>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- ---------------------------------------------------------- add / edit -->
  <div>
    <div class="dash-card">
      <div class="dash-card-head">
        <h3><?= $edit ? 'Edit category' : 'Add a category' ?></h3>
        <?php if ($edit): ?>
          <div class="right">
            <a class="btn btn-sm btn-outline" href="<?= e(url('admin/categories.php')) ?>">Cancel</a>
          </div>
        <?php endif; ?>
      </div>
      <div class="dash-card-body">
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save">
          <?php if ($edit): ?>
            <input type="hidden" name="id" value="<?= (int) $edit['id'] ?>">
          <?php endif; ?>

          <div class="field">
            <label for="name">Name</label>
            <input id="name" name="name" required value="<?= e($edit['name'] ?? '') ?>"
                   placeholder="e.g. Agriculture &amp; Produce">
          </div>

          <div class="field">
            <label for="description">Short description</label>
            <input id="description" name="description" maxlength="255"
                   value="<?= e($edit['description'] ?? '') ?>"
                   placeholder="What belongs in this category">
          </div>

          <div class="field">
            <label for="icon">Icon</label>
            <select id="icon" name="icon">
              <?php foreach ($icons as $ic): ?>
                <option value="<?= e($ic) ?>"
                  <?= ($edit['icon'] ?? 'fa-cube') === $ic ? 'selected' : '' ?>>
                  <?= e(str_replace('fa-', '', $ic)) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <p class="hint">Shown on the category tiles on the home page.</p>
          </div>

          <div class="field-row">
            <div class="field">
              <label for="sort">Order</label>
              <input id="sort" name="sort" type="number" value="<?= (int) ($edit['sort'] ?? count($rows)) ?>">
            </div>
            <div class="field">
              <label for="status">Status</label>
              <select id="status" name="status">
                <option value="active" <?= ($edit['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>
                  Visible</option>
                <option value="disabled" <?= ($edit['status'] ?? '') === 'disabled' ? 'selected' : '' ?>>
                  Hidden</option>
              </select>
            </div>
          </div>

          <button class="btn btn-block" type="submit">
            <i class="fa fa-<?= $edit ? 'save' : 'plus' ?>"></i>
            <?= $edit ? 'Save the category' : 'Add the category' ?>
          </button>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../includes/dash-footer.php'; ?>
