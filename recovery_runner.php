<?php
// Recovery runner entry point

date_default_timezone_set('Asia/Baghdad');

require_once DIR . '/config.php';
require_once DIR . '/includes/FailoverCacheManager.php';

// Verify that recovery returned a valid non-failed payload
function verifyRecoveryOutcome($recoveryResult) {
    if (!is_array($recoveryResult)) {
        return false;
    }

    $source = $recoveryResult['source'] ?? 'FAILED';
    if ($source === 'FAILED') {
        return false;
    }

    return isValidPayload($recoveryResult);
}

// Log recovery attempt to recovery_actions
function logRecoveryAction($failureId, $actionType, $result, $duration) {
    global $pdo;

    if (!($pdo instanceof PDO)) {
        return false;
    }

    $sql = "INSERT INTO recovery_actions (failure_id, action_type, result, duration)
            VALUES (:failure_id, :action_type, :result, :duration)";

    $stmt = $pdo->prepare($sql);

    return $stmt->execute([
        ':failure_id'  => (int)$failureId,
        ':action_type' => (string)$actionType,
        ':result'      => (string)$result,
        ':duration'    => round((float)$duration, 4)
    ]);
}

// Run recovery, verify result, and save audit log
function runRecoveryScenario($failureId, $apiId, $primaryUrl, $backupUrl = null, $method = 'GET', $ttlSeconds = 300) {
    $startTime = microtime(true);

    $recoveryResult = executeWithFailoverAndCache(
        $apiId,
        $primaryUrl,
        $backupUrl,
        $method,
        $ttlSeconds
    );

    $isVerified = verifyRecoveryOutcome($recoveryResult);
    $duration = microtime(true) - $startTime;

    $source = $recoveryResult['source'] ?? 'FAILED';
    if ($source === 'PRIMARY_API') {
        $actionType = 'RETRY';
    } elseif ($source === 'BACKUP_API') {
        $actionType = 'BACKUP_API';
    } elseif ($source === 'CACHE') {
        $actionType = 'CACHE_FALLBACK';
    } else {
        $actionType = 'RETRY';
    }

    $finalResult = $isVerified ? 'SUCCESS' : 'FAILED';

    logRecoveryAction($failureId, $actionType, $finalResult, $duration);

    return [
        'verified' => $isVerified,
        'source'   => $source,
        'action'   => $actionType,
        'result'   => $finalResult,
        'duration' => $duration,
        'data'     => $recoveryResult
    ];
}

// CLI demo trigger
if (php_sapi_name() === 'cli' && isset($argv[1]) && $argv[1] === '--demo') {
    $summary = runRecoveryScenario(
        1,
        1,
        'https://jsonplaceholder.typicode.com/posts/1',
        'https://jsonplaceholder.typicode.com/posts/2',
        'GET',
        300
    );

    echo "Action: " . $summary['action']
        . " | Result: " . $summary['result']
        . " | Source: " . $summary['source']
        . " | Duration: " . round($summary['duration'], 4) . "s" . PHP_EOL;
}