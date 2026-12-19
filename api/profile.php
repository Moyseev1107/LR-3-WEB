<?php

require_once dirname(__DIR__) . '/session-db.php';
require_once dirname(__DIR__) . '/user-actions.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

function respond(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$userId = (int) ($_SESSION['user']['id'] ?? 0);

if ($userId === 0) {
    respond(401, ['error' => 'Войди в аккаунт, чтобы открыть профиль.']);
}

$method = $_SERVER['REQUEST_METHOD'];

if (!in_array($method, ['GET', 'PUT'], true)) {
    header('Allow: GET, PUT');
    respond(405, ['error' => 'Доступны методы GET и PUT.']);
}

try {
    $db = require dirname(__DIR__) . '/db.php';
    $query = $db->prepare('SELECT id, name, email FROM users WHERE id = ?');
    $query->execute([$userId]);
    $profile = $query->fetch();

    if (!$profile) {
        respond(401, ['error' => 'Аккаунт не найден.']);
    }

    if ($method === 'GET') {
        respond(200, ['profile' => $profile]);
    }

    $data = json_decode(file_get_contents('php://input'), true);

    if (!is_array($data)) {
        respond(400, ['error' => 'Не удалось прочитать данные формы.']);
    }

    $csrf = $data['csrf'] ?? null;
    $sessionToken = $_SESSION['csrf'] ?? '';

    if ($sessionToken === '' || !is_string($csrf) || !hash_equals($sessionToken, $csrf)) {
        respond(403, ['error' => 'Обнови страницу и попробуй снова.']);
    }

    $name = is_string($data['name'] ?? null) ? trim($data['name']) : '';
    $email = is_string($data['email'] ?? null) ? strtolower(trim($data['email'])) : '';

    if (!preg_match('/\A.{2,100}\z/u', $name)) {
        respond(422, ['error' => 'Имя должно содержать от 2 до 100 символов.']);
    }

    if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        respond(422, ['error' => 'Введи корректный email.']);
    }

    $query = $db->prepare('UPDATE users SET name = ?, email = ? WHERE id = ?');
    $query->execute([$name, $email, $userId]);

    $_SESSION['user']['name'] = $name;
    $_SESSION['user']['email'] = $email;

    if ($query->rowCount() > 0) {
        logUserAction($userId, 'profile_updated', 'profile.php', $db);
    }

    respond(200, [
        'message' => 'Профиль сохранён.',
        'profile' => ['id' => $userId, 'name' => $name, 'email' => $email],
    ]);
} catch (PDOException $exception) {
    if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
        respond(409, ['error' => 'Этот email уже используется другим аккаунтом.']);
    }

    error_log($exception->getMessage());
    respond(500, ['error' => 'Не удалось загрузить или сохранить профиль.']);
}