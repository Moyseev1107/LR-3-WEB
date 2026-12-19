<?php

require_once __DIR__ . '/session-db.php';

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$query = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$results = [];
$error = '';

if ($query !== '') {
    if (!preg_match('/\A.{1,100}\z/u', $query)) {
        $error = 'Введи поисковый запрос длиной до 100 символов.';
    } else {
        try {
            $db = require __DIR__ . '/db.php';
            $statement = $db->prepare(
              'SELECT p.name, p.alias, p.short_description, c.name AS category
              FROM products AS p
              JOIN categories AS c ON c.id = p.category_id
              WHERE p.available = 1
              AND (LOCATE(?, p.name) > 0 OR LOCATE(?, p.description) > 0)
              ORDER BY p.name'
            );
            $statement->execute([$query, $query]);
            $results = $statement->fetchAll();
            if (isset($_SESSION['user']['id'])) {
              $recentSearches = $_SESSION['recent_searches'] ?? [];
              array_unshift($recentSearches, $query);

              $_SESSION['recent_searches'] = array_slice(
              array_unique($recentSearches),
              0,
              5
              );
            }
        } catch (PDOException $exception) {
            error_log($exception->getMessage());
            $error = 'Поиск сейчас недоступен. Попробуй ещё раз.';
        }
    }
}
if (defined('SEARCH_JSON_RESPONSE')) {
    header('Content-Type: application/json; charset=UTF-8');

    if ($error !== '') {
        http_response_code(422);
    }

    echo json_encode(
        ['results' => $results, 'error' => $error],
        JSON_UNESCAPED_UNICODE
    );
    exit;
}
if (defined('SEARCH_JSON_RESPONSE')) {
    header('Content-Type: application/json; charset=UTF-8');

    if ($error !== '') {
        http_response_code(422);
    }

    echo json_encode(
        ['results' => $results, 'error' => $error],
        JSON_UNESCAPED_UNICODE
    );
    exit;
}
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Поиск по программе — Тех.Среда</title>
  <link rel="stylesheet" href="fonts.css">
  <link rel="stylesheet" href="global.css">
  <link rel="stylesheet" href="styles.css">
</head>
<body>
  <main class="wrap section" style="max-width: 46rem;">
    <p><a class="text-link" href="program.html">Вернуться к программе</a></p>

    <section class="form-panel" style="margin-top: 1rem;">
      <h1>Поиск по программе</h1>

      <form method="get" action="search.php">
        <label for="q">Название или описание доклада</label>
        <input id="q" name="q" type="search" maxlength="100"
               value="<?= escape($query) ?>" required>
        <button class="button primary" type="submit">Найти</button>
      </form>

      <div style="margin-top: 1.5rem;">
        <?php if ($error !== ''): ?>
          <p role="alert"><?= escape($error) ?></p>
        <?php elseif ($query !== '' && !$results): ?>
          <p>По запросу «<?= escape($query) ?>» ничего не найдено.</p>
        <?php elseif ($results): ?>
          <h2>Найдено: <?= count($results) ?></h2>
          <ul>
            <?php foreach ($results as $item): ?>
              <li style="margin-bottom: 1rem;">
                <h3>
                  <a class="text-link" href="item.php?alias=<?= rawurlencode($item['alias']) ?>">
                    <?= escape($item['name']) ?>
                  </a>
                </h3>
                <p><?= escape($item['category']) ?></p>
                <p><?= escape($item['short_description']) ?></p>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </section>
  </main>
</body>
</html>