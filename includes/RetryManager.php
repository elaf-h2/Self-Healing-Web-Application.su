<?php

require_once 'HttpClient.php';



function getCircuitStateFile(): string {
    return DIR . '/../storage/circuit_breaker.json';
}

function loadCircuitState(string $key): array {
    $file = getCircuitStateFile();
    if (!file_exists($file)) {
        return ['status' => 'closed', 'failures' => 0, 'open_until' => 0];
    }
    $all = json_decode((string)file_get_contents($file), true) ?: [];
    return $all[$key] ?? ['status' => 'closed', 'failures' => 0, 'open_until' => 0];
}

function saveCircuitState(string $key, array $state): void {
    $file = getCircuitStateFile();
    $dir = dirname($file);
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $all = file_exists($file)
        ? (json_decode((string)file_get_contents($file), true) ?: [])
        : [];
    $all[$key] = $state;
    file_put_contents($file, json_encode($all, JSON_PRETTY_PRINT), LOCK_EX);
}

function resetCircuitState(string $key): void {
    saveCircuitState($key, ['status' => 'closed', 'failures' => 0, 'open_until' => 0]);
}

function executeWithRetry(
    $url,
    $method = 'GET',
    $maxRetries = 3,
    $failureThreshold = 5,
    $openTimeoutSec = 30
) {
    $attempt = 0;
    $backoff = 1; // Initial delay in seconds
    $isIdempotent = strtoupper($method) === 'GET'; // Only retry GET requests
    $serviceKey = parse_url($url, PHP_URL_HOST) ?: $url;
    $result = ['http_status' => 0, 'curl_error' => 'No attempt executed'];

    // 1. Check Circuit Breaker state before sending request
    $state = loadCircuitState($serviceKey);
    if ($state['status'] === 'open') {
        if (time() < $state['open_until']) {
            return [
                'http_status' => 503,
                'curl_error' => 'Circuit breaker is OPEN; request blocked.',
                'circuit' => 'open',
                'attempts' => 0
            ];
        }
        // Cooldown finished -> try one probe request (Half-Open)
        $state['status'] = 'half_open';
        saveCircuitState($serviceKey, $state);
    }

    while ($attempt < $maxRetries) {
        $attempt++;

        // Send request
        $result = sendApiRequest($url);
        $result['attempts'] = $attempt;

        $httpStatus = $result['http_status'] ?? 0;
        $hasCurlError = !empty($result['curl_error']);

        // Return on success & close/reset Circuit Breaker
        if ($httpStatus == 200 && !$hasCurlError) {
            resetCircuitState($serviceKey);
            $result['circuit'] = 'closed';
            return $result;
        }

        // Do not retry non-idempotent requests (e.g. POST)
        if (!$isIdempotent) {
            break;
        }

        // Check if error is retryable
        $isRetryable = ($httpStatus >= 500 || $httpStatus == 429 || $hasCurlError);

        // Stop if not retryable or max attempts reached
        if (!$isRetryable ||  $attempt >= $maxRetries) {
            break;
        }

        // Add backoff and jitter
        $jitter = rand(0, 1000) / 1000;
        $sleepSeconds = $backoff + $jitter;

        // Wait before next retry
        usleep((int)($sleepSeconds * 1000000));

        // Double backoff time
        $backoff *= 2;
    }

    // 2. Record failure in Circuit Breaker
    $state = loadCircuitState($serviceKey);
    $state['failures'] = ($state['failures'] ?? 0) + 1;

    if ($state['status'] === 'half_open'  || $state['failures'] >= $failureThreshold) {
        $state['status'] = 'open';
        $state['open_until'] = time() + $openTimeoutSec;
    }
    saveCircuitState($serviceKey, $state);
    $result['circuit'] = $state['status'];

    return $result;
}
?>