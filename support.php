<?php
require __DIR__ . '/includes/bootstrap.php';
$me = require_login(false);
$pageTitle = 'Help & Support'; $active = 'support';
if (is_post()) {
    csrf_check();
    $subj = trim((string)input('subject')); $msg = trim((string)input('message')); $cat = (string)input('category');
    if (strlen($subj) < 4 || strlen($msg) < 10) flash('danger', 'Please add a subject and describe the issue.');
    elseif (rate_limited('ticket:' . $me['id'], 5, 3600)) flash('warning', 'Too many tickets. Please wait.');
    else {
        q('INSERT INTO support_tickets (user_id, category, subject, message) VALUES (?,?,?,?)', [$me['id'], in_array($cat, ['Payments', 'Match', 'Account', 'Withdrawal', 'Other'], true) ? $cat : 'Other', substr($subj, 0, 160), $msg]);
        flash('success', 'Ticket submitted. We will reply here and by notification.');
    }
    redirect('support.php');
}
$tickets = rows('SELECT * FROM support_tickets WHERE user_id = ? ORDER BY id DESC', [$me['id']]);
$faq = [
    'How do I register for a tournament?' => 'Open a tournament, review the rules, entry fee and prize breakdown, tick both confirmations, then pay with your wallet or Mobile Money. Registration is confirmed only after our server verifies the payment.',
    'How are prizes calculated?' => 'Each tournament shows the percentage of entry fees that goes to the prize pool, the platform allocation and payment costs/reserve, plus how the pool is split between places. Amounts scale with the number of confirmed entries.',
    'When do I receive my prize?' => 'After all match results are verified and any disputes are resolved, an admin approves the payout. The prize then appears in your withdrawable balance.',
    'What evidence do I need for a result?' => 'A clear screenshot or short video of the final score screen showing both players. Both players report; matching reports go to admin verification, mismatches go to dispute review.',
    'Why can\'t I withdraw my deposit?' => 'Deposits and promo credit are for tournament entries. Only verified prize winnings can be withdrawn, and identity verification (KYC) is required first.',
    'My opponent didn\'t show up.' => 'Raise a dispute from the match room within the match window. Admins can award a walkover.',
];
require __DIR__ . '/includes/layout/header.php'; ?>
<div class="section-h"><h2>Help & <span class="gold">Support</span></h2></div>
<div class="grid split21">
  <div>
    <div class="card"><h4>Frequently asked</h4>
      <?php foreach ($faq as $q => $a): ?><details style="border-bottom:1px solid var(--line);padding:12px 0"><summary style="cursor:pointer;font-weight:700"><?= e($q) ?></summary><p class="muted mb0"><?= e($a) ?></p></details><?php endforeach; ?>
    </div>
    <div class="card mt2"><h4>My tickets</h4>
      <?php foreach ($tickets as $t): ?><div class="breakdown mb2"><div><b><?= e($t['subject']) ?></b><?= status_badge($t['status']) ?></div><p class="small mb0"><?= nl2br(e($t['message'])) ?></p>
        <?php if ($t['admin_reply']): ?><p class="small mb0" style="border-left:3px solid var(--gold);padding-left:10px;margin-top:8px"><b class="gold">Support:</b> <?= nl2br(e($t['admin_reply'])) ?></p><?php endif; ?><div class="tiny muted"><?= e($t['category']) ?> · <?= time_ago($t['created_at']) ?></div></div><?php endforeach; ?>
      <?php if (!$tickets): ?><p class="muted mb0">No tickets yet.</p><?php endif; ?>
    </div>
  </div>
  <div class="card glow"><h4>Contact support</h4>
    <form method="post"><?= csrf_field() ?>
      <div class="fld"><label>Category</label><select class="input" name="category"><option>Payments</option><option>Match</option><option>Withdrawal</option><option>Account</option><option>Other</option></select></div>
      <div class="fld"><label>Subject</label><input class="input" name="subject" required maxlength="160"></div>
      <div class="fld"><label>Message</label><textarea class="input" name="message" required></textarea></div>
      <button class="btn btn-gold btn-block">Send</button></form>
    <p class="small muted mt2 mb0"><i class="bi bi-telephone"></i> <?= e(setting('support_phone')) ?><br><i class="bi bi-envelope"></i> <?= e(setting('support_email')) ?></p>
  </div>
</div>
<?php require __DIR__ . '/includes/layout/footer.php';
