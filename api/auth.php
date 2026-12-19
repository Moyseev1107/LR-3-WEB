<?php

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo json_encode(['error' => 'Для этого запроса используется POST.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$operation = $_GET['operation'] ?? '';

if (!is_string($operation) || !in_array($operation, ['register', 'login', 'logout'], true)) {
    http_response_code(404);
    echo json_encode(['error' => 'Действие не найдено.'], JSON_UNESCAPED_UNICODE);
    exit;
}

define('AUTH_API_RESPONSE', true);
$_POST['action'] = $operation;

require dirname(__DIR__) . '/auth.php';