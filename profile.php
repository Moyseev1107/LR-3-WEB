<?php

require_once __DIR__ . '/user-actions.php';

require_once __DIR__ . '/session-db.php';

$userId = $_SESSION['user']['id'] ?? null;

if (!$userId) {
    header('Location: auth.php');
    exit;
}

$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function postValue(string $key): string
{
    return is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
}

function profileSaved(string $message): void
{
    $_SESSION['profile_notice'] = $message;
    header('Location: profile.php', true, 303);
    exit;
}

$error = '';
$notice = $_SESSION['profile_notice'] ?? '';
unset($_SESSION['profile_notice']);

$account = null;
$name = '';
$email = '';

try {
    $db = require __DIR__ . '/db.php';

    $query = $db->prepare(
        'SELECT name, email, password_hash FROM users WHERE id = ?'
    );
    $query->execute([$userId]);
    $account = $query->fetch();

    if (!$account) {
        $_SESSION = [];
        session_regenerate_id(true);
        header('Location: auth.php');
        exit;
    }

    $name = $account['name'];
    $email = $account['email'];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = postValue('action');

        if (!hash_equals($_SESSION['csrf'], postValue('csrf'))) {
            http_response_code(403);
            $error = 'Обнови страницу и попробуй снова.';
        } elseif ($action === 'profile') {
            $name = trim(postValue('name'));
            $email = strtolower(trim(postValue('email')));

            if (!preg_match('/\A.{2,100}\z/u', $name)) {
                $error = 'Имя должно содержать от 2 до 100 символов.';
            } elseif (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Введи корректный email.';
            } else {
                $query = $db->prepare('UPDATE users SET name = ?, email = ? WHERE id = ?');
                $query->execute([$name, $email, $userId]);

                $_SESSION['user']['name'] = $name;
                $_SESSION['user']['email'] = $email;
                logUserAction((int) $userId, 'profile_updated', 'profile.php', $db);
                profileSaved('Профиль обновлён.');
            }
        } elseif ($action === 'password') {
            $oldPassword = postValue('old_password');
            $newPassword = postValue('new_password');

            if (!password_verify($oldPassword, $account['password_hash'])) {
                $error = 'Текущий пароль введён неверно.';
            } elseif (!preg_match('/\A.{8,}\z/us', $newPassword)
                || strlen($newPassword) > 72
                || str_contains($newPassword, "\0")) {
                $error = 'Новый пароль должен содержать минимум 8 символов и занимать не более 72 байт.';
            } elseif ($newPassword !== postValue('confirm_password')) {
                $error = 'Новый пароль и подтверждение не совпадают.';
            } else {
                $query = $db->prepare(
                    'UPDATE users SET password_hash = ?
                     WHERE id = ? AND BINARY password_hash = ?'
                );
                $query->execute([
                    password_hash($newPassword, PASSWORD_BCRYPT),
                    $userId,
                    $account['password_hash'],
                ]);

                if ($query->rowCount() === 1) {
                    session_regenerate_id(true);
                    $_SESSION['csrf'] = bin2hex(random_bytes(32));
                    logUserAction((int) $userId, 'password_changed', 'profile.php', $db);
                    profileSaved('Пароль изменён.');
                }

                $error = 'Пароль уже изменился. Обнови страницу и попробуй снова.';
            }
        }
    }
} catch (PDOException $exception) {
    if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
        $error = 'Этот email уже используется другим аккаунтом.';
    } else {
        error_log($exception->getMessage());
        http_response_code(500);
        $error = 'Не удалось загрузить или сохранить профиль.';
    }
}
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Настройки профиля — Тех.Среда</title>
  <link rel="stylesheet" href="fonts.css">
  <link rel="stylesheet" href="global.css">
  <link rel="stylesheet" href="styles.css">
  <script src="profile-details.js" defer></script>
</head>
<body>
  <main class="wrap section" style="max-width: 34rem;">
    <p><a class="text-link" href="auth.php">В личный кабинет</a></p>
    <h1>Настройки профиля</h1>

    <?php if ($notice !== ''): ?>
      <p role="status"><?= escape($notice) ?></p>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
      <p role="alert"><?= escape($error) ?></p>
    <?php endif; ?>

    <?php if ($account): ?>
      <section class="form-panel" style="margin-top: 1rem;">
        <h2>Имя и электронная почта</h2>

        <form id="profile-details-form" method="post" action="profile.php">
          <input type="hidden" name="csrf" value="<?= escape($_SESSION['csrf']) ?>">
          <input type="hidden" name="action" value="profile">

          <label for="name">Имя</label>
          <input id="name" name="name" autocomplete="name"
                 minlength="2" maxlength="100" value="<?= escape($name) ?>" required>

          <label for="email">Электронная почта</label>
          <input id="email" name="email" type="email" autocomplete="email"
                 maxlength="254" value="<?= escape($email) ?>" required>

          <button class="button primary" type="submit">Сохранить профиль</button>
        </form>
        <p id="profile-save-status" role="status"></p>
      </section>

      <section class="form-panel" style="margin-top: 1rem;">
        <h2>Смена пароля</h2>

        <form method="post" action="profile.php">
          <input type="hidden" name="csrf" value="<?= escape($_SESSION['csrf']) ?>">
          <input type="hidden" name="action" value="password">

          <label for="old-password">Текущий пароль</label>
          <input id="old-password" name="old_password" type="password"
                 autocomplete="current-password" required>

          <label for="new-password">Новый пароль</label>
          <input id="new-password" name="new_password" type="password"
                 autocomplete="new-password" minlength="8" required>

          <label for="confirm-password">Повтори новый пароль</label>
          <input id="confirm-password" name="confirm_password" type="password"
                 autocomplete="new-password" minlength="8" required>

          <button class="button primary" type="submit">Сменить пароль</button>
        </form>
      </section>
    <?php endif; ?>
  </main>
</body>
</html>