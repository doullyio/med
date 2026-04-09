/**
 * Med Africa Dashboard — Frontend Application
 */

(function () {
    'use strict';

    const API = medafrica.rest_url;
    const NONCE = medafrica.nonce;
    const REFRESH_MINUTES = medafrica.refresh || 5;

    let barChart = null;
    let doughnutChart = null;
    let currentPage = 1;
    let totalPages = 1;
    let refreshInterval = null;

    // ───── Helpers ─────

    function apiFetch(endpoint, options = {}) {
        const url = API + endpoint;
        const defaults = {
            headers: {
                'X-WP-Nonce': NONCE,
                'Content-Type': 'application/json',
            },
        };
        return fetch(url, { ...defaults, ...options }).then(r => r.json());
    }

    function el(id) {
        return document.getElementById(id);
    }

    function priorityBadge(priority) {
        return '<span class="ma-badge ma-priority-' + priority + '">' + priority + '</span>';
    }

    function statusBadge(status) {
        return '<span class="ma-badge ma-badge-' + status + '">' + status + '</span>';
    }

    function statusDropdown(row, currentStatus) {
        const statuses = ['جديد', 'قيد_المعالجة', 'في_الانتظار', 'محلول', 'مغلق'];
        let html = '<select class="ma-status-select" data-row="' + row + '">';
        statuses.forEach(s => {
            const selected = s === currentStatus ? ' selected' : '';
            html += '<option value="' + s + '"' + selected + '>' + s + '</option>';
        });
        html += '</select>';
        return html;
    }

    // ───── Dashboard Page ─────

    function initDashboard() {
        if (!el('kpi-total')) return;

        loadDashboardData();
        startAutoRefresh();
    }

    function loadDashboardData() {
        // Load stats
        apiFetch('stats').then(stats => {
            el('kpi-total').textContent = stats.total || 0;
            el('kpi-open').textContent = stats.open || 0;
            el('kpi-resolved').textContent = stats.resolved || 0;
            el('kpi-urgent').textContent = stats.urgent || 0;

            renderBarChart(stats.last_7_days || {});
            renderDoughnutChart(stats.by_category || {});
        });

        // Load recent complaints
        apiFetch('complaints?per_page=10').then(res => {
            renderRecentTable(res.data || []);
            checkUrgentAlerts(res.data || []);
        });
    }

    function renderBarChart(data) {
        const ctx = el('chart-7days');
        if (!ctx) return;

        const labels = Object.keys(data);
        const values = Object.values(data);

        if (barChart) barChart.destroy();

        barChart = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [{
                    label: 'الشكاوي',
                    data: values,
                    backgroundColor: '#1D9E75',
                    borderRadius: 6,
                    barThickness: 30,
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: { display: false },
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { stepSize: 1, font: { family: 'Cairo' } },
                    },
                    x: {
                        ticks: { font: { family: 'Cairo', size: 11 } },
                    }
                }
            }
        });
    }

    function renderDoughnutChart(data) {
        const ctx = el('chart-categories');
        if (!ctx) return;

        const labels = Object.keys(data);
        const values = Object.values(data);
        const colors = [
            '#1D9E75', '#2563EB', '#DC2626', '#F59E0B',
            '#8B5CF6', '#EC4899', '#06B6D4', '#84CC16'
        ];

        if (doughnutChart) doughnutChart.destroy();

        doughnutChart = new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: labels,
                datasets: [{
                    data: values,
                    backgroundColor: colors.slice(0, labels.length),
                    borderWidth: 2,
                    borderColor: '#fff',
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { font: { family: 'Cairo', size: 12 } },
                    },
                }
            }
        });
    }

    function renderRecentTable(complaints) {
        const tbody = el('recent-complaints-body');
        if (!tbody) return;

        if (complaints.length === 0) {
            tbody.innerHTML = '<tr><td colspan="7" class="ma-loading">لا توجد شكاوي</td></tr>';
            return;
        }

        tbody.innerHTML = complaints.map(c => `
            <tr>
                <td><strong>${c['رقم التذكرة'] || ''}</strong></td>
                <td>${c['التاريخ'] || ''}</td>
                <td>${c['الاسم'] || ''} ${c['اللقب'] || ''}</td>
                <td>${c['المدينة'] || ''}</td>
                <td>${c['الفئة'] || ''}</td>
                <td>${priorityBadge(c['الأولوية'] || 'عادي')}</td>
                <td>${statusBadge(c['الحالة'] || 'جديد')}</td>
            </tr>
        `).join('');
    }

    function checkUrgentAlerts(complaints) {
        const banner = el('ma-alert-banner');
        if (!banner) return;

        const now = Date.now();
        const has48hUrgent = complaints.some(c => {
            if (c['الأولوية'] !== 'عاجل') return false;
            if (c['الحالة'] === 'محلول' || c['الحالة'] === 'مغلق') return false;
            const date = new Date(c['التاريخ']);
            return !isNaN(date.getTime()) && (now - date.getTime()) > 48 * 60 * 60 * 1000;
        });

        banner.style.display = has48hUrgent ? 'block' : 'none';
    }

    // ───── Complaints Page ─────

    function initComplaints() {
        if (!el('complaints-table')) return;

        loadComplaints();
        bindComplaintsEvents();
        startAutoRefresh();
    }

    function getFilterParams() {
        const params = new URLSearchParams();
        const filters = {
            search: 'filter-search',
            status: 'filter-status',
            priority: 'filter-priority',
            category: 'filter-category',
            city: 'filter-city',
            date_from: 'filter-date-from',
            date_to: 'filter-date-to',
        };

        for (const [key, id] of Object.entries(filters)) {
            const element = el(id);
            if (element && element.value) {
                params.set(key, element.value);
            }
        }

        params.set('page', currentPage);
        params.set('per_page', 25);
        return params.toString();
    }

    function loadComplaints() {
        const params = getFilterParams();
        apiFetch('complaints?' + params).then(res => {
            totalPages = res.pages || 1;
            renderComplaintsTable(res.data || []);
            renderPagination();
        });
    }

    function renderComplaintsTable(complaints) {
        const tbody = el('complaints-body');
        if (!tbody) return;

        if (complaints.length === 0) {
            tbody.innerHTML = '<tr><td colspan="8" class="ma-loading">لا توجد نتائج</td></tr>';
            return;
        }

        tbody.innerHTML = complaints.map(c => {
            const row = c._row || 0;
            return `
                <tr>
                    <td><strong>${c['رقم التذكرة'] || ''}</strong></td>
                    <td>${c['التاريخ'] || ''}</td>
                    <td>${c['الاسم'] || ''} ${c['اللقب'] || ''}</td>
                    <td>${c['المدينة'] || ''}</td>
                    <td>${c['الفئة'] || ''}</td>
                    <td>${priorityBadge(c['الأولوية'] || 'عادي')}</td>
                    <td>${statusDropdown(row, c['الحالة'] || 'جديد')}</td>
                    <td><button class="ma-btn-view" data-complaint='${JSON.stringify(c).replace(/'/g, "&#39;")}'>عرض</button></td>
                </tr>
            `;
        }).join('');

        // Bind status change events
        tbody.querySelectorAll('.ma-status-select').forEach(select => {
            select.addEventListener('change', function () {
                const row = this.getAttribute('data-row');
                const value = this.value;
                apiFetch('complaints/' + row, {
                    method: 'PUT',
                    body: JSON.stringify({ field: 'الحالة', value: value }),
                });
            });
        });

        // Bind view buttons
        tbody.querySelectorAll('.ma-btn-view').forEach(btn => {
            btn.addEventListener('click', function () {
                const complaint = JSON.parse(this.getAttribute('data-complaint'));
                openModal(complaint);
            });
        });
    }

    function renderPagination() {
        const container = el('complaints-pagination');
        if (!container) return;

        if (totalPages <= 1) {
            container.innerHTML = '';
            return;
        }

        let html = '';

        // Previous button
        if (currentPage > 1) {
            html += '<button class="ma-page-btn" data-page="' + (currentPage - 1) + '">‹</button>';
        }

        // Page numbers
        for (let i = 1; i <= totalPages; i++) {
            if (i === 1 || i === totalPages || (i >= currentPage - 2 && i <= currentPage + 2)) {
                const active = i === currentPage ? ' active' : '';
                html += '<button class="ma-page-btn' + active + '" data-page="' + i + '">' + i + '</button>';
            } else if (i === currentPage - 3 || i === currentPage + 3) {
                html += '<span style="padding: 6px;">...</span>';
            }
        }

        // Next button
        if (currentPage < totalPages) {
            html += '<button class="ma-page-btn" data-page="' + (currentPage + 1) + '">›</button>';
        }

        container.innerHTML = html;

        container.querySelectorAll('.ma-page-btn').forEach(btn => {
            btn.addEventListener('click', function () {
                currentPage = parseInt(this.getAttribute('data-page'));
                loadComplaints();
            });
        });
    }

    function bindComplaintsEvents() {
        // Search button
        const btnSearch = el('btn-search');
        if (btnSearch) {
            btnSearch.addEventListener('click', function () {
                currentPage = 1;
                loadComplaints();
            });
        }

        // Enter key in search input
        const searchInput = el('filter-search');
        if (searchInput) {
            searchInput.addEventListener('keypress', function (e) {
                if (e.key === 'Enter') {
                    currentPage = 1;
                    loadComplaints();
                }
            });
        }

        // Export CSV
        const btnExport = el('btn-export');
        if (btnExport) {
            btnExport.addEventListener('click', function () {
                const params = getFilterParams();
                window.location = API + 'export?' + params;
            });
        }

        // Modal close
        const modalClose = el('modal-close');
        if (modalClose) {
            modalClose.addEventListener('click', closeModal);
        }

        const modalOverlay = el('complaint-modal');
        if (modalOverlay) {
            modalOverlay.addEventListener('click', function (e) {
                if (e.target === this) closeModal();
            });
        }
    }

    function openModal(complaint) {
        const modal = el('complaint-modal');
        const title = el('modal-ticket-id');
        const body = el('modal-body');
        if (!modal || !body) return;

        title.textContent = 'تذكرة: ' + (complaint['رقم التذكرة'] || '');

        const fields = [
            ['رقم التذكرة', complaint['رقم التذكرة']],
            ['التاريخ', complaint['التاريخ']],
            ['الوقت', complaint['الوقت']],
            ['الاسم', complaint['الاسم']],
            ['اللقب', complaint['اللقب']],
            ['المدينة', complaint['المدينة']],
            ['رقم الهاتف', complaint['رقم الهاتف']],
            ['رقم التتبع', complaint['رقم التتبع']],
            ['النوع', complaint['النوع']],
            ['الفئة', complaint['الفئة']],
            ['الأولوية', complaint['الأولوية']],
            ['الحالة', complaint['الحالة']],
            ['الوصف', complaint['الوصف']],
            ['المسؤول', complaint['المسؤول']],
            ['ملاحظات', complaint['ملاحظات']],
        ];

        body.innerHTML = fields.map(([label, value]) => `
            <div class="ma-detail-row">
                <div class="ma-detail-label">${label}</div>
                <div class="ma-detail-value">${value || '—'}</div>
            </div>
        `).join('');

        modal.style.display = 'flex';
    }

    function closeModal() {
        const modal = el('complaint-modal');
        if (modal) modal.style.display = 'none';
    }

    // ───── Settings Page ─────

    function initSettings() {
        document.querySelectorAll('.ma-btn-test').forEach(btn => {
            btn.addEventListener('click', function () {
                const service = this.getAttribute('data-service');
                const resultSpan = el('test-' + service);

                this.disabled = true;
                this.textContent = '⏳ جاري الاختبار...';

                apiFetch('test-connection', {
                    method: 'POST',
                    body: JSON.stringify({ service: service }),
                }).then(res => {
                    if (res.success) {
                        resultSpan.textContent = '✅ الاتصال ناجح';
                        resultSpan.className = 'ma-test-result ma-test-success';
                    } else {
                        resultSpan.textContent = '❌ فشل الاتصال';
                        resultSpan.className = 'ma-test-result ma-test-fail';
                    }
                }).catch(() => {
                    resultSpan.textContent = '❌ خطأ في الاتصال';
                    resultSpan.className = 'ma-test-result ma-test-fail';
                }).finally(() => {
                    btn.disabled = false;
                    btn.textContent = '🔌 اختبار الاتصال';
                });
            });
        });
    }

    // ───── Auto-refresh ─────

    function startAutoRefresh() {
        if (refreshInterval) clearInterval(refreshInterval);
        refreshInterval = setInterval(function () {
            if (el('kpi-total')) {
                loadDashboardData();
            } else if (el('complaints-table')) {
                loadComplaints();
            }
        }, REFRESH_MINUTES * 60 * 1000);
    }

    // ───── Init ─────

    document.addEventListener('DOMContentLoaded', function () {
        initDashboard();
        initComplaints();
        initSettings();
    });
})();
