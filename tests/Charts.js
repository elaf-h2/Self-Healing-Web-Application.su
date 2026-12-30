const overallMetrics = {
  labels: ["Baseline", "Self-Healing"],
  successRate: [20.0, 20.0],
  avgLatencyMs: [211.83, 1038.29],
  avgRecoverySec: [0.0, 1.73],
  overheadMs: [0.0, 826.46],
};

function makeSummaryChart(
  canvasId,
  metricLabel,
  unit,
  baselineVal,
  healingVal,
  maxY = null,
) {
  const canvas = document.getElementById(canvasId);
  if (!canvas) return;

  const ctx = canvas.getContext("2d");
  new Chart(ctx, {
    type: "bar",
    data: {
      labels: overallMetrics.labels,
      datasets: [
        {
          label: metricLabel,
          data: [baselineVal, healingVal],
          backgroundColor: ["#dc3545", "#198754"],
        },
      ],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      scales: {
        y: {
          beginAtZero: true,
          ...(maxY !== null ? { max: maxY } : {}),
          title: { display: true, text: unit },
        },
      },
    },
  });
}

makeSummaryChart(
  "successChart",
  "Success Rate (%)",
  "%",
  overallMetrics.successRate[0],
  overallMetrics.successRate[1],
  100,
);
makeSummaryChart(
  "recoveryChart",
  "Avg Recovery Time (s)",
  "seconds",
  overallMetrics.avgRecoverySec[0],
  overallMetrics.avgRecoverySec[1],
);
makeSummaryChart(
  "latencyChart",
  "Avg Latency (ms)",
  "ms",
  overallMetrics.avgLatencyMs[0],
  overallMetrics.avgLatencyMs[1],
);
makeSummaryChart(
  "overheadChart",
  "Overhead (ms)",
  "ms",
  overallMetrics.overheadMs[0],
  overallMetrics.overheadMs[1],
);
