<?php
/**
 * Newsletter sign-up from the footer form.
 */

require_once __DIR__ . '/includes/functions.php';

if (!is_post()) {
    redirect('index.php');
}

csrf_check();

$email = strtolower(input('email'));
$back  = $_SERVER['HTTP_REFERER'] ?? url('index.php');

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    flash('Please give a valid email address.', 'error');
} elseif (one('SELECT id FROM subscribers WHERE email=?', [$email])) {
    flash('You are already on our mailing list — thank you.', 'info');
} else {
    insert('subscribers', ['email' => $email, 'created_at' => date('Y-m-d H:i:s')]);

    send_mail(
        $email,
        'You are subscribed — ' . SITE_SHORT,
        '<p>Thank you for subscribing to the ' . e(SITE_SHORT) . ' newsletter.</p>'
        . '<p>We will send you news from the Group and new listings from the marketplace. '
        . 'You can ask to be removed at any time by replying to one of our emails.</p>'
    );

    flash('Thank you — you are on the list.', 'success');
}

redirect($back);
