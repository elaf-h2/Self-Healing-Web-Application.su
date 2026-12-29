 <?php
// includes/FailoverCacheManager.php

require_once DIR . '/../config.php';
require_once DIR . '/RecoveryClient.php';
require_once DIR . '/JsonValidator.php';

date_default_timezone_set('Asia/Baghdad');

// Generate a unique cache key based on API ID and target URL
function generateCacheKey($apiId, $url) {
    return 'api_' . (int)$apiId . '_' . md5($url);
}

// Extract response body from API result array ('body' or 'response')
function extractResponsePayload($apiResult) {
    if (!is_array($apiResult)) {
        return '';
    }

    if (isset($apiResult['body']) && is_string($apiResult['body']) && $apiResult['body'] !== '') {
        return $apiResult['body'];
    }

    if (isset($apiResult['response']) && is_string($apiResult['response']) && $apiResult['response'] !== '') {
        return $apiResult['response'];
    }

    return '';
}

// Validate HTTP status, cURL result, and JSON syntax before caching or returning
function isValidPayload($apiResult) {
    if (!is_array($apiResult)) {
        return false;
    }

    $httpStatus = (int)($apiResult['http_status'] ?? 0);
    $curlError = $apiResult['curl_error'] ?? '';

    if ($httpStatus !== 200 || !empty($curlError)) {
        return false;
    }

    $payload = extractResponsePayload($apiResult);
    if ($payload === '') {
        return false;
    }

    // Pass both 'body' and 'response' so JsonValidator always finds the payload
    $normalizedResult = $apiResult;
    $normalizedResult['body'] = $payload;
    $normalizedResult['response'] = $payload;

    $validation = validateAndClassifyResponse($normalizedResult);
    return !empty($validation['is_valid_json']);
}

// Save valid response data into api_cache table
function saveToCache($apiId, $cacheKey, $responseData, $ttlSeconds = 300) {
    global $pdo;

    if (!($pdo instanceof PDO) || !is_string($responseData) || $responseData === '') {
        return false;
    }

    try {
        $expiresAt = date('Y-m-d H:i:s', time() + (int)$ttlSeconds);

        $deleteStmt = $pdo->prepare(
            "DELETE FROM api_cache WHERE api_id = :api_id AND cache_key = :cache_key"
        );
        $deleteStmt->execute([
            ':api_id' => (int)$apiId,
            ':cache_key' => $cacheKey
        ]);

        $insertStmt = $pdo->prepare(
            "INSERT INTO api_cache (api_id, cache_key, response_data, expires_at)
             VALUES (:api_id, :cache_key, :response_data, :expires_at)"
        );
        return $insertStmt->execute([
            ':api_id' => (int)$apiId,
            ':cache_key' => $cacheKey,
            ':response_data' => $responseData,
            ':expires_at' => $expiresAt
        ]);
    } catch (Throwable $e) {
        return false;
    }
}

// Retrieve a valid, non-expired cached response from api_cache
function getValidCache($apiId, $cacheKey) {
    global $pdo;

    if (!($pdo instanceof PDO)) {
        return null;
    }

    try {
        $stmt = $pdo->prepare(
            "SELECT response_data
             FROM api_cache
             WHERE api_id = :api_id
               AND cache_key = :cache_key
               AND expires_at > NOW()
             ORDER BY id DESC
             LIMIT 1"
        );
        $stmt->execute([
            ':api_id' => (int)$apiId,
            ':cache_key' => $cacheKey
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row ||  empty($row['response_data'])) {
            return null;
        }

        $cachedResult = [
            'http_status' => 200,
            'body' => $row['response_data'],
            'response' => $row['response_data'],
            'curl_error' => '',
            'response_time' => 0
        ];

        if (!isValidPayload($cachedResult)) {
            return null;
        }

        $cachedResult['source'] = 'CACHE';
        return $cachedResult;
    } catch (Throwable $e) {
        return null;
    }
}
 // Execute request: Primary API -> Compatible Backup API -> Valid Cache fallback
function executeWithFailoverAndCache($apiId, $primaryUrl, $backupUrl = null, $method = 'GET', $ttlSeconds = 300) {
    $cacheKey = generateCacheKey($apiId, $primaryUrl);
    $normalizedMethod = strtoupper(trim($method));
    $isGet = ($normalizedMethod === 'GET');

    // 1. Attempt Primary API via safeApiRequest (Circuit Breaker + Retry)
    $primaryResult = safeApiRequest($primaryUrl, $normalizedMethod);

    if (isValidPayload($primaryResult)) {
        $payload = extractResponsePayload($primaryResult);
        if ($isGet) {
            saveToCache($apiId, $cacheKey, $payload, $ttlSeconds);
        }
        $primaryResult['body'] = $payload;
        $primaryResult['response'] = $payload;
        $primaryResult['source'] = 'PRIMARY_API';
        return $primaryResult;
    }

    // 2. Compatible Failover to Backup API when Primary fails
    if (!empty($backupUrl)) {
        $backupResult = safeApiRequest($backupUrl, $normalizedMethod);

        if (isValidPayload($backupResult)) {
            $payload = extractResponsePayload($backupResult);
            if ($isGet) {
                saveToCache($apiId, $cacheKey, $payload, $ttlSeconds);
            }
            $backupResult['body'] = $payload;
            $backupResult['response'] = $payload;
            $backupResult['source'] = 'BACKUP_API';
            return $backupResult;
        }
    }

    // 3. Fallback to valid cached response for GET requests
    if ($isGet) {
        $cachedResult = getValidCache($apiId, $cacheKey);
        if ($cachedResult !== null) {
            return $cachedResult;
        }
    }

    if (!is_array($primaryResult)) {
        $primaryResult = [
            'http_status' => 0,
            'body' => null,
            'response' => null,
            'curl_error' => 'Request failed across all recovery layers.'
        ];
    }

    $primaryResult['source'] = 'FAILED';
    return $primaryResult;
}