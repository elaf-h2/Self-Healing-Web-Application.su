<?php
// Simulated fault endpoint for testing
$mode = $_GET['mode'] ?? 'healthy';

switch ($mode) {
    case '503':
        http_response_code(503);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Service Unavailable']);
        break;

    case 'timeout':
        sleep(3);
        http_response_code(200);
        header('Content-Type: application/json');
        echo json_encode(['status' => 'ok', 'delayed' => true]);
        break;

    case 'invalid_json':
        http_response_code(200);
        header('Content-Type: application/json');
        echo '{invalid_json_response';
        break;

    case '429':
        http_response_code(429);
        header('Retry-After: 1');
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Too Many Requests']);
        break;

    default:
        http_response_code(200);
        header('Content-Type: application/json');
        echo json_encode(['status' => 'ok', 'data' => ['sample' => 'healthy']]);
        break;
}