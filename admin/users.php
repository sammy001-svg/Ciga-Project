<?php
/**
 * Users: search, change role, suspend, reset a password, add a staff account.
 */

require __DIR__ . '/_nav.php';

$me = current_user();

/* ----------------------------------------------------------------- actions */

if (is_post()) {
    csrf_check();

    /* ------------------------------------------------- create a new account */
    if (input('action') === 'create') {
        $role = in_array(input('role'), ['admin', 'buyer'], true) ? input('role') : 'buyer';
        [$newId, $err] = create_user([
            'name'             => input('name'),
            'email'            => input('email'),
            'phone'            => input('phone'),
            'password'         => $_POST['password'] ?? '',
            'password_confirm' => $_POST['password_confirm'] ?? '',
        ], $role);

        if ($err) {
            flash($err, 'error');
        } else {
            log_activity('user_create', 'Created the ' . $role . ' account ' . input('email'));
            send_mail(
                input('email'),
                'An account has been created for you — ' . SITE_SHORT,
                '<p>Hello ' . e(input('name')) . ',</p>'
                . '<p>An account has been created for you on the ' . e(SITE_SHORT)
                . ' marketplace. Sign in with this email address and the password you were '
                . 'given, then change it on your account page.</p>'
                . '<p><a href="' . e(url('login.php')) . '">' . e(url('login.php')) . '</a></p>'
            );
            flash('The account has been created.', 'success');
        }
        redirect('admin/users.php');
    }

    $id   = (int) input('id');
    $user = $id ? one('SELECT * FROM users WHERE id=?', [$id]) : null;

    if (!$user) {
        flash('We could not find that user.', 'error');

    } elseif ((int) $user['id'] === (int) $me['id'] && input('action') !== 'reset') {
        flash('You cannot change your own role or status here. Use your account page.', 'error');

    } else {
        switch (input('action')) {

            case 'role':
                $role = input('role');
                if (!in_array($role, ['admin', 'seller', 'buyer'], true)) {
                    break;
                }
                // Never leave the site without an administrator.
                if ($user['role'] === 'admin' && $role !== 'admin') {
                    $admins = (int) val("SELECT COUNT(*) FROM users WHERE role='admin'", [], 0);
                    if ($admins <= 1) {
                        flash('This is the only administrator account, so its role cannot change.', 'error');
                        break;
                    }
                }
                update('users', ['role' => $role], 'id=?', [$id]);
                log_activity('user_role', 'Set ' . $user['email'] . ' to ' . $role);
                flash($user['name'] . ' is now a ' . $role . '.', 'success');
                break;

            case 'suspend':
                update('users', ['status' => 'suspended'], 'id=?', [$id]);
                q("UPDATE sellers SET status='suspended' WHERE user_id=?", [$id]);
                q("UPDATE products SET status='disabled'
                    WHERE seller_id IN (SELECT id FROM sellers WHERE user_id=?)", [$id]);
                log_activity('user_suspend', 'Suspended ' . $user['email']);
                flash($user['name'] . ' has been suspended.', 'success');
                break;

            case 'activate':
                update('users', ['status' => 'active'], 'id=?', [$id]);
                log_activity('user_activate', 'Reactivated ' . $user['email']);
                flash($user['name'] . ' can sign in again.', 'success');
                break;

            case 'reset':
                $token = bin2hex(random_bytes(32));
                update('users', [
                    'reset_token'   => $token,
                    'reset_expires' => date('Y-m-d H:i:s', time() + 3600),
                ], 'id=?', [$id]);

                $sent = send_mail(
                    $user['email'],
                    'Reset your ' . SITE_SHORT . ' password',
                    '<p>Hello ' . e($user['name']) . ',</p>'
                    . '<p>An administrator has started a password reset for your account. Use the '
                    . 'link below within the hour to set a new password.</p>'
                    . '<p><a href="' . e(url('forgot-password.php?token=' . $token)) . '">'
                    . 'Set a new password</a></p>'
                );
                flash($sent
                    ? 'A reset link has been emailed to ' . $user['email'] . '.'
                    : 'The link was created but the email could not be sent. Check the mail '
                      . 'settings on your hosting.', $sent ? 'success' : 'warn');
                break;

            case 'delete':
                if ($user['role'] === 'admin') {
                    $admins = (int) val("SELECT COUNT(*) FROM users WHERE role='admin'", [], 0);
                    if ($admins <= 1) {
                        flash('This is the only administrator account, so it cannot be deleted.', 'error');
                        break;
                    }
                }
                delete_user_record($id);
                log_activity('user_delete', 'Deleted the account ' . $user['email']);
                flash($user['name'] . ' (' . $user['email'] . ') has been deleted.', 'success');
                $backRole = input('back_role');
                redirect('admin/users.php' . ($backRole ? '?role=' . urlencode($backRole) : ''));
                break;
        }
    }

    redirect('admin/users.php' . (input('back') ? '?' . input('back') : ''));
}

/* ------------------------------------------------------------- detail view */

$viewId = (int) input('id');
if ($viewId) {
    $u = one('SELECT * FROM users WHERE id=?', [$viewId]);
    if (!$u) {
        flash('We could not find that user.', 'error');
        redirect('admin/users.php');
    }

    $shop   = one('SELECT * FROM sellers WHERE user_id=?', [$viewId]);
    $orders = all('SELECT * FROM orders WHERE user_id=? ORDER BY id DESC LIMIT 10', [$viewId]);
    $spent  = (float) val("SELECT COALESCE(SUM(total),0) FROM orders
                            WHERE user_id=? AND status<>'cancelled'", [$viewId], 0);

    $dashTitle   = $u['name'];
    $dashSub     = ucfirst($u['role']) . ' account';
    $dashActions = '<a class="btn btn-sm btn-outline" href="' . e(url('admin/users.php'))
                 . '"><i class="fa fa-arrow-left"></i> All users</a>';

    require __DIR__ . '/../includes/dash-header.php';
    ?>

    <div class="dash-grid dash-grid-wide">
      <div>
        <div class="dash-card">
          <div class="dash-card-head">
            <h3>Account details</h3>
            <div class="right"><?= status_badge($u['status']) ?></div>
          </div>
          <div class="dash-card-body">
            <table class="table table-mini">
              <tbody>
                <tr><th>Name</th><td><?= e($u['name']) ?></td></tr>
                <tr><th>Email</th><td><a href="mailto:<?= e($u['email']) ?>"><?= e($u['email']) ?></a></td></tr>
                <tr><th>Phone</th><td><?= e($u['phone'] ?: '—') ?></td></tr>
                <tr><th>Role</th><td><span class="badge badge-info"><?= e(ucfirst($u['role'])) ?></span></td></tr>
                <tr><th>Address</th>
                    <td><?= e(trim(($u['address'] ?: '') . ', ' . place_line($u), ', ') ?: '—') ?></td></tr>
                <tr><th>Registered</th><td><?= e(datetime_nice($u['created_at'])) ?></td></tr>
                <tr><th>Last signed in</th>
                    <td><?= e($u['last_login'] ? datetime_nice($u['last_login']) : 'Never') ?></td></tr>
                <tr><th>Orders placed</th><td><?= count($orders) ? count($orders) . '+' : '0' ?></td></tr>
                <tr><th>Total spent</th><td><strong><?= e(money($spent)) ?></strong></td></tr>
              </tbody>
            </table>

            <?php if ($shop): ?>
              <hr style="margin:1.4rem 0">
              <h4 style="font-size:.98rem">Their shop</h4>
              <p class="small muted">
                <strong style="color:var(--ink)"><?= e($shop['shop_name']) ?></strong> —
                <?= status_badge($shop['status']) ?><br>
                <?= e(place_line($shop)) ?>
              </p>
              <a class="btn btn-sm btn-outline"
                 href="<?= e(url('admin/sellers.php?id=' . (int) $shop['id'])) ?>">
                <i class="fa fa-shopping-bag"></i> Open the seller profile
              </a>
            <?php endif; ?>
          </div>
        </div>

        <?php if ($orders): ?>
          <div class="dash-card">
            <div class="dash-card-head"><h3>Their recent orders</h3></div>
            <div class="dash-card-body flush table-wrap">
              <table class="table">
                <thead>
                  <tr><th>Order</th><th>Placed</th><th class="num">Total</th>
                      <th>Payment</th><th>Status</th><th></th></tr>
                </thead>
                <tbody>
                  <?php foreach ($orders as $o): ?>
                    <tr>
                      <td><strong><?= e($o['order_no']) ?></strong></td>
                      <td><?= e(date_nice($o['created_at'])) ?></td>
                      <td class="num"><?= e(money($o['total'])) ?></td>
                      <td><?= status_badge($o['payment_status']) ?></td>
                      <td><?= status_badge($o['status']) ?></td>
                      <td><a class="act" title="Open"
                             href="<?= e(url('admin/order-view.php?id=' . (int) $o['id'])) ?>">
                            <i class="fa fa-eye"></i></a></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        <?php endif; ?>
      </div>

      <div>
        <div class="dash-card">
          <div class="dash-card-head"><h3>Manage this account</h3></div>
          <div class="dash-card-body">

            <?php if ((int) $u['id'] === (int) $me['id']): ?>
              <div class="alert alert-info">
                <i class="fa fa-info-circle"></i>
                <span>This is your own account. Change your details on your
                  <a href="<?= e(url('account.php')) ?>">account page</a>.</span>
              </div>
            <?php else: ?>

              <form method="post" class="mb-3">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="role">
                <input type="hidden" name="id" value="<?= $viewId ?>">
                <input type="hidden" name="back" value="id=<?= $viewId ?>">
                <div class="field">
                  <label for="role">Role</label>
                  <select id="role" name="role">
                    <?php foreach (['buyer' => 'Buyer', 'seller' => 'Seller',
                                    'admin' => 'Administrator'] as $k => $label): ?>
                      <option value="<?= e($k) ?>" <?= $u['role'] === $k ? 'selected' : '' ?>>
                        <?= e($label) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <p class="hint">An administrator can see and change everything on the site.</p>
                </div>
                <button class="btn btn-sm btn-block" type="submit">
                  <i class="fa fa-save"></i> Save the role
                </button>
              </form>

              <?php if ($u['status'] === 'active'): ?>
                <form method="post" class="mb-2"
                      data-confirm="Suspend this account? They will not be able to sign in, and any shop of theirs will be hidden.">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="suspend">
                  <input type="hidden" name="id" value="<?= $viewId ?>">
                  <input type="hidden" name="back" value="id=<?= $viewId ?>">
                  <button class="btn btn-sm btn-danger btn-block" type="submit">
                    <i class="fa fa-ban"></i> Suspend this account
                  </button>
                </form>
              <?php else: ?>
                <form method="post" class="mb-2">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="activate">
                  <input type="hidden" name="id" value="<?= $viewId ?>">
                  <input type="hidden" name="back" value="id=<?= $viewId ?>">
                  <button class="btn btn-sm btn-block" type="submit">
                    <i class="fa fa-check"></i> Reactivate this account
                  </button>
                </form>
              <?php endif; ?>
            <?php endif; ?>

            <form method="post" data-confirm="Email a password reset link to this user?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="reset">
              <input type="hidden" name="id" value="<?= $viewId ?>">
              <input type="hidden" name="back" value="id=<?= $viewId ?>">
              <button class="btn btn-sm btn-outline btn-block" type="submit">
                <i class="fa fa-key"></i> Send a password reset link
              </button>
            </form>

            <?php if ((int) $u['id'] !== (int) $me['id']): ?>
              <hr style="margin:1.2rem 0">
              <form method="post"
                    data-confirm="Delete <?= e($u['name']) ?> (<?= e($u['email']) ?>)?<?= $shop ? ' Their shop and all of its products will also be deleted.' : ' Past orders stay on record.' ?> This cannot be undone.">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= $viewId ?>">
                <input type="hidden" name="back" value="id=<?= $viewId ?>">
                <button class="btn btn-sm btn-danger btn-block" type="submit">
                  <i class="fa fa-trash-o"></i> Delete this account
                </button>
              </form>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>

    <?php
    require __DIR__ . '/../includes/dash-footer.php';
    exit;
}

/* ------------------------------------------------------------------ listing */

$role   = input('role');
$search = input('q');
$page   = max(1, (int) input('page', 1));
$per    = 25;

$where  = ['1=1'];
$params = [];

if (in_array($role, ['admin', 'seller', 'buyer'], true)) {
    $where[]  = 'u.role = ?';
    $params[] = $role;
}
if ($role === 'suspended') {
    $where[] = "u.status = 'suspended'";
}
if ($search !== '') {
    $where[]  = '(u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
    $like     = '%' . $search . '%';
    array_push($params, $like, $like, $like);
}

$base  = ' FROM users u WHERE ' . implode(' AND ', $where);
$total = (int) val('SELECT COUNT(*)' . $base, $params, 0);
[$limit, $offset, $pages, $page] = paginate($total, $per, $page);

$rows = all(
    'SELECT u.*, s.shop_name, s.id AS shop_id,
            (SELECT COUNT(*) FROM orders o WHERE o.user_id=u.id) AS orders'
    . ' FROM users u LEFT JOIN sellers s ON s.user_id=u.id WHERE ' . implode(' AND ', $where)
    . ' ORDER BY u.id DESC LIMIT ' . $limit . ' OFFSET ' . $offset,
    $params
);

$counts = [];
foreach (all('SELECT role, COUNT(*) n FROM users GROUP BY role') as $c) {
    $counts[$c['role']] = (int) $c['n'];
}
$counts['all']       = array_sum($counts);
$counts['suspended'] = (int) val("SELECT COUNT(*) FROM users WHERE status='suspended'", [], 0);

$dashTitle = 'Users';
$dashSub   = $total . ' ' . ($total === 1 ? 'account' : 'accounts');

require __DIR__ . '/../includes/dash-header.php';
?>

<div class="dash-tabs">
  <?php foreach ([
      ''          => 'Everyone',
      'buyer'     => 'Buyers',
      'seller'    => 'Sellers',
      'admin'     => 'Administrators',
      'suspended' => 'Suspended',
  ] as $key => $label):
      $n = $key === '' ? ($counts['all'] ?? 0) : ($counts[$key] ?? 0);
  ?>
    <a class="<?= $role === $key ? 'active' : '' ?>"
       href="<?= e(url('admin/users.php' . ($key ? '?role=' . $key : ''))) ?>">
      <?= e($label) ?> <span class="n">(<?= $n ?>)</span>
    </a>
  <?php endforeach; ?>
</div>

<form class="dash-filters" method="get">
  <?php if ($role !== ''): ?>
    <input type="hidden" name="role" value="<?= e($role) ?>">
  <?php endif; ?>
  <div class="field">
    <label for="q">Find someone</label>
    <input id="q" name="q" placeholder="Name, email or phone…" value="<?= e($search) ?>">
  </div>
  <div class="actions">
    <button class="btn btn-sm" type="submit"><i class="fa fa-search"></i> Search</button>
    <?php if ($search !== ''): ?>
      <a class="btn btn-sm btn-outline" href="<?= e(url('admin/users.php')) ?>">Clear</a>
    <?php endif; ?>
  </div>
</form>

<div class="dash-grid dash-grid-wide">
  <div>
    <div class="dash-card">
      <div class="dash-card-head"><h3>Accounts</h3></div>

      <?php if ($rows): ?>
        <div class="dash-card-body flush table-wrap">
          <table class="table">
            <thead>
              <tr><th>Name</th><th>Contact</th><th>Role</th><th>Shop</th>
                  <th class="num">Orders</th><th>Joined</th><th>Status</th><th></th></tr>
            </thead>
            <tbody>
              <?php foreach ($rows as $u): ?>
                <tr>
                  <td>
                    <div class="cell-product" style="min-width:160px">
                      <span class="avatar" style="width:36px;height:36px">
                        <?= e(strtoupper(mb_substr($u['name'], 0, 1))) ?>
                      </span>
                      <div><strong><?= e($u['name']) ?></strong>
                        <?php if ((int) $u['id'] === (int) $me['id']): ?>
                          <span class="badge badge-info">You</span>
                        <?php endif; ?>
                      </div>
                    </div>
                  </td>
                  <td><span class="small"><?= e(excerpt($u['email'], 26)) ?></span>
                    <div class="small muted"><?= e($u['phone'] ?: '—') ?></div></td>
                  <td><span class="badge badge-<?= $u['role'] === 'admin' ? 'bad'
                        : ($u['role'] === 'seller' ? 'ok' : 'muted') ?>">
                        <?= e(ucfirst($u['role'])) ?></span></td>
                  <td>
                    <?php if ($u['shop_name']): ?>
                      <a href="<?= e(url('admin/sellers.php?id=' . (int) $u['shop_id'])) ?>">
                        <?= e(excerpt($u['shop_name'], 20)) ?></a>
                    <?php else: ?>
                      <span class="muted">—</span>
                    <?php endif; ?>
                  </td>
                  <td class="num"><?= (int) $u['orders'] ?></td>
                  <td><span class="small"><?= e(date_nice($u['created_at'])) ?></span></td>
                  <td><?= status_badge($u['status']) ?></td>
                  <td>
                    <div class="row-actions">
                      <a class="act" title="Open"
                         href="<?= e(url('admin/users.php?id=' . (int) $u['id'])) ?>">
                        <i class="fa fa-eye"></i></a>
                      <?php if ((int) $u['id'] !== (int) $me['id']): ?>
                        <form method="post"
                              data-confirm="Delete <?= e($u['name']) ?> (<?= e($u['email']) ?>)?<?= $u['shop_name'] ? ' Their shop and all of its products will also be deleted.' : ' Past orders stay on record.' ?> This cannot be undone.">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="delete">
                          <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                          <?php if ($role !== ''): ?>
                            <input type="hidden" name="back_role" value="<?= e($role) ?>">
                            <input type="hidden" name="back" value="role=<?= e($role) ?>">
                          <?php endif; ?>
                          <button class="act act-bad" type="submit" title="Delete account">
                            <i class="fa fa-trash-o"></i></button>
                        </form>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <?php if ($pages > 1): ?>
          <div class="dash-card-foot"><?= pagination_links($pages, $page) ?></div>
        <?php endif; ?>

      <?php else: ?>
        <div class="dash-empty">
          <i class="fa fa-users"></i>
          <h4>No accounts match that filter</h4>
          <p>Change the role or clear the search.</p>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- --------------------------------------------------------- new account -->
  <div>
    <div class="dash-card">
      <div class="dash-card-head">
        <h3>Add an account<small>For staff, or to help someone register</small></h3>
      </div>
      <div class="dash-card-body">
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="create">

          <div class="field">
            <label for="name">Full name</label>
            <input id="name" name="name" required>
          </div>
          <div class="field">
            <label for="email">Email address</label>
            <input id="email" name="email" type="email" required>
          </div>
          <div class="field">
            <label for="phone">Phone number</label>
            <input id="phone" name="phone" type="tel">
          </div>
          <div class="field">
            <label for="password">Password</label>
            <?= password_input('password', 'password', [
                'minlength'    => 8,
                'required'     => true,
                'autocomplete' => 'new-password',
            ]) ?>
            <p class="hint">At least 8 characters. They are emailed a sign-in link and should
               change it straight away.</p>
          </div>
          <div class="field">
            <label for="password_confirm">Confirm password</label>
            <?= password_input('password_confirm', 'password_confirm', [
                'minlength'    => 8,
                'required'     => true,
                'autocomplete' => 'new-password',
                'data-match'   => '#password',
            ]) ?>
          </div>
          <div class="field">
            <label for="newrole">Role</label>
            <select id="newrole" name="role">
              <option value="buyer">Buyer</option>
              <option value="admin">Administrator</option>
            </select>
            <p class="hint">Sellers register themselves through the site, so their shop details
               are captured properly.</p>
          </div>

          <button class="btn btn-block" type="submit">
            <i class="fa fa-user-plus"></i> Create the account
          </button>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../includes/dash-footer.php'; ?>
