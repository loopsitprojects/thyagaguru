<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/api/db.php';

// Override JSON content-type from db.php for HTML rendering
header('Content-Type: text/html; charset=utf-8');

$pdo = getDb();

// Ensure admin_users table exists and has a default admin account
$pdo->exec(
    'CREATE TABLE IF NOT EXISTS admin_users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(100) NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);

$adminCount = (int)$pdo->query('SELECT COUNT(*) FROM admin_users')->fetchColumn();
if ($adminCount === 0) {
    $stmt = $pdo->prepare('INSERT INTO admin_users (username, password_hash) VALUES (:u, :p)');
    $stmt->execute([
        ':u' => 'admin',
        ':p' => password_hash('changeme123', PASSWORD_DEFAULT),
    ]);
}

if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: /admin');
    exit;
}

$loginError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'login') {
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    $stmt = $pdo->prepare('SELECT id, username, password_hash FROM admin_users WHERE username = :u LIMIT 1');
    $stmt->execute([':u' => $username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        $_SESSION['admin_logged_in'] = true;
        $_SESSION['admin_id'] = (int)$user['id'];
        $_SESSION['admin_username'] = $user['username'];
        header('Location: /admin');
        exit;
    }
    $loginError = 'Invalid username or password.';
}

if (empty($_SESSION['admin_logged_in'])) {
    ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Gifuru Slayer — Admin Login</title>
  <link rel="icon" href="/favicon.svg" />
  <style>
    :root { --bg:#12091c; --panel:#1d102b; --border:rgba(242,198,109,0.22); --gold:#f2c66d; --text:#f7f1e3; --muted:#b9acc8; }
    * { box-sizing:border-box; }
    body { margin:0; font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif; background:radial-gradient(circle at top,#27133d 0%,var(--bg) 60%); color:var(--text); min-height:100vh; display:grid; place-items:center; padding:1.25rem; }
    .card { width:min(400px,100%); background:var(--panel); border:1px solid var(--border); border-radius:14px; padding:1.75rem; }
    h1 { margin:0 0 0.35rem; font-size:1.4rem; color:var(--gold); }
    p { margin:0 0 1.25rem; color:var(--muted); font-size:0.9rem; }
    label { display:block; margin:0.75rem 0 0.35rem; font-size:0.9rem; }
    input { width:100%; padding:0.65rem 0.85rem; border-radius:8px; border:1px solid var(--border); background:var(--bg); color:var(--text); font-size:16px; }
    button { width:100%; margin-top:1.15rem; padding:0.75rem; border-radius:8px; border:0; background:linear-gradient(135deg,#f2c66d,#d89b32); color:#1a0d26; font-weight:600; font-size:1rem; cursor:pointer; }
    .err { color:#fca5a5; font-size:0.9rem; margin:0.75rem 0 0; }
  </style>
</head>
<body>
  <form class="card" method="post" action="/admin">
    <input type="hidden" name="action" value="login" />
    <h1>Admin Login</h1>
    <p>Sign in to manage Gifuru Slayer leads.</p>
    <label for="username">Username</label>
    <input id="username" name="username" required autocomplete="username" />
    <label for="password">Password</label>
    <input id="password" name="password" type="password" required autocomplete="current-password" />
    <?php if ($loginError !== ''): ?>
      <p class="err"><?= htmlspecialchars($loginError, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>
    <button type="submit">Sign In</button>
  </form>
</body>
</html>
    <?php
    exit;
}

$credMessage = '';
$credError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_credentials') {
    $newUsername = trim((string)($_POST['new_username'] ?? ''));
    $newPassword = (string)($_POST['new_password'] ?? '');

    if ($newUsername === '' || strlen($newUsername) > 100) {
        $credError = 'Enter a valid username.';
    } else {
        if ($newPassword !== '') {
            $stmt = $pdo->prepare('UPDATE admin_users SET username = :u, password_hash = :p WHERE id = :id');
            $stmt->execute([
                ':u' => $newUsername,
                ':p' => password_hash($newPassword, PASSWORD_DEFAULT),
                ':id' => (int)$_SESSION['admin_id'],
            ]);
            $credMessage = 'Username and password updated.';
        } else {
            $stmt = $pdo->prepare('UPDATE admin_users SET username = :u WHERE id = :id');
            $stmt->execute([
                ':u' => $newUsername,
                ':id' => (int)$_SESSION['admin_id'],
            ]);
            $credMessage = 'Username updated.';
        }
        $_SESSION['admin_username'] = $newUsername;
    }
}

$audioMessage = '';
$audioError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['audio_target'])) {
    $target = $_POST['audio_target'];
    $allowedTargets = [
        'sitar' => __DIR__ . '/public/media/sitar.mp3',
        'voice' => __DIR__ . '/public/media/gifuru-voice.mp3',
    ];

    if (!isset($allowedTargets[$target])) {
        $audioError = 'Invalid audio target selected.';
    } elseif (!isset($_FILES['audio_file']) || $_FILES['audio_file']['error'] !== UPLOAD_ERR_OK) {
        $audioError = 'Please select a valid audio file to upload.';
    } else {
        $ext = strtolower(pathinfo($_FILES['audio_file']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['mp3', 'wav', 'ogg', 'm4a'], true)) {
            $audioError = 'Only MP3, WAV, OGG, or M4A audio files are supported.';
        } elseif (move_uploaded_file($_FILES['audio_file']['tmp_name'], $allowedTargets[$target])) {
            $label = $target === 'sitar' ? 'Background Music (sitar.mp3)' : 'Guru Voice (gifuru-voice.mp3)';
            $audioMessage = "Updated {$label} successfully.";
        } else {
            $audioError = 'Failed to save the uploaded audio file.';
        }
    }
}

// Handle CSV export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="gifuru-leads-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Registration ID', 'Name', 'Email', 'Request ID', 'Reference', 'Visitor Name', 'Previous Gift', 'Registered At', 'Requested At']);

    $rows = $pdo->query(
        'SELECT r.id AS registration_id, r.name, r.email, vr.id AS request_id,
                vr.reference_code, vr.visitor_name, vr.previous_gift,
                r.created_at AS registered_at, vr.created_at AS requested_at
         FROM registrations r
         LEFT JOIN video_requests vr ON vr.registration_id = r.id
         ORDER BY COALESCE(vr.created_at, r.created_at) DESC'
    )->fetchAll();

    foreach ($rows as $row) {
        fputcsv($out, [
            $row['registration_id'],
            $row['name'],
            $row['email'] ?? '',
            $row['request_id'] ?? '',
            $row['reference_code'] ? strtoupper(substr(str_replace('-', '', $row['reference_code']), 0, 12)) : '',
            $row['visitor_name'] ?? '',
            $row['previous_gift'] ?? '',
            $row['registered_at'],
            $row['requested_at'] ?? '',
        ]);
    }
    fclose($out);
    exit;
}

$tab = ($_GET['tab'] ?? 'leads') === 'settings' ? 'settings' : 'leads';
$search = trim((string)($_GET['q'] ?? ''));
$perPage = 20;
$page = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * $perPage;

if ($search !== '') {
    $countStmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM registrations r
         LEFT JOIN video_requests vr ON vr.registration_id = r.id
         WHERE r.name LIKE :q OR r.email LIKE :q OR vr.visitor_name LIKE :q OR vr.previous_gift LIKE :q'
    );
    $countStmt->execute([':q' => '%' . $search . '%']);
    $totalFiltered = (int)$countStmt->fetchColumn();

    $stmt = $pdo->prepare(
        'SELECT r.id AS registration_id, r.name, r.email, vr.id AS request_id,
                vr.reference_code, vr.visitor_name, vr.previous_gift,
                r.created_at AS registered_at, vr.created_at AS requested_at
         FROM registrations r
         LEFT JOIN video_requests vr ON vr.registration_id = r.id
         WHERE r.name LIKE :q OR r.email LIKE :q OR vr.visitor_name LIKE :q OR vr.previous_gift LIKE :q
         ORDER BY COALESCE(vr.created_at, r.created_at) DESC
         LIMIT :limit OFFSET :offset'
    );
    $stmt->bindValue(':q', '%' . $search . '%', PDO::PARAM_STR);
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $leads = $stmt->fetchAll();
} else {
    $totalFiltered = (int)$pdo->query(
        'SELECT COUNT(*)
         FROM registrations r
         LEFT JOIN video_requests vr ON vr.registration_id = r.id'
    )->fetchColumn();

    $stmt = $pdo->prepare(
        'SELECT r.id AS registration_id, r.name, r.email, vr.id AS request_id,
                vr.reference_code, vr.visitor_name, vr.previous_gift,
                r.created_at AS registered_at, vr.created_at AS requested_at
         FROM registrations r
         LEFT JOIN video_requests vr ON vr.registration_id = r.id
         ORDER BY COALESCE(vr.created_at, r.created_at) DESC
         LIMIT :limit OFFSET :offset'
    );
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $leads = $stmt->fetchAll();
}

$totalPages = max(1, (int)ceil($totalFiltered / $perPage));

$totalRegistrations = (int)$pdo->query('SELECT COUNT(*) FROM registrations')->fetchColumn();
$totalRequests = (int)$pdo->query('SELECT COUNT(*) FROM video_requests')->fetchColumn();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Gifuru Slayer — Admin Leads</title>
  <link rel="icon" href="/favicon.svg" />
  <style>
    :root {
      --bg: #12091c;
      --panel: #1d102b;
      --border: rgba(242, 198, 109, 0.22);
      --gold: #f2c66d;
      --text: #f7f1e3;
      --muted: #b9acc8;
      --accent: #7a3df2;
    }
    * { box-sizing: border-box; }
    body {
      margin: 0;
      font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif;
      background: radial-gradient(circle at top, #27133d 0%, var(--bg) 60%);
      color: var(--text);
      min-height: 100vh;
      padding: 2rem 1.25rem;
    }
    .wrap {
      max-width: 1100px;
      margin: 0 auto;
    }
    header {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 1rem;
      margin-bottom: 1.5rem;
    }
    h1 {
      margin: 0;
      font-size: 1.6rem;
      color: var(--gold);
      letter-spacing: 0.02em;
    }
    .stats {
      display: flex;
      gap: 1rem;
      flex-wrap: wrap;
      margin-bottom: 1.5rem;
    }
    .stat {
      background: var(--panel);
      border: 1px solid var(--border);
      border-radius: 12px;
      padding: 0.9rem 1.25rem;
      min-width: 170px;
    }
    .stat small {
      display: block;
      color: var(--muted);
      font-size: 0.8rem;
      margin-bottom: 0.25rem;
    }
    .stat strong {
      font-size: 1.5rem;
      color: var(--gold);
    }
    .toolbar {
      display: flex;
      flex-wrap: wrap;
      gap: 0.75rem;
      align-items: center;
      justify-content: space-between;
      margin-bottom: 1rem;
    }
    .search-form {
      display: flex;
      gap: 0.5rem;
      flex: 1;
      max-width: 420px;
    }
    input[type="search"] {
      flex: 1;
      padding: 0.6rem 0.85rem;
      border-radius: 8px;
      border: 1px solid var(--border);
      background: var(--panel);
      color: var(--text);
      font-size: 0.95rem;
    }
    .btn {
      display: inline-flex;
      align-items: center;
      gap: 0.4rem;
      padding: 0.6rem 1rem;
      border-radius: 8px;
      border: 1px solid var(--border);
      background: var(--panel);
      color: var(--text);
      text-decoration: none;
      font-size: 0.9rem;
      cursor: pointer;
    }
    .btn.primary {
      background: linear-gradient(135deg, #f2c66d, #d89b32);
      color: #1a0d26;
      border-color: transparent;
      font-weight: 600;
    }
    .table-wrap {
      background: var(--panel);
      border: 1px solid var(--border);
      border-radius: 14px;
      overflow-x: auto;
    }
    table {
      width: 100%;
      border-collapse: collapse;
      text-align: left;
      font-size: 0.92rem;
    }
    th, td {
      padding: 0.85rem 1rem;
      border-bottom: 1px solid rgba(255, 255, 255, 0.06);
      vertical-align: top;
    }
    th {
      color: var(--gold);
      font-weight: 600;
      font-size: 0.8rem;
      text-transform: uppercase;
      letter-spacing: 0.05em;
      background: rgba(0, 0, 0, 0.2);
    }
    tr:last-child td { border-bottom: none; }
    .badge {
      display: inline-block;
      padding: 0.2rem 0.55rem;
      border-radius: 999px;
      font-size: 0.78rem;
      font-weight: 600;
    }
    .badge.done {
      background: rgba(74, 222, 128, 0.16);
      color: #86efac;
    }
    .badge.pending {
      background: rgba(242, 198, 109, 0.16);
      color: var(--gold);
    }
    .ref {
      font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
      color: var(--gold);
      font-size: 0.85rem;
    }
    .empty {
      text-align: center;
      padding: 2.5rem 1rem;
      color: var(--muted);
    }
  </style>
</head>
<body>
  <div class="wrap">
    <header>
      <h1>Gifuru Slayer — Lead Dashboard</h1>
      <div style="display:flex;gap:0.6rem;flex-wrap:wrap;">
        <a class="btn" href="/">← Back to Site</a>
        <a class="btn primary" href="/admin?export=csv">Export CSV</a>
        <a class="btn" href="/admin?logout=1">Logout</a>
      </div>
    </header>

    <nav style="display:flex;gap:0.5rem;margin-bottom:1.5rem;border-bottom:1px solid var(--border);padding-bottom:0.75rem;">
      <a class="btn <?= $tab === 'leads' ? 'primary' : '' ?>" href="/admin?tab=leads">Leads</a>
      <a class="btn <?= $tab === 'settings' ? 'primary' : '' ?>" href="/admin?tab=settings">Settings</a>
    </nav>

    <?php if ($tab === 'settings'): ?>
    <section class="table-wrap" style="padding:1.1rem 1.25rem;margin-bottom:1.5rem;">
      <h2 style="margin:0 0 0.75rem;font-size:1.05rem;color:var(--gold);">Update Audio</h2>
      <?php if ($audioMessage !== ''): ?>
        <p style="margin:0 0 0.75rem;color:#86efac;font-size:0.9rem;"><?= htmlspecialchars($audioMessage, ENT_QUOTES, 'UTF-8') ?></p>
      <?php endif; ?>
      <?php if ($audioError !== ''): ?>
        <p style="margin:0 0 0.75rem;color:#fca5a5;font-size:0.9rem;"><?= htmlspecialchars($audioError, ENT_QUOTES, 'UTF-8') ?></p>
      <?php endif; ?>
      <form method="post" action="/admin?tab=settings" enctype="multipart/form-data" style="display:flex;flex-wrap:wrap;gap:0.75rem;align-items:center;">
        <select name="audio_target" style="padding:0.55rem 0.8rem;border-radius:8px;border:1px solid var(--border);background:var(--bg);color:var(--text);">
          <option value="sitar">Background Music (sitar.mp3)</option>
          <option value="voice">Guru Voice (gifuru-voice.mp3)</option>
        </select>
        <input type="file" name="audio_file" accept="audio/*" required style="color:var(--muted);font-size:0.9rem;" />
        <button class="btn primary" type="submit">Upload Audio</button>
      </form>
    </section>

    <section class="table-wrap" style="padding:1.1rem 1.25rem;margin-bottom:1.5rem;">
      <h2 style="margin:0 0 0.75rem;font-size:1.05rem;color:var(--gold);">Admin Credentials</h2>
      <?php if ($credMessage !== ''): ?>
        <p style="margin:0 0 0.75rem;color:#86efac;font-size:0.9rem;"><?= htmlspecialchars($credMessage, ENT_QUOTES, 'UTF-8') ?></p>
      <?php endif; ?>
      <?php if ($credError !== ''): ?>
        <p style="margin:0 0 0.75rem;color:#fca5a5;font-size:0.9rem;"><?= htmlspecialchars($credError, ENT_QUOTES, 'UTF-8') ?></p>
      <?php endif; ?>
      <form method="post" action="/admin?tab=settings" style="display:flex;flex-wrap:wrap;gap:0.75rem;align-items:center;">
        <input type="hidden" name="action" value="update_credentials" />
        <input type="text" name="new_username" value="<?= htmlspecialchars((string)($_SESSION['admin_username'] ?? 'admin'), ENT_QUOTES, 'UTF-8') ?>" placeholder="New username" required style="padding:0.55rem 0.8rem;border-radius:8px;border:1px solid var(--border);background:var(--bg);color:var(--text);" />
        <input type="password" name="new_password" placeholder="New password (leave blank to keep)" style="padding:0.55rem 0.8rem;border-radius:8px;border:1px solid var(--border);background:var(--bg);color:var(--text);" />
        <button class="btn primary" type="submit">Update Credentials</button>
      </form>
    </section>
    <?php else: ?>
    <section class="stats">
      <div class="stat">
        <small>Total Sign-ups</small>
        <strong><?= $totalRegistrations ?></strong>
      </div>
      <div class="stat">
        <small>Completed Video Requests</small>
        <strong><?= $totalRequests ?></strong>
      </div>
    </section>

    <div class="toolbar">
      <form class="search-form" method="get" action="/admin">
        <input type="hidden" name="tab" value="leads" />
        <input type="search" name="q" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>" placeholder="Search name, phone/email, or gift…" />
        <button class="btn" type="submit">Search</button>
        <?php if ($search !== ''): ?>
          <a class="btn" href="/admin?tab=leads">Clear</a>
        <?php endif; ?>
      </form>
    </div>

    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Name</th>
            <th>Phone / Email</th>
            <th>Previous Gift</th>
            <th>Reference</th>
            <th>Status</th>
            <th>Date</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($leads) === 0): ?>
            <tr>
              <td colspan="6" class="empty">No leads captured yet.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($leads as $lead): ?>
              <?php
                $hasRequest = !empty($lead['request_id']);
                $refCode = $lead['reference_code']
                  ? strtoupper(substr(str_replace('-', '', $lead['reference_code']), 0, 12))
                  : '—';
                $displayName = $lead['visitor_name'] ?: $lead['name'];
                $date = $lead['requested_at'] ?: $lead['registered_at'];
              ?>
              <tr>
                <td><strong><?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?></strong></td>
                <td><?= $lead['email'] ? htmlspecialchars($lead['email'], ENT_QUOTES, 'UTF-8') : '<span style="color:var(--muted)">—</span>' ?></td>
                <td><?= $lead['previous_gift'] ? htmlspecialchars($lead['previous_gift'], ENT_QUOTES, 'UTF-8') : '<span style="color:var(--muted)">Not submitted yet</span>' ?></td>
                <td class="ref"><?= htmlspecialchars($refCode, ENT_QUOTES, 'UTF-8') ?></td>
                <td>
                  <?php if ($hasRequest): ?>
                    <span class="badge done">Completed</span>
                  <?php else: ?>
                    <span class="badge pending">Signed up</span>
                  <?php endif; ?>
                </td>
                <td style="color:var(--muted);white-space:nowrap;"><?= htmlspecialchars($date, ENT_QUOTES, 'UTF-8') ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <?php if ($totalPages > 1): ?>
      <div style="display:flex;justify-content:space-between;align-items:center;margin-top:1rem;flex-wrap:wrap;gap:0.5rem;">
        <span style="color:var(--muted);font-size:0.9rem;">Page <?= $page ?> of <?= $totalPages ?> (<?= $totalFiltered ?> leads)</span>
        <div style="display:flex;gap:0.5rem;">
          <?php if ($page > 1): ?>
            <a class="btn" href="/admin?tab=leads&page=<?= $page - 1 ?><?= $search !== '' ? '&q=' . urlencode($search) : '' ?>">← Previous</a>
          <?php endif; ?>
          <?php if ($page < $totalPages): ?>
            <a class="btn" href="/admin?tab=leads&page=<?= $page + 1 ?><?= $search !== '' ? '&q=' . urlencode($search) : '' ?>">Next →</a>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
    <?php endif; ?>
  </div>
</body>
</html>
