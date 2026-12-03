<?php
/**
 * Enquiries from the contact form and the chatbot hand-off, with replies.
 */

require __DIR__ . '/_nav.php';

if (is_post()) {
    csrf_check();

    $id = (int) input('id');
    $q  = $id ? one('SELECT * FROM inquiries WHERE id=?', [$id]) : null;

    if (!$q) {
        flash('We could not find that enquiry.', 'error');

    } else {
        switch (input('action')) {

            case 'reply':
                $reply = mb_substr(input('reply'), 0, 6000);
                if (mb_strlen(trim($reply)) < 5) {
                    flash('Write a reply before sending it.', 'error');
                    break;
                }

                $sent = send_mail(
                    $q['email'],
                    'Re: ' . ($q['subject'] ?: 'Your enquiry') . ' — ' . SITE_SHORT,
                    '<p>Hello ' . e($q['name'] ?: 'there') . ',</p>'
                    . '<p>Thank you for getting in touch. Here is our reply:</p>'
                    . '<blockquote style="border-left:3px solid #09a223;padding-left:12px;'
                    . 'color:#333">' . nl2br(e($reply)) . '</blockquote>'
                    . '<p style="color:#888;font-size:13px">Your original message:<br>'
                    . nl2br(e(excerpt($q['message'], 400))) . '</p>'
                );

                update('inquiries', [
                    'reply'  => $reply,
                    'status' => 'replied',
                ], 'id=?', [$id]);

                flash($sent
                    ? 'Your reply has been emailed to ' . $q['email'] . '.'
                    : 'The reply was saved, but the email could not be sent. Check the mail '
                      . 'settings on your hosting and contact them directly.',
                    $sent ? 'success' : 'warn');
                break;

            case 'close':
                update('inquiries', ['status' => 'closed'], 'id=?', [$id]);
                flash('That enquiry has been closed.', 'success');
                break;

            case 'reopen':
                update('inquiries', ['status' => 'new'], 'id=?', [$id]);
                flash('That enquiry is open again.', 'success');
                break;

            case 'delete':
                q('DELETE FROM inquiries WHERE id=?', [$id]);
                flash('That enquiry has been deleted.', 'success');
                break;
        }
    }

    redirect('admin/inquiries.php' . (input('status') ? '?status=' . urlencode(input('status')) : ''));
}

$status = input('status');
$source = input('source');
$page   = max(1, (int) input('page', 1));
$per    = 20;

$where  = ['1=1'];
$params = [];

if (in_array($status, ['new', 'replied', 'closed'], true)) {
    $where[]  = 'status = ?';
    $params[] = $status;
}
if (in_array($source, ['contact', 'chatbot'], true)) {
    $where[]  = 'source = ?';
    $params[] = $source;
}

$base  = ' FROM inquiries WHERE ' . implode(' AND ', $where);
$total = (int) val('SELECT COUNT(*)' . $base, $params, 0);
[$limit, $offset, $pages, $page] = paginate($total, $per, $page);

$rows = all(
    'SELECT *' . $base . " ORDER BY FIELD(status,'new','replied','closed'), id DESC"
    . ' LIMIT ' . $limit . ' OFFSET ' . $offset,
    $params
);

$counts = [];
foreach (all('SELECT status, COUNT(*) n FROM inquiries GROUP BY status') as $c) {
    $counts[$c['status']] = (int) $c['n'];
}
$counts['all'] = array_sum($counts);

$openId = (int) input('open');

$dashTitle = 'Enquiries';
$dashSub   = $total . ' ' . ($total === 1 ? 'message' : 'messages');

require __DIR__ . '/../includes/dash-header.php';
?>

<div class="dash-tabs">
  <?php foreach ([
      ''        => 'All',
      'new'     => 'Needs a reply',
      'replied' => 'Replied',
      'closed'  => 'Closed',
  ] as $key => $label):
      $n = $key === '' ? ($counts['all'] ?? 0) : ($counts[$key] ?? 0);
  ?>
    <a class="<?= $status === $key ? 'active' : '' ?>"
       href="<?= e(url('admin/inquiries.php' . ($key ? '?status=' . $key : ''))) ?>">
      <?= e($label) ?> <span class="n">(<?= $n ?>)</span>
    </a>
  <?php endforeach; ?>

  <span style="flex:1"></span>

  <?php foreach (['' => 'Both sources', 'contact' => 'Contact form',
                  'chatbot' => 'Chatbot'] as $k => $label): ?>
    <a class="<?= $source === $k ? 'active' : '' ?>"
       href="<?= e(url('admin/inquiries.php?' . http_build_query(array_filter(
             ['status' => $status, 'source' => $k])))) ?>">
      <?= e($label) ?></a>
  <?php endforeach; ?>
</div>

<div class="dash-card">
  <div class="dash-card-head">
    <h3>Messages from the website<small>Replies are emailed from
      <?= e(MAIL_FROM) ?></small></h3>
  </div>

  <?php if ($rows): ?>
    <div class="dash-card-body">
      <?php foreach ($rows as $q):
          $isOpen = $openId === (int) $q['id'] || ($openId === 0 && $q['status'] === 'new');
      ?>
        <article style="border:1px solid var(--line);border-radius:var(--radius);
                        margin-bottom:14px;overflow:hidden">

          <div style="padding:14px 16px;background:var(--bg-soft);display:flex;gap:12px;
                      align-items:center;flex-wrap:wrap">
            <span class="avatar"><?= e(strtoupper(mb_substr($q['name'] ?: '?', 0, 1))) ?></span>
            <div style="flex:1;min-width:200px">
              <strong style="color:var(--ink);font-family:var(--head);font-size:.94rem">
                <?= e($q['name'] ?: 'Anonymous') ?>
              </strong>
              <div class="small muted">
                <a href="mailto:<?= e($q['email']) ?>"><?= e($q['email']) ?></a>
                <?php if ($q['phone']): ?> · <?= e($q['phone']) ?><?php endif; ?>
                · <?= e(datetime_nice($q['created_at'])) ?>
              </div>
            </div>
            <span class="badge badge-<?= $q['source'] === 'chatbot' ? 'info' : 'muted' ?>">
              <i class="fa fa-<?= $q['source'] === 'chatbot' ? 'comments-o' : 'envelope-o' ?>"></i>
              <?= e(ucfirst($q['source'])) ?>
            </span>
            <?= status_badge($q['status']) ?>
          </div>

          <div style="padding:16px">
            <?php if ($q['subject']): ?>
              <h4 style="font-size:.95rem;margin-bottom:.5rem"><?= e($q['subject']) ?></h4>
            <?php endif; ?>

            <p style="font-size:.93rem;margin-bottom:1rem"><?= nl2br(e($q['message'])) ?></p>

            <?php if ($q['reply']): ?>
              <div style="background:rgba(9,162,35,.06);border-left:3px solid var(--green);
                          padding:12px 14px;border-radius:0 var(--radius-sm) var(--radius-sm) 0;
                          margin-bottom:1rem">
                <strong class="small" style="color:var(--green);display:block;margin-bottom:.3rem">
                  <i class="fa fa-reply"></i> Our reply
                </strong>
                <p style="margin:0;font-size:.9rem"><?= nl2br(e($q['reply'])) ?></p>
              </div>
            <?php endif; ?>

            <?php if ($isOpen && $q['status'] !== 'closed'): ?>
              <form method="post" class="mb-2">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reply">
                <input type="hidden" name="id" value="<?= (int) $q['id'] ?>">
                <input type="hidden" name="status" value="<?= e($status) ?>">
                <div class="field">
                  <label for="reply<?= (int) $q['id'] ?>">
                    <?= $q['reply'] ? 'Send another reply' : 'Reply by email' ?>
                  </label>
                  <textarea id="reply<?= (int) $q['id'] ?>" name="reply" required
                            style="min-height:110px"
                            placeholder="Your reply is emailed to <?= e($q['email']) ?>."></textarea>
                </div>
                <button class="btn btn-sm" type="submit">
                  <i class="fa fa-paper-plane"></i> Send the reply
                </button>
              </form>
            <?php elseif ($q['status'] !== 'closed'): ?>
              <a class="btn btn-sm btn-outline"
                 href="<?= e(url('admin/inquiries.php?' . http_build_query(array_filter(
                       ['status' => $status, 'source' => $source]))
                       . '&open=' . (int) $q['id'])) ?>#reply<?= (int) $q['id'] ?>">
                <i class="fa fa-reply"></i> Reply
              </a>
            <?php endif; ?>

            <div class="row-actions mt-1">
              <?php if ($q['status'] !== 'closed'): ?>
                <form method="post">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="close">
                  <input type="hidden" name="id" value="<?= (int) $q['id'] ?>">
                  <input type="hidden" name="status" value="<?= e($status) ?>">
                  <button class="btn btn-sm btn-outline" type="submit">
                    <i class="fa fa-check"></i> Close
                  </button>
                </form>
              <?php else: ?>
                <form method="post">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="reopen">
                  <input type="hidden" name="id" value="<?= (int) $q['id'] ?>">
                  <input type="hidden" name="status" value="<?= e($status) ?>">
                  <button class="btn btn-sm btn-outline" type="submit">
                    <i class="fa fa-undo"></i> Reopen
                  </button>
                </form>
              <?php endif; ?>

              <form method="post" data-confirm="Delete this enquiry for good?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int) $q['id'] ?>">
                <input type="hidden" name="status" value="<?= e($status) ?>">
                <button class="act act-bad" type="submit" title="Delete">
                  <i class="fa fa-trash-o"></i>
                </button>
              </form>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>

    <?php if ($pages > 1): ?>
      <div class="dash-card-foot"><?= pagination_links($pages, $page) ?></div>
    <?php endif; ?>

  <?php else: ?>
    <div class="dash-empty">
      <i class="fa fa-envelope-o"></i>
      <h4>No enquiries<?= $status ? ' with that status' : ' yet' ?></h4>
      <p>Messages from the contact page, and from visitors who ask the chatbot for a person,
         arrive here.</p>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/dash-footer.php'; ?>
