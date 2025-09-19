<?php
require __DIR__ . '/core.php';
$pdo = db();

try {
  $pdo->beginTransaction();

  // ---- Permissions (new naming; keep old ones too if they exist) ------------
  $perms = [
    ['view_dashboard',            'დეშბორდის ნახვა'],
    ['types.manage',              'ტიპების/ფლოუ/ველების მართვა'],
    ['request.submit',            'განაცხადის გაგზავნა (გენერიკული)'],
    ['request.approve',           'დამტკიცება/უარყოფა (გენერიკული)'],
    ['request.export',            'ბეჭდვა/ექსპორტი (HR)'],
    ['sanctions.manage_catalog',  'სანქციების კატალოგის მართვა'],
    // optional: compat with older naming (no harm if duplicates)
    ['requests.submit',           'compat - submit'],
    ['requests.export.pdf',       'compat - export'],
    ['approvals.view',            'compat - approvals inbox view'],
  ];
  $insP = $pdo->prepare("INSERT IGNORE INTO permissions (code,label) VALUES (?,?)");
  foreach ($perms as [$c,$l]) $insP->execute([$c,$l]);

  // Map ids
  $pm = [];
  foreach ($pdo->query("SELECT id,code FROM permissions") as $r) $pm[$r['code']] = (int)$r['id'];

  // Roles map
  $rm = [];
  foreach ($pdo->query("SELECT id,name FROM roles") as $r) $rm[$r['name']] = (int)$r['id'];

  // Helper to grant (non-destructive: add missing only)
  $grant = function(string $role, array $codes) use ($pdo,$rm,$pm) {
    if (!isset($rm[$role])) return;
    $rid = $rm[$role];
    $ins = $pdo->prepare("INSERT IGNORE INTO role_permissions (role_id,permission_id) VALUES (?,?)");
    foreach ($codes as $code) if (isset($pm[$code])) $ins->execute([$rid,$pm[$code]]);
  };

  // Defaults (Admin has *, others get sensible caps)
  $grant('Moderator', ['view_dashboard','types.manage','sanctions.manage_catalog']);
  $grant('Employee',  ['view_dashboard','request.submit']);
  $grant('Manager',   ['view_dashboard','request.approve']);
  $grant('Director',  ['view_dashboard','request.approve']);
  $grant('HR',        ['view_dashboard','request.approve','request.export']);

  // ---- Sanction catalogs seed ------------------------------------------------
  $pdo->exec("INSERT IGNORE INTO sanction_types (code,label,severity) VALUES
    ('note','შენიშვნა','note'),
    ('warning','გაფრთხილება','warning'),
    ('reprimand','საყვედური','reprimand'),
    ('severe','მკაცრი ღონისძიება','severe')
  ");

  $pdo->exec("INSERT IGNORE INTO sanction_reasons (code,label,active) VALUES
    ('lateness','დაგვიანება',1),
    ('absence','არ გამოცხადება',1),
    ('misconduct','დისციპლინური დარღვევა',1)
  ");

  $pdo->commit();
  echo "Phase 6 seed OK\n";
} catch (Throwable $e) {
  $pdo->rollBack();
  http_response_code(500);
  echo "Seed error: ".$e->getMessage();
}
