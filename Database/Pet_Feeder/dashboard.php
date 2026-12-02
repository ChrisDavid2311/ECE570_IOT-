<?php
declare(strict_types=1);

// Dashboard dates and statistics use the project's local time zone.
date_default_timezone_set('America/Los_Angeles');
header('Cache-Control: no-store');

function h(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => true,
    'httponly' => true,
    'samesite' => 'Strict',
]);
session_start();
if (!isset($_SESSION['dashboard_csrf'])) {
    $_SESSION['dashboard_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = (string)$_SESSION['dashboard_csrf'];

function callGemini(string $apiKey, array $events): string {
    if (!function_exists('curl_init')) {
        throw new RuntimeException('PHP cURL is unavailable.');
    }

    $latest = $events[0];
    $previous = array_slice($events, 1);
    $previousCount = count($previous);
    $averageDuration = array_sum(array_column($previous, 'duration_s')) / $previousCount;
    $averageGrams = array_sum(array_column($previous, 'ATE_g')) / $previousCount;
    $previousGrams = array_sum(array_column($previous, 'ATE_g'));
    $previousSeconds = array_sum(array_column($previous, 'duration_s'));
    $averageSpeed = $previousSeconds > 0 ? $previousGrams / $previousSeconds : 0.0;
    $latestSpeed = $latest['duration_s'] > 0 ? $latest['ATE_g'] / $latest['duration_s'] : 0.0;

    $eventSummary = [];
    foreach ($events as $event) {
        $eventSummary[] = [
            'time' => $event['local_time'],
            'duration_s' => $event['duration_s'],
            'ATE_g' => $event['ATE_g'],
            'speed_g_per_sec' => $event['duration_s'] > 0 ? round($event['ATE_g'] / $event['duration_s'], 3) : 0.0,
        ];
    }
    $input = "Analyze the latest pet feeding event against the previous feeding events.
" .
        "Latest event: " . json_encode([
            'duration_s' => $latest['duration_s'],
            'ATE_g' => $latest['ATE_g'],
            'speed_g_per_sec' => round($latestSpeed, 3),
        ], JSON_UNESCAPED_SLASHES) . "
" .
        "Previous-event averages: " . json_encode([
            'count' => $previousCount,
            'duration_s' => round($averageDuration, 2),
            'ATE_g' => round($averageGrams, 2),
            'speed_g_per_sec' => round($averageSpeed, 3),
        ], JSON_UNESCAPED_SLASHES) . "
" .
        "Feeding records (newest first): " . json_encode($eventSummary, JSON_UNESCAPED_SLASHES);

    $requestBody = [
        'model' => 'gemini-3.5-flash-lite',
        'store' => false,
        'system_instruction' => 'You analyze pet feeding event measurements for an educational monitoring project. Compare the latest event with the calculated averages from earlier events. State whether the measurements look broadly similar or notably different, and explain the changes in duration, grams, and grams per second using the supplied numbers. Mention patterns only when supported by the supplied records. Use plain, concise language in at most 80 words and 2-4 sentences. Do not diagnose illness or claim the data proves a health problem; say that unusual data may warrant observation and that a veterinarian is the right person for health concerns.',
        'input' => $input,
        'generation_config' => [
            'max_output_tokens' => 250,
            'thinking_level' => 'minimal',
        ],
    ];

    $encodedBody = json_encode($requestBody, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $rawResponse = false;
    $curlError = '';
    $httpStatus = 0;
    // Gemini can briefly return 503 during capacity spikes. Retry twice with
    // randomized exponential backoff; never retry indefinitely.
    for ($attempt = 0; $attempt < 3; $attempt++) {
        $ch = curl_init('https://generativelanguage.googleapis.com/v1beta/interactions');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $encodedBody,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'x-goog-api-key: ' . $apiKey,
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT => 20,
        ]);
        $rawResponse = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpStatus = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpStatus !== 503 || $attempt === 2) {
            break;
        }
        usleep(random_int(500, 1500) * 1000 * (2 ** $attempt));
    }

    if ($rawResponse === false) {
        throw new RuntimeException('Gemini network request failed: ' . $curlError);
    }
    if ($httpStatus < 200 || $httpStatus >= 300) {
        throw new RuntimeException('Gemini returned HTTP ' . $httpStatus . '.');
    }
    $response = json_decode($rawResponse, true);
    if (!is_array($response) || ($response['status'] ?? '') !== 'completed') {
        throw new RuntimeException('Gemini returned an incomplete response.');
    }
    $text = '';
    foreach (($response['steps'] ?? []) as $step) {
        if (($step['type'] ?? '') !== 'model_output') {
            continue;
        }
        foreach (($step['content'] ?? []) as $part) {
            if (($part['type'] ?? '') === 'text' && isset($part['text'])) {
                $text .= $part['text'];
            }
        }
    }
    $text = trim($text);
    if ($text === '') {
        throw new RuntimeException('Gemini returned no analysis text.');
    }
    return $text;
}

$configPath = '/home/u902368618/domains/chrisdavid2311.com/config.php';
$config = [];
$errorMessage = '';
$chartLabels = [];
$chartGrams = [];
$chartDurations = [];
$recentRows = [];
$todayGrams = 0.0;
$todaySeconds = 0;
$sevenDayGrams = 0.0;
$sevenDaySeconds = 0;
$daysInWindow = 7;
$analysisText = '';
$analysisMessage = '';

try {
    if (!is_file($configPath)) {
        throw new RuntimeException('Server configuration is missing.');
    }
    $config = require $configPath;
    $pdo = new PDO(
        'mysql:host=' . $config['db_host'] . ';dbname=' . $config['db_name'] . ';charset=utf8mb4',
        $config['db_user'],
        $config['db_pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
    );
    // Read MySQL TIMESTAMP values consistently, then convert to Los Angeles time in PHP.
    $pdo->exec("SET time_zone = '+00:00'");

    $localNow = new DateTimeImmutable('now', new DateTimeZone('America/Los_Angeles'));
    $todayStart = $localNow->setTime(0, 0, 0);
    $windowStart = $todayStart->modify('-6 days');
    $tomorrowStart = $todayStart->modify('+1 day');
    $utc = new DateTimeZone('UTC');
    $windowStartUtc = $windowStart->setTimezone($utc)->format('Y-m-d H:i:s');
    $tomorrowStartUtc = $tomorrowStart->setTimezone($utc)->format('Y-m-d H:i:s');

    $stmt = $pdo->prepare(
        'SELECT event_id, `timestamp`, duration_s, ATE_g, code
         FROM FeedingEvents
         WHERE `timestamp` >= :start_utc AND `timestamp` < :end_utc
         ORDER BY `timestamp` ASC, event_id ASC'
    );
    $stmt->execute(['start_utc' => $windowStartUtc, 'end_utc' => $tomorrowStartUtc]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $dailyTotals = [];
    for ($i = 0; $i < $daysInWindow; $i++) {
        $day = $windowStart->modify('+' . $i . ' days')->format('Y-m-d');
        $dailyTotals[$day] = 0.0;
    }

    foreach ($rows as $row) {
        $eventTimeUtc = new DateTimeImmutable($row['timestamp'], $utc);
        $eventTimeLocal = $eventTimeUtc->setTimezone(new DateTimeZone('America/Los_Angeles'));
        $row['local_time'] = $eventTimeLocal->format('M j, Y g:i:s A');
        $recentRows[] = $row;

        if ((int)$row['code'] !== 1) {
            continue;
        }
        $grams = (float)$row['ATE_g'];
        $seconds = max(0, (int)$row['duration_s']);
        $sevenDayGrams += $grams;
        $sevenDaySeconds += $seconds;
        $dateKey = $eventTimeLocal->format('Y-m-d');
        if (isset($dailyTotals[$dateKey])) {
            $dailyTotals[$dateKey] += $grams;
        }
        if ($eventTimeLocal >= $todayStart && $eventTimeLocal < $tomorrowStart) {
            $todayGrams += $grams;
            $todaySeconds += $seconds;
        }
        $chartLabels[] = $eventTimeLocal->format('M j, g:i A');
        $chartGrams[] = $grams;
        $chartDurations[] = $seconds;
    }
    $averageDailyGrams = array_sum($dailyTotals) / $daysInWindow;
    $todaySpeed = $todaySeconds > 0 ? $todayGrams / $todaySeconds : 0.0;
    $averageSpeed = $sevenDaySeconds > 0 ? $sevenDayGrams / $sevenDaySeconds : 0.0;
} catch (Throwable $e) {
    error_log('Pet feeding dashboard failed: ' . $e->getMessage());
    $errorMessage = 'The dashboard could not load its data. Please check the server configuration and try again.';
    $averageDailyGrams = 0.0;
    $todaySpeed = 0.0;
    $averageSpeed = 0.0;
}


if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'analyze') {
    $postedCsrf = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedCsrf)) {
        $analysisMessage = 'Please refresh the page and try the analysis again.';
    } elseif (isset($_SESSION['last_gemini_request']) && (time() - (int)$_SESSION['last_gemini_request']) < 20) {
        $analysisMessage = 'Please wait a few seconds before requesting another analysis.';
    } elseif (empty($config['gemini_api_key'])) {
        $analysisMessage = 'AI analysis is currently unavailable. Please try again.';
        error_log('Gemini analysis unavailable: API key is not configured.');
    } else {
        try {
            $stmt = $pdo->query(
                'SELECT `timestamp`, duration_s, ATE_g
                 FROM FeedingEvents
                 WHERE code = 1
                 ORDER BY `timestamp` DESC, event_id DESC
                 LIMIT 20'
            );
            $analysisEvents = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $utc = new DateTimeZone('UTC');
            $localZone = new DateTimeZone('America/Los_Angeles');
            foreach ($analysisEvents as &$event) {
                $event['duration_s'] = max(0, (int)$event['duration_s']);
                $event['ATE_g'] = (float)$event['ATE_g'];
                $event['local_time'] = (new DateTimeImmutable($event['timestamp'], $utc))
                    ->setTimezone($localZone)->format('M j, Y g:i A');
            }
            unset($event);

            if (count($analysisEvents) < 2) {
                $analysisMessage = 'Add at least two ATE events to compare the latest feeding with previous measurements.';
            } else {
                $_SESSION['last_gemini_request'] = time();
                $analysisText = callGemini((string)$config['gemini_api_key'], $analysisEvents);
            }
        } catch (Throwable $e) {
            error_log('Gemini analysis failed: ' . $e->getMessage());
            $analysisMessage = 'AI analysis is currently unavailable. Please try again.';
        }
    }
}

$chartLabelsJson = json_encode($chartLabels, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
$chartGramsJson = json_encode($chartGrams, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
$chartDurationsJson = json_encode($chartDurations, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <?php if ($_SERVER['REQUEST_METHOD'] !== 'POST'): ?><meta http-equiv="refresh" content="60"><?php endif; ?>
  <title>Smart Pet Feeder | Feeding Dashboard</title>
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <style>
    :root { color-scheme: light; --ink:#20302a; --muted:#66756e; --green:#235b46; --mint:#eaf4ee; --line:#e2e9e4; --card:#fff; }
    * { box-sizing:border-box; }
    body { margin:0; background:#f4f7f4; color:var(--ink); font-family:system-ui,-apple-system,"Segoe UI",sans-serif; }
    header { background:linear-gradient(120deg,#173e32,#34775a); color:white; padding:28px max(22px,calc((100% - 1120px)/2)); }
    header p { margin:6px 0 0; color:#d9eee1; }
    main { max-width:1120px; margin:24px auto; padding:0 18px 42px; }
    .topline { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:18px; }
    .muted { color:var(--muted); }
    .cards { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:14px; }
    .card,.panel { background:var(--card); border:1px solid var(--line); border-radius:14px; box-shadow:0 5px 18px #1836260a; }
    .card { padding:18px; }
    .card .label { color:var(--muted); font-size:.9rem; }
    .card .value { margin-top:8px; font-size:1.8rem; font-weight:700; color:var(--green); }
    .unit { font-size:.9rem; font-weight:500; color:var(--muted); }
    .charts { display:grid; grid-template-columns:1fr 1fr; gap:16px; margin-top:18px; }
    .panel { padding:18px; min-width:0; }
    .panel h2 { font-size:1.08rem; margin:0 0 14px; }
    .chart-wrap { height:280px; }
    .table-wrap { overflow-x:auto; }
    table { border-collapse:collapse; width:100%; font-size:.92rem; }
    th,td { padding:11px 10px; text-align:left; border-bottom:1px solid var(--line); white-space:nowrap; }
    th { color:var(--muted); font-weight:600; }
    .badge { display:inline-block; border-radius:999px; padding:4px 9px; background:var(--mint); color:var(--green); font-size:.8rem; font-weight:700; }
    .badge.refill { background:#fff2dd; color:#8a5a00; }
    .notice { padding:14px 16px; border-radius:10px; background:#fff2e8; color:#7b3f12; margin-bottom:16px; }
    .analysis { padding:16px; border-radius:12px; background:#eef5ff; border:1px solid #d7e5fa; margin:16px 0 0; line-height:1.55; }
    .analysis h2 { margin:0 0 8px; font-size:1.08rem; }
    .analysis p { margin:0; white-space:pre-wrap; }
    .chart-actions { display:flex; align-items:center; justify-content:flex-end; gap:10px; margin:16px 0 -4px; }
    button { border:0; border-radius:9px; background:var(--green); color:white; padding:10px 15px; font:inherit; cursor:pointer; }
    @media(max-width:800px) { .cards { grid-template-columns:repeat(2,1fr); } .charts { grid-template-columns:1fr; } }
    @media(max-width:460px) { .cards { grid-template-columns:1fr 1fr; gap:8px; } .card { padding:13px; } .card .value { font-size:1.4rem; } }
  </style>
</head>
<body>
<header>
  <h1 style="margin:0">Smart Pet Feeder</h1>
  <p>Feeding activity and consumption dashboard</p>
</header>
<main>
  <div class="topline">
    <div><strong>Recent activity</strong><div class="muted">Showing the last 7 calendar days · times shown in Los Angeles time</div></div>
    <button type="button" onclick="location.reload()">Refresh now</button>
  </div>
  <?php if ($errorMessage !== ''): ?><div class="notice"><?= h($errorMessage) ?></div><?php endif; ?>
  <section class="cards" aria-label="Feeding statistics">
    <article class="card"><div class="label">Consumption today</div><div class="value"><?= number_format($todayGrams, 1) ?> <span class="unit">g</span></div></article>
    <article class="card"><div class="label">Eating speed today</div><div class="value"><?= number_format($todaySpeed, 2) ?> <span class="unit">g/sec</span></div></article>
    <article class="card"><div class="label">Average daily consumption · 7 days</div><div class="value"><?= number_format($averageDailyGrams, 1) ?> <span class="unit">g/day</span></div></article>
    <article class="card"><div class="label">Average eating speed · 7 days</div><div class="value"><?= number_format($averageSpeed, 2) ?> <span class="unit">g/sec</span></div></article>
  </section>
  <div class="chart-actions">
    <form method="post" action="">
      <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
      <button type="submit" name="action" value="analyze">Analyze with Gemini</button>
    </form>
  </div>
  <?php if ($analysisText !== '' || $analysisMessage !== ''): ?>
    <section class="analysis" aria-live="polite">
      <h2>Gemini feeding analysis</h2>
      <p><?= h($analysisText !== '' ? $analysisText : $analysisMessage) ?></p>
    </section>
  <?php endif; ?>
  <section class="charts" aria-label="Feeding event graphs">
    <article class="panel"><h2>Food consumed per feeding</h2><div class="chart-wrap"><canvas id="gramsChart" aria-label="Grams consumed for each eating event"></canvas></div></article>
    <article class="panel"><h2>Feeding duration</h2><div class="chart-wrap"><canvas id="durationChart" aria-label="Duration in seconds for each eating event"></canvas></div></article>
  </section>
  <section class="panel" style="margin-top:18px">
    <h2>Event records · last 7 days</h2>
    <?php if (!$recentRows): ?><p class="muted">No events recorded in this date range yet.</p><?php else: ?>
    <div class="table-wrap"><table>
      <thead><tr><th>Time</th><th>Event</th><th>Duration</th><th>ATE / refill weight</th><th>Code</th></tr></thead>
      <tbody>
      <?php foreach (array_reverse($recentRows) as $row): $isAte = (int)$row['code'] === 1; ?>
        <tr>
          <td><?= h($row['local_time']) ?></td>
          <td><span class="badge<?= $isAte ? '' : ' refill' ?>"><?= $isAte ? 'ATE' : 'REFILL' ?></span></td>
          <td><?= $isAte ? number_format((int)$row['duration_s']) . ' sec' : '—' ?></td>
          <td><?= number_format((float)$row['ATE_g'], 1) ?> g</td>
          <td><?= (int)$row['code'] ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>
</main>
<script>
const labels = <?= $chartLabelsJson ?: '[]' ?>;
const grams = <?= $chartGramsJson ?: '[]' ?>;
const durations = <?= $chartDurationsJson ?: '[]' ?>;
const commonOptions = {
  responsive: true,
  maintainAspectRatio: false,
  plugins: { legend: { display: false } },
  scales: {
    x: { title: { display: true, text: 'Feeding event time' }, ticks: { maxRotation: 55, minRotation: 25 } },
    y: { beginAtZero: true }
  }
};
if (window.Chart) {
  new Chart(document.getElementById('gramsChart'), {
    type: 'bar', data: { labels, datasets: [{ data: grams, backgroundColor: '#4f9b70', borderRadius: 5 }] },
    options: { ...commonOptions, scales: { ...commonOptions.scales, y: { beginAtZero: true, title: { display: true, text: 'Food consumed (g)' } } } }
  });
  new Chart(document.getElementById('durationChart'), {
    type: 'bar', data: { labels, datasets: [{ data: durations, backgroundColor: '#6f8bd5', borderRadius: 5 }] },
    options: { ...commonOptions, scales: { ...commonOptions.scales, y: { beginAtZero: true, title: { display: true, text: 'Duration (sec)' } } } }
  });
} else {
  document.querySelectorAll('.chart-wrap').forEach(el => el.textContent = 'Charts could not load. Check your internet connection and refresh.');
}
</script>
</body>
</html>
