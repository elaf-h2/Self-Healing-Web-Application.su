<?php

require_once DIR . '/CircuitBreaker.php';
require_once DIR . '/RetryManager.php';

function safeApiRequest($url, $method = 'GET') {
    $breaker = new CircuitBreaker();

    // Stop early if the circuit is open
    if (!$breaker->allowRequest()) {
        return [
            'http_status' => 0,
            'response' => null,
            'curl_error' => 'Circuit Breaker is OPEN. Request blocked temporarily.'
        ];
    }

    // Try sending the request with retries
    $result = executeWithRetry($url, $method);

    $httpStatus = $result['http_status'] ?? 0;
    $hasCurlError = !empty($result['curl_error']);

    // Update circuit state based on result
    if ($httpStatus == 200 && !$hasCurlError) {
        $breaker->recordSuccess();
    } else {
        $breaker->recordFailure();
    }

    return $result;
}