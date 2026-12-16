<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$A = require_admin('tournaments');
$id = (int)qs('id');
$t = $id ? row('SELECT * FROM tournaments WHERE id = ?', [$id]) : null;
$games = rows('SELECT * FROM games WHERE is_active = 1 ORDER BY sort_order');
$regs = $t ? confirmed_count($id) : 0;
$moneyLocked = $t && ($regs > 0 || !in_array($t['status'], ['draft', 'pending_approval', 'open'], true));
$d = $t ?? ['game_id' => $games[0]['id'] ?? 0, 'name' => '', 'description' => '', 'rules' => default_rules($games[0]['slug'] ?? ''), 'format' => 'single_elimination', 'team_mode' => '1v1',
    'entry_fee' => '2.00', 'max_participants' => 32, 'min_participants' => 4, 'prize_pct' => 70, 'platform_pct' => 20, 'reserve_pct' => 10, 'prize_split' => '50,30,20', 'sponsor_prize' => 0,
    'reg_opens_at' => date('Y-m-d H:i:s'), 'reg_closes_at' => date('Y-m-d 18:00:00', strtotime('+5 days')), 'starts_at' => date('Y-m-d 19:00:00', strtotime('+6 days')), 'swiss_rounds' => null, 'is_featured' => 0, 'status' => 'draft'];
$errors = [];
if (is_post()) {
    csrf_check();
    foreach (['game_id', 'name', 'description', 'rules', 'format', 'team_mode', 'entry_fee', 'max_participants', 'min_participants', 'prize_pct', 'platform_pct', 'prize_split', 'sponsor_prize', 'reg_closes_at', 'starts_at', 'swiss_rounds'] as $k) $d[$k] = input($k);
    $d['is_featured'] = input('is_featured') ? 1 : 0;
    $d['reserve_pct'] = round(100 - (float)$d['prize_pct'] - (float)$d['platform_pct'], 2);
    $split = array_map('floatval', array_filter(array_map('trim', explode(',', (string)$d['prize_split'])), 'strlen'));
    if (strlen(trim((string)$d['name'])) < 3) $errors[] = 'Name is required.';
    if (!val('SELECT id FROM games WHERE id = ?', [(int)$d['game_id']])) $errors[] = 'Choose a game.';
    if (!isset(FORMAT_LABELS[$d['format']])) $errors[] = 'Choose a format.';
    if (!isset(MODE_LABELS[$d['team_mode']])) $errors[] = 'Choose a mode.';
    if ((float)$d['entry_fee'] < 0) $errors[] = 'Entry fee cannot be negative.';
    if ((int)$d['max_participants'] < 2 || (int)$d['max_participants'] > 1024) $errors[] = 'Max participants: 2–1024.';
    if ((int)$d['min_participants'] < 2 || (int)$d['min_participants'] > (int)$d['max_participants']) $errors[] = 'Min participants must be between 2 and max.';
    if ($d['reserve_pct'] < 0) $errors[] = 'Prize % + platform % cannot exceed 100%.';
    if (!$split || abs(array_sum($split) - 100) > 0.01) $errors[] = 'Prize split must add up to 100 (e.g. 50,30,20).';
    if (count($split) > (int)$d['max_participants']) $errors[] = 'More paid places than participants.';
    $close = strtotime((string)$d['reg_closes_at']); $start = strtotime((string)$d['starts_at']);
    if (!$close || !$start || $close > $start) $errors[] = 'Registration must close before the competition starts.';
    if ($moneyLocked && ((float)$d['entry_fee'] != (float)$t['entry_fee'] || (float)$d['prize_pct'] != (float)$t['prize_pct'] || (float)$d['platform_pct'] != (float)$t['platform_pct'] || $d['prize_split'] !== $t['prize_split'] || $d['format'] !== $t['format']))
        $errors[] = 'Fee, prize percentages, split and format are locked once players have registered (they were disclosed at registration).';
    if (!$errors) {
        $vals = [(int)$d['game_id'], trim((string)$d['name']), (string)$d['description'], (string)$d['rules'], $d['format'], $d['team_mode'], round((float)$d['entry_fee'], 2), (int)$d['max_participants'], (int)$d['min_participants'],
                 (float)$d['prize_pct'], (float)$d['platform_pct'], $d['reserve_pct'], implode(',', $split), round((float)$d['sponsor_prize'], 2), date('Y-m-d H:i:s', $close), date('Y-m-d H:i:s', $start), $d['swiss_rounds'] !== '' ? (int)$d['swiss_rounds'] : null, $d['is_featured']];
        if ($t) {
            q('UPDATE tournaments SET game_id=?, name=?, description=?, rules=?, format=?, team_mode=?, entry_fee=?, max_participants=?, min_participants=?, prize_pct=?, platform_pct=?, reserve_pct=?, prize_split=?, sponsor_prize=?, reg_closes_at=?, starts_at=?, swiss_rounds=?, is_featured=? WHERE id=?', [...$vals, $id]);
            audit('tournament_updated', 'tournaments', $id);
            flash('success', 'Tournament saved.');
        } else {
            $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', (string)$d['name']), '-')) . '-' . rand_code(4, 'abcdefghjkmnpqrstuvwxyz23456789');
            $status = input('submit_for') === 'approval' ? 'pending_approval' : 'draft';
            q('INSERT INTO tournaments (game_id, name, description, rules, format, team_mode, entry_fee, max_participants, min_participants, prize_pct, platform_pct, reserve_pct, prize_split, sponsor_prize, reg_closes_at, starts_at, swiss_rounds, is_featured, slug, status, reg_opens_at, created_by, is_real_money)
               VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW(),?,?)', [...$vals, $slug, $status, $A['id'], real_money_enabled() ? 1 : 0]);
            $id = (int)db()->lastInsertId();
            audit('tournament_created', 'tournaments', $id, ['status' => $status]);
            flash('success', $status === 'draft' ? 'Draft saved.' : 'Submitted for approval — another admin must approve it.');
        }
        redirect('admin/tournament-edit.php?id=' . $id);
    }
}
$regList = $t ? rows('SELECT r.*, u.username, p.reference, p.method FROM tournament_registrations r JOIN users u ON u.id = r.user_id LEFT JOIN payment_transactions p ON p.id = r.payment_id WHERE r.tournament_id = ? ORDER BY r.id DESC', [$id]) : [];
$dt = fn($v) => $v ? date('Y-m-d\TH:i', strtotime((string)$v)) : '';
$pageTitle = $t ? 'Edit: ' . $t['name'] : 'Create Tournament'; $active = 'tournaments';
require __DIR__ . '/_header.php'; ?>
<a class="small" href="<?= url('admin/tournaments.php') ?>"><i class="bi bi-arrow-left"></i> Tournaments</a>
<?php foreach ($errors as $er): ?><div class="bb-alert bb-alert-danger mt1"><i class="bi bi-x-octagon"></i><span><?= e($er) ?></span></div><?php endforeach; ?>
<?php if ($t): ?><div class="row center mt1 mb2" style="gap:8px"><?= status_badge($t['status']) ?><span class="muted small"><?= $regs ?> confirmed registrations</span><a class="btn btn-ghost btn-sm" target="_blank" href="<?= url('tournament.php?slug=' . urlencode($t['slug'])) ?>">View public page <i class="bi bi-box-arrow-up-right"></i></a></div><?php endif; ?>
<form method="post" id="tForm" class="grid split21 mt1"><?= csrf_field() ?>
  <div>
    <div class="card"><h4>Details</h4>
      <div class="grid g2" style="gap:0 14px">
        <div class="fld"><label>Game</label><select class="input" name="game_id"><?php foreach ($games as $g): ?><option value="<?= $g['id'] ?>" <?= $d['game_id'] == $g['id'] ? 'selected' : '' ?>><?= e($g['name']) ?></option><?php endforeach; ?></select></div>
        <div class="fld"><label>Tournament name</label><input class="input" name="name" value="<?= e($d['name']) ?>" required></div>
        <div class="fld"><label>Format</label><select class="input" name="format" <?= $moneyLocked ? 'disabled' : '' ?>><?php foreach (FORMAT_LABELS as $k => $v): ?><option value="<?= $k ?>" <?= $d['format'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select><?php if ($moneyLocked): ?><input type="hidden" name="format" value="<?= e($d['format']) ?>"><?php endif; ?>
          <div class="help">Double elimination currently runs the main bracket + 3rd-place match.</div></div>
        <div class="fld"><label>Mode</label><select class="input" name="team_mode"><?php foreach (MODE_LABELS as $k => $v): ?><option value="<?= $k ?>" <?= $d['team_mode'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
        <div class="fld"><label>Registration closes</label><input class="input" type="datetime-local" name="reg_closes_at" value="<?= $dt($d['reg_closes_at']) ?>" required></div>
        <div class="fld"><label>Competition starts</label><input class="input" type="datetime-local" name="starts_at" value="<?= $dt($d['starts_at']) ?>" required></div>
        <div class="fld"><label>Max participants</label><input class="input" type="number" name="max_participants" value="<?= e($d['max_participants']) ?>" min="2" required></div>
        <div class="fld"><label>Min participants to run</label><input class="input" type="number" name="min_participants" value="<?= e($d['min_participants']) ?>" min="2" required></div>
        <div class="fld"><label>Swiss rounds (Swiss only)</label><input class="input" type="number" name="swiss_rounds" value="<?= e($d['swiss_rounds']) ?>" min="1" max="15" placeholder="auto"></div>
        <div class="fld"><label>&nbsp;</label><label class="check"><input type="checkbox" name="is_featured" value="1" <?= $d['is_featured'] ? 'checked' : '' ?>> Feature on homepage</label></div>
      </div>
      <div class="fld"><label>Description</label><textarea class="input" name="description"><?= e($d['description']) ?></textarea></div>
      <div class="fld"><label>Rules</label><textarea class="input" name="rules" style="min-height:200px"><?= e($d['rules']) ?></textarea></div>
    </div>
    <?php if ($regList): ?>
    <div class="card mt2"><h4>Registrations (<?= count($regList) ?>)</h4><table class="tbl"><tr><th>Gamer</th><th>In-game ID</th><th>Team</th><th>Payment</th><th>Status</th><th>When</th></tr>
      <?php foreach ($regList as $r): ?><tr><td><a href="<?= url('admin/player.php?id=' . $r['user_id']) ?>"><?= e($r['username']) ?></a></td><td class="mono small"><?= e($r['in_game_id']) ?></td><td class="small"><?= e($r['team_name']) ?><div class="tiny muted"><?= e($r['teammates']) ?></div></td><td class="small mono"><?= e($r['reference']) ?><div class="tiny muted"><?= $r['method'] ? PAY_METHODS[$r['method']] : '' ?></div></td><td><?= status_badge($r['status']) ?></td><td class="small muted"><?= time_ago($r['created_at']) ?></td></tr><?php endforeach; ?></table></div>
    <?php endif; ?>
  </div>
  <div>
    <div class="card glow" style="position:sticky;top:90px"><h4>Fees & prizes <?= $moneyLocked ? '<i class="bi bi-lock-fill gold" title="Locked: players registered"></i>' : '' ?></h4>
      <div class="grid g2" style="gap:0 12px">
        <div class="fld"><label>Entry fee (GH₵)</label><input class="input" type="number" step="0.01" min="0" name="entry_fee" value="<?= e($d['entry_fee']) ?>" <?= $moneyLocked ? 'readonly' : '' ?>></div>
        <div class="fld"><label>Sponsor top-up (GH₵)</label><input class="input" type="number" step="0.01" min="0" name="sponsor_prize" value="<?= e($d['sponsor_prize']) ?>"></div>
        <div class="fld"><label>Prize pool %</label><input class="input" type="number" step="0.01" min="0" max="100" name="prize_pct" value="<?= e($d['prize_pct']) ?>" <?= $moneyLocked ? 'readonly' : '' ?>></div>
        <div class="fld"><label>Platform %</label><input class="input" type="number" step="0.01" min="0" max="100" name="platform_pct" value="<?= e($d['platform_pct']) ?>" <?= $moneyLocked ? 'readonly' : '' ?>></div>
      </div>
      <div class="fld"><label>Prize split by place (%)</label><input class="input" name="prize_split" value="<?= e($d['prize_split']) ?>" <?= $moneyLocked ? 'readonly' : '' ?>><div class="help">Comma separated, must total 100. Remainder of the fee after prize % and platform % is payment costs & reserve.</div></div>
      <div class="breakdown" id="prizeCalc"></div>
      <?php if (!real_money_enabled()): ?><p class="tiny muted mt1"><span class="sim-tag">SIMULATED</span> Compliance gate is closed: this tournament runs with simulated money.</p><?php endif; ?>
      <div class="row mt2" style="gap:8px">
        <button class="btn btn-gold grow"><?= $t ? 'Save changes' : 'Save draft' ?></button>
        <?php if (!$t): ?><button class="btn btn-blue grow" name="submit_for" value="approval">Submit for approval</button><?php endif; ?>
      </div>
    </div>
  </div>
</form>
<?php require __DIR__ . '/_footer.php';
