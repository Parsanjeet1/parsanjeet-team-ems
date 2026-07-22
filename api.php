<?php
// EMS server storage API for cPanel/PHP hosting.
// Upload this file in the SAME folder as index.html.
// Data is stored in /data/ems_store.json on your hosting server.

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin) {
  header("Access-Control-Allow-Origin: $origin");
  header('Vary: Origin');
}
header('Access-Control-Allow-Headers: Content-Type, Accept');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
  echo json_encode(['ok' => true]);
  exit;
}

$dataDir = __DIR__ . DIRECTORY_SEPARATOR . 'data';
$dataFile = $dataDir . DIRECTORY_SEPARATOR . 'ems_store.json';

if (!is_dir($dataDir)) {
  if (!mkdir($dataDir, 0755, true)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Cannot create data folder. Set folder permission to 755.']);
    exit;
  }
}

if (!file_exists($dataFile)) {
  if (file_put_contents($dataFile, json_encode(new stdClass(), JSON_PRETTY_PRINT), LOCK_EX) === false) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Cannot create data file. Check hosting permissions.']);
    exit;
  }
}

function read_store($file) {
  $raw = @file_get_contents($file);
  if ($raw === false || trim($raw) === '') return [];
  $json = json_decode($raw, true);
  return is_array($json) ? $json : [];
}

function write_store($file, $data) {
  return file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX) !== false;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
  $key = $_GET['key'] ?? '';
  if ($key === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing key']);
    exit;
  }
  $store = read_store($dataFile);
  echo json_encode(['ok' => true, 'value' => $store[$key] ?? null]);
  exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $body = json_decode(file_get_contents('php://input'), true);
  if (!is_array($body) || !isset($body['key'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid request']);
    exit;
  }

  $key = (string)$body['key'];
  $value = $body['value'] ?? '';

  $store = read_store($dataFile);

  if ($value === '') {
    unset($store[$key]);
  } else {
    $store[$key] = (string)$value;
  }

  if (!write_store($dataFile, $store)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Cannot write data file. Set /data permission to 755 or 775.']);
    exit;
  }

  echo json_encode(['ok' => true]);
  exit;
}

http_response_code(405);
echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
?>