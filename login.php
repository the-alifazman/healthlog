<?php
require __DIR__ . '/auth.php';

$pdo = get_db();
$firstRun = !has_any_user($pdo);

if (current_user()) {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error = 'Your session expired, please try again.';
    } elseif ($firstRun) {
        // --- Create the one-and-only admin account ---
        $username = trim($_POST['username'] ?? '');
        $password = (string)($_POST['password'] ?? '');
        $confirm  = (string)($_POST['confirm'] ?? '');

        if (strlen($username) < 3) {
            $error = 'Username must be at least 3 characters.';
        } elseif (strlen($password) < 8) {
            $error = 'Password must be at least 8 characters.';
        } elseif ($password !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            $stmt = $pdo->prepare('INSERT INTO users (username, password_hash) VALUES (?, ?)');
            $stmt->execute([$username, password_hash($password, PASSWORD_DEFAULT)]);
            $user = ['id' => $pdo->lastInsertId(), 'username' => $username];
            login_user($user);
            header('Location: index.php');
            exit;
        }
    } else {
        // --- Regular login ---
        if (too_many_attempts()) {
            $error = 'Too many attempts. Please wait a few minutes and try again.';
        } else {
            $username = trim($_POST['username'] ?? '');
            $password = (string)($_POST['password'] ?? '');
            $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ?');
            $stmt->execute([$username]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user && password_verify($password, $user['password_hash'])) {
                clear_attempts();
                login_user($user);
                header('Location: index.php');
                exit;
            } else {
                register_failed_attempt();
                $error = 'Incorrect username or password.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= $firstRun ? 'Set up your account' : 'Log in' ?> &middot; Blood Pressure Tracker</title>
<style>
  :root { --navy: #1c3d5a; --red: #d1382f; --border: #dfe4e8; --bg: #f4f6f8; --text: #24313d; --muted: #6b7a86; }
  * { box-sizing: border-box; }
  body {
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
    background: var(--bg); color: var(--text); margin: 0;
    display: flex; align-items: center; justify-content: center; min-height: 100vh; padding: 20px;
  }
  .card {
    background: #fff; border: 1px solid var(--border); border-radius: 12px;
    padding: 32px; width: 100%; max-width: 380px;
  }
  h1 { font-size: 1.25rem; color: var(--navy); margin: 0 0 4px; }
  p.sub { color: var(--muted); font-size: 0.88rem; margin: 0 0 22px; }
  label { display: block; font-size: 0.82rem; color: var(--muted); margin-bottom: 4px; }
  input {
    width: 100%; padding: 10px 12px; border: 1px solid var(--border); border-radius: 7px;
    font-size: 0.95rem; margin-bottom: 14px;
  }
  button {
    width: 100%; background: var(--navy); color: #fff; border: none; border-radius: 7px;
    padding: 11px; font-size: 0.95rem; font-weight: 600; cursor: pointer;
  }
  button:hover { background: #16324a; }
  .msg.error {
    background: #fdeceb; color: var(--red); border: 1px solid #f3c6c2;
    padding: 9px 12px; border-radius: 7px; font-size: 0.86rem; margin-bottom: 16px;
  }
</style>
</head>
<body>
  <div class="card">
    <?php if ($firstRun): ?>
      <h1>Set up your account</h1>
      <p class="sub">No account exists yet — create the one admin login for this tracker.</p>
    <?php else: ?>
      <h1>Log in</h1>
      <p class="sub">Blood Pressure Tracker</p>
    <?php endif; ?>

    <?php if ($error): ?><div class="msg error"><?= h($error) ?></div><?php endif; ?>

    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <label>Username</label>
      <input type="text" name="username" required autofocus>
      <label>Password</label>
      <input type="password" name="password" required minlength="<?= $firstRun ? 8 : 1 ?>">
      <?php if ($firstRun): ?>
        <label>Confirm password</label>
        <input type="password" name="confirm" required minlength="8">
      <?php endif; ?>
      <button type="submit"><?= $firstRun ? 'Create account & log in' : 'Log in' ?></button>
    </form>
  </div>
</body>
</html>
