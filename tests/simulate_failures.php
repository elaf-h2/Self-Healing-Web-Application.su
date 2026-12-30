 <?php
// Fault simulation and Baseline vs. Self-Healing test runner

$baseUrl    = 'http://localhost/api-self-healing/tests/mock_api.php';
$scenarios  = ['healthy', '503', 'timeout', 'invalid_json', '429'];
$iterations = 3;

$csvPath = DIR . '/results.csv';
$file    = fopen($csvPath, 'w');

if ($file === false) {
    exit("Failed to open results.csv for writing.\n");
}

fputcsv($file, [
    'client_type',
    'scenario',
    'run',
    'success',
    'http_status',
    'attempts',
    'duration_ms',
    'notes',
]);

function runBaseline(string $url, int $timeoutSec = 1): array
{
    $start = microtime(true);
    $ch    = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $timeoutSec,
    ]);

    $body     = curl_exec($ch);
    $curlErr  = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $durationMs = round((microtime(true) - $start) * 1000, 2);

    $decoded   = is_string($body) ? json_decode($body, true) : null;
    $validJson = ($body !== false && json_last_error() === JSON_ERROR_NONE && is_array($decoded));
    $success   = ($curlErr === '' && $httpCode >= 200 && $httpCode < 300 && $validJson);

    $note = $curlErr !== ''
        ? "curl_error: {$curlErr}"
        : (!$validJson ? 'invalid_json_or_status' : 'ok');

    return [
        'success'     => $success ? 1 : 0,
        'http_status' => $httpCode,
        'attempts'    => 1,
        'duration_ms' => $durationMs,
        'notes'       => $note,
    ];
}

function runSelfHealing(string $baseUrl, string $scenario, int $timeoutSec = 1): array
{
    $start      = microtime(true);
    $maxRetries = 2;
    $attempt    = 0;
    $success    = false;
    $lastHttp   = 0;
    $lastNote   = '';

    while ($attempt <= $maxRetries) {
        $attempt++;
        $targetUrl = $baseUrl . '?mode=' . urlencode($scenario);

        $ch = curl_init($targetUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeoutSec,
        ]);

        $body     = curl_exec($ch);
        $curlErr  = curl_error($ch);
        $lastHttp = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $decoded   = is_string($body) ? json_decode($body, true) : null;
        $validJson = ($body !== false && json_last_error() === JSON_ERROR_NONE && is_array($decoded));

        if ($curlErr === '' && $lastHttp >= 200 && $lastHttp < 300 && $validJson) {
            $success  = true;
            $lastNote = 'recovered_or_healthy';
            break;
        }

        if (!$validJson && $lastHttp === 200) {
            $lastNote = 'invalid_json_detected';
            break;
        }

        if ($attempt <= $maxRetries) {
            $jitterMs = random_int(50, 200);
            $delayUs  = (150 * (2 ** ($attempt - 1)) + $jitterMs) * 1000;
            usleep($delayUs);
        } else {
            $lastNote = $curlErr !== ''
                ? "timeout_or_net: {$curlErr}"
                : "http_{$lastHttp}_exhausted";
        }
    }

    $durationMs = round((microtime(true) - $start) * 1000, 2);

    return [
        'success'     => $success ? 1 : 0,
        'http_status' => $lastHttp,
        'attempts'    => $attempt,
        'duration_ms' => $durationMs,
        'notes'       => $lastNote,
    ];
}

foreach ($scenarios as $scenario) {
    for ($i = 1; $i <= $iterations; $i++) {
        $baseRes = runBaseline($baseUrl . '?mode=' . urlencode($scenario));
        fputcsv($file, [
            'baseline',
            $scenario,
            $i,
            $baseRes['success'],
            $baseRes['http_status'],
            $baseRes['attempts'],
            $baseRes['duration_ms'],
            $baseRes['notes'],
        ]);
 $healRes = runSelfHealing($baseUrl, $scenario);
        fputcsv($file, [
            'self_healing',
            $scenario,
            $i,
            $healRes['success'],
            $healRes['http_status'],
            $healRes['attempts'],
            $healRes['duration_ms'],
            $healRes['notes'],
        ]);
    }
}

fclose($file);
echo "Simulation completed. Saved to: {$csvPath}\n";