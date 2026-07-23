<?php
require __DIR__ . '/auth.php';
require_login();
$pdo = get_db();
$user = current_user();

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error = 'Your session expired, please try again.';
    } else {
        $current = (string)($_POST['current_password'] ?? '');
        $new     = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->execute([$user['id']]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row || !password_verify($current, $row['password_hash'])) {
            $error = 'Current password is incorrect.';
        } elseif (strlen($new) < 8) {
            $error = 'New password must be at least 8 characters.';
        } elseif ($new !== $confirm) {
            $error = 'New passwords do not match.';
        } else {
            $upd = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $upd->execute([password_hash($new, PASSWORD_DEFAULT), $user['id']]);
            $success = 'Password updated.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Account &middot; Blood Pressure Tracker</title>
<style>
  :root { --navy: #1c3d5a; --red: #d1382f; --green: #2f8f4e; --border: #dfe4e8; --bg: #f4f6f8; --text: #24313d; --muted: #6b7a86; }
  * { box-sizing: border-box; }
  body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; background: var(--bg); color: var(--text); margin: 0; padding: 24px; }
  .wrap { max-width: 460px; margin: 0 auto; }
  a.back { color: var(--muted); font-size: 0.85rem; text-decoration: none; }
  h1 { font-size: 1.3rem; color: var(--navy); margin: 14px 0 20px; }
  .card { background: #fff; border: 1px solid var(--border); border-radius: 10px; padding: 22px; }
  label { display: block; font-size: 0.82rem; color: var(--muted); margin-bottom: 4px; }
  input { width: 100%; padding: 10px 12px; border: 1px solid var(--border); border-radius: 7px; font-size: 0.95rem; margin-bottom: 14px; }
  button { background: var(--navy); color: #fff; border: none; border-radius: 7px; padding: 10px 18px; font-size: 0.92rem; font-weight: 600; cursor: pointer; }
  button:hover { background: #16324a; }
  .msg { padding: 9px 12px; border-radius: 7px; font-size: 0.86rem; margin-bottom: 16px; }
  .msg.error { background: #fdeceb; color: var(--red); border: 1px solid #f3c6c2; }
  .msg.success { background: #eaf6ed; color: var(--green); border: 1px solid #c3e6cc; }
</style>
</head>
<body>
<div class="wrap">
  <a class="back" href="index.php">&larr; Back to tracker</a>
  <h1>Account settings</h1>
  <div class="card">
    <?php if ($error): ?><div class="msg error"><?= h($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="msg success"><?= h($success) ?></div><?php endif; ?>
    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <label>Current password</label>
      <input type="password" name="current_password" required>
      <label>New password</label>
      <input type="password" name="new_password" required minlength="8">
      <label>Confirm new password</label>
      <input type="password" name="confirm_password" required minlength="8">
      <button type="submit">Update password</button>
    </form>
  </div>
</div>
</body>
</html>
