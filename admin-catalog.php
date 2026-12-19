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

function postValue(string $key): string
{
    return is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
}

$sortOptions = [
    'newest' => ['Сначала новые', 'p.id DESC'],
    'name' => ['По названию', 'p.name ASC, p.id ASC'],
    'category' => ['По категории', 'c.name ASC, p.name ASC, p.id ASC'],
];

$sort = is_string($_GET['sort'] ?? null) ? $_GET['sort'] : 'newest';
$sort = isset($sortOptions[$sort]) ? $sort : 'newest';

$error = '';
$notice = '';
$products = [];
$categories = [];
$form = [
    'id' => 0,
    'category_id' => 0,
    'name' => '',
    'alias' => '',
    'short_description' => '',
    'description' => '',
    'available' => 1,
];

try {
    $db = require __DIR__ . '/db.php';

    $query = $db->prepare('SELECT role FROM users WHERE id = ?');
    $query->execute([$userId]);

    if ($query->fetchColumn() !== 'admin') {
        http_response_code(403);
        header('Content-Type: text/plain; charset=UTF-8');
        exit('Эта страница доступна только администратору.');
    }

    $notice = $_SESSION['catalog_notice'] ?? '';
    unset($_SESSION['catalog_notice']);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = postValue('action');
        $id = (int) filter_var(postValue('id'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        if (!hash_equals($_SESSION['csrf'], postValue('csrf'))) {
            http_response_code(403);
            $error = 'Обнови страницу и попробуй снова.';
        } elseif ($action === 'delete' && $id > 0) {
            $query = $db->prepare(
                'DELETE FROM products
                 WHERE id = ?
                   AND NOT EXISTS (
                       SELECT 1 FROM feedback WHERE product_id = ?
                   )'
            );
            $query->execute([$id, $id]);

            if ($query->rowCount() === 1) {
                $_SESSION['catalog_notice'] = 'Позиция удалена.';
            } else {
                $error = 'Позиция уже удалена или у неё есть отзывы. Чтобы убрать её из поиска, сними галочку «Доступна».';
            }
        } elseif ($action === 'save') {
            $form = [
                'id' => $id,
                'category_id' => (int) postValue('category_id'),
                'name' => postValue('name'),
                'alias' => postValue('alias'),
                'short_description' => postValue('short_description'),
                'description' => postValue('description'),
                'available' => postValue('available') === '1' ? 1 : 0,
            ];

            if ($form['category_id'] < 1
                || !preg_match('/\A.{1,200}\z/u', $form['name'])
                || !preg_match('/\A[a-z0-9-]{1,200}\z/', $form['alias'])
                || !preg_match('/\A.{1,500}\z/us', $form['short_description'])
                || !preg_match('/\A.{1,5000}\z/us', $form['description'])) {
                $error = 'Проверь поля формы. В адресе используй строчные латинские буквы, цифры и дефисы.';
            } else {
                $values = [
                    $form['category_id'], $form['name'], $form['alias'],
                    $form['short_description'], $form['description'], $form['available'],
                ];

                if ($id > 0) {
                    $sql = 'UPDATE products
                            SET category_id = ?, name = ?, alias = ?,
                                short_description = ?, description = ?, available = ?
                            WHERE id = ?';
                    $values[] = $id;
                } else {
                    $sql = 'INSERT INTO products
                                (category_id, name, alias, short_description, description, available)
                            VALUES (?, ?, ?, ?, ?, ?)';
                }

                try {
                    $db->prepare($sql)->execute($values);
                    $_SESSION['catalog_notice'] = 'Позиция сохранена.';
                } catch (PDOException $exception) {
                    $code = (int) ($exception->errorInfo[1] ?? 0);

                    if ($code === 1062) {
                        $error = 'Этот адрес уже занят другой позицией.';
                    } elseif ($code === 1452) {
                        $error = 'Выбранная категория отсутствует.';
                    } else {
                        throw $exception;
                    }
                }
            }
        }

        if (isset($_SESSION['catalog_notice'])) {
            header('Location: admin-catalog.php?sort=' . $sort, true, 303);
            exit;
        }
    } else {
        $editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);

        if ($editId) {
            $query = $db->prepare(
                'SELECT id, category_id, name, alias, short_description,
                        description, available
                 FROM products WHERE id = ?'
            );
            $query->execute([$editId]);
            $saved = $query->fetch();

            if ($saved) {
                $form = $saved;
            } else {
                $error = 'Позиция не найдена.';
            }
        }
    }

    $categories = $db->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();

    $products = $db->query(
        'SELECT p.id, p.name, p.available, c.name AS category
         FROM products AS p
         JOIN categories AS c ON c.id = p.category_id
         ORDER BY ' . $sortOptions[$sort][1]
    )->fetchAll();
} catch (PDOException $exception) {
    error_log($exception->getMessage());
    http_response_code(500);
    $error = 'Не удалось загрузить или сохранить каталог.';
}

$pageUrl = 'admin-catalog.php?sort=' . $sort;
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Управление программой — Тех.Среда</title>
  <link rel="stylesheet" href="fonts.css">
  <link rel="stylesheet" href="global.css">
  <link rel="stylesheet" href="styles.css">
</head>
<body>
  <main class="wrap section" style="max-width: 46rem;">
    <p><a class="text-link" href="admin.php">К модерации отзывов</a></p>
    <h1>Управление программой</h1>

    <?php if ($notice !== ''): ?>
      <p role="status"><?= escape($notice) ?></p>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
      <p role="alert"><?= escape($error) ?></p>
    <?php endif; ?>

    <section class="form-panel" style="margin-top: 1rem;">
      <h2><?= $form['id'] ? 'Редактировать позицию' : 'Добавить позицию' ?></h2>

      <form method="post" action="<?= escape($pageUrl) ?>">
        <input type="hidden" name="csrf" value="<?= escape($_SESSION['csrf']) ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">

        <label for="name">Название</label>
        <input id="name" name="name" maxlength="200" required
               value="<?= escape($form['name']) ?>">

        <label for="alias">Адрес карточки, например test-workshop</label>
        <input id="alias" name="alias" pattern="[a-z0-9\-]+" maxlength="200" required
               value="<?= escape($form['alias']) ?>">

        <label for="category">Категория</label>
        <select id="category" name="category_id" required>
          <option value="">Выбери категорию</option>
          <?php foreach ($categories as $category): ?>
            <option value="<?= (int) $category['id'] ?>"
              <?= (int) $category['id'] === (int) $form['category_id'] ? 'selected' : '' ?>>
              <?= escape($category['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>

        <label for="summary">Краткое описание</label>
        <input id="summary" name="short_description" maxlength="500" required
               value="<?= escape($form['short_description']) ?>">

        <label for="description">Полное описание</label>
        <textarea id="description" name="description" rows="4" maxlength="5000"
                  required><?= escape($form['description']) ?></textarea>

        <label>
          <input type="checkbox" name="available" value="1"
                 style="min-height: 0; margin: 0;"
                 <?= (int) $form['available'] === 1 ? 'checked' : '' ?>>
          Доступна в каталоге
        </label>

        <button class="button primary" type="submit">Сохранить</button>
        <?php if ($form['id']): ?>
          <a class="text-link" href="<?= escape($pageUrl) ?>">Отменить редактирование</a>
        <?php endif; ?>
      </form>
    </section>

    <section class="form-panel" style="margin-top: 1rem;">
      <h2>Позиции программы</h2>

      <form method="get" action="admin-catalog.php">
        <label for="sort">Сортировка</label>
        <select id="sort" name="sort">
          <?php foreach ($sortOptions as $key => [$label]): ?>
            <option value="<?= escape($key) ?>" <?= $sort === $key ? 'selected' : '' ?>>
              <?= escape($label) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <button class="button secondary" type="submit">Применить</button>
      </form>

      <?php foreach ($products as $product): ?>
        <article style="margin-top: 1.5rem;">
          <h3><?= escape($product['name']) ?></h3>
          <p>
            <?= escape($product['category']) ?>
            · <?= (int) $product['available'] === 1 ? 'Доступна' : 'Скрыта' ?>
          </p>
          <a class="text-link"
             href="<?= escape($pageUrl) ?>&amp;edit=<?= (int) $product['id'] ?>">
            Редактировать
          </a>
          <form method="post" action="<?= escape($pageUrl) ?>"
                onsubmit="return confirm('Удалить эту позицию?')">
            <input type="hidden" name="csrf" value="<?= escape($_SESSION['csrf']) ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= (int) $product['id'] ?>">
            <button type="submit" class="button secondary">Удалить</button>
          </form>
        </article>
      <?php endforeach; ?>
    </section>
  </main>
</body>
</html>