<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

require_once DIR . '/../config.php';

try {
    // 1. خوێندنەوەی داتاکانی api_requests لەگەڵ ناوی API بە ڕیزبەندی کات
    $reqStmt = $pdo->query("
        SELECT r.id, r.api_id, r.response_time, r.http_status, r.timestamp, a.name AS api_name
        FROM api_requests r
        LEFT JOIN apis a ON r.api_id = a.id
        ORDER BY r.timestamp ASC, r.id ASC
    ");
    $requests = $reqStmt->fetchAll(PDO::FETCH_ASSOC);

    $totalRequests = count($requests);
    $sumResponseTime = 0.0;
    $errorRequests = 0;

    $labels = [];
    $responseTimes = [];
    $ok200Count = 0;
    $errorStatusCount = 0;

    foreach ($requests as $row) {
        $rt = (float) $row['response_time'];
        $status = (int) $row['http_status'];
        $apiName = $row['api_name'] ?? ('API #' . $row['api_id']);

        $sumResponseTime += $rt;
        $labels[] = $apiName . ' (' . $row['timestamp'] . ')';
        $responseTimes[] = round($rt, 4);

        if ($status === 200) {
            $ok200Count++;
        } else {
            $errorRequests++;
            $errorStatusCount++;
        }
    }

    $avgResponseTime = $totalRequests > 0 ? round($sumResponseTime / $totalRequests, 4) : 0;
    $errorRate = $totalRequests > 0 ? round(($errorRequests / $totalRequests) * 100, 2) : 0;

    // ژمارەی API چالاکەکان (بۆ کارتی Active APIs لە داشبۆردی کەسی سێیەم)
    $activeApis = (int) $pdo->query("SELECT COUNT(*) FROM apis WHERE status = 'ACTIVE'")->fetchColumn();

    // 2. خوێندنەوەی کێشە تۆمارکراوەکان (Incidents لە خشتەی failures)
    $failStmt = $pdo->query("
        SELECT f.id, f.request_id, f.error_type, f.detected_at, f.status, a.name AS api_name
        FROM failures f
        LEFT JOIN api_requests r ON f.request_id = r.id
        LEFT JOIN apis a ON r.api_id = a.id
        ORDER BY f.detected_at DESC, f.id DESC
    ");
    $failures = $failStmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($failures as &$fail) {
        if (empty($fail['api_name'])) {
            $fail['api_name'] = 'Req #' . $fail['request_id'];
        }
    }
    unset($fail);

    // 3. خوێندنەوەی مێژووی چارەسەرکردن (Recovery History لە خشتەی recovery_actions)
    $recStmt = $pdo->query("
        SELECT ra.id, ra.failure_id, ra.action_type, ra.result, ra.duration, ra.created_at, f.error_type
        FROM recovery_actions ra
        LEFT JOIN failures f ON ra.failure_id = f.id
        ORDER BY ra.created_at DESC, ra.id DESC
    ");
    $recoveries = $recStmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($recoveries as &$rec) {
        if (empty($rec['error_type'])) {
            $rec['error_type'] = 'UNKNOWN';
        }
    }
    unset($rec);

    // ئامادەکردنی داتای چارت بۆ دوایین 10 داواکاری (بە شێوازی گونجاو بۆ chart.js)
    $recentChartItems = [];
    $recentCount = count($requests);
    $startIdx = max(0, $recentCount - 10);
    for ($i = $startIdx; $i < $recentCount; $i++) {
        $recentChartItems[] = [
            'api_name'      => $requests[$i]['api_name'] ?? ('API #' . $requests[$i]['api_id']),
            'response_time' => round((float) $requests[$i]['response_time'], 4),
            'http_status'   => (int) $requests[$i]['http_status'],
            'timestamp'     => $requests[$i]['timestamp'],
        ];
    }
    echo json_encode([
        'stats' => [
            'total_requests'    => $totalRequests,
            'active_apis'       => $activeApis,
            'avg_response_time' => $avgResponseTime,
            'error_rate'        => $errorRate,
            'total_incidents'   => count($failures),
            'total_recoveries'  => count($recoveries),
        ],
        'metrics' => [
            'total_requests'    => $totalRequests,
            'avg_response_time' => $avgResponseTime,
            'error_rate'        => $errorRate,
            'total_failures'    => count($failures),
            'total_recoveries'  => count($recoveries),
        ],
        'chart'  => $recentChartItems,
        'charts' => [
            'labels'         => $labels,
            'response_times' => $responseTimes,
            'error_summary'  => [
                'ok_200'       => $ok200Count,
                'error_status' => $errorStatusCount,
            ],
        ],
        'incidents'  => $failures,
        'failures'   => $failures,
        'recoveries' => $recoveries,
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Failed to load dashboard data.']);
}