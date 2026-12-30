<?php
require_once DIR . '/includes/FailoverCacheManager.php';

$apiId = 1; // Change if your row in 'apis' table has a different id
$primaryUrl = 'https://jsonplaceholder.typicode.com/posts/1';
$backupUrl  = 'https://jsonplaceholder.typicode.com/posts/2';
$brokenUrl  = 'https://invalid-api-test-99999.example.com/data';

echo "=== 1. Primary API Test (Saves valid response to api_cache) ===" . PHP_EOL;
$res1 = executeWithFailoverAndCache($apiId, $primaryUrl, $backupUrl, 'GET');
echo "Source: " . ($res1['source'] ?? 'UNKNOWN') . " | HTTP Status: " . ($res1['http_status'] ?? 0) . PHP_EOL . PHP_EOL;

echo "=== 2. Failover Test (Primary fails -> Compatible Backup API) ===" . PHP_EOL;
$res2 = executeWithFailoverAndCache($apiId, $brokenUrl, $backupUrl, 'GET');
echo "Source: " . ($res2['source'] ?? 'UNKNOWN') . " | HTTP Status: " . ($res2['http_status'] ?? 0) . PHP_EOL . PHP_EOL;

echo "=== 3. Cache Fallback Test (Both Primary & Backup fail -> Valid Cache) ===" . PHP_EOL;
$res3 = executeWithFailoverAndCache($apiId, $brokenUrl, $brokenUrl, 'GET');
// Note: executeWithFailoverAndCache looks up cache by primaryUrl's key;
// so to test cache fallback for $primaryUrl when both endpoints fail, we read via getValidCache:
$cacheKey = generateCacheKey($apiId, $primaryUrl);
$cachedOnly = getValidCache($apiId, $cacheKey);
echo "Fallback Source: " . ($cachedOnly['source'] ?? 'NONE') . " | Valid JSON: " . ($cachedOnly ? 'YES' : 'NO') . PHP_EOL;