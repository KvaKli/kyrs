SELECT a.user_id
FROM bonus_accounts AS a
LEFT JOIN purchases AS p ON p.account_id = a.user_id
LEFT JOIN bonus_transactions AS t ON t.purchase_id = p.id
GROUP BY a.user_id, a.balance, a.saved_cents
HAVING a.balance <> COALESCE(SUM(
  CASE WHEN t.kind = 'earn' THEN t.points
       WHEN t.kind = 'redeem' THEN -CAST(t.points AS SIGNED)
       ELSE 0 END), 0)
OR a.saved_cents <> 100 * COALESCE(SUM(
  CASE WHEN t.kind = 'redeem' THEN t.points ELSE 0 END), 0);
