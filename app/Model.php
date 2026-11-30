<?php
declare(strict_types=1);

final class DomainError extends RuntimeException {}

final class Model
{
    public function __construct(private PDO $db) {}

    private function query(string $sql, array $parameters): PDOStatement
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($parameters);
        return $statement;
    }

    public function register(string $email, string $password): void
    {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $this->db->beginTransaction();
        try {
            $this->query('INSERT INTO users(email,password_hash) VALUES (?,?)', [$email,$hash]);
            $this->query('INSERT INTO bonus_accounts(user_id) VALUES (?)', [$this->db->lastInsertId()]);
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollBack();
            if ($error instanceof PDOException && (int)($error->errorInfo[1] ?? 0) === 1062) {
                throw new DomainError('Этот адрес уже зарегистрирован.');
            }
            throw $error;
        }
    }

    public function authenticate(string $email, string $password): array
    {
        $row = $this->query('SELECT id,role,password_hash FROM users WHERE email=?', [$email])->fetch();
        if (!$row || !password_verify($password, $row['password_hash'])) {
            throw new DomainError('Неверный адрес или пароль.');
        }
        return ['id' => (int)$row['id'], 'role' => $row['role']];
    }

    public function account(int $id, ?int $before): array
    {
        $account = $this->query(
            'SELECT user_id,balance,saved_cents FROM bonus_accounts WHERE user_id=?', [$id]
        )->fetch();
        $parameters = [$id];
        $where = 'account_id=?';
        if ($before !== null) {
            $where .= ' AND id<?';
            $parameters[] = $before;
        }
        $rows = $this->query(
            "SELECT id,receipt,gross_cents,redeemed,earned,created_at
             FROM purchases WHERE $where ORDER BY id DESC LIMIT 21", $parameters
        )->fetchAll();
        $next = count($rows) > 20;
        if ($next) {
            array_pop($rows);
        }
        return [$account, $rows, $next ? (int)end($rows)['id'] : null];
    }

    public function redemptionLimit(int $client, int $gross): int
    {
        $account = $this->query(
            'SELECT balance FROM bonus_accounts WHERE user_id=?', [$client]
        )->fetch();
        if (!$account) {
            throw new DomainError('Бонусный счёт не найден.');
        }
        return $this->maximumRedemption((int)$account['balance'], $gross);
    }

    private function maximumRedemption(int $balance, int $gross): int
    {
        return min($balance, intdiv($gross, 500));
    }

    public function purchase(int $operator, int $client, string $receipt, int $gross, int $redeem): void
    {
        $this->db->beginTransaction();
        try {
            $account = $this->query(
                'SELECT balance FROM bonus_accounts WHERE user_id=? FOR UPDATE', [$client]
            )->fetch();
            if (!$account) {
                throw new DomainError('Бонусный счёт не найден.');
            }
            $limit = $this->maximumRedemption((int)$account['balance'], $gross);
            if ($redeem > $limit) {
                throw new DomainError("Превышен доступный лимит списания. Сейчас можно списать до $limit баллов.");
            }
            $earned = intdiv($gross - $redeem * 100, 2000);
            $this->query(
                'INSERT INTO purchases(account_id,operator_id,receipt,gross_cents,redeemed,earned)
                 VALUES (?,?,?,?,?,?)', [$client,$operator,$receipt,$gross,$redeem,$earned]
            );
            $purchase = $this->db->lastInsertId();
            foreach (['redeem' => $redeem, 'earn' => $earned] as $kind => $points) {
                if ($points > 0) {
                    $this->query(
                        'INSERT INTO bonus_transactions VALUES (?,?,?)', [$purchase,$kind,$points]
                    );
                }
            }
            $this->query(
                'UPDATE bonus_accounts SET balance=balance+?, saved_cents=saved_cents+? WHERE user_id=?',
                [$earned - $redeem,$redeem * 100,$client]
            );
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollBack();
            if ($error instanceof PDOException && (int)($error->errorInfo[1] ?? 0) === 1062) {
                throw new DomainError('Чек уже зарегистрирован.');
            }
            throw $error;
        }
    }
}
