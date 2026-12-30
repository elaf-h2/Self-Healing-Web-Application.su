<?php
session_start();

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: login.php');
    exit;
}

$username = $_SESSION['username'] ?? 'admin';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Metrics, Charts & History - Self-Healing API</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="bg-light">

    <nav class="navbar navbar-expand-md navbar-dark bg-dark">
        <div class="container">
            <a class="navbar-brand fw-semibold" href="dashboard.php">API Self-Healing</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMenu">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse justify-content-end" id="navMenu">
                <span class="navbar-text text-light me-3">
                    Logged in as: <?= htmlspecialchars($username, ENT_QUOTES, 'UTF-8') ?>
                </span>
                <a href="health_overview.php" class="btn btn-outline-info btn-sm me-2 mt-2 mt-md-0">Health Overview</a>
                <a href="logout.php" class="btn btn-outline-light btn-sm mt-2 mt-md-0">Logout</a>
            </div>
        </div>
    </nav>

    <main class="container py-4">

        <section class="row g-3 mb-4">
            <div class="col-6 col-md">
                <div class="card stat-card p-3 h-100">
                    <small class="text-muted">Total Requests</small>
                    <h3 id="totalRequests" class="mb-0 mt-1">-</h3>
                </div>
            </div>
            <div class="col-6 col-md">
                <div class="card stat-card p-3 h-100">
                    <small class="text-muted">Avg Response Time (s)</small>
                    <h3 id="avgResponseTime" class="mb-0 mt-1">-</h3>
                </div>
            </div>
            <div class="col-6 col-md">
                <div class="card stat-card p-3 h-100">
                    <small class="text-muted">Error Rate (%)</small>
                    <h3 id="errorRate" class="mb-0 mt-1 text-danger">-</h3>
                </div>
            </div>
            <div class="col-6 col-md">
                <div class="card stat-card p-3 h-100">
                    <small class="text-muted">Incidents (failures)</small>
                    <h3 id="totalFailures" class="mb-0 mt-1 text-warning">-</h3>
                </div>
            </div>
            <div class="col-12 col-md">
                <div class="card stat-card p-3 h-100">
                    <small class="text-muted">Recovery Actions</small>
                    <h3 id="totalRecoveries" class="mb-0 mt-1 text-success">-</h3>
                </div>
            </div>
        </section>

        <section class="row g-4 mb-4">
            <div class="col-12 col-lg-8">
                <div class="card shadow-sm h-100">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <span class="fw-semibold">Response Time Trend (s)</span>
                        <small id="lastUpdated" class="text-muted">Updated: --</small>
                    </div>
                    <div class="card-body">
                        <div class="chart-box">
                            <canvas id="responseTimeChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12 col-lg-4">
                <div class="card shadow-sm h-100">
                    <div class="card-header bg-white fw-semibold">Error Rate Breakdown</div>
                    <div class="card-body d-flex align-items-center justify-content-center">
                        <div class="chart-box w-100">
                            <canvas id="errorRateChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="card shadow-sm mb-4">
            <div class="card-body">
                <div class="row g-2 align-items-center">
                    <div class="col-12 col-md-4">
                        <input type="text" id="searchInput" class="form-control form-control-sm" placeholder="Search error, action, result, or ID...">
                    </div>
                    <div class="col-6 col-md-3">
                        <select id="errorFilter" class="form-select form-select-sm">
                            <option value="">All Error Types</option>
                            <option value="HTTP_500">HTTP_500</option>
                            <option value="HTTP_429">HTTP_429</option>
                            <option value="TIMEOUT">TIMEOUT</option>
                            <option value="INVALID_JSON">INVALID_JSON</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-3">
                        <select id="statusFilter" class="form-select form-select-sm">
                            <option value="">All Status / Result</option>
                            <option value="UNRESOLVED">UNRESOLVED</option>
                            <option value="RESOLVED">RESOLVED</option>
                            <option value="SUCCESS">SUCCESS</option>
                            <option value="FAILED">FAILED</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-2">
                        <button id="refreshBtn" type="button" class="btn btn-primary btn-sm w-100">Refresh</button>
                    </div>
                </div>
            </div>
        </section>

        <section class="row g-4">
            <div class="col-12">
                <div class="card shadow-sm">
                    <div class="card-header bg-white fw-semibold">Incidents (failures)</div>
                    <div class="table-responsive">
                        <table class="table table-hover table-sm mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>ID</th>
                                    <th>Request ID</th>
                                    <th>Error Type</th>
                                    <th>Detected At</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody id="incidentsTableBody">
                                <tr><td colspan="5" class="text-center text-muted py-3">Loading...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="col-12">
                <div class="card shadow-sm">
                    <div class="card-header bg-white fw-semibold">Recovery History (recovery_actions)</div>
                    <div class="table-responsive">
                        <table class="table table-hover table-sm mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>ID</th>
                                    <th>Failure ID</th>
                                    <th>Action Type</th>
                                    <th>Result</th>
                                    <th>Duration (s)</th>
                                    <th>Created At</th>
                                </tr>
                            </thead>
                            <tbody id="recoveryTableBody">
                                <tr><td colspan="6" class="text-center text-muted py-3">Loading...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>

    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script src="assets/dashboard.js"></script>
</body>
</html>