<?php
require __DIR__ . '/includes/bootstrap.php';
if (current_user()) redirect('index.php');
$errors = []; $old = ['username' => '', 'email' => '', 'phone' => '', 'dob' => '', 'promo' => ''];

if (is_post()) {
    csrf_check();
    foreach ($old as $k => $_) $old[$k] = (string)input($k);
    $pw = (string)($_POST['password'] ?? '');
    if (rate_limited('register:' . client_ip(), 5, 3600)) $errors[] = 'Too many sign-ups from this network. Try again later.';
    if (!preg_match('/^[A-Za-z0-9_]{3,20}$/', $old['username'])) $errors[] = 'Username: 3–20 letters, numbers or underscore.';
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email address.';
    $phone = normalize_phone($old['phone']);
    if (!$phone) $errors[] = 'Enter a valid Ghana mobile number (e.g. 024 123 4567).';
    if ($p = password_problem($pw)) $errors[] = $p;
    if ($pw !== ($_POST['password2'] ?? '')) $errors[] = 'Passwords do not match.';
    $dob = strtotime($old['dob'] ?: 'now');
    $minAge = (int)setting('min_age', '18');
    if (!$old['dob'] || $dob > strtotime("-$minAge years")) $errors[] = "You must be $minAge or older to compete.";
    if (empty($_POST['terms'])) $errors[] = 'You must accept the Terms and confirm you are ' . $minAge . '+.';
    if (!$errors) {
        if (val('SELECT id FROM users WHERE username = ?', [$old['username']])) $errors[] = 'That username is taken.';
        if (val('SELECT id FROM users WHERE email = ?', [$old['email']])) $errors[] = 'That email is already registered.';
        if (val('SELECT id FROM users WHERE phone = ?', [$phone])) $errors[] = 'That phone number already has an account (one account per person).';
    }
    if (!$errors) {
        $pdo = db(); $pdo->beginTransaction();
        q('INSERT INTO users (username, email, phone, password_hash, date_of_birth, signup_ip, last_ip) VALUES (?,?,?,?,?,?,?)',
          [$old['username'], strtolower($old['email']), $phone, password_hash($pw, PASSWORD_DEFAULT), date('Y-m-d', $dob), client_ip(), client_ip()]);
        $uid = (int)$pdo->lastInsertId();
        q('INSERT INTO gamer_profiles (user_id, gamer_id) VALUES (?,?)', [$uid, 'BBY-' . str_pad((string)(10000 + $uid), 6, '0', STR_PAD_LEFT)]);
        q('INSERT INTO wallets (user_id) VALUES (?)', [$uid]);
        $pdo->commit();
        // Same-IP sign-ups are flagged for review (multi-account prevention)
        $same = (int)val('SELECT COUNT(*) FROM users WHERE signup_ip = ? AND id <> ?', [client_ip(), $uid]);
        if ($same >= 2) q('UPDATE users SET risk_flag = ? WHERE id = ?', ["$same other accounts created from same IP", $uid]);
        audit('user_registered', 'users', $uid);
        login_user($uid);
        $_SESSION['pending_promo'] = strtoupper(trim($old['promo']));
        otp_issue($uid);
        notify($uid, 'promo', 'Welcome to BABAYAGA E-GAMES', 'Verify your phone, then pick a game and enter your first tournament. Play. Compete. Dominate.', 'tournaments.php');
        redirect('verify-otp.php');
    }
}
$pageTitle = 'Create Account';
require __DIR__ . '/includes/layout/pub_header.php'; ?>
<div class="auth-wrap"><div class="auth-card">
  <img class="logo" src="<?= asset('img/logo.png') ?>" alt="BABAYAGA E-GAMES">
  <div class="auth-tabs"><a class="active" href="<?= url('register.php') ?>">Sign Up</a><a href="<?= url('login.php') ?>">Login</a></div>
  <?php foreach ($errors as $er): ?><div class="bb-alert bb-alert-danger"><i class="bi bi-x-octagon"></i><span><?= e($er) ?></span></div><?php endforeach; ?>
  <form method="post" autocomplete="on">
    <?= csrf_field() ?>
    <div class="fld input-icon"><i class="bi bi-person"></i><input class="input" name="username" placeholder="Gamer username" value="<?= e($old['username']) ?>" required maxlength="20"></div>
    <div class="fld input-icon"><i class="bi bi-envelope"></i><input class="input" type="email" name="email" placeholder="Email address" value="<?= e($old['email']) ?>" required></div>
    <div class="fld input-icon"><i class="bi bi-phone"></i><input class="input" name="phone" placeholder="Phone number (024 123 4567)" value="<?= e($old['phone']) ?>" required inputmode="tel"></div>
    <div class="fld"><label>Date of birth</label><input class="input" type="date" name="dob" value="<?= e($old['dob']) ?>" required max="<?= date('Y-m-d', strtotime('-' . (int)setting('min_age', '18') . ' years')) ?>"></div>
    <div class="fld input-icon"><i class="bi bi-lock"></i><input class="input" type="password" name="password" placeholder="Password (8+ chars, letters & numbers)" required></div>
    <div class="fld input-icon"><i class="bi bi-lock-fill"></i><input class="input" type="password" name="password2" placeholder="Confirm password" required></div>
    <div class="fld input-icon"><i class="bi bi-gift"></i><input class="input" name="promo" placeholder="Promo code (optional)" value="<?= e($old['promo']) ?>"></div>
    <label class="check fld"><input type="checkbox" name="terms" value="1" required><span class="small">I am <?= (int)setting('min_age', '18') ?>+ and agree to the Terms, Fair-Play Rules and Privacy Policy. One account per person.</span></label>
    <button class="btn btn-gold btn-block btn-lg">Create Account <i class="bi bi-arrow-right"></i></button>
  </form>
  <p class="small muted mt2" style="text-align:center">We'll text a 6-digit code to verify your phone.</p>
</div></div>
<?php require __DIR__ . '/includes/layout/pub_footer.php';
