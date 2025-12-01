<?php
header('Content-Type: application/json');

require_once __DIR__ . '/db.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? $_POST['action'] ?? null;

if ($method === 'OPTIONS') {
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    exit;
}

header('Access-Control-Allow-Origin: *');

function read_json_body(): array {
    $raw = file_get_contents('php://input');
    if (!$raw) return [];
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function respond(int $status, $data) {
    http_response_code($status);
    echo json_encode($data);
    exit;
}

function is_valid_currency($code): bool {
    return is_string($code) && preg_match('/^[A-Z]{3}$/', strtoupper($code));
}

function validate_date_within_range(?string $date): ?string {
    if (!$date) return null;
    $d = DateTime::createFromFormat('Y-m-d', $date);
    if (!$d || $d->format('Y-m-d') !== $date) {
        return null;
    }
    $now = new DateTime('today');
    $min = (clone $now)->modify('-2 years');
    $max = (clone $now)->modify('+2 years');
    if ($d < $min || $d > $max) {
        return null;
    }
    return $d->format('Y-m-d');
}

function get_exchange_rate(string $from, string $to, string $date): float {
    if ($from === $to) {
        return 1.0;
    }

    $pdo = get_pdo();
    $stmt = $pdo->prepare("
        SELECT rate FROM exchange_rates
        WHERE base_currency = :base AND target_currency = :target AND rate_date = :date
        LIMIT 1
    ");
    $stmt->execute([
        ':base' => $from,
        ':target' => $to,
        ':date' => $date,
    ]);
    $row = $stmt->fetch();
    if ($row) {
        return (float)$row['rate'];
    }

    $rate = fetch_exchange_rate_from_api($from, $to, $date);
    if ($rate !== null) {
        $insert = $pdo->prepare("
            INSERT INTO exchange_rates (base_currency, target_currency, rate, rate_date)
            VALUES (:base, :target, :rate, :date)
            ON DUPLICATE KEY UPDATE rate = VALUES(rate)
        ");
        $insert->execute([
            ':base' => $from,
            ':target' => $to,
            ':rate' => $rate,
            ':date' => $date,
        ]);
        return $rate;
    }

    return 1.0;
}

function fetch_exchange_rate_from_api(string $from, string $to, string $date): ?float {
    $dateObj = DateTime::createFromFormat('Y-m-d', $date);
    if (!$dateObj) {
        $dateObj = new DateTime('today');
    }
    $dateStr = $dateObj->format('Y-m-d');

    $url = EXCHANGE_RATE_API_BASE . $dateStr . '?from=' . urlencode($from) . '&to=' . urlencode($to);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 5,
    ]);
    $response = curl_exec($ch);
    if ($response === false) {
        curl_close($ch);
        return null;
    }
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code !== 200) {
        return null;
    }

    $data = json_decode($response, true);
    if (!is_array($data) || !isset($data['rates'][$to])) {
        return null;
    }

    return (float)$data['rates'][$to];
}

function handle_log_expense() {
    global $method;
    if ($method !== 'POST') {
        respond(405, ['error' => 'Method not allowed']);
    }

    $input = read_json_body();
    $amount = $input['amount'] ?? null;
    $category = trim($input['category'] ?? '');
    $date = $input['date'] ?? null;
    $note = trim($input['note'] ?? '');
    $currency = strtoupper($input['currency'] ?? '');

    $errors = [];

    if (!is_numeric($amount)) {
        $errors['amount'] = 'Amount must be numeric';
    } else {
        $amount = (float)$amount;
        if ($amount <= 0) {
            $errors['amount'] = 'Amount must be positive';
        } elseif ($amount < 0.01 || $amount > 1000000) {
            $errors['amount'] = 'Amount must be between 0.01 and 1,000,000';
        }
    }

    if ($category === '') {
        $errors['category'] = 'Category required';
    }

    $validatedDate = validate_date_within_range($date);
    if ($validatedDate === null) {
        $validatedDate = (new DateTime('today'))->format('Y-m-d');
    }
    $date = $validatedDate;

    if ($currency === '' || !is_valid_currency($currency)) {
        $currency = get_default_currency();
    }

    if (!empty($errors)) {
        respond(400, ['errors' => $errors]);
    }

    $pdo = get_pdo();
    $stmt = $pdo->prepare("
        INSERT INTO expenses (amount, category, date, note, currency)
        VALUES (:amount, :category, :date, :note, :currency)
    ");
    $stmt->execute([
        ':amount' => $amount,
        ':category' => $category,
        ':date' => $date,
        ':note' => $note,
        ':currency' => $currency,
    ]);

    respond(201, ['message' => 'Expense logged']);
}

function get_period_bounds(string $period): array {
    $today = new DateTime('today');
    $start = clone $today;
    $end = clone $today;

    switch ($period) {
        case 'today':
            break;
        case 'week':
            $start->modify('monday this week');
            break;
        case 'month':
            $start->modify('first day of this month');
            break;
        case 'year':
        default:
            $start->setDate((int)$today->format('Y'), 1, 1);
            break;
    }

    return [$start, $end];
}

function calc_previous_period(DateTime $start, DateTime $end): array {
    $lengthDays = (int)$start->diff($end)->format('%a') + 1;
    $prevEnd = (clone $start)->modify('-1 day');
    $prevStart = (clone $prevEnd)->modify('-' . ($lengthDays - 1) . ' days');
    return [$prevStart, $prevEnd];
}

function calc_percent_change(float $current, float $previous): ?string {
    if ($previous == 0.0) {
        return null;
    }
    $change = (($current - $previous) / $previous) * 100;
    $sign = $change >= 0 ? '+' : '';
    return $sign . round($change, 1) . '%';
}

function handle_get_dashboard() {
    global $method;
    if ($method !== 'GET') {
        respond(405, ['error' => 'Method not allowed']);
    }

    $period = $_GET['period'] ?? 'month';
    if (!in_array($period, ['today', 'week', 'month', 'year'], true)) {
        $period = 'month';
    }

    $requestedCurrency = strtoupper($_GET['currency'] ?? '');
    if ($requestedCurrency === '' || !is_valid_currency($requestedCurrency)) {
        $requestedCurrency = get_default_currency();
    }

    [$start, $end] = get_period_bounds($period);
    $startStr = $start->format('Y-m-d');
    $endStr = $end->format('Y-m-d');

    $pdo = get_pdo();
    $stmt = $pdo->prepare("
        SELECT amount, category, date, currency
        FROM expenses
        WHERE date BETWEEN :start AND :end
        ORDER BY date ASC
    ");
    $stmt->execute([
        ':start' => $startStr,
        ':end' => $endStr,
    ]);
    $rows = $stmt->fetchAll();

    $expenses = [];
    foreach ($rows as $row) {
        $amount = (float)$row['amount'];
        $date = $row['date'];
        $category = $row['category'];
        $currency = $row['currency'];

        $rate = get_exchange_rate($currency, $requestedCurrency, $date);
        $amountConverted = $amount * $rate;

        $expenses[] = [
            'amount' => $amountConverted,
            'category' => $category,
            'date' => $date,
        ];
    }

    $total = 0.0;
    $byCategory = [];
    $dailyTrend = [];

    foreach ($expenses as $e) {
        $total += $e['amount'];

        if (!isset($byCategory[$e['category']])) {
            $byCategory[$e['category']] = 0.0;
        }
        $byCategory[$e['category']] += $e['amount'];

        if (!isset($dailyTrend[$e['date']])) {
            $dailyTrend[$e['date']] = 0.0;
        }
        $dailyTrend[$e['date']] += $e['amount'];
    }

    $byCategoryArr = [];
    foreach ($byCategory as $cat => $amt) {
        $percentage = $total > 0 ? ($amt / $total) * 100 : 0;
        $byCategoryArr[] = [
            'category' => $cat,
            'amount' => round($amt, 2),
            'percentage' => round($percentage, 1),
        ];
    }

    usort($byCategoryArr, function ($a, $b) {
        return $b['amount'] <=> $a['amount'];
    });

    $dailyTrendArr = [];
    ksort($dailyTrend);
    foreach ($dailyTrend as $date => $amt) {
        $dailyTrendArr[] = [
            'date' => $date,
            'amount' => round($amt, 2),
        ];
    }

    [$prevStart, $prevEnd] = calc_previous_period($start, $end);
    $prevStmt = $pdo->prepare("
        SELECT amount, date, currency
        FROM expenses
        WHERE date BETWEEN :start AND :end
    ");
    $prevStmt->execute([
        ':start' => $prevStart->format('Y-m-d'),
        ':end' => $prevEnd->format('Y-m-d'),
    ]);
    $prevRows = $prevStmt->fetchAll();

    $prevTotal = 0.0;
    foreach ($prevRows as $row) {
        $amount = (float)$row['amount'];
        $date = $row['date'];
        $currency = $row['currency'];
        $rate = get_exchange_rate($currency, $requestedCurrency, $date);
        $prevTotal += $amount * $rate;
    }

    $changeStr = calc_percent_change($total, $prevTotal);

    $result = [
        'total' => round($total, 2),
        'currency' => $requestedCurrency,
        'by_category' => $byCategoryArr,
        'daily_trend' => $dailyTrendArr,
        'comparisons' => [
            'previous_period' => round($prevTotal, 2),
            'change' => $changeStr,
        ],
    ];

    respond(200, $result);
}

function handle_get_settings() {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        respond(405, ['error' => 'Method not allowed']);
    }
    $default = get_default_currency();
    respond(200, ['default_currency' => $default]);
}

function handle_update_settings() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        respond(405, ['error' => 'Method not allowed']);
    }

    $input = read_json_body();
    $currency = strtoupper($input['default_currency'] ?? '');

    if (!is_valid_currency($currency)) {
        respond(400, ['error' => 'Invalid currency code']);
    }

    $pdo = get_pdo();
    $stmt = $pdo->prepare("
        INSERT INTO settings (id, default_currency)
        VALUES (1, :curr)
        ON DUPLICATE KEY UPDATE default_currency = VALUES(default_currency)
    ");
    $stmt->execute([':curr' => $currency]);

    respond(200, ['message' => 'Settings updated', 'default_currency' => $currency]);
}

// Router
switch ($action) {
    case 'log_expense':
        handle_log_expense();
        break;
    case 'get_dashboard':
        handle_get_dashboard();
        break;
    case 'get_settings':
        handle_get_settings();
        break;
    case 'update_settings':
        handle_update_settings();
        break;
    default:
        respond(400, ['error' => 'Unknown action']);
}
