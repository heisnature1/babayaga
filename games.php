<?php
require __DIR__ . '/includes/bootstrap.php';
$me = current_user();
$pageTitle = 'Explore Games'; $active = 'games';
$games = game_stats();
require __DIR__ . ($me ? '/includes/layout/header.php' : '/includes/layout/pub_header.php');
if (!$me) echo '<div class="pub-wrap">'; ?>
<div class="section-h"><div><h2>Explore <span class="gold">Games</span></h2><p class="muted mb0">Pick your battlefield. Every game runs verified-result tournaments with prizes disclosed up front.</p></div></div>
<div class="games-grid"><?php foreach ($games as $g) echo game_card($g); ?></div>
<div class="card mt3"><div class="row center"><i class="bi bi-plus-circle gold" style="font-size:2rem"></i><div class="grow"><h4 class="mb0">Want another game?</h4><span class="muted">We add titles based on community demand. Tell us what you play.</span></div><a class="btn btn-ghost" href="<?= url('support.php') ?>">Suggest a game</a></div></div>
<?php if (!$me) { echo '</div>'; require __DIR__ . '/includes/layout/pub_footer.php'; } else require __DIR__ . '/includes/layout/footer.php';
