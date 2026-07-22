<?php
// EMS emergency reset — deletes the stored data file so the app returns
// to the "Create admin workspace" screen next time it loads.
//
// Usage:
//   1. Open https://your-domain/ems/reset.php  in a browser.
//   2. Confirm the reset.
//   3. Go back to https://your-domain/ems/  and set up a new admin.
//
// Delete this file after a fresh install if you don't want to risk anyone
// hitting it. For extra safety it requires a POST + a "CONFIRM" phrase.

header('Content-Type: text/html; charset=utf-8');

$dataDir  = __DIR__ . DIRECTORY_SEPARATOR . 'data';
$dataFile = $dataDir . DIRECTORY_SEPARATOR . 'ems_store.json';
$exists   = file_exists($dataFile);
$size     = $exists ? filesize($dataFile) : 0;

$done = false;
$err  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $confirm = $_POST['confirm'] ?? '';
    if ($confirm !== 'CONFIRM RESET') {
        $err = 'Type exactly: CONFIRM RESET';
    } else {
        if ($exists) {
            if (@unlink($dataFile)) {
                $done = true;
            } else {
                // fallback: overwrite with empty JSON so read_store returns []
                if (@file_put_contents($dataFile, '{}') !== false) {
                    $done = true;
                } else {
                    $err = 'Cannot delete or clear ' . htmlspecialchars($dataFile) . '. Check folder permissions (data/ should be 755 or 775).';
                }
            }
        } else {
            $done = true; // nothing to delete
        }
    }
}
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>EMS — Emergency reset</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<style>
  body{font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;background:#F5EFE7;color:#1F1917;margin:0;padding:40px 20px;line-height:1.55}
  .card{max-width:520px;margin:0 auto;background:#fff;border:1px solid #E8DFD3;border-radius:20px;padding:32px;box-shadow:0 8px 32px rgba(31,25,23,.08)}
  h1{font-family:'Cormorant Garamond',Georgia,serif;font-size:32px;margin:0 0 8px;letter-spacing:-.5px}
  .sub{color:#7B6E60;font-size:13.5px;margin-bottom:20px}
  .box{background:#FDF6EB;border:1px solid #E8DFD3;border-radius:12px;padding:14px 16px;margin:16px 0;font-size:13px}
  .box b{color:#1F1917}
  .warn{background:#FCECEC;border-color:#F5C6C6;color:#C62828}
  .ok{background:#E7F5EE;border-color:#BBE9CF;color:#1E7D50}
  .err{background:#FFE9E9;border-color:#F5B4B4;color:#B22222;padding:10px 14px;border-radius:10px;margin-bottom:14px;font-size:13px}
  form{margin-top:20px}
  input[type=text]{width:100%;padding:11px 14px;border:1.5px solid #E8DFD3;border-radius:10px;font-size:14px;font-family:inherit;box-sizing:border-box;background:#FDF6EB}
  input[type=text]:focus{outline:none;border-color:#C62828;background:#fff;box-shadow:0 0 0 4px rgba(198,40,40,.14)}
  label{display:block;font-size:12.5px;font-weight:600;color:#1F1917;margin-bottom:6px}
  .btn{display:inline-block;padding:11px 22px;background:#C62828;color:#fff;border:none;border-radius:10px;font-size:14px;font-weight:700;cursor:pointer;transition:.15s;text-decoration:none;margin-top:14px}
  .btn:hover{background:#A81E1E;transform:translateY(-1px);box-shadow:0 6px 14px rgba(198,40,40,.28)}
  .btn.ghost{background:transparent;color:#7B6E60;border:1.5px solid #E8DFD3}
  .btn.ghost:hover{background:#FDF6EB;color:#1F1917}
  code{background:#FDF6EB;padding:2px 6px;border-radius:5px;font-size:12px;font-family:'Courier New',monospace}
  hr{border:none;border-top:1px dashed #E8DFD3;margin:22px 0}
  .mini{font-size:11.5px;color:#8F8478;line-height:1.7}
</style>
</head>
<body>
<div class="card">
  <h1>🆘 EMS emergency reset</h1>
  <div class="sub">Wipes the server-side data file so the app returns to the "Create admin workspace" screen.</div>

  <?php if ($done): ?>
    <div class="box ok">
      <b>✅ Data has been reset.</b><br>
      Open the app now and you'll see the fresh admin setup screen.
    </div>
    <a class="btn" href="./">← Go to the app</a>
  <?php else: ?>

    <?php if ($err): ?>
      <div class="err">⚠️ <?= htmlspecialchars($err) ?></div>
    <?php endif; ?>

    <div class="box warn">
      <b>⚠️ This will permanently delete:</b><br>
      • The admin account and login<br>
      • All employees and their logins<br>
      • All tasks, schedules, chats, notifications<br>
      • The saved OpenAI API key<br>
      <br>Uploaded index.html / api.php files stay untouched.
    </div>

    <div class="box">
      <b>Data file:</b> <code><?= htmlspecialchars($dataFile) ?></code><br>
      <b>Status:</b> <?= $exists ? "exists (".number_format($size)." bytes)" : "does not exist yet — nothing to delete" ?>
    </div>

    <form method="post">
      <label>Type <code>CONFIRM RESET</code> to proceed:</label>
      <input type="text" name="confirm" autocomplete="off" spellcheck="false" placeholder="CONFIRM RESET" autofocus>
      <button class="btn" type="submit">Reset all data</button>
      <a class="btn ghost" href="./" style="margin-left:8px">Cancel</a>
    </form>

    <hr>
    <div class="mini">
      <b>Alternative manual reset:</b><br>
      In cPanel File Manager, navigate to this folder and delete
      <code>data/ems_store.json</code>. Then reload the app — you'll get a fresh setup screen.<br><br>
      <b>Tip:</b> after you finish setup you can delete <code>reset.php</code> from cPanel if you don't want anyone hitting this URL again.
    </div>
  <?php endif; ?>
</div>
</body>
</html>
