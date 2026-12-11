<?php
/**
 * Board members and staff profiles managed from Admin > Board & Staff.
 */

require_once __DIR__ . '/functions.php';

/** True once the `team_members` table exists in the database. */
function team_ready(bool $recheck = false): bool
{
    static $ready = null;
    if ($ready === null || $recheck) {
        $ready = table_exists('team_members');
    }
    return $ready;
}

/**
 * Create `team_members` automatically if the files were deployed onto an
 * existing database that has not re-run schema.sql.
 */
function ensure_team_table(): void
{
    if (team_ready()) {
        return;
    }

    q(
        "CREATE TABLE IF NOT EXISTS `team_members` (
          `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `name`       VARCHAR(160) NOT NULL,
          `role`       VARCHAR(160) DEFAULT NULL,
          `group_type` ENUM('board','staff') NOT NULL DEFAULT 'staff',
          `department` VARCHAR(120) DEFAULT NULL,
          `bio`        TEXT,
          `photo`      VARCHAR(190) DEFAULT NULL,
          `email`      VARCHAR(190) DEFAULT NULL,
          `phone`      VARCHAR(40)  DEFAULT NULL,
          `linkedin`   VARCHAR(255) DEFAULT NULL,
          `sort`       INT NOT NULL DEFAULT 0,
          `status`     ENUM('active','hidden') NOT NULL DEFAULT 'active',
          `created_at` DATETIME NOT NULL,
          `updated_at` DATETIME DEFAULT NULL,
          PRIMARY KEY (`id`),
          KEY `status_group_sort` (`status`,`group_type`,`sort`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    team_ready(true);
}

/** Allowed profile groups and their human labels. */
function team_groups(): array
{
    return [
        'board' => 'Board Member',
        'staff' => 'Staff Member',
    ];
}

/** Fetch active team members, optionally filtered to 'board' or 'staff'. */
function active_team_members(?string $group = null, int $limit = 0): array
{
    if (!team_ready()) {
        return [];
    }

    $where  = ["status='active'"];
    $params = [];
    if (in_array($group, ['board', 'staff'], true)) {
        $where[]  = 'group_type = ?';
        $params[] = $group;
    }

    $sql = 'SELECT * FROM team_members WHERE ' . implode(' AND ', $where)
         . " ORDER BY FIELD(group_type,'board','staff'), sort ASC, id ASC";
    if ($limit > 0) {
        $sql .= ' LIMIT ' . $limit;
    }
    return all($sql, $params);
}

/** Full-size photo URL for a board/staff profile, or empty string when absent. */
function team_photo_url(?string $file, string $variant = 'thumb'): string
{
    if (!$file) {
        return '';
    }
    $base = rtrim(UPLOAD_DIR, '/') . '/team';
    if ($variant === 'thumb' && is_file($base . '/thumb/' . $file)) {
        return asset('uploads/team/thumb/' . rawurlencode($file));
    }
    if (is_file($base . '/' . $file)) {
        return asset('uploads/team/' . rawurlencode($file));
    }
    return '';
}

/** Render a single board or staff profile card on public pages. */
function render_team_card(array $m, bool $showBio = true): void
{
    $photo = team_photo_url($m['photo'] ?? null, 'thumb');
    $group = ($m['group_type'] ?? 'staff') === 'board' ? 'Board Member' : 'Staff';
    ?>
    <article class="team-card team-profile">
      <?php if ($photo): ?>
        <img src="<?= e($photo) ?>" alt="<?= e($m['name']) ?>" loading="lazy">
      <?php else: ?>
        <div class="team-initials" aria-hidden="true">
          <?= e(strtoupper(mb_substr($m['name'], 0, 1))) ?>
        </div>
      <?php endif; ?>

      <span class="badge <?= ($m['group_type'] ?? 'staff') === 'board' ? 'badge-warn' : 'badge-ok' ?> team-group-badge">
        <?= e($group) ?>
      </span>

      <h4><?= e($m['name']) ?></h4>

      <?php if (!empty($m['role'])): ?>
        <span class="role"><?= e($m['role']) ?></span>
      <?php endif; ?>

      <?php if (!empty($m['department'])): ?>
        <span class="team-dept"><?= e($m['department']) ?></span>
      <?php endif; ?>

      <?php if ($showBio && trim((string) ($m['bio'] ?? '')) !== ''): ?>
        <p class="team-bio"><?= nl2br(e(trim($m['bio']))) ?></p>
      <?php endif; ?>

      <?php if (!empty($m['email']) || !empty($m['phone']) || !empty($m['linkedin'])): ?>
        <div class="team-links">
          <?php if (!empty($m['email'])): ?>
            <a href="mailto:<?= e($m['email']) ?>" title="Email <?= e($m['name']) ?>"
               aria-label="Email <?= e($m['name']) ?>"><i class="fa fa-envelope-o"></i></a>
          <?php endif; ?>
          <?php if (!empty($m['phone'])): ?>
            <a href="tel:<?= e(preg_replace('/\s+/', '', $m['phone'])) ?>"
               title="Call <?= e($m['name']) ?>" aria-label="Call <?= e($m['name']) ?>">
               <i class="fa fa-phone"></i></a>
          <?php endif; ?>
          <?php if (!empty($m['linkedin'])): ?>
            <a href="<?= e($m['linkedin']) ?>" target="_blank" rel="noopener noreferrer"
               title="<?= e($m['name']) ?> on LinkedIn"
               aria-label="<?= e($m['name']) ?> on LinkedIn"><i class="fa fa-linkedin"></i></a>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </article>
    <?php
}
