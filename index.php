<?php
ob_start(); // ← ჩავსვით თავში, სანამ რაიმეს გამოტანას დავიწყებთ

require __DIR__ . '/core.php';
login_required();

$user = current_user();

/** ნავიგაციის მასივი (permissions-guarded) */
$nav = [
  ['code'=>'dashboard',    'label'=>'მთავარი',          'perm'=>'view.dashboard'],
  ['code'=>'admin_users',  'label'=>'მომხმარებლები',    'perm'=>'users.manage'],
  ['code'=>'roles',        'label'=>'როლები',           'perm'=>'roles.manage'],
  ['code'=>'permissions',  'label'=>'პერმიშენები',      'perm'=>'permissions.manage'],
  ['code'=>'moderator',    'label'=>'მოდერატორი',       'perm'=>'moderator.panel'],
  ['code'=>'types',        'label'=>'ტიპები & ფლოუ',    'perm'=>'types.manage'],
  ['code'=>'hr_archive',   'label'=>'HR არქივი',        'perm'=>'hr.archive.view'],

  // ✅ add as a normal item (ერთ-ერთი უფლება მაინც რომ ჰქონდეს user-ს, გამოჩნდება)
  ['code'=>'shifts', 'label'=>'Shifts', 'perm'=>'shift.clock.self|shift.assign|shift.report.full|shift.report.team'],

  ['code'=>'requests',     'label'=>'განაცხადები',       'perm'=>'requests.view.mine'],
  ['code'=>'approvals',    'label'=>'დამტკიცებები',     'perm'=>'approvals.view'],
  ['code'=>'profile',      'label'=>'პროფილი',          'perm'=>'view.dashboard'],
];


$page  = $_GET['page'] ?? 'dashboard';

/* ვალიდური კოდების აგება: ნავიგაციის კოდები + შიდა გვერდები (რომლებიც ნავში არ ჩანს) */
$valid = array_column($nav, 'code');
$valid = array_merge($valid, [
  'request_view','request_print',
  'requests_index','requests_queue',
  'requests_submit',          // ← ეს ხაზი აუცილებლად
]);

if (!in_array($page, $valid, true)) $page = 'dashboard';
?>
<!doctype html>
<html lang="ka">
<head>
  <meta charset="utf-8">
  <title>HR Self-Service</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link rel="stylesheet" href="design.php">
</head>
<body class="bg">

  <!-- Header -->
  <header class="header">
    <div class="header-left">
      <!-- ბურგერი: მობილურისთვის off-canvas sidebar გახსნა/დახურვა -->
      <button class="sb-burger" onclick="document.body.classList.toggle('sb-pinned')" aria-label="Toggle menu">☰</button>
      <a href="?page=dashboard" class="logo">HR Self-Service</a>
    </div>
    <div class="header-right">
      <span class="badge"><?=htmlspecialchars($user['role_name'] ?? '')?></span>
      <span class="uname"><?=htmlspecialchars($user['full_name'] ?? ($user['username'] ?? 'User'))?></span>
      <a href="logout.php" class="logout" onclick="event.preventDefault(); document.getElementById('lo').submit();">გამოსვლა</a>
      <form id="lo" method="post" action="logout.php" style="display:none"></form>
    </div>
  </header>

  <!-- Layout: Sidebar + Main -->
  <div class="layout">
    <?php
      // Sidebar-ს ვაძლევ იგივე $nav მასივს და აქტიურ გვერდს
      $__NAV = $nav; $__ACTIVE = $page;
      include __DIR__ . '/partials/sidebar.php';
    ?>
    <main class="main">
      <div class="container">
        <div class="card">
          <?php
            $path = __DIR__ . "/modules/{$page}.php";
            if (is_file($path)) { include $path; }
            else { echo "<p>მოდული ვერ მოიძებნა.</p>"; }
          ?>
        </div>
      </div>
    </main>
  </div>

</body>
<?php ob_end_flush(); // ← ჩავასრულეთ ბუფერის გამოშვება HTML-ის დახურვის წინ ?>
</html>
