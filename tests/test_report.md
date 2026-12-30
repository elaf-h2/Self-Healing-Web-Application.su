# Phase 7: Testing and Evaluation Report

## 1. Test Setup & Scenarios
- Mock API: tests/mock_api.php
- Runner: tests/simulate_failures.php
- Evaluator: tests/evaluate_metrics.php
- Dataset: tests/results.csv (5 scenarios x 3 runs = 15 runs per client)
- Scenarios: healthy, 503, timeout, invalid_json, 429

## 2. Metrics Comparison

| Metric | Baseline | Self-Healing |
| :--- | :---: | :---: |
| Total Runs | 15 | 15 |
| Success Rate | 20.00% | 20.00% |
| Avg Latency (ms) | 211.83 | 1038.29 |
| Avg Recovery (ms) | 0.00 | 1727.04 |
| Avg Attempts / Run | 1.00 | 2.20 |
| Overhead (ms) | 0.00 | 826.46 |

## 3. Target Evaluation
- Success Rate (>= 80%): 20.00% (Below target due to persistent mock faults)
- Recovery Time (<= 2000 ms): 1727.04 ms (PASS)
- Overhead (<= 1000 ms): 826.46 ms (PASS)
- Retry Attempts Logged: 9 runs (PASS)

## 4. Charts & Summary
Open tests/charts.html in a browser to inspect or save as PDF. Self-healing recorded retries within recovery and overhead limits, while persistent mock failures kept success rate at 20.00% with 826.46 ms average overhead.