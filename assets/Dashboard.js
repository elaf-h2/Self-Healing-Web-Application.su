let responseTimeChartInstance = null;
let errorRateChartInstance = null;

let dashboardState = {
    failures: [],
    recoveries: []
};

function esc(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function renderCharts(chartsData) {
    const lineCanvas = document.getElementById('responseTimeChart');
    const doughnutCanvas = document.getElementById('errorRateChart');

    if (lineCanvas && typeof Chart !== 'undefined') {
        if (responseTimeChartInstance) {
            responseTimeChartInstance.destroy();
        }

        responseTimeChartInstance = new Chart(lineCanvas, {
            type: 'line',
            data: {
                labels: chartsData?.labels ||  [],
                datasets: [{
                    label: 'Response Time (s)',
                    data: chartsData?.response_times || [],
                    borderColor: '#1f6feb',
                    backgroundColor: 'rgba(31, 111, 235, 0.15)',
                    tension: 0.25,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: { beginAtZero: true }
                }
            }
        });
    }

    if (doughnutCanvas && typeof Chart !== 'undefined') {
        if (errorRateChartInstance) {
            errorRateChartInstance.destroy();
        }

        const okCount = chartsData?.error_summary?.ok_200 ?? 0;
        const errCount = chartsData?.error_summary?.error_status ?? 0;

        errorRateChartInstance = new Chart(doughnutCanvas, {
            type: 'doughnut',
            data: {
                labels: ['OK (HTTP 200)', 'Errors (Non-200 / 0)'],
                datasets: [{
                    data: [okCount, errCount],
                    backgroundColor: ['#2da44e', '#cf222e']
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false
            }
        });
    }
}

function renderTables() {
    const searchVal = (document.getElementById('searchInput')?.value || '').trim().toLowerCase();
    const errorVal = (document.getElementById('errorFilter')?.value || '').trim();
    const statusVal = (document.getElementById('statusFilter')?.value || '').trim();

    const filteredFailures = dashboardState.failures.filter(f => {
        const matchesError = !errorVal ||  f.error_type===errorVal;
        const matchesStatus = !statusVal ||  f.status===statusVal;
        const matchesSearch = !searchVal  [
            f.id,
            f.request_id,
            f.api_name,
            f.error_type,
            f.detected_at,
            f.status
        ].some(val => String(val ?? '').toLowerCase().includes(searchVal));

        return matchesError && matchesStatus && matchesSearch;
    });
    const filteredRecoveries = dashboardState.recoveries.filter(r => {
        const matchesError = !errorVal || r.error_type === errorVal;
        const matchesStatus = !statusVal ||  r.result === statusVal;
        const matchesSearch = !searchVal  [
            r.id,
            r.failure_id,
            r.error_type,
            r.action_type,
            r.result,
            r.duration,
            r.created_at
        ].some(val => String(val ?? '').toLowerCase().includes(searchVal));

        return matchesError && matchesStatus && matchesSearch;
    });

    const incBody = document.getElementById('incidentsTableBody');
    if (incBody) {
        if (!filteredFailures.length) {
            incBody.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-3">No incidents found.</td></tr>';
        } else {
            incBody.innerHTML = filteredFailures.map(f => `
                <tr>
                    <td>${esc(f.id)}</td>
                    <td>${esc(f.request_id)}</td>
                    <td>${esc(f.error_type)}</td>
                    <td>${esc(f.detected_at)}</td>
                    <td>${esc(f.status)}</td>
                </tr>
            `).join('');
        }
    }

    const recBody = document.getElementById('recoveryTableBody');
    if (recBody) {
        if (!filteredRecoveries.length) {
            recBody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-3">No recovery actions found.</td></tr>';
        } else {
            recBody.innerHTML = filteredRecoveries.map(r => `
                <tr>
                    <td>${esc(r.id)}</td>
                    <td>${esc(r.failure_id)}</td>
                    <td>${esc(r.action_type)}</td>
                    <td>${esc(r.result)}</td>
                    <td>${esc(r.duration)}</td>
                    <td>${esc(r.created_at)}</td>
                </tr>
            `).join('');
        }
    }
}

async function initDashboard() {
    const incBody = document.getElementById('incidentsTableBody');
    const recBody = document.getElementById('recoveryTableBody');

    try {
        const res = await fetch('api/dashboard_data.php', { cache: 'no-store' });
        const data = await res.json();

        if (!res.ok) {
            throw new Error(data.error || 'Error loading dashboard data');
        }

        const m = data.metrics ||{};
        document.getElementById('totalRequests').textContent = m.total_requests ?? 0;
        document.getElementById('avgResponseTime').textContent = m.avg_response_time ?? 0;
        document.getElementById('errorRate').textContent = (m.error_rate ?? 0) + '%';
        document.getElementById('totalFailures').textContent = m.total_failures ?? 0;
        document.getElementById('totalRecoveries').textContent = m.total_recoveries ?? 0;

        const updatedEl = document.getElementById('lastUpdated');
        if (updatedEl) {
            updatedEl.textContent = 'Updated: ' + new Date().toLocaleTimeString();
        }

        renderCharts(data.charts || {});

        dashboardState.failures = Array.isArray(data.failures) ? data.failures : [];
        dashboardState.recoveries = Array.isArray(data.recoveries) ? data.recoveries : [];
        renderTables();
    } catch (err) {
        if (incBody) {
            incBody.innerHTML = <tr><td colspan="5" class="text-center text-danger py-3">${esc(err.message)}</td></tr>;
        }
        if (recBody) {
            recBody.innerHTML = <tr><td colspan="6" class="text-center text-danger py-3">${esc(err.message)}</td></tr>;
        }
    }
}

document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('searchInput')?.addEventListener('input', renderTables);
    document.getElementById('errorFilter')?.addEventListener('change', renderTables);
    document.getElementById('statusFilter')?.addEventListener('change', renderTables);
    document.getElementById('refreshBtn')?.addEventListener('click', initDashboard);

    initDashboard();
    setInterval(initDashboard, 15000);
});