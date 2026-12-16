<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$A = require_admin('settings');
$pageTitle = 'Platform Settings'; $active = 'settings';
$groups = [
  'General' => ['support_phone' => ['Support phone', 'text'], 'support_email' => ['Support email', 'email'], 'announcement' => ['Admin note (internal)', 'text']],
  'Competition' => ['match_interval_minutes' => ['Minutes between rounds', 'number'], 'evidence_required' => ['Require screenshot/video evidence', 'bool'], 'auto_verify_agreed' => ['Auto-verify when both players agree (skips admin review)', 'bool']],
  'Money & safety' => ['min_withdrawal' => ['Minimum withdrawal (GH₵)', 'number'], 'max_single_deposit' => ['Maximum single payment (GH₵)', 'number'], 'kyc_required_for_withdrawal' => ['Require KYC before withdrawal', 'bool'], 'min_age' => ['Minimum age', 'number']],
];
if (is_post()) {
    csrf_check();
    $act = input('action');
    try {
        if ($act === 'save') {
            foreach ($groups as $g) foreach ($g as $k => [$lab, $type]) {
                $v = $type === 'bool' ? (input($k) ? '1' : '0') : trim((string)input($k));
                if ($k === 'min_age' && (int)$v < 18) throw new RuntimeException('Minimum age cannot be below 18.');
                if ($k === 'kyc_required_for_withdrawal' && $v === '0' && setting('real_money_enabled') === '1') throw new RuntimeException('KYC cannot be switched off while real money is enabled.');
                if (setting($k) !== $v) { set_setting($k, $v, (int)$A['id']); audit('setting_changed', 'platform_settings', null, ['key' => $k, 'value' => $v]); }
            }
            flash('success', 'Settings saved.');
        } elseif ($act === 'compliance') {
            if (!require_sudo()) redirect('admin/settings.php#gate');
            foreach (['regulator_name', 'license_reference', 'license_approved_on', 'payment_provider_approval'] as $k) { set_setting($k, trim((string)input($k)), (int)$A['id']); }
            audit('compliance_details_updated', 'platform_settings', null, array_intersect_key($_POST, array_flip(['regulator_name', 'license_reference', 'license_approved_on', 'payment_provider_approval'])));
            flash('success', 'Compliance records saved.');
        } elseif ($act === 'gate') {
            if ($A['role'] !== 'super_admin') throw new RuntimeException('Only a super admin can change the real-money gate.');
            if (!require_sudo()) redirect('admin/settings.php#gate');
            if (input('enable')) {
                if ($m = compliance_missing()) throw new RuntimeException('Gate cannot open. Missing: ' . implode('; ', $m));
                if (input('confirm_text') !== 'ENABLE REAL MONEY') throw new RuntimeException('Type ENABLE REAL MONEY exactly to confirm.');
                set_setting('real_money_enabled', '1', (int)$A['id']); audit('REAL_MONEY_ENABLED', 'platform_settings', null, ['by' => $A['username']]);
                flash('warning', 'Real-money mode is ON. New payments go to the live provider.');
            } else { set_setting('real_money_enabled', '0', (int)$A['id']); audit('real_money_disabled', 'platform_settings'); flash('success', 'Real-money mode is OFF. Platform is back in simulation.'); }
        }
    } catch (Throwable $e) { flash('danger', e($e->getMessage())); }
    redirect('admin/settings.php');
}
$missing = compliance_missing();
$on = setting('real_money_enabled') === '1';
require __DIR__ . '/_header.php'; ?>
<div class="grid split21">
  <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="save">
    <?php foreach ($groups as $gname => $fs): ?><h4 class="<?= $gname !== 'General' ? 'mt2' : '' ?>"><?= $gname ?></h4>
      <?php foreach ($fs as $k => [$lab, $type]): ?>
        <?php if ($type === 'bool'): ?><label class="check fld"><input type="checkbox" name="<?= $k ?>" value="1" <?= setting($k) === '1' ? 'checked' : '' ?>><span><?= e($lab) ?></span></label>
        <?php else: ?><div class="fld"><label><?= e($lab) ?></label><input class="input input-sm" type="<?= $type ?>" name="<?= $k ?>" value="<?= e(setting($k, '')) ?>" <?= $type === 'number' ? 'step="any"' : '' ?>></div><?php endif; ?>
      <?php endforeach; ?>
    <?php endforeach; ?>
    <button class="btn btn-gold">Save settings</button>
  </form>
  <div id="gate">
    <div class="gate <?= $on ? 'on' : 'off' ?>">
      <h3 class="panel-title"><i class="bi bi-shield-lock"></i> Real-money compliance gate</h3>
      <p class="mt1">Status: <?= $on ? '<b class="red">OPEN — real money</b>' : '<b class="purple">CLOSED — simulation mode</b>' ?></p>
      <p class="small muted">Paid-entry cash-prize competitions must not run until you have the appropriate Ghanaian regulatory determination and approvals, plus your payment provider's approval. Until every item below is satisfied the gate cannot open, and all payments, prizes and payouts are simulated and labelled.</p>
      <ul class="small" style="padding-left:18px">
        <?php foreach (['Regulator / authority name', 'Licence or regulatory determination reference', 'Approval date', 'Payment-provider approval reference', 'Live payment credentials in config/config.php', 'KYC for withdrawals must be enabled', 'Minimum age must be 18+'] as $req): ?>
          <li><?= in_array($req, $missing, true) ? '<i class="bi bi-x-circle-fill red"></i>' : '<i class="bi bi-check-circle-fill green"></i>' ?> <?= e($req) ?></li>
        <?php endforeach; ?>
      </ul>
      <?php if ($A['role'] === 'super_admin'): ?>
      <form method="post" class="mt2"><?= csrf_field() ?><input type="hidden" name="action" value="gate">
        <?php if (!$on): ?>
          <div class="fld"><label>Type <b>ENABLE REAL MONEY</b> to confirm</label><input class="input input-sm" name="confirm_text" autocomplete="off" <?= $missing ? 'disabled' : '' ?>></div>
          <?php require __DIR__ . '/_sudo.php'; ?>
          <button class="btn btn-red btn-block" name="enable" value="1" <?= $missing ? 'disabled' : '' ?>>Open gate (enable real money)</button>
        <?php else: ?>
          <?php require __DIR__ . '/_sudo.php'; ?><button class="btn btn-purple btn-block">Close gate (back to simulation)</button>
        <?php endif; ?>
      </form>
      <?php else: ?><p class="small muted">Only a super admin can change the gate.</p><?php endif; ?>
    </div>
    <form method="post" class="card mt2"><?= csrf_field() ?><input type="hidden" name="action" value="compliance"><h4>Compliance records</h4>
      <div class="fld"><label>Regulator / authority</label><input class="input input-sm" name="regulator_name" value="<?= e(setting('regulator_name')) ?>"></div>
      <div class="fld"><label>Licence / determination reference</label><input class="input input-sm" name="license_reference" value="<?= e(setting('license_reference')) ?>"></div>
      <div class="fld"><label>Approval date</label><input class="input input-sm" type="date" name="license_approved_on" value="<?= e(setting('license_approved_on')) ?>"></div>
      <div class="fld"><label>Payment-provider approval reference</label><input class="input input-sm" name="payment_provider_approval" value="<?= e(setting('payment_provider_approval')) ?>"></div>
      <?php require __DIR__ . '/_sudo.php'; ?>
      <button class="btn btn-ghost btn-sm">Save records</button></form>
  </div>
</div>
<?php require __DIR__ . '/_footer.php';
