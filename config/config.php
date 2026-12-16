<?php
/**
 * BABAYAGA E-GAMES — configuration
 * Edit the values below for your environment (XAMPP defaults shown).
 */

// ---- Database (XAMPP default: root / empty password)
define('DB_HOST', '127.0.0.1');
define('DB_PORT', 3306);
define('DB_NAME', 'babayaga_egames');
define('DB_USER', 'root');
define('DB_PASS', '');

// ---- App
define('APP_NAME', 'BABAYAGA E-GAMES');
define('APP_SLOGAN', 'Play. Compete. Dominate.');
define('APP_TIMEZONE', 'Africa/Accra');
define('APP_DEBUG', true);           // set false in production
define('APP_CURRENCY', 'GH₵');

// Leave empty to auto-detect (works in http://localhost/babayaga-egames/ and in a domain root).
define('BASE_URL_OVERRIDE', '');

// ---- Secrets: CHANGE THESE before going live (any long random strings).
define('APP_SECRET', 'change-me-to-a-long-random-string-9f3b1c7e2a');
define('WEBHOOK_SECRET', 'change-me-webhook-hmac-secret-4d8e0a6c1b');

// ---- Payment provider (Hubtel adapter). Simulator is used until real money is enabled
// in Admin > Settings > Compliance gate AND these credentials are filled in.
define('HUBTEL_CLIENT_ID', '');
define('HUBTEL_CLIENT_SECRET', '');
define('HUBTEL_MERCHANT_ACCOUNT', '');
define('HUBTEL_RECEIVE_URL', '');    // Hubtel "receive money" endpoint for your account — copy from your Hubtel docs
define('HUBTEL_STATUS_URL', '');     // Hubtel transaction status endpoint
define('HUBTEL_SEND_URL', '');       // Hubtel "send money" (payout) endpoint

// ---- SMS / email (left blank = notifications stored in-app and logged only)
define('SMS_SENDER_ID', 'BABAYAGA');
define('SMS_API_URL', '');
define('SMS_API_KEY', '');
define('MAIL_FROM', 'no-reply@babayaga-egames.local');

// ---- Uploads
define('MAX_EVIDENCE_MB', 20);
