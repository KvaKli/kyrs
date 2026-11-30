<?php
declare(strict_types=1);

require __DIR__ . '/../app/Model.php';
session_start([
    'use_strict_mode' => 1, 'cookie_httponly' => true, 'cookie_samesite' => 'Lax',
    'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
header('Cache-Control: no-store');
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$user = $_SESSION['user'] ?? null;
$route = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];
$message = $_SESSION['message'] ?? '';
unset($_SESSION['message']);

function redirect(string $path, string $message = ''): never
{
    $_SESSION['message'] = $message;
    header('Location: ' . $path, true, 303);
    exit;
}

function input(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? $value : '';
}

function integer(string $value, int $min, int $max): int
{
    $result = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range'=>$min,'max_range'=>$max]]);
    if ($result === false) {
        throw new DomainError('Проверьте числовое значение.');
    }
    return $result;
}

try {
    $db = new PDO(getenv('LOYALTY_DSN'), getenv('LOYALTY_DB_USER'), getenv('LOYALTY_DB_PASSWORD'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $model = new Model($db);
    if ($method === 'GET' && $route === '/operator/limit') {
        header('Content-Type: application/json; charset=UTF-8');
        if (($user['role'] ?? '') !== 'operator') {
            http_response_code(403);
            echo json_encode(['error' => 'Для расчёта войдите как оператор.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        try {
            $client = integer(is_string($_GET['client'] ?? null) ? $_GET['client'] : '', 1, 4294967295);
            $gross = integer(is_string($_GET['gross'] ?? null) ? $_GET['gross'] : '', 1, 100000000);
            echo json_encode(['limit' => $model->redemptionLimit($client, $gross)]);
        } catch (DomainError $error) {
            http_response_code(422);
            echo json_encode(['error' => $error->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }
    if ($method === 'POST') {
        if (!hash_equals($_SESSION['csrf'], input('csrf'))) {
            http_response_code(403);
            $route = '/error';
            $message = 'Форма устарела. Откройте страницу заново.';
        } elseif ($route === '/login' || $route === '/register') {
            if ($user) {
                redirect('/');
            }
            $email = strtolower(trim(input('email')));
            $password = input('password');
            if (strlen($email) > 254 || !filter_var($email,FILTER_VALIDATE_EMAIL)
                || strlen($password) < 10 || strlen($password) > 72 || str_contains($password, "\0")) {
                throw new DomainError('Проверьте адрес и пароль (от 10 до 72 байт).');
            }
            if ($route === '/register') {
                $model->register($email,$password);
                redirect('/login','Счёт создан. Войдите в систему.');
            }
            $identity = $model->authenticate($email,$password);
            session_regenerate_id(true);
            $_SESSION = ['user'=>$identity,'csrf'=>bin2hex(random_bytes(32))];
            redirect('/');
        } elseif ($route === '/logout' && $user) {
            session_regenerate_id(true);
            $_SESSION = [];
            redirect('/login');
        } elseif ($route === '/operator' && ($user['role'] ?? '') === 'operator') {
            $receipt = strtoupper(trim(input('receipt')));
            if (!preg_match('/^[A-Z0-9-]{1,40}$/D', $receipt)) {
                throw new DomainError('Чек: до 40 латинских букв, цифр и дефисов.');
            }
            $model->purchase(
                $user['id'], integer(input('client'),1,4294967295), $receipt,
                integer(input('gross'),1,100000000), integer(input('redeem'),0,200000)
            );
            redirect('/operator','Покупка проведена.');
        } else {
            http_response_code(403);
            $route = '/error';
            $message = 'Действие недоступно.';
        }
    } elseif ($method === 'GET') {
        if ($route === '/') {
            redirect(match ($user['role'] ?? '') {'client'=>'/account','operator'=>'/operator',default=>'/login'});
        }
        if ($route === '/account' && ($user['role'] ?? '') === 'client') {
            $cursor = $_GET['before'] ?? null;
            if ($cursor !== null && !is_string($cursor)) {
                throw new DomainError('Некорректный номер страницы истории.');
            }
            [$account,$rows,$next] = $model->account($user['id'], $cursor === null ? null : integer($cursor,1,4294967295));
        } elseif (($route === '/account' && ($user['role'] ?? '') !== 'client')
            || ($route === '/operator' && ($user['role'] ?? '') !== 'operator')) {
            http_response_code(403);
            $route = '/error';
            $message = 'Страница недоступна для вашей роли.';
        } elseif ($user && in_array($route,['/login','/register'],true)) {
            redirect('/');
        } elseif (!in_array($route,['/login','/register','/operator'],true)) {
            http_response_code(404);
            $route = '/error';
            $message = 'Страница не найдена.';
        }
    } else {
        http_response_code(405);
        header('Allow: GET, POST');
        $route = '/error';
        $message = 'Метод запроса не поддерживается.';
    }
} catch (DomainError $error) {
    http_response_code(422);
    $message = $error->getMessage();
    if ($route === '/account') {
        $route = '/error';
    }
} catch (Throwable $error) {
    error_log(get_class($error) . ': ' . $error->getCode());
    http_response_code(500);
    $route = '/error';
    $message = 'Не удалось обработать запрос.';
}
require __DIR__ . '/../app/view.php';
