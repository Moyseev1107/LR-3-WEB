<?php

header('Content-Type: text/plain; charset=UTF-8');

try {
    $db = require __DIR__ . '/db.php';
    $count = $db->query('SELECT COUNT(*) FROM users')->fetchColumn();

    echo "Подключение работает. Пользователей в базе: $count";
} catch (PDOException $error) {
    http_response_code(500);
    error_log($error->getMessage());

    echo 'Не удалось прочитать таблицу users. Проверь настройки в db.php и запуск MySQL в XAMPP.';
}