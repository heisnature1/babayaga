<?php
require __DIR__ . '/includes/bootstrap.php';
$me = current_user();
$uname = qs('u');
if ($uname === '' && !$me) redirect('login.php');
$u = row('SELECT u.id, u.username, u.country, u.kyc_status, u.full_name, u.status, u.created_at, p.* FROM users u JOIN gamer_profiles p ON p.user_id = u.id WHERE u.username = ?', [$uname ?: $me['username']]);
if (!$u || $u['status'] === 'banned') { flash('warning', 'Player not found.'); redirect('leaderboard.php'); }
$own = $me && $me['id'] == $u['user_id'];

const LINKED = ['ea_id' => 'EA ID', 'konami_id' => 'Konami ID (eFootball)', 'psn_id' => 'PlayStation Network', 'xbox_id' => 'Xbox Gamertag', 'codm_uid' => 'CODM UID', 'pubg_uid' => 'PUBG Mobile ID', 'freefire_uid' => 'Free Fire UID', 'chess_username' => 'Chess.com / Lichess'];

if ($own && is_post()) {
    csrf_check();
    try {
        if (input('action') === 'profile') {
            $sets = ['bio = ?']; $vals = [substr((string)input('bio'), 0, 280)];
            foreach (LINKED as $col => $_) { $sets[] = "$col = ?"; $v = trim((string)input($col)); $vals[] = $v === '' ? null : substr($v, 0, 60); }
            if (!empty($_FILES['avatar']['name'])) { $sets[] = 'avatar = ?'; $vals[] = save_upload($_FILES['avatar'], 'avatars', ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'], 3); }
            $vals[] = $u['user_id'];
            q('UPDATE gamer_profiles SET ' . implode(', ', $sets) . ' WHERE user_id = ?', $vals);
            flash('success', 'Profile updated.');
        } elseif (input('action') === 'kyc') {
            if (in_array($u['kyc_status'], ['pending', 'verified'], true)) throw new RuntimeException('Verification already ' . $u['kyc_status'] . '.');
            $name = trim((string)input('full_name'));
            $type = (string)input('id_type');
            if (strlen($name) < 4) throw new RuntimeException('Enter your full legal name.');
            if (!in_array($type, ['ghana_card', 'passport', 'drivers_licence', 'voters_id'], true)) throw new RuntimeException('Choose an ID type.');
            if (empty($_FILES['id_doc']['name'])) throw new RuntimeException('Upload a photo of your ID.');
            $doc = save_upload($_FILES['id_doc'], 'kyc', ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'], 6);
            q("UPDATE users SET full_name = ?, kyc_status = 'pending', kyc_id_type = ?, kyc_doc = ? WHERE id = ?", [$name, $type, $doc, $u['user_id']]);
            audit('kyc_submitted', 'users', (int)$u['user_id'], ['doc' => $doc, 'type' => $type]);
            flash('success', 'Verification submitted. We usually review within 24 hours.');
        }
    } catch (Throwable $e) { flash('danger', e($e->getMessage())); }
    redirect('profile.php');
}

$lb = row("SELECT * FROM leaderboards WHERE user_id = ? AND scope = 'overall'", [$u['user_id']]) ?? ['points' => 0, 'wins' => 0, 'losses' => 0, 'matches_played' => 0, 'tournaments_played' => 0, 'prizes_total' => 0];
$rank = $lb['points'] ? (int)val("SELECT COUNT(*) + 1 FROM leaderboards WHERE scope = 'overall' AND points > ?", [$lb['points']]) : null;
$wr = $lb['matches_played'] ? round($lb['wins'] / $lb['matches_played'] * 100) : 0;
$perGame = rows("SELECT l.*, g.name, g.short_name, g.color_a, g.color_b, g.icon, g.artwork FROM leaderboards l JOIN games g ON g.id = l.game_id WHERE l.user_id = ? ORDER BY l.points DESC", [$u['user_id']]);
$history = rows("SELECT t.name, t.slug, t.status, t.starts_at, tp.final_position, g.name gname FROM tournament_participants tp JOIN tournaments t ON t.id = tp.tournament_id JOIN games g ON g.id = t.game_id WHERE tp.user_id = ? ORDER BY t.starts_at DESC LIMIT 20", [$u['user_id']]);
$achs = rows('SELECT a.*, ua.earned_at FROM achievements a LEFT JOIN user_achievements ua ON ua.achievement_id = a.id AND ua.user_id = ? ORDER BY ua.earned_at IS NULL, a.id', [$u['user_id']]);
$pageTitle = $own ? 'My Profile' : $u['username']; $active = $own ? 'profile' : 'leaderboard';
require __DIR__ . ($me ? '/includes/layout/header.php' : '/includes/layout/pub_header.php');
if (!$me) echo '<div class="pub-wrap">'; ?>
<div class="card glow" style="background:radial-gradient(600px 200px at 100% 0,rgba(139,61,255,.3),transparent 70%),var(--panel)">
  <div class="profile-card" style="flex-wrap:wrap">
    <img class="avatar-xl" src="<?= e(avatar_url($u)) ?>" alt="">
    <div class="grow">
      <h1 class="mb0"><?= e($u['username']) ?> <?php if ($u['kyc_status'] === 'verified'): ?><i class="bi bi-patch-check-fill blue" style="font-size:1.6rem" title="Verified gamer"></i><?php endif; ?></h1>
      <div class="muted"><span class="flag-gh"></span> Ghana · Gamer ID <b class="mono" style="color:#fff"><?= e($u['gamer_id']) ?></b> · Joined <?= fmt_date($u['created_at'], 'M Y') ?></div>
      <?php if ($u['bio']): ?><p class="mb0"><?= e($u['bio']) ?></p><?php endif; ?>
      <div class="row center mt1" style="gap:10px;max-width:420px"><b class="gold">Level <?= (int)$u['level'] ?></b><div class="xpbar grow" style="height:9px"><span style="width:<?= ((int)$u['xp'] % 1000) / 10 ?>%"></span></div><span class="small muted"><?= number_format((int)$u['xp']) ?> XP</span></div>
    </div>
    <div style="text-align:center"><div class="muted small">RANKING</div><div class="t-prize" style="font-size:3.4rem"><?= $rank ? '#' . $rank : '—' ?></div></div>
  </div>
</div>
<div class="grid g4 mt2">
  <div class="stat"><div class="ic"><i class="bi bi-trophy"></i></div><div><b><?= (int)$lb['tournaments_played'] ?></b><span>Tournaments</span></div></div>
  <div class="stat"><div class="ic g"><i class="bi bi-award"></i></div><div><b><?= (int)$lb['wins'] ?>–<?= (int)$lb['losses'] ?></b><span>W–L</span></div></div>
  <div class="stat"><div class="ic b"><i class="bi bi-graph-up"></i></div><div><b><?= $wr ?>%</b><span>Win rate</span></div></div>
  <div class="stat"><div class="ic p"><i class="bi bi-cash-coin"></i></div><div><b><?= money0($lb['prizes_total']) ?></b><span>Verified prizes</span></div></div>
</div>

<div class="grid split21 mt2">
  <div>
    <div class="card"><h4>Games played</h4>
      <?php if ($perGame): ?><table class="tbl"><?php foreach ($perGame as $g): ?><tr><td><div class="user-cell"><?= game_art($g, 'xs') ?><b><?= e($g['name']) ?></b></div></td><td class="num"><?= (int)$g['matches_played'] ?> matches</td><td class="num green"><?= (int)$g['wins'] ?>W</td><td class="num"><?= (int)$g['points'] ?> pts</td></tr><?php endforeach; ?></table>
      <?php else: ?><div class="empty">No games played yet.</div><?php endif; ?></div>
    <div class="card mt2"><h4>Tournament history</h4>
      <?php if ($history): ?><table class="tbl"><?php foreach ($history as $h): ?><tr><td><a href="<?= url('tournament.php?slug=' . urlencode($h['slug'])) ?>"><b><?= e($h['name']) ?></b></a><div class="small muted"><?= e($h['gname']) ?> · <?= fmt_date($h['starts_at'], 'M j, Y') ?></div></td><td><?= status_badge($h['status']) ?></td><td class="num"><?= $h['final_position'] ? '<b class="gold">' . ordinal((int)$h['final_position']) . '</b>' : '—' ?></td></tr><?php endforeach; ?></table>
      <?php else: ?><div class="empty">No tournaments yet.</div><?php endif; ?></div>
  </div>
  <div class="card"><h4>Achievements & badges</h4>
    <div class="grid" style="grid-template-columns:1fr 1fr;gap:10px">
      <?php foreach ($achs as $a): $got = (bool)$a['earned_at']; ?>
      <div style="text-align:center;padding:12px;border-radius:14px;border:1px solid <?= $got ? 'rgba(245,183,10,.5)' : 'var(--line)' ?>;background:<?= $got ? 'rgba(245,183,10,.07)' : 'transparent' ?>;opacity:<?= $got ? 1 : .4 ?>" title="<?= e($a['description']) ?>">
        <i class="bi bi-<?= e($a['icon']) ?> <?= $got ? 'gold' : '' ?>" style="font-size:1.8rem"></i><div class="small"><b><?= e($a['name']) ?></b></div><div class="tiny muted"><?= $got ? fmt_date($a['earned_at'], 'M j, Y') : '+' . (int)$a['xp_reward'] . ' XP' ?></div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<?php if ($own): ?>
<div class="grid g2 mt2">
  <div class="card"><h3 class="panel-title"><i class="bi bi-pencil-square"></i> Edit profile & linked accounts</h3>
    <form method="post" enctype="multipart/form-data" class="mt2"><?= csrf_field() ?><input type="hidden" name="action" value="profile">
      <div class="fld"><label>Profile picture</label><input class="input" type="file" name="avatar" accept="image/*" data-preview="#avPrev"><img id="avPrev" class="avatar-lg mt1 hide" alt=""></div>
      <div class="fld"><label>Bio</label><input class="input" name="bio" value="<?= e($u['bio']) ?>" maxlength="280"></div>
      <div class="grid g2" style="gap:0 14px"><?php foreach (LINKED as $col => $lab): ?><div class="fld"><label><?= $lab ?></label><input class="input input-sm" name="<?= $col ?>" value="<?= e($u[$col]) ?>"></div><?php endforeach; ?></div>
      <button class="btn btn-gold">Save profile</button>
    </form>
  </div>
  <div class="card" id="kyc"><h3 class="panel-title"><i class="bi bi-person-vcard"></i> Identity verification (KYC)</h3>
    <p class="mt2">Status: <?= status_badge($u['kyc_status']) ?></p>
    <?php if ($u['kyc_status'] === 'verified'): ?><p class="muted">You're verified. Withdrawals are enabled.</p>
    <?php elseif ($u['kyc_status'] === 'pending'): ?><p class="muted">Your documents are under review.</p>
    <?php else: ?>
      <p class="small muted">Required before withdrawing prize money. Your document is stored privately and only reviewed by authorised staff.</p>
      <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="kyc">
        <div class="fld"><label>Full legal name</label><input class="input" name="full_name" value="<?= e($u['full_name']) ?>" required></div>
        <div class="fld"><label>ID type</label><select class="input" name="id_type"><option value="ghana_card">Ghana Card</option><option value="passport">Passport</option><option value="drivers_licence">Driver's licence</option><option value="voters_id">Voter's ID</option></select></div>
        <div class="fld"><label>Photo / scan of ID</label><input class="input" type="file" name="id_doc" accept="image/*,application/pdf" required></div>
        <button class="btn btn-blue">Submit for verification</button>
      </form>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>
<?php if (!$me) { echo '</div>'; require __DIR__ . '/includes/layout/pub_footer.php'; } else require __DIR__ . '/includes/layout/footer.php';
