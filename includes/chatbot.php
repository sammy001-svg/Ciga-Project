<?php
/**
 * Chatbot widget markup. Included from the footer on every public page.
 * Behaviour lives in assets/js/chatbot.js; answers come from api/chat.php.
 */

if (setting('chatbot_enabled', '1') !== '1') {
    return;
}

$botName  = setting('chatbot_name', 'CIGA Assistant');
$greeting = setting('chatbot_greeting', 'Hello! How can I help you today?');

// Up to six starter questions, taken from the answer book.
$quick = all("SELECT question FROM chatbot_faq
               WHERE status='active' AND quick_reply=1
               ORDER BY sort, id LIMIT 6");
?>

<button class="chat-launch" id="chatLaunch" type="button" aria-controls="chatPanel" aria-expanded="false">
  <i class="fa fa-comments"></i>
  <span>Need help?</span>
  <span class="dot" aria-hidden="true"></span>
</button>

<section class="chat-panel" id="chatPanel" role="dialog" aria-modal="false"
         aria-label="Chat with <?= e($botName) ?>">

  <header class="chat-head">
    <span class="chat-ava"><i class="fa fa-headphones"></i></span>
    <div>
      <strong><?= e($botName) ?></strong>
      <small>Online — we usually reply instantly</small>
    </div>
    <button class="chat-close" id="chatClose" type="button" aria-label="Close the chat">&times;</button>
  </header>

  <div class="chat-body" id="chatBody" aria-live="polite" aria-atomic="false">
    <div class="msg msg-bot">
      <span class="msg-ava"><i class="fa fa-comment-o"></i></span>
      <div>
        <div class="bubble"><?= nl2br(e($greeting)) ?></div>
        <div class="msg-time">Just now</div>
      </div>
    </div>
  </div>

  <?php if ($quick): ?>
    <div class="quick-replies" id="chatQuick">
      <?php foreach ($quick as $qr): ?>
        <button type="button" data-q="<?= e($qr['question']) ?>"><?= e($qr['question']) ?></button>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <footer class="chat-foot">
    <form class="chat-form" id="chatForm" autocomplete="off">
      <label class="sr-only" for="chatInput">Your message</label>
      <input id="chatInput" name="message" placeholder="Type your question…" maxlength="500" required>
      <button class="chat-send" type="submit" aria-label="Send">
        <i class="fa fa-paper-plane"></i>
      </button>
    </form>
    <p class="chat-note">
      Prefer a person? Call <?= e(setting('phone', '')) ?> or
      <a href="<?= e(url('contact.php')) ?>">send us a message</a>.
    </p>
  </footer>
</section>
