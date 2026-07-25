<?php
require __DIR__ . '/auth.php';
require_login();
$pdo = get_db();
$user = current_user();

$error = '';
$success = '';

// Pick up flash messages set by email_sugar_report.php before its redirect back here
if (!empty($_SESSION['sugar_flash_error'])) { $error = $_SESSION['sugar_flash_error']; unset($_SESSION['sugar_flash_error']); }
if (!empty($_SESSION['sugar_flash_success'])) { $success = $_SESSION['sugar_flash_success']; unset($_SESSION['sugar_flash_success']); }

$savedEmailStmt = $pdo->prepare('SELECT notify_email FROM users WHERE id = ?');
$savedEmailStmt->execute([$user['id']]);
$savedEmail = (string)($savedEmailStmt->fetchColumn() ?: '');

$valueMin = SUGAR_UNIT === 'mmol/L' ? 1 : 20;
$valueMax = SUGAR_UNIT === 'mmol/L' ? 40 : 700;
$valueStep = SUGAR_UNIT === 'mmol/L' ? 0.1 : 1;

// Handle new reading submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add' && !csrf_verify()) {
    $error = 'Your session expired, please reload the page and try again.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $value    = filter_input(INPUT_POST, 'glucose_value', FILTER_VALIDATE_FLOAT);
    $scenario = trim($_POST['scenario'] ?? '');
    $date     = trim($_POST['reading_date'] ?? '');
    $time     = trim($_POST['reading_time'] ?? '');
    $notes    = trim($_POST['notes'] ?? '');

    if ($value === false || $value === null || $value < $valueMin || $value > $valueMax) {
        $error = "Please enter a valid glucose value ({$valueMin}-{$valueMax} " . SUGAR_UNIT . ").";
    } elseif (!array_key_exists($scenario, SUGAR_SCENARIOS)) {
        $error = 'Please choose a valid scenario.';
    } elseif (!$date) {
        $error = 'Please provide a date for this reading.';
    } else {
        $time = $time ?: '00:00';
        $readingAt = $date . ' ' . $time . ':00';
        $stmt = $pdo->prepare(
            'INSERT INTO sugar_readings (reading_at, scenario, glucose_value, notes) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$readingAt, $scenario, $value, $notes ?: null]);
        $success = 'Reading saved.';
    }
}

// Handle delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete' && !csrf_verify()) {
    $error = 'Your session expired, please reload the page and try again.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if ($id) {
        $stmt = $pdo->prepare('DELETE FROM sugar_readings WHERE id = ?');
        $stmt->execute([$id]);
        $success = 'Reading deleted.';
    }
}

$readings = $pdo->query('SELECT * FROM sugar_readings ORDER BY reading_at ASC')->fetchAll(PDO::FETCH_ASSOC);
$readingsDesc = array_reverse($readings);

// Quick stats
$count = count($readings);
$fasting = array_values(array_filter($readings, fn($r) => $r['scenario'] === 'fasting'));
$postMeal = array_values(array_filter($readings, fn($r) => $r['scenario'] === 'post_meal'));
$avgFasting = $fasting ? round(array_sum(array_column($fasting, 'glucose_value')) / count($fasting), 1) : null;
$avgPostMeal = $postMeal ? round(array_sum(array_column($postMeal, 'glucose_value')) / count($postMeal), 1) : null;
$highCount = 0;
foreach ($readings as $r) {
    if (is_high_sugar($r['scenario'], (float)$r['glucose_value'])) $highCount++;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Blood Sugar Tracker</title>
<script src="lib/chartjs/chart.umd.js"></script>
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="wrap">
  <div class="topbar">
    <div>
      <h1>Blood Sugar Tracker</h1>
      <p class="subtitle">Fasting, non-fasting, and post-meal readings in one place.</p>
    </div>
    <div class="account-nav">
      Signed in as <strong><?= h($user['username']) ?></strong>
      <a href="account.php">Account</a>
      <a href="logout.php">Log out</a>
    </div>
  </div>

  <div class="app-tabs">
    <a href="index.php">Blood Pressure</a>
    <a href="sugar.php" class="active">Blood Sugar</a>
  </div>

  <?php if ($error): ?><div class="msg error"><?= h($error) ?></div><?php endif; ?>
  <?php if ($success): ?><div class="msg success"><?= h($success) ?></div><?php endif; ?>

  <div class="stats-row">
    <div class="stat"><div class="label">Readings logged</div><div class="value"><?= $count ?></div></div>
    <div class="stat"><div class="label">Avg fasting</div><div class="value <?= $avgFasting !== null && $avgFasting > SUGAR_HIGH_FASTING ? 'flag' : '' ?>"><?= $avgFasting !== null ? $avgFasting : '&mdash;' ?></div></div>
    <div class="stat"><div class="label">Avg post-meal</div><div class="value <?= $avgPostMeal !== null && $avgPostMeal > SUGAR_HIGH_POST_MEAL ? 'flag' : '' ?>"><?= $avgPostMeal !== null ? $avgPostMeal : '&mdash;' ?></div></div>
    <div class="stat"><div class="label">High readings</div><div class="value <?= $highCount ? 'flag' : '' ?>"><?= $highCount ?></div></div>
  </div>

  <div class="card">
    <h2>Add a reading</h2>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add">
      <div class="row">
        <div class="field">
          <label>Glucose (<?= h(SUGAR_UNIT) ?>)</label>
          <input type="number" name="glucose_value" min="<?= $valueMin ?>" max="<?= $valueMax ?>" step="<?= $valueStep ?>" required placeholder="e.g. <?= SUGAR_UNIT === 'mmol/L' ? '5.4' : '97' ?>">
        </div>
        <div class="field">
          <label>Scenario</label>
          <select name="scenario" required>
            <?php foreach (SUGAR_SCENARIOS as $key => $label): ?>
              <option value="<?= h($key) ?>"><?= h($label) ?></option>
            <?php endforeach; ?>
          </select>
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
          <input type="text" name="notes" placeholder="e.g. after lunch, felt shaky">
        </div>
      </div>
      <button type="submit">Save reading</button>
    </form>
  </div>

  <div class="card">
    <h2>Trend</h2>
    <?php if ($count > 0): ?>
      <canvas id="sugarChart"></canvas>
      <p class="legend-note">Point colour shows the category for that reading's scenario &mdash; green (normal), amber (elevated/prediabetes), red (high).</p>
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
          <tr><th>Date</th><th>Time</th><th>Scenario</th><th>Value</th><th>Category</th><th>Notes</th><th></th></tr>
        </thead>
        <tbody>
        <?php foreach ($readingsDesc as $r): ?>
          <?php
            [$dt, $tm] = explode(' ', $r['reading_at']) + [1 => ''];
            $value = (float)$r['glucose_value'];
            [$catLabel, $catColor] = sugar_category($r['scenario'], $value);
            $isHigh = is_high_sugar($r['scenario'], $value);
          ?>
          <tr>
            <td><?= h($dt) ?></td>
            <td><?= h(substr($tm, 0, 5)) ?></td>
            <td><?= h(sugar_scenario_label($r['scenario'])) ?></td>
            <td class="<?= $isHigh ? 'high' : '' ?>"><?= h(rtrim(rtrim(number_format($value, 1), '0'), '.')) ?></td>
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

<form id="pdfForm" method="post" action="export_sugar_pdf.php" style="display:none">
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

<form id="emailForm" method="post" action="email_sugar_report.php" style="display:none">
  <?= csrf_field() ?>
  <input type="hidden" name="chart_image" id="emailChartImageInput">
  <input type="hidden" name="recipient_email" id="emailRecipientInput">
  <input type="hidden" name="remember_email" id="emailRememberInput" value="1">
</form>

<script>
<?php if ($count > 0): ?>
const labels = <?= json_encode(array_map(fn($r) => date('d M', strtotime($r['reading_at'])), $readings)) ?>;
const values = <?= json_encode(array_map(fn($r) => (float)$r['glucose_value'], $readings)) ?>;
const pointColors = <?= json_encode(array_map(fn($r) => sugar_category($r['scenario'], (float)$r['glucose_value'])[1], $readings)) ?>;
const scenarioLabels = <?= json_encode(array_map(fn($r) => sugar_scenario_label($r['scenario']), $readings)) ?>;
const unit = <?= json_encode(SUGAR_UNIT) ?>;

let sugarChart = null;
if (typeof Chart === 'undefined') {
  console.error('Chart.js failed to load from lib/chartjs/chart.umd.js — check the file exists and the path is correct.');
} else {
try {
const ctx = document.getElementById('sugarChart');
sugarChart = new Chart(ctx, {
  type: 'line',
  data: {
    labels: labels,
    datasets: [{
      label: 'Glucose (' + unit + ')',
      data: values,
      borderColor: '#1c3d5a',
      backgroundColor: '#1c3d5a',
      pointBackgroundColor: pointColors,
      pointRadius: 5,
      tension: 0.25
    }]
  },
  options: {
    responsive: true,
    animation: false,
    plugins: {
      legend: { display: false },
      tooltip: {
        callbacks: {
          label: (context) => scenarioLabels[context.dataIndex] + ': ' + context.parsed.y + ' ' + unit
        }
      }
    },
    scales: {
      y: { title: { display: true, text: unit } }
    }
  }
});
} catch (e) {
  console.error('Failed to render the trend chart:', e);
}
}

function captureChartImage() {
  if (!sugarChart) return '';
  try {
    return sugarChart.canvas.toDataURL('image/png', 1.0);
  } catch (e) {
    console.error('Could not capture chart image:', e);
    return '';
  }
}

document.getElementById('exportBtn').addEventListener('click', function () {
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
