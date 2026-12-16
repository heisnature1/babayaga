<?php
require __DIR__ . '/includes/bootstrap.php';
$me = current_user();
if ($me && !$me['phone_verified_at']) redirect('verify-otp.php');

$games = game_stats();
$featured = tournaments_query("t.status = 'open' AND t.reg_closes_at > NOW()", [], 't.is_featured DESC, t.starts_at ASC', 6);
$top = rows("SELECT l.*, u.username, p.avatar, p.level FROM leaderboards l JOIN users u ON u.id = l.user_id JOIN gamer_profiles p ON p.user_id = u.id
             WHERE l.scope = 'overall' AND u.status = 'active' ORDER BY l.points DESC, l.wins DESC LIMIT 5");
$totals = row("SELECT (SELECT COUNT(*) FROM users) players, (SELECT COUNT(*) FROM tournaments WHERE status IN ('open','live')) active_t,
               (SELECT COALESCE(SUM(amount),0) FROM prize_distributions WHERE status = 'paid') paid");

function hero_block(bool $guest): void { ?>
  <section class="hero">
    <div class="hero-inner">
      <h1><span class="text-chrome">BABAYAGA</span><br><span class="text-grad">E-GAMES</span></h1>
      <div class="slogan">PLAY. COMPETE. DOMINATE.</div>
      <p>Join thousands of gamers competing for championship prizes.</p>
      <div class="row mt2">
        <a class="btn btn-gold btn-lg" href="<?= url('tournaments.php') ?>">Explore Tournaments <i class="bi bi-arrow-right"></i></a>
        <a class="btn btn-ghost btn-lg" href="<?= url($guest ? 'register.php' : 'tournaments.php?fee=low') ?>"><i class="bi bi-lightning-charge-fill gold"></i> Join Competition</a>
      </div>
    </div>
    <div class="hero-art"><img src="<?= asset('img/logo.png') ?>" alt="BABAYAGA E-GAMES"></div>
  </section>
<?php }

if (!$me):
  $pageTitle = 'Play. Compete. Dominate.';
  require __DIR__ . '/includes/layout/pub_header.php'; ?>
<div class="pub-wrap">
  <?php hero_block(true); ?>
  <div class="feature-strip">
    <div><i class="bi bi-trophy"></i><div><b>Real prizes in GHS</b><div class="small muted">Disclosed before you register</div></div></div>
    <div><i class="bi bi-lightning-charge"></i><div><b>Low entry fees</b><div class="small muted">From GH₵2 per tournament</div></div></div>
    <div><i class="bi bi-shield-check"></i><div><b>Verified results</b><div class="small muted">Evidence + admin review</div></div></div>
    <div><span class="flag-gh" style="width:34px;height:23px"></span><div><b>Built for Ghana</b><div class="small muted">MoMo · Telecel Cash · AT Money</div></div></div>
  </div>

  <div class="section">
    <div class="section-h"><h2>How it works</h2></div>
    <div class="steps">
      <div><b>01</b>Create account & verify phone (OTP)</div>
      <div><b>02</b>Pick a game & tournament</div>
      <div><b>03</b>Review rules, fee & prize pool</div>
      <div><b>04</b>Pay with Mobile Money or card</div>
      <div><b>05</b>Play, report results, climb the ranks</div>
    </div>
  </div>

  <div class="section">
    <div class="section-h"><h2>Popular <span class="gold">Games</span></h2><a href="<?= url('games.php') ?>">View all <i class="bi bi-arrow-right"></i></a></div>
    <div class="games-grid"><?php foreach (array_slice($games, 0, 8) as $g) echo game_card($g); ?></div>
  </div>

  <div class="section">
    <div class="section-h"><h2>Open <span class="gold">Tournaments</span></h2><a href="<?= url('tournaments.php') ?>">All tournaments <i class="bi bi-arrow-right"></i></a></div>
    <div class="t-grid"><?php foreach ($featured as $t) echo t_card($t); ?></div>
  </div>

  <div class="section grid g3">
    <div class="stat"><div class="ic"><i class="bi bi-people-fill"></i></div><div><b><?= number_format((int)$totals['players']) ?></b><span>Registered gamers</span></div></div>
    <div class="stat"><div class="ic b"><i class="bi bi-trophy-fill"></i></div><div><b><?= (int)$totals['active_t'] ?></b><span>Active tournaments</span></div></div>
    <div class="stat"><div class="ic p"><i class="bi bi-cash-coin"></i></div><div><b><?= money0($totals['paid']) ?></b><span>Verified prizes paid <?= real_money_enabled() ? '' : '<span class="sim-tag">SIM</span>' ?></span></div></div>
  </div>
</div>
<?php require __DIR__ . '/includes/layout/pub_footer.php'; exit; endif;

// ------------------------------------------------------------------ logged-in dashboard
$pageTitle = 'Dashboard'; $active = 'home';
$w = wallet_for((int)$me['id']);
$lb = row("SELECT * FROM leaderboards WHERE user_id = ? AND scope = 'overall'", [$me['id']]) ?? ['tournaments_played' => 0, 'wins' => 0, 'losses' => 0, 'matches_played' => 0];
$winRate = $lb['matches_played'] ? round($lb['wins'] / $lb['matches_played'] * 100) : 0;
$rank = (int)val("SELECT COUNT(*) + 1 FROM leaderboards WHERE scope = 'overall' AND points > COALESCE((SELECT points FROM leaderboards WHERE user_id = ? AND scope = 'overall'), -1)", [$me['id']]);
$next = tournaments_query("t.status IN ('open','closed','live') AND t.id IN (SELECT tournament_id FROM tournament_registrations WHERE user_id = ? AND status = 'confirmed')", [$me['id']], 't.starts_at ASC', 1)[0] ?? null;
$nextMatch = row("SELECT m.*, t.name tname, u1.username p1, u2.username p2 FROM matches m JOIN tournaments t ON t.id = m.tournament_id
                  LEFT JOIN users u1 ON u1.id = m.player1_id LEFT JOIN users u2 ON u2.id = m.player2_id
                  WHERE (m.player1_id = ? OR m.player2_id = ?) AND m.status IN ('scheduled','awaiting_confirmation') ORDER BY m.scheduled_at LIMIT 1", [$me['id'], $me['id']]);
require __DIR__ . '/includes/layout/header.php';
hero_block(false); ?>

<div class="grid dash3 mt3">
  <div class="card glow profile-card">
    <img class="avatar-xl" src="<?= e(avatar_url($me)) ?>" alt="">
    <div class="grow">
      <h3 class="mb0"><?= e($me['username']) ?> <?php if ($me['kyc_status'] === 'verified'): ?><i class="bi bi-patch-check-fill blue" title="Verified"></i><?php endif; ?></h3>
      <div class="small muted"><?= e($me['gamer_id']) ?> · Rank #<?= $rank ?> · 🇬🇭 Ghana</div>
      <div class="row between mt2 small"><b class="gold">Level <?= (int)$me['level'] ?></b><span class="muted"><?= (int)$me['xp'] % 1000 ?> / 1,000 XP</span></div>
      <div class="xpbar mt1" style="height:9px"><span style="width:<?= ((int)$me['xp'] % 1000) / 10 ?>%"></span></div>
    </div>
  </div>
  <div class="card">
    <div class="card-h"><h4><i class="bi bi-wallet2 gold"></i> My Wallet</h4><?= real_money_enabled() ? '' : '<span class="sim-tag">SIMULATED</span>' ?></div>
    <div class="t-prize" style="font-size:2.6rem"><?= money($w['deposit_balance'] + $w['prize_balance'] + $w['promo_balance']) ?></div>
    <div class="small muted">Withdrawable: <b class="green"><?= money($w['prize_balance']) ?></b> · Pending: <b class="gold"><?= money($w['pending_winnings']) ?></b></div>
    <div class="row mt2" style="gap:8px"><a class="btn btn-gold btn-sm grow" href="<?= url('wallet.php#deposit') ?>">Deposit</a><a class="btn btn-ghost btn-sm grow" href="<?= url('wallet.php#withdraw') ?>">Withdraw</a></div>
  </div>
  <div class="card">
    <?php if ($nextMatch): ?>
      <div class="card-h"><h4><i class="bi bi-controller gold"></i> Next Match</h4><span class="badge-st st-blue"><?= e($nextMatch['code']) ?></span></div>
      <div class="small muted"><?= e($nextMatch['tname']) ?></div>
      <h3 class="mt1 mb0"><?= e($nextMatch['p1'] ?? 'TBD') ?> <span class="gold">vs</span> <?= e($nextMatch['p2'] ?? 'TBD') ?></h3>
      <div class="countdown mt1" data-countdown="<?= gmdate('c', strtotime($nextMatch['scheduled_at'])) ?>" data-done="MATCH TIME">--:--:--</div>
      <a class="btn btn-blue btn-sm btn-block mt2" href="<?= url('match.php?id=' . $nextMatch['id']) ?>">Open Match Room <i class="bi bi-arrow-right"></i></a>
    <?php else: ?>
      <div class="card-h"><h4><i class="bi bi-controller gold"></i> Next Match</h4></div>
      <p class="muted">No matches assigned yet. Register for a tournament to get matched.</p>
      <a class="btn btn-gold btn-sm btn-block" href="<?= url('tournaments.php') ?>">Find a tournament</a>
    <?php endif; ?>
  </div>
</div>

<div class="grid g4 mt2">
  <div class="stat"><div class="ic"><i class="bi bi-trophy"></i></div><div><b><?= (int)$lb['tournaments_played'] ?></b><span>Tournaments</span></div></div>
  <div class="stat"><div class="ic g"><i class="bi bi-award"></i></div><div><b><?= (int)$lb['wins'] ?></b><span>Wins</span></div></div>
  <div class="stat"><div class="ic b"><i class="bi bi-graph-up-arrow"></i></div><div><b><?= $winRate ?>%</b><span>Win rate</span></div></div>
  <div class="stat"><div class="ic p"><i class="bi bi-cash-coin"></i></div><div><b><?= money0($w['total_prizes']) ?></b><span>Prizes won</span></div></div>
</div>

<?php if ($next): ?>
<div class="card mt2" style="background:radial-gradient(500px 200px at 90% 50%,rgba(25,210,124,.18),transparent 70%),radial-gradient(400px 200px at 0 0,rgba(245,183,10,.12),transparent 70%),var(--panel)">
  <div class="row between center">
    <div>
      <div class="gold small" style="letter-spacing:2px;font-weight:700">YOUR NEXT TOURNAMENT</div>
      <h2 class="mb0 text-grad" style="font-size:2.6rem"><?= e($next['name']) ?></h2>
      <div class="muted"><i class="bi bi-calendar-event"></i> <?= fmt_date($next['starts_at']) ?> · <?= e($next['game_name']) ?> · <?= FORMAT_LABELS[$next['format']] ?></div>
    </div>
    <div style="text-align:right"><div class="countdown" data-countdown="<?= gmdate('c', strtotime($next['starts_at'])) ?>">--</div>
      <a class="btn btn-gold mt1" href="<?= url('tournament.php?slug=' . urlencode($next['slug'])) ?>">View Tournament <i class="bi bi-arrow-right"></i></a></div>
  </div>
</div>
<?php endif; ?>

<div class="section">
  <div class="section-h"><h2>Popular <span class="gold">Games</span></h2><a href="<?= url('games.php') ?>">View all <i class="bi bi-arrow-right"></i></a></div>
  <div class="games-grid"><?php foreach (array_slice($games, 0, 4) as $g) echo game_card($g); ?></div>
</div>

<div class="section grid split21">
  <div>
    <div class="section-h"><h2>Open <span class="gold">Tournaments</span></h2><a href="<?= url('tournaments.php') ?>">See all <i class="bi bi-arrow-right"></i></a></div>
    <div class="t-grid" style="grid-template-columns:repeat(auto-fill,minmax(280px,1fr))"><?php foreach (array_slice($featured, 0, 4) as $t) echo t_card($t); ?></div>
  </div>
  <div>
    <div class="section-h"><h2>Top <span class="gold">Gamers</span></h2><a href="<?= url('leaderboard.php') ?>">Full board</a></div>
    <div class="table-wrap"><table class="tbl">
      <?php foreach ($top as $i => $r): ?>
      <tr class="<?= $r['user_id'] == $me['id'] ? 'me-row' : '' ?>"><td><span class="rank-badge r<?= $i + 1 ?>"><?= $i + 1 ?></span></td><td><?= user_cell($r) ?></td><td class="num"><b><?= (int)$r['wins'] ?></b> <span class="muted small">W</span></td><td class="num gold"><?= money0($r['prizes_total']) ?></td></tr>
      <?php endforeach; ?>
    </table></div>
  </div>
</div>
<?php require __DIR__ . '/includes/layout/footer.php';
