<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$A = require_admin('staff');
$pageTitle = 'Staff & Roles'; $active = 'staff';
$roles = ['super_admin' => 'Full access to every module, staff and settings', 'finance' => 'Payments, wallets, withdrawals, prizes, financial reports, audit',
          'moderator' => 'Tournaments, matches, disputes, games, leaderboards, player moderation', 'support' => 'Support tickets, promotions, read-only players & disputes'];
if (is_post()) {
    csrf_check();
    try {
        if (!require_sudo()) redirect('admin/staff.php');
        $act = input('action'); $sid = (int)input('id');
        $target = $sid ? row('SELECT * FROM admin_users WHERE id = ?', [$sid]) : null;
        $supers = (int)val("SELECT COUNT(*) FROM admin_users WHERE role = 'super_admin' AND is_active = 1");
        if ($act === 'create') {
            $un = strtolower(trim((string)input('username')));
            if (!preg_match('/^[a-z0-9_.]{3,40}$/', $un)) throw new RuntimeException('Username: 3–40 lowercase letters, numbers, _ or .');
            if (!filter_var(input('email'), FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Invalid email.');
            if (!isset($roles[input('role')])) throw new RuntimeException('Pick a role.');
            if ($p = password_problem((string)input('password'))) throw new RuntimeException($p);
            if (val('SELECT id FROM admin_users WHERE username = ? OR email = ?', [$un, strtolower((string)input('email'))])) throw new RuntimeException('Username or email already exists.');
            q('INSERT INTO admin_users (username, full_name, email, password_hash, role, must_change_password, created_by) VALUES (?,?,?,?,?,1,?)',
              [$un, trim((string)input('full_name')) ?: $un, strtolower((string)input('email')), password_hash((string)input('password'), PASSWORD_DEFAULT), input('role'), $A['id']]);
            audit('staff_created', 'admin_users', (int)db()->lastInsertId(), ['username' => $un, 'role' => input('role')]);
            flash('success', 'Staff account created. They must change the temporary password on first login.');
        } elseif ($target && $act === 'role') {
            if (!isset($roles[input('role')])) throw new RuntimeException('Pick a role.');
            if ($target['role'] === 'super_admin' && input('role') !== 'super_admin' && $supers <= 1) throw new RuntimeException('Keep at least one active super admin.');
            q('UPDATE admin_users SET role = ? WHERE id = ?', [input('role'), $sid]);
            audit('staff_role_changed', 'admin_users', $sid, ['from' => $target['role'], 'to' => input('role')]);
            flash('success', 'Role updated.');
        } elseif ($target && $act === 'toggle') {
            if ($sid === (int)$A['id']) throw new RuntimeException("You can't disable your own account.");
            if ($target['is_active'] && $target['role'] === 'super_admin' && $supers <= 1) throw new RuntimeException('Keep at least one active super admin.');
            q('UPDATE admin_users SET is_active = 1 - is_active WHERE id = ?', [$sid]);
            audit($target['is_active'] ? 'staff_disabled' : 'staff_enabled', 'admin_users', $sid);
            flash('success', 'Account ' . ($target['is_active'] ? 'disabled' : 'enabled') . '.');
        } elseif ($target && $act === 'reset') {
            $tmp = 'Bb' . rand_code(6, 'abcdefghjkmnpqrstuvwxyz') . random_int(10, 99) . '!';
            q('UPDATE admin_users SET password_hash = ?, must_change_password = 1, totp_secret = NULL WHERE id = ?', [password_hash($tmp, PASSWORD_DEFAULT), $sid]);
            audit('staff_password_reset', 'admin_users', $sid);
            flash('success', 'Temporary password for <b>' . e($target['username']) . '</b>: <code class="mono">' . e($tmp) . '</code> — share it securely. 2FA was reset.');
        }
    } catch (Throwable $e) { flash('danger', e($e->getMessage())); }
    redirect('admin/staff.php');
}
$staff = rows('SELECT a.*, c.username creator, (SELECT COUNT(*) FROM audit_logs l WHERE l.actor_type = \'admin\' AND l.actor_id = a.id) actions FROM admin_users a LEFT JOIN admin_users c ON c.id = a.created_by ORDER BY a.role, a.username');
require __DIR__ . '/_header.php'; ?>
<div class="grid split21">
  <div class="table-wrap"><table class="tbl">
    <tr><th>Staff</th><th>Role</th><th>Status</th><th>2FA</th><th>Last login</th><th class="num">Actions logged</th><th></th></tr>
    <?php foreach ($staff as $s): ?>
    <tr>
      <td><div class="user-cell"><img src="<?= url('api/avatar.php?n=' . urlencode($s['username'])) ?>" alt=""><div><b><?= e($s['full_name']) ?></b><small><?= e($s['username']) ?> · <?= e($s['email']) ?></small><?php if ($s['must_change_password']): ?><div class="tiny gold">default/temporary password</div><?php endif; ?></div></div></td>
      <td><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="role"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
        <select class="input input-sm" name="role" onchange="if(confirm('Change role?')){this.form.submit()}" style="width:auto"><?php foreach ($roles as $r => $_): ?><option value="<?= $r ?>" <?= $s['role'] === $r ? 'selected' : '' ?>><?= label($r) ?></option><?php endforeach; ?></select>
        <?php if (!admin_sudo_ok()): ?><input type="hidden" name="sudo_password" class="sudo-carry"><?php endif; ?></form></td>
      <td><?= $s['is_active'] ? status_badge('active') : status_badge('suspended') ?></td>
      <td><?= $s['totp_secret'] ? '<i class="bi bi-shield-check green"></i> On' : '<span class="muted">Off</span>' ?></td>
      <td class="small muted"><?= time_ago($s['last_login_at']) ?></td><td class="num"><?= (int)$s['actions'] ?></td>
      <td class="num"><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
        <?php if (!admin_sudo_ok()): ?><input type="hidden" name="sudo_password" class="sudo-carry"><?php endif; ?>
        <button class="btn btn-ghost btn-sm" name="action" value="reset" onclick="return confirm('Reset password and 2FA?')">Reset password</button>
        <?php if ($s['id'] != $A['id']): ?><button class="btn btn-sm <?= $s['is_active'] ? 'btn-red' : 'btn-green' ?>" name="action" value="toggle"><?= $s['is_active'] ? 'Disable' : 'Enable' ?></button><?php endif; ?></form></td>
    </tr>
    <?php endforeach; ?>
  </table></div>
  <div>
    <?php if (!admin_sudo_ok()): ?>
    <div class="card mb2"><h4><i class="bi bi-shield-lock gold"></i> Elevate session</h4><p class="small muted">Staff changes are sensitive. Confirm your password once to unlock them for 10 minutes.</p>
      <div class="fld"><input class="input input-sm" type="password" id="sudoPw" placeholder="Your admin password"></div>
      <?php if ($A['totp_secret']): ?><div class="fld"><input class="input input-sm" id="sudoOtp" placeholder="2FA code" maxlength="6"></div><?php endif; ?>
      <p class="tiny muted mb0">Typed once here, it is attached to the action you click.</p></div>
    <?php endif; ?>
    <div class="card glow"><h4>Add staff member</h4>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="create">
        <div class="fld"><label>Full name</label><input class="input input-sm" name="full_name" required></div>
        <div class="fld"><label>Username</label><input class="input input-sm" name="username" required></div>
        <div class="fld"><label>Email</label><input class="input input-sm" type="email" name="email" required></div>
        <div class="fld"><label>Role</label><select class="input input-sm" name="role"><?php foreach ($roles as $r => $d): ?><option value="<?= $r ?>"><?= label($r) ?></option><?php endforeach; ?></select></div>
        <div class="fld"><label>Temporary password</label><input class="input input-sm" name="password" value="<?= 'Bb' . rand_code(6, 'abcdefghjkmnpqrstuvwxyz') . random_int(10, 99) . '!' ?>" required></div>
        <?php require __DIR__ . '/_sudo.php'; ?>
        <button class="btn btn-gold btn-block">Create account</button></form></div>
    <div class="card mt2"><h4>Role permissions</h4><?php foreach ($roles as $r => $d): ?><p class="small"><span class="role-tag role-<?= $r ?>"><?= label($r) ?></span><br><span class="muted"><?= $d ?></span></p><?php endforeach; ?></div>
  </div>
</div>
<?php $pageScripts = '<script>$(document).on("submit","form",function(){var p=$("#sudoPw").val(),o=$("#sudoOtp").val();if(p){$(this).find(".sudo-carry").val(p);if(o&&!$(this).find("[name=sudo_otp]").length)$(this).append($("<input type=hidden name=sudo_otp>").val(o));}});</script>';
require __DIR__ . '/_footer.php';
