<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require_admin('games');
$pageTitle = 'Games'; $active = 'games';
$fields = ['account_field' => ['' => 'None', 'ea_id' => 'EA ID', 'konami_id' => 'Konami ID', 'psn_id' => 'PSN', 'xbox_id' => 'Xbox', 'codm_uid' => 'CODM UID', 'pubg_uid' => 'PUBG ID', 'freefire_uid' => 'Free Fire UID', 'chess_username' => 'Chess username']];
if (is_post()) {
    csrf_check();
    try {
        $gid = (int)input('id');
        if (input('action') === 'toggle') { q('UPDATE games SET is_active = 1 - is_active WHERE id = ?', [$gid]); audit('game_toggled', 'games', $gid); flash('success', 'Updated.'); }
        else {
            $name = trim((string)input('name'));
            if (strlen($name) < 2) throw new RuntimeException('Name required.');
            $vals = [$name, strtoupper(substr(trim((string)input('short_name')) ?: $name, 0, 20)), trim((string)input('genre')) ?: 'Other', trim((string)input('platforms')) ?: 'Mobile',
                     preg_match('/^#[0-9a-f]{6}$/i', (string)input('color_a')) ? input('color_a') : '#8B3DFF', preg_match('/^#[0-9a-f]{6}$/i', (string)input('color_b')) ? input('color_b') : '#1EA7FF',
                     preg_replace('/[^a-z0-9-]/', '', (string)input('icon')) ?: 'controller', isset($fields['account_field'][input('account_field')]) && input('account_field') !== '' ? input('account_field') : null, (int)input('sort_order')];
            if ($gid) { q('UPDATE games SET name=?, short_name=?, genre=?, platforms=?, color_a=?, color_b=?, icon=?, account_field=?, sort_order=? WHERE id=?', [...$vals, $gid]); }
            else { q('INSERT INTO games (name, short_name, genre, platforms, color_a, color_b, icon, account_field, sort_order, slug) VALUES (?,?,?,?,?,?,?,?,?,?)', [...$vals, strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $name), '-'))]); $gid = (int)db()->lastInsertId(); }
            if (!empty($_FILES['artwork']['name'])) q('UPDATE games SET artwork = ? WHERE id = ?', [save_upload($_FILES['artwork'], 'games', ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'], 4), $gid]);
            if (input('remove_art')) q('UPDATE games SET artwork = NULL WHERE id = ?', [$gid]);
            audit('game_saved', 'games', $gid); flash('success', 'Game saved.');
        }
    } catch (Throwable $e) { flash('danger', e($e->getMessage())); }
    redirect('admin/games.php');
}
$games = rows("SELECT g.*, (SELECT COUNT(*) FROM tournaments t WHERE t.game_id = g.id) tcount FROM games g ORDER BY g.sort_order, g.name");
$edit = qs('edit') !== '' ? (row('SELECT * FROM games WHERE id = ?', [(int)qs('edit')]) ?? []) : [];
require __DIR__ . '/_header.php'; ?>
<div class="grid split21">
  <div class="games-grid">
    <?php foreach ($games as $g): ?>
    <div class="game-card" style="<?= $g['is_active'] ? '' : 'opacity:.5' ?>"><?= game_art($g, 'sm') ?>
      <div class="game-body"><h4><?= e($g['name']) ?></h4><div class="small muted"><?= e($g['genre']) ?> · <?= e($g['platforms']) ?> · <?= (int)$g['tcount'] ?> tournaments</div>
        <div class="actions mt2"><a class="btn btn-ghost btn-sm grow" href="?edit=<?= $g['id'] ?>">Edit</a>
          <form method="post" class="grow"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $g['id'] ?>"><button class="btn btn-sm btn-block <?= $g['is_active'] ? 'btn-ghost' : 'btn-green' ?>"><?= $g['is_active'] ? 'Hide' : 'Activate' ?></button></form></div></div></div>
    <?php endforeach; ?>
  </div>
  <div class="card glow" style="align-self:start"><h4><?= $edit ? 'Edit ' . e($edit['name']) : 'Add game' ?></h4>
    <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
      <div class="fld"><label>Name</label><input class="input input-sm" name="name" value="<?= e($edit['name'] ?? '') ?>" required></div>
      <div class="grid g2" style="gap:0 10px">
        <div class="fld"><label>Short label</label><input class="input input-sm" name="short_name" value="<?= e($edit['short_name'] ?? '') ?>"></div>
        <div class="fld"><label>Genre</label><input class="input input-sm" name="genre" value="<?= e($edit['genre'] ?? '') ?>"></div>
        <div class="fld"><label>Colour A</label><input class="input input-sm" type="color" name="color_a" value="<?= e($edit['color_a'] ?? '#8B3DFF') ?>"></div>
        <div class="fld"><label>Colour B</label><input class="input input-sm" type="color" name="color_b" value="<?= e($edit['color_b'] ?? '#1EA7FF') ?>"></div>
        <div class="fld"><label>Icon (Bootstrap Icons)</label><input class="input input-sm" name="icon" value="<?= e($edit['icon'] ?? 'controller') ?>"></div>
        <div class="fld"><label>Sort order</label><input class="input input-sm" type="number" name="sort_order" value="<?= (int)($edit['sort_order'] ?? 0) ?>"></div>
      </div>
      <div class="fld"><label>Platforms</label><input class="input input-sm" name="platforms" value="<?= e($edit['platforms'] ?? '') ?>"></div>
      <div class="fld"><label>Player in-game ID field</label><select class="input input-sm" name="account_field"><?php foreach ($fields['account_field'] as $k => $v): ?><option value="<?= $k ?>" <?= ($edit['account_field'] ?? '') === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
      <div class="fld"><label>Artwork (licensed image, 16:9)</label><input class="input input-sm" type="file" name="artwork" accept="image/*"><?php if (!empty($edit['artwork'])): ?><label class="check small mt1"><input type="checkbox" name="remove_art" value="1"> Remove current artwork</label><?php endif; ?>
        <div class="help">Use artwork you have rights to (publisher press kits / partnerships). Without artwork a branded tile is generated.</div></div>
      <button class="btn btn-gold btn-block">Save</button><?php if ($edit): ?><a class="btn btn-ghost btn-block mt1" href="?">New game</a><?php endif; ?></form></div>
</div>
<?php require __DIR__ . '/_footer.php';
