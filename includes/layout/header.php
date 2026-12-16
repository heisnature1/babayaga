<?php
/** Player app shell. Expects $pageTitle, $active. */
$me = current_user();
$unread = $me ? unread_count((int)$me['id']) : 0;
$myLive = $me ? (int)val("SELECT COUNT(*) FROM matches WHERE (player1_id = ? OR player2_id = ?) AND status IN ('scheduled','awaiting_confirmation')", [$me['id'], $me['id']]) : 0;
$nav = [
    ['index.php', 'house-door-fill', 'Home', 'home'],
    ['games.php', 'controller', 'Explore Games', 'games'],
    ['tournaments.php', 'trophy-fill', 'Tournaments', 'tournaments'],
    ['live.php', 'broadcast', 'Live Matches', 'live'],
    ['matches.php', 'joystick', 'My Matches', 'matches', $myLive],
    ['leaderboard.php', 'bar-chart-fill', 'Leaderboard', 'leaderboard'],
    ['wallet.php', 'wallet2', 'My Wallet', 'wallet'],
    ['transactions.php', 'receipt', 'Transactions', 'transactions'],
    ['notifications.php', 'bell-fill', 'Notifications', 'notifications', $unread],
    ['profile.php', 'person-badge-fill', 'My Profile', 'profile'],
    ['settings.php', 'gear-fill', 'Settings', 'settings'],
    ['support.php', 'life-preserver', 'Help & Support', 'support'],
];
$xpInLevel = $me ? ((int)$me['xp'] % 1000) : 0;
require __DIR__ . '/head.php';
?>
<body class="has-bottom">
<div class="app">
  <aside class="sidebar">
    <a class="brand" href="<?= url('index.php') ?>"><img src="<?= asset('img/emblem.png') ?>" alt=""><div><b class="text-chrome">BABAYAGA</b><small>E-GAMES</small></div></a>
    <nav class="nav">
      <?php foreach ($nav as $n): ?>
        <a href="<?= url($n[0]) ?>" class="<?= ($active ?? '') === $n[3] ? 'active' : '' ?>"><i class="bi bi-<?= $n[1] ?>"></i><?= $n[2] ?><?php if (!empty($n[4])): ?><span class="pill"><?= (int)$n[4] ?></span><?php endif; ?></a>
      <?php endforeach; ?>
      <div class="nav-label">Account</div>
      <?php if ($me): ?>
        <form method="post" action="<?= url('logout.php') ?>"><?= csrf_field() ?><button class="btn btn-ghost btn-block btn-sm" style="margin-top:4px"><i class="bi bi-box-arrow-left"></i> Logout</button></form>
      <?php else: ?>
        <a href="<?= url('login.php') ?>"><i class="bi bi-box-arrow-in-right"></i>Login</a>
        <a href="<?= url('register.php') ?>"><i class="bi bi-person-plus"></i>Create Account</a>
      <?php endif; ?>
    </nav>
  </aside>
  <div class="main">
    <?php if (!real_money_enabled()): ?><div class="sim-banner"><i class="bi bi-shield-lock"></i> <b>DEMO MODE</b> — payments, prizes and payouts are <b>SIMULATED</b>. Real-money competitions stay disabled until regulatory and payment-provider approvals are in place.</div><?php endif; ?>
    <header class="topbar">
      <button class="icon-btn burger" aria-label="Menu"><i class="bi bi-list"></i></button>
      <h1 class="t-title hide-sm"><?= e($pageTitle ?? '') ?></h1>
      <div class="grow"></div>
      <span class="chip hide-sm"><span class="flag-gh"></span> Ghana</span>
      <span class="chip"><span class="live-dot"></span><span class="hide-sm">Online:</span> <b id="onlineCount"><?= number_format(online_count()) ?></b></span>
      <?php if ($me): ?>
        <div class="dropdown">
          <button class="icon-btn" id="notifBtn" aria-label="Notifications"><i class="bi bi-bell"></i><?php if ($unread): ?><span class="dot"><?= $unread > 99 ? '99+' : $unread ?></span><?php endif; ?></button>
          <div class="dropdown-menu" id="notifMenu">
            <div class="dm-h"><b>Notifications</b><a href="#" id="markAllRead" class="small">Mark all read</a></div>
            <div class="dm-list" id="notifList"></div>
            <a href="<?= url('notifications.php') ?>" class="btn btn-ghost btn-block btn-sm" style="border-radius:0">View all</a>
          </div>
        </div>
        <a class="me" href="<?= url('profile.php') ?>">
          <img src="<?= e(avatar_url($me)) ?>" alt="">
          <div class="hide-sm"><b><?= e($me['username']) ?></b><small>Lv.<?= (int)$me['level'] ?> · <?= $xpInLevel ?>/1000 XP</small><div class="xpbar mt1"><span style="width:<?= $xpInLevel / 10 ?>%"></span></div></div>
        </a>
      <?php else: ?>
        <a class="btn btn-ghost btn-sm" href="<?= url('login.php') ?>">Login</a>
        <a class="btn btn-gold btn-sm" href="<?= url('register.php') ?>">Sign Up</a>
      <?php endif; ?>
    </header>
    <main class="content">
      <?= flashes() ?>
