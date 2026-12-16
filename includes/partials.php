<?php
/** Reusable UI fragments for player pages. */

function tournaments_query(string $where = '1=1', array $params = [], string $order = 't.starts_at ASC', int $limit = 60): array
{
    return rows("SELECT t.*, g.name game_name, g.slug game_slug, g.short_name, g.color_a, g.color_b, g.icon, g.artwork,
                 (SELECT COUNT(*) FROM tournament_registrations r WHERE r.tournament_id = t.id AND r.status = 'confirmed') regs
                 FROM tournaments t JOIN games g ON g.id = t.game_id
                 WHERE $where ORDER BY $order LIMIT $limit", $params);
}

function t_card(array $t): string
{
    $bd = prize_breakdown($t);
    $pct = $t['max_participants'] ? min(100, round($t['regs'] / $t['max_participants'] * 100)) : 0;
    $href = url('tournament.php?slug=' . urlencode($t['slug']));
    $status = $t['status'] === 'open' && strtotime($t['reg_closes_at']) < time() ? 'closed' : $t['status'];
    ob_start(); ?>
    <div class="t-card">
      <a class="t-top" href="<?= $href ?>"><?= status_badge($status) ?><?php if ($t['is_featured']): ?><span class="feat"><i class="bi bi-star-fill"></i> Featured</span><?php endif; ?>
        <?= game_art(['artwork' => $t['artwork'], 'color_a' => $t['color_a'], 'color_b' => $t['color_b'], 'icon' => $t['icon'], 'short_name' => $t['short_name']], 'sm') ?></a>
      <div class="t-body">
        <div class="small muted"><?= e($t['game_name']) ?> · <?= MODE_LABELS[$t['team_mode']] ?> · <?= FORMAT_LABELS[$t['format']] ?></div>
        <h4><a href="<?= $href ?>" style="color:#fff"><?= e($t['name']) ?></a></h4>
        <div class="row between center mt1">
          <div><div class="tiny muted">PRIZE POOL (FULL)</div><div class="t-prize"><?= $bd['pool'] > 0 ? money0($bd['pool']) : 'XP ONLY' ?></div></div>
          <div style="text-align:right"><div class="tiny muted">ENTRY</div><div class="t-prize" style="color:#fff"><?= (float)$t['entry_fee'] > 0 ? money0($t['entry_fee']) : 'FREE' ?></div></div>
        </div>
        <div class="t-meta">
          <div><i class="bi bi-people-fill"></i><?= (int)$t['regs'] ?> / <?= (int)$t['max_participants'] ?> players</div>
          <div><i class="bi bi-calendar-event"></i><?= fmt_date($t['starts_at']) ?></div>
          <div><i class="bi bi-hourglass-split"></i>Reg. closes <?= time_ago($t['reg_closes_at']) ?></div>
        </div>
        <div class="progress mb2"><span style="width:<?= $pct ?>%"></span></div>
        <div class="row" style="gap:8px;margin-top:auto">
          <a class="btn btn-ghost btn-sm grow" href="<?= $href ?>#rules">Rules</a>
          <?php if ($status === 'open'): ?><a class="btn btn-gold btn-sm grow" href="<?= $href ?>#register">Register <i class="bi bi-arrow-right"></i></a>
          <?php else: ?><a class="btn btn-ghost btn-sm grow" href="<?= $href ?>">View</a><?php endif; ?>
        </div>
      </div>
    </div>
    <?php return ob_get_clean();
}

function game_stats(): array
{
    $out = [];
    foreach (rows("SELECT g.*,
        (SELECT COUNT(*) FROM tournaments t WHERE t.game_id = g.id AND t.status = 'open' AND t.reg_closes_at > NOW()) open_t,
        (SELECT COUNT(DISTINCT r.user_id) FROM tournament_registrations r JOIN tournaments t ON t.id = r.tournament_id WHERE t.game_id = g.id AND r.status = 'confirmed') players,
        (SELECT MIN(t.entry_fee) FROM tournaments t WHERE t.game_id = g.id AND t.status = 'open') min_fee,
        (SELECT GROUP_CONCAT(DISTINCT t.format) FROM tournaments t WHERE t.game_id = g.id AND t.status IN ('open','live')) formats
        FROM games g WHERE g.is_active = 1 ORDER BY g.sort_order") as $g) {
        $pool = 0.0;
        foreach (rows("SELECT * FROM tournaments WHERE game_id = ? AND status = 'open'", [$g['id']]) as $t) $pool += prize_breakdown($t)['pool'];
        $g['pool'] = $pool; $out[] = $g;
    }
    return $out;
}

function game_card(array $g): string
{
    $fmts = $g['formats'] ? implode(', ', array_map(fn($f) => FORMAT_LABELS[$f] ?? $f, explode(',', $g['formats']))) : '—';
    ob_start(); ?>
    <div class="game-card">
      <?= game_art($g) ?>
      <div class="game-body">
        <h4><?= e($g['name']) ?></h4>
        <div class="small muted"><?= e($g['genre']) ?> · <?= e($g['platforms']) ?></div>
        <div class="kv">
          <span>Tournaments</span><b><?= $g['open_t'] ? '<span class="green">' . (int)$g['open_t'] . ' open</span>' : '<span class="muted">None open</span>' ?></b>
          <span>Players</span><b><?= number_format((int)$g['players']) ?></b>
          <span>Prize pools</span><b class="gold"><?= money0($g['pool']) ?></b>
          <span>Entry from</span><b><?= $g['min_fee'] !== null ? ((float)$g['min_fee'] > 0 ? money0($g['min_fee']) : 'Free') : '—' ?></b>
          <span>Format</span><b class="small"><?= e($fmts) ?></b>
        </div>
        <div class="actions">
          <button class="btn btn-ghost btn-sm grow" data-modal="#rules-<?= (int)$g['id'] ?>">Rules</button>
          <a class="btn btn-gold btn-sm grow" href="<?= url('tournaments.php?game=' . urlencode($g['slug'])) ?>">Register</a>
        </div>
      </div>
    </div>
    <div class="modal" id="rules-<?= (int)$g['id'] ?>"><div class="modal-box">
      <div class="modal-h"><h3><?= e($g['name']) ?> — General rules</h3><button class="modal-x">&times;</button></div>
      <div class="rules"><?= e(default_rules_text($g['slug'])) ?></div>
      <p class="small muted mt2">Each tournament can add its own rules — always read the tournament page before registering.</p>
    </div></div>
    <?php return ob_get_clean();
}

function default_rules_text(string $slug): string { return default_rules($slug); }

function user_cell(array $u, bool $link = true): string
{
    $inner = '<img src="' . e(avatar_url($u)) . '" alt=""><div><b>' . e($u['username']) . '</b>' . (isset($u['level']) ? '<small>Lv.' . (int)$u['level'] . ' · 🇬🇭</small>' : '') . '</div>';
    return $link ? '<a class="user-cell" style="color:inherit" href="' . url('profile.php?u=' . urlencode($u['username'])) . '">' . $inner . '</a>' : '<div class="user-cell">' . $inner . '</div>';
}

function pager(int $total, int $per, int $page, array $keep = []): string
{
    $pages = (int)ceil($total / $per); if ($pages <= 1) return '';
    $h = '<div class="pager">';
    for ($i = max(1, $page - 3); $i <= min($pages, $page + 3); $i++) {
        $qs = http_build_query(array_merge($keep, ['page' => $i]));
        $h .= $i === $page ? "<span>$i</span>" : '<a href="?' . e($qs) . '">' . $i . '</a>';
    }
    return $h . '</div>';
}

function render_bracket(array $t, int $meId = 0): string
{
    $matches = rows('SELECT m.*, u1.username u1, u2.username u2, b.round_name FROM matches m LEFT JOIN users u1 ON u1.id = m.player1_id LEFT JOIN users u2 ON u2.id = m.player2_id
                     LEFT JOIN tournament_brackets b ON b.id = m.bracket_id WHERE m.tournament_id = ? ORDER BY m.round_no, m.is_third_place, m.match_no', [$t['id']]);
    if (!$matches) return '<div class="empty"><i class="bi bi-diagram-3"></i>Brackets are generated when registration closes.</div>';
    $rounds = [];
    foreach ($matches as $m) $rounds[$m['is_third_place'] ? 'third' : $m['round_no']][] = $m;
    $h = '<div class="bracket">';
    foreach ($rounds as $k => $ms) {
        $h .= '<div class="b-round"><h5>' . e($k === 'third' ? '3rd Place' : ($ms[0]['round_name'] ?? 'Round ' . $k)) . '</h5>';
        foreach ($ms as $m) {
            $p = function ($slot) use ($m, $meId) {
                $id = $m['player' . $slot . '_id']; $name = $m['u' . $slot] ?? null; $score = $m['score' . $slot];
                $cls = ($m['winner_id'] && $m['winner_id'] == $id ? ' w' : '') . ($id && $id == $meId ? ' me' : '');
                $label = $name ? e($name) : ($m['status'] === 'walkover' && $m['round_no'] == 1 ? '<i class="muted">BYE</i>' : '<i class="muted">TBD</i>');
                return '<div class="p' . $cls . '"><span>' . $label . '</span><b>' . ($score !== null ? (int)$score : '') . '</b></div>';
            };
            $h .= '<a class="b-match" href="' . url('match.php?id=' . $m['id']) . '">' . $p(1) . $p(2) . '<div class="meta"><span>' . e($m['code']) . '</span><span>' . e(label($m['status'])) . '</span></div></a>';
        }
        $h .= '</div>';
    }
    return $h . '</div>';
}

function render_standings(array $t, int $meId = 0): string
{
    $rows = rows("SELECT tp.*, u.username, p.avatar, p.level,
        (SELECT COUNT(*) FROM matches m WHERE m.tournament_id = tp.tournament_id AND m.status = 'completed' AND (m.player1_id = tp.user_id OR m.player2_id = tp.user_id)) played,
        (SELECT COUNT(*) FROM matches m WHERE m.tournament_id = tp.tournament_id AND m.status IN ('completed','walkover') AND m.winner_id = tp.user_id) w,
        (SELECT COUNT(*) FROM matches m WHERE m.tournament_id = tp.tournament_id AND m.status = 'completed' AND m.winner_id IS NULL AND (m.player1_id = tp.user_id OR m.player2_id = tp.user_id)) d
        FROM tournament_participants tp JOIN users u ON u.id = tp.user_id JOIN gamer_profiles p ON p.user_id = u.id WHERE tp.tournament_id = ? ORDER BY COALESCE(tp.final_position, 999), tp.points DESC, tp.seed", [$t['id']]);
    $h = '<div class="table-wrap"><table class="tbl"><tr><th>#</th><th>Player</th><th class="num">P</th><th class="num">W</th><th class="num">D</th><th class="num">L</th><th class="num">Pts</th></tr>';
    foreach ($rows as $i => $r) {
        $l = $r['played'] - $r['w'] - $r['d'];
        $h .= '<tr class="' . ($r['user_id'] == $meId ? 'me-row' : '') . '"><td><span class="rank-badge ' . ($i < 3 ? 'r' . ($i + 1) : '') . '">' . ($i + 1) . '</span></td><td>' . user_cell($r) . '</td><td class="num">' . (int)$r['played'] . '</td><td class="num">' . (int)$r['w'] . '</td><td class="num">' . (int)$r['d'] . '</td><td class="num">' . max(0, $l) . '</td><td class="num gold"><b>' . (int)$r['points'] . '</b></td></tr>';
    }
    return $h . '</table></div>';
}
