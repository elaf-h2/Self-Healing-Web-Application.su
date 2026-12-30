<?php
require_once DIR . '/includes/auth_check.php';
require_once DIR . '/config.php';

$stmt = $pdo->query('SELECT id, name, base_url, timeout, status FROM apis ORDER BY id ASC');
$apis = $stmt->fetchAll();

$totalApis   = count($apis);
$healthyApis = 0;
$issueApis   = 0;

foreach ($apis as $api) {
    $status = strtolower((string)($api['status'] ?? ''));
    if (in_array($status, ['active', 'healthy', 'up', 'ok'], true)) {
        $healthyApis++;
    } else {
        $issueApis++;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>API Health Overview</title>
</head>
<body>
    <h2>API Health Overview</h2>
    <p>Logged in as: <?= htmlspecialchars((string)($_SESSION['username'] ?? ''), ENT_QUOTES, 'UTF-8') ?> | <a href="logout.php">Logout</a></p>

    <p>
        Total APIs: <strong><?= $totalApis ?></strong> |
        Healthy: <strong><?= $healthyApis ?></strong> |
        Issues/Other: <strong><?= $issueApis ?></strong>
    </p>

    <table border="1" cellpadding="8" cellspacing="0">
        <thead>
            <tr>
                <th>Name</th>
                <th>Base URL</th>
                <th>Timeout (s)</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($apis)): ?>
                <tr><td colspan="4">No APIs found.</td></tr>
            <?php else: ?>
                <?php foreach ($apis as $api): ?>
                    <tr>
                        <td><?= htmlspecialchars((string)($api['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars((string)($api['base_url'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars((string)($api['timeout'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars((string)($api['status'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</body>
</html>