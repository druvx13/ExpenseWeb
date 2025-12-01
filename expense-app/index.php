<?php require_once __DIR__ . '/db.php'; ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Expense Logger & Analytics</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="app-container">
    <header class="app-header">
        <h1>Expense Tracker</h1>
        <div class="settings">
            <label for="defaultCurrency">Default currency</label>
            <input type="text" id="defaultCurrency" maxlength="3" placeholder="USD">
            <button id="saveSettingsBtn" class="btn btn-sm">Save</button>
        </div>
    </header>

    <main class="app-main">
        <section id="logSection" class="panel active">
            <h2>Log Expense</h2>
            <form id="expenseForm" class="form">
                <div class="field">
                    <label for="amount">Amount</label>
                    <input type="number" id="amount" step="0.01" min="0.01" required>
                </div>
                <div class="field">
                    <label for="category">Category</label>
                    <input type="text" id="category" placeholder="Food, Transport, Coffee" required>
                </div>
                <div class="field">
                    <label for="date">Date</label>
                    <input type="date" id="date">
                </div>
                <div class="field">
                    <label for="currency">Currency (ISO 4217)</label>
                    <input type="text" id="currency" maxlength="3" placeholder="USD">
                </div>
                <div class="field">
                    <label for="note">Note</label>
                    <textarea id="note" rows="2" placeholder="Optional"></textarea>
                </div>
                <button type="submit" class="btn primary">Save Expense</button>
            </form>
            <div id="expenseMessage" class="message"></div>
        </section>

        <section id="dashboardSection" class="panel">
            <h2>Dashboard</h2>
            <div class="dashboard-controls">
                <div class="field-inline">
                    <label for="periodSelect">Period</label>
                    <select id="periodSelect">
                        <option value="today">Today</option>
                        <option value="week">This week</option>
                        <option value="month" selected>This month</option>
                        <option value="year">This year</option>
                    </select>
                </div>
                <div class="field-inline">
                    <label for="dashboardCurrency">Currency</label>
                    <input type="text" id="dashboardCurrency" maxlength="3" placeholder="USD">
                </div>
                <button id="refreshDashboardBtn" class="btn">Refresh</button>
            </div>

            <div id="dashboardSummary" class="summary">
                <div class="summary-total">
                    <span>Total</span>
                    <span id="totalAmount">0.00</span>
                </div>
                <div class="summary-change">
                    <span>Change vs previous</span>
                    <span id="changeText">N/A</span>
                </div>
            </div>

            <div class="charts">
                <div class="chart-block">
                    <h3>By Category</h3>
                    <svg id="categoryPie" class="chart" viewBox="0 0 200 200"></svg>
                    <ul id="categoryLegend" class="legend"></ul>
                </div>
                <div class="chart-block">
                    <h3>Daily Trend</h3>
                    <svg id="dailyLine" class="chart" viewBox="0 0 300 200"></svg>
                </div>
            </div>
        </section>
    </main>

    <nav class="bottom-nav">
        <button id="navLog" class="nav-btn active">Log</button>
        <button id="navDashboard" class="nav-btn">Dashboard</button>
    </nav>
</div>

<script src="assets/app.js"></script>
</body>
</html>
