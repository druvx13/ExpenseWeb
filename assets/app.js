const API_URL = 'api.php';

const COLORS = [
    '#38bdf8', '#a855f7', '#f97316', '#22c55e', '#eab308',
    '#ec4899', '#f97373', '#4ade80', '#2dd4bf', '#60a5fa'
];

function $(id) {
    return document.getElementById(id);
}

function showPanel(panelId) {
    const panels = document.querySelectorAll('.panel');
    panels.forEach(p => p.classList.remove('active'));
    $(panelId).classList.add('active');
}

function setActiveNav(id) {
    document.querySelectorAll('.nav-btn').forEach(btn => btn.classList.remove('active'));
    $(id).classList.add('active');
}

async function apiRequest(action, method = 'GET', body = null) {
    const options = {
        method,
        headers: {
            'Accept': 'application/json'
        }
    };
    if (body) {
        options.headers['Content-Type'] = 'application/json';
        options.body = JSON.stringify(body);
    }
    const url = method === 'GET'
        ? `${API_URL}?action=${encodeURIComponent(action)}&` + (body ? new URLSearchParams(body) : '')
        : `${API_URL}?action=${encodeURIComponent(action)}`;
    const res = await fetch(url, options);
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
        throw { status: res.status, data };
    }
    return data;
}

function setMessage(el, text, type) {
    el.textContent = text || '';
    el.classList.remove('error', 'success');
    if (type) el.classList.add(type);
}

/* Expense form */

function initExpenseForm() {
    const form = $('expenseForm');
    const msgEl = $('expenseMessage');

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        setMessage(msgEl, '', null);

        const amount = $('amount').value;
        const category = $('category').value.trim();
        const date = $('date').value || null;
        const currency = $('currency').value.trim().toUpperCase() || null;
        const note = $('note').value.trim();

        try {
            await apiRequest('log_expense', 'POST', {
                amount,
                category,
                date,
                currency,
                note
            });
            form.reset();
            $('date').value = '';
            setMessage(msgEl, 'Expense saved', 'success');
        } catch (err) {
            let txt = 'Error saving expense';
            if (err.data && err.data.errors) {
                const parts = Object.values(err.data.errors);
                if (parts.length) {
                    txt = parts.join('. ');
                }
            }
            setMessage(msgEl, txt, 'error');
        }
    });
}

/* Settings */

async function loadSettings() {
    try {
        const data = await apiRequest('get_settings', 'GET');
        const curr = data.default_currency || 'USD';
        $('defaultCurrency').value = curr;
        $('dashboardCurrency').value = curr;
        $('currency').placeholder = curr;
    } catch (e) {
        // ignore
    }
}

function initSettings() {
    $('saveSettingsBtn').addEventListener('click', async () => {
        const curr = $('defaultCurrency').value.trim().toUpperCase();
        if (!curr) return;
        try {
            await apiRequest('update_settings', 'POST', { default_currency: curr });
            $('dashboardCurrency').value = curr;
            $('currency').placeholder = curr;
        } catch (e) {
            // ignore errors here
        }
    });
}

/* Dashboard */

function drawPieChart(svg, data) {
    while (svg.firstChild) svg.removeChild(svg.firstChild);
    const total = data.reduce((sum, d) => sum + d.amount, 0);
    if (total <= 0) return;

    const isMobile = window.innerWidth <= 768;
    const items = isMobile ? data.slice(0, 5) : data;

    const centerX = 100;
    const centerY = 100;
    const radius = 70;
    let startAngle = -Math.PI / 2;

    items.forEach((item, i) => {
        const value = item.amount;
        const angle = (value / total) * Math.PI * 2;
        const endAngle = startAngle + angle;

        const x1 = centerX + radius * Math.cos(startAngle);
        const y1 = centerY + radius * Math.sin(startAngle);
        const x2 = centerX + radius * Math.cos(endAngle);
        const y2 = centerY + radius * Math.sin(endAngle);
        const largeArc = angle > Math.PI ? 1 : 0;

        const pathData = [
            `M ${centerX} ${centerY}`,
            `L ${x1} ${y1}`,
            `A ${radius} ${radius} 0 ${largeArc} 1 ${x2} ${y2}`,
            'Z'
        ].join(' ');

        const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        path.setAttribute('d', pathData);
        path.setAttribute('fill', COLORS[i % COLORS.length]);
        path.setAttribute('stroke', '#020617');
        path.setAttribute('stroke-width', '1');
        svg.appendChild(path);

        startAngle = endAngle;
    });

    const hole = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
    hole.setAttribute('cx', centerX);
    hole.setAttribute('cy', centerY);
    hole.setAttribute('r', 35);
    hole.setAttribute('fill', '#020617');
    svg.appendChild(hole);
}

function drawLineChart(svg, data) {
    while (svg.firstChild) svg.removeChild(svg.firstChild);
    if (!data.length) return;

    const padding = { left: 30, right: 10, top: 10, bottom: 20 };
    const width = 300;
    const height = 200;
    const innerWidth = width - padding.left - padding.right;
    const innerHeight = height - padding.top - padding.bottom;

    const xs = data.map((_, i) => i);
    const ys = data.map(d => d.amount);
    const maxY = Math.max(...ys, 1);
    const minY = 0;

    const xScale = (idx) => padding.left + (innerWidth * (data.length === 1 ? 0.5 : idx / (data.length - 1)));
    const yScale = (val) => padding.top + innerHeight * (1 - (val - minY) / (maxY - minY));

    const pathEl = document.createElementNS('http://www.w3.org/2000/svg', 'path');
    const dParts = data.map((d, i) => {
        const x = xScale(i);
        const y = yScale(d.amount);
        return `${i === 0 ? 'M' : 'L'} ${x} ${y}`;
    });
    pathEl.setAttribute('d', dParts.join(' '));
    pathEl.setAttribute('fill', 'none');
    pathEl.setAttribute('stroke', '#38bdf8');
    pathEl.setAttribute('stroke-width', '2');
    svg.appendChild(pathEl);

    data.forEach((d, i) => {
        const x = xScale(i);
        const y = yScale(d.amount);
        const dot = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
        dot.setAttribute('cx', x);
        dot.setAttribute('cy', y);
        dot.setAttribute('r', 3);
        dot.setAttribute('fill', '#38bdf8');
        svg.appendChild(dot);
    });

    const axisX = document.createElementNS('http://www.w3.org/2000/svg', 'line');
    axisX.setAttribute('x1', padding.left);
    axisX.setAttribute('y1', height - padding.bottom);
    axisX.setAttribute('x2', width - padding.right);
    axisX.setAttribute('y2', height - padding.bottom);
    axisX.setAttribute('stroke', '#1e293b');
    axisX.setAttribute('stroke-width', '1');
    svg.appendChild(axisX);

    const axisY = document.createElementNS('http://www.w3.org/2000/svg', 'line');
    axisY.setAttribute('x1', padding.left);
    axisY.setAttribute('y1', padding.top);
    axisY.setAttribute('x2', padding.left);
    axisY.setAttribute('y2', height - padding.bottom);
    axisY.setAttribute('stroke', '#1e293b');
    axisY.setAttribute('stroke-width', '1');
    svg.appendChild(axisY);
}

function updateLegend(listEl, data) {
    listEl.innerHTML = '';
    const isMobile = window.innerWidth <= 768;
    const items = isMobile ? data.slice(0, 5) : data;

    items.forEach((item, i) => {
        if (item.percentage < 5 && isMobile) return;
        const li = document.createElement('li');
        li.className = 'legend-item';

        const color = document.createElement('span');
        color.className = 'legend-color';
        color.style.background = COLORS[i % COLORS.length];

        const text = document.createElement('span');
        text.textContent = `${item.category} (${item.percentage.toFixed(1)}%)`;

        li.appendChild(color);
        li.appendChild(text);
        listEl.appendChild(li);
    });
}

async function loadDashboard() {
    const period = $('periodSelect').value;
    const currency = $('dashboardCurrency').value.trim().toUpperCase();

    try {
        const data = await apiRequest('get_dashboard', 'GET', {
            period,
            currency
        });

        $('totalAmount').textContent = `${data.total.toFixed(2)} ${data.currency}`;

        const changeEl = $('changeText');
        let changeLabel = 'N/A';
        changeEl.classList.remove('change-positive', 'change-negative');

        if (data.comparisons && data.comparisons.change !== null && data.comparisons.change !== undefined) {
            const raw = data.comparisons.change;
            const num = parseFloat(raw);
            const arrow = num >= 0 ? '↑' : '↓';
            const cls = num >= 0 ? 'change-positive' : 'change-negative';
            changeLabel = `${arrow}${Math.abs(num).toFixed(1)}% vs previous`;
            changeEl.classList.add(cls);
        }

        changeEl.textContent = changeLabel;

        const pieSvg = $('categoryPie');
        drawPieChart(pieSvg, data.by_category || []);

        const legend = $('categoryLegend');
        updateLegend(legend, data.by_category || []);

        const lineSvg = $('dailyLine');
        drawLineChart(lineSvg, data.daily_trend || []);
    } catch (e) {
        $('totalAmount').textContent = '0.00';
        $('changeText').textContent = 'Error';
        $('changeText').classList.remove('change-positive', 'change-negative');
    }
}

/* Navigation */

function initNav() {
    $('navLog').addEventListener('click', () => {
        showPanel('logSection');
        setActiveNav('navLog');
    });
    $('navDashboard').addEventListener('click', () => {
        showPanel('dashboardSection');
        setActiveNav('navDashboard');
        loadDashboard();
    });
}

/* Init */

document.addEventListener('DOMContentLoaded', () => {
    initNav();
    initExpenseForm();
    initSettings();
    loadSettings();
    loadDashboard();
    window.addEventListener('resize', () => {
        loadDashboard();
    });
});
