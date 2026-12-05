<?php
/**
 * Chatbot: greeting and fallback wording, the answer book, the optional AI
 * fallback, and the transcripts of what visitors have asked.
 */

require __DIR__ . '/_nav.php';

if (is_post()) {
    csrf_check();

    switch (input('action')) {

        /* ------------------------------------------------- widget settings */
        case 'settings':
            foreach ([
                'chatbot_enabled'  => input('chatbot_enabled') === '1' ? '1' : '0',
                'chatbot_name'     => mb_substr(input('chatbot_name'), 0, 60),
                'chatbot_greeting' => mb_substr(input('chatbot_greeting'), 0, 1000),
                'chatbot_fallback' => mb_substr(input('chatbot_fallback'), 0, 1000),
                'chatbot_rate_limit' => (string) max(5, min(200, (int) input('chatbot_rate_limit', 30))),
            ] as $k => $v) {
                setting_set($k, $v);
            }
            log_activity('settings_save', 'Updated the chatbot settings');
            flash('The chatbot settings have been saved.', 'success');
            break;

        /* ------------------------------------------------------ AI settings */
        case 'ai':
            setting_set('chatbot_ai_enabled', input('chatbot_ai_enabled') === '1' ? '1' : '0');
            setting_set('chatbot_ai_model', mb_substr(input('chatbot_ai_model'), 0, 80));
            setting_set('chatbot_ai_daily_cap',
                        (string) max(0, min(5000, (int) input('chatbot_ai_daily_cap', 200))));
            // Only overwrite the key when a new one is typed in.
            if (trim(input('chatbot_ai_key')) !== '') {
                setting_set('chatbot_ai_key', trim(input('chatbot_ai_key')));
            }
            if (input('clear_key') === '1') {
                setting_set('chatbot_ai_key', '');
                setting_set('chatbot_ai_enabled', '0');
            }
            flash('The AI fallback settings have been saved.', 'success');
            break;

        /* -------------------------------------------------------- one answer */
        case 'save_faq':
            $id       = (int) input('faq_id');
            $question = mb_substr(input('question'), 0, 255);
            $answer   = mb_substr(input('answer'), 0, 6000);
            $keywords = mb_substr(input('keywords'), 0, 500);

            if (mb_strlen(trim($question)) < 4 || mb_strlen(trim($answer)) < 4) {
                flash('An answer needs both a question and the reply.', 'error');
                break;
            }
            if (trim($keywords) === '') {
                flash('Add at least one keyword, so the bot knows when to use this answer.', 'error');
                break;
            }

            $data = [
                'question'    => trim($question),
                'keywords'    => strtolower(trim($keywords)),
                'answer'      => trim($answer),
                'quick_reply' => input('quick_reply') === '1' ? 1 : 0,
                'sort'        => (int) input('sort'),
                'status'      => input('status') === 'disabled' ? 'disabled' : 'active',
            ];

            if ($id) {
                update('chatbot_faq', $data, 'id=?', [$id]);
                flash('That answer has been saved.', 'success');
            } else {
                insert('chatbot_faq', $data);
                flash('The new answer has been added to the bot.', 'success');
            }
            break;

        case 'toggle_faq':
            $f = one('SELECT * FROM chatbot_faq WHERE id=?', [(int) input('faq_id')]);
            if ($f) {
                update('chatbot_faq',
                       ['status' => $f['status'] === 'active' ? 'disabled' : 'active'],
                       'id=?', [$f['id']]);
                flash('That answer is now '
                    . ($f['status'] === 'active' ? 'switched off' : 'switched on') . '.', 'success');
            }
            break;

        case 'delete_faq':
            q('DELETE FROM chatbot_faq WHERE id=?', [(int) input('faq_id')]);
            flash('That answer has been deleted.', 'success');
            break;

        case 'delete_session':
            q('DELETE FROM chat_sessions WHERE id=?', [(int) input('session_id')]);
            flash('That conversation has been deleted.', 'success');
            break;
    }

    redirect('admin/chatbot.php' . (input('tab') ? '?tab=' . urlencode(input('tab')) : ''));
}

$tab    = input('tab') ?: 'answers';
$editId = (int) input('edit');
$edit   = $editId ? one('SELECT * FROM chatbot_faq WHERE id=?', [$editId]) : null;

$faqs = all('SELECT * FROM chatbot_faq ORDER BY sort, id');

/* The questions the bot could not answer — the most useful list on this page. */
$unanswered = all(
    "SELECT m.message, COUNT(*) AS n, MAX(m.created_at) AS last_asked
       FROM chat_messages m
      WHERE m.sender='user'
        AND NOT EXISTS (
              SELECT 1 FROM chat_messages b
               WHERE b.session_id = m.session_id
                 AND b.sender='bot' AND b.id = m.id + 1
                 AND b.matched_faq IS NOT NULL)
      GROUP BY m.message
      ORDER BY n DESC, last_asked DESC
      LIMIT 25"
);

$sessions = all(
    "SELECT s.*, COUNT(m.id) AS messages, MAX(m.created_at) AS last_at
       FROM chat_sessions s LEFT JOIN chat_messages m ON m.session_id=s.id
      GROUP BY s.id ORDER BY s.id DESC LIMIT 30"
);

$viewSession = (int) input('session');
$transcript  = $viewSession
    ? all('SELECT * FROM chat_messages WHERE session_id=? ORDER BY id', [$viewSession])
    : [];

$stats = [
    'sessions' => (int) val('SELECT COUNT(*) FROM chat_sessions', [], 0),
    'messages' => (int) val("SELECT COUNT(*) FROM chat_messages WHERE sender='user'", [], 0),
    'answered' => (int) val('SELECT COALESCE(SUM(hits),0) FROM chatbot_faq', [], 0),
    'handoffs' => (int) val("SELECT COUNT(*) FROM inquiries WHERE source='chatbot'", [], 0),
];

$dashTitle = 'Chatbot';
$dashSub   = setting('chatbot_enabled', '1') === '1'
           ? 'Switched on and answering visitors'
           : 'Currently switched off';

require __DIR__ . '/../includes/dash-header.php';
?>

<div class="tiles">
  <div class="tile">
    <span class="tile-icon"><i class="fa fa-comments-o"></i></span>
    <span>
      <span class="tile-value"><?= number_format($stats['sessions']) ?></span>
      <span class="tile-label">Conversations</span>
    </span>
  </div>
  <div class="tile tile-info">
    <span class="tile-icon"><i class="fa fa-question-circle-o"></i></span>
    <span>
      <span class="tile-value"><?= number_format($stats['messages']) ?></span>
      <span class="tile-label">Questions asked</span>
    </span>
  </div>
  <div class="tile">
    <span class="tile-icon"><i class="fa fa-check-circle"></i></span>
    <span>
      <span class="tile-value"><?= number_format($stats['answered']) ?></span>
      <span class="tile-label">Answered from the book</span>
    </span>
  </div>
  <div class="tile tile-gold">
    <span class="tile-icon"><i class="fa fa-user-o"></i></span>
    <span>
      <span class="tile-value"><?= number_format($stats['handoffs']) ?></span>
      <span class="tile-label">Passed to the team</span>
    </span>
  </div>
</div>

<div class="dash-tabs">
  <?php foreach ([
      'answers'    => 'Answer book',
      'gaps'       => 'Questions it could not answer',
      'transcripts'=> 'Conversations',
      'settings'   => 'Settings',
  ] as $k => $label): ?>
    <a class="<?= $tab === $k ? 'active' : '' ?>"
       href="<?= e(url('admin/chatbot.php?tab=' . $k)) ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
</div>

<?php /* ===================================================== answer book */ ?>
<?php if ($tab === 'answers'): ?>
  <div class="dash-grid dash-grid-wide">
    <div>
      <div class="dash-card">
        <div class="dash-card-head">
          <h3>What the bot can answer<small>Keywords are matched against what the visitor
            types, separated by a vertical bar</small></h3>
        </div>

        <?php if ($faqs): ?>
          <div class="dash-card-body flush table-wrap">
            <table class="table">
              <thead>
                <tr><th>Question</th><th>Keywords</th><th class="num">Used</th>
                    <th>Starter</th><th>Status</th><th></th></tr>
              </thead>
              <tbody>
                <?php foreach ($faqs as $f): ?>
                  <tr>
                    <td><strong><?= e($f['question']) ?></strong>
                      <div class="small muted"><?= e(excerpt(strip_tags($f['answer']), 90)) ?></div></td>
                    <td><span class="small muted"><?= e(excerpt(str_replace('|', ' · ', $f['keywords']), 60)) ?></span></td>
                    <td class="num"><?= (int) $f['hits'] ?></td>
                    <td><?= $f['quick_reply']
                          ? '<i class="fa fa-check" style="color:var(--green)" title="Shown as a starter button"></i>'
                          : '<span class="muted">—</span>' ?></td>
                    <td><?= status_badge($f['status']) ?></td>
                    <td>
                      <div class="row-actions">
                        <a class="act" title="Edit"
                           href="<?= e(url('admin/chatbot.php?tab=answers&edit=' . (int) $f['id'])) ?>">
                          <i class="fa fa-pencil"></i></a>
                        <form method="post">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="toggle_faq">
                          <input type="hidden" name="faq_id" value="<?= (int) $f['id'] ?>">
                          <input type="hidden" name="tab" value="answers">
                          <button class="act" type="submit"
                                  title="<?= $f['status'] === 'active' ? 'Switch off' : 'Switch on' ?>">
                            <i class="fa fa-power-off"></i></button>
                        </form>
                        <form method="post" data-confirm="Delete this answer?">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="delete_faq">
                          <input type="hidden" name="faq_id" value="<?= (int) $f['id'] ?>">
                          <input type="hidden" name="tab" value="answers">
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
            <i class="fa fa-comments-o"></i>
            <h4>The answer book is empty</h4>
            <p>Add the questions your customers actually ask, and the bot will answer them
               instantly.</p>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- add / edit an answer -->
    <div>
      <div class="dash-card">
        <div class="dash-card-head">
          <h3><?= $edit ? 'Edit this answer' : 'Add an answer' ?></h3>
          <?php if ($edit): ?>
            <div class="right">
              <a class="btn btn-sm btn-outline"
                 href="<?= e(url('admin/chatbot.php?tab=answers')) ?>">Cancel</a>
            </div>
          <?php endif; ?>
        </div>
        <div class="dash-card-body">
          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_faq">
            <input type="hidden" name="tab" value="answers">
            <?php if ($edit): ?>
              <input type="hidden" name="faq_id" value="<?= (int) $edit['id'] ?>">
            <?php endif; ?>

            <div class="field">
              <label for="question">The question</label>
              <input id="question" name="question" required maxlength="255"
                     value="<?= e($edit['question'] ?? '') ?>"
                     placeholder="How do I sell on the marketplace?">
            </div>

            <div class="field">
              <label for="keywords">Keywords that should trigger it</label>
              <textarea id="keywords" name="keywords" required style="min-height:80px"
                        placeholder="sell|become a seller|vendor|post product"><?= e($edit['keywords'] ?? '') ?></textarea>
              <p class="hint">Separate each one with <code>|</code>. Use the words a customer
                 would type, not formal wording.</p>
            </div>

            <div class="field">
              <label for="answer">The answer</label>
              <textarea id="answer" name="answer" required style="min-height:150px"
                        placeholder="Write it the way you would say it on the phone."><?= e($edit['answer'] ?? '') ?></textarea>
              <p class="hint">You may use <code>&lt;strong&gt;</code> and links.</p>
            </div>

            <div class="field-row">
              <div class="field">
                <label for="sort">Order</label>
                <input id="sort" name="sort" type="number"
                       value="<?= (int) ($edit['sort'] ?? count($faqs) + 1) ?>">
              </div>
              <div class="field">
                <label for="status">Status</label>
                <select id="status" name="status">
                  <option value="active" <?= ($edit['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>
                    Switched on</option>
                  <option value="disabled" <?= ($edit['status'] ?? '') === 'disabled' ? 'selected' : '' ?>>
                    Switched off</option>
                </select>
              </div>
            </div>

            <label class="check mb-2">
              <input type="checkbox" name="quick_reply" value="1"
                     <?= !empty($edit['quick_reply']) ? 'checked' : '' ?>>
              <span>Offer this as a starter button when the chat opens</span>
            </label>

            <button class="btn btn-block" type="submit">
              <i class="fa fa-<?= $edit ? 'save' : 'plus' ?>"></i>
              <?= $edit ? 'Save the answer' : 'Add the answer' ?>
            </button>
          </form>
        </div>
      </div>
    </div>
  </div>

<?php /* ========================================================== gaps */ ?>
<?php elseif ($tab === 'gaps'): ?>
  <div class="dash-card">
    <div class="dash-card-head">
      <h3>Questions the bot could not answer<small>The quickest way to improve it: pick one,
        then add it to the answer book</small></h3>
    </div>

    <?php if ($unanswered): ?>
      <div class="dash-card-body flush table-wrap">
        <table class="table">
          <thead>
            <tr><th>What the visitor typed</th><th class="num">Times asked</th>
                <th>Last asked</th><th></th></tr>
          </thead>
          <tbody>
            <?php foreach ($unanswered as $u): ?>
              <tr>
                <td><strong><?= e($u['message']) ?></strong></td>
                <td class="num"><?= (int) $u['n'] ?></td>
                <td><span class="small"><?= e(time_ago($u['last_asked'])) ?></span></td>
                <td>
                  <a class="btn btn-sm btn-outline"
                     href="<?= e(url('admin/chatbot.php?tab=answers')) ?>">
                    <i class="fa fa-plus"></i> Write an answer
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="dash-card-foot">
        <span class="small muted">
          <i class="fa fa-lightbulb-o"></i>
          A question appearing here more than once or twice is worth adding to the book.
        </span>
      </div>
    <?php else: ?>
      <div class="dash-empty">
        <i class="fa fa-check-circle"></i>
        <h4>Nothing unanswered</h4>
        <p>Either the bot has handled everything it has been asked, or no one has used it yet.</p>
      </div>
    <?php endif; ?>
  </div>

<?php /* =================================================== transcripts */ ?>
<?php elseif ($tab === 'transcripts'): ?>
  <div class="dash-grid dash-grid-wide">
    <div>
      <div class="dash-card">
        <div class="dash-card-head"><h3>Recent conversations</h3></div>

        <?php if ($sessions): ?>
          <div class="dash-card-body flush table-wrap">
            <table class="table">
              <thead>
                <tr><th>Visitor</th><th>Page</th><th class="num">Messages</th>
                    <th>Started</th><th></th></tr>
              </thead>
              <tbody>
                <?php foreach ($sessions as $s): ?>
                  <tr<?= $viewSession === (int) $s['id'] ? ' style="background:var(--bg-soft)"' : '' ?>>
                    <td><strong><?= e($s['name'] ?: 'Guest') ?></strong>
                      <div class="small muted"><?= e($s['email'] ?: $s['ip']) ?></div></td>
                    <td><span class="small muted"><?= e(excerpt($s['page'] ?: '/', 28)) ?></span></td>
                    <td class="num"><?= (int) $s['messages'] ?></td>
                    <td><span class="small"><?= e(time_ago($s['created_at'])) ?></span></td>
                    <td>
                      <div class="row-actions">
                        <a class="act" title="Read the conversation"
                           href="<?= e(url('admin/chatbot.php?tab=transcripts&session=' . (int) $s['id'])) ?>">
                          <i class="fa fa-eye"></i></a>
                        <form method="post" data-confirm="Delete this conversation?">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="delete_session">
                          <input type="hidden" name="session_id" value="<?= (int) $s['id'] ?>">
                          <input type="hidden" name="tab" value="transcripts">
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
            <i class="fa fa-comments-o"></i>
            <h4>No conversations yet</h4>
            <p>Every chat is kept here so you can see what visitors ask.</p>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <div>
      <div class="dash-card">
        <div class="dash-card-head">
          <h3><?= $transcript ? 'The conversation' : 'Pick a conversation' ?></h3>
        </div>
        <div class="dash-card-body" style="background:var(--bg-soft);max-height:620px;
                                            overflow-y:auto">
          <?php if ($transcript): ?>
            <?php foreach ($transcript as $m): ?>
              <div class="msg msg-<?= $m['sender'] === 'user' ? 'user' : 'bot' ?>">
                <span class="msg-ava">
                  <i class="fa fa-<?= $m['sender'] === 'user' ? 'user' : 'comment-o' ?>"></i>
                </span>
                <div>
                  <div class="bubble">
                    <?= $m['sender'] === 'user' ? nl2br(e($m['message']))
                        : strip_tags($m['message'], '<strong><a><br><em><ul><li><p>') ?>
                  </div>
                  <div class="msg-time">
                    <?= e(datetime_nice($m['created_at'])) ?>
                    <?php if ($m['matched_faq']): ?>
                      · from the answer book
                    <?php elseif ($m['sender'] === 'bot'): ?>
                      · no match found
                    <?php endif; ?>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          <?php else: ?>
            <p class="muted small" style="margin:0">Choose a conversation on the left to read it
               here.</p>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

<?php /* ====================================================== settings */ ?>
<?php else: ?>
  <div class="dash-grid dash-grid-2">
    <div class="dash-card">
      <div class="dash-card-head"><h3>The chat widget</h3></div>
      <div class="dash-card-body">
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="settings">
          <input type="hidden" name="tab" value="settings">

          <label class="check mb-3">
            <input type="checkbox" name="chatbot_enabled" value="1"
                   <?= setting('chatbot_enabled', '1') === '1' ? 'checked' : '' ?>>
            <span><strong>Show the chat widget on the website</strong><br>
              <span class="small muted">Unticking this hides it from every page at once.</span></span>
          </label>

          <div class="field">
            <label for="chatbot_name">What the assistant is called</label>
            <input id="chatbot_name" name="chatbot_name" maxlength="60"
                   value="<?= e(setting('chatbot_name', 'CIGA Assistant')) ?>">
          </div>

          <div class="field">
            <label for="chatbot_greeting">Opening message</label>
            <textarea id="chatbot_greeting" name="chatbot_greeting"
                      style="min-height:110px"><?= e(setting('chatbot_greeting', '')) ?></textarea>
            <p class="hint">The first thing a visitor sees when the chat opens.</p>
          </div>

          <div class="field">
            <label for="chatbot_fallback">When it has no answer</label>
            <textarea id="chatbot_fallback" name="chatbot_fallback"
                      style="min-height:110px"><?= e(setting('chatbot_fallback', '')) ?></textarea>
            <p class="hint">After this message the visitor is offered a form so your team can
               follow up — those arrive under <strong>Enquiries</strong>.</p>
          </div>

          <div class="field">
            <label for="chatbot_rate_limit">Most questions from one visitor per 10 minutes</label>
            <input id="chatbot_rate_limit" name="chatbot_rate_limit" type="number"
                   min="5" max="200" step="1"
                   value="<?= (int) setting('chatbot_rate_limit', '30') ?>">
            <p class="hint">Stops one person flooding the chat. A real conversation never
               comes close to 30 — raise it only if genuine visitors complain.</p>
          </div>

          <button class="btn btn-block" type="submit">
            <i class="fa fa-save"></i> Save the widget settings
          </button>
        </form>
      </div>
    </div>

    <div class="dash-card">
      <div class="dash-card-head">
        <h3>AI fallback<small>Optional — only used when the answer book has no match</small></h3>
      </div>
      <div class="dash-card-body">

        <div class="alert alert-info">
          <i class="fa fa-info-circle"></i>
          <span>Without this, an unmatched question gets your fallback message and the hand-off
                form, which is free and works well. Switch this on and unmatched questions are
                instead sent to Claude, answered from your own page content and answer book.
                Each message costs a small amount on your API account.</span>
        </div>

        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="ai">
          <input type="hidden" name="tab" value="settings">

          <label class="check mb-3">
            <input type="checkbox" name="chatbot_ai_enabled" value="1"
                   <?= setting('chatbot_ai_enabled', '0') === '1' ? 'checked' : '' ?>>
            <span><strong>Use AI for questions the answer book cannot handle</strong></span>
          </label>

          <div class="field">
            <label for="chatbot_ai_key">API key</label>
            <input id="chatbot_ai_key" name="chatbot_ai_key" type="password"
                   autocomplete="new-password"
                   placeholder="<?= setting('chatbot_ai_key') ? 'A key is saved — type a new one to replace it' : 'sk-ant-…' ?>">
            <p class="hint">Get one from console.anthropic.com. It is stored in your own
               database and never shown on the website.</p>
          </div>

          <div class="field">
            <label for="chatbot_ai_model">Model</label>
            <select id="chatbot_ai_model" name="chatbot_ai_model">
              <?php foreach ([
                  'claude-haiku-5-5'  => 'Claude Haiku 5.5 — fastest and cheapest',
                  'claude-sonnet-5-5' => 'Claude Sonnet 5.5 — stronger answers',
              ] as $m => $label): ?>
                <option value="<?= e($m) ?>"
                  <?= setting('chatbot_ai_model', 'claude-haiku-5-5') === $m ? 'selected' : '' ?>>
                  <?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="field">
            <label for="chatbot_ai_daily_cap">Most paid AI answers per day</label>
            <input id="chatbot_ai_daily_cap" name="chatbot_ai_daily_cap" type="number"
                   min="0" max="5000" step="10"
                   value="<?= (int) setting('chatbot_ai_daily_cap', '200') ?>">
            <p class="hint">
              A ceiling on what the AI can cost you in one day. Once it is reached the chatbot
              goes back to the answer book and the hand-off form until midnight.
              <?php $usedToday = (int) setting('chatbot_ai_calls_' . date('Y-m-d'), '0'); ?>
              <?php if ($usedToday): ?>
                <br><strong><?= $usedToday ?></strong> used so far today.
              <?php endif; ?>
            </p>
          </div>

          <button class="btn btn-block" type="submit">
            <i class="fa fa-save"></i> Save the AI settings
          </button>

          <?php if (setting('chatbot_ai_key')): ?>
            <label class="check mt-3">
              <input type="checkbox" name="clear_key" value="1">
              <span>Remove the saved key and switch AI off</span>
            </label>
          <?php endif; ?>
        </form>

        <hr style="margin:1.5rem 0">

        <p class="small muted" style="margin:0">
          <i class="fa fa-shield"></i>
          The AI is told to answer only from your own pages and answer book, and to send the
          visitor to <?= e(setting('email', '')) ?> when it is unsure — so it will not invent
          prices, stock levels or policies.
        </p>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/dash-footer.php'; ?>
