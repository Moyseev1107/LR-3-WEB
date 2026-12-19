<?php

require_once dirname(__DIR__) . '/session-db.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

function respond(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    respond(405, ['error' => 'Для журнала используется GET.']);
}

$userId = $_SESSION['user']['id'] ?? null;

if (!$userId) {
    respond(401, ['error' => 'Войди в аккаунт, чтобы открыть журнал.']);
}

try {
    $db = require dirname(__DIR__) . '/db.php';
    $query = $db->prepare(
        'SELECT action, created_at
         FROM user_actions
         WHERE user_id = ?
         ORDER BY created_at DESC, id DESC
         LIMIT 10'
    );
    $query->execute([$userId]);

    respond(200, ['actions' => $query->fetchAll()]);
} catch (PDOException $exception) {
    error_log($exception->getMessage());
    respond(500, ['error' => 'Не удалось загрузить журнал.']);
}