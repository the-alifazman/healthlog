<?php
require __DIR__ . '/auth.php';
require_login();
$pdo = get_db();
$user = current_user();

$error = '';
$success = '';

// Pick up flash messages set by email_report.php before its redirect back here
if (!empty($_SESSION['flash_error'])) { $error = $_SESSION['flash_error']; unset($_SESSION['flash_error']); }
if (!empty($_SESSION['flash_success'])) { $success = $_SESSION['flash_success']; unset($_SESSION['flash_success']); }

$savedEmailStmt = $pdo->prepare('SELECT notify_email FROM users WHERE id = ?');
$savedEmailStmt->execute([$user['id']]);
$savedEmail = (string)($savedEmailStmt->fetchColumn() ?: '');

// Handle new reading submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add' && !csrf_verify()) {
    $error = 'Your session expired, please reload the page and try again.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $systolic  = filter_input(INPUT_POST, 'systolic', FILTER_VALIDATE_INT);
    $diastolic = filter_input(INPUT_POST, 'diastolic', FILTER_VALIDATE_INT);
    $pulse     = filter_input(INPUT_POST, 'pulse', FILTER_VALIDATE_INT);
    $date      = trim($_POST['reading_date'] ?? '');
    $time      = trim($_POST['reading_time'] ?? '');
    $notes     = trim($_POST['notes'] ?? '');

    if (!$systolic || !$diastolic || $systolic < 40 || $systolic > 300 || $diastolic < 20 || $diastolic > 200) {
        $error = 'Please enter a valid systolic (40-300) and diastolic (20-200) value.';
    } elseif (!$date) {
        $error = 'Please provide a date for this reading.';
    } else {
        $time = $time ?: '00:00';
        $readingAt = $date . ' ' . $time . ':00';
        $stmt = $pdo->prepare(
            'INSERT INTO readings (reading_at, systolic, diastolic, pulse, notes) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$readingAt, $systolic, $diastolic, $pulse ?: null, $notes ?: null]);
        $success = 'Reading saved.';
    }
}

// Handle delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete' && !csrf_verify()) {
    $error = 'Your session expired, please reload the page and try again.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if ($id) {
        $stmt = $pdo->prepare('DELETE FROM readings WHERE id = ?');
        $stmt->execute([$id]);
        $success = 'Reading deleted.';
    }
}

$readings = $pdo->query('SELECT * FROM readings ORDER BY reading_at ASC')->fetchAll(PDO::FETCH_ASSOC);
$readingsDesc = array_reverse($readings);

// Quick stats
$count = count($readings);
$avgSys = $count ? round(array_sum(array_column($readings, 'systolic')) / $count, 1) : 0;
$avgDia = $count ? round(array_sum(array_column($readings, 'diastolic')) / $count, 1) : 0;
$highCount = 0;
foreach ($readings as $r) {
    if (is_high_systolic((int)$r['systolic']) || is_high_diastolic((int)$r['diastolic'])) $highCount++;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Blood Pressure Tracker</title>
<script src="lib/chartjs/chart.umd.js"></script>
<style>
  :root {
    --navy: #1c3d5a;
    --red: #d1382f;
    --amber: #e0902f;
    --green: #2f8f4e;
    --bg: #f4f6f8;
    --card: #ffffff;
    --border: #dfe4e8;
    --text: #24313d;
    --muted: #6b7a86;
  }
  * { box-sizing: border-box; }
  body {
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
    background: var(--bg);
    color: var(--text);
    margin: 0;
    padding: 24px;
  }
  .wrap { max-width: 980px; margin: 0 auto; }
  .topbar { display: flex; justify-content: space-between; align-items: flex-start; }
  h1 { font-size: 1.5rem; margin: 0 0 4px; color: var(--navy); }
  .subtitle { color: var(--muted); margin: 0 0 20px; font-size: 0.92rem; }
  .account-nav { font-size: 0.85rem; color: var(--muted); white-space: nowrap; padding-top: 4px; }
  .account-nav a { color: var(--muted); text-decoration: none; margin-left: 10px; }
  .account-nav a:hover { color: var(--navy); text-decoration: underline; }
  .card {
    background: var(--card);
    border: 1px solid var(--border);
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 20px;
  }
  .card h2 { margin: 0 0 14px; font-size: 1.05rem; color: var(--navy); }
  .stats-row { display: flex; gap: 14px; flex-wrap: wrap; margin-bottom: 20px; }
  .stat {
    flex: 1; min-width: 130px;
    background: var(--card); border: 1px solid var(--border); border-radius: 10px;
    padding: 14px 16px;
  }
  .stat .label { font-size: 0.78rem; color: var(--muted); text-transform: uppercase; letter-spacing: .03em; }
  .stat .value { font-size: 1.5rem; font-weight: 700; color: var(--navy); margin-top: 2px; }
  .stat .value.flag { color: var(--red); }
  form .row { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 12px; }
  form label { display: block; font-size: 0.82rem; color: var(--muted); margin-bottom: 4px; }
  form input, form textarea {
    width: 100%; padding: 9px 10px; border: 1px solid var(--border); border-radius: 7px;
    font-size: 0.95rem; font-family: inherit;
  }
  .field { flex: 1; min-width: 110px; }
  .field.notes { flex-basis: 100%; }
  button {
    background: var(--navy); color: #fff; border: none; border-radius: 7px;
    padding: 10px 18px; font-size: 0.92rem; cursor: pointer; font-weight: 600;
  }
  button:hover { background: #16324a; }
  button.secondary { background: #fff; color: var(--navy); border: 1px solid var(--navy); }
  button.secondary:hover { background: #eef3f7; }
  .msg { padding: 10px 14px; border-radius: 7px; margin-bottom: 16px; font-size: 0.9rem; }
  .msg.error { background: #fdeceb; color: var(--red); border: 1px solid #f3c6c2; }
  .msg.success { background: #eaf6ed; color: var(--green); border: 1px solid #c3e6cc; }
  table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
  th, td { text-align: left; padding: 9px 10px; border-bottom: 1px solid var(--border); }
  th { color: var(--muted); font-weight: 600; font-size: 0.78rem; text-transform: uppercase; letter-spacing: .03em; }
  td.high { color: var(--red); font-weight: 700; }
  .badge {
    display: inline-block; padding: 2px 9px; border-radius: 20px; font-size: 0.76rem; font-weight: 600; color: #fff;
  }
  .del-btn { background: none; border: none; color: var(--muted); cursor: pointer; font-size: 0.85rem; padding: 4px 6px; }
  .del-btn:hover { color: var(--red); }
  .export-bar { display: flex; justify-content: flex-end; gap: 10px; margin-top: 10px; }
  .modal-overlay {
    position: fixed; inset: 0; background: rgba(28,61,90,0.35);
    display: flex; align-items: center; justify-content: center; z-index: 100; padding: 16px;
  }
  .modal {
    background: #fff; border-radius: 12px; padding: 24px; width: 100%; max-width: 380px;
  }
  .modal h2 { margin: 0 0 4px; font-size: 1.1rem; color: var(--navy); }
  .modal-sub { color: var(--muted); font-size: 0.85rem; margin: 0 0 16px; }
  .modal label { display: block; font-size: 0.82rem; color: var(--muted); margin-bottom: 4px; }
  .modal input[type="email"] {
    width: 100%; padding: 9px 10px; border: 1px solid var(--border); border-radius: 7px;
    font-size: 0.95rem; margin-bottom: 12px;
  }
  .checkbox-label { display: flex; align-items: center; gap: 7px; font-size: 0.85rem; color: var(--text) !important; margin-bottom: 18px; }
  .checkbox-label input { width: auto; margin: 0; }
  .modal-actions { display: flex; justify-content: flex-end; gap: 10px; }
  canvas { max-height: 320px; }
  .table-scroll { max-height: 420px; overflow-y: auto; }
  .empty { color: var(--muted); font-size: 0.9rem; padding: 10px 0; }
  .legend-note { font-size: 0.8rem; color: var(--muted); margin-top: 8px; }
</style>
</head>
<body>
<div class="wrap">
  <div class="topbar">
    <div>
      <h1>Blood Pressure Tracker</h1>
      <p class="subtitle">Just you, your readings, and a PDF when you need one.</p>
    </div>
    <div class="account-nav">
      Signed in as <strong><?= h($user['username']) ?></strong>
      <a href="account.php">Account</a>
      <a href="logout.php">Log out</a>
    </div>
  </div>

  <?php if ($error): ?><div class="msg error"><?= h($error) ?></div><?php endif; ?>
  <?php if ($success): ?><div class="msg success"><?= h($success) ?></div><?php endif; ?>

  <div class="stats-row">
    <div class="stat"><div class="label">Readings logged</div><div class="value"><?= $count ?></div></div>
    <div class="stat"><div class="label">Avg systolic</div><div class="value <?= $avgSys > BP_HIGH_SYSTOLIC ? 'flag' : '' ?>"><?= $avgSys ?></div></div>
    <div class="stat"><div class="label">Avg diastolic</div><div class="value <?= $avgDia > BP_HIGH_DIASTOLIC ? 'flag' : '' ?>"><?= $avgDia ?></div></div>
    <div class="stat"><div class="label">High readings</div><div class="value <?= $highCount ? 'flag' : '' ?>"><?= $highCount ?></div></div>
  </div>

  <div class="card">
    <h2>Add a reading</h2>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add">
      <div class="row">
        <div class="field">
          <label>Systolic (top)</label>
          <input type="number" name="systolic" min="40" max="300" required placeholder="e.g. 128">
        </div>
        <div class="field">
          <label>Diastolic (bottom)</label>
          <input type="number" name="diastolic" min="20" max="200" required placeholder="e.g. 82">
        </div>
        <div class="field">
          <label>Pulse (optional)</label>
          <input type="number" name="pulse" min="30" max="220" placeholder="e.g. 72">
        </div>
      </div>
      <div class="row">
        <div class="field">
          <label>Date</label>
          <input type="date" name="reading_date" value="<?= date('Y-m-d') ?>" required>
        </div>
        <div class="field">
          <label>Time</label>
          <input type="time" name="reading_time" value="<?= date('H:i') ?>">
        </div>
        <div class="field notes">
          <label>Notes (optional)</label>
          <input type="text" name="notes" placeholder="e.g. after morning walk, felt stressed">
        </div>
      </div>
      <button type="submit">Save reading</button>
    </form>
  </div>

  <div class="card">
    <h2>Trend</h2>
    <?php if ($count > 0): ?>
      <canvas id="bpChart"></canvas>
      <p class="legend-note">Dashed lines mark the high thresholds &mdash; 140 mmHg systolic and 90 mmHg diastolic.</p>
    <?php else: ?>
      <p class="empty">Log a reading to see your trend chart here.</p>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2>History</h2>
    <?php if ($count > 0): ?>
      <div class="table-scroll">
      <table>
        <thead>
          <tr><th>Date</th><th>Time</th><th>Systolic</th><th>Diastolic</th><th>Pulse</th><th>Category</th><th>Notes</th><th></th></tr>
        </thead>
        <tbody>
        <?php foreach ($readingsDesc as $r): ?>
          <?php
            [$dt, $tm] = explode(' ', $r['reading_at']) + [1 => ''];
            [$catLabel, $catColor] = bp_category((int)$r['systolic'], (int)$r['diastolic']);
            $sysHigh = is_high_systolic((int)$r['systolic']);
            $diaHigh = is_high_diastolic((int)$r['diastolic']);
          ?>
          <tr>
            <td><?= h($dt) ?></td>
            <td><?= h(substr($tm, 0, 5)) ?></td>
            <td class="<?= $sysHigh ? 'high' : '' ?>"><?= (int)$r['systolic'] ?></td>
            <td class="<?= $diaHigh ? 'high' : '' ?>"><?= (int)$r['diastolic'] ?></td>
            <td><?= $r['pulse'] ? (int)$r['pulse'] : '&mdash;' ?></td>
            <td><span class="badge" style="background:<?= $catColor ?>"><?= h($catLabel) ?></span></td>
            <td><?= h($r['notes'] ?: '') ?></td>
            <td>
              <form method="post" onsubmit="return confirm('Delete this reading?');" style="display:inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <button type="submit" class="del-btn">Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php else: ?>
      <p class="empty">No readings yet.</p>
    <?php endif; ?>

    <?php if ($count > 0): ?>
    <div class="export-bar">
      <button class="secondary" onclick="window.print()">Print</button>
      <button class="secondary" id="emailBtn">Email report</button>
      <button id="exportBtn">Export PDF report</button>
    </div>
    <?php endif; ?>
  </div>
</div>

<form id="pdfForm" method="post" action="export_pdf.php" style="display:none">
  <?= csrf_field() ?>
  <input type="hidden" name="chart_image" id="chartImageInput">
</form>

<div id="emailModalOverlay" class="modal-overlay" style="display:none">
  <div class="modal">
    <h2>Email report</h2>
    <p class="modal-sub">Sends the same PDF as the export, as an attachment.</p>
    <div id="emailModalError" class="msg error" style="display:none"></div>
    <label>Recipient email</label>
    <input type="email" id="modalRecipientEmail" placeholder="you@example.com" value="<?= h($savedEmail) ?>" required>
    <label class="checkbox-label">
      <input type="checkbox" id="modalRememberEmail" <?= $savedEmail ? 'checked' : '' ?>>
      Remember this email for next time
    </label>
    <div class="modal-actions">
      <button type="button" class="secondary" id="emailModalCancel">Cancel</button>
      <button type="button" id="emailModalSend">Send</button>
    </div>
  </div>
</div>

<form id="emailForm" method="post" action="email_report.php" style="display:none">
  <?= csrf_field() ?>
  <input type="hidden" name="chart_image" id="emailChartImageInput">
  <input type="hidden" name="recipient_email" id="emailRecipientInput">
  <input type="hidden" name="remember_email" id="emailRememberInput" value="1">
</form>

<script>
<?php if ($count > 0): ?>
const labels = <?= json_encode(array_map(fn($r) => date('d M', strtotime($r['reading_at'])), $readings)) ?>;
const sysData = <?= json_encode(array_map(fn($r) => (int)$r['systolic'], $readings)) ?>;
const diaData = <?= json_encode(array_map(fn($r) => (int)$r['diastolic'], $readings)) ?>;

let bpChart = null;
if (typeof Chart === 'undefined') {
  console.error('Chart.js failed to load from lib/chartjs/chart.umd.js — check the file exists and the path is correct.');
} else {
try {
const ctx = document.getElementById('bpChart');
bpChart = new Chart(ctx, {
  type: 'line',
  data: {
    labels: labels,
    datasets: [
      {
        label: 'Systolic',
        data: sysData,
        borderColor: '#1c3d5a',
        backgroundColor: '#1c3d5a',
        pointBackgroundColor: sysData.map(v => v > <?= BP_HIGH_SYSTOLIC ?> ? '#d1382f' : '#1c3d5a'),
        pointRadius: 4,
        tension: 0.25
      },
      {
        label: 'Diastolic',
        data: diaData,
        borderColor: '#5b8fb0',
        backgroundColor: '#5b8fb0',
        pointBackgroundColor: diaData.map(v => v > <?= BP_HIGH_DIASTOLIC ?> ? '#d1382f' : '#5b8fb0'),
        pointRadius: 4,
        tension: 0.25
      }
    ]
  },
  options: {
    responsive: true,
    animation: false,
    plugins: {
      legend: { position: 'bottom' },
      annotationLine: {}
    },
    scales: {
      y: { suggestedMin: 50, suggestedMax: 160, title: { display: true, text: 'mmHg' } }
    }
  },
  plugins: [{
    id: 'thresholdLines',
    afterDraw(chart) {
      const {ctx, chartArea, scales} = chart;
      const drawLine = (yVal, color) => {
        const y = scales.y.getPixelForValue(yVal);
        ctx.save();
        ctx.strokeStyle = color;
        ctx.setLineDash([5, 4]);
        ctx.beginPath();
        ctx.moveTo(chartArea.left, y);
        ctx.lineTo(chartArea.right, y);
        ctx.stroke();
        ctx.restore();
      };
      drawLine(<?= BP_HIGH_SYSTOLIC ?>, 'rgba(209,56,47,0.6)');
      drawLine(<?= BP_HIGH_DIASTOLIC ?>, 'rgba(209,56,47,0.35)');
    }
  }]
});
} catch (e) {
  console.error('Failed to render the trend chart:', e);
}
}

function captureChartImage() {
  if (!bpChart) return '';
  try {
    return bpChart.canvas.toDataURL('image/png', 1.0);
  } catch (e) {
    console.error('Could not capture chart image:', e);
    return '';
  }
}

document.getElementById('exportBtn').addEventListener('click', function () {
  // Give Chart.js a tick to ensure the canvas is fully painted before capture
  requestAnimationFrame(() => {
    document.getElementById('chartImageInput').value = captureChartImage();
    document.getElementById('pdfForm').submit();
  });
});

// --- Email report modal ---
const emailModalOverlay = document.getElementById('emailModalOverlay');
const emailModalError = document.getElementById('emailModalError');

document.getElementById('emailBtn').addEventListener('click', function () {
  emailModalError.style.display = 'none';
  emailModalOverlay.style.display = 'flex';
  document.getElementById('modalRecipientEmail').focus();
});
document.getElementById('emailModalCancel').addEventListener('click', function () {
  emailModalOverlay.style.display = 'none';
});
emailModalOverlay.addEventListener('click', function (e) {
  if (e.target === emailModalOverlay) emailModalOverlay.style.display = 'none';
});
document.getElementById('emailModalSend').addEventListener('click', function () {
  const emailInput = document.getElementById('modalRecipientEmail');
  const email = emailInput.value.trim();
  if (!email || !emailInput.checkValidity()) {
    emailModalError.textContent = 'Please enter a valid email address.';
    emailModalError.style.display = 'block';
    return;
  }
  requestAnimationFrame(() => {
    document.getElementById('emailChartImageInput').value = captureChartImage();
    document.getElementById('emailRecipientInput').value = email;
    document.getElementById('emailRememberInput').value =
      document.getElementById('modalRememberEmail').checked ? '1' : '';
    document.getElementById('emailForm').submit();
  });
});
<?php endif; ?>
</script>
</body>
</html>
