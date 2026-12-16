<?php
/**
 * Double-entry ledger.
 *
 * Every money movement is a balanced group of lines (sum of debits == sum of credits).
 * Accounts:
 *   user:{id}:deposit   player's deposited funds  (liability; credit = increase)  — usable for entries only
 *   user:{id}:prize     player's verified winnings (liability; credit = increase) — withdrawable
 *   user:{id}:promo     promotional credit        (liability; credit = increase) — entries only, never withdrawable
 *   clearing:{provider} money held at the payment provider (asset; debit = increase)
 *   escrow:t:{id}       entry fees held for a tournament until it is settled
 *   pool:t:{id}         prize pool of a settled tournament, paid out after verification
 *   platform:revenue    platform allocation
 *   platform:reserve    payment costs & reserve
 *   platform:marketing  cost of promotional credits / sponsor top-ups
 *   payout:pending      withdrawals approved-in-progress
 *
 * Cached balances in `wallets` are updated in the same DB transaction, with row locks.
 */

function wallet_for(int $userId, bool $lock = false): array
{
    $w = row('SELECT * FROM wallets WHERE user_id = ?' . ($lock ? ' FOR UPDATE' : ''), [$userId]);
    if (!$w) {
        q('INSERT IGNORE INTO wallets (user_id) VALUES (?)', [$userId]);
        $w = row('SELECT * FROM wallets WHERE user_id = ?' . ($lock ? ' FOR UPDATE' : ''), [$userId]);
    }
    return $w;
}

/**
 * @param array $lines [[account, 'debit'|'credit', amount], ...]
 * Must be called inside a DB transaction.
 */
function ledger_post(array $lines, string $refType, ?int $refId, string $description, bool $simulated = true): string
{
    if (!db()->inTransaction()) throw new LogicException('ledger_post must run inside a transaction');
    $dr = 0; $cr = 0;
    foreach ($lines as [$acc, $dir, $amt]) {
        $cents = (int)round($amt * 100);
        if ($cents <= 0) throw new InvalidArgumentException('Ledger amounts must be positive');
        if ($dir === 'debit') $dr += $cents; elseif ($dir === 'credit') $cr += $cents; else throw new InvalidArgumentException('Bad direction');
    }
    if ($dr !== $cr) throw new RuntimeException("Unbalanced ledger entry ($dr != $cr)");

    $group = 'TX' . date('ymdHis') . rand_code(6);
    foreach ($lines as [$acc, $dir, $amt]) {
        $userId = null;
        if (preg_match('/^user:(\d+):(deposit|prize|promo)$/', $acc, $m)) {
            $userId = (int)$m[1];
            $col = $m[2] . '_balance';
            $w = wallet_for($userId, true);
            $delta = $dir === 'credit' ? $amt : -$amt;
            if ((float)$w[$col] + $delta < -0.0001) throw new RuntimeException('Insufficient ' . $m[2] . ' balance');
            q("UPDATE wallets SET $col = $col + ? WHERE user_id = ?", [$delta, $userId]);
        }
        q('INSERT INTO wallet_transactions (txn_group, account, user_id, direction, amount, ref_type, ref_id, description, is_simulated) VALUES (?,?,?,?,?,?,?,?,?)',
          [$group, $acc, $userId, $dir, round($amt, 2), $refType, $refId, $description, $simulated ? 1 : 0]);
    }
    return $group;
}

/** Account balance from the ledger (credit-normal for user/escrow/pool/platform liability-style accounts). */
function ledger_balance(string $account): float
{
    return (float)val("SELECT COALESCE(SUM(CASE WHEN direction='credit' THEN amount ELSE -amount END),0) FROM wallet_transactions WHERE account = ?", [$account]);
}

/** Integrity check: every group balanced and cached wallets equal ledger. Returns list of problems. */
function ledger_integrity(): array
{
    $issues = [];
    foreach (rows("SELECT txn_group, SUM(CASE WHEN direction='debit' THEN amount ELSE 0 END) d, SUM(CASE WHEN direction='credit' THEN amount ELSE 0 END) c
                   FROM wallet_transactions GROUP BY txn_group HAVING ABS(d - c) > 0.001") as $r) {
        $issues[] = "Unbalanced group {$r['txn_group']} (D {$r['d']} / C {$r['c']})";
    }
    $calc = [];
    foreach (rows("SELECT account, SUM(CASE WHEN direction='credit' THEN amount ELSE -amount END) bal FROM wallet_transactions WHERE account LIKE 'user:%' GROUP BY account") as $r) {
        $calc[$r['account']] = round((float)$r['bal'], 2);
    }
    foreach (rows('SELECT user_id, deposit_balance, prize_balance, promo_balance FROM wallets') as $w) {
        foreach (['deposit', 'prize', 'promo'] as $k) {
            $l = $calc["user:{$w['user_id']}:$k"] ?? 0.0;
            if (abs($l - (float)$w[$k . '_balance']) > 0.001) $issues[] = "Wallet #{$w['user_id']} $k: cached " . $w[$k . '_balance'] . " vs ledger $l";
        }
    }
    return $issues;
}
