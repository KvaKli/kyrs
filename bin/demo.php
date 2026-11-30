<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$accounts = [
    ['demo-operator@example.test', 'DemoOperator2026!', 'operator'],
    ['demo-client@example.test', 'DemoClient2026!', 'client'],
];

try {
    $db = new PDO(getenv('LOYALTY_DSN'), getenv('LOYALTY_DB_USER'), getenv('LOYALTY_DB_PASSWORD'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $insert = $db->prepare(
        'INSERT INTO users(email, password_hash, role) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE id = id'
    );
    $find = $db->prepare('SELECT id, role, password_hash FROM users WHERE email = ? FOR UPDATE');
    $createBalance = $db->prepare(
        'INSERT INTO bonus_accounts(user_id) VALUES (?) ON DUPLICATE KEY UPDATE user_id = user_id'
    );

    $db->beginTransaction();
    foreach ($accounts as [$email, $password, $role]) {
        $insert->execute([$email, password_hash($password, PASSWORD_DEFAULT), $role]);
        $find->execute([$email]);
        $user = $find->fetch();
        if ($user['role'] !== $role || !password_verify($password, $user['password_hash'])) {
            throw new RuntimeException("Адрес $email уже занят другой учётной записью.");
        }
        if ($role === 'client') {
            $createBalance->execute([$user['id']]);
            $clientId = $user['id'];
        }
    }
    $db->commit();
} catch (Throwable $error) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    $message = $error instanceof PDOException ? 'Не удалось создать демо-аккаунты. Проверьте подключение к базе.' : $error->getMessage();
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

foreach ($accounts as [$email, $password, $role]) {
    printf("%s: %s / %s\n", $role, $email, $password);
}
printf("Номер счёта клиента: %s\n", $clientId);
