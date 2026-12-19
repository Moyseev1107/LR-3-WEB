<?php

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

$statuses = [
    'new' => 'Новое',
    'in_progress' => 'В работе',
    'resolved' => 'Обработано',
];

$error = '';
$entries = [];
$notice = '';

try {
    $db = require __DIR__ . '/db.php';

    // Проверяем актуальную роль в базе при каждом открытии страницы.
    $statement = $db->prepare('SELECT role FROM users WHERE id = ?');
    $statement->execute([$userId]);

    if ($statement->fetchColumn() !== 'admin') {
        http_response_code(403);
        header('Content-Type: text/plain; charset=UTF-8');
        exit('Эта страница доступна только администратору.');
    }

    $notice = $_SESSION['admin_notice'] ?? '';
    unset($_SESSION['admin_notice']);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $csrf = $_POST['csrf'] ?? '';
        $status = $_POST['status'] ?? '';
        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        if (!is_string($csrf) || !hash_equals($_SESSION['csrf'], $csrf)) {
            http_response_code(403);
            $error = 'Обнови страницу и попробуй снова.';
        } elseif (!$id || !is_string($status) || !isset($statuses[$status])) {
            $error = 'Проверь данные формы.';
        } else {
            $hidden = ($_POST['is_hidden'] ?? '') === '1' ? 1 : 0;
            $statement = $db->prepare(
                'UPDATE feedback SET status = ?, is_hidden = ? WHERE id = ?'
            );
            $statement->execute([$status, $hidden, $id]);

            $_SESSION['admin_notice'] = 'Изменения сохранены.';
            header('Location: admin.php', true, 303);
            exit;
        }
    }

    $entries = $db->query(
        'SELECT f.id, f.subject, f.message, f.rating, f.status, f.is_hidden,
                u.name AS author, p.name AS event_name
         FROM feedback AS f
         JOIN users AS u ON u.id = f.user_id
         LEFT JOIN products AS p ON p.id = f.product_id
         ORDER BY f.created_at DESC, f.id DESC'
    )->fetchAll();
} catch (PDOException $exception) {
    error_log($exception->getMessage());
    http_response_code(500);
    $error = 'Не удалось загрузить или сохранить данные.';
}
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Модерация отзывов — Тех.Среда</title>
  <link rel="stylesheet" href="fonts.css">
  <link rel="stylesheet" href="global.css">
  <link rel="stylesheet" href="styles.css">
</head>
<body>
  <main class="wrap section" style="max-width: 46rem;">
    <p><a class="text-link" href="auth.php">В личный кабинет</a></p>
    <h1>Модерация отзывов и обращений</h1>
    <p><a class="text-link" href="admin-catalog.php">Управление программой</a></p>
    <p><a class="text-link" href="admin-users.php">Управление пользователями</a></p>

    <?php if ($notice !== ''): ?>
      <p role="status"><?= escape($notice) ?></p>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
      <p role="alert"><?= escape($error) ?></p>
    <?php elseif (!$entries): ?>
      <p>Сообщений пока нет.</p>
    <?php endif; ?>

    <?php foreach ($entries as $entry): ?>
      <article class="form-panel" style="margin-top: 1rem;">
        <h2><?= escape($entry['subject']) ?></h2>
        <p>Автор: <?= escape($entry['author']) ?></p>
        <p><?= nl2br(escape($entry['message'])) ?></p>

        <?php if ($entry['rating'] !== null): ?>
          <p>Оценка: <?= (int) $entry['rating'] ?> из 5</p>
        <?php endif; ?>

        <form method="post" action="admin.php">
          <input type="hidden" name="csrf" value="<?= escape($_SESSION['csrf']) ?>">
          <input type="hidden" name="id" value="<?= (int) $entry['id'] ?>">

          <label for="status-<?= (int) $entry['id'] ?>">Статус</label>
          <select id="status-<?= (int) $entry['id'] ?>" name="status">
            <?php foreach ($statuses as $value => $label): ?>
              <option value="<?= escape($value) ?>"
                <?= $entry['status'] === $value ? 'selected' : '' ?>>
                <?= escape($label) ?>
              </option>
            <?php endforeach; ?>
          </select>

          <?php if ($entry['event_name'] !== null): ?>
            <label>
              <input type="checkbox" name="is_hidden" value="1"
                     style="min-height: 0; margin: 0;"
                     <?= (int) $entry['is_hidden'] === 1 ? 'checked' : '' ?>>
              Скрыть отзыв с карточки
            </label>
          <?php endif; ?>

          <button class="button primary" type="submit">Сохранить</button>
        </form>
      </article>
    <?php endforeach; ?>
  </main>
</body>
</html>