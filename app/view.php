<?php
function e(string|int $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function money(int $cents): string
{
    return intdiv($cents,100) . ',' . str_pad((string)($cents % 100),2,'0',STR_PAD_LEFT);
}
$headings = ['/login'=>'Вход','/register'=>'Регистрация','/account'=>'Бонусный счёт',
             '/operator'=>'Регистрация покупки','/error'=>'Сообщение системы'];
$title = $headings[$route] ?? 'Сообщение системы';
?>
<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title) ?> · Программа лояльности</title>
<link rel="stylesheet" href="/style.css">
</head>
<body>
<header><nav aria-label="Основная навигация">
<a class="brand" href="/"><span class="brand-mark" aria-hidden="true">✦</span>Программа лояльности</a>
<div class="nav-actions">
<?php if ($user): ?>
<form method="post" action="/logout">
<input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><button>Выйти</button></form>
<?php else: ?>
<a href="/login"<?= $route === '/login' ? ' aria-current="page"' : '' ?>>Вход</a>
<a href="/register"<?= $route === '/register' ? ' aria-current="page"' : '' ?>>Регистрация</a>
<?php endif ?>
</div>
</nav></header>
<main class="<?= $route === '/account' ? 'account-page' : 'form-page' ?>"><h1><?= e($title) ?></h1>
<?php if ($message): ?><p class="message" role="status"><?= e($message) ?></p><?php endif ?>
<?php if ($route === '/login' || $route === '/register'): ?>
<form class="card entry-form" method="post" action="<?= e($route) ?>">
<input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
<label>Электронная почта<input name="email" type="email" maxlength="254" autocomplete="email" required></label>
<label>Пароль<input name="password" type="password" minlength="10" maxlength="72" autocomplete="<?= $route === '/login' ? 'current-password' : 'new-password' ?>" required></label>
<button><?= $route === '/login' ? 'Войти' : 'Создать счёт' ?></button></form>
<?php elseif ($route === '/operator'): ?>
<form class="card entry-form" method="post" action="/operator">
<input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
<div class="fields">
<label>Номер счёта<input name="client" type="number" min="1" max="4294967295" required></label>
<label>Номер чека<input name="receipt" maxlength="40" pattern="[A-Za-z0-9\x2D]+" required></label>
<label>Сумма, коп.<input name="gross" type="number" min="1" max="100000000" required></label>
<label>Списать баллов<input name="redeem" type="number" min="0" max="200000" value="0" aria-describedby="redeem-limit" required></label>
</div>
<p class="field-note">Введите сумму в копейках. Например, 1000 ₽ соответствует 100000 коп.</p>
<p id="redeem-limit" role="status">Введите номер счёта и сумму покупки, чтобы узнать лимит.</p>
<script src="/operator.js" defer></script>
<button>Провести покупку</button></form>
<?php elseif ($route === '/account'): ?>
<section class="card summary" aria-label="Данные бонусного счёта">
<dl>
<div class="summary-main"><dt>Баланс, баллов</dt><dd><?= e($account['balance']) ?></dd></div>
<div><dt>Экономия, ₽</dt><dd><?= money((int)$account['saved_cents']) ?></dd></div>
<div><dt>Номер счёта</dt><dd><?= e($account['user_id']) ?></dd></div>
</dl>
</section>
<section class="card history">
<h2>История покупок</h2>
<?php if (!$rows): ?><p>Покупок на этой странице пока нет.</p><?php else: ?>
<div class="table"><table><thead><tr><th>Дата</th><th>Чек</th><th>Сумма, ₽</th><th>Списано</th><th>Начислено</th></tr></thead><tbody>
<?php foreach ($rows as $row): ?><tr><td><?= e($row['created_at']) ?></td>
<td><?= e($row['receipt']) ?></td><td><?= money((int)$row['gross_cents']) ?></td>
<td><?= e($row['redeemed']) ?></td><td><?= e($row['earned']) ?></td></tr><?php endforeach ?>
</tbody></table></div><?php endif ?>
<?php if ($next): ?><p><a href="/account?before=<?= e($next) ?>">Более ранние покупки</a></p><?php endif ?>
<?php if (isset($_GET['before'])): ?><p><a href="/account">К последним покупкам</a></p><?php endif ?>
</section>
<?php endif ?>
</main>
</body>
</html>
