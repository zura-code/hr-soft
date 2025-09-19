<?php
require __DIR__ . '/core.php';
$pdo = db();

try {
  $pdo->beginTransaction();

  // დაამატე უფლება თუ არ არსებობს
  $ins = $pdo->prepare("INSERT IGNORE INTO permissions (code,label) VALUES (?,?)");
  $ins->execute(['approvals.override','გაჩედილი განაცხადის ხელით ჩახურვა']);

  // მოიძიე Moderator-ის role_id
  $rid = $pdo->prepare("SELECT id FROM roles WHERE name=?");
  $rid->execute(['Moderator']);
  $rid = (int)$rid->fetchColumn();

  // მოიძიე perm_id
  $pid = $pdo->prepare("SELECT id FROM permissions WHERE code=?");
  $pid->execute(['approvals.override']);
  $pid = (int)$pid->fetchColumn();

  if ($rid && $pid) {
    $pdo->prepare("INSERT IGNORE INTO role_permissions (role_id,permission_id) VALUES (?,?)")->execute([$rid,$pid]);
  }

  $pdo->commit();
  echo "Patch OK: approvals.override მინიჭებულია Moderator-ს.\n";
} catch (Throwable $e) {
  $pdo->rollBack();
  http_response_code(500);
  echo "Patch error: ".$e->getMessage();
}
