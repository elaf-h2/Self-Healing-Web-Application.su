<?php

$csvFile = DIR . '/results.csv';

if (!file_exists($csvFile)) {
    exit("Error: results.csv not found. Please run tests/simulate_failures.php first.\n");
}

// 1. Initialize storage for overall metrics
$groups = [
    'baseline' => [
        'total' => 0, 'success' => 0, 'latency_sum' => 0.0,
        'rec_sum' => 0.0, 'rec_count' => 0, 'attempts_sum' => 0
    ],
    'self_healing' => [
        'total' => 0, 'success' => 0, 'latency_sum' => 0.0,
        'rec_sum' => 0.0, 'rec_count' => 0, 'attempts_sum' => 0
    ],
];

// 2. Read CSV and aggregate data
if (($handle = fopen($csvFile, 'r')) !== false) {
    $headers = fgetcsv($handle);
    while (($data = fgetcsv($handle)) !== false) {
        if (!$headers || count($data) !== count($headers)) {
            continue;
        }
        $r = array_combine($headers, $data);

        $mode = strtolower(trim($r['client_type'] ?? ''));
        if (!isset($groups[$mode])) {
            continue;
        }

        $groups[$mode]['total']++;
        if ((int) ($r['success'] ?? 0) === 1) {
            $groups[$mode]['success']++;
        }

        $dur = (float) ($r['duration_ms'] ?? 0);
        $attempts = (int) ($r['attempts'] ?? 1);

        $groups[$mode]['latency_sum'] += $dur;
        $groups[$mode]['attempts_sum'] += $attempts;

        // Recovery time: duration measured on runs that required retries (attempts > 1)
        if ($attempts > 1) {
            $groups[$mode]['rec_sum'] += $dur;
            $groups[$mode]['rec_count']++;
        }
    }
    fclose($handle);
}

// 3. Calculate final metrics
$metrics = [];
foreach (['baseline', 'self_healing'] as $m) {
    $g = $groups[$m];
    $metrics[$m] = [
        'total'        => $g['total'],
        'success_rate' => $g['total'] > 0 ? round(($g['success'] / $g['total']) * 100, 2) : 0.0,
        'avg_latency'  => $g['total'] > 0 ? round($g['latency_sum'] / $g['total'], 2) : 0.0,
        'avg_recovery' => $g['rec_count'] > 0 ? round($g['rec_sum'] / $g['rec_count'], 2) : 0.0,
        'avg_attempts' => $g['total'] > 0 ? round($g['attempts_sum'] / $g['total'], 2) : 0.0,
        'retry_runs'   => $g['rec_count'],
    ];
}

// Overhead: extra average latency added by self-healing mechanism compared to baseline
$overheadMs = round($metrics['self_healing']['avg_latency'] - $metrics['baseline']['avg_latency'], 2);

// 4. Print Comparison Table
echo "\n==================================================\n";
echo "   PHASE 7: PERFORMANCE METRICS COMPARISON\n";
echo "==================================================\n";
echo "Metric                | Baseline    | Self-Healing\n";
echo "----------------------+-------------+-------------\n";
printf("Total Runs            | %11d | %12d\n", $metrics['baseline']['total'], $metrics['self_healing']['total']);
printf("Success Rate          | %10.2f%% | %11.2f%%\n", $metrics['baseline']['success_rate'], $metrics['self_healing']['success_rate']);
printf("Avg Latency (ms)      | %11.2f | %12.2f\n", $metrics['baseline']['avg_latency'], $metrics['self_healing']['avg_latency']);
printf("Avg Recovery (ms)     | %11.2f | %12.2f\n", $metrics['baseline']['avg_recovery'], $metrics['self_healing']['avg_recovery']);
printf("Avg Attempts / Run    | %11.2f | %12.2f\n", $metrics['baseline']['avg_attempts'], $metrics['self_healing']['avg_attempts']);
printf("Overhead (ms)         |        0.00 | %12.2f\n", $overheadMs);
echo "==================================================\n\n";

// 5. Compare Against Project Plan Targets
echo "TARGET EVALUATION (Actual vs. Plan Goals):\n";
echo "--------------------------------------------------\n";

$targetSuccessRate = 80.0;   // Target: >= 80% success rate (for transient faults)
$targetRecoveryMs  = 2000.0; // Target: <= 2000 ms average recovery time
$targetOverheadMs  = 1000.0; // Target: <= 1000 ms acceptable overhead

$shSuccess  = $metrics['self_healing']['success_rate'];
$shRecovery = $metrics['self_healing']['avg_recovery'];
 $statusSuccess  = ($shSuccess >= $targetSuccessRate) ? 'PASS' : 'BELOW TARGET (persistent faults)';
$statusRecovery = ($shRecovery > 0 && $shRecovery <= $targetRecoveryMs) ? 'PASS' : 'NEEDS REVIEW';
$statusOverhead = ($overheadMs <= $targetOverheadMs) ? 'PASS' : 'HIGH OVERHEAD';
$statusLogging  = ($metrics['self_healing']['retry_runs'] > 0) ? 'PASS' : 'FAIL';

printf("1. Success Rate (>= %.0f%%)      : %.2f%%  -> %s\n", $targetSuccessRate, $shSuccess, $statusSuccess);
printf("2. Recovery Time (<= %.0f ms) : %.2f ms -> %s\n", $targetRecoveryMs, $shRecovery, $statusRecovery);
printf("3. Overhead (<= %.0f ms)      : %.2f ms -> %s\n", $targetOverheadMs, $overheadMs, $statusOverhead);
printf("4. Retry Attempts Logged      : %d runs  -> %s\n", $metrics['self_healing']['retry_runs'], $statusLogging);
echo "--------------------------------------------------\n\n";