-- =====================================================================
-- BABAYAGA E-GAMES — MySQL / MariaDB schema
-- Engine: InnoDB (transaction-safe), charset utf8mb4
-- =====================================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS rate_limits, otp_codes, user_achievements, achievements, support_tickets, promotions,
  audit_logs, notifications, prize_distributions, withdrawals, wallet_transactions, payment_transactions,
  wallets, leaderboards, disputes, match_results, matches, tournament_brackets, tournament_participants,
  tournament_registrations, tournaments, games, gamer_profiles, admin_users, platform_settings, users;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------- users
CREATE TABLE users (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username         VARCHAR(32)  NOT NULL,
  email            VARCHAR(160) NOT NULL,
  phone            VARCHAR(20)  NOT NULL,
  password_hash    VARCHAR(255) NOT NULL,
  full_name        VARCHAR(120) NULL,
  date_of_birth    DATE NULL,
  country          CHAR(2) NOT NULL DEFAULT 'GH',
  phone_verified_at DATETIME NULL,
  status           ENUM('active','suspended','banned') NOT NULL DEFAULT 'active',
  kyc_status       ENUM('none','pending','verified','rejected') NOT NULL DEFAULT 'none',
  kyc_id_type      VARCHAR(40) NULL,
  kyc_doc          VARCHAR(255) NULL,
  daily_deposit_limit DECIMAL(12,2) NULL,
  self_excluded_until DATETIME NULL,
  risk_flag        VARCHAR(255) NULL,
  signup_ip        VARCHAR(45) NULL,
  last_ip          VARCHAR(45) NULL,
  last_login_at    DATETIME NULL,
  last_seen_at     DATETIME NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_username (username),
  UNIQUE KEY uq_users_email (email),
  UNIQUE KEY uq_users_phone (phone),
  KEY idx_users_status (status),
  KEY idx_users_created (created_at),
  KEY idx_users_ip (signup_ip)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE otp_codes (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  purpose     VARCHAR(30) NOT NULL DEFAULT 'phone_verify',
  code_hash   VARCHAR(255) NOT NULL,
  attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  expires_at  DATETIME NOT NULL,
  used_at     DATETIME NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_otp_user (user_id, purpose),
  CONSTRAINT fk_otp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE gamer_profiles (
  user_id      INT UNSIGNED PRIMARY KEY,
  gamer_id     VARCHAR(16) NOT NULL,
  avatar       VARCHAR(255) NULL,
  bio          VARCHAR(280) NULL,
  level        INT UNSIGNED NOT NULL DEFAULT 1,
  xp           INT UNSIGNED NOT NULL DEFAULT 0,
  ea_id        VARCHAR(60) NULL,
  konami_id    VARCHAR(60) NULL,
  psn_id       VARCHAR(60) NULL,
  xbox_id      VARCHAR(60) NULL,
  codm_uid     VARCHAR(60) NULL,
  pubg_uid     VARCHAR(60) NULL,
  freefire_uid VARCHAR(60) NULL,
  chess_username VARCHAR(60) NULL,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_gamer_id (gamer_id),
  CONSTRAINT fk_profile_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- admin
CREATE TABLE admin_users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username      VARCHAR(40) NOT NULL,
  full_name     VARCHAR(120) NOT NULL,
  email         VARCHAR(160) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('super_admin','finance','moderator','support') NOT NULL DEFAULT 'support',
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  totp_secret   VARCHAR(64) NULL COMMENT 'authenticator-app 2FA secret (base32)',
  last_login_at DATETIME NULL,
  last_login_ip VARCHAR(45) NULL,
  created_by    INT UNSIGNED NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_admin_username (username),
  UNIQUE KEY uq_admin_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE platform_settings (
  skey       VARCHAR(64) PRIMARY KEY,
  svalue     TEXT NULL,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- games & tournaments
CREATE TABLE games (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(80) NOT NULL,
  slug        VARCHAR(80) NOT NULL,
  short_name  VARCHAR(20) NOT NULL,
  genre       VARCHAR(40) NOT NULL,
  platforms   VARCHAR(120) NOT NULL,
  color_a     CHAR(7) NOT NULL DEFAULT '#8B3DFF',
  color_b     CHAR(7) NOT NULL DEFAULT '#1EA7FF',
  icon        VARCHAR(40) NOT NULL DEFAULT 'controller',
  artwork     VARCHAR(255) NULL,
  account_field VARCHAR(40) NULL COMMENT 'gamer_profiles column holding the in-game ID',
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  sort_order  INT NOT NULL DEFAULT 0,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_games_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tournaments (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  game_id          INT UNSIGNED NOT NULL,
  name             VARCHAR(120) NOT NULL,
  slug             VARCHAR(140) NOT NULL,
  description      TEXT NULL,
  rules            TEXT NULL,
  format           ENUM('single_elimination','double_elimination','round_robin','swiss','league') NOT NULL DEFAULT 'single_elimination',
  team_mode        ENUM('1v1','2v2','team') NOT NULL DEFAULT '1v1',
  entry_fee        DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  max_participants INT UNSIGNED NOT NULL DEFAULT 32,
  min_participants INT UNSIGNED NOT NULL DEFAULT 4,
  prize_pct        DECIMAL(5,2) NOT NULL DEFAULT 70.00 COMMENT '% of gross entries to prize pool',
  platform_pct     DECIMAL(5,2) NOT NULL DEFAULT 20.00,
  reserve_pct      DECIMAL(5,2) NOT NULL DEFAULT 10.00 COMMENT 'payment costs & reserve',
  prize_split      VARCHAR(120) NOT NULL DEFAULT '50,30,20' COMMENT '% of prize pool per position',
  sponsor_prize    DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'fixed sponsored top-up added to pool',
  reg_opens_at     DATETIME NULL,
  reg_closes_at    DATETIME NOT NULL,
  starts_at        DATETIME NOT NULL,
  status           ENUM('draft','pending_approval','open','closed','live','completed','cancelled') NOT NULL DEFAULT 'draft',
  is_real_money    TINYINT(1) NOT NULL DEFAULT 0,
  is_featured      TINYINT(1) NOT NULL DEFAULT 0,
  swiss_rounds     TINYINT UNSIGNED NULL,
  created_by       INT UNSIGNED NULL,
  approved_by      INT UNSIGNED NULL,
  approved_at      DATETIME NULL,
  completed_at     DATETIME NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_tournament_slug (slug),
  KEY idx_t_status (status, starts_at),
  KEY idx_t_game (game_id),
  KEY idx_t_fee (entry_fee),
  CONSTRAINT fk_t_game FOREIGN KEY (game_id) REFERENCES games(id),
  CONSTRAINT fk_t_creator FOREIGN KEY (created_by) REFERENCES admin_users(id) ON DELETE SET NULL,
  CONSTRAINT fk_t_approver FOREIGN KEY (approved_by) REFERENCES admin_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- money
CREATE TABLE payment_transactions (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reference       VARCHAR(40) NOT NULL,
  idempotency_key VARCHAR(64) NOT NULL,
  user_id         INT UNSIGNED NOT NULL,
  purpose         ENUM('deposit','tournament_entry') NOT NULL,
  tournament_id   INT UNSIGNED NULL,
  amount          DECIMAL(12,2) NOT NULL,
  method          ENUM('mtn_momo','telecel_cash','at_money','card','wallet') NOT NULL,
  msisdn          VARCHAR(20) NULL,
  provider        VARCHAR(30) NOT NULL DEFAULT 'simulator',
  provider_ref    VARCHAR(80) NULL,
  status          ENUM('pending','success','failed','reversed') NOT NULL DEFAULT 'pending',
  is_simulated    TINYINT(1) NOT NULL DEFAULT 1,
  reconciled      TINYINT(1) NOT NULL DEFAULT 0,
  failure_reason  VARCHAR(255) NULL,
  raw_callback    TEXT NULL,
  verified_at     DATETIME NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pay_ref (reference),
  UNIQUE KEY uq_pay_idem (idempotency_key),
  KEY idx_pay_user (user_id),
  KEY idx_pay_status (status, created_at),
  CONSTRAINT fk_pay_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_pay_t FOREIGN KEY (tournament_id) REFERENCES tournaments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tournament_registrations (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tournament_id   INT UNSIGNED NOT NULL,
  user_id         INT UNSIGNED NOT NULL,
  payment_id      INT UNSIGNED NULL,
  team_name       VARCHAR(60) NULL,
  teammates       VARCHAR(255) NULL,
  in_game_id      VARCHAR(60) NULL,
  status          ENUM('pending_payment','confirmed','cancelled','refunded') NOT NULL DEFAULT 'pending_payment',
  terms_accepted_at DATETIME NOT NULL,
  confirmed_at    DATETIME NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_reg (tournament_id, user_id),
  KEY idx_reg_status (status),
  CONSTRAINT fk_reg_t FOREIGN KEY (tournament_id) REFERENCES tournaments(id) ON DELETE CASCADE,
  CONSTRAINT fk_reg_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_reg_pay FOREIGN KEY (payment_id) REFERENCES payment_transactions(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tournament_participants (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tournament_id  INT UNSIGNED NOT NULL,
  user_id        INT UNSIGNED NOT NULL,
  seed           INT UNSIGNED NULL,
  status         ENUM('active','eliminated','winner','disqualified') NOT NULL DEFAULT 'active',
  points         INT NOT NULL DEFAULT 0,
  final_position INT UNSIGNED NULL,
  UNIQUE KEY uq_part (tournament_id, user_id),
  CONSTRAINT fk_part_t FOREIGN KEY (tournament_id) REFERENCES tournaments(id) ON DELETE CASCADE,
  CONSTRAINT fk_part_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tournament_brackets (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tournament_id INT UNSIGNED NOT NULL,
  round_no      INT UNSIGNED NOT NULL,
  round_name    VARCHAR(40) NOT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_bracket_round (tournament_id, round_no),
  CONSTRAINT fk_br_t FOREIGN KEY (tournament_id) REFERENCES tournaments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE matches (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code           VARCHAR(16) NOT NULL,
  tournament_id  INT UNSIGNED NOT NULL,
  bracket_id     INT UNSIGNED NULL,
  round_no       INT UNSIGNED NOT NULL DEFAULT 1,
  match_no       INT UNSIGNED NOT NULL DEFAULT 1,
  is_third_place TINYINT(1) NOT NULL DEFAULT 0,
  player1_id     INT UNSIGNED NULL,
  player2_id     INT UNSIGNED NULL,
  score1         INT NULL,
  score2         INT NULL,
  winner_id      INT UNSIGNED NULL,
  next_match_id  INT UNSIGNED NULL,
  next_slot      TINYINT NULL,
  loser_next_match_id INT UNSIGNED NULL,
  loser_next_slot TINYINT NULL,
  scheduled_at   DATETIME NULL,
  status         ENUM('pending','scheduled','live','awaiting_confirmation','awaiting_verification','disputed','completed','walkover') NOT NULL DEFAULT 'pending',
  verified_by    INT UNSIGNED NULL,
  completed_at   DATETIME NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_match_code (code),
  KEY idx_m_t (tournament_id, round_no),
  KEY idx_m_p1 (player1_id),
  KEY idx_m_p2 (player2_id),
  KEY idx_m_status (status),
  CONSTRAINT fk_m_t FOREIGN KEY (tournament_id) REFERENCES tournaments(id) ON DELETE CASCADE,
  CONSTRAINT fk_m_br FOREIGN KEY (bracket_id) REFERENCES tournament_brackets(id) ON DELETE SET NULL,
  CONSTRAINT fk_m_p1 FOREIGN KEY (player1_id) REFERENCES users(id),
  CONSTRAINT fk_m_p2 FOREIGN KEY (player2_id) REFERENCES users(id),
  CONSTRAINT fk_m_w FOREIGN KEY (winner_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE match_results (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  match_id       INT UNSIGNED NOT NULL,
  submitted_by   INT UNSIGNED NOT NULL,
  my_score       INT NOT NULL,
  opponent_score INT NOT NULL,
  evidence_path  VARCHAR(255) NULL,
  note           VARCHAR(500) NULL,
  ip             VARCHAR(45) NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_result_once (match_id, submitted_by),
  CONSTRAINT fk_mr_m FOREIGN KEY (match_id) REFERENCES matches(id) ON DELETE CASCADE,
  CONSTRAINT fk_mr_u FOREIGN KEY (submitted_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE disputes (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  match_id     INT UNSIGNED NOT NULL,
  raised_by    INT UNSIGNED NOT NULL,
  reason       TEXT NOT NULL,
  evidence_path VARCHAR(255) NULL,
  status       ENUM('open','under_review','resolved','rejected') NOT NULL DEFAULT 'open',
  resolution   TEXT NULL,
  resolved_by  INT UNSIGNED NULL,
  resolved_at  DATETIME NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_d_status (status),
  CONSTRAINT fk_d_m FOREIGN KEY (match_id) REFERENCES matches(id) ON DELETE CASCADE,
  CONSTRAINT fk_d_u FOREIGN KEY (raised_by) REFERENCES users(id),
  CONSTRAINT fk_d_admin FOREIGN KEY (resolved_by) REFERENCES admin_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE leaderboards (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id       INT UNSIGNED NOT NULL,
  scope         VARCHAR(20) NOT NULL COMMENT 'overall or game:<id>',
  game_id       INT UNSIGNED NULL,
  tournaments_played INT UNSIGNED NOT NULL DEFAULT 0,
  matches_played INT UNSIGNED NOT NULL DEFAULT 0,
  wins          INT UNSIGNED NOT NULL DEFAULT 0,
  losses        INT UNSIGNED NOT NULL DEFAULT 0,
  prizes_total  DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  points        INT NOT NULL DEFAULT 0,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_lb (user_id, scope),
  KEY idx_lb_rank (scope, points, wins),
  CONSTRAINT fk_lb_u FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_lb_g FOREIGN KEY (game_id) REFERENCES games(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cached balances. The ledger (wallet_transactions) is the source of truth.
CREATE TABLE wallets (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id          INT UNSIGNED NOT NULL,
  deposit_balance  DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'deposited funds: entry fees only',
  prize_balance    DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'verified winnings: withdrawable',
  promo_balance    DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'promotional credit: entries only, never withdrawable',
  pending_winnings DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'awaiting verification, informational',
  total_entries    DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total_prizes     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total_withdrawn  DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_wallet_user (user_id),
  CONSTRAINT fk_w_u FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT chk_w_nonneg CHECK (deposit_balance >= 0 AND prize_balance >= 0 AND promo_balance >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Double-entry ledger: every txn_group must balance (sum debits = sum credits).
CREATE TABLE wallet_transactions (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  txn_group     VARCHAR(40) NOT NULL,
  account       VARCHAR(60) NOT NULL COMMENT 'e.g. user:12:prize, platform:revenue, escrow:t:5',
  user_id       INT UNSIGNED NULL,
  direction     ENUM('debit','credit') NOT NULL,
  amount        DECIMAL(12,2) NOT NULL,
  ref_type      VARCHAR(30) NOT NULL,
  ref_id        INT UNSIGNED NULL,
  description   VARCHAR(255) NOT NULL,
  is_simulated  TINYINT(1) NOT NULL DEFAULT 1,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_wt_group (txn_group),
  KEY idx_wt_account (account),
  KEY idx_wt_user (user_id, created_at),
  KEY idx_wt_ref (ref_type, ref_id),
  CONSTRAINT fk_wt_u FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_wt_pos CHECK (amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE withdrawals (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reference     VARCHAR(40) NOT NULL,
  user_id       INT UNSIGNED NOT NULL,
  amount        DECIMAL(12,2) NOT NULL,
  method        ENUM('mtn_momo','telecel_cash','at_money','bank') NOT NULL,
  msisdn        VARCHAR(30) NOT NULL,
  account_name  VARCHAR(120) NOT NULL,
  status        ENUM('pending','approved','completed','rejected') NOT NULL DEFAULT 'pending',
  reviewed_by   INT UNSIGNED NULL,
  review_note   VARCHAR(255) NULL,
  payout_ref    VARCHAR(80) NULL,
  is_simulated  TINYINT(1) NOT NULL DEFAULT 1,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_at   DATETIME NULL,
  completed_at  DATETIME NULL,
  UNIQUE KEY uq_wd_ref (reference),
  KEY idx_wd_status (status),
  CONSTRAINT fk_wd_u FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_wd_admin FOREIGN KEY (reviewed_by) REFERENCES admin_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE prize_distributions (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tournament_id INT UNSIGNED NOT NULL,
  user_id       INT UNSIGNED NOT NULL,
  position      INT UNSIGNED NOT NULL,
  amount        DECIMAL(12,2) NOT NULL,
  status        ENUM('pending_approval','paid','withheld') NOT NULL DEFAULT 'pending_approval',
  note          VARCHAR(255) NULL,
  approved_by   INT UNSIGNED NULL,
  approved_at   DATETIME NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_prize (tournament_id, position),
  KEY idx_prize_status (status),
  CONSTRAINT fk_pd_t FOREIGN KEY (tournament_id) REFERENCES tournaments(id),
  CONSTRAINT fk_pd_u FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_pd_admin FOREIGN KEY (approved_by) REFERENCES admin_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- engagement
CREATE TABLE notifications (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    INT UNSIGNED NOT NULL,
  type       VARCHAR(40) NOT NULL,
  title      VARCHAR(140) NOT NULL,
  body       VARCHAR(500) NOT NULL,
  link       VARCHAR(255) NULL,
  channels   VARCHAR(40) NOT NULL DEFAULT 'app',
  is_read    TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_n_user (user_id, is_read, created_at),
  CONSTRAINT fk_n_u FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE achievements (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code        VARCHAR(40) NOT NULL,
  name        VARCHAR(80) NOT NULL,
  description VARCHAR(200) NOT NULL,
  icon        VARCHAR(40) NOT NULL DEFAULT 'award',
  xp_reward   INT UNSIGNED NOT NULL DEFAULT 100,
  UNIQUE KEY uq_ach_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_achievements (
  user_id        INT UNSIGNED NOT NULL,
  achievement_id INT UNSIGNED NOT NULL,
  earned_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, achievement_id),
  CONSTRAINT fk_ua_u FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_ua_a FOREIGN KEY (achievement_id) REFERENCES achievements(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE promotions (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title        VARCHAR(120) NOT NULL,
  body         VARCHAR(500) NOT NULL,
  promo_code   VARCHAR(30) NULL,
  credit_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  max_redemptions INT UNSIGNED NULL,
  redemptions  INT UNSIGNED NOT NULL DEFAULT 0,
  is_active    TINYINT(1) NOT NULL DEFAULT 1,
  ends_at      DATETIME NULL,
  created_by   INT UNSIGNED NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_promo_code (promo_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE support_tickets (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  category    VARCHAR(40) NOT NULL,
  subject     VARCHAR(160) NOT NULL,
  message     TEXT NOT NULL,
  status      ENUM('open','answered','closed') NOT NULL DEFAULT 'open',
  admin_reply TEXT NULL,
  replied_by  INT UNSIGNED NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  replied_at  DATETIME NULL,
  KEY idx_st_status (status),
  CONSTRAINT fk_st_u FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_st_admin FOREIGN KEY (replied_by) REFERENCES admin_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_logs (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  actor_type ENUM('admin','user','system') NOT NULL,
  actor_id   INT UNSIGNED NULL,
  action     VARCHAR(60) NOT NULL,
  entity     VARCHAR(40) NULL,
  entity_id  INT UNSIGNED NULL,
  details    TEXT NULL,
  ip         VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_audit_actor (actor_type, actor_id),
  KEY idx_audit_action (action),
  KEY idx_audit_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rate_limits (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  rkey       VARCHAR(120) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_rl (rkey, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
