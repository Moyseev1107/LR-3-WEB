<?php

header('Content-Type: application/json; charset=UTF-8');

function respond(int $status, string $message): void
{
    http_response_code($status);
    echo json_encode(['message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function formValue(string $key): string
{
    return is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respond(405, 'Открой форму на странице регистрации.');
}

$name = formValue('name');
$email = strtolower(formValue('email'));
$attendance = formValue('attendance');

if (!preg_match('/\A.{2,100}\z/u', $name)) {
    respond(422, 'Введи имя и фамилию длиной от 2 до 100 символов.');
}
if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    respond(422, 'Введи корректный email.');
}
if (!in_array($attendance, ['both', 'friday', 'saturday'], true)) {
    respond(422, 'Выбери дни участия.');
}

try {
    $db = require __DIR__ . '/db.php';
    $query = $db->prepare(
        'INSERT INTO event_registrations (name, email, attendance)
         VALUES (?, ?, ?)'
    );
    $query->execute([$name, $email, $attendance]);

    respond(201, 'Заявка на участие сохранена.');
} catch (PDOException $exception) {
    if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
        respond(409, 'Заявка с таким email уже существует.');
    }

    error_log($exception->getMessage());
    respond(500, 'Не удалось сохранить заявку. Попробуй ещё раз.');
}