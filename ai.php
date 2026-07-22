<?php
/* ============================================================
   EMS SECURE AI PROXY  (ai.php)
   - Keeps the OpenAI API key SERVER-SIDE only. The browser never
     sees it. The frontend POSTs a transcript + minimal context;
     this file calls OpenAI and returns validated JSON.
   - Key is read from (in order):
       1. environment variable  OPENAI_API_KEY
       2. protected file        data/ai_config.php  (returns the key)
   - Endpoints (POST JSON with "endpoint" field):
       parse-task          → structured task items
       parse-daily-update  → structured hourly update rows
       set-key             → admin saves the key into data/ai_config.php
       status              → is a key configured? (never returns the key)
   ============================================================ */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin) { header("Access-Control-Allow-Origin: $origin"); header('Vary: Origin'); }
header('Access-Control-Allow-Headers: Content-Type, Accept');
header('Access-Control-Allow-Methods: POST, OPTIONS');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { echo json_encode(['ok'=>true]); exit; }

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
  http_response_code(405); echo json_encode(['ok'=>false,'error'=>'POST only']); exit;
}

$CONFIG_FILE = __DIR__ . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'ai_config.php';

/* ---------- helpers ---------- */
function get_api_key($configFile) {
  $env = getenv('OPENAI_API_KEY');
  if ($env && trim($env) !== '') return trim($env);
  if (file_exists($configFile)) {
    $k = @include $configFile;              // ai_config.php returns the key string
    if (is_string($k) && trim($k) !== '') return trim($k);
  }
  return '';
}
function save_api_key($configFile, $key) {
  $dir = dirname($configFile);
  if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
  // Store as a PHP file that RETURNS the key — never served as text, never in JSON responses.
  $php = "<?php\n// EMS AI key — server-side only. Do not share. Delete to disable AI.\nreturn " . var_export((string)$key, true) . ";\n";
  return @file_put_contents($configFile, $php, LOCK_EX) !== false;
}
function rate_limit_ok($bucketFile, $maxPerMin = 30) {
  // Very light per-IP+minute limiter to avoid runaway spend.
  $now = time(); $win = intdiv($now, 60);
  $data = ['win'=>$win, 'n'=>0];
  if (file_exists($bucketFile)) {
    $raw = @file_get_contents($bucketFile);
    $j = json_decode($raw, true);
    if (is_array($j) && ($j['win'] ?? -1) === $win) $data = $j;
  }
  $data['n'] = ($data['win'] === $win ? ($data['n'] + 1) : 1);
  $data['win'] = $win;
  @file_put_contents($bucketFile, json_encode($data), LOCK_EX);
  return $data['n'] <= $maxPerMin;
}
function call_openai($key, $system, $userContent) {
  $payload = [
    'model' => 'gpt-4o-mini',
    'temperature' => 0.2,
    'max_tokens' => 900,
    'messages' => [
      ['role'=>'system','content'=>$system],
      ['role'=>'user','content'=>$userContent],
    ],
  ];
  $ch = curl_init('https://api.openai.com/v1/chat/completions');
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_HTTPHEADER => [
      'Content-Type: application/json',
      'Authorization: Bearer ' . $key,
    ],
    CURLOPT_POSTFIELDS => json_encode($payload),
    CURLOPT_TIMEOUT => 45,
  ]);
  $resp = curl_exec($ch);
  $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
  $err = curl_error($ch);
  curl_close($ch);
  if ($resp === false) return ['ok'=>false, 'error'=>'Network error: ' . $err];
  if ($httpCode < 200 || $httpCode >= 300) {
    return ['ok'=>false, 'error'=>'OpenAI returned ' . $httpCode];
  }
  $j = json_decode($resp, true);
  $text = $j['choices'][0]['message']['content'] ?? '';
  return ['ok'=>true, 'text'=>$text];
}
function extract_json($text) {
  $t = trim($text);
  $t = preg_replace('/^```json/i', '', $t);
  $t = preg_replace('/^```/', '', $t);
  $t = preg_replace('/```$/', '', $t);
  $t = trim($t);
  $j = json_decode($t, true);
  return is_array($j) ? $j : null;
}

/* ---------- read request ---------- */
$body = json_decode(file_get_contents('php://input'), true);
if (!is_array($body)) { http_response_code(400); echo json_encode(['ok'=>false,'error'=>'Invalid JSON']); exit; }
$endpoint = (string)($body['endpoint'] ?? '');

/* ---------- status (no key ever returned) ---------- */
if ($endpoint === 'status') {
  $key = get_api_key($CONFIG_FILE);
  echo json_encode(['ok'=>true, 'configured'=> ($key !== ''), 'source'=> (getenv('OPENAI_API_KEY') ? 'env' : (file_exists($CONFIG_FILE) ? 'file' : 'none'))]);
  exit;
}

/* ---------- set-key (admin) — writes server-side, returns only ok ---------- */
if ($endpoint === 'set-key') {
  $key = (string)($body['key'] ?? '');
  if ($key === '') {
    // empty key = remove/disable
    if (file_exists($CONFIG_FILE)) @unlink($CONFIG_FILE);
    echo json_encode(['ok'=>true, 'configured'=>false]);
    exit;
  }
  if (getenv('OPENAI_API_KEY')) {
    echo json_encode(['ok'=>true, 'configured'=>true, 'note'=>'Using environment variable; file not needed.']);
    exit;
  }
  $ok = save_api_key($CONFIG_FILE, $key);
  echo json_encode(['ok'=>$ok, 'configured'=>$ok, 'error'=> $ok ? null : 'Cannot write data/ai_config.php — set data/ folder to 755.']);
  exit;
}

/* ---------- everything below needs a key + rate limit ---------- */
$key = get_api_key($CONFIG_FILE);
if ($key === '') { echo json_encode(['ok'=>false,'error'=>'AI not configured','fallback'=>true]); exit; }

$bucket = __DIR__ . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'ai_rate.json';
if (!rate_limit_ok($bucket, 30)) { http_response_code(429); echo json_encode(['ok'=>false,'error'=>'Rate limit — try again in a minute','fallback'=>true]); exit; }

$transcript = trim((string)($body['transcript'] ?? ''));
if ($transcript === '') { echo json_encode(['ok'=>false,'error'=>'Empty transcript']); exit; }
if (mb_strlen($transcript) > 2000) $transcript = mb_substr($transcript, 0, 2000);

$today       = preg_replace('/[^0-9\-]/', '', (string)($body['today'] ?? date('Y-m-d')));
$currentUser = substr((string)($body['currentUser'] ?? ''), 0, 80);
$isAdmin     = !empty($body['isAdmin']);
$mode        = (string)($body['mode'] ?? 'task_create');

// Employees: [{id,name}] — only names/ids, nothing else.
$employees = [];
if (isset($body['employees']) && is_array($body['employees'])) {
  foreach (array_slice($body['employees'], 0, 40) as $e) {
    if (is_array($e) && isset($e['name'])) {
      $employees[] = ['id'=>substr((string)($e['id'] ?? ''),0,40), 'name'=>substr((string)$e['name'],0,60)];
    }
  }
}
// Active tasks: [{id,title}] — limited titles for linking, nothing else.
$activeTasks = [];
if (isset($body['activeTasks']) && is_array($body['activeTasks'])) {
  foreach (array_slice($body['activeTasks'], 0, 40) as $t) {
    if (is_array($t) && isset($t['title'])) {
      $activeTasks[] = ['id'=>substr((string)($t['id'] ?? ''),0,40), 'title'=>substr((string)$t['title'],0,100)];
    }
  }
}

$empList  = implode(', ', array_map(fn($e)=>'"'.$e['name'].'"', $employees));
$taskList = implode(', ', array_map(fn($t)=>'{"id":"'.$t['id'].'","title":"'.str_replace('"',"'",$t['title']).'"}', $activeTasks));

/* ---------- parse-task ---------- */
if ($endpoint === 'parse-task') {
  $adminStr = $isAdmin ? 'true' : 'false';
  $system = <<<SYS
You are a task-refinement engine for a productivity app. Convert spoken instructions (English, Hindi, or Hinglish) into structured task JSON.
OUTPUT: ONLY one valid JSON object. No markdown, no code fences, no commentary.
Schema:
{"mode":"task_create","transcript":"...","items":[{
"action":"create|update|start|complete|schedule|link_existing",
"linkedTaskId":null,
"title":"","description":"","assigneeName":"","assigneeId":null,
"taskType":"task|call|meeting|project|report|content|commenting|follow_up|website|other",
"platform":"General|Instagram|LinkedIn|YouTube|X / Twitter|Facebook|TikTok",
"priority":"low|medium|high","isUrgent":false,"isTopPriority":false,
"status":"todo|in_progress|completed",
"date":"YYYY-MM-DD","startTime":"HH:MM or null","endTime":"HH:MM or null","durationMinutes":0,
"recurrence":{"enabled":false,"frequency":null,"weekdays":[],"startDate":null,"endDate":null,"time":null},
"notes":"","confidence":0.0}],"warnings":[]}
Rules:
- Split ONE utterance into MULTIPLE items when there are multiple actions, deliverables, or people. Never merge two people's work.
- taskType: "call" for phoning someone; "meeting" for meetings/appointments; "report" for reports/analysis; "website" for site work; "project" for projects; "content" for posts/reels/carousels/videos; "commenting" for commenting work; "follow_up" for follow-ups; else "task".
- isUrgent=true when the speaker says urgent/ASAP/immediately/turant. isTopPriority=true for the single most important item or when explicitly flagged.
- Team roster: [$empList]. Match spoken names to the closest roster name (handle honorifics 'sir'/'ji', phonetic spellings). If admin and NO name is mentioned, leave assigneeName "" (frontend will ask). If not admin, leave assigneeName "" (defaults to the speaker).
- Existing active tasks for linking: [$taskList]. If the utterance clearly refers to one, set action "link_existing" or "update" and linkedTaskId to its id.
- Dates relative to today $today. "today"→$today, "tomorrow"→next day, weekday names→next such day.
- Time: "from 9:30 to 10" → startTime 09:30, endTime 10:00. "for 2 hours" → durationMinutes 120. "at 4 PM" → startTime 16:00.
- recurrence.enabled=true for "daily"/"every day"/"roz"/"har din"; frequency "daily"; set time if given.
- confidence 0..1 per item; lower it when a field was guessed.
Current user: "$currentUser". Admin: $adminStr.
SYS;
  $r = call_openai($key, $system, $transcript);
  if (!$r['ok']) { echo json_encode(['ok'=>false,'error'=>$r['error'],'fallback'=>true]); exit; }
  $parsed = extract_json($r['text']);
  if ($parsed === null || !isset($parsed['items']) || !is_array($parsed['items'])) {
    echo json_encode(['ok'=>false,'error'=>'AI returned unstructured output','fallback'=>true]); exit;
  }
  // Server-side validation / sanitising of each item.
  $validTypes = ['task','call','meeting','project','report','content','commenting','follow_up','website','other'];
  $validStatus = ['todo','in_progress','completed'];
  $validAction = ['create','update','start','complete','schedule','link_existing'];
  $clean = [];
  foreach (array_slice($parsed['items'], 0, 12) as $it) {
    if (!is_array($it)) continue;
    $title = trim((string)($it['title'] ?? ''));
    if ($title === '') continue;
    $clean[] = [
      'action'        => in_array(($it['action'] ?? 'create'), $validAction, true) ? $it['action'] : 'create',
      'linkedTaskId'  => isset($it['linkedTaskId']) && is_string($it['linkedTaskId']) ? substr($it['linkedTaskId'],0,40) : null,
      'title'         => mb_substr($title,0,140),
      'description'   => mb_substr((string)($it['description'] ?? ''),0,400),
      'assigneeName'  => mb_substr((string)($it['assigneeName'] ?? ''),0,60),
      'taskType'      => in_array(($it['taskType'] ?? 'task'), $validTypes, true) ? $it['taskType'] : 'task',
      'platform'      => mb_substr((string)($it['platform'] ?? 'General'),0,30),
      'priority'      => in_array(($it['priority'] ?? 'medium'), ['low','medium','high'], true) ? $it['priority'] : 'medium',
      'isUrgent'      => !empty($it['isUrgent']),
      'isTopPriority' => !empty($it['isTopPriority']),
      'status'        => in_array(($it['status'] ?? 'todo'), $validStatus, true) ? $it['status'] : 'todo',
      'date'          => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($it['date'] ?? '')) ? $it['date'] : $today,
      'startTime'     => preg_match('/^\d{2}:\d{2}$/', (string)($it['startTime'] ?? '')) ? $it['startTime'] : null,
      'endTime'       => preg_match('/^\d{2}:\d{2}$/', (string)($it['endTime'] ?? '')) ? $it['endTime'] : null,
      'durationMinutes' => max(0, min(720, (int)($it['durationMinutes'] ?? 0))),
      'recurrence'    => is_array($it['recurrence'] ?? null) ? $it['recurrence'] : ['enabled'=>false],
      'notes'         => mb_substr((string)($it['notes'] ?? ''),0,300),
      'confidence'    => max(0, min(1, (float)($it['confidence'] ?? 0.8))),
    ];
  }
  echo json_encode(['ok'=>true, 'mode'=>$mode, 'items'=>$clean, 'warnings'=>($parsed['warnings'] ?? [])]);
  exit;
}

/* ---------- parse-daily-update ---------- */
if ($endpoint === 'parse-daily-update') {
  $system = <<<SYS
You convert a spoken daily work update (English/Hindi/Hinglish) into structured hourly rows.
OUTPUT: ONLY one valid JSON object, no markdown/fences.
Schema:
{"rows":[{"title":"","linkedTaskId":null,"startTime":"HH:MM or null","endTime":"HH:MM or null","durationMinutes":0,"status":"completed|in_progress|todo","note":"","confidence":0.0}],"warnings":[]}
Rules:
- "I did/completed/finished" → status completed. "I am doing/working on" → in_progress. "I will do/after that I will" → todo.
- "After that" → this row starts when the previous row ends.
- "from 9:30 to 10" → startTime 09:30 endTime 10:00. "for 2 hours" → durationMinutes 120.
- If only a start + duration is given, endTime = start + duration. If neither given, leave times null and durationMinutes 0 (frontend suggests 60).
- Link to an existing active task when the title clearly matches: [$taskList]. Set linkedTaskId to its id; else null (new).
- Keep each title SHORT and clean.
- confidence 0..1 per row.
Times are for today $today.
SYS;
  $r = call_openai($key, $system, $transcript);
  if (!$r['ok']) { echo json_encode(['ok'=>false,'error'=>$r['error'],'fallback'=>true]); exit; }
  $parsed = extract_json($r['text']);
  if ($parsed === null || !isset($parsed['rows']) || !is_array($parsed['rows'])) {
    echo json_encode(['ok'=>false,'error'=>'AI returned unstructured output','fallback'=>true]); exit;
  }
  $validStatus = ['todo','in_progress','completed'];
  $clean = [];
  foreach (array_slice($parsed['rows'], 0, 20) as $row) {
    if (!is_array($row)) continue;
    $title = trim((string)($row['title'] ?? ''));
    if ($title === '') continue;
    $clean[] = [
      'title'         => mb_substr($title,0,140),
      'linkedTaskId'  => isset($row['linkedTaskId']) && is_string($row['linkedTaskId']) ? substr($row['linkedTaskId'],0,40) : null,
      'startTime'     => preg_match('/^\d{2}:\d{2}$/', (string)($row['startTime'] ?? '')) ? $row['startTime'] : null,
      'endTime'       => preg_match('/^\d{2}:\d{2}$/', (string)($row['endTime'] ?? '')) ? $row['endTime'] : null,
      'durationMinutes' => max(0, min(720, (int)($row['durationMinutes'] ?? 0))),
      'status'        => in_array(($row['status'] ?? 'completed'), $validStatus, true) ? $row['status'] : 'completed',
      'note'          => mb_substr((string)($row['note'] ?? ''),0,300),
      'confidence'    => max(0, min(1, (float)($row['confidence'] ?? 0.8))),
    ];
  }
  echo json_encode(['ok'=>true, 'rows'=>$clean, 'warnings'=>($parsed['warnings'] ?? [])]);
  exit;
}

http_response_code(400);
echo json_encode(['ok'=>false,'error'=>'Unknown endpoint']);
?>
