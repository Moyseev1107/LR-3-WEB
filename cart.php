<?php

require_once __DIR__ . '/session-db.php';
require_once __DIR__ . '/user-actions.php';

$userId = (int) ($_SESSION['user']['id'] ?? 0);

if ($userId === 0) {
    header('Location: auth.php');
    exit;
}

$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$_SESSION['checkout_token'] ??= bin2hex(random_bytes(32));

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function backToCart(string $message, bool $isError = false): void
{
    $_SESSION['cart_notice'] = ['message' => $message, 'error' => $isError];
    header('Location: cart.php', true, 303);
    exit;
}

$notice = $_SESSION['cart_notice'] ?? null;
unset($_SESSION['cart_notice']);

$items = [];
$error = '';

try {
    $db = require __DIR__ . '/db.php';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $csrf = $_POST['csrf'] ?? '';
        if (!is_string($csrf) || !hash_equals($_SESSION['csrf'], $csrf)) {
            backToCart('Форма устарела. Обнови страницу и попробуй снова.', true);
        }

        $productId = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        $action = $_POST['action'] ?? '';

if ($action !== 'checkout' && !$productId) {
    backToCart('Практикум не найден.', true);
}

        $db->beginTransaction();


        $query = $db->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
        $query->execute([$userId]);

        if (!$query->fetchColumn()) {
            $db->rollBack();
            backToCart('Аккаунт не найден.', true);
        }
        $query->closeCursor();
        if ($action === 'checkout') {
    $token = $_POST['checkout_token'] ?? '';

    if (!is_string($token) || !hash_equals($_SESSION['checkout_token'], $token)) {
        $db->rollBack();
        backToCart('Подтверждение устарело. Проверь корзину и попробуй снова.', true);
    }

    $query = $db->prepare(
        'SELECT c.product_id, c.quantity, p.name
         FROM cart_items AS c
         JOIN products AS p ON p.id = c.product_id
         WHERE c.user_id = ?
         ORDER BY c.product_id'
    );
    $query->execute([$userId]);
    $cart = $query->fetchAll();

    if (!$cart) {
        $db->rollBack();
        backToCart('Корзина пуста.', true);
    }

    $query = $db->prepare('INSERT INTO bookings (user_id) VALUES (?)');
    $query->execute([$userId]);
    $bookingId = (int) $db->lastInsertId();

    $reserve = $db->prepare(
        'UPDATE products
         SET seats_left = seats_left - ?
         WHERE id = ? AND available = 1 AND seats_left >= ?'
    );

    $saveItem = $db->prepare(
        'INSERT INTO booking_items (booking_id, product_id, product_name, quantity)
         VALUES (?, ?, ?, ?)'
    );

    foreach ($cart as $item) {
        $quantity = (int) $item['quantity'];
        $reserve->execute([$quantity, $item['product_id'], $quantity]);

        if ($reserve->rowCount() !== 1) {
            $db->rollBack();
            backToCart('Изменилось наличие мест на практикум «' . $item['name'] . '». Проверь корзину.', true);
        }

        $saveItem->execute([$bookingId, $item['product_id'], $item['name'], $quantity]);
    }

    $query = $db->prepare('DELETE FROM cart_items WHERE user_id = ?');
    $query->execute([$userId]);

    $db->commit();
    logUserAction($userId, 'booking_confirmed', 'cart.php', $db);
    unset($_SESSION['checkout_token']);

    backToCart("Бронирование №$bookingId подтверждено.");
}

        if ($action === 'remove') {
            $query = $db->prepare(
                'DELETE FROM cart_items WHERE user_id = ? AND product_id = ?'
            );
            $query->execute([$userId, $productId]);
            $db->commit();
            backToCart('Позиция удалена из корзины.');
        }

        $quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 65535],
        ]);

        if (!in_array($action, ['add', 'update'], true) || !$quantity) {
            $db->rollBack();
            backToCart('Введи целое положительное количество мест.', true);
        }

        $query = $db->prepare(
            'SELECT name, available, seats_left FROM products WHERE id = ? FOR UPDATE'
        );
        $query->execute([$productId]);
        $product = $query->fetch();

        if (!$product || (int) $product['available'] !== 1 || $product['seats_left'] === null) {
            $db->rollBack();
            backToCart('Этот практикум недоступен для бронирования.', true);
        }

        $query = $db->prepare(
            'SELECT quantity FROM cart_items WHERE user_id = ? AND product_id = ?'
        );
        $query->execute([$userId, $productId]);
        $currentQuantity = $query->fetchColumn();

if ($action === 'update' && $currentQuantity === false) {
    $db->rollBack();
    backToCart('Этой позиции уже нет в корзине.', true);
}

$totalQuantity = $action === 'add'
    ? (int) $currentQuantity + $quantity
    : $quantity;
        $seatsLeft = (int) $product['seats_left'];

        if ($totalQuantity > $seatsLeft) {
            $db->rollBack();
            backToCart(
                "Свободных мест: $seatsLeft. После добавления в корзине было бы $totalQuantity.",
                true
            );
        }

        $query = $db->prepare(
            'INSERT INTO cart_items (user_id, product_id, quantity)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE quantity = VALUES(quantity)'
        );
        $query->execute([$userId, $productId, $totalQuantity]);

        $db->commit();
        backToCart($action === 'update'
    ? 'Количество обновлено.'
    : 'Места добавлены в корзину.');
    }

    $query = $db->prepare(
        'SELECT p.id, p.name, p.alias, p.seats_left, c.quantity
         FROM cart_items AS c
         JOIN products AS p ON p.id = c.product_id
         WHERE c.user_id = ?
         ORDER BY p.name'
    );
    $query->execute([$userId]);
    $items = $query->fetchAll();
} catch (PDOException $exception) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    error_log($exception->getMessage());
    http_response_code(500);
    $error = 'Не удалось обработать корзину.';
}
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Корзина — Тех.Среда</title>
  <link rel="stylesheet" href="fonts.css">
  <link rel="stylesheet" href="global.css">
  <link rel="stylesheet" href="styles.css">
</head>
<body>
  <main class="wrap section" style="max-width: 46rem;">
    <p>
      <a class="text-link" href="program.html">Вернуться к программе</a>
      · <a class="text-link" href="auth.php">Личный кабинет</a>
    </p>

    <section class="form-panel" style="margin-top: 1rem;">
      <h1>Корзина</h1>
      <p>Выбранные места. Остаток изменится после подтверждения бронирования.</p>

      <?php if ($notice !== null): ?>
        <p role="<?= $notice['error'] ? 'alert' : 'status' ?>">
          <?= escape($notice['message']) ?>
        </p>
      <?php endif; ?>

      <?php if ($error !== ''): ?>
        <p role="alert"><?= escape($error) ?></p>
      <?php elseif (!$items): ?>
        <p>В корзине пока нет практикумов.</p>
      <?php else: ?>
        <ul>
          <?php foreach ($items as $item): ?>
            <li style="margin-top: 1rem;">
              <h2>
                <a class="text-link" href="item.php?alias=<?= rawurlencode($item['alias']) ?>">
                  <?= escape($item['name']) ?>
                </a>
              </h2>
              <p>Мест в корзине: <?= (int) $item['quantity'] ?></p>
              <p>Свободных мест: <?= (int) $item['seats_left'] ?></p>
              <form method="post" action="cart.php">
  <input type="hidden" name="csrf" value="<?= escape($_SESSION['csrf']) ?>">
  <input type="hidden" name="action" value="update">
  <input type="hidden" name="product_id" value="<?= (int) $item['id'] ?>">

  <label for="quantity-<?= (int) $item['id'] ?>">Количество мест</label>
  <input id="quantity-<?= (int) $item['id'] ?>" name="quantity"
         type="number" min="1" step="1"
         value="<?= (int) $item['quantity'] ?>" required>

  <button class="button secondary" type="submit">Обновить количество</button>
</form>
              <form method="post" action="cart.php">
                <input type="hidden" name="csrf" value="<?= escape($_SESSION['csrf']) ?>">
                <input type="hidden" name="action" value="remove">
                <input type="hidden" name="product_id" value="<?= (int) $item['id'] ?>">
                <button class="button secondary" type="submit">Убрать из корзины</button>
              </form>
            </li>
          <?php endforeach; ?>
        </ul>
        <form method="post" action="cart.php" style="margin-top: 1rem;">
  <input type="hidden" name="csrf" value="<?= escape($_SESSION['csrf']) ?>">
  <input type="hidden" name="checkout_token"
         value="<?= escape($_SESSION['checkout_token']) ?>">
  <input type="hidden" name="action" value="checkout">

  <button class="button primary" type="submit">
    Подтвердить бронирование
  </button>
</form>
      <?php endif; ?>
    </section>
  </main>
</body>
</html>