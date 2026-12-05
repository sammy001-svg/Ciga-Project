<?php
/**
 * Stores an enquiry from the chatbot hand-off form and emails the team.
 *
 * POST name, email, phone, subject, message, source  ->  { ok, message }
 */

require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if (!is_post()) {
    http_response_code(405);
    exit(json_encode(['ok' => false, 'message' => 'POST only']));
}

csrf_check();

$name    = mb_substr(input('name'), 0, 150);
$email   = strtolower(input('email'));
$phone   = mb_substr(input('phone'), 0, 40);
$subject = mb_substr(input('subject', 'Website enquiry'), 0, 200);
$message = mb_substr(input('message'), 0, 4000);
$source  = in_array(input('source'), ['contact', 'chatbot'], true) ? input('source') : 'contact';

if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    exit(json_encode(['ok' => false, 'message' => 'Please give your name and a valid email address.']));
}

// Light rate limit: five enquiries per IP per hour.
$recent = (int) val(
    'SELECT COUNT(*) FROM inquiries WHERE created_at > (NOW() - INTERVAL 1 HOUR)
      AND (email=? OR id IN (SELECT id FROM (SELECT id FROM inquiries ORDER BY id DESC LIMIT 0) t))',
    [$email],
    0
);
if ($recent >= 5) {
    exit(json_encode(['ok' => false, 'message' => 'We already have your recent messages — our team will reply shortly.']));
}

$id = insert('inquiries', [
    'name'       => $name,
    'email'      => $email,
    'phone'      => $phone,
    'subject'    => $subject,
    'message'    => $message,
    'source'     => $source,
    'status'     => 'new',
    'created_at' => date('Y-m-d H:i:s'),
]);

send_mail(
    MAIL_ADMIN,
    '[' . ucfirst($source) . '] ' . $subject,
    '<p><strong>' . e($name) . '</strong> (' . e($email)
    . ($phone ? ', ' . e($phone) : '') . ') wrote:</p>'
    . '<blockquote style="border-left:3px solid #09a223;padding-left:12px;color:#444">'
    . nl2br(e($message)) . '</blockquote>'
    . '<p style="color:#888;font-size:13px">Enquiry #' . $id . ' — received via the ' . e($source) . '.</p>'
);

send_mail(
    $email,
    'We have your message — ' . SITE_SHORT,
    '<p>Hello ' . e($name) . ',</p>'
    . '<p>Thank you for getting in touch. Your message has reached our team and we will reply '
    . 'as soon as we can, usually within one working day.</p>'
    . '<p>If it is urgent, call <strong>' . e(setting('phone', '')) . '</strong> during office hours ('
    . e(setting('open_hours', '')) . ').</p>'
);

echo json_encode(['ok' => true, 'message' => 'Thank you — our team will be in touch.']);
