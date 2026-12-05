<?php
/**
 * One-page installer.
 *
 * 1. Creates every table from schema.sql
 * 2. Loads the seed content (settings, categories, pages, chatbot answers)
 * 3. Creates the first administrator account
 *
 * DELETE THIS FOLDER once the site is running.
 */

require_once __DIR__ . '/../includes/config.php';

$step   = (int) ($_GET['step'] ?? 1);
$errors = [];
$log    = [];
$done   = false;

/* --------------------------------------------------------- pre-flight check */

$checks = [
    'PHP 7.4 or newer'        => version_compare(PHP_VERSION, '7.4.0', '>='),
    'PDO MySQL driver'        => extension_loaded('pdo_mysql'),
    'GD or Imagick (images)'  => extension_loaded('gd') || extension_loaded('imagick'),
    'mbstring extension'      => extension_loaded('mbstring'),
    'assets/uploads writable' => is_writable(dirname(__DIR__) . '/assets/uploads'),
];
$ready = !in_array(false, $checks, true);

/* ------------------------------------------------------------------ step 2 */

if ($step === 2) {
    try {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';charset=' . DB_CHARSET,
            DB_USER,
            DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );

        // Create the database when the account is allowed to.
        try {
            $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME
                . '` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $log[] = 'Database `' . DB_NAME . '` is present.';
        } catch (PDOException $e) {
            $log[] = 'Could not create the database — assuming it already exists '
                   . '(normal on cPanel, where you create it in MySQL Databases).';
        }

        $pdo->exec('USE `' . DB_NAME . '`');

        // Run schema.sql statement by statement.
        $sql = file_get_contents(__DIR__ . '/schema.sql');
        if ($sql === false) {
            throw new RuntimeException('schema.sql could not be read.');
        }
        $sql = preg_replace('~^\s*--.*$~m', '', $sql);
        $count = 0;
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
            $pdo->exec($stmt);
            $count++;
        }
        $log[] = "Schema applied ($count statements).";

        require_once __DIR__ . '/seed.php';
        foreach (seed_all() as $line) {
            $log[] = $line;
        }

        $done = true;
    } catch (Throwable $e) {
        $errors[] = $e->getMessage();
    }
}

/* ------------------------------------------------------------------ step 3 */

if ($step === 3) {
    require_once __DIR__ . '/../includes/auth.php';

    $existing = (int) val("SELECT COUNT(*) FROM users WHERE role='admin'", [], 0);

    if (is_post()) {
        csrf_check();
        if ($existing > 0) {
            $errors[] = 'An administrator already exists. Sign in instead.';
        } else {
            [$id, $err] = create_user([
                'name'     => input('name'),
                'email'    => input('email'),
                'password' => $_POST['password'] ?? '',
                'phone'    => input('phone'),
            ], 'admin');

            if ($err) {
                $errors[] = $err;
            } else {
                $done = true;
                $log[] = 'Administrator created. You can sign in now.';

                // Optional: fill the marketplace so it is not empty on day one.
                if (input('demo') === '1') {
                    require_once __DIR__ . '/../includes/demo-data.php';
                    foreach (seed_demo() as $line) {
                        $log[] = $line;
                    }
                }
            }
        }
    }
}

$pageTitle = 'Install — ' . SITE_SHORT . ' Marketplace';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= htmlspecialchars($pageTitle) ?></title>
<style>
  :root{--green:#09a223;--lime:#89c709;--dark:#111}
  *{box-sizing:border-box}
  body{margin:0;background:#f4f6f4;font:15px/1.6 Roboto,"Segoe UI",Arial,sans-serif;color:#3a3a3a}
  .wrap{max-width:720px;margin:40px auto;padding:0 20px}
  .card{background:#fff;border-radius:10px;box-shadow:0 4px 24px rgba(0,0,0,.07);overflow:hidden}
  .head{background:linear-gradient(120deg,var(--green),var(--lime));color:#fff;padding:26px 32px}
  .head h1{margin:0;font-size:22px;font-weight:700}
  .head p{margin:6px 0 0;opacity:.9;font-size:14px}
  .body{padding:28px 32px}
  h2{font-size:17px;margin:0 0 14px;color:var(--dark)}
  table{width:100%;border-collapse:collapse;margin-bottom:20px}
  td{padding:9px 0;border-bottom:1px solid #eee;font-size:14px}
  td:last-child{text-align:right;font-weight:600}
  .ok{color:#09a223}.bad{color:#c62828}
  ul.log{margin:0 0 20px;padding-left:18px;font-size:14px}
  ul.log li{margin-bottom:5px}
  .alert{padding:12px 16px;border-radius:6px;margin-bottom:18px;font-size:14px}
  .alert-error{background:#fdecea;color:#b3261e;border:1px solid #f5c6c2}
  .alert-ok{background:#e8f6e9;color:#1b5e20;border:1px solid #c0e3c4}
  label{display:block;font-weight:600;font-size:13px;margin:14px 0 5px;color:#444}
  input{width:100%;padding:11px 13px;border:1px solid #d6d6d6;border-radius:6px;font-size:14px;font-family:inherit}
  input:focus{outline:none;border-color:var(--green);box-shadow:0 0 0 3px rgba(9,162,35,.12)}
  .btn{display:inline-block;margin-top:20px;background:var(--green);color:#fff;border:0;
       padding:12px 24px;border-radius:6px;font-size:15px;font-weight:600;cursor:pointer;
       text-decoration:none}
  .btn:hover{background:#07871d}
  .muted{color:#777;font-size:13px}
  code{background:#f1f1f1;padding:1px 5px;border-radius:3px;font-size:13px}
</style>
</head>
<body>
<div class="wrap">
  <div class="card">
    <div class="head">
      <h1><?= htmlspecialchars(SITE_SHORT) ?> Marketplace — Installer</h1>
      <p>Step <?= $step ?> of 3</p>
    </div>
    <div class="body">

      <?php foreach ($errors as $err): ?>
        <div class="alert alert-error"><strong>Problem:</strong> <?= htmlspecialchars($err) ?></div>
      <?php endforeach; ?>

      <?php if ($step === 1): ?>

        <h2>Server check</h2>
        <table>
          <?php foreach ($checks as $label => $pass): ?>
            <tr>
              <td><?= htmlspecialchars($label) ?></td>
              <td class="<?= $pass ? 'ok' : 'bad' ?>"><?= $pass ? 'OK' : 'Missing' ?></td>
            </tr>
          <?php endforeach; ?>
        </table>

        <h2>Database settings in use</h2>
        <table>
          <tr><td>Host</td><td><?= htmlspecialchars(DB_HOST) ?></td></tr>
          <tr><td>Database</td><td><?= htmlspecialchars(DB_NAME) ?></td></tr>
          <tr><td>User</td><td><?= htmlspecialchars(DB_USER) ?></td></tr>
          <tr><td>Password</td><td><?= DB_PASS === '' ? '(empty)' : '(set)' ?></td></tr>
        </table>
        <p class="muted">These come from <code>includes/config.php</code>. On cPanel, create the
          database and user under <strong>MySQL&nbsp;Databases</strong> first, then put the
          prefixed names in that file.</p>

        <?php if ($ready): ?>
          <a class="btn" href="?step=2">Create the tables &rarr;</a>
        <?php else: ?>
          <div class="alert alert-error">Fix the items marked “Missing” above, then reload this page.</div>
        <?php endif; ?>

      <?php elseif ($step === 2): ?>

        <h2>Tables and starting content</h2>
        <?php if ($log): ?>
          <ul class="log">
            <?php foreach ($log as $line): ?>
              <li><?= htmlspecialchars($line) ?></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>

        <?php if ($done): ?>
          <div class="alert alert-ok">The database is ready.</div>
          <a class="btn" href="?step=3">Create your admin account &rarr;</a>
        <?php else: ?>
          <a class="btn" href="?step=1">&larr; Back to the server check</a>
        <?php endif; ?>

      <?php elseif ($step === 3): ?>

        <?php if ($done): ?>
          <div class="alert alert-ok">
            Installation complete.
            <strong>Now delete the <code>install/</code> folder</strong>, and set
            <code>DEBUG_MODE</code> to <code>false</code> in <code>includes/config.php</code>.
          </div>
          <a class="btn" href="<?= htmlspecialchars(dirname($_SERVER['SCRIPT_NAME'])) ?>/../login.php">
            Sign in to the admin dashboard &rarr;
          </a>
        <?php elseif (($existing ?? 0) > 0): ?>
          <div class="alert alert-ok">An administrator account already exists on this installation.</div>
          <a class="btn" href="<?= htmlspecialchars(dirname($_SERVER['SCRIPT_NAME'])) ?>/../login.php">Go to sign in</a>
        <?php else: ?>
          <h2>Administrator account</h2>
          <p class="muted">This account can approve sellers and products, manage orders and edit
            every page of the site.</p>
          <form method="post">
            <?= csrf_field() ?>
            <label for="name">Full name</label>
            <input id="name" name="name" required value="<?= htmlspecialchars(input('name')) ?>">

            <label for="email">Email address</label>
            <input id="email" name="email" type="email" required value="<?= htmlspecialchars(input('email')) ?>">

            <label for="phone">Phone (optional)</label>
            <input id="phone" name="phone" value="<?= htmlspecialchars(input('phone')) ?>">

            <label for="password">Password <span class="muted">(8 characters or more)</span></label>
            <input id="password" name="password" type="password" minlength="8" required>

            <label style="display:flex;gap:10px;align-items:flex-start;margin:22px 0 4px;
                          padding:14px;background:#f4f7f3;border-radius:8px;cursor:pointer">
              <input type="checkbox" name="demo" value="1" checked style="margin-top:3px">
              <span>
                <strong>Add sample shops, products and property listings</strong><br>
                <span class="muted" style="font-size:13px">
                  Three example shops with ten listings, and six Ciga Realty properties with
                  photo carousels, so you can see how the marketplace and the real estate
                  pages look and work straight away. Remove it all in one click later
                  from <strong>Admin &rarr; Settings &rarr; Housekeeping</strong>.
                </span>
              </span>
            </label>

            <button class="btn" type="submit">Create account &rarr;</button>
          </form>
        <?php endif; ?>

      <?php endif; ?>
    </div>
  </div>
  <p class="muted" style="text-align:center;margin-top:18px">
    <?= htmlspecialchars(SITE_NAME) ?>
  </p>
</div>
</body>
</html>
