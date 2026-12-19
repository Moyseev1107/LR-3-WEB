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
    return is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
}

$alias = is_string($_GET['alias'] ?? null) ? $_GET['alias'] : '';
$user = $_SESSION['user'] ?? null;
$itemUrl = 'item.php?alias=' . rawurlencode($alias);
$item = null;
$reviews = null;
$error = '';
$message = '';
$rating = '';
$notice = ($_SESSION['review_saved_for'] ?? null) === $alias;

if ($notice) {
    unset($_SESSION['review_saved_for']);
}

try {
    if (preg_match('/\A[a-z0-9-]{1,200}\z/', $alias)) {
        $db = require __DIR__ . '/db.php';
        $query = $db->prepare(
    'SELECT p.id, p.name, p.description, p.seats_left, c.name AS category
     FROM products AS p
     JOIN categories AS c ON c.id = p.category_id
     WHERE p.alias = ? AND p.available = 1'
);
        $query->execute([$alias]);
        $item = $query->fetch();
    }

    if (!$item) {
        http_response_code(404);
        $error = 'Доклад или практикум не найден.';
    } else {
        if ($user && $_SERVER['REQUEST_METHOD'] === 'GET') {
          $recentItems = $_SESSION['recent_items'] ?? [];

          $_SESSION['recent_items'] = array_slice(
          [$alias => $item['name']] + $recentItems,
          0,
          5,
          true
          );
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $message = postValue('message');
            $rating = postValue('rating');

            if (!$user) {
                http_response_code(403);
                $error = 'Войди в аккаунт, чтобы оставить отзыв.';
            } elseif (!hash_equals($_SESSION['csrf'], postValue('csrf'))) {
                http_response_code(403);
                $error = 'Обнови страницу и попробуй снова.';
            } elseif (!in_array($rating, ['1', '2', '3', '4', '5'], true)) {
                $error = 'Выбери оценку от 1 до 5.';
            } elseif (!preg_match('/\A.{10,2000}\z/us', $message)) {
                $error = 'Отзыв должен содержать от 10 до 2000 символов.';
            } else {
                $query = $db->prepare(
                    'INSERT INTO feedback (user_id, product_id, subject, message, rating)
                     VALUES (?, ?, ?, ?, ?)'
                );
                $query->execute([
                    $user['id'],
                    $item['id'],
                    $item['name'],
                    $message,
                    (int) $rating,
                ]);
                logUserAction((int) $user['id'], 'review_published', $itemUrl, $db);
                $_SESSION['review_saved_for'] = $alias;
                header('Location: ' . $itemUrl . '#reviews', true, 303);
                exit;
            }
        }

        $query = $db->prepare(
            'SELECT u.name AS author, f.message, f.rating, f.created_at
             FROM feedback AS f
             JOIN users AS u ON u.id = f.user_id
             WHERE f.product_id = ? AND f.rating IS NOT NULL
             AND f.is_hidden = 0
             ORDER BY f.created_at DESC, f.id DESC'
        );
        $query->execute([$item['id']]);
        $reviews = $query->fetchAll();
    }
} catch (PDOException $exception) {
    error_log($exception->getMessage());
    http_response_code(500);
    $error = 'Не удалось обработать запрос. Попробуй ещё раз.';
}
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= escape($item['name'] ?? 'Позиция программы') ?> — Тех.Среда</title>
  <link rel="stylesheet" href="fonts.css">
  <link rel="stylesheet" href="global.css">
  <link rel="stylesheet" href="styles.css">
</head>
<body>
  <main class="wrap section" style="max-width: 46rem;">
    <p><a class="text-link" href="program.html">Вернуться к программе</a></p>

    <section class="form-panel" style="margin-top: 1rem;">
      <h1><?= escape($item['name'] ?? 'Позиция программы') ?></h1>

      <?php if (!$item): ?>
        <p role="alert"><?= escape($error) ?></p>
      <?php else: ?>
        <p><?= escape($item['category']) ?></p>
        <p><?= escape($item['description']) ?></p>
        <?php if ($item['seats_left'] !== null): ?>
  <section class="form-panel" style="margin-top: 1rem;" aria-labelledby="seat-title">
    <h2 id="seat-title">Места на практикум</h2>
    <p>Свободных мест: <?= (int) $item['seats_left'] ?></p>
    <p><a class="text-link" href="cart.php">Открыть корзину</a></p>

    <?php if ((int) $item['seats_left'] === 0): ?>
      <p>Все места забронированы.</p>
    <?php elseif ($user): ?>
      <form method="post" action="cart.php">
        <input type="hidden" name="csrf" value="<?= escape($_SESSION['csrf']) ?>">
        <input type="hidden" name="action" value="add">
        <input type="hidden" name="product_id" value="<?= (int) $item['id'] ?>">

        <label for="seat-quantity">Количество мест</label>
        <input id="seat-quantity" name="quantity" type="number"
               min="1" step="1" value="1" required>

        <button class="button primary" type="submit">Добавить в корзину</button>
      </form>
    <?php else: ?>
      <p><a class="text-link" href="auth.php">Войди, чтобы выбрать места</a></p>
    <?php endif; ?>
  </section>
<?php endif; ?>
        <section id="reviews" style="margin-top: 1.5rem;">
          <h2>Отзывы</h2>

          <?php if ($notice): ?>
            <p role="status">Отзыв опубликован.</p>
          <?php endif; ?>

          <?php if ($error !== ''): ?>
            <p role="alert"><?= escape($error) ?></p>
          <?php endif; ?>

          <?php if ($reviews === null): ?>
            <p>Не удалось загрузить отзывы.</p>
          <?php elseif (!$reviews): ?>
            <p>Отзывов пока нет.</p>
          <?php else: ?>
            <ul>
              <?php foreach ($reviews as $review): ?>
                <li style="margin-bottom: 1rem;">
                  <strong><?= escape($review['author']) ?></strong>
                  <span> · <?= (int) $review['rating'] ?> из 5</span>
                  <p><?= nl2br(escape($review['message'])) ?></p>
                  <small><?= escape($review['created_at']) ?></small>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>

          <?php if ($user): ?>
            <form method="post" action="<?= escape($itemUrl) ?>#reviews">
              <input type="hidden" name="csrf" value="<?= escape($_SESSION['csrf']) ?>">

              <label for="rating">Оценка</label>
              <select id="rating" name="rating" required>
                <option value="">Выбери оценку</option>
                <?php for ($value = 1; $value <= 5; $value++): ?>
                  <option value="<?= $value ?>"
                    <?= $rating === (string) $value ? 'selected' : '' ?>>
                    <?= $value ?>
                  </option>
                <?php endfor; ?>
              </select>

              <label for="message">Текст отзыва</label>
              <textarea id="message" name="message" rows="5"
                        minlength="10" maxlength="2000"
                        required><?= escape($message) ?></textarea>

              <p>Отзыв и имя автора будут видны на этой странице.</p>
              <button class="button primary" type="submit">Опубликовать отзыв</button>
            </form>
          <?php else: ?>
            <p><a class="text-link" href="auth.php">Войди, чтобы оставить отзыв</a></p>
          <?php endif; ?>
        </section>
      <?php endif; ?>
    </section>
  </main>
</body>
</html>