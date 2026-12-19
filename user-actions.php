<?php

function logUserAction(
    int $userId,
    string $action,
    string $page,
    ?PDO $db = null
): void {
    try {
        $db ??= require __DIR__ . '/db.php';

        $statement = $db->prepare(
            'INSERT INTO user_actions (user_id, action, page) VALUES (?, ?, ?)'
        );
        $statement->execute([$userId, $action, $page]);
    } catch (PDOException $exception) {
        error_log('Ошибка журнала действий: ' . $exception->getMessage());
    }
}