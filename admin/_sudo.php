<?php /* Step-up auth (password + authenticator code if 2FA is on) for sensitive actions; include inside a <form>. */ if (!admin_sudo_ok()): ?>
<div class="fld"><label><i class="bi bi-shield-lock gold"></i> Confirm admin password<?= !empty(current_admin()['totp_secret']) ? ' + 2FA code' : '' ?></label>
  <div class="row" style="gap:6px"><input class="input input-sm grow" style="width:auto" type="password" name="sudo_password" required autocomplete="current-password" placeholder="Password">
  <?php if (!empty(current_admin()['totp_secret'])): ?><input class="input input-sm" style="width:110px" name="sudo_otp" inputmode="numeric" maxlength="6" required placeholder="2FA code"><?php endif; ?></div>
  <div class="help">Sensitive operation — required once every 10 minutes.</div></div>
<?php endif;
