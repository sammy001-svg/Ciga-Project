<?php
/**
 * Authentication and role checks for buyers, sellers and administrators.
 */

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/geo.php';
require_once __DIR__ . '/subscriptions.php';

/* ------------------------------------------------------------- current user */

/** The signed-in user row, or null. Cached for the request. */
function current_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    if (empty($_SESSION['uid'])) {
        return $user = null;
    }
    $row = one('SELECT * FROM users WHERE id=? LIMIT 1', [(int) $_SESSION['uid']]);
    if (!$row || $row['status'] !== 'active') {
        session_destroy();
        return $user = null;
    }
    return $user = $row;
}

function user_id(): ?int
{
    $u = current_user();
    return $u ? (int) $u['id'] : null;
}

function logged_in(): bool
{
    return current_user() !== null;
}

function is_role(string ...$roles): bool
{
    $u = current_user();
    return $u && in_array($u['role'], $roles, true);
}

function is_admin(): bool
{
    return is_role('admin');
}

function is_seller(): bool
{
    return is_role('seller');
}

/** The seller profile row for the signed-in user, or null. */
function current_seller(): ?array
{
    static $s = false;
    if ($s !== false) {
        return $s;
    }
    $id = user_id();
    if (!$id) {
        return $s = null;
    }
    return $s = one('SELECT * FROM sellers WHERE user_id=? LIMIT 1', [$id]);
}

/* ------------------------------------------------------------------- guards */

/** Require any signed-in user. */
function require_login(string $redirectTo = ''): void
{
    if (!logged_in()) {
        $_SESSION['after_login'] = $redirectTo ?: ($_SERVER['REQUEST_URI'] ?? '');
        flash('Please sign in to continue.', 'info');
        redirect('login.php');
    }
}

/** Require an approved seller account. */
function require_seller(): void
{
    require_login();
    if (is_admin()) {
        return;                      // admins may inspect the seller area
    }
    if (!is_seller()) {
        flash('That area is for seller accounts. Apply to become a seller below.', 'info');
        redirect('become-seller.php');
    }
    $s = current_seller();
    if (!$s) {
        flash('Finish setting up your shop to continue.', 'info');
        redirect('become-seller.php');
    }
    // A shop trades while it is paid up. Everything else in the seller area is
    // closed until it is, but subscription.php itself stays open - locking a
    // seller out of the page they pay on would be a trap.
    //
    // Checked before the status, because with subscriptions on it is the
    // payment that is outstanding, not a review: sending somebody to the
    // "awaiting approval" page would tell them to wait for the wrong thing.
    if (subs_enabled() && !subscription_ok($s)) {
        $state = subscription_state($s);
        flash($state === 'awaiting'
            ? 'We are checking your payment. Your seller area opens as soon as it is confirmed.'
            : ($state === 'none'
                ? 'Choose a subscription package to start posting your products.'
                : 'Your subscription has run out, so your shop and its listings are on hold. '
                  . 'Renew below to put them back on the marketplace.'),
            $state === 'awaiting' ? 'info' : 'warn');
        redirect('subscription.php');
    }

    if ($s['status'] === 'pending') {
        flash('Your shop is awaiting approval by our team. You will be notified by email.', 'info');
        redirect('seller-pending.php');
    }
    if ($s['status'] === 'suspended') {
        flash('Your shop has been suspended. Please contact ' . MAIL_ADMIN . '.', 'error');
        redirect('seller-pending.php');
    }
}

/** Require an administrator. */
function require_admin(): void
{
    require_login();
    if (!is_admin()) {
        http_response_code(403);
        exit('<h2>403 — Not allowed</h2><p>This area is for administrators.</p>');
    }
}

/* ----------------------------------------------------------- sign in / out */

/**
 * Attempt a sign-in. Returns an error message, or null on success.
 */
function attempt_login(string $email, string $password): ?string
{
    $email = strtolower(trim($email));

    // Simple throttle: 6 failures from one IP in 10 minutes.
    $fails = (int) val(
        "SELECT COUNT(*) FROM login_attempts WHERE ip=? AND created_at > (NOW() - INTERVAL 10 MINUTE)",
        [client_ip()],
        0
    );
    if ($fails >= 6) {
        return 'Too many failed attempts. Please wait ten minutes and try again.';
    }

    $user = one('SELECT * FROM users WHERE email=? LIMIT 1', [$email]);

    if (!$user || !password_verify($password, $user['password'])) {
        insert('login_attempts', [
            'email'      => mb_substr($email, 0, 190),
            'ip'         => client_ip(),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        return 'That email and password do not match an account.';
    }

    if ($user['status'] === 'suspended') {
        return 'This account has been suspended. Please contact ' . MAIL_ADMIN . '.';
    }

    login_as((int) $user['id']);
    q('DELETE FROM login_attempts WHERE ip=?', [client_ip()]);
    return null;
}

/** Start a session for a user id. */
function login_as(int $id): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = $id;

    update('users', ['last_login' => date('Y-m-d H:i:s')], 'id=?', [$id]);

    // Move a guest cart onto the account. Where the account already holds the
    // same product, fold the quantities together instead of leaving two lines.
    if (!empty($_SESSION['cart_key'])) {
        $key = $_SESSION['cart_key'];

        $guest = all('SELECT id, product_id, qty FROM cart_items WHERE session_key=?', [$key]);
        foreach ($guest as $g) {
            $mine = one(
                'SELECT ci.id, ci.qty, p.stock FROM cart_items ci
                   JOIN products p ON p.id = ci.product_id
                  WHERE ci.user_id = ? AND ci.product_id = ? LIMIT 1',
                [$id, $g['product_id']]
            );

            if ($mine) {
                $qty = (int) $mine['qty'] + (int) $g['qty'];
                if ((int) $mine['stock'] > 0) {
                    $qty = min($qty, (int) $mine['stock']);   // never exceed what is in stock
                }
                update('cart_items', ['qty' => $qty], 'id=?', [$mine['id']]);
                q('DELETE FROM cart_items WHERE id=?', [$g['id']]);
            } else {
                update('cart_items', ['user_id' => $id, 'session_key' => null],
                       'id=?', [$g['id']]);
            }
        }

        // Anything left over (a product that has since been removed, say).
        q('UPDATE cart_items SET user_id=?, session_key=NULL WHERE session_key=?', [$id, $key]);
        unset($_SESSION['cart_key']);
    }
    log_activity('login', 'Signed in', $id);
}

function logout(): void
{
    log_activity('logout', 'Signed out');
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        setcookie(session_name(), '', time() - 42000, '/');
    }
    session_destroy();
}

/** Where to send a user after signing in. */
function home_for_role(?array $user = null): string
{
    $user = $user ?: current_user();
    if (!$user) {
        return 'index.php';
    }
    if ($user['role'] === 'admin') {
        return 'admin/index.php';
    }
    if ($user['role'] === 'seller') {
        $s = current_seller();
        if ($s && $s['status'] === 'approved') {
            return 'seller/index.php';
        }
        return 'seller-pending.php';
    }
    return 'account.php';
}

/* ----------------------------------------------------------- registration */

/**
 * Create a user. Returns [id, null] or [null, errorMessage].
 */
function create_user(array $d, string $role = 'buyer'): array
{
    $name  = trim($d['name'] ?? '');
    $email = strtolower(trim($d['email'] ?? ''));
    $pass  = (string) ($d['password'] ?? '');

    if (mb_strlen($name) < 2) {
        return [null, 'Please enter your full name.'];
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return [null, 'Please enter a valid email address.'];
    }
    if (strlen($pass) < 8) {
        return [null, 'Your password must be at least 8 characters long.'];
    }
    if (array_key_exists('password_confirm', $d) && $pass !== (string) $d['password_confirm']) {
        return [null, 'The two passwords do not match.'];
    }
    if (one('SELECT id FROM users WHERE email=?', [$email])) {
        return [null, 'An account already uses that email address. Try signing in instead.'];
    }

    // Where they are. Required on the public form; optional here so that an
    // account created by an admin, or by the installer, does not need it.
    [$cc, $cName, $rc, $rName] = resolve_place($d['country_code'] ?? '', $d['region_code'] ?? '');

    if (!empty($d['place_required'])) {
        if (!$cc) {
            return [null, 'Please choose the country you are in.'];
        }
        if (!$rc) {
            return [null, 'Please choose your ' . strtolower(region_label($cc)) . '.'];
        }
    }

    $id = insert('users', [
        'name'         => $name,
        'email'        => $email,
        'password'     => password_hash($pass, PASSWORD_DEFAULT),
        'phone'        => mb_substr(trim($d['phone'] ?? ''), 0, 40),
        'country_code' => $cc,
        'country'      => $cName,
        'region_code'  => $rc,
        'region'       => $rName,
        'role'         => $role,
        'status'       => 'active',
        'created_at'   => date('Y-m-d H:i:s'),
    ]);

    return [$id, null];
}
