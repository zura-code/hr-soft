<?php
require __DIR__ . '/core.php';
$pdo = db();

try {
  $pdo->beginTransaction();

  // Roles
  $pdo->exec("INSERT IGNORE INTO roles (id, name) VALUES
    (1,'Admin'), (2,'Moderator'), (3,'HR'), (4,'Employee')");

  // Users (bcrypt)
  $adminPass = password_hash('admin123', PASSWORD_BCRYPT);
  $modPass   = password_hash('mod123',   PASSWORD_BCRYPT);

  // Insert only if not exists
  $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE email IN (?,?)");
  $stmt->execute(['admin@local', 'mod@local']);
  if ((int)$stmt->fetchColumn() === 0) {
    $ins = $pdo->prepare("INSERT INTO users (full_name,email,password_hash,role_id) VALUES (?,?,?,?)");
    $ins->execute(['Admin User','admin@local',$adminPass,1]);
    $ins->execute(['Moderator User','mod@local',$modPass,2]);
  }

  $pdo->commit();
  echo "Seed OK. Admin: admin@local / admin123 | Moderator: mod@local / mod123\n";
} catch (Throwable $e) {
  $pdo->rollBack();
  http_response_code(500);
  echo "Seed error: " . $e->getMessage();
}
