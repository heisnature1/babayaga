<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$A = require_admin('players.view');
$id = (int)qs('id');
$u = row('SELECT u.*, g.* FROM users u JOIN gamer_profiles g ON g.user_id = u.id WHERE u.id = ?', [$id]);
if (!$u) { flash('warning', 'Player not found.'); redirect('admin/players.php'); }

if (is_post()) {
    csrf_check();
    $act = input('action'); $note = trim((string)input('note'));
    try {
        if (in_array($act, ['suspend', 'ban', 'activate'], true)) {
            if (!admin_can('players.manage')) throw new RuntimeException('Not allowed for your role.');
            $st = ['suspend' => 'suspended', 'ban' => 'banned', 'activate' => 'active'][$act];
            q('UPDATE users SET status = ? WHERE id = ?', [$st, $id]);
            audit('player_' . $act, 'users', $id, ['note' => $note]);
            if ($st !== 'active') notify($id, 'account', 'Account ' . $st, 'Your account was ' . $st . ($note ? ': ' . $note : '.') . ' Contact support for help.', 'support.php', 'app,sms,email');
            flash('success', 'Player is now ' . $st . '.');
        } elseif (in_array($act, ['kyc_approve', 'kyc_reject'], true)) {
            if (!admin_can('players.manage')) throw new RuntimeException('Not allowed for your role.');
            $ks = $act === 'kyc_approve' ? 'verified' : 'rejected';
            q('UPDATE users SET kyc_status = ? WHERE id = ?', [$ks, $id]);
            audit('kyc_' . $ks, 'users', $id, ['note' => $note]);
            if ($ks === 'verified') grant_achievement($id, 'verified');
            notify($id, 'account', $ks === 'verified' ? 'Identity verified' : 'Verification rejected', $ks === 'verified' ? 'You can now withdraw verified winnings.' : 'Please resubmit a clear ID document. ' . $note, 'profile.php#kyc');
            flash('success', 'KYC ' . $ks . '.');
        } elseif ($act === 'clear_flag') {
            q('UPDATE users SET risk_flag = NULL WHERE id = ?', [$id]); audit('risk_flag_cleared', 'users', $id, ['note' => $note]); flash('success', 'Risk flag cleared.');
        } elseif ($act === 'verify_phone') {
            if (!admin_can('players.manage')) throw new RuntimeException('Not allowed for your role.');
            q('UPDATE users SET phone_verified_at = NOW() WHERE id = ?', [$id]); audit('phone_verified_by_admin', 'users', $id, ['note' => $note]); flash('success', 'Phone marked verified.');
        } elseif ($act === 'promo') {
            if (!admin_can('promotions') && !admin_can('finance')) throw new RuntimeException('Not allowed for your role.');
            if (!require_sudo()) redirect('admin/player.php?id=' . $id);
            $amt = round((float)input('amount'), 2);
            if ($amt <= 0 || $amt > 500) throw new RuntimeException('Promo credit must be between 0 and 500.');
            $pdo = db(); $pdo->beginTransaction();
            ledger_post([['platform:marketing', 'debit', $amt], ["user:$id:promo", 'credit', $amt]], 'promo_grant', $A['id'], 'Promo credit from admin' . ($note ? ': ' . $note : ''), !real_money_enabled());
            $pdo->commit();
            audit('promo_granted', 'users', $id, ['amount' => $amt, 'note' => $note]);
            notify($id, 'promo', 'Promo credit added', money($amt) . ' promotional credit for tournament entries.', 'wallet.php');
            flash('success', money($amt) . ' promo credit granted.');
        } elseif ($act === 'message') {
            if ($note === '') throw new RuntimeException('Write a message.');
            notify($id, 'account', (string)input('title') ?: 'Message from BABAYAGA', $note, null, 'app,email');
            audit('player_messaged', 'users', $id); flash('success', 'Message sent.');
        }
    } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); flash('danger', e($e->getMessage())); }
    redirect('admin/player.php?id=' . $id);
}

$w = wallet_for($id);
$lb = row("SELECT * FROM leaderboards WHERE user_id = ? AND scope = 'overall'", [$id]);
$pays = rows('SELECT * FROM payment_transactions WHERE user_id = ? ORDER BY id DESC LIMIT 15', [$id]);
$ledger = rows('SELECT * FROM wallet_transactions WHERE user_id = ? ORDER BY id DESC LIMIT 15', [$id]);
$regs = rows('SELECT r.*, t.name, t.status tstatus FROM tournament_registrations r JOIN tournaments t ON t.id = r.tournament_id WHERE r.user_id = ? ORDER BY r.id DESC LIMIT 15', [$id]);
$wds = rows('SELECT * FROM withdrawals WHERE user_id = ? ORDER BY id DESC LIMIT 10', [$id]);
$sameIp = rows('SELECT id, username, status FROM users WHERE id <> ? AND (signup_ip = ? OR last_ip = ? OR signup_ip = ? OR last_ip = ?) LIMIT 10', [$id, $u['signup_ip'], $u['signup_ip'], $u['last_ip'], $u['last_ip']]);
$logs = rows("SELECT * FROM audit_logs WHERE (entity = 'users' AND entity_id = ?) OR (actor_type = 'user' AND actor_id = ?) ORDER BY id DESC LIMIT 15", [$id, $id]);
$pageTitle = 'Gamer: ' . $u['username']; $active = 'players';
require __DIR__ . '/_header.php'; ?>
<a href="<?= url('admin/players.php') ?>" class="small"><i class="bi bi-arrow-left"></i> All gamers</a>
<div class="card glow mt1"><div class="profile-card" style="flex-wrap:wrap">
  <img class="avatar-xl" src="<?= e(avatar_url($u)) ?>" alt="">
  <div class="grow"><h2 class="mb0"><?= e($u['username']) ?> <?= status_badge($u['status']) ?> <?= status_badge($u['kyc_status']) ?></h2>
    <div class="muted"><?= e($u['full_name'] ?: '—') ?> · <span class="mono"><?= e($u['gamer_id']) ?></span> · <?= e($u['phone']) ?> <?= $u['phone_verified_at'] ? '<i class="bi bi-check-circle-fill green"></i>' : '<span class="red">unverified</span>' ?> · <?= e($u['email']) ?></div>
    <div class="small muted">Born <?= e($u['date_of_birth']) ?> (<?= $u['date_of_birth'] ? (int)((time() - strtotime($u['date_of_birth'])) / 31557600) : '?' ?> yrs) · Joined <?= fmt_date($u['created_at'], 'M j, Y') ?> · Last seen <?= time_ago($u['last_seen_at']) ?> · IP <?= e($u['last_ip']) ?></div>
    <?php if ($u['risk_flag']): ?><div class="bb-alert bb-alert-danger small mt1 mb0"><i class="bi bi-flag-fill"></i><span><?= e($u['risk_flag']) ?></span></div><?php endif; ?>
    <?php if ($u['self_excluded_until'] && strtotime($u['self_excluded_until']) > time()): ?><div class="bb-alert bb-alert-warning small mt1 mb0"><i class="bi bi-pause-circle"></i><span>Self-excluded until <?= fmt_date($u['self_excluded_until']) ?></span></div><?php endif; ?>
  </div>
</div></div>

<div class="kpi-row mt2">
  <div class="stat"><div class="ic"><i class="bi bi-wallet2"></i></div><div><b><?= money($w['deposit_balance']) ?></b><span>Deposit balance</span></div></div>
  <div class="stat"><div class="ic g"><i class="bi bi-cash"></i></div><div><b><?= money($w['prize_balance']) ?></b><span>Withdrawable</span></div></div>
  <div class="stat"><div class="ic p"><i class="bi bi-gift"></i></div><div><b><?= money($w['promo_balance']) ?></b><span>Promo credit</span></div></div>
  <div class="stat"><div class="ic b"><i class="bi bi-trophy"></i></div><div><b><?= (int)($lb['wins'] ?? 0) ?>W / <?= (int)($lb['losses'] ?? 0) ?>L</b><span><?= (int)($lb['tournaments_played'] ?? 0) ?> tournaments</span></div></div>
</div>

<div class="grid split21 mt2">
  <div>
    <div class="card"><h4>Payments</h4><table class="tbl"><?php foreach ($pays as $p): ?><tr><td class="mono small"><?= e($p['reference']) ?></td><td><?= e(label($p['purpose'])) ?></td><td><?= PAY_METHODS[$p['method']] ?></td><td class="num"><?= money($p['amount']) ?></td><td><?= status_badge($p['status']) ?></td><td class="small muted"><?= time_ago($p['created_at']) ?></td></tr><?php endforeach; ?><?php if (!$pays): ?><tr><td class="empty">None</td></tr><?php endif; ?></table></div>
    <div class="card mt2"><h4>Ledger</h4><table class="tbl"><?php foreach ($ledger as $l): ?><tr><td class="small"><?= e($l['description']) ?></td><td class="mono tiny"><?= e($l['account']) ?></td><td class="num <?= $l['direction'] === 'credit' ? 'green' : 'red' ?>"><?= $l['direction'] === 'credit' ? '+' : '−' ?><?= money($l['amount']) ?></td><td class="small muted"><?= time_ago($l['created_at']) ?></td></tr><?php endforeach; ?></table></div>
    <div class="card mt2"><h4>Tournaments</h4><table class="tbl"><?php foreach ($regs as $r): ?><tr><td><?= e($r['name']) ?></td><td><?= status_badge($r['status']) ?></td><td><?= status_badge($r['tstatus']) ?></td><td class="small muted"><?= time_ago($r['created_at']) ?></td></tr><?php endforeach; ?></table></div>
    <div class="card mt2"><h4>Withdrawals</h4><table class="tbl"><?php foreach ($wds as $x): ?><tr><td class="mono small"><?= e($x['reference']) ?></td><td class="num"><?= money($x['amount']) ?></td><td><?= status_badge($x['status']) ?></td><td class="small muted"><?= time_ago($x['created_at']) ?></td></tr><?php endforeach; ?><?php if (!$wds): ?><tr><td class="empty">None</td></tr><?php endif; ?></table></div>
    <div class="card mt2"><h4>Activity log</h4><table class="tbl"><?php foreach ($logs as $l): ?><tr><td><b><?= e(label($l['action'])) ?></b></td><td class="small muted"><?= e($l['actor_type']) ?> #<?= (int)$l['actor_id'] ?></td><td class="small muted"><?= e($l['ip']) ?></td><td class="small muted"><?= time_ago($l['created_at']) ?></td></tr><?php endforeach; ?></table></div>
  </div>
  <div>
    <?php if (admin_can('players.manage')): ?>
    <div class="card"><h4>Account actions</h4>
      <form method="post"><?= csrf_field() ?><div class="fld"><input class="input input-sm" name="note" placeholder="Reason (logged, sent to player)"></div>
        <div class="row" style="gap:6px">
          <?php if ($u['status'] !== 'active'): ?><button class="btn btn-green btn-sm" name="action" value="activate">Activate</button><?php endif; ?>
          <?php if ($u['status'] !== 'suspended'): ?><button class="btn btn-ghost btn-sm" name="action" value="suspend">Suspend</button><?php endif; ?>
          <?php if ($u['status'] !== 'banned'): ?><button class="btn btn-red btn-sm" name="action" value="ban" onclick="return confirm('Ban this player?')">Ban</button><?php endif; ?>
          <?php if (!$u['phone_verified_at']): ?><button class="btn btn-ghost btn-sm" name="action" value="verify_phone">Mark phone verified</button><?php endif; ?>
          <?php if ($u['risk_flag']): ?><button class="btn btn-ghost btn-sm" name="action" value="clear_flag">Clear risk flag</button><?php endif; ?>
        </div></form></div>
    <div class="card mt2" id="kyc"><h4>KYC</h4>
      <dl class="dl"><dt>Status</dt><dd><?= status_badge($u['kyc_status']) ?></dd><dt>ID type</dt><dd><?= e(label((string)$u['kyc_id_type'])) ?: '—' ?></dd><dt>Legal name</dt><dd><?= e($u['full_name'] ?: '—') ?></dd></dl>
      <?php if ($u['kyc_doc']): ?><a class="btn btn-ghost btn-sm mt1" target="_blank" href="<?= url('admin/kyc-file.php?id=' . $id) ?>"><i class="bi bi-file-earmark-person"></i> View ID document</a><?php endif; ?>
      <?php if ($u['kyc_status'] === 'pending'): ?>
        <form method="post" class="mt2"><?= csrf_field() ?><div class="fld"><input class="input input-sm" name="note" placeholder="Note (required for rejection)"></div>
          <button class="btn btn-green btn-sm" name="action" value="kyc_approve">Approve</button> <button class="btn btn-red btn-sm" name="action" value="kyc_reject">Reject</button></form>
      <?php endif; ?></div>
    <?php endif; ?>
    <?php if (admin_can('promotions') || admin_can('finance')): ?>
    <div class="card mt2"><h4>Grant promo credit</h4><p class="small muted">Entries only — never withdrawable. Booked to platform:marketing.</p>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="promo">
        <div class="row" style="gap:6px"><input class="input input-sm" style="width:110px" type="number" step="0.01" name="amount" placeholder="GH₵" required><input class="input input-sm grow" style="width:auto" name="note" placeholder="Reason"></div>
        <div class="mt1"><?php require __DIR__ . '/_sudo.php'; ?></div><button class="btn btn-gold btn-sm">Grant</button></form></div>
    <?php endif; ?>
    <div class="card mt2"><h4>Send message</h4><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="message">
      <div class="fld"><input class="input input-sm" name="title" placeholder="Title"></div><div class="fld"><textarea class="input input-sm" name="note" placeholder="Message" style="min-height:70px"></textarea></div><button class="btn btn-ghost btn-sm">Send notification</button></form></div>
    <div class="card mt2"><h4>Linked accounts</h4><dl class="dl"><?php foreach (['ea_id' => 'EA', 'konami_id' => 'Konami', 'psn_id' => 'PSN', 'xbox_id' => 'Xbox', 'codm_uid' => 'CODM', 'pubg_uid' => 'PUBG', 'freefire_uid' => 'Free Fire', 'chess_username' => 'Chess'] as $c => $l): ?><dt><?= $l ?></dt><dd class="mono small"><?= e($u[$c] ?: '—') ?></dd><?php endforeach; ?></dl></div>
    <div class="card mt2"><h4>Accounts sharing IP</h4><?php foreach ($sameIp as $s): ?><a class="chip" href="<?= url('admin/player.php?id=' . $s['id']) ?>"><?= e($s['username']) ?> <?= status_badge($s['status']) ?></a> <?php endforeach; ?><?php if (!$sameIp): ?><p class="muted mb0 small">None found.</p><?php endif; ?></div>
  </div>
</div>
<?php require __DIR__ . '/_footer.php';
