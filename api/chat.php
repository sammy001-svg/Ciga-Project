<?php
/**
 * Chatbot endpoint.
 *
 * POST { message, token? }  ->  { reply, token, quick[], handoff }
 *
 * Answers are matched against the `chatbot_faq` table by keyword score, with
 * a few built-in intents that need live data (order status, product search).
 * If an AI key is configured in Admin > Chatbot, unmatched questions are
 * forwarded to the model with the FAQ book as context; otherwise the
 * configured fallback message is returned and the visitor is offered a
 * hand-off to the team.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/cart.php';   // find_products(), effective_price()

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if (!is_post()) {
    http_response_code(405);
    exit(json_encode(['error' => 'POST only']));
}

/* --------------------------------------------------------------- read input */

$raw  = file_get_contents('php://input');
$json = json_decode($raw ?: '[]', true) ?: [];
$body = $json ?: $_POST;

$message = trim((string) ($body['message'] ?? ''));
$token   = preg_replace('/[^a-f0-9]/i', '', (string) ($body['token'] ?? ''));

if ($message === '') {
    exit(json_encode(['reply' => 'Please type a question and I will do my best to help.']));
}
if (mb_strlen($message) > 500) {
    $message = mb_substr($message, 0, 500);
}

/* --------------------------------------------------------------- throttling */

/*
 * One visitor should not be able to hammer the endpoint: it writes a row per
 * message, and with the AI fallback switched on it also costs money. The
 * allowance is generous enough that no real conversation ever meets it.
 */
$perWindow = max(5, (int) setting('chatbot_rate_limit', '30'));
$windowMin = 10;

$recent = (int) val(
    "SELECT COUNT(*) FROM chat_messages m
       JOIN chat_sessions s ON s.id = m.session_id
      WHERE m.sender='user' AND s.ip = ? AND m.created_at >= ?",
    [client_ip(), date('Y-m-d H:i:s', time() - $windowMin * 60)],
    0
);

if ($recent >= $perWindow) {
    http_response_code(429);
    exit(json_encode([
        'reply'   => 'You have asked quite a few questions in a short while, so I need a '
                   . 'short breather. Please try again in a few minutes — or '
                   . '<a href="' . e(url('contact.php')) . '">send us a message</a> and a '
                   . 'person will reply.',
        'token'   => $token,
        'handoff' => true,
    ]));
}

/* ------------------------------------------------------- session + logging */

$session = $token ? one('SELECT * FROM chat_sessions WHERE token=?', [$token]) : null;

if (!$session) {
    $token = bin2hex(random_bytes(16));
    $me    = current_user();
    $id    = insert('chat_sessions', [
        'token'      => $token,
        'user_id'    => $me['id']    ?? null,
        'name'       => $me['name']  ?? null,
        'email'      => $me['email'] ?? null,
        'ip'         => client_ip(),
        'page'       => mb_substr((string) ($body['page'] ?? ''), 0, 255),
        'created_at' => date('Y-m-d H:i:s'),
    ]);
    $session = ['id' => $id, 'token' => $token];
}

insert('chat_messages', [
    'session_id' => $session['id'],
    'sender'     => 'user',
    'message'    => $message,
    'created_at' => date('Y-m-d H:i:s'),
]);

/* ------------------------------------------------------- answer resolution */

[$reply, $faqId, $handoff] = resolve_reply($message);

insert('chat_messages', [
    'session_id'  => $session['id'],
    'sender'      => 'bot',
    'message'     => $reply,
    'matched_faq' => $faqId,
    'created_at'  => date('Y-m-d H:i:s'),
]);

if ($faqId) {
    q('UPDATE chatbot_faq SET hits = hits + 1 WHERE id=?', [$faqId]);
}

// Three follow-up suggestions the visitor might ask next.
$quick = array_column(
    all("SELECT question FROM chatbot_faq
          WHERE status='active' AND quick_reply=1 AND (id<>? OR ? IS NULL)
          ORDER BY RAND() LIMIT 3", [$faqId ?: 0, $faqId]),
    'question'
);

echo json_encode([
    'reply'   => $reply,
    'token'   => $session['token'],
    'quick'   => $quick,
    'handoff' => $handoff,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
exit;


/* ========================================================================= */

/**
 * Work out the best reply.
 * Returns [replyHtml, matchedFaqId|null, offerHandoff].
 */
function resolve_reply(string $message): array
{
    $text = mb_strtolower($message);

    // --- live-data intents ------------------------------------------------

    // Order status: "where is order CIGA-251203-A1B2C3"
    if (preg_match('/\b(ciga-\d{6}-[a-z0-9]{6})\b/i', $message, $m)) {
        $order = one('SELECT order_no, status, payment_status, total, created_at
                        FROM orders WHERE order_no=?', [strtoupper($m[1])]);
        if ($order) {
            return [
                'Order <strong>' . e($order['order_no']) . '</strong> was placed on '
                . e(date_nice($order['created_at'])) . '. Its current status is <strong>'
                . e(ucfirst($order['status'])) . '</strong> and payment is <strong>'
                . e($order['payment_status']) . '</strong>. The total is '
                . e(money($order['total'])) . '.<br>You can see the full details under '
                . '<a href="' . e(url('my-orders.php')) . '">My orders</a>.',
                null, false,
            ];
        }
        return ['I could not find an order with that number. Please check it and try again, '
              . 'or sign in and open <a href="' . e(url('my-orders.php')) . '">My orders</a>.',
                null, true];
    }

    // Product search: "do you have maize", "price of cement"
    if (preg_match('/\b(?:do you (?:have|sell)|looking for|price of|cost of|find me|search for)\s+(.{2,60})/i',
                   $message, $m)) {
        $term = trim(preg_replace('/[?.!]+$/', '', $m[1]));
        [$rows] = find_products(['q' => $term, 'per' => 3]);
        if ($rows) {
            $list = '';
            foreach ($rows as $r) {
                $list .= '<li><a href="' . e(url('product.php?slug=' . urlencode($r['slug']))) . '">'
                       . e($r['name']) . '</a> — ' . e(money(effective_price($r)))
                       . ' <span style="opacity:.7">per ' . e($r['unit']) . '</span></li>';
            }
            return ['Yes — here is what we have for “' . e($term) . '”:<ul style="margin:.5em 0 0;'
                  . 'padding-left:1.1em">' . $list . '</ul>'
                  . '<a href="' . e(url('marketplace.php?q=' . urlencode($term))) . '">See all results</a>',
                    null, false];
        }
        return ['I could not find anything listed for “' . e($term) . '” right now. '
              . 'New products are added every day — try '
              . '<a href="' . e(url('marketplace.php')) . '">browsing the marketplace</a>, '
              . 'or leave your email and we will tell you when a seller lists it.',
                null, true];
    }

    // Where are you / how do I get there
    if (map_enabled()
        && preg_match('/\b(where (are|is) (you|your office|the office)|your address|directions'
                    . '|how do i (get|find) (there|you)|find your office|office address'
                    . '|locate you|map)\b/i', $message)) {
        return ['Our office is at:<br><strong>' . address_html() . '</strong><br>'
              . 'Open ' . e(setting('open_hours', 'during office hours')) . '.<br>'
              . '<a href="' . e(map_directions_url()) . '" target="_blank" rel="noopener noreferrer">'
              . 'Get directions on Google Maps</a> · '
              . '<a href="' . e(url('contact.php')) . '">see the map on our contact page</a>',
                null, false];
    }

    // Seller packages: "how much does it cost to sell", "what are your plans"
    if (subs_enabled()
        && preg_match('/\b(package|packages|subscription|subscribe|plan|plans|pricing|price list'
                    . '|how much (?:does it |to )?(?:cost|charge)|monthly fee|seller fee'
                    . '|cost to sell|charge to sell)\b/i', $message)
        && !preg_match('/\b(delivery|shipping|product|item)\b/i', $message)) {

        $pkgs = active_packages();
        if ($pkgs) {
            $list = '';
            foreach ($pkgs as $pk) {
                $list .= '<li><strong>' . e($pk['name']) . '</strong> — '
                       . e(money($pk['price_monthly'])) . ' a month, '
                       . e(money($pk['price_quarterly'])) . ' a quarter or '
                       . e(money($pk['price_yearly'])) . ' a year · '
                       . e(strtolower(package_limit_label($pk))) . '</li>';
            }
            return ['Buying is always free. To sell, you take one of these packages:'
                  . '<ul style="margin:.5em 0 0;padding-left:1.1em">' . $list . '</ul>'
                  . '<a href="' . e(url('pricing.php')) . '">See what each one includes</a>. '
                  . 'We also take a small commission on completed sales.',
                    null, false];
        }
    }

    // Greetings
    if (preg_match('/^\s*(hi|hey|hello|good (morning|afternoon|evening)|yo|howdy)\b/i', $message)) {
        return ['Hello! I can help with buying, selling, orders, delivery and our property '
              . 'listings. What would you like to know?', null, false];
    }
    if (preg_match('/\b(thanks|thank you|thx|asante|appreciate)\b/i', $message)) {
        return ['You are very welcome. Anything else I can help with?', null, false];
    }
    if (preg_match('/\b(bye|goodbye|see you|that\'?s all)\b/i', $message)) {
        return ['Thank you for visiting ' . e(SITE_SHORT) . '. Come back any time — and if you '
              . 'need a person, call ' . e(setting('phone', '')) . '.', null, false];
    }

    // --- FAQ keyword scoring ---------------------------------------------

    $best = null;
    $bestScore = 0.0;

    foreach (all("SELECT id, question, keywords, answer FROM chatbot_faq
                   WHERE status='active' ORDER BY sort, id") as $faq) {

        $score = 0.0;

        // An exact (or near-exact) question match wins outright.
        if ($text === mb_strtolower($faq['question'])) {
            return [$faq['answer'], (int) $faq['id'], false];
        }

        foreach (array_filter(array_map('trim', explode('|', mb_strtolower($faq['keywords'])))) as $kw) {
            if ($kw === '') {
                continue;
            }
            if (str_contains($text, $kw)) {
                // Longer, more specific keywords count for more.
                $score += 1 + (mb_strlen($kw) / 12);
            }
        }

        // Light bonus for words shared with the question itself.
        $qWords = preg_split('/\W+/u', mb_strtolower($faq['question']), -1, PREG_SPLIT_NO_EMPTY);
        $tWords = preg_split('/\W+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        $common = array_intersect(
            array_filter($qWords, fn($w) => mb_strlen($w) > 3),
            array_filter($tWords, fn($w) => mb_strlen($w) > 3)
        );
        $score += count($common) * 0.4;

        if ($score > $bestScore) {
            $bestScore = $score;
            $best      = $faq;
        }
    }

    if ($best && $bestScore >= 1.2) {
        return [$best['answer'], (int) $best['id'], false];
    }

    // --- optional AI fallback --------------------------------------------

    if (setting('chatbot_ai_enabled', '0') === '1' && setting('chatbot_ai_key')) {
        $ai = ask_ai($message);
        if ($ai !== null) {
            return [$ai, null, false];
        }
    }

    return [setting('chatbot_fallback',
            'I do not have an answer for that one yet. Please leave your email and our team '
          . 'will get back to you.'), null, true];
}

/**
 * Ask Claude for an answer, grounded in the FAQ book and site facts.
 * Returns null on any failure so the caller falls back cleanly.
 */
function ask_ai(string $message): ?string
{
    $key   = (string) setting('chatbot_ai_key', '');
    $model = (string) setting('chatbot_ai_model', 'claude-haiku-5-5');
    if ($key === '' || !function_exists('curl_init')) {
        return null;
    }

    /*
     * A ceiling on paid calls per day. Once it is reached the chatbot falls
     * back to the answer book and the hand-off form, so a busy day — or
     * somebody being a nuisance — cannot run up an unexpected bill.
     */
    $cap   = max(0, (int) setting('chatbot_ai_daily_cap', '200'));
    $today = 'chatbot_ai_calls_' . date('Y-m-d');
    $used  = (int) setting($today, '0');

    if ($cap > 0 && $used >= $cap) {
        return null;
    }
    setting_set($today, (string) ($used + 1));

    if ($used === 0) {
        // First call of the day: clear the counters from previous days.
        q("DELETE FROM settings WHERE skey LIKE 'chatbot_ai_calls_%' AND skey <> ?", [$today]);
    }

    // Ground the model in what the site actually says.
    $facts = "COMPANY: " . SITE_NAME . " (" . setting('company_legal', '') . ")\n"
           . "ADDRESS: " . address_inline() . "\n"
           . "PHONE: " . setting('phone', '') . ' / ' . setting('phone_alt', '') . "\n"
           . "EMAIL: " . setting('email', '') . "\n"
           . "HOURS: " . setting('open_hours', '') . "\n"
           . (map_enabled() ? "DIRECTIONS: there is a map on the contact page; "
                            . "turn-by-turn link " . map_directions_url() . "\n" : '')
           . "\n";

    $facts .= "REAL ESTATE LISTINGS:\n";
    foreach (all("SELECT title, subtitle, property_kind, city, listing_type
                    FROM properties WHERE status='active' ORDER BY featured DESC, sort") as $pr) {
        $facts .= "- {$pr['title']} ({$pr['property_kind']}, {$pr['city']}, "
                . ($pr['listing_type'] === 'rent' ? 'to let' : 'for sale') . "): {$pr['subtitle']}\n";
    }
    if (subs_enabled() && active_packages()) {
        $facts .= "\nSELLER PACKAGES (buying is free; these are for sellers only):\n";
        foreach (active_packages() as $pk) {
            $facts .= "- {$pk['name']}: " . money($pk['price_monthly']) . '/month, '
                    . money($pk['price_quarterly']) . '/quarter, '
                    . money($pk['price_yearly']) . '/year; ' . package_limit_label($pk)
                    . ($pk['tagline'] ? " - {$pk['tagline']}" : '') . "\n";
        }
        $facts .= "A shop trades only while its subscription is paid up; when it lapses the "
                . "listings come off the marketplace until it is renewed, and nothing is "
                . "deleted.\n";
    }

    $facts .= "\nSERVICE DIVISIONS:\n";
    foreach (all("SELECT title, subtitle FROM pages WHERE kind='service' AND status='active' ORDER BY sort") as $s) {
        $facts .= "- {$s['title']}: {$s['subtitle']}\n";
    }
    $facts .= "\nMARKETPLACE CATEGORIES:\n";
    foreach (all("SELECT name FROM categories WHERE status='active' ORDER BY sort") as $c) {
        $facts .= "- {$c['name']}\n";
    }
    $facts .= "\nKNOWN ANSWERS:\n";
    foreach (all("SELECT question, answer FROM chatbot_faq WHERE status='active' ORDER BY sort LIMIT 25") as $f) {
        $facts .= "Q: {$f['question']}\nA: " . strip_tags($f['answer']) . "\n\n";
    }

    $system = "You are the customer-support assistant for the " . SITE_SHORT . " marketplace "
            . "website. Answer only from the reference material below. If the answer is not "
            . "there, say you are not sure and point the visitor to "
            . setting('email', '') . " or " . setting('phone', '') . ". "
            . "Be brief — two or three sentences. Plain, warm, professional English. "
            . "You may use <strong> and <a href> but no other HTML. Never invent prices, "
            . "stock levels, delivery dates or policies.\n\n"
            . "REFERENCE MATERIAL\n==================\n" . $facts;

    $payload = [
        'model'      => $model,
        'max_tokens' => 400,
        'system'     => $system,
        'messages'   => [['role' => 'user', 'content' => $message]],
    ];

    $ch = curl_init('https://api.anthropic.com/v1/messages');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'x-api-key: ' . $key,
            'anthropic-version: 2023-06-01',
        ],
        CURLOPT_POSTFIELDS     => json_encode($payload),
    ]);

    $res  = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($res === false || $code !== 200) {
        error_log('chatbot AI: HTTP ' . $code . ' ' . $err . ' ' . substr((string) $res, 0, 300));
        return null;
    }

    $data = json_decode($res, true);
    $text = $data['content'][0]['text'] ?? null;
    if (!$text) {
        return null;
    }

    // Allow only the two tags we asked for.
    return strip_tags(trim($text), '<strong><a><br><em>');
}
