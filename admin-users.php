<?php

require_once __DIR__ . '/session-db.php';

$userId = (int) ($_SESSION['user']['id'] ?? 0);

if ($userId === 0) {
    header('Location: auth.php');
    exit;
}

$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$error = '';
$notice = $_SESSION['admin_users_notice'] ?? '';
unset($_SESSION['admin_users_notice']);
$accounts = [];

try {
    $db = require __DIR__ . '/db.php';

    $query = $db->prepare('SELECT role FROM users WHERE id = ?');
    $query->execute([$userId]);

    if ($query->fetchColumn() !== 'admin') {
        http_response_code(403);
        header('Content-Type: text/plain; charset=UTF-8');
        exit('Эта страница доступна только администратору.');
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $csrf = $_POST['csrf'] ?? '';
        $role = $_POST['role'] ?? '';
        $targetId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        if (!is_string($csrf) || !hash_equals($_SESSION['csrf'], $csrf)) {
            http_response_code(403);
            $error = 'Обнови страницу и попробуй снова.';
        } elseif (!$targetId || !in_array($role, ['user', 'admin'], true)) {
            $error = 'Проверь выбранного пользователя и роль.';
        } elseif ($targetId === $userId) {
            $error = 'Свою роль менять нельзя.';
        } else {
            $query = $db->prepare(
                "UPDATE users AS target
                 JOIN users AS actor ON actor.id = ? AND actor.role = 'admin'
                 SET target.role = ?
                 WHERE target.id = ? AND target.id <> actor.id"
            );
            $query->execute([$userId, $role, $targetId]);

            $_SESSION['admin_users_notice'] = $query->rowCount() === 1
                ? 'Роль пользователя обновлена.'
                : 'Роль пользователя не изменилась.';

            header('Location: admin-users.php', true, 303);
            exit;
        }
    }

    $accounts = $db->query(
        'SELECT id, name, email, role, created_at, last_login
         FROM users
         ORDER BY created_at DESC, id DESC'
    )->fetchAll();
} catch (PDOException $exception) {
    error_log($exception->getMessage());
    http_response_code(500);
    $error = 'Не удалось загрузить пользователей или сохранить роль.';
}
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Пользователи — Тех.Среда</title>
  <link rel="stylesheet" href="fonts.css">
  <link rel="stylesheet" href="global.css">
  <link rel="stylesheet" href="styles.css">
</head>
<body>
  <main class="wrap section" style="max-width: 46rem;">
    <p><a class="text-link" href="admin.php">В админ-панель</a></p>
    <h1>Пользователи</h1>

    <?php if ($notice !== ''): ?>
      <p role="status"><?= escape($notice) ?></p>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
      <p role="alert"><?= escape($error) ?></p>
    <?php endif; ?>

    <?php foreach ($accounts as $account): ?>
      <?php $accountId = (int) $account['id']; ?>
      <article class="form-panel" style="margin-top: 1rem;">
        <h2><?= escape($account['name']) ?></h2>
        <p><?= escape($account['email']) ?></p>
        <p>Регистрация: <?= escape($account['created_at']) ?></p>
        <p>Последний вход: <?= escape($account['last_login'] ?? 'Пока не входил') ?></p>

        <?php if ($accountId === $userId): ?>
          <p>Твой аккаунт · Администратор</p>
        <?php else: ?>
          <form method="post" action="admin-users.php">
            <input type="hidden" name="csrf" value="<?= escape($_SESSION['csrf']) ?>">
            <input type="hidden" name="id" value="<?= $accountId ?>">

            <label for="role-<?= $accountId ?>">Роль</label>
            <select id="role-<?= $accountId ?>" name="role">
              <option value="user" <?= $account['role'] === 'user' ? 'selected' : '' ?>>
                Пользователь
              </option>
              <option value="admin" <?= $account['role'] === 'admin' ? 'selected' : '' ?>>
                Администратор
              </option>
            </select>

            <button type="submit" class="button primary">Сохранить роль</button>
          </form>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
  </main>
</body>
</html>