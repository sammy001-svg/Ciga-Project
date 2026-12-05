<?php
/**
 * Sign out. POST only, so a stray link cannot sign a visitor out.
 */

require_once __DIR__ . '/includes/auth.php';

if (is_post()) {
    csrf_check();
    logout();
    session_start();
    flash('You have been signed out.', 'success');
} else {
    flash('Use the sign-out button in your account menu.', 'info');
}

redirect('index.php');
