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

function formValue(string $key): string
{
    return is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
}

$userId = (int) ($_SESSION['user']['id'] ?? 0);

if ($userId === 0) {
    respond(401, ['error' => 'Войди в аккаунт, чтобы открыть обратную связь.']);
}

$method = $_SERVER['REQUEST_METHOD'];

if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    respond(405, ['error' => 'Доступны методы GET и POST.']);
}

try {
    $db = require dirname(__DIR__) . '/db.php';

    $query = $db->prepare('SELECT role FROM users WHERE id = ?');
    $query->execute([$userId]);
    $role = $query->fetchColumn();

    if ($role === false) {
        respond(401, ['error' => 'Аккаунт не найден.']);
    }

    if ($method === 'POST') {
        $csrf = $_SESSION['csrf'] ?? '';

        if ($csrf === '' || !hash_equals($csrf, formValue('csrf'))) {
            respond(403, ['error' => 'Обнови страницу и попробуй снова.']);
        }

        $subject = formValue('subject');
        $message = formValue('message');
        $rating = formValue('rating');

        if (!preg_match('/\A.{3,200}\z/u', $subject)) {
            respond(422, ['error' => 'Тема должна содержать от 3 до 200 символов.']);
        }

        if (!preg_match('/\A.{10,2000}\z/us', $message)) {
            respond(422, ['error' => 'Сообщение должно содержать от 10 до 2000 символов.']);
        }

        if (!in_array($rating, ['', '1', '2', '3', '4', '5'], true)) {
            respond(422, ['error' => 'Выбери оценку от 1 до 5 или оставь её пустой.']);
        }

        $query = $db->prepare(
            'INSERT INTO feedback (user_id, subject, message, rating)
             VALUES (?, ?, ?, ?)'
        );
        $query->execute([
            $userId,
            $subject,
            $message,
            $rating === '' ? null : (int) $rating,
        ]);

        logUserAction($userId, 'feedback_sent', 'auth.php', $db);
        respond(201, ['message' => 'Сообщение отправлено.']);
    }

    $isAdmin = $role === 'admin';
    $sql = 'SELECT f.subject, f.message, f.rating, f.created_at, u.name AS author
            FROM feedback AS f
            JOIN users AS u ON u.id = f.user_id';

    if (!$isAdmin) {
        $sql .= ' WHERE f.user_id = ?';
    }

    $query = $db->prepare($sql . ' ORDER BY f.created_at DESC, f.id DESC');
    $query->execute($isAdmin ? [] : [$userId]);

    respond(200, ['isAdmin' => $isAdmin, 'entries' => $query->fetchAll()]);
} catch (PDOException $exception) {
    error_log($exception->getMessage());
    respond(500, ['error' => 'Не удалось обработать запрос.']);
}