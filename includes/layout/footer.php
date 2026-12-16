    </main>
    <footer class="footer">
      <img src="<?= asset('img/emblem.png') ?>" alt="" style="width:46px;border-radius:50%">
      <div class="tag">Built for Ghana. Designed for Africa. Ready for the World.</div>
      <div class="small mt1">© <?= date('Y') ?> BABAYAGA E-GAMES · 18+ only · Play responsibly · Skill-based competitions · <a href="<?= url('support.php') ?>">Help & Support</a></div>
    </footer>
  </div>
</div>
<nav class="bottom-nav">
  <a href="<?= url('index.php') ?>" class="<?= ($active ?? '') === 'home' ? 'active' : '' ?>"><i class="bi bi-house-door-fill"></i>Home</a>
  <a href="<?= url('tournaments.php') ?>" class="<?= ($active ?? '') === 'tournaments' ? 'active' : '' ?>"><i class="bi bi-trophy-fill"></i>Events</a>
  <a href="<?= url('matches.php') ?>" class="fab"><i class="bi bi-controller"></i></a>
  <a href="<?= url('leaderboard.php') ?>" class="<?= ($active ?? '') === 'leaderboard' ? 'active' : '' ?>"><i class="bi bi-bar-chart-fill"></i>Ranks</a>
  <a href="<?= url('wallet.php') ?>" class="<?= ($active ?? '') === 'wallet' ? 'active' : '' ?>"><i class="bi bi-wallet2"></i>Wallet</a>
</nav>
<script src="<?= asset('vendor/jquery.min.js') ?>"></script>
<script src="<?= asset('js/app.js') ?>?v=1"></script>
<?= $pageScripts ?? '' ?>
</body>
</html>
