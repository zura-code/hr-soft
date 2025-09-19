<?php
require __DIR__ . '/core.php';

if (is_post()) {
  $email = trim($_POST['email'] ?? '');
  $pass  = $_POST['password'] ?? '';

  $sql = "SELECT u.*, r.name AS role_name
          FROM users u
          JOIN roles r ON r.id = u.role_id
          WHERE u.email = ? AND u.is_active = 1
          LIMIT 1";
  $st = db()->prepare($sql);
  $st->execute([$email]);
  $user = $st->fetch();

  if ($user && password_verify($pass, $user['password_hash'])) {
    $_SESSION['user'] = [
      'id' => $user['id'],
      'full_name' => $user['full_name'],
      'email' => $user['email'],
      'role_id' => $user['role_id'],
      'role_name' => $user['role_name'],
    ];
    refresh_permissions(); // ✅ Phase 2: ჩატვირთე უფლებები სესიაში
    redirect('index.php');
  } else {
    $error = "არასწორი ელფოსტა ან პაროლი";
  }
}
?>
<!doctype html>
<html lang="ka">
<head>
  <meta charset="utf-8">
  <title>Login — HR Self-Service</title>
  <link rel="stylesheet" href="design.php">
</head>
<body class="bg">
  <div class="login-card">
    <h1>HR Self-Service</h1>
    <?php if (!empty($error)): ?>
      <div class="alert"><?=htmlspecialchars($error)?></div>
    <?php endif; ?>
    <form method="post">
      <label>ელფოსტა</label>
      <input name="email" type="email" required placeholder="admin@local" />
      <label>პაროლი</label>
      <input name="password" type="password" required placeholder="admin123" />
      <button type="submit">შესვლა</button>
    </form>
  </div>
</body>
</html>
