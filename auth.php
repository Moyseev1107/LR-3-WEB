<?php

require_once __DIR__ . '/user-actions.php';

require_once __DIR__ . '/session-db.php';

$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function postValue(string $key): string
{
    return is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
}

function redirectToLogin(): void
{
    if (defined('AUTH_API_RESPONSE')) {
        http_response_code(($_POST['action'] ?? '') === 'register' ? 201 : 200);
        echo json_encode(['ok' => true]);
        exit;
    }

    header('Location: auth.php', true, 303);
    exit;
}

$register = ($_GET['mode'] ?? '') === 'register';
$error = '';
$name = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = postValue('action');
    $register = $action === 'register';

    if (!hash_equals($_SESSION['csrf'], postValue('csrf'))) {
        http_response_code(403);
        $error = 'Обнови страницу и попробуй снова.';
        } elseif ($action === 'feedback' && isset($_SESSION['user'])) {
        $subject = trim(postValue('subject'));
        $message = trim(postValue('message'));
        $rating = postValue('rating');

        if (!preg_match('/\A.{3,200}\z/u', $subject)) {
            $error = 'Тема должна содержать от 3 до 200 символов.';
        } elseif (!preg_match('/\A.{10,2000}\z/us', $message)) {
            $error = 'Сообщение должно содержать от 10 до 2000 символов.';
        } elseif (!in_array($rating, ['', '1', '2', '3', '4', '5'], true)) {
            $error = 'Выбери оценку от 1 до 5 или оставь её пустой.';
        } else {
            try {
                $db = require __DIR__ . '/db.php';
                $query = $db->prepare(
                    'INSERT INTO feedback (user_id, subject, message, rating)
                     VALUES (?, ?, ?, ?)'
                );
                $query->execute([
                    $_SESSION['user']['id'],
                    $subject,
                    $message,
                    $rating === '' ? null : (int) $rating,
                ]);
                logUserAction((int) $_SESSION['user']['id'], 'feedback_sent', 'auth.php', $db);
                $_SESSION['notice'] = 'Сообщение отправлено.';
                redirectToLogin();
            } catch (PDOException $exception) {
                error_log($exception->getMessage());
                $error = 'Не удалось сохранить сообщение. Попробуй ещё раз.';
            }
        }
    } elseif ($action === 'logout') {
        if (isset($_SESSION['user']['id'])) {
          logUserAction((int) $_SESSION['user']['id'], 'logout', 'auth.php');
        }
        $_SESSION = [];
        session_regenerate_id(true);
        redirectToLogin();
    } elseif (!isset($_SESSION['user']) && in_array($action, ['register', 'login'], true)) {
        $name = trim(postValue('name'));
        $email = strtolower(trim(postValue('email')));
        $password = postValue('password');

        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Введи корректный email.';
        } elseif ($password === '' || strlen($password) > 72 || str_contains($password, "\0")) {
            $error = 'Введи пароль длиной не более 72 байт.';
        } elseif ($register && !preg_match('/\A.{2,100}\z/u', $name)) {
            $error = 'Имя должно содержать от 2 до 100 символов.';
        } elseif ($register && !preg_match('/\A.{8,}\z/us', $password)) {
            $error = 'Пароль должен содержать минимум 8 символов.';
        } elseif ($register && $password !== postValue('confirm_password')) {
            $error = 'Пароли не совпадают.';
        } else {
            try {
                $db = require __DIR__ . '/db.php';

                if ($register) {
                    $query = $db->prepare(
                        "INSERT INTO users (name, email, password_hash, role)
                         VALUES (?, ?, ?, 'user')"
                    );
                    $query->execute([$name, $email, password_hash($password, PASSWORD_BCRYPT)]);

                    $_SESSION['notice'] = 'Аккаунт создан. Теперь войди с указанным email и паролем.';
                    redirectToLogin();
                }

                $query = $db->prepare(
                    'SELECT id, name, email, password_hash, role FROM users WHERE email = ?'
                );
                $query->execute([$email]);
                $account = $query->fetch();

                if (!$account || !password_verify($password, $account['password_hash'])) {
                    $error = 'Неверный email или пароль.';
                } else {
                    $query = $db->prepare(
                        'UPDATE users SET last_login = CURRENT_TIMESTAMP WHERE id = ?'
                    );
                    $query->execute([$account['id']]);

                    session_regenerate_id(true);
                    $_SESSION['csrf'] = bin2hex(random_bytes(32));
                    $_SESSION['user'] = [
                        'id' => $account['id'],
                        'name' => $account['name'],
                        'email' => $account['email'],
                        'role' => $account['role'],
                    ];
                    logUserAction((int) $account['id'], 'login', 'auth.php', $db);
                    redirectToLogin();
                }
            } catch (PDOException $exception) {
                if ($register && (int) ($exception->errorInfo[1] ?? 0) === 1062) {
                    $error = 'Аккаунт с таким email уже существует. Воспользуйся формой входа.';
                } else {
                    error_log($exception->getMessage());
                    $error = 'Не удалось обработать запрос. Попробуй ещё раз.';
                }
            }
        }
    }
}
if (defined('AUTH_API_RESPONSE')) {
    $status = http_response_code();

    if ($status < 400) {
        $status = $error !== '' ? 422 : 409;
    }

    http_response_code($status);
    echo json_encode(
        ['error' => $error !== '' ? $error : 'Действие недоступно в текущей сессии.'],
        JSON_UNESCAPED_UNICODE
    );
    exit;
}
$user = $_SESSION['user'] ?? null;
$bookings = null;

if ($user) {
    try {
        $bookingDb = require __DIR__ . '/db.php';
        $bookingQuery = $bookingDb->prepare(
            'SELECT b.id, b.created_at, bi.product_name, bi.quantity
             FROM bookings AS b
             JOIN booking_items AS bi ON bi.booking_id = b.id
             WHERE b.user_id = ?
             ORDER BY b.id DESC, bi.id'
        );
        $bookingQuery->execute([$user['id']]);

        $bookings = [];
        foreach ($bookingQuery->fetchAll() as $row) {
            $id = (int) $row['id'];
            $bookings[$id]['created_at'] = $row['created_at'];
            $bookings[$id]['items'][] = $row;
        }
    } catch (PDOException $exception) {
        error_log($exception->getMessage());
    }
}
$feedback = null;

$isAdmin = false;

if ($user) {
    try {
        $db = require __DIR__ . '/db.php';
        $roleQuery = $db->prepare('SELECT role FROM users WHERE id = ?');
        $roleQuery->execute([$user['id']]);
        $isAdmin = $roleQuery->fetchColumn() === 'admin';
        $sql = 'SELECT f.subject, f.message, f.rating, f.created_at, u.name AS author
                FROM feedback AS f
                JOIN users AS u ON u.id = f.user_id';

        if ($isAdmin) {
            $query = $db->query($sql . ' ORDER BY f.created_at DESC, f.id DESC');
        } else {
            $query = $db->prepare(
                $sql . ' WHERE f.user_id = ? ORDER BY f.created_at DESC, f.id DESC'
            );
            $query->execute([$user['id']]);
        }

        $feedback = $query->fetchAll();

    } catch (PDOException $exception) {
        error_log($exception->getMessage());
    }
}
$notice = $_SESSION['notice'] ?? '';
unset($_SESSION['notice']);

$title = $user ? 'Личный кабинет' : ($register ? 'Создать аккаунт' : 'Войти');
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= escape($title) ?> — Тех.Среда</title>
  <link rel="stylesheet" href="fonts.css">
  <link rel="stylesheet" href="global.css">
  <link rel="stylesheet" href="styles.css">
  <script src="activity.js" defer></script>
  <script src="feedback.js" defer></script>
  <script src="account-api.js" defer></script>
</head>
<body>
  <main class="wrap section" style="max-width: 34rem;">
    <p><a class="text-link" href="index.html">На главную</a></p>

    <section class="form-panel" style="margin-top: 1rem;">
      <h1><?= escape($title) ?></h1>
      <p id="auth-api-status" role="status"></p>

      <?php if ($notice !== ''): ?>
        <p role="status"><?= escape($notice) ?></p>
      <?php endif; ?>

      <?php if ($error !== ''): ?>
        <p role="alert"><?= escape($error) ?></p>
      <?php endif; ?>

      <?php if ($user): ?>
        <p>Привет, <?= escape($user['name']) ?>!</p>
        <p>Твой email: <?= escape($user['email']) ?></p>
        <p><a class="text-link" href="profile.php">Настройки профиля</a></p>

        <form method="post" action="auth.php" data-auth-operation="logout">
          <input type="hidden" name="csrf" value="<?= escape($_SESSION['csrf']) ?>">
          <input type="hidden" name="action" value="logout">
          <button class="button secondary" type="submit">Выйти</button>
        </form>
        <section aria-labelledby="activity-title" style="margin-top: 2rem;">
          <h2 id="activity-title">Последние действия</h2>
          <p id="activity-status" role="status">Загружаем журнал…</p>
          <ul id="activity-list" hidden></ul>
        </section>
  <section aria-labelledby="history-title" style="margin-top: 2rem;">
  <h2 id="history-title">Недавние просмотры и поиск</h2>

  <h3>Просмотренные карточки</h3>
  <?php if (empty($_SESSION['recent_items'])): ?>
    <p>Ты пока не открывал карточки в этой сессии.</p>
  <?php else: ?>
    <ul>
      <?php foreach ($_SESSION['recent_items'] as $alias => $title): ?>
        <li>
          <a class="text-link" href="item.php?alias=<?= rawurlencode((string) $alias) ?>">
            <?= escape($title) ?>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>

  <h3 style="margin-top: 1rem;">Поисковые запросы</h3>
  <?php if (empty($_SESSION['recent_searches'])): ?>
    <p>Ты пока ничего не искал в этой сессии.</p>
  <?php else: ?>
    <ul>
      <?php foreach ($_SESSION['recent_searches'] as $recentQuery): ?>
        <li>
          <a class="text-link" href="search.php?q=<?= rawurlencode($recentQuery) ?>">
            <?= escape($recentQuery) ?>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>
<section aria-labelledby="bookings-title" style="margin-top: 2rem;">
  <h2 id="bookings-title">Мои бронирования</h2>
  <p><a class="text-link" href="cart.php">Открыть корзину</a></p>

  <?php if ($bookings === null): ?>
    <p>Не удалось загрузить бронирования.</p>
  <?php elseif (!$bookings): ?>
    <p>Подтверждённых бронирований пока нет.</p>
  <?php else: ?>
    <ul>
      <?php foreach ($bookings as $id => $booking): ?>
        <li style="margin-top: 1rem;">
          <h3>Бронирование №<?= (int) $id ?></h3>
          <p>Подтверждено <?= escape($booking['created_at']) ?></p>
          <ul>
            <?php foreach ($booking['items'] as $item): ?>
              <li>
                <?= escape($item['product_name']) ?>
                · Количество мест: <?= (int) $item['quantity'] ?>
              </li>
            <?php endforeach; ?>
          </ul>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>
        <section id="feedback" aria-labelledby="feedback-title" style="margin-top: 2rem;">
  <h2 id="feedback-title">Обратная связь</h2>

  <form id="feedback-form" method="post" action="api/feedback.php">
    <input type="hidden" name="csrf" value="<?= escape($_SESSION['csrf']) ?>">
    <input type="hidden" name="action" value="feedback">

    <label for="subject">Тема</label>
    <input id="subject" name="subject" minlength="3" maxlength="200"
           value="<?= escape($subject ?? '') ?>" required>

    <label for="message">Сообщение</label>
    <textarea id="message" name="message" rows="5"
              minlength="10" maxlength="2000"
              style="font: inherit; padding: 0.6rem; border-radius: 0.5rem;"
              required><?= escape($message ?? '') ?></textarea>

    <label for="rating">Оценка для отзыва</label>
    <select id="rating" name="rating">
      <option value="">Без оценки</option>
      <?php for ($value = 1; $value <= 5; $value++): ?>
        <option value="<?= $value ?>"
          <?= ($rating ?? '') === (string) $value ? 'selected' : '' ?>>
          <?= $value ?>
        </option>
      <?php endfor; ?>
    </select>

    <button class="button primary" type="submit">Отправить</button>
  </form>
  <p id="feedback-status" role="status"></p>
</section>

<section aria-labelledby="feedback-list-title" style="margin-top: 2rem;">
  <h2 id="feedback-list-title">Отзывы и обращения</h2>
  <p id="feedback-list-status" role="status">Загружаем список…</p>
  <ul id="feedback-list" hidden></ul>
</section>
      <?php else: ?>
        <form method="post" action="auth.php"
      data-auth-operation="<?= $register ? 'register' : 'login' ?>">
          <input type="hidden" name="csrf" value="<?= escape($_SESSION['csrf']) ?>">
          <input type="hidden" name="action" value="<?= $register ? 'register' : 'login' ?>">

          <?php if ($register): ?>
            <label for="name">Имя</label>
            <input id="name" name="name" autocomplete="name"
                   minlength="2" maxlength="100" value="<?= escape($name) ?>" required>
          <?php endif; ?>

          <label for="email">Электронная почта</label>
          <input id="email" name="email" type="email" autocomplete="username"
                 maxlength="254" value="<?= escape($email) ?>" required>

          <label for="password">Пароль</label>
          <input id="password" name="password" type="password"
                 autocomplete="<?= $register ? 'new-password' : 'current-password' ?>"
                 <?= $register ? 'minlength="8"' : '' ?> required>

          <?php if ($register): ?>
            <label for="confirm-password">Повтори пароль</label>
            <input id="confirm-password" name="confirm_password" type="password"
                   autocomplete="new-password" minlength="8" required>
          <?php endif; ?>

          <button class="button primary" type="submit">
            <?= $register ? 'Создать аккаунт' : 'Войти' ?>
          </button>
        </form>

        <p style="margin-top: 1rem;">
          <?php if ($register): ?>
            <a class="text-link" href="auth.php">Уже есть аккаунт? Войти</a>
          <?php else: ?>
            <a class="text-link" href="auth.php?mode=register">Зарегистрироваться</a>
          <?php endif; ?>
        </p>
      <?php endif; ?>
    </section>
  </main>
</body>
</html>