<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$A = require_admin('promotions');
$pageTitle = 'Promotions'; $active = 'promotions';
if (is_post()) {
    csrf_check();
    try {
        $act = input('action');
        if ($act === 'create') {
            $code = strtoupper(preg_replace('/[^A-Z0-9]/i', '', (string)input('promo_code')));
            $amt = round((float)input('credit_amount'), 2);
            if (strlen(trim((string)input('title'))) < 3) throw new RuntimeException('Title required.');
            if ($amt > 0 && !$code) throw new RuntimeException('A credit amount needs a promo code.');
            if ($amt > 100) throw new RuntimeException('Promo credit per redemption is capped at GH₵100.');
            q('INSERT INTO promotions (title, body, promo_code, credit_amount, max_redemptions, ends_at, created_by) VALUES (?,?,?,?,?,?,?)',
              [trim((string)input('title')), trim((string)input('body')), $code ?: null, $amt, input('max_redemptions') !== '' ? (int)input('max_redemptions') : null, input('ends_at') ? date('Y-m-d H:i:s', strtotime((string)input('ends_at'))) : null, $A['id']]);
            audit('promotion_created', 'promotions', (int)db()->lastInsertId()); flash('success', 'Promotion created.');
        } elseif ($act === 'toggle') { q('UPDATE promotions SET is_active = 1 - is_active WHERE id = ?', [(int)input('id')]); audit('promotion_toggled', 'promotions', (int)input('id')); flash('success', 'Updated.'); }
        elseif ($act === 'broadcast') {
            $title = trim((string)input('title')); $body = trim((string)input('body'));
            if (!$title || !$body) throw new RuntimeException('Title and message required.');
            $seg = (string)input('segment');
            $sql = ['all' => "SELECT id FROM users WHERE status = 'active'", 'active7' => "SELECT id FROM users WHERE status='active' AND last_seen_at > NOW() - INTERVAL 7 DAY",
                    'never' => "SELECT id FROM users u WHERE status='active' AND NOT EXISTS (SELECT 1 FROM tournament_registrations r WHERE r.user_id = u.id)"][$seg] ?? null;
            if (!$sql) throw new RuntimeException('Choose an audience.');
            $n = 0; foreach (rows($sql) as $u) { notify((int)$u['id'], 'promo', $title, $body, (string)input('link') ?: null, input('sms') ? 'app,sms' : 'app'); $n++; }
            audit('broadcast_sent', null, null, ['title' => $title, 'segment' => $seg, 'recipients' => $n]); flash('success', "Sent to $n gamers.");
        }
    } catch (Throwable $e) { flash('danger', e($e->getMessage())); }
    redirect('admin/promotions.php');
}
$promos = rows('SELECT p.*, a.username creator FROM promotions p LEFT JOIN admin_users a ON a.id = p.created_by ORDER BY p.id DESC');
require __DIR__ . '/_header.php'; ?>
<div class="grid split21">
  <div>
    <div class="table-wrap"><table class="tbl"><tr><th>Campaign</th><th>Code</th><th class="num">Credit</th><th class="num">Redeemed</th><th>Ends</th><th>Status</th><th></th></tr>
    <?php foreach ($promos as $p): ?><tr><td><b><?= e($p['title']) ?></b><div class="small muted"><?= e($p['body']) ?></div></td><td class="mono"><?= e($p['promo_code'] ?? '—') ?></td><td class="num"><?= money($p['credit_amount']) ?></td><td class="num"><?= (int)$p['redemptions'] ?><?= $p['max_redemptions'] ? ' / ' . (int)$p['max_redemptions'] : '' ?></td><td class="small"><?= $p['ends_at'] ? fmt_date($p['ends_at'], 'M j, Y') : '—' ?></td><td><?= $p['is_active'] ? status_badge('active') : status_badge('closed') ?></td>
      <td><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $p['id'] ?>"><button class="btn btn-ghost btn-sm"><?= $p['is_active'] ? 'Pause' : 'Activate' ?></button></form></td></tr><?php endforeach; ?></table></div>
    <div class="card mt2"><h4><i class="bi bi-megaphone gold"></i> Broadcast announcement</h4>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="broadcast">
        <div class="grid g2" style="gap:0 12px"><div class="fld"><label>Title</label><input class="input input-sm" name="title" required></div>
          <div class="fld"><label>Audience</label><select class="input input-sm" name="segment"><option value="all">All active gamers</option><option value="active7">Active in last 7 days</option><option value="never">Never entered a tournament</option></select></div></div>
        <div class="fld"><label>Message</label><textarea class="input input-sm" name="body" required style="min-height:70px"></textarea></div>
        <div class="row center"><input class="input input-sm grow" style="width:auto" name="link" placeholder="Link (optional), e.g. tournaments.php"><label class="check small"><input type="checkbox" name="sms" value="1"> Also SMS</label><button class="btn btn-gold btn-sm" onclick="return confirm('Send to the selected audience?')">Send</button></div></form></div>
  </div>
  <div class="card glow" style="align-self:start"><h4>New promotion</h4>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="create">
      <div class="fld"><label>Title</label><input class="input input-sm" name="title" required></div>
      <div class="fld"><label>Description</label><textarea class="input input-sm" name="body" style="min-height:60px"></textarea></div>
      <div class="grid g2" style="gap:0 10px"><div class="fld"><label>Promo code</label><input class="input input-sm" name="promo_code" placeholder="WELCOME5"></div><div class="fld"><label>Credit (GH₵)</label><input class="input input-sm" type="number" step="0.01" name="credit_amount" value="0"></div>
        <div class="fld"><label>Max redemptions</label><input class="input input-sm" type="number" name="max_redemptions"></div><div class="fld"><label>Ends</label><input class="input input-sm" type="date" name="ends_at"></div></div>
      <p class="tiny muted">Promo credit is booked to platform:marketing, usable for entries only and never withdrawable. One redemption per gamer.</p>
      <button class="btn btn-gold btn-block">Create</button></form></div>
</div>
<?php require __DIR__ . '/_footer.php';
