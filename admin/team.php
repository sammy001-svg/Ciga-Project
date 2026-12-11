<?php
/**
 * Board members and staff profiles: add, edit, upload portraits, reorder,
 * show/hide, and delete.
 */

require __DIR__ . '/_nav.php';
require_once __DIR__ . '/../includes/team.php';

ensure_team_table();

if (is_post()) {
    csrf_check();

    switch (input('action')) {

        case 'save':
            $id   = (int) input('id');
            $row  = $id ? one('SELECT * FROM team_members WHERE id=?', [$id]) : null;
            $name = trim(mb_substr(input('name'), 0, 160));

            if (mb_strlen($name) < 2) {
                flash('Give the member their full name.', 'error');
                redirect('admin/team.php?edit=' . ($id ?: 'new'));
            }

            $email = trim(mb_substr(input('email'), 0, 190));
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                flash('That email address does not look valid.', 'error');
                redirect('admin/team.php?edit=' . ($id ?: 'new'));
            }

            $linkedin = trim(mb_substr(input('linkedin'), 0, 255));
            if ($linkedin !== '' && !preg_match('~^https?://~i', $linkedin)) {
                $linkedin = 'https://' . ltrim($linkedin, '/');
            }

            $photo = $row['photo'] ?? null;
            $oldPhotoToDelete = null;

            if (!empty($_FILES['photo']['name']) && ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $imgErr = null;
                $stored = save_image($_FILES['photo'], 'team', $imgErr);
                if (!$stored) {
                    flash($imgErr ?: 'Could not save the uploaded photo.', 'error');
                    redirect('admin/team.php?edit=' . ($id ?: 'new'));
                }
                if ($photo) {
                    $oldPhotoToDelete = $photo;
                }
                $photo = $stored;
            } elseif (input('remove_photo') === '1' && $photo) {
                $oldPhotoToDelete = $photo;
                $photo = null;
            }

            $data = [
                'name'       => $name,
                'role'       => mb_substr(trim(input('role')), 0, 160) ?: null,
                'group_type' => input('group_type') === 'board' ? 'board' : 'staff',
                'department' => mb_substr(trim(input('department')), 0, 120) ?: null,
                'bio'        => mb_substr(trim(input('bio')), 0, 4000) ?: null,
                'photo'      => $photo,
                'email'      => $email ?: null,
                'phone'      => mb_substr(trim(input('phone')), 0, 40) ?: null,
                'linkedin'   => $linkedin ?: null,
                'sort'       => (int) input('sort'),
                'status'     => input('status') === 'hidden' ? 'hidden' : 'active',
                'updated_at' => date('Y-m-d H:i:s'),
            ];

            if ($row) {
                update('team_members', $data, 'id=?', [$id]);
                log_activity('team_save', 'Updated profile for "' . $name . '"');
                flash('Profile for “' . $name . '” has been updated.', 'success');
            } else {
                $data['created_at'] = date('Y-m-d H:i:s');
                $id = insert('team_members', $data);
                log_activity('team_create', 'Added profile for "' . $name . '"');
                flash('“' . $name . '” has been added to Board & Staff.', 'success');
            }

            if ($oldPhotoToDelete) {
                delete_upload($oldPhotoToDelete, 'team');
            }

            redirect('admin/team.php');
            break;

        case 'toggle':
            $id = (int) input('id');
            $m  = one('SELECT * FROM team_members WHERE id=?', [$id]);
            if ($m) {
                $next = $m['status'] === 'active' ? 'hidden' : 'active';
                update('team_members', ['status' => $next, 'updated_at' => date('Y-m-d H:i:s')], 'id=?', [$id]);
                flash('“' . $m['name'] . '” is now ' . ($next === 'active' ? 'visible on the site' : 'hidden') . '.', 'success');
            }
            break;

        case 'delete':
            $id = (int) input('id');
            $m  = one('SELECT * FROM team_members WHERE id=?', [$id]);
            if ($m) {
                if (!empty($m['photo'])) {
                    delete_upload($m['photo'], 'team');
                }
                q('DELETE FROM team_members WHERE id=?', [$id]);
                log_activity('team_delete', 'Deleted profile for "' . $m['name'] . '"');
                flash('“' . $m['name'] . '” has been deleted.', 'success');
            }
            break;
    }

    redirect('admin/team.php' . (input('back') ? '?' . input('back') : ''));
}

/* ------------------------------------------------------------- view data */

$editId = (int) input('edit');
$isNew  = input('edit') === 'new';
$edit   = $editId ? one('SELECT * FROM team_members WHERE id=?', [$editId]) : null;

$filter = input('group');
$where  = ['1=1'];
$params = [];
if (in_array($filter, ['board', 'staff'], true)) {
    $where[]  = 'group_type = ?';
    $params[] = $filter;
} elseif ($filter === 'hidden') {
    $where[] = "status = 'hidden'";
}

$rows = all(
    'SELECT * FROM team_members WHERE ' . implode(' AND ', $where)
    . " ORDER BY FIELD(group_type,'board','staff'), sort ASC, id ASC",
    $params
);

$counts = [
    'all'    => (int) val('SELECT COUNT(*) FROM team_members', [], 0),
    'board'  => (int) val("SELECT COUNT(*) FROM team_members WHERE group_type='board'", [], 0),
    'staff'  => (int) val("SELECT COUNT(*) FROM team_members WHERE group_type='staff'", [], 0),
    'hidden' => (int) val("SELECT COUNT(*) FROM team_members WHERE status='hidden'", [], 0),
];

$dashTitle   = 'Board & Staff';
$dashSub     = $counts['all'] . ' ' . ($counts['all'] === 1 ? 'profile' : 'profiles') . ' managed for the public page';
$dashActions = '<a class="btn btn-sm btn-outline" target="_blank" rel="noopener" href="' . e(url('team.php'))
             . '"><i class="fa fa-external-link"></i> View page</a> '
             . '<a class="btn btn-sm" href="' . e(url('admin/team.php?edit=new'))
             . '"><i class="fa fa-plus"></i> Add member</a>';

require __DIR__ . '/../includes/dash-header.php';
?>

<?php if ($edit || $isNew): ?>
  <?php
  $v = $edit ?: [
      'name' => '', 'role' => '', 'group_type' => 'board', 'department' => '',
      'bio' => '', 'photo' => '', 'email' => '', 'phone' => '', 'linkedin' => '',
      'sort' => 0, 'status' => 'active',
  ];
  ?>
  <div class="dash-card mb-3">
    <div class="dash-card-head">
      <h3><?= $edit ? 'Edit profile' : 'Add board member or staff profile' ?>
        <small>Displayed on the public Board &amp; Staff page</small>
      </h3>
      <div class="right">
        <a class="btn btn-sm btn-outline" href="<?= e(url('admin/team.php')) ?>">Cancel</a>
      </div>
    </div>

    <div class="dash-card-body">
      <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">

        <div class="dash-grid dash-grid-2">
          <div>
            <div class="field">
              <label for="name">Full name <span class="req">*</span></label>
              <input id="name" name="name" required value="<?= e($v['name']) ?>"
                     placeholder="e.g. Maliki B. Konneh">
            </div>

            <div class="field-row">
              <div class="field">
                <label for="group_type">Section</label>
                <select id="group_type" name="group_type">
                  <option value="board" <?= $v['group_type'] === 'board' ? 'selected' : '' ?>>
                    Board Member
                  </option>
                  <option value="staff" <?= $v['group_type'] === 'staff' ? 'selected' : '' ?>>
                    Staff Member
                  </option>
                </select>
              </div>

              <div class="field">
                <label for="sort">Display order</label>
                <input id="sort" name="sort" type="number" value="<?= (int) $v['sort'] ?>">
                <p class="hint">Lower numbers appear first.</p>
              </div>
            </div>

            <div class="field-row">
              <div class="field">
                <label for="role">Title / position</label>
                <input id="role" name="role" value="<?= e((string) $v['role']) ?>"
                       placeholder="e.g. Chairman, Managing Director">
              </div>

              <div class="field">
                <label for="department">Department / division <span class="muted">(optional)</span></label>
                <input id="department" name="department" value="<?= e((string) $v['department']) ?>"
                       placeholder="e.g. Executive, Ciga Realty">
              </div>
            </div>

            <div class="field">
              <label for="bio">Profile bio</label>
              <textarea id="bio" name="bio" style="min-height:130px"
                        placeholder="Experience, responsibilities, or background shown on their card."><?= e((string) $v['bio']) ?></textarea>
            </div>
          </div>

          <div>
            <div class="field">
              <label for="photo">Profile photo</label>
              <?php if (!empty($v['photo']) && ($photoUrl = team_photo_url($v['photo'], 'thumb'))): ?>
                <div class="flex items-center gap-2 mb-2">
                  <img src="<?= e($photoUrl) ?>" alt=""
                       style="width:76px;height:76px;border-radius:50%;object-fit:cover;border:2px solid var(--line)">
                  <label class="check">
                    <input type="checkbox" name="remove_photo" value="1">
                    <span>Remove current photo</span>
                  </label>
                </div>
              <?php endif; ?>
              <input id="photo" name="photo" type="file" accept="image/*" data-preview="teamPhotoPreview">
              <p class="hint">JPG, PNG or WebP up to <?= round(MAX_UPLOAD_BYTES / 1048576, 1) ?> MB.
                 Square portraits crop best.</p>
              <div id="teamPhotoPreview" class="flex gap-2 mt-2 wrap-flex"></div>
            </div>

            <div class="field-row">
              <div class="field">
                <label for="email">Email <span class="muted">(optional)</span></label>
                <input id="email" name="email" type="email" value="<?= e((string) $v['email']) ?>"
                       placeholder="name@cig-africa.com">
              </div>
              <div class="field">
                <label for="phone">Phone <span class="muted">(optional)</span></label>
                <input id="phone" name="phone" type="tel" value="<?= e((string) $v['phone']) ?>"
                       placeholder="+231…">
              </div>
            </div>

            <div class="field-row">
              <div class="field">
                <label for="linkedin">LinkedIn URL <span class="muted">(optional)</span></label>
                <input id="linkedin" name="linkedin" value="<?= e((string) $v['linkedin']) ?>"
                       placeholder="https://linkedin.com/in/…">
              </div>
              <div class="field">
                <label for="status">Visibility</label>
                <select id="status" name="status">
                  <option value="active" <?= $v['status'] === 'active' ? 'selected' : '' ?>>
                    Visible on site
                  </option>
                  <option value="hidden" <?= $v['status'] === 'hidden' ? 'selected' : '' ?>>
                    Hidden
                  </option>
                </select>
              </div>
            </div>
          </div>
        </div>

        <div class="mt-2">
          <button class="btn" type="submit">
            <i class="fa fa-save"></i> <?= $edit ? 'Save changes' : 'Add profile' ?>
          </button>
          <a class="btn btn-outline" href="<?= e(url('admin/team.php')) ?>">Cancel</a>
        </div>
      </form>
    </div>
  </div>
<?php endif; ?>

<div class="dash-tabs">
  <?php foreach ([
      ''       => 'All',
      'board'  => 'Board Members',
      'staff'  => 'Staff',
      'hidden' => 'Hidden',
  ] as $key => $label):
      $n = $key === '' ? $counts['all'] : ($counts[$key] ?? 0);
  ?>
    <a class="<?= $filter === $key ? 'active' : '' ?>"
       href="<?= e(url('admin/team.php' . ($key ? '?group=' . $key : ''))) ?>">
      <?= e($label) ?> <span class="n">(<?= $n ?>)</span>
    </a>
  <?php endforeach; ?>
</div>

<div class="dash-card">
  <div class="dash-card-head">
    <h3>Profiles</h3>
  </div>

  <?php if ($rows): ?>
    <div class="dash-card-body flush table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th style="width:60px">Order</th>
            <th>Person</th>
            <th>Section</th>
            <th>Department</th>
            <th>Status</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $m): ?>
            <tr>
              <td class="num muted"><?= (int) $m['sort'] ?></td>
              <td>
                <div class="cell-product">
                  <?php if ($photoUrl = team_photo_url($m['photo'] ?? null, 'thumb')): ?>
                    <img class="thumb" style="border-radius:50%" src="<?= e($photoUrl) ?>" alt="">
                  <?php else: ?>
                    <span class="avatar" style="width:44px;height:44px">
                      <?= e(strtoupper(mb_substr($m['name'], 0, 1))) ?>
                    </span>
                  <?php endif; ?>
                  <div>
                    <strong><?= e($m['name']) ?></strong>
                    <span><?= e($m['role'] ?: 'No title set') ?></span>
                  </div>
                </div>
              </td>
              <td>
                <span class="badge <?= $m['group_type'] === 'board' ? 'badge-warn' : 'badge-ok' ?>">
                  <?= $m['group_type'] === 'board' ? 'Board' : 'Staff' ?>
                </span>
              </td>
              <td><span class="small"><?= e($m['department'] ?: '—') ?></span></td>
              <td><?= status_badge($m['status']) ?></td>
              <td>
                <div class="row-actions">
                  <a class="act" title="Edit"
                     href="<?= e(url('admin/team.php?edit=' . (int) $m['id'])) ?>">
                    <i class="fa fa-pencil"></i></a>

                  <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="toggle">
                    <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                    <input type="hidden" name="back" value="<?= $filter ? 'group=' . e($filter) : '' ?>">
                    <button class="act" type="submit"
                            title="<?= $m['status'] === 'active' ? 'Hide' : 'Show' ?>">
                      <i class="fa fa-eye<?= $m['status'] === 'active' ? '-slash' : '' ?>"></i>
                    </button>
                  </form>

                  <form method="post"
                        data-confirm="Delete profile for “<?= e($m['name']) ?>”? This cannot be undone.">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                    <input type="hidden" name="back" value="<?= $filter ? 'group=' . e($filter) : '' ?>">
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
      <i class="fa fa-id-badge"></i>
      <h4><?= $filter ? 'No profiles match this tab' : 'No board members or staff added yet' ?></h4>
      <p>Add your board of directors and staff profiles here to publish them on the Board &amp; Staff page.</p>
      <a class="btn btn-sm" href="<?= e(url('admin/team.php?edit=new')) ?>">
        <i class="fa fa-plus"></i> Add the first profile
      </a>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/dash-footer.php'; ?>

