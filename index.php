<?php
require __DIR__ . '/core.php';
login_required();
$user = current_user();

/** Define pages with required permission code */
$nav = [
  ['code'=>'profile', 'label'=>'პროფილი', 'perm'=>'view.dashboard'],

  ['code'=>'dashboard',    'label'=>'მთავარი',          'perm'=>'view.dashboard'],
  ['code'=>'admin_users',  'label'=>'მომხმარებლები',    'perm'=>'users.manage'],
  ['code'=>'roles',        'label'=>'როლები',           'perm'=>'roles.manage'],
  ['code'=>'permissions',  'label'=>'პერმიშენები',      'perm'=>'permissions.manage'],
  ['code'=>'moderator',    'label'=>'მოდერატორი',       'perm'=>'moderator.panel'],
  ['code'=>'types',        'label'=>'ტიპები & ფლოუ',    'perm'=>'types.manage'],
  ['code'=>'requests',     'label'=>'განაცხადები',       'perm'=>'requests.view.mine'],
  ['code'=>'approvals',    'label'=>'დამტკიცებები',     'perm'=>'approvals.view'],
  ['code'=>'export',       'label'=>'ბეჭდვა (HR)',      'perm'=>'requests.export.pdf'],
];


$page = $_GET['page'] ?? 'dashboard';
$valid = array_column($nav, 'code');
if (!in_array($page, $valid, true)) $page = 'dashboard';
?>
<!doctype html>
<html lang="ka">
<head>
  <meta charset="utf-8">
  <title>HR Self-Service</title>
  <link rel="stylesheet" href="design.php">
</head>
<body class="bg">
  <div class="header">
    <div class="brand">HR Self-Service</div>
    <div class="right">
      <span class="badge"><?=htmlspecialchars($user['role_name'])?></span>
      &nbsp;<?=htmlspecialchars($user['full_name'])?> |
      <a href="logout.php" onclick="event.preventDefault(); document.getElementById('lo').submit();">გამოსვლა</a>
      <form id="lo" method="post" action="logout.php" style="display:none"></form>
    </div>
  </div>

  <!-- Desktop nav -->
  <nav>
    <div class="nav-inner">
      <?php
      // Example dropdown grouping (optional visual): Admin-only sees a dropdown for "Admin"
      $isAdmin = is_admin();
      foreach ($nav as $item) {
        if (can($item['perm'])) {
          $active = $page===$item['code'] ? 'active' : '';
          echo '<a class="btn '.$active.'" href="?page='.$item['code'].'">'.htmlspecialchars($item['label']).'</a>';
        }
      }
      ?>
    </div>
  </nav>

  <!-- Mobile nav (hamburger) -->
  <div class="topnav">
    <details>
      <summary>მენიუ</summary>
      <div class="stack" style="margin-top:8px">
        <?php foreach ($nav as $item): ?>
          <?php if (can($item['perm'])): ?>
            <a class="btn <?= $page===$item['code']?'active':'' ?>" href="?page=<?=$item['code']?>"><?=htmlspecialchars($item['label'])?></a>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>
    </details>
  </div>

  <div class="container">
    <div class="card">
      <?php
        $path = __DIR__ . "/modules/{$page}.php";
        if (is_file($path)) { include $path; }
        else { echo "<p>მოდული ვერ მოიძებნა.</p>"; }
      ?>
    </div>
  </div>
</body>
</html>
