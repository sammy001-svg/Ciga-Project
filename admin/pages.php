<?php
/**
 * Page content: About Us and the service division pages.
 * Lets an administrator change the wording without touching PHP files.
 */

require __DIR__ . '/_nav.php';

$images = [];
foreach (glob(__DIR__ . '/../assets/img/*.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: [] as $f) {
    $images[] = basename($f);
}
sort($images);

if (is_post()) {
    csrf_check();

    switch (input('action')) {

        case 'save':
            $id   = (int) input('id');
            $page = $id ? one('SELECT * FROM pages WHERE id=?', [$id]) : null;

            $title = mb_substr(input('title'), 0, 200);
            if (mb_strlen(trim($title)) < 2) {
                flash('The page needs a title.', 'error');
                break;
            }

            $data = [
                'title'      => trim($title),
                'subtitle'   => mb_substr(input('subtitle'), 0, 255),
                'intro'      => mb_substr(input('intro'), 0, 2000),
                'body'       => mb_substr(input('body'), 0, 40000),
                'features'   => mb_substr(input('features'), 0, 4000),
                'icon'       => mb_substr(input('icon'), 0, 60),
                'image'      => in_array(input('image'), $images, true) ? input('image') : null,
                'sort'       => (int) input('sort'),
                'status'     => input('status') === 'disabled' ? 'disabled' : 'active',
                'updated_at' => date('Y-m-d H:i:s'),
            ];

            if ($page) {
                update('pages', $data, 'id=?', [$id]);
                flash('“' . $data['title'] . '” has been saved.', 'success');
            } else {
                $kind = in_array(input('kind'), ['page', 'service'], true)
                      ? input('kind') : 'page';
                $data['kind'] = $kind;
                $data['slug'] = unique_slug('pages', input('slug') ?: $data['title']);
                insert('pages', $data);
                flash('“' . $data['title'] . '” has been created.', 'success');
            }
            break;

        case 'toggle':
            $p = one('SELECT * FROM pages WHERE id=?', [(int) input('id')]);
            if ($p) {
                update('pages', ['status' => $p['status'] === 'active' ? 'disabled' : 'active'],
                       'id=?', [$p['id']]);
                flash('“' . $p['title'] . '” is now '
                    . ($p['status'] === 'active' ? 'hidden' : 'visible') . '.', 'success');
            }
            break;

        case 'delete':
            $p = one('SELECT * FROM pages WHERE id=?', [(int) input('id')]);
            if ($p) {
                q('DELETE FROM pages WHERE id=?', [$p['id']]);
                flash('“' . $p['title'] . '” has been deleted.', 'success');
            }
            break;
    }

    redirect('admin/pages.php' . (input('kind_filter') ? '?kind=' . urlencode(input('kind_filter')) : ''));
}

$kind   = input('kind');
$editId = (int) input('edit');
$edit   = $editId ? one('SELECT * FROM pages WHERE id=?', [$editId]) : null;
$adding = input('new') !== '';

$where  = in_array($kind, ['page', 'service'], true) ? 'WHERE kind=?' : '';
$rows   = all("SELECT * FROM pages $where ORDER BY FIELD(kind,'page','service'), sort, id",
              $where ? [$kind] : []);

$counts = [];
foreach (all('SELECT kind, COUNT(*) n FROM pages GROUP BY kind') as $c) {
    $counts[$c['kind']] = (int) $c['n'];
}
$counts['all'] = array_sum($counts);

$iconList = ['fa-leaf', 'fa-paw', 'fa-map-o', 'fa-diamond', 'fa-tree', 'fa-ship', 'fa-life-ring',
             'fa-globe', 'fa-home', 'fa-truck', 'fa-tint', 'fa-bolt', 'fa-cogs', 'fa-briefcase',
             'fa-info-circle', 'fa-building', 'fa-shield', 'fa-file-text-o'];

$dashTitle = 'Pages';
$dashSub   = 'The wording on the public pages of the site';

require __DIR__ . '/../includes/dash-header.php';
?>

<?php if ($edit || $adding): ?>

  <?php
  $isNew = $adding && !$edit;
  $k     = $edit['kind'] ?? (in_array(input('kind'), ['page', 'service'], true)
                              ? input('kind') : 'page');
  ?>

  <div class="dash-card">
    <div class="dash-card-head">
      <h3><?= $isNew ? 'New page' : 'Editing: ' . e($edit['title']) ?>
        <small>
          <?= e(ucfirst($k)) ?>
          <?php if (!$isNew): ?> · <code>/<?= e($edit['slug']) ?></code><?php endif; ?>
        </small>
      </h3>
      <div class="right">
        <?php if (!$isNew): ?>
          <?php
          $preview = $edit['kind'] === 'service' ? 'service.php?slug=' . urlencode($edit['slug'])
                   : ($edit['slug'] === 'about-us' ? 'about.php' : null);
          ?>
          <?php if ($preview): ?>
            <a class="btn btn-sm btn-outline" target="_blank" rel="noopener"
               href="<?= e(url($preview)) ?>"><i class="fa fa-external-link"></i> Preview</a>
          <?php endif; ?>
        <?php endif; ?>
        <a class="btn btn-sm btn-outline" href="<?= e(url('admin/pages.php')) ?>">Cancel</a>
      </div>
    </div>

    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <?php if (!$isNew): ?>
        <input type="hidden" name="id" value="<?= (int) $edit['id'] ?>">
      <?php else: ?>
        <input type="hidden" name="kind" value="<?= e($k) ?>">
      <?php endif; ?>

      <div class="dash-card-body">
        <div class="dash-grid dash-grid-wide">
          <div>
            <div class="field">
              <label for="title">Page title</label>
              <input id="title" name="title" required value="<?= e($edit['title'] ?? '') ?>">
            </div>

            <?php if ($isNew): ?>
              <div class="field">
                <label for="slug">Web address</label>
                <input id="slug" name="slug" placeholder="Leave blank to build it from the title">
              </div>
            <?php endif; ?>

            <div class="field">
              <label for="subtitle">Strap line</label>
              <input id="subtitle" name="subtitle" value="<?= e($edit['subtitle'] ?? '') ?>"
                     placeholder="The small line shown above the title">
            </div>

            <div class="field">
              <label for="intro">Opening paragraph</label>
              <textarea id="intro" name="intro" style="min-height:100px"
                        placeholder="One or two sentences, shown in larger type."><?= e($edit['intro'] ?? '') ?></textarea>
            </div>

            <div class="field">
              <label for="body">Main text</label>
              <textarea id="body" name="body" style="min-height:320px"
                        placeholder="Leave a blank line between paragraphs."><?= e($edit['body'] ?? '') ?></textarea>
              <p class="hint">Plain text. A blank line starts a new paragraph.</p>
            </div>

            <div class="field">
              <label for="features">List of points</label>
              <textarea id="features" name="features" style="min-height:190px"
                        placeholder="One per line — these become the tick-list on the page."><?= e($edit['features'] ?? '') ?></textarea>
              <p class="hint">One item per line. On a service page these are the
                 “Core Capabilities”.</p>
            </div>
          </div>

          <div>
            <div class="field">
              <label for="image">Picture</label>
              <select id="image" name="image">
                <option value="">No picture</option>
                <?php foreach ($images as $img): ?>
                  <option value="<?= e($img) ?>"
                    <?= ($edit['image'] ?? '') === $img ? 'selected' : '' ?>><?= e($img) ?></option>
                <?php endforeach; ?>
              </select>
              <p class="hint">Upload new pictures into <code>assets/img/</code> through cPanel's
                 File Manager and they appear in this list.</p>

              <?php if (!empty($edit['image'])): ?>
                <img src="<?= e(asset('img/' . $edit['image'])) ?>" alt=""
                     style="width:100%;border-radius:var(--radius-sm);margin-top:10px;
                            border:1px solid var(--line)">
              <?php endif; ?>
            </div>

            <div class="field">
              <label for="icon">Icon</label>
              <select id="icon" name="icon">
                <?php foreach ($iconList as $ic): ?>
                  <option value="<?= e($ic) ?>"
                    <?= ($edit['icon'] ?? 'fa-globe') === $ic ? 'selected' : '' ?>>
                    <?= e(str_replace('fa-', '', $ic)) ?></option>
                <?php endforeach; ?>
              </select>
              <p class="hint">Used on the cards that link to this page.</p>
            </div>

            <div class="field-row">
              <div class="field">
                <label for="sort">Order in the menu</label>
                <input id="sort" name="sort" type="number" value="<?= (int) ($edit['sort'] ?? 0) ?>">
              </div>
              <div class="field">
                <label for="status">Status</label>
                <select id="status" name="status">
                  <option value="active"
                    <?= ($edit['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>Visible</option>
                  <option value="disabled"
                    <?= ($edit['status'] ?? '') === 'disabled' ? 'selected' : '' ?>>Hidden</option>
                </select>
              </div>
            </div>

            <?php if (!$isNew && $edit['updated_at']): ?>
              <p class="small muted">Last changed <?= e(datetime_nice($edit['updated_at'])) ?>.</p>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <div class="dash-card-foot">
        <button class="btn" type="submit">
          <i class="fa fa-save"></i> <?= $isNew ? 'Create the page' : 'Save this page' ?>
        </button>
        <a class="btn btn-sm btn-outline" href="<?= e(url('admin/pages.php')) ?>">Cancel</a>
      </div>
    </form>
  </div>

<?php else: ?>

  <div class="dash-tabs">
    <?php foreach ([
        ''        => 'All pages',
        'page'    => 'Standard pages',
        'service' => 'Service divisions',
    ] as $key => $label):
        $n = $key === '' ? ($counts['all'] ?? 0) : ($counts[$key] ?? 0);
    ?>
      <a class="<?= $kind === $key ? 'active' : '' ?>"
         href="<?= e(url('admin/pages.php' . ($key ? '?kind=' . $key : ''))) ?>">
        <?= e($label) ?> <span class="n">(<?= $n ?>)</span>
      </a>
    <?php endforeach; ?>
  </div>

  <div class="dash-card">
    <div class="dash-card-head">
      <h3>Public pages<small>Editing one here changes the live site straight away</small></h3>
      <div class="right">
        <a class="btn btn-sm"
           href="<?= e(url('admin/pages.php?new=1' . ($kind ? '&kind=' . $kind : ''))) ?>">
          <i class="fa fa-plus"></i> New page
        </a>
      </div>
    </div>

    <?php if ($rows): ?>
      <div class="dash-card-body flush table-wrap">
        <table class="table">
          <thead>
            <tr><th>Page</th><th>Kind</th><th>Web address</th><th class="num">Order</th>
                <th>Last changed</th><th>Status</th><th></th></tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $p): ?>
              <tr>
                <td>
                  <div class="cell-product">
                    <span class="thumb" style="display:grid;place-items:center;width:40px;
                          height:40px;background:rgba(9,162,35,.1);color:var(--green)">
                      <i class="fa <?= e($p['icon'] ?: 'fa-file-text-o') ?>"></i>
                    </span>
                    <div>
                      <strong><?= e($p['title']) ?></strong>
                      <span><?= e(excerpt($p['subtitle'] ?: $p['intro'], 64)) ?></span>
                    </div>
                  </div>
                </td>
                <td><span class="badge badge-<?= $p['kind'] === 'service' ? 'info' : 'muted' ?>">
                      <?= e(ucfirst($p['kind'])) ?></span></td>
                <td><code class="small">/<?= e($p['slug']) ?></code></td>
                <td class="num muted"><?= (int) $p['sort'] ?></td>
                <td><span class="small"><?= e($p['updated_at'] ? date_nice($p['updated_at']) : '—') ?></span></td>
                <td><?= status_badge($p['status']) ?></td>
                <td>
                  <div class="row-actions">
                    <a class="act" title="Edit"
                       href="<?= e(url('admin/pages.php?edit=' . (int) $p['id'])) ?>">
                      <i class="fa fa-pencil"></i></a>

                    <?php
                    $view = $p['kind'] === 'service' ? 'service.php?slug=' . urlencode($p['slug'])
                          : ($p['slug'] === 'about-us' ? 'about.php' : null);
                    ?>
                    <?php if ($view): ?>
                      <a class="act" title="View on the site" target="_blank" rel="noopener"
                         href="<?= e(url($view)) ?>"><i class="fa fa-external-link"></i></a>
                    <?php endif; ?>

                    <form method="post">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="toggle">
                      <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                      <input type="hidden" name="kind_filter" value="<?= e($kind) ?>">
                      <button class="act" type="submit"
                              title="<?= $p['status'] === 'active' ? 'Hide' : 'Show' ?>">
                        <i class="fa fa-eye<?= $p['status'] === 'active' ? '-slash' : '' ?>"></i>
                      </button>
                    </form>

                    <form method="post"
                          data-confirm="Delete “<?= e($p['title']) ?>”? Its link will stop working.">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                      <input type="hidden" name="kind_filter" value="<?= e($kind) ?>">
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
      <div class="dash-card-foot">
        <span class="small muted">
          <i class="fa fa-info-circle"></i>
          Service pages appear in the main menu in the order shown here. The
          <strong>Terms</strong> and <strong>Privacy</strong> pages show built-in starting
          wording until you create pages with the slugs <code>terms</code> and
          <code>privacy</code>.
        </span>
      </div>
    <?php else: ?>
      <div class="dash-empty">
        <i class="fa fa-file-text-o"></i>
        <h4>No pages of that kind</h4>
        <p>Create one, or run the installer's seed step to load the standard set.</p>
      </div>
    <?php endif; ?>
  </div>

<?php endif; ?>

<?php require __DIR__ . '/../includes/dash-footer.php'; ?>
