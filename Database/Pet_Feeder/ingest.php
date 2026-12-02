<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $body): never {
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respond(405, ['ok' => false, 'error' => 'Use POST with JSON data.']);
}

$configPath = '/home/u902368618/domains/chrisdavid2311.com/config.php';
if (!is_file($configPath)) {
    respond(500, ['ok' => false, 'error' => 'Server configuration is missing.']);
}
$config = require $configPath;

// For deployment, require HTTPS so the device token is not sent in clear text.
if (!empty($config['device_token'])) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    if (!$https) {
        respond(400, ['ok' => false, 'error' => 'HTTPS is required.']);
    }
    $provided = $_SERVER['HTTP_X_DEVICE_TOKEN'] ?? '';
    if (!hash_equals((string)$config['device_token'], $provided)) {
        respond(401, ['ok' => false, 'error' => 'Invalid device token.']);
    }
}

$raw = file_get_contents('php://input');
$data = json_decode($raw ?: '', true);
if (!is_array($data)) {
    respond(400, ['ok' => false, 'error' => 'Send a JSON object.']);
}

// Contract: device sends only duration_s, ATE_g, code. Server assigns timestamp.
foreach (['duration_s', 'ATE_g', 'code'] as $field) {
    if (!array_key_exists($field, $data) || !is_numeric($data[$field])) {
        respond(400, ['ok' => false, 'error' => "Missing or invalid field: $field"]);
    }
}
$duration = filter_var($data['duration_s'], FILTER_VALIDATE_INT);
$code = filter_var($data['code'], FILTER_VALIDATE_INT);
$ate = filter_var($data['ATE_g'], FILTER_VALIDATE_FLOAT);
if ($duration === false || $code === false || $ate === false || $ate < 0 || !in_array($code, [-1, 1], true)) {
    respond(400, ['ok' => false, 'error' => 'Values are outside the allowed format.']);
}
if (($code === -1 && $duration !== -1) || ($code === 1 && $duration < 0)) {
    respond(400, ['ok' => false, 'error' => 'Duration does not match event code.']);
}

try {
    $pdo = new PDO(
        'mysql:host=' . $config['db_host'] . ';dbname=' . $config['db_name'] . ';charset=utf8mb4',
        $config['db_user'],
        $config['db_pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
    );
    $stmt = $pdo->prepare('INSERT INTO FeedingEvents (duration_s, ATE_g, code) VALUES (:duration, :ate, :code)');
    $stmt->execute(['duration' => $duration, 'ate' => number_format((float)$ate, 2, '.', ''), 'code' => $code]);
    respond(201, ['ok' => true, 'event_id' => (int)$pdo->lastInsertId()]);
} catch (Throwable $e) {
    error_log('Feeding event insert failed: ' . $e->getMessage());
    respond(500, ['ok' => false, 'error' => 'Could not save the feeding event.']);
}
