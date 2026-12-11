<?php
/**
 * Independent public page displaying Board Members and Staff profiles.
 */

require_once __DIR__ . '/includes/partials.php';
require_once __DIR__ . '/includes/team.php';

ensure_team_table();

$group = in_array(input('group'), ['board', 'staff'], true) ? input('group') : '';

$board = $group === 'staff' ? [] : active_team_members('board');
$staff = $group === 'board' ? [] : active_team_members('staff');

$pageTitle = 'Board & Staff — ' . SITE_NAME;
$metaDesc  = 'Meet the board of directors and leadership team guiding ' . SITE_NAME . '.';
$barTitle  = 'Board & Staff';
$crumbs    = ['About us' => 'about.php', 'Board & Staff' => null];
$barImage  = 'agriworld.jpg';

require __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="wrap">
    <div class="sec-head">
      <span class="eyebrow">Governance &amp; Leadership</span>
      <h2>Board members &amp; staff</h2>
      <p>The directors and operational leaders guiding <?= e(SITE_NAME) ?> across our divisions.</p>
    </div>

    <div class="team-filter">
      <a class="<?= $group === '' ? 'active' : '' ?>" href="<?= e(url('team.php')) ?>">All</a>
      <a class="<?= $group === 'board' ? 'active' : '' ?>" href="<?= e(url('team.php?group=board')) ?>">
        Board Members
      </a>
      <a class="<?= $group === 'staff' ? 'active' : '' ?>" href="<?= e(url('team.php?group=staff')) ?>">
        Staff
      </a>
    </div>

    <?php if (!$board && !$staff): ?>
      <div class="empty">
        <i class="fa fa-users"></i>
        <h3>Profiles are being updated</h3>
        <p>Our board and staff directory has not been published yet. Reach out to our office if you would like to speak with a team member.</p>
        <a class="btn" href="<?= e(url('contact.php')) ?>">Contact our team</a>
      </div>
    <?php else: ?>

      <?php if ($board): ?>
        <div class="team-section">
          <div class="sec-head left" style="margin-bottom:28px">
            <span class="eyebrow">Governance</span>
            <h3>Board of Directors</h3>
          </div>
          <div class="grid team-grid">
            <?php foreach ($board as $m) render_team_card($m); ?>
          </div>
        </div>
      <?php endif; ?>

      <?php if ($staff): ?>
        <div class="team-section">
          <div class="sec-head left" style="margin-bottom:28px">
            <span class="eyebrow">Operations</span>
            <h3>Management &amp; Staff</h3>
          </div>
          <div class="grid team-grid">
            <?php foreach ($staff as $m) render_team_card($m); ?>
          </div>
        </div>
      <?php endif; ?>

    <?php endif; ?>
  </div>
</section>

<section class="cta-band">
  <div class="wrap">
    <div class="cta-inner">
      <div>
        <h2>Work with our team</h2>
        <p>Questions about partnerships, enterprise services, or selling on our marketplace? Get in touch with our office.</p>
      </div>
      <div class="flex gap-2 wrap-flex">
        <a class="btn btn-light btn-lg" href="<?= e(url('contact.php')) ?>">Contact us</a>
        <a class="btn btn-ghost btn-lg" href="<?= e(url('about.php')) ?>">About the Group</a>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>

