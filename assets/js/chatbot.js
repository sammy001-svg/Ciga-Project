/* ==========================================================================
   CIGA Africa Marketplace — chat widget
   Talks to api/chat.php. Keeps the conversation token in sessionStorage so a
   visitor's thread survives page changes.
   ========================================================================== */
(function () {
  'use strict';

  var launch = document.getElementById('chatLaunch');
  var panel  = document.getElementById('chatPanel');
  if (!launch || !panel) return;

  var body   = document.getElementById('chatBody');
  var form   = document.getElementById('chatForm');
  var input  = document.getElementById('chatInput');
  var quick  = document.getElementById('chatQuick');
  var closeB = document.getElementById('chatClose');

  var base   = (window.CIGA && window.CIGA.base) || '';
  var KEY    = 'ciga_chat_token';
  var busy   = false;

  /* ------------------------------------------------------------ open/close */

  function open() {
    panel.classList.add('open');
    launch.setAttribute('aria-expanded', 'true');
    launch.style.display = 'none';
    setTimeout(function () { input && input.focus(); }, 280);
    scrollDown();
  }

  function close() {
    panel.classList.remove('open');
    launch.setAttribute('aria-expanded', 'false');
    launch.style.display = '';
  }

  launch.addEventListener('click', open);
  if (closeB) closeB.addEventListener('click', close);

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && panel.classList.contains('open')) close();
  });

  // Open automatically the first time, after a short pause.
  if (!sessionStorage.getItem('ciga_chat_seen')) {
    setTimeout(function () {
      sessionStorage.setItem('ciga_chat_seen', '1');
      if (!panel.classList.contains('open') && window.innerWidth > 767) open();
    }, 12000);
  }

  /* -------------------------------------------------------------- messages */

  function scrollDown() {
    if (body) body.scrollTop = body.scrollHeight;
  }

  function timeNow() {
    var d = new Date();
    var h = d.getHours(), m = String(d.getMinutes()).padStart(2, '0');
    var ap = h >= 12 ? 'pm' : 'am';
    h = h % 12 || 12;
    return h + ':' + m + ap;
  }

  function escapeText(s) {
    var div = document.createElement('div');
    div.textContent = s;
    return div.innerHTML;
  }

  /** Add a bubble. `html` is trusted only for bot replies from our own API. */
  function addMessage(text, who, isHtml) {
    var row = document.createElement('div');
    row.className = 'msg msg-' + who;

    var ava = document.createElement('span');
    ava.className = 'msg-ava';
    ava.innerHTML = who === 'user'
      ? '<i class="fa fa-user"></i>'
      : '<i class="fa fa-comment-o"></i>';

    var col = document.createElement('div');

    var bubble = document.createElement('div');
    bubble.className = 'bubble';
    if (isHtml) {
      bubble.innerHTML = text;
    } else {
      bubble.innerHTML = escapeText(text).replace(/\n/g, '<br>');
    }

    var time = document.createElement('div');
    time.className = 'msg-time';
    time.textContent = timeNow();

    col.appendChild(bubble);
    col.appendChild(time);
    row.appendChild(ava);
    row.appendChild(col);
    body.appendChild(row);
    scrollDown();
    return row;
  }

  function showTyping() {
    var row = document.createElement('div');
    row.className = 'msg msg-bot';
    row.id = 'chatTyping';
    row.innerHTML = '<span class="msg-ava"><i class="fa fa-comment-o"></i></span>'
                  + '<div class="bubble typing"><span></span><span></span><span></span></div>';
    body.appendChild(row);
    scrollDown();
  }

  function hideTyping() {
    var t = document.getElementById('chatTyping');
    if (t) t.remove();
  }

  /* ------------------------------------------------------------ hand-off */

  function offerHandoff() {
    if (document.getElementById('chatHandoff')) return;

    var row = document.createElement('div');
    row.className = 'msg msg-bot';
    row.id = 'chatHandoff';
    row.innerHTML =
      '<span class="msg-ava"><i class="fa fa-user-o"></i></span>' +
      '<div><div class="bubble">' +
        '<p style="margin-bottom:.6em">Leave your details and a member of our team will reply:</p>' +
        '<form id="handoffForm" autocomplete="on">' +
          '<input name="name" placeholder="Your name" required ' +
            'style="width:100%;margin-bottom:6px;padding:.5rem .7rem;border:1px solid #e4e9e4;' +
            'border-radius:6px;font-size:.85rem">' +
          '<input name="email" type="email" placeholder="Your email" required ' +
            'style="width:100%;margin-bottom:6px;padding:.5rem .7rem;border:1px solid #e4e9e4;' +
            'border-radius:6px;font-size:.85rem">' +
          '<input name="phone" placeholder="Phone (optional)" ' +
            'style="width:100%;margin-bottom:8px;padding:.5rem .7rem;border:1px solid #e4e9e4;' +
            'border-radius:6px;font-size:.85rem">' +
          '<button class="btn btn-sm btn-block" type="submit">Send to the team</button>' +
        '</form>' +
      '</div></div>';
    body.appendChild(row);
    scrollDown();

    var hf = document.getElementById('handoffForm');
    hf.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var fd = new FormData(hf);
      fd.append('_token', (window.CIGA && window.CIGA.token) || '');
      fd.append('source', 'chatbot');
      fd.append('message', lastQuestion || 'Chat enquiry');
      fd.append('subject', 'Chatbot enquiry');

      hf.querySelector('button').disabled = true;

      fetch(base + '/api/inquiry.php', { method: 'POST', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          row.remove();
          addMessage(d && d.ok
            ? 'Thank you — your message is with our team and we will reply by email shortly.'
            : 'Sorry, that did not go through. Please email ' +
              '<a href="mailto:info@cig-africa.com">info@cig-africa.com</a> instead.',
            'bot', true);
        })
        .catch(function () {
          row.remove();
          addMessage('Sorry, that did not go through. Please use our ' +
            '<a href="' + base + '/contact.php">contact page</a>.', 'bot', true);
        });
    });
  }

  /* -------------------------------------------------------------- sending */

  var lastQuestion = '';

  function send(message) {
    if (busy || !message.trim()) return;
    busy = true;
    lastQuestion = message;

    addMessage(message, 'user', false);
    if (quick) quick.innerHTML = '';
    showTyping();

    fetch(base + '/api/chat.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        message: message,
        token: sessionStorage.getItem(KEY) || '',
        page: location.pathname
      })
    })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        hideTyping();
        if (d.token) sessionStorage.setItem(KEY, d.token);
        addMessage(d.reply || 'Sorry, I did not catch that.', 'bot', true);

        if (d.handoff) setTimeout(offerHandoff, 500);

        if (quick && d.quick && d.quick.length) {
          d.quick.forEach(function (qText) {
            var b = document.createElement('button');
            b.type = 'button';
            b.textContent = qText;
            b.setAttribute('data-q', qText);
            quick.appendChild(b);
          });
        }
      })
      .catch(function () {
        hideTyping();
        addMessage('I cannot reach the server just now. Please call ' +
          '<strong>+231 886 514 348</strong> or use our ' +
          '<a href="' + base + '/contact.php">contact page</a>.', 'bot', true);
      })
      .finally(function () { busy = false; });
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var v = input.value;
    input.value = '';
    send(v);
  });

  // Quick-reply chips (delegated, because they are replaced after each turn).
  document.addEventListener('click', function (e) {
    var b = e.target.closest('#chatQuick button[data-q]');
    if (b) send(b.getAttribute('data-q'));
  });
})();
