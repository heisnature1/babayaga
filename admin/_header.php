<?php
/** Admin shell. Expects $pageTitle, $active. */
$A = current_admin();
$cnt = row("SELECT
  (SELECT COUNT(*) FROM withdrawals WHERE status = 'pending') wd,
  (SELECT COUNT(*) FROM disputes WHERE status IN ('open','under_review')) disp,
  (SELECT COUNT(*) FROM matches WHERE status = 'awaiting_verification') ver,
  (SELECT COUNT(*) FROM tournaments WHERE status = 'pending_approval') tap,
  (SELECT COUNT(*) FROM support_tickets WHERE status = 'open') tix,
  (SELECT COUNT(*) FROM users WHERE kyc_status = 'pending') kyc,
  (SELECT COUNT(*) FROM prize_distributions WHERE status = 'pending_approval') prz");
$nav = [
  'Overview' => [['index.php', 'speedometer2', 'Dashboard & Analytics', 'dashboard', 'dashboard', 0]],
  'Players' => [['players.php', 'people-fill', 'Gamer Management', 'players', 'players.view', $cnt['kyc']]],
  'Competition' => [
    ['tournaments.php', 'trophy-fill', 'Tournaments', 'tournaments', 'tournaments', $cnt['tap']],
    ['matches.php', 'controller', 'Match Verification', 'matches', 'matches', $cnt['ver']],
    ['disputes.php', 'exclamation-diamond-fill', 'Disputes', 'disputes', 'disputes.view', $cnt['disp']],
    ['games.php', 'joystick', 'Games', 'games', 'games', 0],
    ['leaderboard.php', 'bar-chart-fill', 'Leaderboards', 'leaderboard', 'leaderboard', 0],
  ],
  'Money' => [
    ['payments.php', 'credit-card-fill', 'Payments', 'payments', 'payments', 0],
    ['wallets.php', 'wallet2', 'Wallets & Ledger', 'wallets', 'wallets', 0],
    ['withdrawals.php', 'cash-stack', 'Withdrawals', 'withdrawals', 'withdrawals', $cnt['wd']],
    ['prizes.php', 'award-fill', 'Prize Distribution', 'prizes', 'prizes', $cnt['prz']],
    ['finance.php', 'graph-up-arrow', 'Financial Reports', 'finance', 'finance', 0],
  ],
  'Engagement' => [
    ['promotions.php', 'megaphone-fill', 'Promotions', 'promotions', 'promotions', 0],
    ['support.php', 'life-preserver', 'Customer Support', 'support', 'support', $cnt['tix']],
  ],
  'System' => [
    ['staff.php', 'person-badge-fill', 'Staff & Roles', 'staff', 'staff', 0],
    ['settings.php', 'sliders', 'Platform Settings', 'settings', 'settings', 0],
    ['audit.php', 'journal-text', 'Audit Logs', 'audit', 'audit', 0],
  ],
];
require ROOT_PATH . '/includes/layout/head.php';
?>
<body class="admin">
<div class="app">
  <aside class="sidebar">
    <a class="brand" href="<?= url('admin/index.php') ?>"><img src="<?= asset('img/emblem.png') ?>" alt=""><div><b class="text-chrome">BABAYAGA</b><small>ADMIN CONSOLE</small></div></a>
    <nav class="nav">
      <?php foreach ($nav as $section => $items): $vis = array_filter($items, fn($n) => admin_can($n[4])); if (!$vis) continue; ?>
        <div class="nav-label"><?= $section ?></div>
        <?php foreach ($vis as $n): ?><a href="<?= url('admin/' . $n[0]) ?>" class="<?= ($active ?? '') === $n[3] ? 'active' : '' ?>"><i class="bi bi-<?= $n[1] ?>"></i><?= $n[2] ?><?php if ($n[5]): ?><span class="pill"><?= (int)$n[5] ?></span><?php endif; ?></a><?php endforeach; ?>
      <?php endforeach; ?>
      <div class="nav-label">Me</div>
      <a href="<?= url('admin/account.php') ?>" class="<?= ($active ?? '') === 'account' ? 'active' : '' ?>"><i class="bi bi-person-circle"></i>My Account</a>
      <a href="<?= url('index.php') ?>" target="_blank"><i class="bi bi-box-arrow-up-right"></i>View player site</a>
      <form method="post" action="<?= url('admin/logout.php') ?>"><?= csrf_field() ?><button class="btn btn-ghost btn-block btn-sm mt1"><i class="bi bi-box-arrow-left"></i> Logout</button></form>
    </nav>
  </aside>
  <div class="main">
    <?php if (!real_money_enabled()): ?><div class="sim-banner"><i class="bi bi-shield-lock"></i> <b>COMPLIANCE GATE CLOSED</b> — platform runs in SIMULATION mode. Real-money competitions are disabled. <?php if (admin_can('settings')): ?><a href="<?= url('admin/settings.php#gate') ?>" style="color:#fff;text-decoration:underline">Review gate</a><?php endif; ?></div><?php endif; ?>
    <header class="topbar">
      <button class="icon-btn burger" aria-label="Menu"><i class="bi bi-list"></i></button>
      <h1 class="t-title"><?= e($pageTitle ?? 'Admin') ?></h1>
      <div class="grow"></div>
      <span class="chip hide-sm"><span class="live-dot"></span> <?= number_format(online_count()) ?> gamers online</span>
      <span class="chip hide-sm"><?= admin_sudo_ok() ? '<i class="bi bi-unlock-fill green"></i> Elevated' : '<i class="bi bi-lock-fill muted"></i> Standard' ?></span>
      <a class="me" href="<?= url('admin/account.php') ?>"><img src="<?= url('api/avatar.php?n=' . urlencode($A['username'])) ?>" alt=""><div class="hide-sm"><b><?= e($A['full_name']) ?></b><small><span class="role-tag role-<?= $A['role'] ?>"><?= label($A['role']) ?></span></small></div></a>
    </header>
    <main class="content">
      <?php if ($A['must_change_password']): ?><div class="bb-alert bb-alert-danger"><i class="bi bi-shield-exclamation"></i><span>You are using a <b>temporary bootstrap password</b>. <a href="<?= url('admin/account.php') ?>">Change it now</a> before going live.</span></div><?php endif; ?>
      <?= flashes() ?>
