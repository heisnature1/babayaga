<?php
require __DIR__ . '/includes/bootstrap.php';
$me = current_user();
$t = tournaments_query('t.slug = ?', [qs('slug')], 't.id', 1)[0] ?? null;
if (!$t || in_array($t['status'], ['draft', 'pending_approval'], true)) { http_response_code(404); flash('warning', 'Tournament not found.'); redirect('tournaments.php'); }
$pageTitle = $t['name']; $active = 'tournaments';
$bdFull = prize_breakdown($t);
$bdNow = prize_breakdown($t, max(1, (int)$t['regs']));
$regOpen = $t['status'] === 'open' && strtotime($t['reg_closes_at']) > time() && $t['regs'] < $t['max_participants'];
$myReg = $me ? row("SELECT r.*, p.reference, p.status pay_status FROM tournament_registrations r LEFT JOIN payment_transactions p ON p.id = r.payment_id WHERE r.tournament_id = ? AND r.user_id = ?", [$t['id'], $me['id']]) : null;
$w = $me ? wallet_for((int)$me['id']) : null;
$walletFunds = $w ? (float)$w['deposit_balance'] + (float)$w['promo_balance'] : 0;
$participants = rows("SELECT u.username, p.avatar, p.level, r.team_name FROM tournament_registrations r JOIN users u ON u.id = r.user_id JOIN gamer_profiles p ON p.user_id = u.id WHERE r.tournament_id = ? AND r.status = 'confirmed' ORDER BY r.confirmed_at LIMIT 200", [$t['id']]);
$game = row('SELECT * FROM games WHERE id = ?', [$t['game_id']]);
$inGameDefault = ($me && $game['account_field']) ? (string)val('SELECT ' . $game['account_field'] . ' FROM gamer_profiles WHERE user_id = ?', [$me['id']]) : '';
$prizes = rows('SELECT pd.*, u.username FROM prize_distributions pd JOIN users u ON u.id = pd.user_id WHERE pd.tournament_id = ? ORDER BY pd.position', [$t['id']]);
$hasMatches = (int)val('SELECT COUNT(*) FROM matches WHERE tournament_id = ?', [$t['id']]) > 0;
$elim = in_array($t['format'], ['single_elimination', 'double_elimination'], true);

require __DIR__ . ($me ? '/includes/layout/header.php' : '/includes/layout/pub_header.php');
if (!$me) echo '<div class="pub-wrap">'; ?>
<div class="card glow" style="padding:0;overflow:hidden">
  <div style="position:relative"><?= game_art($game, '') ?>
    <div style="position:absolute;inset:0;background:linear-gradient(90deg,rgba(7,7,11,.95) 20%,rgba(7,7,11,.3));display:flex;align-items:center;padding:24px">
      <div>
        <div class="row center" style="gap:8px"><?= status_badge($t['status'] === 'open' && !$regOpen ? 'closed' : $t['status']) ?><span class="badge-st st-purple"><?= FORMAT_LABELS[$t['format']] ?></span><span class="badge-st st-blue"><?= MODE_LABELS[$t['team_mode']] ?></span><?php if (!real_money_enabled()): ?><span class="sim-tag">SIMULATED MONEY</span><?php endif; ?></div>
        <h1 class="mt1 mb0 text-grad"><?= e($t['name']) ?></h1>
        <div class="muted"><?= e($t['game_name']) ?> · Starts <?= fmt_date($t['starts_at']) ?></div>
      </div>
    </div>
  </div>
</div>

<div class="grid split21 mt2">
  <div>
    <div class="grid g4">
      <div class="stat"><div class="ic"><i class="bi bi-ticket-perforated"></i></div><div><b><?= (float)$t['entry_fee'] > 0 ? money0($t['entry_fee']) : 'FREE' ?></b><span>Entry fee</span></div></div>
      <div class="stat"><div class="ic p"><i class="bi bi-trophy"></i></div><div><b><?= money0($bdFull['pool']) ?></b><span>Prize pool (full)</span></div></div>
      <div class="stat"><div class="ic b"><i class="bi bi-people"></i></div><div><b><?= (int)$t['regs'] ?>/<?= (int)$t['max_participants'] ?></b><span>Participants</span></div></div>
      <div class="stat"><div class="ic g"><i class="bi bi-hourglass-split"></i></div><div><b style="font-size:1.4rem" data-countdown="<?= gmdate('c', strtotime($t['status'] === 'open' ? $t['reg_closes_at'] : $t['starts_at'])) ?>" data-done="<?= $t['status'] === 'open' ? 'CLOSED' : 'STARTED' ?>">--</b><span><?= $t['status'] === 'open' ? 'Registration closes' : 'Starts' ?></span></div></div>
    </div>

    <div class="card mt2">
      <div class="card-h"><h3 class="panel-title"><i class="bi bi-cash-stack"></i> Prize breakdown</h3><span class="small muted">Disclosed before registration</span></div>
      <div class="grid g2">
        <div class="breakdown">
          <div class="muted small" style="justify-content:flex-start;text-transform:uppercase;letter-spacing:1px">At full capacity (<?= (int)$t['max_participants'] ?> players)</div>
          <div><span>Gross entries (<?= (int)$t['max_participants'] ?> × <?= money($t['entry_fee']) ?>)</span><b><?= money($bdFull['gross']) ?></b></div>
          <div><span>Advertised prize allocation (<?= (float)$t['prize_pct'] ?>%)</span><b class="gold"><?= money($bdFull['pool'] - (float)$t['sponsor_prize']) ?></b></div>
          <?php if ((float)$t['sponsor_prize'] > 0): ?><div><span>Sponsored top-up</span><b class="gold">+<?= money($t['sponsor_prize']) ?></b></div><?php endif; ?>
          <div><span>Platform allocation (<?= (float)$t['platform_pct'] ?>%)</span><b><?= money($bdFull['platform']) ?></b></div>
          <div><span>Payment costs & reserve (<?= (float)$t['reserve_pct'] ?>%)</span><b><?= money($bdFull['reserve']) ?></b></div>
          <div class="total"><span>Total prize pool</span><b class="gold"><?= money($bdFull['pool']) ?></b></div>
        </div>
        <div class="breakdown">
          <div class="muted small" style="justify-content:flex-start;text-transform:uppercase;letter-spacing:1px">Prize distribution</div>
          <?php foreach ($bdFull['places'] as $pos => $amt): ?>
            <div><span><i class="bi bi-trophy-fill" style="color:<?= ['', '#F5B70A', '#C0C0C0', '#CD7F32'][$pos] ?? '#888' ?>"></i> <?= ordinal($pos) ?> place (<?= $bdFull['splits'][$pos - 1] ?>%)</span><b><?= money($amt) ?></b></div>
          <?php endforeach; ?>
          <div class="total"><span>Right now (<?= (int)$t['regs'] ?> players)</span><b><?= money($bdNow['pool']) ?></b></div>
          <p class="tiny muted mb0">The pool scales with confirmed entries: prize amounts are the percentages above applied to entries actually collected.</p>
        </div>
      </div>
      <div class="bb-alert bb-alert-info small mt2 mb0"><i class="bi bi-shield-check"></i><span>Prizes are not guaranteed winnings. They are credited only after match results are verified and disputes resolved. Players must be <?= (int)setting('min_age', '18') ?>+, follow the rules and pass identity verification (KYC) before withdrawing. If the tournament is cancelled, entry fees are refunded to your wallet.</span></div>
    </div>

    <?php if ($prizes): ?>
    <div class="card mt2"><div class="card-h"><h3 class="panel-title"><i class="bi bi-award"></i> Results & prizes</h3></div>
      <div class="table-wrap"><table class="tbl"><tr><th>Place</th><th>Player</th><th class="num">Prize</th><th>Status</th></tr>
      <?php foreach ($prizes as $p): ?><tr><td><span class="rank-badge r<?= (int)$p['position'] ?>"><?= (int)$p['position'] ?></span></td><td><b><?= e($p['username']) ?></b></td><td class="num gold"><?= money($p['amount']) ?></td><td><?= status_badge($p['status'] === 'pending_approval' ? 'pending' : $p['status']) ?></td></tr><?php endforeach; ?>
      </table></div></div>
    <?php endif; ?>

    <div class="card mt2">
      <div class="card-h"><h3 class="panel-title"><i class="bi bi-diagram-3"></i> <?= $elim ? 'Bracket' : 'Standings' ?></h3><?php if ($hasMatches): ?><a class="small" href="<?= url('live.php?t=' . $t['id']) ?>">All matches</a><?php endif; ?></div>
      <?= $elim || !$hasMatches ? render_bracket($t, (int)($me['id'] ?? 0)) : render_standings($t, (int)($me['id'] ?? 0)) ?>
    </div>

    <div class="card mt2" id="rules">
      <div class="card-h"><h3 class="panel-title"><i class="bi bi-journal-text"></i> Rules</h3></div>
      <?php if ($t['description']): ?><p><?= nl2br(e($t['description'])) ?></p><?php endif; ?>
      <div class="rules"><?= e($t['rules']) ?></div>
    </div>
  </div>

  <div>
    <div class="card glow" id="register" style="position:sticky;top:90px">
      <h3 class="panel-title"><i class="bi bi-ticket-perforated"></i> Registration</h3>
      <dl class="dl mt2">
        <dt>Registration closes</dt><dd><?= fmt_date($t['reg_closes_at']) ?></dd>
        <dt>Competition date</dt><dd><?= fmt_date($t['starts_at']) ?></dd>
        <dt>Format</dt><dd><?= FORMAT_LABELS[$t['format']] ?> · <?= MODE_LABELS[$t['team_mode']] ?></dd>
        <dt>Spots left</dt><dd><?= max(0, $t['max_participants'] - $t['regs']) ?></dd>
      </dl>
      <hr class="sep">
      <?php if ($myReg && $myReg['status'] === 'confirmed'): ?>
        <div class="bb-alert bb-alert-success"><i class="bi bi-check-circle"></i><span>You're registered! Ref <?= e($myReg['reference'] ?? '') ?></span></div>
        <a class="btn btn-blue btn-block" href="<?= url('matches.php') ?>">Go to My Matches</a>
      <?php elseif (!$me): ?>
        <p class="muted">Create an account and verify your phone to register.</p>
        <a class="btn btn-gold btn-block" href="<?= url('register.php') ?>">Sign Up to Register</a>
        <a class="btn btn-ghost btn-block mt1" href="<?= url('login.php') ?>">Login</a>
      <?php elseif (!$regOpen): ?>
        <div class="bb-alert bb-alert-warning"><i class="bi bi-lock"></i><span>Registration is closed.</span></div>
      <?php elseif (!$me['phone_verified_at']): ?>
        <a class="btn btn-gold btn-block" href="<?= url('verify-otp.php') ?>">Verify phone to register</a>
      <?php else: ?>
        <?php if ($myReg && $myReg['status'] === 'pending_payment' && $myReg['reference']): ?>
          <div class="bb-alert bb-alert-warning small"><i class="bi bi-hourglass"></i><span>A payment is pending. <a href="<?= url('pay.php?ref=' . urlencode($myReg['reference'])) ?>">Check status</a> or pay again below.</span></div>
        <?php endif; ?>
        <form method="post" action="<?= url('checkout.php') ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="tournament_id" value="<?= (int)$t['id'] ?>">
          <input type="hidden" name="idem" value="<?= bin2hex(random_bytes(16)) ?>">
          <div class="fld"><label>In-game ID / username</label><input class="input" name="in_game_id" value="<?= e($inGameDefault ?: $me['username']) ?>" required maxlength="60"></div>
          <?php if ($t['team_mode'] !== '1v1'): ?>
            <div class="fld"><label>Team name</label><input class="input" name="team_name" required maxlength="60"></div>
            <div class="fld"><label>Teammates' BABAYAGA usernames</label><input class="input" name="teammates" placeholder="comma separated" required maxlength="255"><div class="help">You register as captain. The captain reports results for the team.</div></div>
          <?php endif; ?>
          <?php if ((float)$t['entry_fee'] > 0): ?>
          <div class="fld"><label>Payment method</label>
            <div class="pay-methods">
              <div class="pay-opt"><input type="radio" name="method" id="pm-wallet" value="wallet" <?= $walletFunds >= (float)$t['entry_fee'] ? 'checked' : 'disabled' ?>><label for="pm-wallet"><span class="pm-logo pm-wallet">BBY</span><span>Wallet<br><small class="muted"><?= money($walletFunds) ?></small></span></label></div>
              <div class="pay-opt"><input type="radio" name="method" id="pm-mtn" value="mtn_momo" <?= $walletFunds < (float)$t['entry_fee'] ? 'checked' : '' ?>><label for="pm-mtn"><span class="pm-logo pm-mtn">MTN<br>MoMo</span>MTN MoMo</label></div>
              <div class="pay-opt"><input type="radio" name="method" id="pm-tel" value="telecel_cash"><label for="pm-tel"><span class="pm-logo pm-telecel">telecel</span>Telecel Cash</label></div>
              <div class="pay-opt"><input type="radio" name="method" id="pm-at" value="at_money"><label for="pm-at"><span class="pm-logo pm-at">AT</span>AT Money</label></div>
              <div class="pay-opt"><input type="radio" name="method" id="pm-card" value="card"><label for="pm-card"><span class="pm-logo pm-card"><i class="bi bi-credit-card"></i></span>Bank Card</label></div>
            </div>
          </div>
          <div class="fld"><label>Mobile money number</label><input class="input" name="msisdn" value="<?= e($me['phone']) ?>" inputmode="tel"></div>
          <?php else: ?><input type="hidden" name="method" value="wallet"><?php endif; ?>
          <div class="breakdown mb2">
            <div><span>Entry fee</span><b><?= money($t['entry_fee']) ?></b></div>
            <div><span>Processing fee</span><b>GH₵0.00</b></div>
            <div class="total"><span>Total payable</span><b class="gold"><?= money($t['entry_fee']) ?></b></div>
          </div>
          <label class="check fld"><input type="checkbox" name="read" value="1" required><span class="small">I have read the <a href="#rules">rules</a>, the registration fee and the prize breakdown above.</span></label>
          <label class="check fld"><input type="checkbox" name="terms" value="1" required><span class="small">I accept the tournament terms, fair-play policy, and understand prizes are paid only after verification.</span></label>
          <button class="btn btn-gold btn-block btn-lg"><?= (float)$t['entry_fee'] > 0 ? 'Pay ' . money($t['entry_fee']) . ' & Register' : 'Register Free' ?> <i class="bi bi-arrow-right"></i></button>
          <p class="tiny muted mt1 mb0" style="text-align:center"><i class="bi bi-lock-fill"></i> Registration is confirmed only after the payment is verified on our server.</p>
        </form>
      <?php endif; ?>
    </div>

    <div class="card mt2">
      <div class="card-h"><h4>Participants (<?= count($participants) ?>)</h4></div>
      <?php if (!$participants): ?><p class="muted mb0">Be the first to register.</p><?php endif; ?>
      <div style="display:flex;flex-wrap:wrap;gap:8px">
        <?php foreach ($participants as $p): ?><a class="chip" href="<?= url('profile.php?u=' . urlencode($p['username'])) ?>" style="padding:4px 10px 4px 4px"><img src="<?= e(avatar_url($p)) ?>" style="width:24px;height:24px;border-radius:50%"><?= e($p['team_name'] ?: $p['username']) ?></a><?php endforeach; ?>
      </div>
    </div>
  </div>
</div>
<?php if (!$me) { echo '</div>'; require __DIR__ . '/includes/layout/pub_footer.php'; } else require __DIR__ . '/includes/layout/footer.php';
