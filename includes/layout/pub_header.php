<?php require __DIR__ . '/head.php'; ?>
<body>
<?php if (!real_money_enabled()): ?><div class="sim-banner"><i class="bi bi-shield-lock"></i> <b>DEMO MODE</b> — all payments and prizes are <b>SIMULATED</b> until regulatory approvals are complete.</div><?php endif; ?>
<nav class="pub-nav">
  <a class="brand" style="padding:0" href="<?= url('index.php') ?>"><img src="<?= asset('img/emblem.png') ?>" alt="" style="width:42px;height:42px"><div><b class="text-chrome">BABAYAGA</b><small>E-GAMES</small></div></a>
  <div class="links">
    <a href="<?= url('index.php') ?>">Home</a><a href="<?= url('tournaments.php') ?>">Tournaments</a><a href="<?= url('games.php') ?>">Games</a><a href="<?= url('leaderboard.php') ?>">Leaderboard</a><a href="<?= url('live.php') ?>">Live</a>
  </div>
  <div class="grow"></div>
  <span class="chip hide-sm"><span class="live-dot"></span> <?= number_format(online_count()) ?> online</span>
  <a class="btn btn-ghost btn-sm" href="<?= url('login.php') ?>">Login</a>
  <a class="btn btn-gold btn-sm" href="<?= url('register.php') ?>">Sign Up</a>
</nav>
<?php $__f = flashes(); if ($__f): ?><div class="pub-wrap" style="padding-bottom:0"><?= $__f ?></div><?php endif; ?>
