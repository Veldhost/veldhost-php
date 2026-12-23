<?php

// Router for CurlTransportTest: echoes the request.

if ($_SERVER['REQUEST_URI'] === '/missing') {
    http_response_code(404);
    header('X-Request-Id: req-9');
    exit('gone');
}
header('Content-Type: application/json');
echo json_encode([
    'method' => $_SERVER['REQUEST_METHOD'],
    'uri' => $_SERVER['REQUEST_URI'],
    'authorization' => $_SERVER['HTTP_AUTHORIZATION'] ?? null,
    'key' => $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? null,
    'body' => file_get_contents('php://input'),
]);
