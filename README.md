# BABAYAGA E-GAMES — Play. Compete. Dominate.

A database-driven esports tournament platform for Ghana: PHP 8 + MySQL + jQuery, built to run on XAMPP and deploy to cPanel.

> **Demo mode.** Payments, prizes and payouts are **SIMULATED** and clearly labelled until the real-money **compliance gate** is opened (Admin → Platform Settings). Opening it needs Ghanaian regulatory approval details, payment-provider approval and live Hubtel credentials.

---

## 1. Install on XAMPP (5 minutes)

1. Copy the `babayaga-egames` folder into `C:\xampp\htdocs\` (macOS: `/Applications/XAMPP/htdocs/`).
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Open **http://localhost/babayaga-egames/install.php**.
4. Leave "Load realistic demo data" ticked and click **Install**.
5. Delete `install.php` afterwards. Re-running it is blocked by `config/installed.lock` anyway.

**Alternative:** in phpMyAdmin, import `database/babayaga_egames_with_demo.sql`. It creates the database with demo data.

If your MySQL root has a password, edit `config/config.php` (`DB_USER`, `DB_PASS`).

## 2. Default logins

| Who | URL | Username | Password |
|---|---|---|---|
| **Super Admin** | `/admin/login.php` | `admin` | `Admin@12345` |
| Finance | `/admin/login.php` | `finance` | `Finance@123` |
| Moderator | `/admin/login.php` | `moderator` | `Moderator@123` |
| Support | `/admin/login.php` | `support` | `Support@123` |
| Demo player | `/login.php` | `NapoleonGamer` | `Player@123` |

All 39 other demo players use `Player@123`. **Change every default password before going live.** The admin panel shows a red banner until you do (Admin → My Account). Also set up 2FA there.

## 3. Admin console (`/admin/`)

| Module | What it does |
|---|---|
| Dashboard & Analytics | KPIs (gamers, entries, deposits, revenue, prizes, withdrawals, online now), 7/30/90-day charts, action queue, fill rates, recent payments, top gamers |
| Gamer Management | Search/filter/CSV export; per-player wallet, ledger, payments, tournaments, IP-sharing accounts; suspend/ban/activate; KYC approve/reject with secure ID viewer; promo credit; direct messages |
| Staff & Roles | Create staff, change role, disable, reset password + 2FA. Super admin only |
| Tournaments | Create/edit with a live prize calculator, draft → approval (four-eyes rule) → open → close → generate bracket → live → completed; cancel with automatic refunds |
| Match Verification | Side-by-side score reports with evidence and IPs; verify, override, walkover, reschedule, request resubmission |
| Disputes | Review evidence, resolve with a score, or reject |
| Games | Add or edit titles, colours, icons and licensed artwork, plus the in-game-ID field per game |
| Leaderboards | View per game or overall; rebuild from verified data |
| Payments | Filter, CSV export, reconcile, expire stale, re-check status with the provider |
| Wallets & Ledger | Player balances, double-entry ledger browser, trial balance, one-click integrity check |
| Withdrawals | KYC, name-match and risk checks; approve & pay, or reject with automatic refund |
| Prize Distribution | Approve or withhold prizes (blocked while disputes are open) |
| Financial Reports | Money in/out, revenue, reserve, promo cost, tournament P&L, monthly summary, CSV |
| Promotions | Promo codes (promo credit is never withdrawable) and broadcast announcements by audience |
| Customer Support | Reply to and close tickets |
| Platform Settings | Competition and money rules, compliance records, the **real-money gate** |
| Audit Logs | Append-only record of every sensitive action |

**Roles:** `super_admin` (everything) · `finance` (payments, wallets, withdrawals, prizes, reports, audit) · `moderator` (tournaments, matches, disputes, games, leaderboards, player moderation) · `support` (tickets, promotions, read-only players and disputes).

**Step-up security:** payouts, prize approvals, staff changes, cancellations, promo grants and gate changes require re-entering your password (plus your 2FA code if enabled). This lasts 10 minutes.

## 4. Player features

Landing page and dashboard · Explore Games · Tournament discovery (filter by game, fee, prize, date, format, status) · Tournament page with the full prize breakdown disclosed before registration · Registration with rules and terms acceptance → wallet or MoMo/Telecel Cash/AT Money/card payment → **server-side verification** → confirmation · Live matches · Match room (VS screen, countdown, score reporting with screenshot/video evidence, disputes) · Brackets and standings · Leaderboards (overall + per game, podium) · Wallet (deposit / withdraw / promo, three separate balances) · Transactions and ledger · Notifications (in-app; SMS/email hooks) · Public profile (level, XP, achievements, history, linked game accounts, KYC) · Settings (password, daily spending limit with 24 h cooling-off, self-exclusion) · Help & Support. Mobile users get a bottom navigation bar.

## 5. How the money works

- **Three balances, never mixed:** `deposit` (entries only), `promo` (entries only, never withdrawable), `prize` (verified winnings, the only withdrawable balance).
- **Double-entry ledger** (`wallet_transactions`): every movement is a balanced group. Wallet balances are cached and checked against the ledger.
- **Entry fees** sit in `escrow:t:{id}` until the tournament ends. Settlement then splits them into prize pool / platform revenue / payment costs & reserve, using the percentages shown to players.
- **Example (from the spec):** 100 players × GH₵2 = GH₵200 → prize pool GH₵140 (70%), platform GH₵40 (20%), reserve GH₵20 (10%). Split 50/30/20 → GH₵70 / GH₵42 / GH₵28. See *eFootball Weekend Cup* in the demo.
- Prizes are created as `pending_approval` and credited only after an admin approves them. Approval is impossible while a dispute is open.
- A player is **never registered from the browser**. Registration happens only when a pending payment becomes `success` through the signed webhook (`api/payment-webhook.php`, HMAC-SHA256) or a server-side status check. Handling is idempotent: a payment row is locked and processed once.

## 6. Going live (real money)

1. Get the regulatory determination/approval and your payment provider's approval.
2. In `config/config.php`, set `APP_DEBUG=false`, long random `APP_SECRET` and `WEBHOOK_SECRET`, and Hubtel credentials and endpoint URLs.
3. **Check `includes/payments.php` (Hubtel adapter) against your Hubtel merchant documentation.** Field names and endpoints differ between Hubtel products and must be confirmed. Point your Hubtel callback URL to `https://yourdomain/api/payment-webhook.php`.
4. Admin → Platform Settings → fill in Compliance records → type `ENABLE REAL MONEY` to open the gate (super admin + step-up auth).
5. Plug an SMS gateway into `send_sms_stub()` in `includes/functions.php` (OTP and notifications) and set `SMS_API_URL`. Until then, OTP codes are shown on screen in demo mode.
6. Use HTTPS. Sessions are httponly/SameSite. CSRF, prepared statements, output escaping and rate limits are already in place.

## 7. Vercel + Supabase deployment

The application can use Supabase PostgreSQL when `DATABASE_URL` is set; without it, local XAMPP continues to use the MySQL defaults. The Vercel entry point is a guarded PHP router (`api/router.php`); private source directories and the destructive installer are not web-routable. The runtime uses the community `vercel-php` runtime.

1. Apply `database/schema.postgres.sql` to a **new, empty** Supabase project, then run `database/storage.setup.sql`. The app schema enables RLS with no public policies: the PHP server must connect with the private database connection URL, not a browser key.
2. Seed the catalog and settings with `DATABASE_URL=... php database/bootstrap_production.php`. Do not run the demo installer or `seed_demo()` against production. To create the first admin in the same command, set `ADMIN_BOOTSTRAP_USERNAME`, `ADMIN_BOOTSTRAP_EMAIL`, and a unique 16+ character `ADMIN_BOOTSTRAP_PASSWORD` in that trusted shell. The script never prints the password.
3. Set `DATABASE_URL` in Vercel to the Supabase PostgreSQL connection string (prefer Supabase's transaction pooler for serverless; keep the password secret). Also set long random `APP_SECRET` and `WEBHOOK_SECRET`, `APP_DEBUG=false`, `SUPABASE_URL`, and the server-only `SUPABASE_SERVICE_ROLE_KEY`. Never expose the service key in browser code or commit these values. Redeploy after changing environment variables.
4. `avatars`, `games`, and `evidence` are public-read Storage buckets; `kyc` is private and is only served through the authenticated admin viewer. Uploads fail closed when Storage credentials are missing. PostgreSQL-backed PHP sessions survive separate serverless invocations.
5. Test with a Vercel preview before promoting production. The platform is in simulated payment mode by default; real-money operation still requires Hubtel credentials and the compliance approval described above.

`vercel.json` routes PHP requests to the runtime and ordinary assets through Vercel's static file handler. Keep `install.php` disabled on hosted environments; it remains intended only for local MySQL installations.

## 8. cPanel deployment

Upload the folder (or its contents) to `public_html/`, create a MySQL database and user in cPanel, put the credentials in `config/config.php`, then run `install.php` once and delete it. The `.htaccess` files block `config/`, `includes/`, `database/` and KYC uploads, and stop PHP from running in `uploads/`.

## 8. Project structure

```
index.php  login.php  register.php  verify-otp.php  forgot.php  games.php  tournaments.php
tournament.php  checkout.php  pay.php  live.php  matches.php  match.php  leaderboard.php
wallet.php  transactions.php  notifications.php  profile.php  settings.php  support.php
admin/      21 admin modules (+ _header/_footer/_sudo partials)
api/        notifications, payment-status, payment-webhook, avatar
includes/   bootstrap, db (PDO), functions (auth, CSRF, OTP, TOTP, rate limits), ledger, payments, engine, partials, layout/
database/   schema.sql (26 tables), seed.php, babayaga_egames_with_demo.sql
assets/     css/app.css, js/app.js, img/ (logo, emblem), vendor/ (jQuery, Chart.js, Bootstrap Icons, fonts — work offline)
uploads/    evidence, avatars, games, kyc (private)
```

## 9. Tournament engine notes

- **Single elimination:** automatic seeding, byes, winner advancement and a 3rd-place play-off.
- **Round robin / League:** full fixture list (circle method), 3/1/0 points, goal-difference tie-break.
- **Swiss:** next round paired automatically by points, avoiding rematches.
- **Double elimination** currently runs the main bracket plus the 3rd-place match. A losers' bracket is the main engine upgrade still open.
- **2v2 / Team:** the captain registers with team name and teammates, and reports results for the team.
- Games without official APIs use verified manual results: both players report with evidence. Matching reports go to admin verification (optional auto-verify setting); mismatches open a dispute automatically.
